<?php
namespace Opencart\Catalog\Model\Account;
/**
 * Class Gdpr
 *
 * @package Opencart\Catalog\Model\Account
 */
class Gdpr extends \Opencart\System\Engine\Model {
	private function service(): \Opencart\System\Library\Gdpr {
		return new \Opencart\System\Library\Gdpr($this->db, $this->config);
	}

	/**
	 * Add Gdpr (stores only SHA-256 hash of single-use verification token + 24h expiry + 30d deadline).
	 *
	 * @param string $code
	 * @param string $email
	 * @param string $action
	 * @param string $order_ref
	 */
	public function addGdpr(string $code, string $email, string $action, string $order_ref = ''): int {
		$svc = $this->service();
		$svc->ensureSchema();

		$codeHash = $svc->hashToken($code);
		$expiresAt = date('Y-m-d H:i:s', time() + 86400);
		$deadlineAt = date('Y-m-d H:i:s', time() + (30 * 86400));

		// Bind customer_id if currently logged in and email matches, else 0 (resolved at confirmation)
		$customerId = 0;
		$subjectType = 'guest';
		if ($this->customer->isLogged() && strtolower((string)$this->customer->getEmail()) === strtolower(trim($email))) {
			$customerId = (int)$this->customer->getId();
			$subjectType = 'customer';
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "gdpr` SET `store_id` = '" . (int)$this->config->get('config_store_id') . "', `language_id` = '" . (int)$this->config->get('config_language_id') . "', `code` = '', `code_hash` = '" . $this->db->escape($codeHash) . "', `code_expires_at` = '" . $this->db->escape($expiresAt) . "', `deadline_at` = '" . $this->db->escape($deadlineAt) . "', `customer_id` = '" . (int)$customerId . "', `subject_type` = '" . $this->db->escape($subjectType) . "', `order_ref` = '" . $this->db->escape(substr($order_ref, 0, 64)) . "', `email` = '" . $this->db->escape(trim($email)) . "', `action` = '" . $this->db->escape($action) . "', `status` = 0, `date_added` = NOW()");

		return (int)$this->db->getLastId();
	}

	/**
	 * Refresh verification code hash & 24h expiry for an existing unverified request (without resetting deadline_at).
	 *
	 * @param int    $gdpr_id
	 * @param string $newCode
	 */
	public function refreshVerificationCode(int $gdpr_id, string $newCode): void {
		$svc = $this->service();
		$codeHash = $svc->hashToken($newCode);
		$expiresAt = date('Y-m-d H:i:s', time() + 86400);
		$this->db->query("UPDATE `" . DB_PREFIX . "gdpr` SET `code` = '', `code_hash` = '" . $this->db->escape($codeHash) . "', `code_expires_at` = '" . $this->db->escape($expiresAt) . "' WHERE `gdpr_id` = '" . (int)$gdpr_id . "' AND `status` = 0");
	}

	public function editStatus(int $gdpr_id, int $status): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "gdpr` SET `status` = '" . (int)$status . "' WHERE `gdpr_id` = '" . (int)$gdpr_id . "'");
	}

	/**
	 * Confirm a GDPR request via POST: marks status=1, invalidates single-use code, binds immutable IDs.
	 *
	 * @param int $gdpr_id
	 *
	 * @return array<array-key, mixed>
	 */
	public function confirmGdpr(int $gdpr_id): array {
		$svc = $this->service();
		$this->db->query("UPDATE `" . DB_PREFIX . "gdpr` SET `status` = 1, `code` = '', `code_hash` = '', `verified_at` = NOW() WHERE `gdpr_id` = '" . (int)$gdpr_id . "' AND `status` = 0");

		return $svc->bindSubjectAndRecords($gdpr_id);
	}

	/**
	 * @param int $gdpr_id
	 *
	 * @return array<array-key, mixed>
	 */
	public function getGdpr(int $gdpr_id): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "gdpr` WHERE `gdpr_id` = '" . (int)$gdpr_id . "'");

		return $query->row;
	}

	/**
	 * Lookup unverified request by hashed token (verifying 24h expiry). Supports legacy plaintext code fallback.
	 *
	 * @param string $code
	 */
	/**
	 * Lookup unverified request by verification code.
	 * Hashed codes AND legacy plaintext codes follow the same rules:
	 * single-use, and valid for 24 hours only. A code with no stored expiry is valid
	 * only until 24 hours after the request was made (date_added). Older codes are refused.
	 *
	 * @return array<array-key, mixed>
	 */
	public function getGdprByCode(string $code): array {
		if ($code === '') {
			return [];
		}
		$svc = $this->service();
		$svc->ensureSchema();
		$hash = $svc->hashToken($code);
		$fresh = "(`code_expires_at` >= NOW() OR (`code_expires_at` IS NULL AND `date_added` >= DATE_SUB(NOW(), INTERVAL 24 HOUR)))";
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "gdpr` WHERE `status` = 0 AND " . $fresh . " AND ((`code_hash` != '' AND `code_hash` = '" . $this->db->escape($hash) . "') OR (`code` != '' AND `code` = '" . $this->db->escape($code) . "')) LIMIT 1");

		return $query->row;
	}

	/**
	 * @param string $email
	 *
	 * @return array<array-key, mixed>
	 */
	public function getGdprsByEmail(string $email): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "gdpr` WHERE `email` <> '' AND LOWER(`email`) = '" . $this->db->escape(strtolower(trim($email))) . "'");

		return $query->rows;
	}

	/**
	 * @return array<array-key, mixed>
	 */
	public function getExpires(): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "gdpr` WHERE `status` = '2' AND `action` = 'remove' AND DATE_ADD(`date_added`, INTERVAL " . (int)$this->config->get('config_gdpr_limit') . " DAY) <= NOW()");

		return $query->rows;
	}

	/**
	 * @return array<array-key, mixed>
	 */
	public function getRemovals(): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "gdpr` WHERE `status` = '2' AND `action` = 'remove'");

		return $query->rows;
	}

	public function eraseCustomerData(string $email, int $customer_id = 0): void {
		// Thin wrapper delegating to unified GDPR service for backward compatibility
		$q = $this->db->query("SELECT `gdpr_id` FROM `" . DB_PREFIX . "gdpr` WHERE `email` <> '' AND LOWER(`email`) = '" . $this->db->escape(strtolower($email)) . "' AND `action` = 'remove' AND `status` IN (1, 2) ORDER BY `gdpr_id` DESC LIMIT 1");
		if ($q->num_rows) {
			$this->service()->processErasure((int)$q->row['gdpr_id']);
		}
	}

	public function getTotalRetainedRecords(string $email, int $customer_id = 0): int {
		$q = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "gdpr_retained_record` r INNER JOIN `" . DB_PREFIX . "gdpr` g ON (g.`gdpr_id` = r.`gdpr_id`) WHERE g.`email` <> '' AND LOWER(g.`email`) = '" . $this->db->escape(strtolower($email)) . "' AND (r.`legal_hold` = 1 OR r.`retention_until` > NOW())");

		return (int)($q->row['total'] ?? 0);
	}
}
