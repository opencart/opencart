<?php
/**
 * Run with: php tests/marketplace/installer_upload_limit.php [source-root]
 * The optional source root permits the same assertions against an unpatched checkout.
 */
declare(strict_types=1);

if (($argv[1] ?? '') === '--child') {
	$root = $argv[2];

	require $root . '/upload/system/engine/registry.php';
	require $root . '/upload/system/engine/controller.php';
	require $root . '/upload/admin/controller/marketplace/installer.php';

	set_error_handler(static function (int $level, string $message): bool {
		if (error_reporting() & $level) {
			throw new RuntimeException($message);
		}

		return false;
	});

	$_ = [];
	require $root . '/upload/admin/language/en-gb/marketplace/installer.php';
	$registry = new \Opencart\System\Engine\Registry();
	$registry->set('language', new class($_) {
		public function __construct(private array $translations) {}
		public function get(string $key): string {
			return $this->translations[$key] ?? $key;
		}
	});
	$registry->set('document', new class {
		public function setTitle(string $title): void {}
	});
	$registry->set('session', (object)['data' => ['user_token' => 'fixture']]);
	$registry->set('url', new class {
		public function link(string $route, string $args): string {
			return $route . '?' . $args;
		}
	});
	$registry->set('request', (object)['get' => []]);
	$registry->set('response', new class {
		public function setOutput(string $output): void {}
	});
	$loader = new class {
		public array $data = [];
		public function language(string $route): void {}
		public function controller(string $route): string {
			return '';
		}
		public function view(string $route, array $data): string {
			if ($route !== 'marketplace/installer') {
				throw new RuntimeException('Unexpected view');
			}

			$this->data = $data;

			return '';
		}
	};
	$registry->set('load', $loader);
	$controller = new class($registry) extends \Opencart\Admin\Controller\Marketplace\Installer {
		public function getList(): string {
			return '';
		}
	};
	$controller->index();

	echo json_encode([
		'upload' => ini_get('upload_max_filesize'),
		'post' => ini_get('post_max_size'),
		'limit' => $loader->data['config_file_max_size'],
		'message' => $loader->data['error_upload_size']
	], JSON_THROW_ON_ERROR) . PHP_EOL;

	exit(0);
}

$root = realpath($argv[1] ?? dirname(__DIR__, 2));
if ($root === false) {
	throw new RuntimeException('Source root does not exist');
}

$_ = [];
require $root . '/upload/admin/language/en-gb/marketplace/installer.php';
$message = $_['error_upload_size'];

$cases = [
	'NORMAL'              => ['2M', '4M', 2097152],
	'POST_M'              => ['4M', '2M', 2097152],
	'UPLOAD_K'            => ['512K', '1M', 524288],
	'POST_K'              => ['2M', '512K', 524288],
	'UPLOAD_G'            => ['1G', '2G', 1073741824],
	'LOWER_CASE'          => ['512k', '2m', 524288],
	'UPLOAD_BYTES'        => ['1048576', '4M', 1048576],
	'POST_BYTES'          => ['2M', '524288', 524288],
	'POST_ZERO'           => ['512K', '0', 524288],
	'UPLOAD_ZERO'         => ['0', '512K', 524288],
	'BOTH_ZERO'           => ['0', '0', PHP_INT_MAX],
	'POST_NEGATIVE'       => ['512K', '-1', 524288],
	'HEX'                 => ['0x10K', '1M', 16384],
	'OCTAL'               => ['010K', '1M', 8192],
	'MALFORMED_SUFFIX'    => ['10F', '1M', 10],
	'MALFORMED_POST'      => ['512K', 'junk', 524288],
	'LARGE_2G'            => ['2G', '0', PHP_INT_SIZE === 4 ? PHP_INT_MAX : 2147483648],
	'EQUAL'               => ['512K', '512K', 524288],
	'BYTE_ONE'            => ['1', '4M', 1],
	'DECIMAL_UNSUPPORTED' => ['1.5M', '4M', 1048576]
];

$failures = [];
foreach ($cases as $id => [$upload, $post, $expected]) {
	$command = [PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'log_errors=0', '-d', 'upload_max_filesize=' . $upload, '-d', 'post_max_size=' . $post, __FILE__, '--child', $root];
	$process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
	if (!is_resource($process)) {
		throw new RuntimeException('Cannot start PHP child');
	}
	fclose($pipes[0]);
	$stdout = stream_get_contents($pipes[1]);
	$stderr = stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);
	$status = proc_close($process);
	$actual = json_decode($stdout, true);
	$expectedMessage = sprintf($message, $expected / 1024 / 1024);
	$invalid = in_array($id, ['MALFORMED_SUFFIX', 'MALFORMED_POST', 'DECIMAL_UNSUPPORTED'], true) || (PHP_INT_SIZE === 4 && in_array($id, ['UPLOAD_G', 'LARGE_2G'], true));
	$pass = $status === 0 && ($stderr === '' || $invalid) && is_array($actual)
		&& $actual === ['upload' => $upload, 'post' => $post, 'limit' => $expected, 'message' => $expectedMessage];

	echo json_encode([
		'id' => $id, 'pass' => $pass, 'expected' => ['upload' => $upload, 'post' => $post, 'limit' => $expected, 'message' => $expectedMessage],
		'actual' => $actual, 'child_exit' => $status, 'startup_diagnostic' => trim($stderr) !== ''
	], JSON_THROW_ON_ERROR) . PHP_EOL;

	if (!$pass) {
		$failures[] = $id;
	}
}
echo json_encode(['php' => PHP_VERSION, 'int_size' => PHP_INT_SIZE, 'count' => count($cases), 'failures' => $failures], JSON_THROW_ON_ERROR) . PHP_EOL;
exit($failures ? 1 : 0);
