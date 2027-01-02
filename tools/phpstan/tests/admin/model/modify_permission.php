<?php
/**
 * Examples for ModifyPermissionRule: a method of a model whose name says that it reads must not change anything
 */
class ModelModifyPermission extends Model {
	public function getItems() {
		$sql = "SELECT * FROM `example`";

		$sql .= " ORDER BY `title`";

		$this->db->query($sql);
	}

	public function deleteItems() {
		$sql = "DELETE FROM `example`";

		$this->db->query($sql);
	}

	public function getAndDelete() {
		$sql = "DELETE FROM `example`";

		$this->db->query($sql); // @phpstan-ignore opencart.modifyPermission

		$this->deleteItems(); // @phpstan-ignore opencart.modifyPermission
	}

	public function checkAndDelete() {
		$this->db->query("DELETE FROM `example`"); // @phpstan-ignore opencart.modifyPermission
	}
}
