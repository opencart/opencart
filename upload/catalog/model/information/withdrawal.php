<?php
namespace Opencart\Catalog\Model\Information;
/**
 * Class Withdrawal
 *
 * @package Opencart\Catalog\Model\Information
 */
class Withdrawal extends \Opencart\System\Engine\Model {
	/**
	 * Match an order by its id and the email stored on that order.
	 *
	 * A wrong id and a wrong email both return an empty array.
	 *
	 * @param int    $order_id
	 * @param string $email
	 *
	 * @return array<string, mixed>
	 */
	public function getOrder(int $order_id, string $email): array {
		if ($order_id < 1 || $email === '') {
			return [];
		}

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . (int)$order_id . "' AND `order_status_id` > '0'");

		if (!$query->num_rows || !hash_equals(oc_strtolower((string)$query->row['email']), oc_strtolower($email))) {
			return [];
		}

		return $query->row;
	}

	/**
	 * Order lines that can be withdrawn.
	 *
	 * @param int $order_id
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getOrderProducts(int $order_id): array {
		$query = $this->db->query("SELECT `order_product_id`, `name`, `quantity` FROM `" . DB_PREFIX . "order_product` WHERE `order_id` = '" . (int)$order_id . "' AND `quantity` > '0' ORDER BY `order_product_id` ASC");

		$products = [];

		foreach ($query->rows as $row) {
			$products[] = [
				'order_product_id' => (int)$row['order_product_id'],
				'name'             => (string)$row['name'],
				'quantity'         => (int)$row['quantity']
			];
		}

		return $products;
	}

	/**
	 * Keep only quantities that belong to the order and do not exceed the quantity ordered.
	 *
	 * @param int                  $order_id
	 * @param array<string, mixed> $posted
	 * @param bool                 $all
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function choose(int $order_id, array $posted, bool $all): array {
		$catalog = [];

		foreach ($this->getOrderProducts($order_id) as $product) {
			$catalog[$product['order_product_id']] = $product;
		}

		if ($catalog === []) {
			return [];
		}

		if ($all) {
			return array_values($catalog);
		}

		$chosen = [];

		foreach ($posted as $order_product_id => $quantity) {
			$order_product_id = (int)$order_product_id;
			$quantity = (int)$quantity;

			if ($quantity < 1) {
				continue;
			}

			if (!isset($catalog[$order_product_id]) || $quantity > $catalog[$order_product_id]['quantity']) {
				return [];
			}

			$chosen[] = [
				'order_product_id' => $order_product_id,
				'name'             => $catalog[$order_product_id]['name'],
				'quantity'         => $quantity
			];
		}

		return $chosen;
	}

	/**
	 * Store the declaration and the chosen lines.
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return int
	 */
	public function addWithdrawal(array $data): int {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "withdrawal` SET `store_id` = '" . (int)$data['store_id'] . "', `order_id` = '" . (int)$data['order_id'] . "', `language_id` = '" . (int)$data['language_id'] . "', `declaration` = '" . $this->db->escape((string)$data['declaration']) . "', `customer_notified` = '0', `store_notified` = '0', `date_added` = '" . $this->db->escape((string)$data['date_added']) . "'");

		$withdrawal_id = (int)$this->db->getLastId();

		foreach ($data['lines'] as $line) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "withdrawal_product` SET `withdrawal_id` = '" . $withdrawal_id . "', `order_product_id` = '" . (int)$line['order_product_id'] . "', `name` = '" . $this->db->escape((string)$line['name']) . "', `quantity` = '" . (int)$line['quantity'] . "'");
		}

		return $withdrawal_id;
	}

	/**
	 * Record whether the acknowledgement mails were accepted by the mail engine.
	 *
	 * @param int $withdrawal_id
	 * @param int $customer_notified
	 * @param int $store_notified
	 *
	 * @return void
	 */
	public function editNotified(int $withdrawal_id, int $customer_notified, int $store_notified): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "withdrawal` SET `customer_notified` = '" . (int)$customer_notified . "', `store_notified` = '" . (int)$store_notified . "' WHERE `withdrawal_id` = '" . (int)$withdrawal_id . "'");
	}
}
