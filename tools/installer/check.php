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


// Behavioural check: run the installer list with stubbed registry services
// and a stored extension whose metadata contains markup and a javascript:
// link, as a package uploaded before the escaping was added could have left
// in the database. The list data handed to the template must be escaped and
// the link dropped, while a normal https link is kept, escaped.
require $root . '/upload/system/engine/registry.php';
require $root . '/upload/system/engine/controller.php';
require $root . '/upload/admin/controller/marketplace/installer.php';

$storage = sys_get_temp_dir() . '/opencart-installer-check-' . getmypid() . '/';

if (!is_dir($storage . 'marketplace')) {
	mkdir($storage . 'marketplace', 0777, true);
}

if (!defined('DIR_STORAGE')) {
	define('DIR_STORAGE', $storage);
}

$registry = new \Opencart\System\Engine\Registry();

$load = new class {
	/** @var array<string, mixed> */
	public array $view_data = [];

	public function language(string $route): void {
	}

	public function model(string $route): void {
	}

	public function controller(string $route, array $data = []): string {
		return '';
	}

	public function view(string $route, array $data = []): string {
		$this->view_data = $data;

		return '';
	}
};
$registry->set('load', $load);
$registry->set('language', new class {
	public function get(string $key): string {
		return match ($key) {
			'date_format_short' => 'Y-m-d',
			'text_pagination' => '%d to %d of %d (%d Pages)',
			default => $key
		};
	}
});
$registry->set('request', new class {
	/** @var array<string, mixed> */
	public array $get = [];
	/** @var array<string, mixed> */
	public array $post = [];
});
$registry->set('model_setting_extension', new class {
	/** @var array<int, array<string, mixed>> */
	public array $added = [];

	/** @return array<string, mixed> */
	public function getInstallByCode(string $code): array {
		return [];
	}

	public function addInstall(array $data): void {
		$this->added[] = $data;
	}

	/** @return array<int, array<string, mixed>> */
	public function getInstalls(array $data): array {
		return [
			['extension_install_id' => 1, 'extension_id' => 0, 'extension_download_id' => 0, 'name' => '<script>alert(1)</script>', 'description' => '"><img src=x onerror=alert(1)>', 'code' => 'evil', 'version' => '<b>1.0</b>', 'author' => 'Evil', 'link' => 'javascript:alert(1)', 'status' => 0, 'date_added' => '2026-01-01 00:00:00'],
			['extension_install_id' => 2, 'extension_id' => 0, 'extension_download_id' => 0, 'name' => 'Good', 'description' => 'Fine', 'code' => 'good', 'version' => '1.0', 'author' => 'Good', 'link' => 'https://example.com/?a="b"', 'status' => 0, 'date_added' => '2026-01-01 00:00:00']
		];
	}

	public function getTotalInstalls(array $data): int {
		return 2;
	}
});
$registry->set('config', new class {
	public function get(string $key): int {
		return 10;
	}
});
$registry->set('url', new class {
	public function link(string $route, string $args = '', bool $js = false): string {
		return 'link:' . $route;
	}
});
$registry->set('session', new class {
	/** @var array<string, mixed> */
	public array $data = ['user_token' => 'token'];
});

// A package found in the marketplace directory is saved from its install.json:
// the metadata must be stripped of tags and a non-http link dropped.
if (extension_loaded('zip')) {
	$zip = new \ZipArchive();
	$zip->open($storage . 'marketplace/evil.ocmod.zip', \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
	$zip->addFromString('install.json', json_encode(['name' => '<script>alert(1)</script>Name', 'description' => '<b>Desc</b>', 'version' => '<i>1.0</i>', 'author' => '<u>Evil</u>', 'link' => 'javascript:alert(1)']));
	$zip->close();
}

(new \Opencart\Admin\Controller\Marketplace\Installer($registry))->getList();

$extensions = $load->view_data['extensions'] ?? [];

if (($extensions[0]['name'] ?? '') !== '&lt;script&gt;alert(1)&lt;/script&gt;'
	|| ($extensions[0]['description'] ?? '') !== '&quot;&gt;&lt;img src=x onerror=alert(1)&gt;'
	|| ($extensions[0]['version'] ?? '') !== '&lt;b&gt;1.0&lt;/b&gt;'
	|| ($extensions[0]['link'] ?? null) !== '') {
	echo "extension metadata with markup is not escaped in the installer list\n";

	$errors++;
}

if (($extensions[1]['link'] ?? '') !== 'https://example.com/?a=&quot;b&quot;') {
	echo "a normal https link is not kept, escaped, in the installer list\n";

	$errors++;
}

$saved = $registry->get('model_setting_extension')->added[0] ?? null;

if (extension_loaded('zip') && ($saved === null || $saved['name'] !== 'alert(1)Name' || $saved['description'] !== 'Desc' || $saved['version'] !== '1.0' || $saved['author'] !== 'Evil' || $saved['link'] !== '')) {
	echo "extension metadata from install.json is not stripped when it is saved\n";

	$errors++;
}

echo 'installer metadata checked, ' . $errors . ' errors' . "\n";

exit($errors ? 1 : 0);
