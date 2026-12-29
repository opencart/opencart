<?php

namespace Opencart\Catalog\Model\Account\Tests;

use Opencart\System\Engine\Model;

/**
 * Examples for CustomerOwnershipRule. PHPStan is the test runner: an example without a comment must not be reported, and
 * PHPStan also fails if an example with "phpstan-ignore" is no longer reported.
 */
class CustomerOwnership extends Model {
	public function safe(int $order_id): void {
		$this->db->query("SELECT * FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . (int)$order_id . "' AND `customer_id` = '" . (int)$this->customer->getId() . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "return` WHERE `customer_id`='" . $this->customer->getId() . "'");
		$this->db->query("SELECT `op`.* FROM `" . DB_PREFIX . "order_product` `op` INNER JOIN `" . DB_PREFIX . "order` `o` ON (`op`.`order_id` = `o`.`order_id`) WHERE `o`.`customer_id` = '" . (int)$this->customer->getId() . "'");
	}

	public function safeVariable(int $order_id): void {
		$sql = "SELECT * FROM `" . DB_PREFIX . "order`";

		$sql .= " WHERE `customer_id` = '" . (int)$this->customer->getId() . "'";

		$this->db->query($sql);
	}

	public function safeInsert(int $order_id): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "order_history` SET `order_id` = '" . (int)$order_id . "'");
	}

	public function safeOtherTable(int $order_status_id): void {
		$this->db->query("SELECT * FROM `" . DB_PREFIX . "order_status` WHERE `order_status_id` = '" . (int)$order_status_id . "'");
		$this->db->query("SELECT * FROM `" . DB_PREFIX . "return_reason`");
	}

	public function unsafeChild(int $order_id): void {
		// @phpstan-ignore opencart.customerOwnership
		$this->db->query("SELECT * FROM `" . DB_PREFIX . "order_product` WHERE `order_id` = '" . (int)$order_id . "'");
	}

	public function unsafeParameter(int $subscription_id, int $customer_id): void {
		// @phpstan-ignore opencart.customerOwnership
		$this->db->query("SELECT * FROM `" . DB_PREFIX . "subscription` WHERE `subscription_id` = '" . (int)$subscription_id . "' AND `customer_id` = '" . (int)$customer_id . "'");
	}

	public function unsafeVariable(int $return_id): void {
		$sql = "DELETE FROM `" . DB_PREFIX . "return_history` WHERE `return_id` = '" . (int)$return_id . "'";

		// @phpstan-ignore opencart.customerOwnership
		$this->db->query($sql);
	}

	public function unsafeJoin(int $order_id): void {
		// @phpstan-ignore opencart.customerOwnership
		$this->db->query("SELECT * FROM `" . DB_PREFIX . "order_total` `ot` LEFT JOIN `" . DB_PREFIX . "order` `o` ON (`ot`.`order_id` = `o`.`order_id`) WHERE `ot`.`order_id` = '" . (int)$order_id . "'");
	}
}
