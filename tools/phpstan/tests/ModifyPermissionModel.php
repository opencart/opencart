<?php

namespace Opencart\Admin\Model\Tests;

use Opencart\System\Engine\Model;

/**
 * Examples for ModifyPermissionRule, see ModifyPermission
 */
class ModifyPermissionModel extends Model {
	public function getItems(): void {
		$sql = "SELECT * FROM `notification`";

		$sql .= " ORDER BY `title`";

		$this->db->query($sql);
	}

	public function deleteItems(): void {
		$sql = "DELETE FROM `notification`";

		$this->db->query($sql);
	}

	public function getAndDelete(): void {
		$sql = "DELETE FROM `notification`";

		$this->db->query($sql); // @phpstan-ignore opencart.modifyPermission

		$this->deleteItems(); // @phpstan-ignore opencart.modifyPermission
	}
}
