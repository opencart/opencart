<?php
namespace Opencart\Admin\Model\Customer;
/**
 * Class Gdpr
 *
 * Unified GDPR admin model delegating retention & erasure to \Opencart\System\Library\Gdpr.
 *
 * @package Opencart\Admin\Model\Customer
 */
class Gdpr extends \Opencart\System\Engine\Model {
	public function service(): \Opencart\System\Library\Gdpr {
		return new \Opencart\System\Library\Gdpr($this->db, $this->config);
	}

	/**
	 * Return the GDPR service. Obtaining the service does not change data.
	 *
	 * @return \Opencart\System\Library\Gdpr
	 */
	public function getService(): \Opencart\System\Library\Gdpr {
		return $this->service();
	}

	public function editStatus(int $gdpr_id, int $status): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "gdpr` SET `status` = '" . (int)$status . "' WHERE `gdpr_id` = '" . (int)$gdpr_id . "'");
	}

	public function editDecisionReason(int $gdpr_id, string $reason): void {
		$this->service()->ensureSchema();
		$this->db->query("UPDATE `" . DB_PREFIX . "gdpr` SET `decision_reason` = '" . $this->db->escape(trim($reason)) . "' WHERE `gdpr_id` = '" . (int)$gdpr_id . "'");
	}

	public function deleteGdpr(int $gdpr_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "gdpr` WHERE `gdpr_id` = '" . (int)$gdpr_id . "'");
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
	 * @param array<array-key, mixed> $data
	 *
	 * @return array<array-key, mixed>
	 */
	public function getGdprs(array $data = []): array {
		$sql = "SELECT * FROM `" . DB_PREFIX . "gdpr`";
		$implode = [];
		if (!empty($data['filter_email'])) {
			$implode[] = "LCASE(`email`) LIKE '" . $this->db->escape(oc_strtolower($data['filter_email']) . '%') . "'";
		}
		if (!empty($data['filter_action'])) {
			$implode[] = "`action` = '" . $this->db->escape($data['filter_action']) . "'";
		}
		if (isset($data['filter_status']) && $data['filter_status'] !== '') {
			$implode[] = "`status` = '" . (int)$data['filter_status'] . "'";
		}
		if (!empty($data['filter_date_from'])) {
			$implode[] = "DATE(`date_added`) >= DATE('" . $this->db->escape((string)$data['filter_date_from']) . "')";
		}
		if (!empty($data['filter_date_to'])) {
			$implode[] = "DATE(`date_added`) <= DATE('" . $this->db->escape((string)$data['filter_date_to']) . "')";
		}
		if ($implode) {
			$sql .= " WHERE " . implode(" AND ", $implode);
		}
		$sql .= " ORDER BY `date_added` DESC";
		if (isset($data['start']) || isset($data['limit'])) {
			if (($data['start'] ?? 0) < 0) {
				$data['start'] = 0;
			}
			if (($data['limit'] ?? 20) < 1) {
				$data['limit'] = 20;
			}
			$sql .= " LIMIT " . (int)$data['start'] . "," . (int)$data['limit'];
		}
		$query = $this->db->query($sql);

		return $query->rows;
	}

	/**
	 * @param array<array-key, mixed> $data
	 */
	public function getTotalGdprs(array $data = []): int {
		$sql = "SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "gdpr`";
		$implode = [];
		if (!empty($data['filter_email'])) {
			$implode[] = "LCASE(`email`) LIKE '" . $this->db->escape(oc_strtolower($data['filter_email']) . '%') . "'";
		}
		if (!empty($data['filter_action'])) {
			$implode[] = "`action` = '" . $this->db->escape($data['filter_action']) . "'";
		}
		if (isset($data['filter_status']) && $data['filter_status'] !== '') {
			$implode[] = "`status` = '" . (int)$data['filter_status'] . "'";
		}
		if (!empty($data['filter_date_from'])) {
			$implode[] = "DATE(`date_added`) >= DATE('" . $this->db->escape((string)$data['filter_date_from']) . "')";
		}
		if (!empty($data['filter_date_to'])) {
			$implode[] = "DATE(`date_added`) <= DATE('" . $this->db->escape((string)$data['filter_date_to']) . "')";
		}
		if ($implode) {
			$sql .= " WHERE " . implode(" AND ", $implode);
		}
		$query = $this->db->query($sql);

		return (int)$query->row['total'];
	}

	public function eraseCustomerData(string $email, int $customer_id = 0): void {
		$q = $this->db->query("SELECT `gdpr_id` FROM `" . DB_PREFIX . "gdpr` WHERE `email` <> '' AND LOWER(`email`) = '" . $this->db->escape(strtolower($email)) . "' AND `action` = 'remove' AND `status` IN (1, 2) ORDER BY `gdpr_id` DESC LIMIT 1");
		if ($q->num_rows) {
			$this->service()->processErasure((int)$q->row['gdpr_id']);
		}
	}

	public function getTotalRetainedRecords(string $email, int $customer_id = 0): int {
		$this->service()->ensureSchema();
		$q = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "gdpr_retained_record` r INNER JOIN `" . DB_PREFIX . "gdpr` g ON (g.`gdpr_id` = r.`gdpr_id`) WHERE g.`email` <> '' AND LOWER(g.`email`) = '" . $this->db->escape(strtolower($email)) . "' AND (r.`legal_hold` = 1 OR r.`retention_until` > NOW())");

		return (int)($q->row['total'] ?? 0);
	}

	/**
	 * Delete Gdpr(s) By Store ID
	 *
	 * Delete gdprs by store records in the database.
	 *
	 * @param int $store_id primary key of the store record
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('customer/gdpr');
	 *
	 * $this->model_customer_gdpr->deleteGdprsByStoreId($store_id);
	 */
	public function deleteGdprsByStoreId(int $store_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "gdpr` WHERE `store_id` = '" . (int)$store_id . "'");
	}
}
