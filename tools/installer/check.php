<?php
/**
 * Checks that the metadata from install.json is escaped in the installer list.
 *
 * The templates have no automatic escaping, so the name, description and version of an
 * extension have to be escaped when the list is built, and its link may only be http or https.
 * The same fields are stripped of tags when they are saved, in both places that save them.
 *
 *   php tools/installer/check.php
 */
namespace Tools\Installer;

$root = dirname(__DIR__, 2);
$file = $root . '/upload/admin/controller/marketplace/installer.php';
$code = (string)file_get_contents($file);

$errors = 0;

/**
 * Check
 *
 * @param string $pattern
 * @param int    $count
 * @param string $message
 *
 * @return void
 */
function check(string $pattern, int $count, string $message): void {
	global $code, $errors;

	if (preg_match_all($pattern, $code) !== $count) {
		echo 'upload/admin/controller/marketplace/installer.php ' . $message . "\n";

		$errors++;
	}
}

foreach (['name', 'description', 'version', 'author'] as $field) {
	check("/'" . $field . "'\s*=>\s*strip_tags\(\\\$install_info\['" . $field . "'\]\)/", 2, 'does not strip tags from the ' . $field . ' in both places that save it');
	check("/'" . $field . "'\s*=>\s*\\\$install_info\['" . $field . "'\]/", 0, 'saves the ' . $field . ' without stripping tags');
}

check("/'link'\s*=>\s*preg_match\('\/\^https\?:/", 2, 'does not only keep http and https links in both places that save it');
check("/'link'\s*=>\s*\\\$install_info\['link'\]/", 0, 'saves the link without checking it');

foreach (['name', 'description', 'version'] as $field) {
	check("/\\\$result\['" . $field . "'\]\s*=\s*htmlspecialchars\(\\\$result\['" . $field . "'\], ENT_QUOTES, 'UTF-8'\)/", 1, 'does not escape the ' . $field . ' when the list is built');
}

check("/preg_match\('\/\^https\?:[^']*', \\\$result\['link'\]\)/", 1, 'does not only show http and https links in the list');
check("/\\\$link\s*=\s*htmlspecialchars\(\\\$result\['link'\], ENT_QUOTES, 'UTF-8'\)/", 1, 'does not escape the link when the list is built');
check("/\\\$link\s*=\s*\\\$result\['link'\];/", 0, 'shows the link without escaping it');

echo 'installer metadata checked, ' . $errors . ' errors' . "\n";

exit($errors ? 1 : 0);
