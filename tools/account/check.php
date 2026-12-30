<?php
/**
 * Checks that nobody can open an account page without the login check.
 *
 * Every account page has to ask account/login.validate itself, and the loader
 * returns an exception object if it can't call that method. In an if this
 * object is true, so the page was open. startup/account asks for all pages and
 * only accepts true.
 *
 * The check calls every public method of the account controllers with the real
 * loader, first startup/account and then the page, like the framework does it.
 *
 *   php tools/account/check.php
 */
namespace Tools\Account;

$root = dirname(__DIR__, 2) . '/upload/';

define('APPLICATION', 'Catalog');
define('DB_PREFIX', 'oc_');
define('DIR_APPLICATION', $root . 'catalog/');
define('DIR_IMAGE', $root . 'image/');
define('DIR_SYSTEM', $root . 'system/');

foreach (['HTTP_SERVER', 'DB_DRIVER', 'DB_HOSTNAME', 'DB_USERNAME', 'DB_PASSWORD', 'DB_DATABASE', 'DB_PORT'] as $constant) {
	define($constant, $constant == 'HTTP_SERVER' ? 'https://localhost/' : '');
}

require $root . 'system/engine/autoloader.php';
require $root . 'system/helper/general.php';
require $root . 'system/helper/validation.php';

$autoloader = new \Opencart\System\Engine\Autoloader();
$autoloader->register('Opencart\Catalog', DIR_APPLICATION);
$autoloader->register('Opencart\System', DIR_SYSTEM);

// After the check the pages run into the parts of a store that are missing here, only the check matters
set_error_handler(fn (): bool => true);

/**
 * Redirect
 */
class Redirect extends \Exception {}

/**
 * Response
 */
class Response extends \Opencart\System\Library\Response {
	public function redirect(string $url, int $status = 302): void {
		throw new Redirect($url);
	}
}

/**
 * Event
 *
 * Does what a modification does whose copy of account/login can't be loaded.
 */
class Event extends \Opencart\System\Engine\Event {
	public bool $broken = false;

	public function trigger(string $event, array $args = []) {
		if ($this->broken && $event == 'controller/account/login.validate/before') {
			$args[0] = 'extension/ocmod/' . $args[0];
		}

		return '';
	}
}

/**
 * Open
 *
 * @param string $route
 * @param string $token  customer token of the request, empty if the customer is not logged in
 * @param bool   $broken account/login can't be loaded
 * @param bool   $json   the request is sent by a script which expects JSON
 * @param bool   $page   call the page if startup/account lets the request through
 *
 * @return string 'open', 'error' for the error page, or the address of a redirect and the page to go back to after the login
 */
function open(string $route, string $token = '', bool $broken = false, bool $json = false, bool $page = true): string {
	global $log;

	$_GET = ['route' => $route, 'customer_token' => $token];
	$_POST = [];
	$_SERVER['HTTP_ACCEPT'] = $json ? 'application/json, text/javascript, */*; q=0.01' : 'text/html, */*; q=0.01';

	$registry = new \Opencart\System\Engine\Registry();

	$config = new \Opencart\System\Engine\Config();
	$config->addPath(DIR_SYSTEM . 'config/');
	$config->load('catalog');
	$config->set('application', 'Catalog');
	$config->set('config_language', 'en-gb');
	$config->set('config_affiliate_status', true);

	$event = new Event($registry);
	$event->broken = $broken;

	$log = new class () {
		public array $messages = [];

		public function write(string $message): void {
			$this->messages[] = $message;
		}
	};

	$registry->set('config', $config);
	$registry->set('event', $event);
	$registry->set('log', $log);
	$registry->set('factory', new \Opencart\System\Engine\Factory($registry));
	$registry->set('load', new \Opencart\System\Engine\Loader($registry));
	$registry->set('request', new \Opencart\System\Library\Request());
	$registry->set('response', new Response());
	$registry->set('url', new \Opencart\System\Library\Url(HTTP_SERVER));
	$registry->set('document', new \Opencart\System\Library\Document());

	$language = new \Opencart\System\Library\Language('en-gb');
	$language->addPath(DIR_APPLICATION . 'language/');

	$registry->set('language', $language);

	$registry->set('session', new class ($token) {
		public array $data = [];

		public function __construct(string $token) {
			if ($token) {
				$this->data['customer_token'] = 'right';
			}
		}
	});

	$registry->set('customer', new class ($token) {
		public function __construct(private string $token) {}

		public function isLogged(): bool {
			return (bool)$this->token;
		}

		public function getId(): int {
			return $this->token ? 1 : 0;
		}

		public function logout(): void {}
	});

	$registry->set('db', new class () {
		public function query(string $sql): object {
			return (object)['row' => [], 'rows' => [], 'num_rows' => 0];
		}

		public function escape(string $value): string {
			return addslashes($value);
		}
	});

	$args = [];
	$action = new \Opencart\System\Engine\Action($route);

	try {
		if (in_array('startup/account', $config->get('action_pre_action'))) {
			$result = (new \Opencart\System\Engine\Action('startup/account'))->execute($registry, $args);

			if ($result instanceof \Opencart\System\Engine\Action) {
				$action = $result;
				$page = true;
			} elseif ($result instanceof \Exception) {
				return 'error';
			}
		}

		if ($page) {
			$action->execute($registry, $args);
		}
	} catch (Redirect $e) {
		return $e->getMessage() . ' from ' . ($registry->get('session')->data['redirect'] ?? '');
	} catch (\Throwable $e) {
		return 'open';
	}

	$output = json_decode($registry->get('response')->getOutput(), true);

	return isset($output['redirect']) ? 'JSON ' . $output['redirect'] . ' from ' . ($registry->get('session')->data['redirect'] ?? '') : 'open';
}

/**
 * Check
 *
 * @param bool   $result
 * @param string $message
 *
 * @return void
 */
function check(bool $result, string $message): void {
	global $total, $errors;

	$total++;

	if (!$result) {
		echo $message . "\n";

		$errors++;
	}
}

$total = 0;
$errors = 0;

// Everybody may open these
$public = [
	'account/authorize',
	'account/authorize.confirm',
	'account/authorize.reset',
	'account/authorize.save',
	'account/authorize.send',
	'account/authorize.unlock',
	'account/custom_field',
	'account/forgotten',
	'account/forgotten.confirm',
	'account/forgotten.password',
	'account/forgotten.reset',
	'account/login',
	'account/login.login',
	'account/login.token',
	'account/login.validate',
	'account/logout',
	'account/register',
	'account/register.register',
	'account/returns.add',
	'account/returns.save',
	'account/returns.success',
	'account/success',
	'account/wishlist.add',
	'account/wishlist.remove'
];

$routes = [];

foreach (glob(DIR_APPLICATION . 'controller/account/*.php') as $file) {
	$controller = 'account/' . basename($file, '.php');

	preg_match_all('/^\tpublic function (\w+)\(/m', (string)file_get_contents($file), $matches);

	foreach ($matches[1] as $method) {
		$routes[] = $controller . ($method == 'index' ? '' : '.' . $method);
	}
}

$login = 'https://localhost/index.php?route=account/login&language=en-gb';

foreach (array_diff($routes, $public) as $route) {
	foreach (['' => 'without a login', 'wrong' => 'with a wrong customer token'] as $token => $name) {
		check(str_contains(open($route, $token), $login), $route . ' is open ' . $name);
	}

	foreach (['' => 'without a login', 'right' => 'with a login'] as $token => $name) {
		check(open($route, $token, true) == 'error', $route . ' is open ' . $name . ' if account/login.validate can\'t be loaded');
	}

	check(open($route, 'right', false, false, false) == 'open', $route . ' is closed with a login');
}

// The scripts of these pages expect the address of the login page as JSON, the others a redirect
$scripts = [
	'account/address.delete',
	'account/address.save',
	'account/affiliate.save',
	'account/edit.save',
	'account/newsletter.save',
	'account/password.save',
	'account/subscription.cancel',
	'account/tracking.autocomplete'
];

foreach (array_merge($scripts, ['account/account', 'account/address.list', 'account/order.info']) as $route) {
	$json = in_array($route, $scripts);

	check(open($route, '', false, $json) == ($json ? 'JSON ' : '') . $login . ' from https://localhost/index.php?route=' . explode('.', $route)[0] . '&amp;language=en-gb', $route . ' has another answer without a login');
}

foreach ($public as $route) {
	check(in_array($route, $routes), $route . ' is not a page any more');
	check(open($route, '', false, false, false) == 'open', $route . ' is closed without a login');
}

// A page that does not ask, for example from a modification
check(str_contains(open('account/example'), $login), 'A page that does not ask account/login.validate is open');

foreach (['', 'common/home', 'product/product', 'account', 'accounts/example', 'extension/example/account/example'] as $route) {
	check(open($route, '', false, false, false) == 'open', 'The route "' . $route . '" is not an account page, but it is closed');
}

open('account/order', '', true);

check((bool)$log->messages, 'Nothing is in the error log if account/login.validate can\'t be loaded');

echo count($routes) . ' account pages checked, ' . $errors . ' of ' . $total . ' checks failed' . "\n";

exit($errors ? 1 : 0);
