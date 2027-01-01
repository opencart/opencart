<?php
class ModelAccountApi extends Model {
	public function login($username, $key) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "api` WHERE `username` = ? AND `key` = ? AND `status` = '1'", array($username, $key));

		return $query->row;
	}

	public function addApiSession($api_id, $session_id, $ip) {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "api_session` SET `api_id` = ?, `session_id` = ?, `ip` = ?, `date_added` = NOW(), `date_modified` = NOW()", array((int)$api_id, $session_id, $ip));

		return $this->db->getLastId();
	}

	public function getApiIps($api_id) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "api_ip` WHERE `api_id` = ?", array((int)$api_id));

		return $query->rows;
	}
}
