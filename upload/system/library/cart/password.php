<?php
namespace Cart;
/**
 * Makes and checks the values of the password columns of the customer and user tables.
 *
 * All methods take the password as it comes from the request, where & " < > are entities.
 */
class Password {
	private $db;

	public function __construct($db) {
		$this->db = $db;
	}

	/**
	 * Returns the value to store. Where the column is still too short, because the upgrade did not run yet, the
	 * database would cut the result of password_hash() and lock the account, so there the old format is kept.
	 */
	public function hash($table, $password, $salt) {
		$this->assertIdentifier($table, 'table');

		$query = $this->db->query("SELECT CHARACTER_MAXIMUM_LENGTH AS `length` FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'password'", array($table));

		$text = html_entity_decode($password, ENT_QUOTES, 'UTF-8');

		// password_hash() does not accept a NUL byte. It ignores all that follows the first 72 bytes, so there a password and a longer one could be the same.
		if ($query->num_rows && $query->row['length'] >= 255 && strlen($text) < 72 && strpos($text, "\0") === false) {
			return password_hash($text, PASSWORD_DEFAULT);
		}

		return sha1($salt . sha1($salt . sha1($password)));
	}

	/**
	 * Reduces the result of a query to the first row that has this password, and replaces an old hash.
	 */
	public function login($table, $key, $query, $password) {
		$this->assertIdentifier($table, 'table');
		$this->assertIdentifier($key, 'key');

		$rows = array();

		foreach ($query->rows as $row) {
			if ($this->verify($password, $row)) {
				if (password_needs_rehash($row['password'], PASSWORD_DEFAULT)) {
					$hash = $this->hash($table, $password, $row['salt']);

					if (password_get_info($hash)['algo']) {
						// Only if the password was not changed in the meantime
						$this->db->query("UPDATE `" . $table . "` SET password = ? WHERE `" . $key . "` = ? AND password = ?", array($hash, (int)$row[$key], $row['password']));

						// That took a moment, the account can have another password or be disabled by now
						$row = $this->db->query("SELECT * FROM `" . $table . "` WHERE `" . $key . "` = ? AND status = '1'", array((int)$row[$key]))->row;

						if (!$row || !$this->verify($password, $row)) {
							continue;
						}
					}
				}

				$rows[] = $row;

				break;
			}
		}

		// A refusal without this work would come sooner and show that the account does not exist
		if (!$rows && !password_get_info($query->row['password'] ?? '')['algo']) {
			password_hash('', PASSWORD_DEFAULT);
		}

		$query->rows = $rows;
		$query->row = $rows ? $rows[0] : array();
		$query->num_rows = count($rows);

		return $query;
	}

	/**
	 * Empties the result of a query if the password is not the one the session was started with.
	 */
	public function session($query, $session, $key) {
		if ($query->num_rows) {
			$hash = hash('sha256', $query->row['password']);

			// A session without a hash was started before this check and gets one
			if (hash_equals($session->data[$key] ?? $hash, $hash)) {
				$session->data[$key] = $hash;
			} else {
				$query->rows = array();
				$query->row = array();
				$query->num_rows = 0;
			}
		}

		return $query;
	}

	/**
	 * Checks if this is the password of a row, which has the columns password and salt.
	 */
	public function verify($password, $row) {
		if (password_get_info($row['password'])['algo']) {
			$text = html_entity_decode($password, ENT_QUOTES, 'UTF-8');

			// password_verify() ignores a NUL byte and all that follows it
			return strpos($text, "\0") === false && password_verify($text, $row['password']);
		}

		// Old formats. The database compared them without case and without the spaces at the end.
		$hash = strtolower(rtrim($row['password'], ' '));

		return hash_equals(sha1($row['salt'] . sha1($row['salt'] . sha1($password))), $hash) || hash_equals(md5($password), $hash);
	}

	private function assertIdentifier($identifier, $name) {
		if (!is_string($identifier) || !preg_match('/^[A-Za-z0-9_]+$/D', $identifier)) {
			throw new \InvalidArgumentException('Invalid SQL identifier for ' . $name . '.');
		}
	}
}
