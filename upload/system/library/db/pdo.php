<?php
namespace DB;
final class PDO {
	private $connection = null;
	private $statement = null;

	public function __construct($hostname, $username, $password, $database, $port = '3306') {
		try {
			$options = array(
				\PDO::ATTR_PERSISTENT => false,
				\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
				\PDO::ATTR_EMULATE_PREPARES => false
			);

			if (defined('PDO::MYSQL_ATTR_MULTI_STATEMENTS')) {
				$options[\PDO::MYSQL_ATTR_MULTI_STATEMENTS] = false;
			}

			$this->connection = new \PDO(
				"mysql:host=" . $hostname . ";port=" . $port . ";dbname=" . $database . ";charset=utf8mb4",
				$username,
				$password,
				$options
			);
		} catch (\PDOException $e) {
			throw new \Exception('Failed to connect to database. Reason: \'' . $e->getMessage() . '\'');
		}

		$this->connection->exec("SET SQL_MODE = ''");
	}

	public function prepare($sql) {
		$this->statement = $this->connection->prepare($sql);
	}

	public function bindParam($parameter, $variable, $data_type = \PDO::PARAM_STR, $length = 0) {
		if ($length) {
			$this->statement->bindParam($parameter, $variable, $data_type, $length);
		} else {
			$this->statement->bindParam($parameter, $variable, $data_type);
		}
	}

	public function execute() {
		try {
			if ($this->statement && $this->statement->execute()) {
				$data = array();

				if ($this->statement->columnCount() > 0) {
					while ($row = $this->statement->fetch(\PDO::FETCH_ASSOC)) {
						$data[] = $row;
					}
				}

				$result = new \stdClass();
				$result->row = isset($data[0]) ? $data[0] : array();
				$result->rows = $data;
				$result->num_rows = $this->statement->columnCount() > 0 ? count($data) : $this->statement->rowCount();

				return $result;
			}
		} catch (\PDOException $e) {
			throw new \Exception('Error: ' . $e->getMessage() . ' Error Code : ' . $e->getCode());
		}

		$result = new \stdClass();
		$result->row = array();
		$result->rows = array();
		$result->num_rows = 0;

		return $result;
	}

	public function query($sql, $params = array()) {
		$this->statement = null;
		$result = false;

		try {
			if ($params) {
				$this->statement = $this->connection->prepare($sql);

				if ($this->statement) {
					$this->bindValues($this->statement, $params);

					if ($this->statement->execute()) {
						$result = $this->buildResult($this->statement);
					}
				}
			} else {
				// Use direct query() when no parameters are bound so utility/DDL statements
				// (e.g. SHOW TABLES, LOCK TABLES) work cleanly with ATTR_EMULATE_PREPARES = false.
				$this->statement = $this->connection->query($sql);

				if ($this->statement) {
					$result = $this->buildResult($this->statement);
				}
			}
		} catch (\PDOException $e) {
			throw new \Exception('Error: ' . $e->getMessage() . ' Error Code : ' . $e->getCode() . ' <br />' . $sql, 0, $e);
		}

		if ($result) {
			return $result;
		} else {
			$result = new \stdClass();
			$result->row = array();
			$result->rows = array();
			$result->num_rows = 0;

			return $result;
		}
	}

	private function buildResult(\PDOStatement $statement) {
		$data = array();

		if ($statement->columnCount() > 0) {
			while ($row = $statement->fetch(\PDO::FETCH_ASSOC)) {
				$data[] = $row;
			}
		}

		$result = new \stdClass();
		$result->row = isset($data[0]) ? $data[0] : array();
		$result->rows = $data;
		$result->num_rows = $statement->columnCount() > 0 ? count($data) : $statement->rowCount();

		return $result;
	}

	private function bindValues(\PDOStatement $statement, array $params) {
		$is_list = array_is_list($params);

		foreach ($params as $key => $value) {
			$param = $is_list ? ($key + 1) : $key;

			if ($value === null) {
				$statement->bindValue($param, null, \PDO::PARAM_NULL);
			} elseif (is_bool($value)) {
				$statement->bindValue($param, $value, \PDO::PARAM_BOOL);
			} elseif (is_int($value)) {
				$statement->bindValue($param, $value, \PDO::PARAM_INT);
			} elseif (is_float($value) || is_string($value) || (is_object($value) && method_exists($value, '__toString'))) {
				$statement->bindValue($param, (string)$value, \PDO::PARAM_STR);
			} else {
				throw new \InvalidArgumentException('Unsupported parameter type: ' . gettype($value) . '.');
			}
		}
	}

	public function escape($value) {
		$value = $value === null ? '' : (string)$value;
		$quoted = $this->connection->quote($value);

		if ($quoted !== false) {
			return substr($quoted, 1, -1);
		}

		return str_replace(array("\\", "\0", "\n", "\r", "\x1a", "'", '"'), array("\\\\", "\\0", "\\n", "\\r", "\\Z", "\'", '\"'), $value);
	}

	public function countAffected() {
		if ($this->statement) {
			return $this->statement->rowCount();
		} else {
			return 0;
		}
	}

	public function getLastId() {
		return $this->connection->lastInsertId();
	}

	public function isConnected() {
		if ($this->connection) {
			return true;
		} else {
			return false;
		}
	}

	public function __destruct() {
		$this->connection = null;
	}
}
