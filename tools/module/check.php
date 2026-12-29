<?php
/**
 * Checks that a module instance can only be loaded and saved by its own module.
 *
 * The setting/module model derives the expected module code from the route
 * (extension/<extension>/module/<code>) and matches it in the query, so no
 * module controller has to pass it. Without this, an admin who may modify one
 * module could load or overwrite an instance of another module by posting its
 * module_id, for example putting script into an HTML module. Routes that are
 * not a module page, such as the layout editor, are left as they were.
 *
 *   php tools/module/check.php
 */
namespace Opencart\System\Engine;

class Registry {
	private array $data = [];

	public function set(string $key, object $value): void {
		$this->data[$key] = $value;
	}

	public function has(string $key): bool {
		return isset($this->data[$key]);
	}

	public function get(string $key): object {
		return $this->data[$key];
	}
}

class Model {
	protected Registry $registry;

	public function __construct(Registry $registry) {
		$this->registry = $registry;
	}

	public function __get(string $key): object {
		return $this->registry->get($key);
	}

	public function __isset(string $key): bool {
		return $this->registry->has($key);
	}
}

namespace Tools\Module;

define('DB_PREFIX', 'oc_');

class DB {
	public array $queries = [];

	public function query(string $sql): object {
		$this->queries[] = $sql;

		return (object)['row' => ['setting' => '{"name":"Test"}'], 'rows' => []];
	}

	public function escape(string $value): string {
		return addslashes($value);
	}
}

class Request {
	public array $get = [];
}

require dirname(__DIR__, 2) . '/upload/admin/model/setting/module.php';

$errors = 0;

function check(string $route, string $method, string $expected, bool $match = true): void {
	global $errors;

	$db = new DB();
	$request = new Request();
	$request->get['route'] = $route;

	$registry = new \Opencart\System\Engine\Registry();
	$registry->set('db', $db);
	$registry->set('request', $request);

	$model = new \Opencart\Admin\Model\Setting\Module($registry);

	if ($method == 'getModule') {
		$model->getModule(5);
	} else {
		$model->editModule(5, ['name' => 'Test']);
	}

	$sql = $db->queries[0] ?? '';

	if (str_contains($sql, $expected) !== $match) {
		echo $route . ' ' . $method . ' does not match ' . $expected . ': ' . $sql . "\n";

		$errors++;
	}
}

check('extension/opencart/module/banner', 'getModule', "`module_id` = '5' AND `code` = 'opencart.banner'");
check('extension/opencart/module/html.save', 'editModule', "`module_id` = '5' AND `code` = 'opencart.html'");
check('design/layout', 'getModule', 'AND `code`', false);
check('marketplace/extension', 'editModule', 'AND `code`', false);

echo 'module code checked, ' . $errors . ' errors' . "\n";

exit($errors ? 1 : 0);
