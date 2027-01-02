<?php
namespace Opencart\System\Library\Session;
/**
 * Class DB
 *
 * @package Opencart\System\Library\Session
 */
class DB {
	/**
	 * @var object
	 */
	private object $db;
	/**
	 * @var object
	 */
	private object $config;

	/**
	 * Constructor
	 *
	 * @param \Opencart\System\Engine\Registry $registry
	 */
	public function __construct(\Opencart\System\Engine\Registry $registry) {
		$this->db = $registry->get('db');
		$this->config = $registry->get('config');
	}

	/**
	 * Read
	 *
	 * @param string $session_id
	 *
	 * @return array<mixed>
	 */
	public function read(string $session_id): array {
		$query = $this->db->query("SELECT `data` FROM `" . DB_PREFIX . "session` WHERE `session_id` = '" . $this->db->escape($session_id) . "' AND `expire` > '" . $this->db->escape(gmdate('Y-m-d H:i:s')) . "'");

		if ($query->num_rows) {
			$data = json_decode($query->row['data'], true);

			return is_array($data) ? $data : [];
		} else {
			return [];
		}
	}

	/**
	 * Write
	 *
	 * @param string       $session_id
	 * @param array<mixed> $data
	 *
	 * @return bool
	 */
	public function write(string $session_id, array $data): bool {
		if ($session_id) {
			$this->db->query("REPLACE INTO `" . DB_PREFIX . "session` SET `session_id` = '" . $this->db->escape($session_id) . "', `data` = '" . $this->db->escape($data ? json_encode($data) : '') . "', `expire` = '" . $this->db->escape(gmdate('Y-m-d H:i:s', time() + $this->config->get('session_expire'))) . "'");
		}

		return true;
	}

	/**
	 * Change
	 *
	 * Changes a session and extends its time, but only if it still exists. No other request can change the session between
	 * the moment when its data is read and the moment when the new data is written.
	 *
	 * @param string                               $session_id
	 * @param callable(array<mixed>): array<mixed> $change     gets the data and returns the new data, it can be called more than once
	 *
	 * @return bool false if the session does not exist or could not be changed
	 */
	public function change(string $session_id, callable $change): bool {
		$expire = gmdate('Y-m-d H:i:s', time() + $this->config->get('session_expire'));

		// It only fails if another request has changed the session in between, so then try it again with the new data
		for ($i = 0; $i < 100; $i++) {
			$query = $this->db->query("SELECT `data` FROM `" . DB_PREFIX . "session` WHERE `session_id` = '" . $this->db->escape($session_id) . "'");

			if (!$query->num_rows) {
				return false;
			}

			$stored = (string)$query->row['data'];

			$data = json_decode($stored, true);
			$data = is_array($data) ? $data : [];

			$new = $change($data);

			if ($new === $data) {
				$this->db->query("UPDATE `" . DB_PREFIX . "session` SET `expire` = '" . $this->db->escape($expire) . "' WHERE `session_id` = '" . $this->db->escape($session_id) . "'");

				return true;
			}

			$this->db->query("UPDATE `" . DB_PREFIX . "session` SET `data` = '" . $this->db->escape($new ? json_encode($new) : '') . "', `expire` = '" . $this->db->escape($expire) . "' WHERE `session_id` = '" . $this->db->escape($session_id) . "' AND MD5(`data`) = '" . $this->db->escape(md5($stored)) . "'");

			if ($this->db->countAffected()) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Destroy
	 *
	 * @param string $session_id
	 *
	 * @return bool
	 */
	public function destroy(string $session_id): bool {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "session` WHERE `session_id` = '" . $this->db->escape($session_id) . "'");

		return true;
	}

	/**
	 * GC
	 *
	 * @return bool
	 */
	public function gc(): bool {
		if (round(mt_rand(1, $this->config->get('session_divisor') / $this->config->get('session_probability'))) == 1) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "session` WHERE `expire` < '" . $this->db->escape(gmdate('Y-m-d H:i:s', time())) . "'");
		}

		return true;
	}
}
