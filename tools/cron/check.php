<?php
/**
 * Checks that a cron job is only started once when it is due.
 *
 * The address of the cron jobs is public and cron.php can be started at the same
 * time, so two requests can be busy with the list of cron jobs. The real controller
 * and model are used here, with a table in memory instead of the database.
 *
 *   php tools/cron/check.php
 */
namespace Tools\Cron;

$root = dirname(__DIR__, 2);

date_default_timezone_set('UTC');

define('DB_PREFIX', 'oc_');

require $root . '/upload/system/engine/registry.php';
require $root . '/upload/system/engine/controller.php';
require $root . '/upload/system/engine/model.php';
require $root . '/upload/catalog/controller/cron/cron.php';
require $root . '/upload/catalog/model/setting/cron.php';

/**
 * The cron table, it only knows the queries of the model setting/cron
 */
class Table {
	/**
	 * @var array<int, array<string, string>>
	 */
	public array $rows = [];
	public ?\Closure $after_select = null;
	private int $affected = 0;

	public function query(string $sql): \stdClass {
		$result = new \stdClass();
		$result->rows = [];

		if (str_starts_with($sql, 'SELECT')) {
			$result->rows = $this->rows;

			$callback = $this->after_select;
			$this->after_select = null;

			if ($callback) {
				$callback();
			}
		} elseif (preg_match('/^UPDATE `oc_cron` SET `date_modified` = NOW\(\) WHERE (.+)$/', $sql, $match)) {
			preg_match_all("/`(\\w+)` = '([^']*)'/", $match[1], $conditions, PREG_SET_ORDER);

			$this->affected = 0;

			foreach ($this->rows as &$row) {
				foreach ($conditions as $condition) {
					if ($row[$condition[1]] !== $condition[2]) {
						continue 2;
					}
				}

				$row['date_modified'] = date('Y-m-d H:i:s');
				$this->affected++;
			}
		} else {
			throw new \Exception('Unknown query: ' . $sql);
		}

		return $result;
	}

	public function escape(string $value): string {
		return addslashes($value);
	}

	public function countAffected(): int {
		return $this->affected;
	}
}

/**
 * Writes down which cron jobs are started
 */
class Loader {
	/**
	 * @var array<int, string>
	 */
	public array $started = [];
	public ?\Closure $action = null;

	public function model(string $route): void {}

	public function controller(string $route, mixed ...$args): void {
		$this->started[] = $args[1];

		if ($this->action) {
			($this->action)($args[1]);
		}
	}
}

/**
 * Runs the cron jobs, $action is called for each job that is started and can start a second request
 *
 * @param array<string, array<int, string>> $jobs   code => status and date of the last start
 * @param ?\Closure                         $select second request after the first one has read the list
 * @param ?\Closure                         $action
 *
 * @return array{0: array<int, string>, 1: Table}
 */
function run(array $jobs, ?\Closure $select = null, ?\Closure $action = null): array {
	$table = new Table();
	$loader = new Loader();

	foreach ($jobs as $code => $job) {
		$table->rows[] = [
			'cron_id'       => (string)(count($table->rows) + 1),
			'code'          => $code,
			'cycle'         => 'day',
			'action'        => 'cron/' . $code,
			'status'        => $job[0],
			'date_added'    => '2014-09-25 14:40:00',
			'date_modified' => $job[1]
		];
	}

	$request = function() use ($table, $loader): void {
		$registry = new \Opencart\System\Engine\Registry();
		$registry->set('db', $table);
		$registry->set('model_setting_cron', new \Opencart\Catalog\Model\Setting\Cron($registry));
		$registry->set('load', $loader);

		(new \Opencart\Catalog\Controller\Cron\Cron($registry))->index();
	};

	if ($action) {
		$loader->action = fn (string $code) => $action($code, $request, $table);
	}

	if ($select) {
		$table->after_select = fn () => $select($request);
	}

	$request();

	return [$loader->started, $table];
}

$errors = 0;

/**
 * Check
 *
 * @param array<int, string> $started
 * @param array<int, string> $expected
 * @param string             $message
 *
 * @return void
 */
function check(array $started, array $expected, string $message): void {
	global $errors;

	sort($started);
	sort($expected);

	if ($started !== $expected) {
		echo $message . ': started ' . (implode(', ', $started) ?: 'nothing') . ' instead of ' . (implode(', ', $expected) ?: 'nothing') . "\n";

		$errors++;
	}
}

$old = date('Y-m-d H:i:s', time() - 90000);
$new = date('Y-m-d H:i:s', time() - 3600);
$due = ['currency' => ['1', $old], 'gdpr' => ['1', $old], 'subscription' => ['1', $old]];

// One request, and another one after it
[$started, $table] = run(['currency' => ['1', $old], 'gdpr' => ['1', $new], 'subscription' => ['0', $old]]);

check($started, ['currency'], 'only jobs that are due and enabled');

if ($table->rows[0]['date_modified'] <= $new || $table->rows[1]['date_modified'] !== $new || $table->rows[2]['date_modified'] !== $old) {
	echo "the date of the last start is wrong\n";

	$errors++;
}

[$started] = run($due, null, function(string $code, \Closure $request): void {
	if ($code == 'subscription') {
		$request();
	}
});

check($started, array_keys($due), 'second request during the last job');

// The first request still has the old list when the second one starts the other jobs
[$started] = run($due, null, function(string $code, \Closure $request): void {
	if ($code == 'currency') {
		$request();
	}
});

check($started, array_keys($due), 'second request during the first job');

[$started] = run($due, fn (\Closure $request) => $request());

check($started, array_keys($due), 'second request after the list was read');

// A job that is disabled while the jobs before it are running
[$started] = run($due, null, function(string $code, \Closure $request, Table $table): void {
	if ($code == 'currency') {
		$table->rows[2]['status'] = '0';
	}
});

check($started, ['currency', 'gdpr'], 'job disabled during the first job');

echo 'cron jobs checked, ' . $errors . ' errors' . "\n";

exit($errors ? 1 : 0);
