<?php
namespace Opencart\Admin\Model\Sale;
/**
 * Class Withdrawal
 *
 * @package Opencart\Admin\Model\Sale
 */
class Withdrawal extends \Opencart\System\Engine\Model {
	/**
	 * @param int $start
	 * @param int $limit
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getWithdrawals(int $start = 0, int $limit = 20): array {
		if ($start < 0) {
			$start = 0;
		}

		if ($limit < 1) {
			$limit = 20;
		}

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "withdrawal` ORDER BY `withdrawal_id` DESC LIMIT " . (int)$start . "," . (int)$limit);

		$withdrawals = [];

		foreach ($query->rows as $row) {
			$row['lines'] = $this->getProducts((int)$row['withdrawal_id']);
			$withdrawals[] = $row;
		}

		return $withdrawals;
	}

	/**
	 * @return int
	 */
	public function getTotalWithdrawals(): int {
		$query = $this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "withdrawal`");

		return (int)$query->row['total'];
	}

	/**
	 * @param int $withdrawal_id
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getProducts(int $withdrawal_id): array {
		$query = $this->db->query("SELECT `order_product_id`, `name`, `quantity` FROM `" . DB_PREFIX . "withdrawal_product` WHERE `withdrawal_id` = '" . (int)$withdrawal_id . "' ORDER BY `withdrawal_product_id` ASC");

		return $query->rows;
	}
}
