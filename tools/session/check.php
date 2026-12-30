<?php
/**
 * Checks that a session in a file ends when its lifetime is over.
 *
 * The file adaptor only removed old files in gc(), which runs at the end of
 * some requests. Until then an old session ID still opened the session, and
 * that request extended it again. The database and Redis adaptors do not
 * return a session whose time is over.
 *
 *   php tools/session/check.php
 */
namespace Tools\Session;

$root = dirname(__DIR__, 2) . '/upload/';

require $root . 'system/engine/registry.php';
require $root . 'system/engine/config.php';
require $root . 'system/engine/controller.php';
require $root . 'system/helper/general.php';
require $root . 'system/library/session.php';
require $root . 'system/library/session/file.php';
require $root . 'admin/controller/startup/session.php';

$directory = sys_get_temp_dir() . '/oc_session_' . bin2hex(random_bytes(8)) . '/';

mkdir($directory);

define('DIR_SESSION', $directory);

// The controller sends a cookie, that is not possible after the first message
ob_start();

$errors = 0;

/**
 * Check
 *
 * @param bool   $status
 * @param string $message
 *
 * @return void
 */
function check(bool $status, string $message): void {
	global $errors;

	if (!$status) {
		echo $message . "\n";

		$errors++;
	}
}

/**
 * Get Registry
 *
 * @param int    $expire
 * @param string $application
 *
 * @return \Opencart\System\Engine\Registry
 */
function getRegistry(int $expire, string $application = 'Catalog'): \Opencart\System\Engine\Registry {
	$config = new \Opencart\System\Engine\Config();
	$config->set('application', $application);
	$config->set('session_engine', 'file');
	$config->set('session_name', 'OCSESSID');
	$config->set('session_path', '/');
	$config->set('session_expire', $expire);

	// gc() must not remove the file, the check is about the time before it does
	$config->set('session_divisor', 1000000000);
	$config->set('session_probability', 1);

	$registry = new \Opencart\System\Engine\Registry();
	$registry->set('config', $config);

	return $registry;
}

/**
 * Create a session with an old file and return its ID
 *
 * @param int    $age
 * @param string $application
 *
 * @return string
 */
function createSession(int $age, string $application = 'Catalog'): string {
	$session = new \Opencart\System\Library\Session('file', getRegistry(3600, $application));

	$session_id = $session->start();

	$session->data['customer_id'] = 1;
	$session->close();

	touch(DIR_SESSION . 'sess_' . $session->getHash(), time() - $age);
	clearstatcache();

	return $session_id;
}

// The adaptor: 10 seconds before and after the end of the lifetime
foreach ([0 => true, 3590 => true, 3610 => false, 86400 => false] as $age => $expected) {
	$session_id = createSession($age);

	$session = new \Opencart\System\Library\Session('file', getRegistry(3600));
	$session->start($session_id);

	check(isset($session->data['customer_id']) === $expected, 'A session of 3600 seconds that was last used ' . $age . ' seconds ago is ' . ($expected ? 'not ' : '') . 'accepted');

	// The request must not extend a session whose time is over
	$session->close();
	clearstatcache();

	$session = new \Opencart\System\Library\Session('file', getRegistry(3600));
	$session->start($session_id);

	check(isset($session->data['customer_id']) === $expected, 'The next request with a session that was last used ' . $age . ' seconds ago is ' . ($expected ? 'not ' : '') . 'accepted');
}

// The same session ID can be used for a new session, without the old data
$session_id = createSession(3610);

$session = new \Opencart\System\Library\Session('file', getRegistry(3600));
$session->start($session_id);
$session->data['currency'] = 'EUR';
$session->close();
clearstatcache();

$session = new \Opencart\System\Library\Session('file', getRegistry(3600));
$session->start($session_id);

check($session->data === ['currency' => 'EUR'], 'A new session has the data of the one whose time is over');

// The admin has to use the lifetime of the settings page: [age, session_expire, config_session_expire, accepted]
foreach ([[7200, 86400, 3600, false], [100000, 86400, 200000, true], [3000, 86400, 3600, true], [100000, 86400, 0, false]] as [$age, $default, $setting, $expected]) {
	$session_id = createSession($age, 'Admin');

	$registry = getRegistry($default, 'Admin');
	$registry->get('config')->set('config_session_expire', $setting);

	$registry->set('request', new class($session_id) {
		/**
		 * @var array<string, string>
		 */
		public array $cookie = [];
		/**
		 * @var array<string, bool>
		 */
		public array $server = ['HTTPS' => true];

		/**
		 * Constructor
		 *
		 * @param string $session_id
		 */
		public function __construct(string $session_id) {
			$this->cookie['OCSESSID'] = $session_id;
		}
	});

	(new \Opencart\Admin\Controller\Startup\Session($registry))->index();

	check(isset($registry->get('session')->data['customer_id']) === $expected, 'An admin session of ' . ($setting ?: $default) . ' seconds that was last used ' . $age . ' seconds ago is ' . ($expected ? 'not ' : '') . 'accepted');
}

// The sessions write their files at the end of the script, so the directory is removed after that
register_shutdown_function(function(): void {
	array_map('unlink', (array)glob(DIR_SESSION . 'sess_*'));

	rmdir(DIR_SESSION);
});

if ($errors) {
	echo $errors . " error(s)\n";

	exit(1);
}

echo "The lifetime of the sessions is checked\n";
