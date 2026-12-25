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

echo 'Twig debug setting checked, ' . $errors . ' errors' . "\n";

exit($errors ? 1 : 0);
