<?php
class ModelToolBackup extends Model {
	private $tables;

	/**
	 * The tables that the user may back up and restore. Users, user groups, API keys and modifications decide who may do what in
	 * the admin, so they are only for a user who can reach every permission anyway. The settings need the permission for them.
	 */
	public function getTables() {
		$table_data = array();

		// Whoever knows a session ID is logged in with it, so a backup does not have the sessions
		$ignore = array('session', 'api_session');

		if (!$this->user->hasFullAccess()) {
			$ignore = array_merge($ignore, array('api', 'api_ip', 'modification', 'user', 'user_group', 'user_login'));

			if (!$this->user->hasPermission('modify', 'setting/setting')) {
				$ignore[] = 'setting';
			}
		}

		$query = $this->db->query("SHOW TABLES FROM `" . DB_DATABASE . "`");

		foreach ($query->rows as $result) {
			$table = reset($result);

			if ($table && utf8_substr($table, 0, strlen(DB_PREFIX)) == DB_PREFIX && !in_array(utf8_substr($table, strlen(DB_PREFIX)), $ignore)) {
				$table_data[] = $table;
			}
		}

		return $table_data;
	}

	/**
	 * May the user run this query of a backup? A user who can not reach every permission only gets the queries that backup()
	 * writes: for one of the tables above, and with nothing but fixed values.
	 */
	public function isAllowed($sql) {
		if ($this->user->hasFullAccess()) {
			return true;
		}

		if ($this->tables === null) {
			$this->tables = $this->getTables();
		}

		$value = "(?:NULL|'(?:[^'\\\\]++|\\\\.)*+')";

		if (!preg_match('/^(?:TRUNCATE TABLE `([^`]++)`|INSERT INTO `([^`]++)` \(`[^`]++`(?:, `[^`]++`)*+\) VALUES \(' . $value . '(?:, ' . $value . ')*+\))$/Ds', $sql, $match)) {
			return false;
		}

		return in_array(end($match), $this->tables, true);
	}

	public function backup($tables) {
		$output = '';

		$allowed = $this->getTables();

		foreach ($tables as $table) {
			if (in_array($table, $allowed)) {
				$output .= 'TRUNCATE TABLE `' . $table . '`;' . "\n\n";

				$query = $this->db->query("SELECT * FROM `" . $table . "`");

				foreach ($query->rows as $result) {
					// The cart of a customer gets the new session ID at the next visit
					if ($table == DB_PREFIX . 'cart') {
						$result['session_id'] = '';
					}

					$fields = '';

					foreach (array_keys($result) as $value) {
						$fields .= '`' . $value . '`, ';
					}

					$values = '';

					foreach (array_values($result) as $value) {
						if ($value !== null) {
							$value = str_replace(array('\\', "\x00", "\n", "\r", "\x1a", '\'', '"'), array('\\\\', '\0', '\n', '\r', '\Z', '\\\'', '\"'), $value);
							$values .= '\'' . $value . '\', ';
						} else {
							$values .= 'NULL, ';
						}
					}

					$output .= 'INSERT INTO `' . $table . '` (' . preg_replace('/, $/', '', $fields) . ') VALUES (' . preg_replace('/, $/', '', $values) . ');' . "\n";
				}

				$output .= "\n\n";
			}
		}

		return $output;
	}
}