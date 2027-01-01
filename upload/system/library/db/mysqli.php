<?php
namespace DB;
class MySQLi {
	private $connection;
	private $affected_rows = 0;
	private $insert_id = 0;

	public function __construct($hostname, $username, $password, $database, $port = '3306') {
		try {
			$mysqli = @new \MySQLi($hostname, $username, $password, $database, $port);
		} catch (\mysqli_sql_exception $e) {
			throw new \Exception('Error: Could not make a database link using ' . $username . '@' . $hostname . '!');
		}

		if (!$mysqli->connect_errno) {
			mysqli_report(MYSQLI_REPORT_ERROR);
			$this->connection = $mysqli;
//			$this->connection->report_mode = MYSQLI_REPORT_ERROR;
			$this->connection->set_charset('utf8mb4');
			$this->connection->query("SET SESSION sql_mode = 'NO_ZERO_IN_DATE,NO_ENGINE_SUBSTITUTION'");
		} else {
			throw new \Exception('Error: Could not make a database link using ' . $username . '@' . $hostname . '!');
		}
	}

	public function query($sql, $params = array()) {
		$this->affected_rows = 0;
		$this->insert_id = 0;

		if ($params) {
			return $this->queryPrepared($sql, $params);
		}

		$query = $this->connection->query($sql);

		if (!$this->connection->errno) {
			$this->affected_rows = $this->connection->affected_rows;
			$this->insert_id = $this->connection->insert_id;

			if ($query instanceof \mysqli_result) {
				$data = [];

				while ($row = $query->fetch_assoc()) {
					$data[] = $row;
				}

				$result = new \stdClass();
				$result->num_rows = $query->num_rows;
				$result->row = isset($data[0]) ? $data[0] : [];
				$result->rows = $data;

				$query->close();

				unset($data);

				return $result;
			} else {
				return true;
			}
		} else {
			throw new \Exception('Error: ' . $this->connection->error . '<br />Error No: ' . $this->connection->errno . '<br />' . $sql);
		}
	}

	private function queryPrepared($sql, array $params) {
		if (!array_is_list($params)) {
			throw new \InvalidArgumentException('DB\\MySQLi::query() only supports positional (?) parameters.');
		}

		try {
			$stmt = $this->connection->prepare($sql);
		} catch (\mysqli_sql_exception $e) {
			throw new \Exception('Error: ' . $e->getMessage() . '<br />Error No: ' . $e->getCode() . '<br />' . $sql, 0, $e);
		}

		if ($stmt === false) {
			throw new \Exception('Error: ' . $this->connection->error . '<br />Error No: ' . $this->connection->errno . '<br />' . $sql);
		}

		try {
			if ($stmt->param_count !== count($params)) {
				throw new \InvalidArgumentException('Parameter count mismatch: expected ' . $stmt->param_count . ', got ' . count($params) . '.');
			}

			$types = '';
			$values = [];

			foreach ($params as $value) {
				if (is_int($value)) {
					$types .= 'i';
					$values[] = $value;
				} elseif (is_float($value)) {
					$types .= 'd';
					$values[] = $value;
				} elseif (is_bool($value)) {
					$types .= 'i';
					$values[] = $value ? 1 : 0;
				} elseif ($value === null) {
					$types .= 's';
					$values[] = null;
				} elseif (is_string($value) || (is_object($value) && method_exists($value, '__toString'))) {
					$types .= 's';
					$values[] = (string)$value;
				} else {
					throw new \InvalidArgumentException('Unsupported parameter type: ' . gettype($value) . '.');
				}
			}

			if (!$stmt->bind_param($types, ...$values)) {
				throw new \Exception('Error: ' . $stmt->error . '<br />Error No: ' . $stmt->errno . '<br />' . $sql);
			}

			if (!$stmt->execute()) {
				throw new \Exception('Error: ' . $stmt->error . '<br />Error No: ' . $stmt->errno . '<br />' . $sql);
			}

			if ($stmt->field_count > 0) {
				$query = $stmt->get_result();

				if ($query === false) {
					throw new \Exception('Error: ' . $stmt->error . '<br />Error No: ' . $stmt->errno . '<br />' . $sql);
				}

				$data = [];

				while ($row = $query->fetch_assoc()) {
					$data[] = $row;
				}

				$this->affected_rows = $query->num_rows;
				$this->insert_id = 0;

				$result = new \stdClass();
				$result->num_rows = $query->num_rows;
				$result->row = isset($data[0]) ? $data[0] : [];
				$result->rows = $data;

				$query->close();

				unset($data);

				return $result;
			}

			$this->affected_rows = $stmt->affected_rows;
			$this->insert_id = $stmt->insert_id;

			return true;
		} catch (\mysqli_sql_exception $e) {
			throw new \Exception('Error: ' . $e->getMessage() . '<br />Error No: ' . $e->getCode() . '<br />' . $sql, 0, $e);
		} finally {
			$stmt->close();
		}
	}

	public function escape($value) {
		return $this->connection->real_escape_string(($value === null) ? '' : (string)$value);
	}

	public function countAffected() {
		return $this->affected_rows;
	}

	public function getLastId() {
		return $this->insert_id;
	}

	public function isConnected() {
		if ($this->connection) {
			return $this->connection->ping();
		} else {
			return false;
		}
	}

	/**
	 * __destruct
	 *
	 * Closes the DB connection when this object is destroyed.
	 *
	 */
	public function __destruct() {
		if ($this->connection) {
			$this->connection->close();

			$this->connection = '';
		}
	}
}
