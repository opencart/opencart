<?php
namespace Opencart\System\Library;
/**
 * Unified GDPR Service.
 *
 * Centralizes the following GDPR functions across storefront, admin, and cron:
 * 1. Separate retention clocks (fiscal, warranty/recall, fraud/dispute), immutable invoice snapshots,
 *    and per-custom-field retention classification.
 * 2. Immutable subject & record ID binding (customer_id + order/return IDs) so re-registration
 *    with the same email is never affected by prior erasure requests.
 * 3. Single unified erasure pipeline for both immediate and delayed modes, with confirmation gate.
 * 4. Hashed single-use 24h verification codes and keyed-hash rate limiting (no plaintext PII).
 * 5. Complete access/portability export, 30-day deadline tracking, refusal reasons, and ID-only erasure ledger.
 */
class Gdpr {
	private object $db;
	private object $config;
	/**
	 * @var literal-string
	 */
	private string $prefix;

	public function __construct(object $db, object $config) {
		$this->db = $db;
		$this->config = $config;
		$this->prefix = 'oc_';
		if (defined('DB_PREFIX')) {
			$this->prefix = '' . DB_PREFIX;
		}
	}

	/**
	 * Ensure all GDPR unified schema extensions exist (idempotent migration helper).
	 */
	public function ensureSchema(): void {
		$p = $this->prefix;

		// Widen gdpr.action and add unified columns
		$cols = [];
		$q = $this->db->query("SHOW COLUMNS FROM `{$p}gdpr`");
		foreach ($q->rows as $r) {
			$cols[$r['Field']] = $r['Type'];
		}
		if (isset($cols['action']) && stripos($cols['action'], 'varchar(6)') !== false) {
			$this->db->query("ALTER TABLE `{$p}gdpr` MODIFY `action` VARCHAR(32) NOT NULL");
		}
		$addCols = [
			'export_invalidated'  => "TINYINT(1) NOT NULL DEFAULT 0",
			'customer_id'         => "INT(11) NOT NULL DEFAULT 0",
			'code_hash'           => "VARCHAR(64) NOT NULL DEFAULT ''",
			'code_expires_at'     => "DATETIME NULL DEFAULT NULL",
			'verified_at'         => "DATETIME NULL DEFAULT NULL",
			'deadline_at'         => "DATETIME NULL DEFAULT NULL",
			'decision_reason'     => "TEXT NULL",
			'order_ref'           => "VARCHAR(64) NOT NULL DEFAULT ''",
			'subject_type'        => "VARCHAR(16) NOT NULL DEFAULT 'guest'",
			'affected_record_ids' => "MEDIUMTEXT NULL",
		];
		foreach ($addCols as $col => $def) {
			if (!isset($cols[$col])) {
				$this->db->query("ALTER TABLE `{$p}gdpr` ADD COLUMN `{$col}` {$def}");
			}
		}

		// Add gdpr_retention category to custom_field
		$cfCols = [];
		$q2 = $this->db->query("SHOW COLUMNS FROM `{$p}custom_field`");
		foreach ($q2->rows as $r) {
			$cfCols[$r['Field']] = true;
		}
		if (!isset($cfCols['gdpr_retention'])) {
			$this->db->query("ALTER TABLE `{$p}custom_field` ADD COLUMN `gdpr_retention` VARCHAR(32) NOT NULL DEFAULT 'erase'");
		}

		// Retained records table (immutable invoice snapshots + minimal warranty/recall contacts)
		$this->db->query("CREATE TABLE IF NOT EXISTS `{$p}gdpr_retained_record` (
			`retained_id` INT(11) NOT NULL AUTO_INCREMENT,
			`gdpr_id` INT(11) NOT NULL DEFAULT 0,
			`store_id` INT(11) NOT NULL DEFAULT 0,
			`record_type` VARCHAR(32) NOT NULL,
			`record_id` INT(11) NOT NULL,
			`category` VARCHAR(32) NOT NULL,
			`retention_until` DATETIME NOT NULL,
			`legal_basis` VARCHAR(255) NOT NULL DEFAULT '',
			`legal_hold` TINYINT(1) NOT NULL DEFAULT 0,
			`legal_hold_reason` TEXT NULL,
			`snapshot_json` MEDIUMTEXT NULL,
			`date_added` DATETIME NOT NULL,
			PRIMARY KEY (`retained_id`),
			KEY `idx_gdpr_id` (`gdpr_id`),
			KEY `idx_record` (`record_type`, `record_id`),
			KEY `idx_expiry` (`retention_until`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		// Keyed-hash rate limiting table (stores zero plaintext emails or IPs)
		$this->db->query("CREATE TABLE IF NOT EXISTS `{$p}gdpr_rate_limit` (
			`rate_id` INT(11) NOT NULL AUTO_INCREMENT,
			`key_hash` VARCHAR(64) NOT NULL,
			`bucket` VARCHAR(16) NOT NULL,
			`hits` INT(11) NOT NULL DEFAULT 1,
			`window_start` DATETIME NOT NULL,
			`expires_at` DATETIME NOT NULL,
			PRIMARY KEY (`rate_id`),
			UNIQUE KEY `uq_key_bucket` (`key_hash`, `bucket`),
			KEY `idx_expires` (`expires_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->ensureDecisionSchema();

		// ID-only erasure ledger table (zero personal data)
		$this->db->query("CREATE TABLE IF NOT EXISTS `{$p}gdpr_erasure_ledger` (
			`seq` INT(11) NOT NULL AUTO_INCREMENT,
			`entry_id` VARCHAR(32) NOT NULL,
			`store_id` VARCHAR(128) NOT NULL,
			`gdpr_id` INT(11) NOT NULL DEFAULT 0,
			`customer_id` INT(11) NOT NULL DEFAULT 0,
			`order_ids_json` TEXT NOT NULL,
			`return_ids_json` TEXT NOT NULL,
			`retained_orders_json` TEXT NOT NULL,
			`erased_at_utc` VARCHAR(32) NOT NULL,
			`prev_hash` VARCHAR(64) NOT NULL,
			`entry_hash` VARCHAR(64) NOT NULL,
			`hmac` VARCHAR(64) NOT NULL,
			PRIMARY KEY (`seq`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	/**
	 * Hash a verification token (SHA-256). Plaintext tokens are never persisted.
	 *
	 * @param string $token
	 */
	public function hashToken(string $token): string {
		return hash('sha256', $token);
	}

	/**
	 * Keyed-hash rate limit check & increment. Returns true if allowed, false if rate-limited.
	 *
	 * @param string $bucket
	 * @param string $value
	 * @param int    $maxHits
	 * @param int    $windowSeconds
	 */
	public function checkRateLimit(string $bucket, string $value, int $maxHits, int $windowSeconds = 3600): bool {
		$p = $this->prefix;
		$this->db->query("DELETE FROM `{$p}gdpr_rate_limit` WHERE `expires_at` < NOW()");

		$secret = (string)($this->config->get('config_encryption') ?: 'opencart-gdpr-rl');
		$norm = strtolower(trim($value));
		$keyHash = hash_hmac('sha256', $bucket . ':' . $norm, $secret);

		$q = $this->db->query("SELECT `rate_id`, `hits`, `expires_at` FROM `{$p}gdpr_rate_limit` WHERE `key_hash` = '" . $this->db->escape($keyHash) . "' AND `bucket` = '" . $this->db->escape($bucket) . "' LIMIT 1");
		if ($q->num_rows) {
			$row = $q->row;
			if ((int)$row['hits'] >= $maxHits) {
				return false;
			}
			$this->db->query("UPDATE `{$p}gdpr_rate_limit` SET `hits` = `hits` + 1 WHERE `rate_id` = '" . (int)$row['rate_id'] . "'");

			return true;
		}
		$exp = date('Y-m-d H:i:s', time() + $windowSeconds);
		$this->db->query("INSERT INTO `{$p}gdpr_rate_limit` SET `key_hash` = '" . $this->db->escape($keyHash) . "', `bucket` = '" . $this->db->escape($bucket) . "', `hits` = 1, `window_start` = NOW(), `expires_at` = '" . $this->db->escape($exp) . "'");

		return true;
	}

	/**
	 * Per-store retention configuration (with safe legal defaults when unconfigured).
	 * Loads settings for the given store_id from the setting table (falling back to store 0
	 * and then the loaded config), so multi-store orders and cron sweeps always apply
	 * each order's own store retention rules.
	 *
	 * @param int $store_id
	 *
	 * @return array<array-key, mixed>
	 */
	public function getRetentionConfig(int $store_id = 0): array {
		$p = $this->prefix;
		$keys = [
			'config_gdpr_fiscal_value',
			'config_gdpr_fiscal_unit',
			'config_gdpr_fiscal_fy_end_month',
			'config_gdpr_fiscal_legal_basis',
			'config_gdpr_warranty_value',
			'config_gdpr_warranty_unit',
			'config_gdpr_limit',
		];
		$inList = "'" . implode("','", $keys) . "'";
		$storeVals = [];
		$defaultVals = [];
		$q = $this->db->query("SELECT `store_id`, `key`, `value` FROM `{$p}setting` WHERE `code` = 'config' AND `store_id` IN (0, " . (int)$store_id . ") AND `key` IN ({$inList})");
		foreach ($q->rows as $r) {
			if ((int)$r['store_id'] === (int)$store_id && (int)$store_id !== 0) {
				$storeVals[$r['key']] = $r['value'];
			} elseif ((int)$r['store_id'] === 0) {
				$defaultVals[$r['key']] = $r['value'];
			}
		}
		$get = function(string $key) use ($storeVals, $defaultVals) {
			if (array_key_exists($key, $storeVals) && $storeVals[$key] !== '') {
				return $storeVals[$key];
			}
			if (array_key_exists($key, $defaultVals) && $defaultVals[$key] !== '') {
				return $defaultVals[$key];
			}

			return $this->config->get($key);
		};

		// 0, negatives, empty and non-numeric stored values fall back to 10 years (never to immediate deletion).
		$fiscalRaw = $get('config_gdpr_fiscal_value');
		$fiscalVal = self::validFiscalValue(is_int($fiscalRaw) ? $fiscalRaw : (is_string($fiscalRaw) ? $fiscalRaw : ($fiscalRaw === null ? null : (string)$fiscalRaw))) ? (int)$fiscalRaw : 10;
		if ($fiscalRaw === null) {
			$fiscalVal = 10;
		}
		$fiscalUnit = (string)($get('config_gdpr_fiscal_unit') ?: 'years');
		$fyEndMonth = (int)($get('config_gdpr_fiscal_fy_end_month') ?: 12);
		if ($fyEndMonth < 1 || $fyEndMonth > 12) {
			$fyEndMonth = 12;
		}

		$warrantyRaw = $get('config_gdpr_warranty_value');
		if ($warrantyRaw !== null && $warrantyRaw !== '' && ctype_digit(trim((string)$warrantyRaw))) {
			$warrantyVal = (int)trim((string)$warrantyRaw);
		} else {
			$warrantyVal = 2;
		}
		$warrantyUnit = (string)($get('config_gdpr_warranty_unit') ?: 'years');

		$fraudRaw = $get('config_gdpr_limit');
		$fraudDays = ($fraudRaw !== null && $fraudRaw !== '' && ctype_digit(trim((string)$fraudRaw))) ? (int)trim((string)$fraudRaw) : 180;
		$legalBasis = (string)($get('config_gdpr_fiscal_legal_basis') ?: 'Statutory tax & accounting invoice retention (GDPR Art. 17(3)(b))');

		return [
			'fiscal_value'       => max(1, $fiscalVal),
			'fiscal_unit'        => in_array($fiscalUnit, ['days', 'months', 'years'], true) ? $fiscalUnit : 'years',
			'fy_end_month'       => $fyEndMonth,
			'fiscal_legal_basis' => $legalBasis,
			'warranty_value'     => max(0, $warrantyVal),
			'warranty_unit'      => in_array($warrantyUnit, ['days', 'months', 'years'], true) ? $warrantyUnit : 'years',
			'fraud_days'         => max(0, $fraudDays),
		];
	}

	/**
	 * Compute fiscal retention expiry from the end of the invoice's financial year.
	 *
	 * @param string $unit
	 * @param string $language
	 */
	public static function formatUnit(string $unit, string $language): string {
		if ($language === 'fr-fr' || str_starts_with($language, 'fr')) {
			return ['days' => 'jours', 'months' => 'mois', 'years' => 'ans'][$unit] ?? $unit;
		}

		return $unit;
	}

	/**
	 * @param string                  $dateStr
	 * @param array<array-key, mixed> $cfg
	 */
	public function computeFiscalExpiry(string $dateStr, array $cfg): string {
		$ts = strtotime($dateStr) ?: time();
		$y = (int)date('Y', $ts);
		$m = (int)date('n', $ts);
		$fyMonth = (int)$cfg['fy_end_month'];
		$fyYear = ($m <= $fyMonth) ? $y : ($y + 1);
		$fyEndDay = (int)date('t', mktime(0, 0, 0, $fyMonth, 1, $fyYear));
		$fyEnd = new \DateTimeImmutable(sprintf('%04d-%02d-%02d 23:59:59', $fyYear, $fyMonth, $fyEndDay));

		return $this->addPeriodClamped($fyEnd, (int)$cfg['fiscal_value'], (string)$cfg['fiscal_unit'])->format('Y-m-d H:i:s');
	}

	/**
	 * Add years or months without PHP's end-of-month overflow (Feb 29 + 10 years must stay
	 * Feb 28, Dec 31 + 6 months must stay Jun 30). Other units use DateTime::modify.
	 *
	 * @param \DateTimeImmutable $dt
	 * @param int                $value
	 * @param string             $unit
	 */
	private function addPeriodClamped(\DateTimeImmutable $dt, int $value, string $unit): \DateTimeImmutable {
		$unit = strtolower($unit);
		if ($unit === 'year' || $unit === 'years' || $unit === 'month' || $unit === 'months') {
			$y = (int)$dt->format('Y');
			$m = (int)$dt->format('n');
			$d = (int)$dt->format('j');
			if ($unit === 'year' || $unit === 'years') {
				$y += $value;
			} else {
				$total = ($y * 12) + ($m - 1) + $value;
				$y = intdiv($total, 12);
				$m = ($total % 12) + 1;
			}
			$last = (int)(new \DateTimeImmutable(sprintf('%04d-%02d-01 00:00:00', $y, $m)))->format('t');

			return $dt->setDate($y, $m, min($d, $last));
		}

		return $dt->modify('+' . $value . ' ' . $unit);
	}

	/**
	 * Compute warranty/recall retention expiry from order/delivery date.
	 *
	 * @param string                  $dateStr
	 * @param array<array-key, mixed> $cfg
	 */
	public function computeWarrantyExpiry(string $dateStr, array $cfg): string {
		$dt = new \DateTimeImmutable(date('Y-m-d H:i:s', strtotime($dateStr) ?: time()));

		return $dt->modify('+' . (int)$cfg['warranty_value'] . ' ' . $cfg['warranty_unit'])->format('Y-m-d H:i:s');
	}

	/**
	 * Filter a JSON-encoded custom_field map by allowed retention categories (e.g. ['fiscal']).
	 *
	 * @param ?string                 $jsonStr
	 * @param array<array-key, mixed> $allowedCategories
	 *
	 * @return array<array-key, mixed>
	 */
	public function filterCustomFields(?string $jsonStr, array $allowedCategories): array {
		if (!$jsonStr) {
			return [];
		}
		$decoded = json_decode($jsonStr, true);
		if (!is_array($decoded) || !$decoded) {
			return [];
		}

		$p = $this->prefix;
		$ids = array_values(array_filter(array_map('intval', array_keys($decoded)), fn ($x) => $x > 0));
		if (!$ids) {
			return [];
		}

		$q = $this->db->query("SELECT `custom_field_id`, `gdpr_retention` FROM `{$p}custom_field` WHERE `custom_field_id` IN (" . implode(',', $ids) . ")");
		$catMap = [];
		foreach ($q->rows as $r) {
			$catMap[(int)$r['custom_field_id']] = (string)($r['gdpr_retention'] ?: 'erase');
		}
		$kept = [];
		foreach ($decoded as $k => $v) {
			$cat = $catMap[(int)$k] ?? 'erase';
			if (in_array($cat, $allowedCategories, true)) {
				$kept[$k] = $v;
			}
		}

		return $kept;
	}

	/**
	 * Bind immutable customer_id and fixed affected record IDs at verification/approval.
	 * Later erasure and cron runs touch ONLY these recorded IDs — never matching by email again.
	 *
	 * Multi-store note: erasure intentionally spans all stores in the installation because
	 * GDPR erasure applies to the data controller as a whole and OpenCart shares one customer
	 * table across stores. Each bound order's retention period is computed from that order's
	 * own store_id settings.
	 *
	 * @param int $gdpr_id
	 *
	 * @return array<array-key, mixed>
	 */
	public function bindSubjectAndRecords(int $gdpr_id): array {
		$p = $this->prefix;
		$q = $this->db->query("SELECT * FROM `{$p}gdpr` WHERE `gdpr_id` = '" . (int)$gdpr_id . "' LIMIT 1");
		if (!$q->num_rows) {
			return ['customer_id' => 0, 'order_ids' => [], 'return_ids' => []];
		}
		$g = $q->row;

		// If already bound, return the existing immutable binding!
		if (!empty($g['affected_record_ids'])) {
			$existing = json_decode((string)$g['affected_record_ids'], true);
			if (is_array($existing)) {
				return [
					'customer_id' => (int)$g['customer_id'],
					'order_ids'   => array_map('intval', (array)($existing['order_ids'] ?? [])),
					'return_ids'  => array_map('intval', (array)($existing['return_ids'] ?? [])),
				];
			}
		}

		$customerId = (int)($g['customer_id'] ?? 0);
		$email = (string)$g['email'];
		$cutoffDate = (string)$g['date_added'];

		if ($customerId === 0 && trim($email) !== '') {
			$cq = $this->db->query("SELECT `customer_id` FROM `{$p}customer` WHERE LOWER(`email`) = '" . $this->db->escape(strtolower($email)) . "' AND `date_added` <= '" . $this->db->escape($cutoffDate) . "' ORDER BY `customer_id` ASC LIMIT 1");
			if ($cq->num_rows) {
				$customerId = (int)$cq->row['customer_id'];
			}
		}

		$subjectType = $customerId > 0 ? 'customer' : 'guest';

		// Collect fixed order IDs: by original customer_id OR guest orders with matching email placed on/before request date
		$orderIds = [];
		$conds = [];
		if ($customerId > 0) {
			$conds[] = "`customer_id` = '" . (int)$customerId . "'";
		}
		if (trim($email) !== '') {
			$conds[] = "(`customer_id` = 0 AND LOWER(`email`) = '" . $this->db->escape(strtolower($email)) . "' AND `date_added` <= '" . $this->db->escape($cutoffDate) . "')";
		}
		$oq = $conds ? $this->db->query("SELECT `order_id` FROM `{$p}order` WHERE " . implode(' OR ', $conds)) : null;
		if ($oq) {
			foreach ($oq->rows as $r) {
				$orderIds[] = (int)$r['order_id'];
			}
		}
		$orderIds = array_values(array_unique($orderIds));

		// Collect fixed return IDs
		$returnIds = [];
		$rConds = [];
		if ($customerId > 0) {
			$rConds[] = "`customer_id` = '" . (int)$customerId . "'";
		}
		if ($orderIds) {
			$rConds[] = "`order_id` IN (" . implode(',', $orderIds) . ")";
		}
		if (trim($email) !== '') {
			$rConds[] = "(`customer_id` = 0 AND LOWER(`email`) = '" . $this->db->escape(strtolower($email)) . "' AND `date_added` <= '" . $this->db->escape($cutoffDate) . "')";
		}
		$rq = $rConds ? $this->db->query("SELECT `return_id` FROM `{$p}return` WHERE " . implode(' OR ', $rConds)) : null;
		if ($rq) {
			foreach ($rq->rows as $r) {
				$returnIds[] = (int)$r['return_id'];
			}
		}
		$returnIds = array_values(array_unique($returnIds));

		$binding = ['order_ids' => $orderIds, 'return_ids' => $returnIds];
		$this->db->query("UPDATE `{$p}gdpr` SET `customer_id` = '" . (int)$customerId . "', `subject_type` = '" . $this->db->escape($subjectType) . "', `affected_record_ids` = '" . $this->db->escape(json_encode($binding)) . "' WHERE `gdpr_id` = '" . (int)$gdpr_id . "'");

		return ['customer_id' => $customerId, 'order_ids' => $orderIds, 'return_ids' => $returnIds];
	}

	/**
	 * Create immutable fiscal invoice snapshot and minimal warranty/recall contact record for an order.
	 *
	 * @param int                     $order_id
	 * @param int                     $gdpr_id
	 * @param int                     $customer_id
	 * @param array<array-key, mixed> $cfg
	 *
	 * @return array<array-key, mixed>
	 */
	public function preserveOrderRetentions(int $order_id, int $gdpr_id, int $customer_id, array $cfg): array {
		$p = $this->prefix;
		$oq = $this->db->query("SELECT * FROM `{$p}order` WHERE `order_id` = '" . (int)$order_id . "' LIMIT 1");
		if (!$oq->num_rows) {
			return ['fiscal_until' => null, 'warranty_until' => null];
		}
		$o = $oq->row;

		// Incomplete orders (status 0) with no invoice_no do not get fiscal retention
		$hasInvoiceOrCompleted = ((int)$o['order_status_id'] > 0 || (int)$o['invoice_no'] > 0);
		if (!$hasInvoiceOrCompleted) {
			return ['fiscal_until' => null, 'warranty_until' => null];
		}

		// Copy customer-level and address-book fiscal custom fields (e.g. VAT number) before account/address deletion
		$custFiscalCf = [];
		$addrFiscalCf = [];
		$custWarrantyCf = [];
		$addrWarrantyCf = [];
		if ($customer_id > 0) {
			$cq = $this->db->query("SELECT `custom_field` FROM `{$p}customer` WHERE `customer_id` = '" . (int)$customer_id . "' LIMIT 1");
			if ($cq->num_rows) {
				$custFiscalCf = $this->filterCustomFields((string)$cq->row['custom_field'], ['fiscal']);
				$custWarrantyCf = $this->filterCustomFields((string)$cq->row['custom_field'], ['warranty_recall']);
			}
			$aq = $this->db->query("SELECT `address_id`, `custom_field` FROM `{$p}address` WHERE `customer_id` = '" . (int)$customer_id . "' ORDER BY `address_id` ASC");
			foreach ($aq->rows as $ar) {
				$af = $this->filterCustomFields((string)$ar['custom_field'], ['fiscal']);
				foreach ($af as $fk => $fv) {
					if ($fv !== '' && $fv !== null && !isset($addrFiscalCf[$fk])) {
						$addrFiscalCf[$fk] = $fv;
					}
				}
				$aw = $this->filterCustomFields((string)$ar['custom_field'], ['warranty_recall']);
				foreach ($aw as $fk => $fv) {
					if ($fv !== '' && $fv !== null && !isset($addrWarrantyCf[$fk])) {
						$addrWarrantyCf[$fk] = $fv;
					}
				}
			}
		}

		$orderFiscalCf = $this->filterCustomFields((string)$o['custom_field'], ['fiscal']);
		$payFiscalCf = $this->filterCustomFields((string)$o['payment_custom_field'], ['fiscal']);
		$shipFiscalCf = $this->filterCustomFields((string)$o['shipping_custom_field'], ['fiscal']);

		$prods = $this->db->query("SELECT `product_id`, `name`, `model`, `quantity`, `price`, `total`, `tax` FROM `{$p}order_product` WHERE `order_id` = '" . (int)$order_id . "'")->rows;
		$totals = $this->db->query("SELECT `code`, `title`, `value` FROM `{$p}order_total` WHERE `order_id` = '" . (int)$order_id . "' ORDER BY `sort_order` ASC")->rows;

		$fiscalUntil = $this->computeFiscalExpiry((string)$o['date_added'], $cfg);
		$warrantyUntil = ((int)$cfg['warranty_value'] > 0) ? $this->computeWarrantyExpiry((string)$o['date_added'], $cfg) : null;

		// Upsert immutable invoice snapshot (never overwrite an existing snapshot)
		$chk = $this->db->query("SELECT `retained_id`, `retention_until` FROM `{$p}gdpr_retained_record` WHERE `record_type` = 'invoice_snapshot' AND `record_id` = '" . (int)$order_id . "' LIMIT 1");
		if (!$chk->num_rows) {
			$snapshot = [
				'order_id'             => (int)$o['order_id'],
				'invoice_no'           => (int)$o['invoice_no'],
				'invoice_prefix'       => (string)$o['invoice_prefix'],
				'date_added'           => (string)$o['date_added'],
				'currency_code'        => (string)$o['currency_code'],
				'total'                => (string)$o['total'],
				'buyer_firstname'      => (string)$o['payment_firstname'],
				'buyer_lastname'       => (string)$o['payment_lastname'],
				'buyer_company'        => (string)$o['payment_company'],
				'billing_address_1'    => (string)$o['payment_address_1'],
				'billing_address_2'    => (string)$o['payment_address_2'],
				'billing_city'         => (string)$o['payment_city'],
				'billing_postcode'     => (string)$o['payment_postcode'],
				'billing_country'      => (string)$o['payment_country'],
				'billing_zone'         => (string)$o['payment_zone'],
				'fiscal_custom_fields' => [
					'customer' => $custFiscalCf,
					'address'  => $addrFiscalCf,
					'order'    => $orderFiscalCf,
					'payment'  => $payFiscalCf,
					'shipping' => $shipFiscalCf,
				],
				'products' => $prods,
				'totals'   => $totals,
			];
			$this->db->query("INSERT INTO `{$p}gdpr_retained_record` SET `gdpr_id` = '" . (int)$gdpr_id . "', `store_id` = '" . (int)$o['store_id'] . "', `record_type` = 'invoice_snapshot', `record_id` = '" . (int)$order_id . "', `category` = 'fiscal', `retention_until` = '" . $this->db->escape($fiscalUntil) . "', `legal_basis` = '" . $this->db->escape($cfg['fiscal_legal_basis']) . "', `snapshot_json` = '" . $this->db->escape(json_encode($snapshot)) . "', `date_added` = NOW()");
		} else {
			$fiscalUntil = (string)$chk->row['retention_until'];
		}

		// Upsert minimal warranty/product-recall contact record if warranty period > 0
		if ($warrantyUntil !== null) {
			$wchk = $this->db->query("SELECT `retained_id`, `retention_until` FROM `{$p}gdpr_retained_record` WHERE `record_type` = 'warranty_contact' AND `record_id` = '" . (int)$order_id . "' LIMIT 1");
			if (!$wchk->num_rows) {
				$contactName = trim((string)$o['shipping_firstname'] . ' ' . (string)$o['shipping_lastname']);
				if ($contactName === '') {
					$contactName = trim((string)$o['payment_firstname'] . ' ' . (string)$o['payment_lastname']);
				}
				if ($contactName === '') {
					$contactName = trim((string)$o['firstname'] . ' ' . (string)$o['lastname']);
				}
				$wSnap = [
					'order_id'               => (int)$o['order_id'],
					'date_added'             => (string)$o['date_added'],
					'contact_name'           => $contactName,
					'contact_email'          => (string)$o['email'],
					'contact_phone'          => (string)($o['telephone'] ?? ''),
					'warranty_custom_fields' => [
						'customer' => $custWarrantyCf,
						'address'  => $addrWarrantyCf,
						'order'    => $this->filterCustomFields((string)$o['custom_field'], ['warranty_recall']),
						'payment'  => $this->filterCustomFields((string)$o['payment_custom_field'], ['warranty_recall']),
						'shipping' => $this->filterCustomFields((string)$o['shipping_custom_field'], ['warranty_recall']),
					],
					'products' => array_map(fn ($pr) => ['product_id' => (int)$pr['product_id'], 'name' => $pr['name'], 'model' => $pr['model']], $prods),
				];
				$this->db->query("INSERT INTO `{$p}gdpr_retained_record` SET `gdpr_id` = '" . (int)$gdpr_id . "', `store_id` = '" . (int)$o['store_id'] . "', `record_type` = 'warranty_contact', `record_id` = '" . (int)$order_id . "', `category` = 'warranty_recall', `retention_until` = '" . $this->db->escape($warrantyUntil) . "', `legal_basis` = 'Statutory warranty and product safety recall', `snapshot_json` = '" . $this->db->escape(json_encode($wSnap)) . "', `date_added` = NOW()");
			} else {
				$warrantyUntil = (string)$wchk->row['retention_until'];
			}
		}

		return ['fiscal_until' => $fiscalUntil, 'warranty_until' => $warrantyUntil];
	}

	/**
	 * Unified erasure execution for a bound GDPR request (used by BOTH admin approval and cron).
	 * Operates STRICTLY on fixed customer_id and fixed order/return IDs.
	 *
	 * @param int  $gdpr_id
	 * @param bool $clearEmailOnComplete
	 *
	 * @return array<array-key, mixed>
	 */
	public function processErasure(int $gdpr_id, bool $clearEmailOnComplete = true): array {
		$p = $this->prefix;
		$this->ensureSchema();
		$q = $this->db->query("SELECT * FROM `{$p}gdpr` WHERE `gdpr_id` = '" . (int)$gdpr_id . "' LIMIT 1");
		if (!$q->num_rows) {
			return ['status' => 0, 'retained_count' => 0];
		}
		$g = $q->row;

		$binding = $this->bindSubjectAndRecords($gdpr_id);
		$cid = (int)$binding['customer_id'];
		$orderIds = $binding['order_ids'];
		$returnIds = $binding['return_ids'];
		$reqCfg = $this->getRetentionConfig((int)$g['store_id']);
		$now = time();

		// Permanently invalidate earlier export/portability links for this subject
		// while the requester email is still available. Later sweeps must not match
		// a cleared email or a later request from someone who reuses the address.
		if (!$this->hasLedgerEntry($gdpr_id)) {
			$this->invalidateEarlierExports($gdpr_id, $cid, (string)$g['email'], (string)$g['date_added']);
		}

		// 1. Preserve fiscal invoice snapshots & warranty records BEFORE deleting customer account.
		// Compute each order's retention from that order's own store_id settings.
		$retainedOrdersMeta = [];
		$orderCfgCache = [];
		foreach ($orderIds as $oid) {
			$osq = $this->db->query("SELECT `store_id` FROM `{$p}order` WHERE `order_id` = '" . (int)$oid . "' LIMIT 1");
			$oStoreId = $osq->num_rows ? (int)$osq->row['store_id'] : (int)$g['store_id'];
			if (!isset($orderCfgCache[$oStoreId])) {
				$orderCfgCache[$oStoreId] = $this->getRetentionConfig($oStoreId);
			}
			$ret = $this->preserveOrderRetentions($oid, $gdpr_id, $cid, $orderCfgCache[$oStoreId]);
			if ($ret['fiscal_until'] || $ret['warranty_until']) {
				$entry = [];
				if ($ret['fiscal_until']) {
					$entry['fiscal_until_utc'] = gmdate('Y-m-d\TH:i:s\Z', strtotime($ret['fiscal_until']));
				}
				if ($ret['warranty_until']) {
					$entry['warranty_until_utc'] = gmdate('Y-m-d\TH:i:s\Z', strtotime($ret['warranty_until']));
				}
				$retainedOrdersMeta[(string)$oid] = $entry;
			}
		}

		// 2. Delete original customer account & related personal tables strictly by customer_id
		if ($cid > 0) {
			// customer_login is keyed by email, not customer_id. Decide BEFORE the original
			// account row is deleted: clear it only while the original bound account still
			// exists (first erasure). On later cron sweeps the original account is already
			// gone, and the same email may now belong to a re-registered customer.
			$origExists = $this->db->query("SELECT `customer_id` FROM `{$p}customer` WHERE `customer_id` = '" . (int)$cid . "' LIMIT 1");
			$clearLogin = $origExists->num_rows && ((int)$g['status'] === 1 || (int)$g['status'] === 2);

			$custTables = [
				'customer', 'address', 'cart', 'customer_activity', 'customer_affiliate',
				'customer_approval', 'customer_history', 'customer_ip', 'customer_online',
				'customer_reward', 'customer_search', 'customer_transaction', 'customer_wishlist',
				'customer_authorize', 'customer_affiliate_report'
			];
			foreach ($custTables as $t) {
				$chk = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape($p . $t) . "'");
				if ($chk->num_rows) {
					$this->db->query("DELETE FROM `{$p}{$t}` WHERE `customer_id` = '" . (int)$cid . "'");
				}
			}

			// Reviews and article comments written by the bound customer: anonymise author, remove text.
			$chk = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape($p . 'review') . "'");
			if ($chk->num_rows) {
				$this->db->query("UPDATE `{$p}review` SET `author` = '[erased]', `text` = '', `customer_id` = 0 WHERE `customer_id` = '" . (int)$cid . "'");
			}
			$chk = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape($p . 'article_comment') . "'");
			if ($chk->num_rows) {
				$this->db->query("UPDATE `{$p}article_comment` SET `author` = '[erased]', `comment` = '', `ip` = '', `customer_id` = 0 WHERE `customer_id` = '" . (int)$cid . "'");
			}
			if ($clearLogin) {
				$loginChk = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape($p . 'customer_login') . "'");
				if ($loginChk->num_rows && trim((string)$g['email']) !== '') {
					$this->db->query("DELETE FROM `{$p}customer_login` WHERE `email` <> '' AND LOWER(`email`) = '" . $this->db->escape(strtolower((string)$g['email'])) . "'");
				}
			}
		}

		// 3. Anonymize or minimize each bound order according to its retention clocks & custom field categories
		$stillRetained = 0;
		foreach ($orderIds as $oid) {
			$oq = $this->db->query("SELECT `order_id`, `store_id`, `date_added`, `order_status_id`, `invoice_no`, `custom_field`, `payment_custom_field`, `shipping_custom_field` FROM `{$p}order` WHERE `order_id` = '" . (int)$oid . "' LIMIT 1");
			if (!$oq->num_rows) {
				continue;
			}
			$o = $oq->row;
			$oStoreId = (int)$o['store_id'];
			if (!isset($orderCfgCache[$oStoreId])) {
				$orderCfgCache[$oStoreId] = $this->getRetentionConfig($oStoreId);
			}
			$oCfg = $orderCfgCache[$oStoreId];

			$rq = $this->db->query("SELECT `category`, `retention_until`, `legal_hold` FROM `{$p}gdpr_retained_record` WHERE `record_id` = '" . (int)$oid . "' AND `record_type` IN ('invoice_snapshot', 'warranty_contact')");
			$fiscalActive = false;
			$warrantyActive = false;
			foreach ($rq->rows as $rr) {
				$active = ((int)$rr['legal_hold'] === 1) || (strtotime((string)$rr['retention_until']) > $now);
				if ($active && $rr['category'] === 'fiscal') {
					$fiscalActive = true;
				}
				if ($active && $rr['category'] === 'warranty_recall') {
					$warrantyActive = true;
				}
			}
			$fraudActive = ((strtotime((string)$o['date_added']) + ((int)$oCfg['fraud_days'] * 86400)) > $now) && ((int)$o['order_status_id'] > 0);

			if ($fiscalActive) {
				// Keep billing/invoice fields and ONLY fiscal custom fields; erase non-fiscal PII
				$cfKeep = json_encode($this->filterCustomFields((string)$o['custom_field'], ['fiscal']));
				$pcfKeep = json_encode($this->filterCustomFields((string)$o['payment_custom_field'], ['fiscal']));
				$scfKeep = json_encode($this->filterCustomFields((string)$o['shipping_custom_field'], ['fiscal']));
				$ipKeep = $fraudActive ? '' : ", `ip` = '', `forwarded_ip` = '', `user_agent` = '', `accept_language` = ''";
				$this->db->query("UPDATE `{$p}order` SET `customer_id` = 0, `email` = '', `telephone` = '', `comment` = '', `custom_field` = '" . $this->db->escape($cfKeep) . "', `payment_custom_field` = '" . $this->db->escape($pcfKeep) . "', `shipping_custom_field` = '" . $this->db->escape($scfKeep) . "'{$ipKeep} WHERE `order_id` = '" . (int)$oid . "'");
				$stillRetained++;
			} else {
				// All fiscal periods expired (or incomplete order): fully anonymize order
				$this->db->query("UPDATE `{$p}order` SET `customer_id` = 0, `firstname` = '[erased]', `lastname` = '[erased]', `email` = '', `telephone` = '', `custom_field` = '[]', `payment_firstname` = '[erased]', `payment_lastname` = '[erased]', `payment_company` = '', `payment_address_1` = '', `payment_address_2` = '', `payment_city` = '', `payment_postcode` = '', `payment_custom_field` = '[]', `shipping_firstname` = '[erased]', `shipping_lastname` = '[erased]', `shipping_company` = '', `shipping_address_1` = '', `shipping_address_2` = '', `shipping_city` = '', `shipping_postcode` = '', `shipping_custom_field` = '[]', `comment` = '', `ip` = '', `forwarded_ip` = '', `user_agent` = '', `accept_language` = '' WHERE `order_id` = '" . (int)$oid . "'");
			}
			if ($warrantyActive) {
				$stillRetained++;
			}
		}

		// 3b. Clear free-text comments on bound orders (order history) which can hold personal data
		if ($orderIds) {
			$chk = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape($p . 'order_history') . "'");
			if ($chk->num_rows) {
				$this->db->query("UPDATE `{$p}order_history` SET `comment` = '' WHERE `order_id` IN (" . implode(',', array_map('intval', $orderIds)) . ")");
			}
		}

		// 4. Anonymize bound returns: keep return.comment until the warranty period ends,
		// and for returns with order_id = 0 preserve a minimal retained record for warranty/recall.
		if ($returnIds) {
			foreach ($returnIds as $rid) {
				$retQ = $this->db->query("SELECT * FROM `{$p}return` WHERE `return_id` = '" . (int)$rid . "' LIMIT 1");
				if (!$retQ->num_rows) {
					continue;
				}
				$retRow = $retQ->row;
				$linkedOrderId = (int)($retRow['order_id'] ?? 0);
				$keepComment = false;

				if ($linkedOrderId > 0) {
					// Check linked order's warranty_contact retained record first; fall back to computing from order date/store
					$wq = $this->db->query("SELECT `retention_until`, `legal_hold` FROM `{$p}gdpr_retained_record` WHERE `record_type` = 'warranty_contact' AND `record_id` = '" . (int)$linkedOrderId . "' LIMIT 1");
					if ($wq->num_rows) {
						$keepComment = ((int)$wq->row['legal_hold'] === 1) || (strtotime((string)$wq->row['retention_until']) > $now);
					} else {
						$loq = $this->db->query("SELECT `store_id`, `date_added` FROM `{$p}order` WHERE `order_id` = '" . (int)$linkedOrderId . "' LIMIT 1");
						if ($loq->num_rows) {
							$loStore = (int)$loq->row['store_id'];
							if (!isset($orderCfgCache[$loStore])) {
								$orderCfgCache[$loStore] = $this->getRetentionConfig($loStore);
							}
							$loCfg = $orderCfgCache[$loStore];
							if ((int)$loCfg['warranty_value'] > 0) {
								$wExp = $this->computeWarrantyExpiry((string)$loq->row['date_added'], $loCfg);
								$keepComment = (strtotime($wExp) > $now);
							}
						}
					}
				} else {
					// Standalone return (order_id = 0): create minimal retained record for warranty period
					if ((int)$reqCfg['warranty_value'] > 0) {
						$rchk = $this->db->query("SELECT `retained_id`, `retention_until`, `legal_hold` FROM `{$p}gdpr_retained_record` WHERE `record_type` = 'return_snapshot' AND `record_id` = '" . (int)$rid . "' LIMIT 1");
						if (!$rchk->num_rows) {
							$rExp = $this->computeWarrantyExpiry((string)$retRow['date_added'], $reqCfg);
							if (strtotime($rExp) > $now) {
								$rSnap = [
									'return_id'    => (int)$retRow['return_id'],
									'order_id'     => 0,
									'product_id'   => (int)($retRow['product_id'] ?? 0),
									'product'      => (string)($retRow['product'] ?? ''),
									'model'        => (string)($retRow['model'] ?? ''),
									'quantity'     => (int)($retRow['quantity'] ?? 1),
									'date_ordered' => (string)($retRow['date_ordered'] ?? ''),
									'date_added'   => (string)($retRow['date_added'] ?? ''),
									'contact_name' => trim((string)($retRow['firstname'] ?? '') . ' ' . (string)($retRow['lastname'] ?? '')),
								];
								$this->db->query("INSERT INTO `{$p}gdpr_retained_record` SET `gdpr_id` = '" . (int)$gdpr_id . "', `store_id` = '" . (int)$g['store_id'] . "', `record_type` = 'return_snapshot', `record_id` = '" . (int)$rid . "', `category` = 'warranty_recall', `retention_until` = '" . $this->db->escape($rExp) . "', `legal_basis` = 'Warranty and product-safety return retention (GDPR Art. 6(1)(f) / Art. 17(3)(b))', `snapshot_json` = '" . $this->db->escape(json_encode($rSnap)) . "', `date_added` = NOW()");
								$keepComment = true;
							}
						} else {
							$keepComment = ((int)$rchk->row['legal_hold'] === 1) || (strtotime((string)$rchk->row['retention_until']) > $now);
						}
					}
				}

				if ($keepComment) {
					$this->db->query("UPDATE `{$p}return` SET `customer_id` = 0, `firstname` = '[erased]', `lastname` = '[erased]', `email` = '', `telephone` = '' WHERE `return_id` = '" . (int)$rid . "'");
					$stillRetained++;
				} else {
					$this->db->query("UPDATE `{$p}return` SET `customer_id` = 0, `firstname` = '[erased]', `lastname` = '[erased]', `email` = '', `telephone` = '', `comment` = '' WHERE `return_id` = '" . (int)$rid . "'");
				}
			}
			$chk = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape($p . 'return_history') . "'");
			if ($chk->num_rows) {
				$this->db->query("UPDATE `{$p}return_history` SET `comment` = '' WHERE `return_id` IN (" . implode(',', array_map('intval', $returnIds)) . ")");
			}
		}

		// 5. Purge any expired retained records (without legal_hold)
		$this->db->query("DELETE FROM `{$p}gdpr_retained_record` WHERE `gdpr_id` = '" . (int)$gdpr_id . "' AND `legal_hold` = 0 AND `retention_until` <= NOW()");

		// 6. Append ID-only erasure ledger entry (once per gdpr_id)
		$this->appendLedgerEntry($gdpr_id, $cid, $orderIds, $returnIds, $retainedOrdersMeta);

		// 7. Determine final status: 2 (processing / retained records active) or 3 (complete)
		$newStatus = $stillRetained > 0 ? 2 : 3;
		$this->db->query("UPDATE `{$p}gdpr` SET `status` = '" . (int)$newStatus . "' WHERE `gdpr_id` = '" . (int)$gdpr_id . "'");
		if ($newStatus === 3 && $clearEmailOnComplete) {
			$this->clearRequestEmail($gdpr_id);
		}

		return ['status' => $newStatus, 'retained_count' => $stillRetained, 'customer_id' => $cid, 'order_ids' => $orderIds, 'return_ids' => $returnIds];
	}

	/**
	 * Append an ID-only, HMAC-chained entry to oc_gdpr_erasure_ledger (zero personal data).
	 *
	 * @param int                     $gdpr_id
	 * @param int                     $customer_id
	 * @param array<array-key, mixed> $orderIds
	 * @param array<array-key, mixed> $returnIds
	 * @param array<array-key, mixed> $retainedOrders
	 */
	public function appendLedgerEntry(int $gdpr_id, int $customer_id, array $orderIds, array $returnIds, array $retainedOrders): void {
		$p = $this->prefix;
		$chk = $this->db->query("SELECT `seq` FROM `{$p}gdpr_erasure_ledger` WHERE `gdpr_id` = '" . (int)$gdpr_id . "' LIMIT 1");
		if ($chk->num_rows) {
			return;
		}

		$prevQ = $this->db->query("SELECT `entry_hash` FROM `{$p}gdpr_erasure_ledger` ORDER BY `seq` DESC LIMIT 1");
		$prevHash = $prevQ->num_rows ? (string)$prevQ->row['entry_hash'] : str_repeat('0', 64);

		$entryId = 'gdpr-' . bin2hex(random_bytes(8));
		$storeCandidates = [(string)$this->config->get('config_url')];
		foreach (['HTTP_SERVER', 'HTTPS_SERVER', 'HTTPS_CATALOG', 'HTTP_CATALOG'] as $storeConstant) {
			if (defined($storeConstant)) {
				$storeCandidates[] = (string)constant($storeConstant);
			}
		}
		if (!empty($_SERVER['HTTP_HOST'])) {
			$storeCandidates[] = '//' . (string)$_SERVER['HTTP_HOST'];
		}
		$storeId = 'opencart';
		foreach ($storeCandidates as $storeCandidate) {
			$storeHost = $storeCandidate !== '' ? parse_url($storeCandidate, PHP_URL_HOST) : null;
			if (is_string($storeHost) && $storeHost !== '') {
				$storeId = $storeHost;
				break;
			}
		}
		$nowUtc = gmdate('Y-m-d\TH:i:s\Z');
		$oidsJson = json_encode(array_values(array_map('intval', $orderIds)));
		$ridsJson = json_encode(array_values(array_map('intval', $returnIds)));
		$retJson = json_encode($retainedOrders ?: (object)[]);

		$payload = $prevHash . '|' . $entryId . '|' . $storeId . '|' . $gdpr_id . '|' . $customer_id . '|' . $oidsJson . '|' . $ridsJson . '|' . $retJson . '|' . $nowUtc;
		$entryHash = hash('sha256', $payload);
		$secret = (string)($this->config->get('config_encryption') ?: 'opencart-gdpr-ledger');
		$mac = hash_hmac('sha256', $entryHash, $secret);

		$this->db->query("INSERT INTO `{$p}gdpr_erasure_ledger` SET `entry_id` = '" . $this->db->escape($entryId) . "', `store_id` = '" . $this->db->escape($storeId) . "', `gdpr_id` = '" . (int)$gdpr_id . "', `customer_id` = '" . (int)$customer_id . "', `order_ids_json` = '" . $this->db->escape($oidsJson) . "', `return_ids_json` = '" . $this->db->escape($ridsJson) . "', `retained_orders_json` = '" . $this->db->escape($retJson) . "', `erased_at_utc` = '" . $this->db->escape($nowUtc) . "', `prev_hash` = '" . $this->db->escape($prevHash) . "', `entry_hash` = '" . $this->db->escape($entryHash) . "', `hmac` = '" . $this->db->escape($mac) . "'");
	}

	/**
	 * Unified cron sweep for BOTH immediate and delayed modes + cleanup of expired unverified requests.
	 *
	 * @param ?callable $notify
	 *
	 * @return array<array-key, mixed>
	 */
	public function runCronSweep(?callable $notify = null): array {
		$p = $this->prefix;
		$this->ensureSchema();

		// 1. Prune unverified requests older than 7 days
		$this->db->query("DELETE FROM `{$p}gdpr` WHERE `status` = 0 AND `date_added` < DATE_SUB(NOW(), INTERVAL 7 DAY)");

		// 2. Process approved/processing removals using fixed IDs ONLY
		$immediate = (bool)$this->config->get('config_gdpr_remove_immediate');
		$limitDays = (int)($this->config->get('config_gdpr_limit') ?: 180);

		if ($immediate) {
			$q = $this->db->query("SELECT `gdpr_id` FROM `{$p}gdpr` WHERE `action` = 'remove' AND `status` = 2");
		} else {
			$q = $this->db->query("SELECT `gdpr_id` FROM `{$p}gdpr` WHERE `action` = 'remove' AND `status` = 2 AND DATE_ADD(`date_added`, INTERVAL " . (int)$limitDays . " DAY) <= NOW()");
		}

		$processed = 0;
		foreach ($q->rows as $row) {
			$gid = (int)$row['gdpr_id'];
			if ($notify === null) {
				$this->processErasure($gid);
			} else {
				$first = !$this->hasLedgerEntry($gid);
				// Keep the requester's address until the notification has been sent.
				$res = $this->processErasure($gid, false);

				try {
					// Notify once when the erasure is carried out, and once more when retention ends.
					if ($first || (int)$res['status'] === 3) {
						$notify($gid, (int)$res['status'], $first);
					}
				} finally {
					if ((int)$res['status'] === 3) {
						$this->clearRequestEmail($gid);
					}
				}
			}
			$processed++;
		}

		return ['processed' => $processed, 'immediate' => $immediate];
	}

	/**
	 * Build a complete Art. 15/20 access & portability export for a GDPR request (bound by customer_id or guest email).
	 *
	 * @param int $gdpr_id
	 *
	 * @return array<array-key, mixed>
	 */
	public function buildExportData(int $gdpr_id): array {
		$p = $this->prefix;
		$this->ensureSchema();
		$q = $this->db->query("SELECT * FROM `{$p}gdpr` WHERE `gdpr_id` = '" . (int)$gdpr_id . "' LIMIT 1");
		if (!$q->num_rows) {
			return [];
		}
		$g = $q->row;

		$binding = $this->bindSubjectAndRecords($gdpr_id);
		$cid = (int)$binding['customer_id'];
		$orderIds = $binding['order_ids'];
		$returnIds = $binding['return_ids'];

		$export = [
			'export_generated_utc' => gmdate('Y-m-d\TH:i:s\Z'),
			'gdpr_request'         => [
				'gdpr_id'      => (int)$g['gdpr_id'],
				'action'       => (string)$g['action'],
				'email'        => (string)$g['email'],
				'subject_type' => (string)$g['subject_type'],
				'date_added'   => (string)$g['date_added'],
				'deadline_at'  => (string)($g['deadline_at'] ?? ''),
			],
			'customer_profile' => null,
			'addresses'        => [],
			'orders'           => [],
			'returns'          => [],
			'reviews'          => [],
			'wishlists'        => [],
			'rewards'          => [],
			'transactions'     => [],
			'ips'              => [],
			'retained_records' => [],
			'gdpr_history'     => [],
		];

		if ($cid > 0) {
			$cq = $this->db->query("SELECT `customer_id`, `customer_group_id`, `store_id`, `firstname`, `lastname`, `email`, `telephone`, `custom_field`, `newsletter`, `status`, `date_added` FROM `{$p}customer` WHERE `customer_id` = '" . (int)$cid . "' LIMIT 1");
			if ($cq->num_rows) {
				$export['customer_profile'] = $cq->row;
			}

			$export['addresses'] = $this->db->query("SELECT `address_id`, `firstname`, `lastname`, `company`, `address_1`, `address_2`, `city`, `postcode`, `country_id`, `zone_id`, `custom_field` FROM `{$p}address` WHERE `customer_id` = '" . (int)$cid . "'")->rows;
			$export['reviews'] = $this->db->query("SELECT `review_id`, `product_id`, `author`, `text`, `rating`, `date_added` FROM `{$p}review` WHERE `customer_id` = '" . (int)$cid . "'")->rows;
			$export['wishlists'] = $this->db->query("SELECT `product_id`, `date_added` FROM `{$p}customer_wishlist` WHERE `customer_id` = '" . (int)$cid . "'")->rows;
			$export['rewards'] = $this->db->query("SELECT `order_id`, `description`, `points`, `date_added` FROM `{$p}customer_reward` WHERE `customer_id` = '" . (int)$cid . "'")->rows;
			$export['transactions'] = $this->db->query("SELECT `order_id`, `description`, `amount`, `date_added` FROM `{$p}customer_transaction` WHERE `customer_id` = '" . (int)$cid . "'")->rows;
			$export['ips'] = $this->db->query("SELECT `ip`, `date_added` FROM `{$p}customer_ip` WHERE `customer_id` = '" . (int)$cid . "'")->rows;

			$optional = [
				'activity'         => ['customer_activity', "SELECT `key`, `data`, `ip`, `date_added` FROM `{$p}customer_activity` WHERE `customer_id` = '" . (int)$cid . "'"],
				'account_history'  => ['customer_history', "SELECT `comment`, `date_added` FROM `{$p}customer_history` WHERE `customer_id` = '" . (int)$cid . "'"],
				'affiliate'        => ['customer_affiliate', "SELECT `company`, `website`, `tracking`, `payment_method`, `paypal`, `bank_name`, `bank_account_name`, `status`, `date_added` FROM `{$p}customer_affiliate` WHERE `customer_id` = '" . (int)$cid . "'"],
				'cart'             => ['cart', "SELECT `product_id`, `quantity`, `date_added` FROM `{$p}cart` WHERE `customer_id` = '" . (int)$cid . "'"],
				'searches'         => ['customer_search', "SELECT `keyword`, `ip`, `date_added` FROM `{$p}customer_search` WHERE `customer_id` = '" . (int)$cid . "'"],
				'article_comments' => ['article_comment', "SELECT `article_id`, `author`, `comment`, `rating`, `date_added` FROM `{$p}article_comment` WHERE `customer_id` = '" . (int)$cid . "'"],
			];
			foreach ($optional as $key => [$tbl, $sql]) {
				$chk = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape($p . $tbl) . "'");
				$export[$key] = $chk->num_rows ? $this->db->query($sql)->rows : [];
			}
		}

		foreach ($orderIds as $oid) {
			$oq = $this->db->query("SELECT `order_id`, `invoice_no`, `invoice_prefix`, `firstname`, `lastname`, `email`, `telephone`, `custom_field`, `payment_firstname`, `payment_lastname`, `payment_company`, `payment_address_1`, `payment_address_2`, `payment_city`, `payment_postcode`, `payment_country`, `payment_zone`, `payment_custom_field`, `shipping_firstname`, `shipping_lastname`, `shipping_company`, `shipping_address_1`, `shipping_address_2`, `shipping_city`, `shipping_postcode`, `shipping_country`, `shipping_zone`, `shipping_custom_field`, `total`, `currency_code`, `date_added` FROM `{$p}order` WHERE `order_id` = '" . (int)$oid . "' LIMIT 1");
			if ($oq->num_rows) {
				$ord = $oq->row;
				$ord['products'] = $this->db->query("SELECT `product_id`, `name`, `model`, `quantity`, `price`, `total`, `tax` FROM `{$p}order_product` WHERE `order_id` = '" . (int)$oid . "'")->rows;
				$ord['totals'] = $this->db->query("SELECT `code`, `title`, `value` FROM `{$p}order_total` WHERE `order_id` = '" . (int)$oid . "' ORDER BY `sort_order` ASC")->rows;
				$ord['history'] = $this->db->query("SELECT `order_status_id`, `comment`, `date_added` FROM `{$p}order_history` WHERE `order_id` = '" . (int)$oid . "' ORDER BY `date_added` ASC")->rows;
				$export['orders'][] = $ord;
			}
		}

		if ($returnIds) {
			$export['returns'] = $this->db->query("SELECT `return_id`, `order_id`, `product`, `model`, `quantity`, `comment`, `date_added` FROM `{$p}return` WHERE `return_id` IN (" . implode(',', array_map('intval', $returnIds)) . ")")->rows;
		}

		$export['retained_records'] = $this->db->query("SELECT `retained_id`, `record_type`, `record_id`, `category`, `retention_until`, `legal_basis`, `legal_hold`, `date_added` FROM `{$p}gdpr_retained_record` WHERE `gdpr_id` = '" . (int)$gdpr_id . "'")->rows;
		if (trim((string)$g['email']) !== '') {
			$export['gdpr_history'] = $this->db->query("SELECT `gdpr_id`, `action`, `status`, `date_added`, `verified_at`, `deadline_at`, `decision_reason` FROM `{$p}gdpr` WHERE `email` <> '' AND LOWER(`email`) = '" . $this->db->escape(strtolower((string)$g['email'])) . "' ORDER BY `gdpr_id` DESC")->rows;
		}

		return $export;
	}

	/* =====================================================================
	 * Export links, verification, rate limiting, and retention.
	 * ===================================================================== */

	/**
	 * Cloudflare published edge ranges.
	 * Source: https://www.cloudflare.com/ips-v4 and https://www.cloudflare.com/ips-v6
	 * Retrieved: 12/29/2026.
	 *   ips-v4 SHA-256 f02c6d83bc01ab0ae8577160e036d700c7455359bce054df884e5d7d9e4e9e7b
	 *   ips-v6 SHA-256 9e9d39e3e83bad00c4decafd53c63fa62029f3d95db68de937d2be28234ca0a9
	 * Used as the default trusted-proxy list (config_gdpr_trusted_proxies overrides it).
	 */
	public const CLOUDFLARE_RANGES = [
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
		'141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
		'197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
		'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
		'2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
	];

	/**
	 * Schema additions for export links and verification overrides (idempotent).
	 */
	private function ensureDecisionSchema(): void {
		$p = $this->prefix;
		$this->db->query("CREATE TABLE IF NOT EXISTS `{$p}gdpr_export_token` (
			`token_id` INT(11) NOT NULL AUTO_INCREMENT,
			`gdpr_id` INT(11) NOT NULL,
			`token_hash` VARCHAR(64) NOT NULL,
			`export_json` MEDIUMTEXT NOT NULL,
			`created_at` DATETIME NOT NULL,
			`expires_at` DATETIME NOT NULL,
			`revoked` TINYINT(1) NOT NULL DEFAULT 0,
			`download_count` INT(11) NOT NULL DEFAULT 0,
			`last_download_at` DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (`token_id`),
			UNIQUE KEY `uq_token_hash` (`token_hash`),
			KEY `idx_gdpr_id` (`gdpr_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `{$p}gdpr_audit_log` (
			`log_id` INT(11) NOT NULL AUTO_INCREMENT,
			`gdpr_id` INT(11) NOT NULL DEFAULT 0,
			`event` VARCHAR(48) NOT NULL,
			`admin_user_id` INT(11) NOT NULL DEFAULT 0,
			`admin_username` VARCHAR(64) NOT NULL DEFAULT '',
			`reason` TEXT NULL,
			`detail` VARCHAR(255) NOT NULL DEFAULT '',
			`date_added` DATETIME NOT NULL,
			PRIMARY KEY (`log_id`),
			KEY `idx_gdpr_id` (`gdpr_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function audit(int $gdpr_id, string $event, int $admin_user_id = 0, string $admin_username = '', string $reason = '', string $detail = ''): void {
		$p = $this->prefix;
		$this->db->query("INSERT INTO `{$p}gdpr_audit_log` SET `gdpr_id` = '" . (int)$gdpr_id . "', `event` = '" . $this->db->escape($event) . "', `admin_user_id` = '" . (int)$admin_user_id . "', `admin_username` = '" . $this->db->escape(substr($admin_username, 0, 64)) . "', `reason` = '" . $this->db->escape($reason) . "', `detail` = '" . $this->db->escape(substr($detail, 0, 255)) . "', `date_added` = NOW()");
	}

	/**
	 * A request counts as verified when the requester confirmed by email
	 * (verified_at set) or an admin recorded a "verified by other means" override.
	 * Rows confirmed before verified_at existed (status 1/2/3 with verified_at empty) count as verified
	 * only when their status shows they passed confirmation.
	 *
	 * @param array<array-key, mixed> $g
	 */
	public function isVerified(array $g): bool {
		if (!$g) {
			return false;
		}
		if (!empty($g['verified_at']) && $g['verified_at'] !== '0000-00-00 00:00:00') {
			return true;
		}
		if (in_array((int)$g['status'], [1, 2, 3], true)) {
			return true;
		}
		$p = $this->prefix;
		$o = $this->db->query("SELECT `log_id` FROM `{$p}gdpr_audit_log` WHERE `gdpr_id` = '" . (int)$g['gdpr_id'] . "' AND `event` = 'verified_by_other_means' LIMIT 1");

		return (bool)$o->num_rows;
	}

	/**
	 * Admin override "verified by other means". Requires a reason; logs who/when/reason.
	 * Moves an unverified (status 0) request to pending (status 1) and binds subject IDs.
	 *
	 * @param int    $gdpr_id
	 * @param string $reason
	 * @param int    $admin_user_id
	 * @param string $admin_username
	 *
	 * @return array<array-key, mixed>
	 */
	public function verifyByOtherMeans(int $gdpr_id, string $reason, int $admin_user_id, string $admin_username): array {
		$p = $this->prefix;
		$this->ensureSchema();
		$reason = trim($reason);
		if ($reason === '') {
			return ['ok' => false, 'error' => 'A reason is required to mark a request as verified by other means.'];
		}
		$q = $this->db->query("SELECT * FROM `{$p}gdpr` WHERE `gdpr_id` = '" . (int)$gdpr_id . "' LIMIT 1");
		if (!$q->num_rows) {
			return ['ok' => false, 'error' => 'GDPR request not found.'];
		}
		$g = $q->row;
		if ((int)$g['status'] !== 0) {
			return ['ok' => false, 'error' => 'Only unverified requests can be marked as verified by other means.'];
		}
		$this->db->query("UPDATE `{$p}gdpr` SET `status` = 1, `verified_at` = NOW(), `code` = '', `code_hash` = '' WHERE `gdpr_id` = '" . (int)$gdpr_id . "' AND `status` = 0");
		$this->bindSubjectAndRecords($gdpr_id);
		$this->audit($gdpr_id, 'verified_by_other_means', $admin_user_id, $admin_username, $reason, 'status 0 -> 1');

		return ['ok' => true];
	}

	/**
	 * Create a download token for a completed, verified export/portability request.
	 * Returns the plaintext token (only ever placed in the email) or '' if not eligible.
	 * The export JSON is snapshotted at issue time and stored in the database.
	 *
	 * @param int $gdpr_id
	 */
	public function issueExportToken(int $gdpr_id): string {
		$p = $this->prefix;
		$this->ensureSchema();
		$q = $this->db->query("SELECT * FROM `{$p}gdpr` WHERE `gdpr_id` = '" . (int)$gdpr_id . "' LIMIT 1");
		if (!$q->num_rows) {
			return '';
		}
		$g = $q->row;
		if (!in_array((string)$g['action'], ['export', 'portability'], true)) {
			return '';
		}
		if (!empty($g['export_invalidated'])) {
			$this->audit($gdpr_id, 'export_link_not_issued', 0, '', '', 'export invalidated by erasure');

			return '';
		}
		if (!$this->isVerified($g)) {
			$this->audit($gdpr_id, 'export_link_not_issued', 0, '', '', 'request not verified');

			return '';
		}
		$data = $this->buildExportData($gdpr_id);
		if (!$data) {
			return '';
		}
		$json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$token = bin2hex(random_bytes(32));
		$hash = $this->hashToken($token);
		// A newly issued link replaces any earlier link for the same request.
		$this->db->query("UPDATE `{$p}gdpr_export_token` SET `revoked` = 1 WHERE `gdpr_id` = '" . (int)$gdpr_id . "' AND `revoked` = 0");
		$this->db->query("INSERT INTO `{$p}gdpr_export_token` SET `gdpr_id` = '" . (int)$gdpr_id . "', `token_hash` = '" . $this->db->escape($hash) . "', `export_json` = '" . $this->db->escape((string)$json) . "', `created_at` = NOW(), `expires_at` = DATE_ADD(NOW(), INTERVAL 7 DAY), `revoked` = 0");
		$this->audit($gdpr_id, 'export_link_issued', 0, '', '', 'expires in 7 days');

		return $token;
	}

	/**
	 * Resolve a download token.
	 * Returns ['ok'=>true, 'json'=>..., 'gdpr_id'=>...] or ['ok'=>false, 'why'=>...].
	 *
	 * @param string $token
	 *
	 * @return array<array-key, mixed>
	 */
	public function resolveExportToken(string $token): array {
		$p = $this->prefix;
		$this->ensureSchema();
		if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
			return ['ok' => false, 'why' => 'invalid'];
		}
		$hash = $this->hashToken($token);
		$q = $this->db->query("SELECT t.*, g.`email`, g.`customer_id`, g.`status`, g.`action` FROM `{$p}gdpr_export_token` t LEFT JOIN `{$p}gdpr` g ON (g.`gdpr_id` = t.`gdpr_id`) WHERE t.`token_hash` = '" . $this->db->escape($hash) . "' LIMIT 1");
		if (!$q->num_rows) {
			return ['ok' => false, 'why' => 'invalid'];
		}
		$t = $q->row;
		$gid = (int)$t['gdpr_id'];
		if ((int)$t['revoked'] === 1) {
			$this->audit($gid, 'export_download_refused', 0, '', '', 'link replaced or revoked');

			return ['ok' => false, 'why' => 'revoked'];
		}
		$inv = $this->db->query("SELECT `export_invalidated` FROM `{$p}gdpr` WHERE `gdpr_id` = '" . $gid . "' LIMIT 1");
		if ($inv->num_rows && (int)$inv->row['export_invalidated'] === 1) {
			$this->audit($gid, 'export_download_refused', 0, '', '', 'export invalidated by erasure');

			return ['ok' => false, 'why' => 'revoked'];
		}
		if (strtotime((string)$t['expires_at']) < time()) {
			$this->audit($gid, 'export_download_refused', 0, '', '', 'link expired');

			return ['ok' => false, 'why' => 'expired'];
		}
		if ($t['action'] === null || (int)$t['status'] === -1) {
			$this->audit($gid, 'export_download_refused', 0, '', '', 'request missing or denied');

			return ['ok' => false, 'why' => 'revoked'];
		}
		// Disabled if the subject was erased after the link was issued.
		$cid = (int)$t['customer_id'];
		$email = strtolower(trim((string)$t['email']));
		$emailCond = ($email !== '') ? " OR (`email` <> '' AND LOWER(`email`) = '" . $this->db->escape($email) . "')" : '';
		$er = $this->db->query("SELECT `gdpr_id` FROM `{$p}gdpr` WHERE `action` = 'remove' AND `status` IN (2, 3) AND ((`customer_id` > 0 AND `customer_id` = '" . $cid . "')" . $emailCond . ") AND `gdpr_id` <> '" . $gid . "' LIMIT 1");
		if ($er->num_rows) {
			$this->audit($gid, 'export_download_refused', 0, '', '', 'subject erased');

			return ['ok' => false, 'why' => 'revoked'];
		}
		$this->db->query("UPDATE `{$p}gdpr_export_token` SET `download_count` = `download_count` + 1, `last_download_at` = NOW() WHERE `token_id` = '" . (int)$t['token_id'] . "'");
		$this->audit($gid, 'export_downloaded', 0, '', '', 'download #' . ((int)$t['download_count'] + 1));

		return ['ok' => true, 'json' => (string)$t['export_json'], 'gdpr_id' => $gid];
	}

	/**
	 * Trusted proxy list: config_gdpr_trusted_proxies (comma/space/newline separated CIDRs or IPs); default Cloudflare ranges.
	 *
	 * @return array<array-key, mixed>
	 */
	public function getTrustedProxies(): array {
		$cfg = $this->config->get('config_gdpr_trusted_proxies');
		// OpenCart Config::get() returns '' for a missing key, so unset and blank both mean the default list.
		// The explicit value "none" trusts no proxy (forwarded headers are then always ignored).
		if ($cfg === null) {
			return self::CLOUDFLARE_RANGES;
		}
		if (is_array($cfg)) {
			return array_values(array_filter(array_map('trim', $cfg)));
		}
		$cfg = trim((string)$cfg);
		if ($cfg === '') {
			return self::CLOUDFLARE_RANGES;
		}
		if (strtolower($cfg) === 'none') {
			return [];
		}

		return array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', $cfg) ?: [])));
	}

	/**
	 * @param string                  $ip
	 * @param array<array-key, mixed> $ranges
	 */
	public function ipInRanges(string $ip, array $ranges): bool {
		$bin = @inet_pton($ip);
		if ($bin === false) {
			return false;
		}
		foreach ($ranges as $r) {
			$r = trim((string)$r);
			if ($r === '') {
				continue;
			}
			$bits = null;
			if (strpos($r, '/') !== false) {
				[$net, $bitsStr] = explode('/', $r, 2);
				if (!ctype_digit($bitsStr)) {
					continue;
				}
				$bits = (int)$bitsStr;
			} else {
				$net = $r;
			}
			$nb = @inet_pton($net);
			if ($nb === false || strlen($nb) !== strlen($bin)) {
				continue;
			}
			$max = strlen($bin) * 8;
			if ($bits === null) {
				$bits = $max;
			}
			if ($bits < 0 || $bits > $max) {
				continue;
			}
			$bytes = intdiv($bits, 8);
			$rem = $bits % 8;
			if ($bytes > 0 && substr($bin, 0, $bytes) !== substr($nb, 0, $bytes)) {
				continue;
			}
			if ($rem > 0) {
				$mask = (0xFF << (8 - $rem)) & 0xFF;
				if ((ord($bin[$bytes]) & $mask) !== (ord($nb[$bytes]) & $mask)) {
					continue;
				}
			}

			return true;
		}

		return false;
	}

	/**
	 * Client address for the per-IP rate limit.
	 * Peer = PROXY_REMOTE_ADDR (real TCP peer when a proxy rewrote REMOTE_ADDR), else REMOTE_ADDR.
	 * Forwarded headers are used ONLY when the peer is inside the trusted-proxy list.
	 * Through a trusted proxy: CF-Connecting-IP if valid; otherwise walk X-Forwarded-For from the
	 * right, skipping trusted proxies, and take the first untrusted address.
	 *
	 * @param array<array-key, mixed> $server
	 */
	public function resolveClientIp(array $server): string {
		$peer = trim((string)($server['PROXY_REMOTE_ADDR'] ?? ''));
		if ($peer === '' || filter_var($peer, FILTER_VALIDATE_IP) === false) {
			$peer = trim((string)($server['REMOTE_ADDR'] ?? ''));
		}
		$trusted = $this->getTrustedProxies();
		if (!$trusted || !$this->ipInRanges($peer, $trusted)) {
			return $peer;
		}
		$cf = trim((string)($server['HTTP_CF_CONNECTING_IP'] ?? ''));
		if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP) !== false) {
			return $cf;
		}
		$xff = (string)($server['HTTP_X_FORWARDED_FOR'] ?? '');
		if ($xff !== '') {
			$parts = array_map('trim', explode(',', $xff));
			for ($i = count($parts) - 1; $i >= 0; $i--) {
				$cand = $parts[$i];
				if (filter_var($cand, FILTER_VALIDATE_IP) === false) {
					continue;
				}
				if ($this->ipInRanges($cand, $trusted)) {
					continue;
				}

				return $cand;
			}
		}

		return $peer;
	}

	/**
	 * Fiscal retention value is valid only as a whole number >= 1.
	 *
	 * @param mixed $v
	 */
	public static function validFiscalValue($v): bool {
		if (is_int($v)) {
			return $v >= 1;
		}
		if (!is_string($v)) {
			return false;
		}
		$v = trim($v);

		return preg_match('/^[0-9]+$/', $v) === 1 && (int)$v >= 1;
	}

	/**
	 * Check whether an erasure ledger entry already exists for a given gdpr_id.
	 * Used to distinguish an already-executed removal waiting on retention expiry from a pending request.
	 *
	 * @param int $gdpr_id
	 */
	public function hasLedgerEntry(int $gdpr_id): bool {
		$p = $this->prefix;
		$q = $this->db->query("SELECT `seq` FROM `{$p}gdpr_erasure_ledger` WHERE `gdpr_id` = '" . (int)$gdpr_id . "' LIMIT 1");

		return $q->num_rows > 0;
	}

	/**
	 * Check whether any erasure has ever been recorded in the ledger.
	 */
	public function hasAnyErasureLedgerEntry(): bool {
		$p = $this->prefix;
		$q = $this->db->query("SELECT `seq` FROM `{$p}gdpr_erasure_ledger` LIMIT 1");

		return $q->num_rows > 0;
	}

	/**
	 * Permanently invalidate export/portability requests that already existed for this subject.
	 * Must run before the removal row's email is cleared. Empty emails are never used as a match.
	 *
	 * @param int    $removal_id
	 * @param int    $customer_id
	 * @param string $email
	 * @param string $removal_date
	 */
	public function invalidateEarlierExports(int $removal_id, int $customer_id, string $email, string $removal_date): void {
		$p = $this->prefix;
		$email = strtolower(trim($email));
		$conds = [];
		if ($customer_id > 0) {
			$conds[] = "`customer_id` = '" . (int)$customer_id . "'";
		}
		if ($email !== '') {
			$conds[] = "LOWER(`email`) = '" . $this->db->escape($email) . "'";
		}
		if (!$conds) {
			return;
		}
		$q = $this->db->query("SELECT `gdpr_id` FROM `{$p}gdpr` WHERE `action` IN ('export', 'portability') AND `gdpr_id` <> '" . (int)$removal_id . "' AND (" . implode(' OR ', $conds) . ")");
		foreach ($q->rows as $row) {
			$eid = (int)$row['gdpr_id'];
			$this->db->query("UPDATE `{$p}gdpr` SET `export_invalidated` = 1 WHERE `gdpr_id` = '" . $eid . "'");
			$this->db->query("UPDATE `{$p}gdpr_export_token` SET `revoked` = 1, `export_json` = '' WHERE `gdpr_id` = '" . $eid . "'");
			$this->audit($eid, 'export_invalidated_by_erasure', 0, '', '', 'removal #' . (int)$removal_id);
		}
	}

	/**
	 * Clear the requester's email from a completed GDPR removal row after retention ends
	 * (and after any completion email has been sent).
	 *
	 * @param int $gdpr_id
	 */
	public function clearRequestEmail(int $gdpr_id): void {
		$p = $this->prefix;
		$this->db->query("UPDATE `{$p}gdpr` SET `email` = '' WHERE `gdpr_id` = '" . (int)$gdpr_id . "' AND `action` = 'remove' AND `status` = 3");
	}

	/**
	 * Return custom fields still set to 'erase' (used to warn admins before the first erasure).
	 *
	 * @param int $language_id
	 *
	 * @return array<array-key, mixed>
	 */
	public function getUnclassifiedCustomFields(int $language_id): array {
		$p = $this->prefix;
		$this->ensureSchema();
		$q = $this->db->query("SELECT cf.`custom_field_id`, cf.`location`, cfd.`name` FROM `{$p}custom_field` cf LEFT JOIN `{$p}custom_field_description` cfd ON (cf.`custom_field_id` = cfd.`custom_field_id` AND cfd.`language_id` = '" . (int)$language_id . "') WHERE (cf.`gdpr_retention` = 'erase' OR cf.`gdpr_retention` = '') ORDER BY cf.`sort_order` ASC, cf.`custom_field_id` ASC");

		return $q->rows;
	}

	/**
	 * Query retained records for the admin retained-records view.
	 *
	 * @param array<array-key, mixed> $filter
	 *
	 * @return array<array-key, mixed>
	 */
	public function getRetainedRecords(array $filter = []): array {
		$p = $this->prefix;
		$this->ensureSchema();
		$sql = "SELECT * FROM `{$p}gdpr_retained_record` WHERE 1 = 1";
		$sql .= $this->buildRetainedWhere($filter);
		$sql .= " ORDER BY `retained_id` DESC";
		$start = max(0, (int)($filter['start'] ?? 0));
		$limit = max(1, min(100, (int)($filter['limit'] ?? 20)));
		$sql .= " LIMIT " . $start . "," . $limit;

		return $this->db->query($sql)->rows;
	}

	/**
	 * @param array<array-key, mixed> $filter
	 */
	public function getTotalRetainedRecordsFiltered(array $filter = []): int {
		$p = $this->prefix;
		$this->ensureSchema();
		$sql = "SELECT COUNT(*) AS total FROM `{$p}gdpr_retained_record` WHERE 1 = 1";
		$sql .= $this->buildRetainedWhere($filter);
		$q = $this->db->query($sql);

		return (int)($q->row['total'] ?? 0);
	}

	/**
	 * @param int $retained_id
	 *
	 * @return array<array-key, mixed>
	 */
	public function getRetainedRecord(int $retained_id): array {
		$p = $this->prefix;
		$this->ensureSchema();
		$q = $this->db->query("SELECT * FROM `{$p}gdpr_retained_record` WHERE `retained_id` = '" . (int)$retained_id . "' LIMIT 1");

		return $q->num_rows ? $q->row : [];
	}

	/**
	 * @param array<array-key, mixed> $filter
	 *
	 * @return literal-string
	 */
	private function buildRetainedWhere(array $filter): string {
		$where = '';
		if (!empty($filter['filter_record_type'])) {
			$rt = (string)$filter['filter_record_type'];
			if (in_array($rt, ['invoice_snapshot', 'warranty_contact', 'return_snapshot'], true)) {
				$where .= " AND `record_type` = '" . $this->db->escape($rt) . "'";
			}
		}
		if (isset($filter['filter_order_id']) && $filter['filter_order_id'] !== '') {
			$oid = (int)$filter['filter_order_id'];
			$where .= " AND (`record_id` = '" . $oid . "' OR `snapshot_json` LIKE '%\"order_id\":" . $oid . "%')";
		}
		if (!empty($filter['filter_product'])) {
			$where .= " AND `snapshot_json` LIKE '%" . $this->db->escape(trim((string)$filter['filter_product'])) . "%'";
		}
		if (isset($filter['filter_store_id']) && $filter['filter_store_id'] !== '') {
			$where .= " AND `store_id` = '" . (int)$filter['filter_store_id'] . "'";
		}

		return $where;
	}
}
