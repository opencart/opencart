<?php
/**
 * Checks that Twig debug mode is off by default.
 *
 * With debug on, the debug extension and its dump() function are loaded on every store,
 * including production stores.
 *
 *   php tools/twig/check-debug.php
 */
namespace Tools\Twig;

$root = dirname(__DIR__, 2);
$file = $root . '/upload/system/library/template/twig.php';
$code = (string)file_get_contents($file);

$errors = 0;

if (!preg_match("/'debug'\s*=>\s*false/", $code)) {
	echo 'upload/system/library/template/twig.php does not turn Twig debug mode off' . "\n";

	$errors++;
}

if (preg_match("/'debug'\s*=>\s*true/", $code)) {
	echo 'upload/system/library/template/twig.php turns Twig debug mode on' . "\n";

	$errors++;
}

if (!preg_match("/if\s*\(\s*\\\$config\['debug'\]\s*\)\s*\{\s*\\\$twig->addExtension\(new \\\\Twig\\\\Extension\\\\DebugExtension\(\)\);/", $code)) {
	echo 'upload/system/library/template/twig.php loads the debug extension without checking the debug setting' . "\n";

	$errors++;
}


// Behavioural check: render a template through the store's Twig library. With
// debug on, the debug extension makes dump() available to templates; with it
// off, dump() must not work, while a plain template still renders.
require $root . '/upload/system/storage/vendor/autoload.php';
require $root . '/upload/system/library/template/escape.php';
require $root . '/upload/system/library/template/policy.php';
require $root . '/upload/system/library/template/twig.php';

if (!defined('DIR_OPENCART')) {
	define('DIR_OPENCART', $root . '/upload/');
}

$cache = sys_get_temp_dir() . '/opencart-twig-check-' . getmypid() . '/';

if (!defined('DIR_CACHE')) {
	define('DIR_CACHE', $cache);
}

if (!is_dir($cache . 'template')) {
	mkdir($cache . 'template', 0777, true);
}

$template = new \Opencart\System\Library\Template\Twig();
$template->addPath(DIR_OPENCART . 'catalog/view/template/');

if ($template->render('check_debug_plain', ['name' => 'store'], 'hello {{ name }}') !== 'hello store') {
	echo "a plain template does not render\n";

	$errors++;
}

$dumped = '';

try {
	ob_start();

	$dumped = $template->render('check_debug_dump', [], "{{ dump('debug-marker') }}");

	$dumped .= (string)ob_get_clean();
} catch (\Throwable $e) {
	ob_end_clean();
}

if (str_contains($dumped, 'debug-marker')) {
	echo "dump() is available to templates, so Twig debug mode is on\n";

	$errors++;
}

echo 'Twig debug setting checked, ' . $errors . ' errors' . "\n";

exit($errors ? 1 : 0);
