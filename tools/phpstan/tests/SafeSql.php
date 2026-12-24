<?php

namespace Tools\PHPStan\Tests;

use Opencart\System\Library\DB;

/**
 * Examples for SafeSqlRule. PHPStan is the test runner: an example without a comment must not be reported, and PHPStan
 * also fails if an example with "phpstan-ignore" is no longer reported.
 */
class SafeSql {
	/**
	 * @param array<string, mixed> $data
	 */
	public function safe(DB $db, array $data, int $id): void {
		$db->query("SELECT * FROM `" . DB_PREFIX . "product`");
		$db->query("SELECT * FROM `product` WHERE `product_id` = '" . $id . "' AND `price` > " . (float)$data['price']);
		$db->query("UPDATE `product` SET `name` = '" . $db->escape((string)$data['name']) . "', `status` = '" . (isset($data['status']) ? (bool)$data['status'] : 0) . "'");
		$db->query("UPDATE `product` SET `image` = '" . (isset($data['image']) ? $db->escape((string)$data['image']) : '') . "'");
		$db->query("SELECT * FROM `product` WHERE `name` LIKE '%" . $db->escape((string)$data['name']) . "%'");
		$db->query("SELECT * FROM `product` WHERE `name` = '{$db->escape((string)$data['name'])}'");
		$db->query('SELECT * FROM `product` WHERE `name` = "' . $db->escape((string)$data['name']) . '"');
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public function safeInSteps(DB $db, array $data): void {
		$sql = "SELECT * FROM `product`";

		$implode = [];

		if (!empty($data['name'])) {
			$implode[] = "`name` = '" . $db->escape((string)$data['name']) . "'";
		}

		foreach ((array)$data['stores'] as $store_id) {
			$implode[] = "`store_id` = '" . (int)$store_id . "'";
		}

		if ($implode) {
			$sql .= " WHERE " . implode(" AND ", $implode);
		}

		$sort_data = [
			'name',
			'price'
		];

		if (isset($data['sort']) && in_array($data['sort'], $sort_data, true)) {
			$sql .= " ORDER BY " . $data['sort'];
		} else {
			$sql .= " ORDER BY `name`";
		}

		$db->query($sql);
		$db->query($sql . " LIMIT 1");
	}

	/**
	 * @param array<mixed> $ids
	 */
	public function safeNumbers(DB $db, array $ids): void {
		$implode = [];

		foreach ($ids as $id) {
			$implode[] = (int)$id;
		}

		$db->query("SELECT * FROM `product` WHERE `product_id` IN (" . implode(",", $implode) . ")");
	}

	public function safeFromMethod(DB $db, string $email): void {
		$db->query("SELECT * FROM `customer` WHERE " . $this->match($db, $email));
	}

	/**
	 * @return literal-string
	 */
	private function match(DB $db, string $email): string {
		return "`email` = '" . $db->escape($email) . "'";
	}

	/**
	 * @return literal-string
	 */
	public function unsafeMethod(string $email): string {
		return "`email` = '" . $email . "'"; // @phpstan-ignore opencart.unsafeSql
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public function unsafe(DB $db, array $data, string $name): void {
		$db->query($name); // @phpstan-ignore opencart.unsafeSql
		$db->query("SELECT * FROM `product` WHERE `name` = '" . $name . "'"); // @phpstan-ignore opencart.unsafeSql
		$db->query("SELECT * FROM `product` WHERE `name` = '$name'"); // @phpstan-ignore opencart.unsafeSql
		$db->query("SELECT * FROM `product` WHERE `name` = '" . addslashes($name) . "'"); // @phpstan-ignore opencart.unsafeSql
		$db->query("SELECT * FROM `product` WHERE `name` = '" . (string)$data['name'] . "' AND `status` = '" . (int)$data['status'] . "'"); // @phpstan-ignore opencart.unsafeSql
		$db->query("UPDATE `product` SET `image` = '" . (isset($data['image']) ? $db->escape((string)$data['image']) : $name) . "'"); // @phpstan-ignore opencart.unsafeSql
		$db->query("UPDATE `product` SET `image` = '" . (isset($data['image']) ? $data['image'] : '') . "'"); // @phpstan-ignore opencart.unsafeSql
		$db->query("SELECT * FROM `product` WHERE `name` = '" . trim($db->escape($name)) . "'"); // @phpstan-ignore opencart.unsafeSql
	}

	/**
	 * What escape() returns is only safe between quotes
	 */
	public function unsafeWithoutQuotes(DB $db, string $value): void {
		$db->query("SELECT * FROM `product` WHERE `product_id` = " . $db->escape($value)); // @phpstan-ignore opencart.unsafeSql
		$db->query("SELECT * FROM `product` WHERE `name` = 'a' AND `product_id` = " . $db->escape($value)); // @phpstan-ignore opencart.unsafeSql
		$db->query("SELECT * FROM `product` WHERE `name` = 'it\'s' AND `product_id` = " . $db->escape($value)); // @phpstan-ignore opencart.unsafeSql
		$db->query("SELECT * FROM `product` ORDER BY `" . $db->escape($value) . "`"); // @phpstan-ignore opencart.unsafeSql
		$db->query("SELECT * FROM `product` WHERE `name` = '" . $db->escape($value) . "' LIMIT " . $db->escape($value)); // @phpstan-ignore opencart.unsafeSql

		$close = "' AND `product_id` = ";

		$db->query("SELECT * FROM `product` WHERE `name` = '" . $close . $db->escape($value)); // @phpstan-ignore opencart.unsafeSql
		$db->query("SELECT * FROM `product` WHERE `name` = '" . ($value ? $close : '') . $db->escape($value)); // @phpstan-ignore opencart.unsafeSql

		$open = "`name` = '" . (int)$value;

		$db->query("SELECT * FROM `product` WHERE `status` = '" . $open . $db->escape($value)); // @phpstan-ignore opencart.unsafeSql

		$escaped = $db->escape($value);

		$db->query("SELECT * FROM `product` WHERE `product_id` = " . $escaped); // @phpstan-ignore opencart.unsafeSql
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public function unsafeInSteps(DB $db, array $data, string $name): void {
		$sql = "SELECT * FROM `product` WHERE `status` = '1'";

		if ($name) {
			$sql .= " AND `name` = '" . $name . "'";
		}

		$db->query($sql); // @phpstan-ignore opencart.unsafeSql

		$sql = $name;
		$sql .= " LIMIT 1";

		$db->query($sql); // @phpstan-ignore opencart.unsafeSql

		$implode = [];

		foreach ((array)$data['names'] as $value) {
			$implode[] = "`name` = '" . $db->escape((string)$value) . "'";
			$implode[] = "`model` = '" . $value . "'";
		}

		$db->query("SELECT * FROM `product` WHERE " . implode(" OR ", $implode)); // @phpstan-ignore opencart.unsafeSql
	}

	/**
	 * The rule cannot see what a closure gets
	 */
	public function unsafeClosure(DB $db, string $sql): void {
		$query = $db->query(...); // @phpstan-ignore opencart.unsafeSql

		$query($sql);
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public function unsafeSort(DB $db, array $data): void {
		$sql = "SELECT * FROM `product`";

		if (isset($data['sort'])) {
			$sql .= " ORDER BY " . $data['sort'];
		}

		$db->query($sql); // @phpstan-ignore opencart.unsafeSql
	}
}

/**
 * PHPStan believes a declared "literal-string", so the rule has to check it
 */
class SafeSqlProperty {
	/**
	 * @var literal-string
	 */
	private string $sql = '';
	/**
	 * @var array<string, literal-string>
	 */
	private array $statement = [];
	/**
	 * @var literal-string
	 */
	private static string $join = '';
	private string $name = '';

	public function safe(DB $db, int $id, string $name): void {
		$this->name = 'product ' . $id;
		$this->name = $name;

		$this->sql = "`product_id` = '" . $id . "'";
		$this->statement['price'] = "(SELECT `price` FROM `price` WHERE `product_id` = '" . $id . "')";

		$db->query("SELECT *, " . $this->statement['price'] . " FROM `product` " . self::$join . " WHERE " . $this->sql . " AND `name` = '" . $db->escape($this->name) . "'");
	}

	public function unsafe(string $name): void {
		$this->sql = "`name` = '" . $name . "'"; // @phpstan-ignore opencart.unsafeSql
		$this->statement['name'] = "`name` = '" . $name . "'"; // @phpstan-ignore opencart.unsafeSql
		self::$join = $name; // @phpstan-ignore opencart.unsafeSql
	}

	/**
	 * @return array{sql: literal-string, total: int}
	 */
	public function unsafeArray(string $name): array {
		return ['sql' => $name, 'total' => 1]; // @phpstan-ignore opencart.unsafeSql
	}

	/**
	 * @return array{sql: literal-string, total: int}
	 */
	public function safeArray(int $id): array {
		return ['sql' => "`product_id` = '" . $id . "'", 'total' => 1];
	}

	/**
	 * @param literal-string $sql
	 */
	public function unsafeParameter(DB $db, string $sql): void { // @phpstan-ignore opencart.unsafeSql
		$db->query($sql);
	}
}

/**
 * Some classes only say that their database is an object
 */
class SafeSqlObject {
	private object $db;

	public function __construct(object $db) {
		$this->db = $db;
	}

	public function safe(string $name): void {
		$this->db->query("SELECT * FROM `product` WHERE `name` = '" . $this->db->escape($name) . "'");
	}

	public function unsafe(string $name): void {
		$this->db->query("SELECT * FROM `product` WHERE `name` = '" . $name . "'"); // @phpstan-ignore opencart.unsafeSql
	}
}
