<?php
namespace DB;
class PgSQL {
	private $connection;
	private $affected_rows = 0;

	public function __construct($hostname, $username, $password, $database, $port = '') {
		if (!$port) {
			$port = '5432';
		}

		try {
			$pg = @pg_connect('host=' . $hostname . ' port=' . $port . ' user=' . $username . ' password=' . $password . ' dbname=' . $database . ' options=\'--client_encoding=UTF8\' ');
		} catch (\Exception $e) {
			throw new \Exception('Error: Could not make a database link using ' . $username . '@' . $hostname);
		}

		if ($pg) {
			$this->connection = $pg;
			pg_query($this->connection, "SET CLIENT_ENCODING TO 'UTF8'");
			pg_query($this->connection, "SET standard_conforming_strings = on");
		}
	}

	public function query($sql, $params = array()): \stdClass {
		$this->affected_rows = 0;

		if ($params) {
			if (!array_is_list($params)) {
				throw new \InvalidArgumentException('DB\\PgSQL::query() only supports positional (?) parameters.');
			}

			list($pg_sql, $placeholder_count) = self::translatePlaceholders($sql);

			if ($placeholder_count !== count($params)) {
				throw new \InvalidArgumentException('Parameter count mismatch: expected ' . $placeholder_count . ', got ' . count($params) . '.');
			}

			$pg_params = [];

			foreach ($params as $value) {
				if ($value === null) {
					$pg_params[] = null;
				} elseif (is_bool($value)) {
					$pg_params[] = $value ? 't' : 'f';
				} elseif (is_int($value) || is_float($value) || is_string($value) || (is_object($value) && method_exists($value, '__toString'))) {
					$pg_params[] = (string)$value;
				} else {
					throw new \InvalidArgumentException('Unsupported parameter type: ' . gettype($value) . '.');
				}
			}

			$resource = pg_query_params($this->connection, $pg_sql, $pg_params);
		} else {
			$resource = pg_query($this->connection, $sql);
		}

		if ($resource === false) {
			throw new \Exception('Error: ' . pg_last_error($this->connection) . '<br/>' . $sql);
		}

		$this->affected_rows = pg_affected_rows($resource);

		$data = [];

		while ($result = pg_fetch_assoc($resource)) {
			$data[] = $result;
		}

		pg_free_result($resource);

		$query = new \stdClass();
		$query->row = $data[0] ?? [];
		$query->rows = $data;
		$query->num_rows = count($data);

		return $query;
	}

	/**
	 * Translates positional `?` placeholders outside string literals, quoted identifiers,
	 * dollar-quoted strings, and SQL comments into PostgreSQL `$1, $2, ...` parameters.
	 *
	 * @param	string	$sql
	 *
	 * @return	array{0: string, 1: int}
	 */
	public static function translatePlaceholders($sql) {
		$length = strlen($sql);
		$output = '';
		$count = 0;
		$i = 0;

		while ($i < $length) {
			$ch = $sql[$i];

			// PostgreSQL C-style escape string literal: E'...' / e'...'
			if (($ch === 'E' || $ch === 'e') && ($i + 1) < $length && $sql[$i + 1] === "'") {
				$prev = $i > 0 ? $sql[$i - 1] : '';

				if ($prev === '' || (!ctype_alnum($prev) && $prev !== '_' && $prev !== '$')) {
					$output .= $ch . "'";
					$i += 2;

					while ($i < $length) {
						$c = $sql[$i];
						$output .= $c;

						if ($c === '\\' && ($i + 1) < $length) {
							$output .= $sql[$i + 1];
							$i += 2;
							continue;
						}

						if ($c === "'") {
							if (($i + 1) < $length && $sql[$i + 1] === "'") {
								$output .= "'";
								$i += 2;
								continue;
							}

							$i++;
							break;
						}

						$i++;
					}

					continue;
				}
			}

			// Standard single-quoted string literal (only '' escapes a quote)
			if ($ch === "'") {
				$output .= $ch;
				$i++;

				while ($i < $length) {
					$c = $sql[$i];
					$output .= $c;

					if ($c === "'") {
						if (($i + 1) < $length && $sql[$i + 1] === "'") {
							$output .= "'";
							$i += 2;
							continue;
						}

						$i++;
						break;
					}

					$i++;
				}

				continue;
			}

			// Double-quoted identifier (supports "" escapes)
			if ($ch === '"') {
				$output .= $ch;
				$i++;

				while ($i < $length) {
					$c = $sql[$i];
					$output .= $c;

					if ($c === '"') {
						if (($i + 1) < $length && $sql[$i + 1] === '"') {
							$output .= '"';
							$i += 2;
							continue;
						}

						$i++;
						break;
					}

					$i++;
				}

				continue;
			}

			// Line comment: -- ... (\n or \r)
			if ($ch === '-' && ($i + 1) < $length && $sql[$i + 1] === '-') {
				$end_pos = strcspn($sql, "\r\n", $i + 2);
				$line_end = $i + 2 + $end_pos;

				if ($line_end >= $length) {
					$output .= substr($sql, $i);
					break;
				}

				$output .= substr($sql, $i, $line_end - $i + 1);
				$i = $line_end + 1;
				continue;
			}

			// Block comment: /* ... */ (supports nesting as PostgreSQL does)
			if ($ch === '/' && ($i + 1) < $length && $sql[$i + 1] === '*') {
				$depth = 1;
				$output .= '/*';
				$i += 2;

				while ($i < $length && $depth > 0) {
					if ($sql[$i] === '/' && ($i + 1) < $length && $sql[$i + 1] === '*') {
						$depth++;
						$output .= '/*';
						$i += 2;
					} elseif ($sql[$i] === '*' && ($i + 1) < $length && $sql[$i + 1] === '/') {
						$depth--;
						$output .= '*/';
						$i += 2;
					} else {
						$output .= $sql[$i];
						$i++;
					}
				}

				continue;
			}

			// Dollar-quoted string literal: $tag$...$tag$ (only when not preceded by an identifier char)
			if ($ch === '$') {
				$prev = $i > 0 ? $sql[$i - 1] : '';

				if ($prev === '' || (!ctype_alnum($prev) && $prev !== '_' && $prev !== '$')) {
					if (preg_match('/\$(?:[A-Za-z_][A-Za-z0-9_]*)?\$/A', $sql, $match, 0, $i)) {
						$tag = $match[0];
						$tag_len = strlen($tag);
						$end = strpos($sql, $tag, $i + $tag_len);

						if ($end === false) {
							$output .= substr($sql, $i);
							break;
						}

						$output .= substr($sql, $i, $end - $i + $tag_len);
						$i = $end + $tag_len;
						continue;
					}

					if (preg_match('/\$[1-9][0-9]*/A', $sql, $num_match, 0, $i)) {
						throw new \InvalidArgumentException('Cannot mix positional ? and numbered $n parameters in DB\\PgSQL::query().');
					}
				}
			}

			if ($ch === '?') {
				$count++;
				$output .= '$' . $count;
				$i++;
				continue;
			}

			$output .= $ch;
			$i++;
		}

		return array($output, $count);
	}

	public function escape($value) {
		return pg_escape_string($this->connection, $value === null ? '' : (string)$value);
	}

	public function countAffected() {
		return $this->affected_rows;
	}

	public function isConnected() {
		if (pg_connection_status($this->connection) == PGSQL_CONNECTION_OK) {
			return true;
		} else {
			return false;
		}
	}

	public function getLastId() {
		$query = $this->query('SELECT LASTVAL() AS "id"');

		return $query->row['id'];
	}

	public function __destruct() {
		if ($this->connection) {
			pg_close($this->connection);

			$this->connection = '';
		}
	}
}
