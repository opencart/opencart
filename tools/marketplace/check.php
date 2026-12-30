<?php
/**
 * Checks that the marketplace only downloads a package over https.
 *
 * The address of the package had to start with https, but a redirect from there
 * to http was followed, for the package and for the request that asks for its
 * address. The package has PHP code that the store will run.
 *
 * The check starts a https and a http server on the local computer and calls
 * download() of the real controller. It needs the PHP extensions curl and
 * openssl and does not work on Windows.
 *
 *   php tools/marketplace/check.php
 */
namespace Tools\Marketplace;

$command = $argv[1] ?? '';
$directory = $argv[2] ?? '';

// The two servers, in a process of their own
if ($command == 'server') {
	$context = stream_context_create(['ssl' => ['local_cert' => $directory . 'server.pem']]);

	$https = stream_socket_server('tcp://127.0.0.1:0', $code, $message, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
	$http = stream_socket_server('tcp://127.0.0.1:0');

	$https_url = 'https://localhost:' . substr(strrchr(stream_socket_get_name($https, false), ':'), 1) . '/';
	$http_url = 'http://localhost:' . substr(strrchr(stream_socket_get_name($http, false), ':'), 1) . '/';

	echo $https_url . "\n";

	while (true) {
		$read = [$https, $http, STDIN];
		$write = null;
		$except = null;

		// The check closes the input when it ends
		if (!stream_select($read, $write, $except, 60) || in_array(STDIN, $read, true)) {
			exit();
		}

		foreach ($read as $server) {
			$client = stream_socket_accept($server);

			if (!$client) {
				continue;
			}

			stream_set_timeout($client, 5);

			if ($server === $https && !@stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER)) {
				fclose($client);

				continue;
			}

			$path = explode(' ', (string)fgets($client))[1] ?? '';

			while (trim((string)fgets($client)) !== '');

			$status = '200 OK';
			$header = '';
			$body = '';

			if ($server === $http) {
				file_put_contents($directory . 'http.log', $path . "\n", FILE_APPEND);
			}

			if (str_starts_with($path, '/index.php')) {
				parse_str((string)parse_url($path, PHP_URL_QUERY), $query);

				if ($query['extension_id'] == 5 && $server === $https) {
					$status = '302 Found';
					$header = 'Location: ' . $http_url . substr($path, 1) . "\r\n";
				} else {
					$body = json_encode([
						'filename' => 'test.ocmod.zip',
						'download' => $https_url . 'package/' . $query['extension_id'],
						'name'     => 'Test',
						'author'   => 'Test',
						'version'  => '1.0'
					]);
				}
			} elseif ($path == '/package/2') {
				$status = '302 Found';
				$header = 'Location: ' . $https_url . "package/1\r\n";
			} elseif ($path == '/package/3') {
				$status = '302 Found';
				$header = 'Location: ' . $http_url . "package/1\r\n";
			} elseif ($path == '/package/4') {
				$status = '404 Not Found';
			} else {
				$body = 'PACKAGE';
			}

			fwrite($client, 'HTTP/1.1 ' . $status . "\r\n" . $header . 'Content-Length: ' . strlen($body) . "\r\nConnection: close\r\n\r\n" . $body);
			fclose($client);
		}
	}
}

// Calls the controller, in a process that trusts the certificate of the server
if ($command == 'download') {
	$root = dirname(__DIR__, 2) . '/upload/';

	require $root . 'system/engine/registry.php';
	require $root . 'system/engine/controller.php';
	require $root . 'admin/controller/marketplace/marketplace.php';

	define('OPENCART_SERVER', $argv[3]);
	define('DIR_STORAGE', $directory);
	define('VERSION', '4');

	/**
	 * Class Service
	 *
	 * Takes the place of all the other classes that the controller uses.
	 */
	class Service {
		/**
		 * @var array<string, mixed>
		 */
		public array $get = [];
		/**
		 * @var array<string, mixed>
		 */
		public array $post = [];
		/**
		 * @var array<string, string>
		 */
		public array $server = ['HTTP_HOST' => 'localhost'];
		/**
		 * @var array<string, mixed>
		 */
		public array $data = ['user_token' => ''];

		/**
		 * Call
		 *
		 * @param string            $method
		 * @param array<int, mixed> $args
		 *
		 * @return mixed
		 */
		public function __call(string $method, array $args) {
			if ($method == 'setOutput') {
				echo $args[0];
			}

			return ['hasPermission' => true, 'getId' => 1, 'confirmPassword' => '', 'addInstall' => 1][$method] ?? (string)($args[0] ?? '');
		}
	}

	$registry = new \Opencart\System\Engine\Registry();

	foreach (['load', 'language', 'user', 'model_user_user', 'model_setting_extension', 'config', 'request', 'response', 'session', 'url'] as $key) {
		$registry->set($key, new Service());
	}

	$registry->get('request')->get = ['extension_id' => $argv[4], 'extension_download_id' => 1];

	(new \Opencart\Admin\Controller\Marketplace\Marketplace($registry))->download();

	exit();
}

$directory = sys_get_temp_dir() . '/oc_marketplace_' . bin2hex(random_bytes(8)) . '/';

mkdir($directory);
mkdir($directory . 'marketplace/');

// A certificate for localhost
file_put_contents($directory . 'openssl.cnf', "[req]\ndistinguished_name = name\n[name]\n[server]\nsubjectAltName = DNS:localhost\nbasicConstraints = critical, CA:TRUE\n");

$option = [
	'config'          => $directory . 'openssl.cnf',
	'digest_alg'      => 'sha256',
	'x509_extensions' => 'server'
];

$key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048] + $option);
$certificate = openssl_csr_sign(openssl_csr_new(['commonName' => 'localhost'], $key, $option), null, $key, 1, $option);

openssl_x509_export($certificate, $certificate_pem);
openssl_pkey_export($key, $key_pem, null, $option);

file_put_contents($directory . 'ca.pem', $certificate_pem);
file_put_contents($directory . 'server.pem', $certificate_pem . $key_pem);

$server = proc_open([PHP_BINARY, __FILE__, 'server', $directory], [['pipe', 'r'], ['pipe', 'w']], $pipes);

$url = trim((string)fgets($pipes[1]));

$errors = 0;

$checks = [
	1 => [true, 'a package over https'],
	2 => [true, 'a package after a redirect to https'],
	3 => [false, 'a package after a redirect to http'],
	4 => [false, 'a package that does not exist'],
	5 => [false, 'the address of a package after a redirect to http']
];

foreach ($checks as $extension_id => [$expected, $message]) {
	$output = (string)shell_exec(implode(' ', array_map('escapeshellarg', [PHP_BINARY, '-d', 'curl.cainfo=' . $directory . 'ca.pem', '-d', 'openssl.cafile=' . $directory . 'ca.pem', '-d', 'display_errors=0', '-d', 'log_errors=0', __FILE__, 'download', $directory, $url, (string)$extension_id])));

	$json = json_decode($output, true);

	$file = $directory . 'marketplace/test.ocmod.zip';

	$status = isset($json['success']) && is_file($file) && file_get_contents($file) == 'PACKAGE';

	if ($status !== $expected || (!$expected && (!isset($json['error']) || is_file($file)))) {
		echo 'The marketplace ' . ($expected ? 'does not accept ' : 'accepts ') . $message . "\n";

		$errors++;
	}

	if (is_file($file)) {
		unlink($file);
	}

	if (is_file($directory . 'http.log')) {
		echo 'A request was sent over http: ' . strtok((string)file_get_contents($directory . 'http.log'), "?\n") . "\n";

		unlink($directory . 'http.log');

		$errors++;
	}
}

fclose($pipes[0]);
fclose($pipes[1]);
proc_close($server);

array_map('unlink', (array)glob($directory . '*.*'));

rmdir($directory . 'marketplace/');
rmdir($directory);

if ($errors) {
	echo $errors . " error(s)\n";

	exit(1);
}

echo 'marketplace download checked, ' . count($checks) . " cases\n";
