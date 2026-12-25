<?php
/**
 * Checks that a module instance can only be loaded and saved by its own module.
 *
 * editModule() and getModule() take the expected module code and match it in the
 * query, and every core module controller passes its own code. Without this, an
 * admin who may modify one module could overwrite an instance of another module
 * by posting its module_id, for example putting script into an HTML module.
 *
 *   php tools/module/check.php
 */
namespace Tools\Module;

$root = dirname(__DIR__, 2);
$errors = 0;

/**
 * Check
 *
 * @param string $file
 * @param string $pattern
 * @param int    $count
 * @param string $message
 *
 * @return void
 */
function check(string $file, string $pattern, int $count, string $message): void {
	global $root, $errors;

	$code = (string)file_get_contents($root . '/' . $file);

	if (preg_match_all($pattern, $code) !== $count) {
		echo $file . ' ' . $message . "\n";

		$errors++;
	}
}

$model = 'upload/admin/model/setting/module.php';

check($model, '/function editModule\(int \$module_id, array \$data, \?string \$code = null\)/', 1, 'editModule does not take the expected module code');
check($model, '/function getModule\(int \$module_id, \?string \$code = null\)/', 1, 'getModule does not take the expected module code');
check($model, '/AND `code` =/', 2, 'does not match the module code in both queries');

foreach (['banner', 'bestseller', 'blog', 'featured', 'html', 'latest', 'special'] as $module) {
	$file = 'upload/extension/opencart/admin/controller/module/' . $module . '.php';

	check($file, "/getModule\\(\\\$this->request->get\\['module_id'\\], 'opencart\\." . $module . "'\\)/", 1, 'does not pass its own code when loading the module');
	check($file, "/editModule\\(\\\$post_info\\['module_id'\\], \\\$post_info, 'opencart\\." . $module . "'\\)/", 1, 'does not pass its own code when saving the module');
}

echo 'module code checked, ' . $errors . ' errors' . "\n";

exit($errors ? 1 : 0);
