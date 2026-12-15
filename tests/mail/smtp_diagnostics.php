<?php
/**
 * SMTP diagnostic regression using the unmodified catalog/admin error handlers.
 * Usage: php -n tests/mail/smtp_diagnostics.php [source-root]
 *
 * Refusal and TLS cases use real loopback sockets. Read/write error controls use
 * native PHP file descriptors with deliberately incompatible access modes;
 * these are deterministic stream-fault controls, not network simulations.
 * The only namespaced replacement delegates connection opening or supplies that
 * explicitly selected descriptor. fgets/fwrite/crypto remain native PHP calls.
 */
namespace Opencart\System\Library\Mail {
	final class DiagnosticFixture {
		public static string $mode = 'network';
		public static string $path = '';
		public static mixed $handle = false;
	}

	function fsockopen(string $hostname, int $port, &$errno, &$errstr, float $timeout) {
		if (DiagnosticFixture::$mode === 'read-fault') {
			DiagnosticFixture::$handle = fopen(DiagnosticFixture::$path, 'wb');
		} elseif (DiagnosticFixture::$mode === 'write-fault') {
			DiagnosticFixture::$handle = fopen(DiagnosticFixture::$path, 'rb');
		} else {
			DiagnosticFixture::$handle = \fsockopen($hostname, $port, $errno, $errstr, $timeout);
		}

		return DiagnosticFixture::$handle;
	}
}

namespace {
	const DIAGNOSTIC_USER = 'OCQ-SYNTHETIC-USERNAME';
	const DIAGNOSTIC_PASSWORD = 'OCQ-SYNTHETIC-PASSWORD';
	const DIAGNOSTIC_BODY = 'OCQ-SYNTHETIC-PRIVATE-BODY';
	const DIAGNOSTIC_REPLY = 'OCQ-SYNTHETIC-RAW-REPLY';

	function tlsFixture(): void {
		$listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
		if (!$listener) { exit(2); }
		echo json_encode(['port' => (int)substr(strrchr(stream_socket_get_name($listener, false), ':'), 1)]) . "\n";
		flush();
		$client = stream_socket_accept($listener, 5);
		fclose($listener);
		if (!$client) { exit(3); }
		stream_set_timeout($client, 3);
		fwrite($client, "220 fixture.example.invalid ready\r\n");
		$ehlo = str_starts_with((string)fgets($client), 'EHLO ');
		fwrite($client, "250 fixture.example.invalid\r\n");
		$starttls = trim((string)fgets($client)) === 'STARTTLS';
		fwrite($client, "220 start TLS\r\n");
		// Read a complete ClientHello record before returning a bad TLS record.
		// This avoids a close-with-unread-data TCP reset hiding the TLS diagnostic.
		$header = '';
		while (strlen($header) < 5) {
			$part = fread($client, 5 - strlen($header));
			if ($part === false || $part === '') { break; }
			$header .= $part;
		}
		$length = strlen($header) === 5 ? unpack('n', substr($header, 3, 2))[1] : 0;
		$hello = '';
		while (strlen($hello) < $length) {
			$part = fread($client, $length - strlen($hello));
			if ($part === false || $part === '') { break; }
			$hello .= $part;
		}
		$client_hello = $length > 0 && strlen($hello) === $length;
		// Deliberately invalid TLS record, entirely synthetic, with no credentials.
		fwrite($client, DIAGNOSTIC_REPLY . "\r\n");
		while (!feof($client)) {
			$part = fread($client, 8192);
			if ($part === false || $part === '') { break; }
		}
		$peer_closed = feof($client);
		fclose($client);
		echo json_encode(['ehlo' => $ehlo, 'starttls' => $starttls, 'client_hello' => $client_hello, 'peer_closed' => $peer_closed, 'closed' => true]) . "\n";
		exit($ehlo && $starttls && $client_hello && $peer_closed ? 0 : 4);
	}

	if (($argv[1] ?? '') === '--tls-fixture') { tlsFixture(); }

	function tlsStart(): array {
		$process = proc_open([PHP_BINARY, '-n', __FILE__, '--tls-fixture'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
		if (!is_resource($process)) { throw new RuntimeException('TLS fixture unavailable'); }
		fclose($pipes[0]);
		stream_set_timeout($pipes[1], 6);
		$ready = json_decode((string)fgets($pipes[1]), true, 512, JSON_THROW_ON_ERROR);
		if (!isset($ready['port']) || $ready['port'] < 1) { throw new RuntimeException('TLS fixture readiness'); }

		return [$process, $pipes, $ready['port']];
	}

	function tlsFinish(array $fixture): array {
		[$process, $pipes] = $fixture;
		$receipt = (string)fgets($pipes[1]);
		fclose($pipes[1]);
		$stderr = stream_get_contents($pipes[2]);
		fclose($pipes[2]);
		$exit = proc_close($process);
		if ($exit !== 0 || $stderr !== '') { throw new RuntimeException('TLS fixture failed'); }

		return json_decode($receipt, true, 512, JSON_THROW_ON_ERROR);
	}

	function diagnosticMail(int $port, string $hostname = '127.0.0.1'): \Opencart\System\Library\Mail {
		$mail = new \Opencart\System\Library\Mail('smtp', [
			'smtp_hostname' => $hostname, 'smtp_port' => $port, 'smtp_timeout' => 1,
			'smtp_username' => DIAGNOSTIC_USER, 'smtp_password' => DIAGNOSTIC_PASSWORD, 'max_attempts' => 0
		]);
		$mail->setTo('buyer@example.invalid');
		$mail->setFrom('store@example.invalid');
		$mail->setSender('Synthetic store');
		$mail->setSubject('Synthetic diagnostics');
		$mail->setText(DIAGNOSTIC_BODY);

		return $mail;
	}

	function assertion(array &$report, string $id, mixed $expected, mixed $actual): void {
		$report['assertions'][] = ['id' => $id, 'expected' => $expected, 'actual' => $actual, 'pass' => $expected === $actual];
	}

	function privateDataAbsent(string $text): bool {
		foreach ([DIAGNOSTIC_USER, DIAGNOSTIC_PASSWORD, DIAGNOSTIC_BODY, DIAGNOSTIC_REPLY,
			base64_encode(DIAGNOSTIC_USER), base64_encode(DIAGNOSTIC_PASSWORD), base64_encode(DIAGNOSTIC_BODY)] as $value) {
			if (str_contains($text, $value)) { return false; }
		}

		return true;
	}

	function observeDiagnostic(string $application, string $name, array $settings, callable $operation): array {
		$registry = new \Opencart\System\Engine\Registry();
		$filename = $application . '-' . $name . '.log';
		$registry->set('config', new class($settings, $filename) {
			public function __construct(private array $settings, private string $filename) { }
			public function get(string $key): mixed {
				return ['config_error_log' => $this->settings['log'], 'config_error_display' => $this->settings['display'],
					'config_error_filename' => $this->filename, 'error_filename' => $this->filename][$key] ?? null;
			}
		});
		$class = 'Opencart\\' . $application . '\\Controller\\Startup\\Error';
		$controller = new $class($registry);
		$original_mask = error_reporting($settings['mask']);
		$controller->index();
		$result = null;
		$error = null;
		ob_start();
		try {
			$result = $operation();
		} catch (Throwable $caught) {
			$error = $caught;
		} finally {
			$output = ob_get_clean();
			restore_error_handler();
			restore_exception_handler();
			error_reporting($original_mask);
		}
		$log = file_get_contents(DIR_LOGS . $filename);
		unlink(DIR_LOGS . $filename);

		return ['result' => $result, 'error' => $error, 'output' => $output, 'log' => $log,
			'handle_closed' => !is_resource(\Opencart\System\Library\Mail\DiagnosticFixture::$handle)];
	}

	function recordDiagnostic(array &$report, string $id, array $observed, string $function, string $reason, bool $log, bool $display): void {
		$error = $observed['error'];
		$typed = $error instanceof \Opencart\System\Library\Mail\TransportException;
		assertion($report, $id . '/TRANSPORT_EXCEPTION', true, $typed);
		assertion($report, $id . '/EXCEPTION_COMPATIBLE', true, $error instanceof Exception);
		assertion($report, $id . '/NATIVE_LOG', $log, (bool)preg_match($reason, $observed['log']));
		assertion($report, $id . '/NATIVE_DISPLAY', $display, (bool)preg_match($reason, $observed['output']));
		assertion($report, $id . '/LOG_SETTING', $log, $observed['log'] !== '');
		assertion($report, $id . '/DISPLAY_SETTING', $display, $observed['output'] !== '');
		assertion($report, $id . '/CONFIDENTIALITY', true, privateDataAbsent($observed['log'] . $observed['output'] . ($error ? $error->getMessage() : '')));
		assertion($report, $id . '/HANDLE_CLOSED', true, $observed['handle_closed']);
		$report['observations'][] = ['id' => $id, 'fixture' => str_contains($id, 'fault') ? 'native descriptor access-mode fault' : 'real loopback network',
			'function' => $function, 'log' => $observed['log'], 'output' => $observed['output'],
			'exception' => $error ? get_class($error) : null, 'exception_message' => $error ? $error->getMessage() : null];
		// Close the known leaked baseline resource after observing the product result.
		if (is_resource(\Opencart\System\Library\Mail\DiagnosticFixture::$handle)) {
			fclose(\Opencart\System\Library\Mail\DiagnosticFixture::$handle);
		}
	}

	$report = ['completed' => false, 'php' => PHP_VERSION, 'test_sha256' => hash_file('sha256', __FILE__), 'assertions' => [], 'observations' => [], 'sources' => []];
	$exit = 2;
	$temp = sys_get_temp_dir() . '/ocq-smtp-diagnostics-' . bin2hex(random_bytes(8));

	try {
		$root = realpath($argv[1] ?? dirname(__DIR__, 2));
		if (!$root || !is_file($root . '/upload/system/engine/autoloader.php')) { throw new RuntimeException('OpenCart source root required'); }
		if (!mkdir($temp, 0700)) { throw new RuntimeException('Temporary log directory unavailable'); }
		define('DIR_LOGS', $temp . '/');
		require_once $root . '/upload/system/engine/autoloader.php';
		$autoloader = new \Opencart\System\Engine\Autoloader();
		$autoloader->register('Opencart', $root . '/upload/');

		$settings = [
			'production' => ['log' => true, 'display' => false, 'mask' => E_ALL],
			'quiet' => ['log' => false, 'display' => false, 'mask' => E_ALL],
			'debug' => ['log' => true, 'display' => true, 'mask' => E_ALL],
			'display_only' => ['log' => false, 'display' => true, 'mask' => E_ALL],
			'warning_masked' => ['log' => true, 'display' => true, 'mask' => E_ALL & ~E_WARNING],
			'notice_masked' => ['log' => true, 'display' => true, 'mask' => E_ALL & ~E_NOTICE]
		];
		$reserved = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr, STREAM_SERVER_BIND);
		if (!$reserved) { throw new RuntimeException('Refused-port fixture unavailable'); }
		$port = (int)substr(strrchr(stream_socket_get_name($reserved, false), ':'), 1);

		foreach (['Catalog', 'Admin'] as $application) {
			foreach ($settings as $name => $config) {
				$id = $application . '/refused/' . $name;
				$observed = observeDiagnostic($application, 'refused-' . $name, $config, fn() => diagnosticMail($port)->send());
				$enabled = (bool)($config['mask'] & E_WARNING);
				recordDiagnostic($report, $id, $observed, 'fsockopen', '/fsockopen\(\):.*(?:Connection refused|actively refused)/i', $config['log'] && $enabled, $config['display'] && $enabled);
			}
		}
		fclose($reserved);

		\Opencart\System\Library\Mail\DiagnosticFixture::$path = $temp . '/descriptor.txt';
		foreach (['read-fault' => 'fgets', 'write-fault' => 'fwrite'] as $mode => $function) {
			foreach (['production', 'debug', 'notice_masked'] as $name) {
				file_put_contents(\Opencart\System\Library\Mail\DiagnosticFixture::$path, "220 fixture ready\r\n250 fixture ehlo\r\n535 " . DIAGNOSTIC_REPLY . "\r\n");
				\Opencart\System\Library\Mail\DiagnosticFixture::$mode = $mode;
				$config = $settings[$name];
				$observed = observeDiagnostic('Catalog', $mode . '-' . $name, $config, fn() => diagnosticMail(1)->send());
				$enabled = (bool)($config['mask'] & E_NOTICE);
				recordDiagnostic($report, 'Catalog/' . $mode . '/' . $name, $observed, $function, '/' . $function . '\(\):.*(?:Bad file descriptor|bad file descriptor)/', $config['log'] && $enabled, $config['display'] && $enabled);
			}
		}
		\Opencart\System\Library\Mail\DiagnosticFixture::$mode = 'network';

		foreach (['production', 'debug'] as $name) {
			$fixture = tlsStart();
			$observed = observeDiagnostic('Catalog', 'tls-' . $name, $settings[$name], fn() => diagnosticMail($fixture[2], 'tls://127.0.0.1')->send());
			recordDiagnostic($report, 'Catalog/tls/' . $name, $observed, 'stream_socket_enable_crypto', '/stream_socket_enable_crypto\(\):.*(?:SSL|TLS|crypto|handshake)/i', true, $settings[$name]['display']);
			$receipt = tlsFinish($fixture);
			assertion($report, 'Catalog/tls/' . $name . '/FIXTURE', ['ehlo' => true, 'starttls' => true, 'client_hello' => true, 'peer_closed' => true, 'closed' => true], $receipt);
			assertion($report, 'Catalog/tls/' . $name . '/SANITIZED_EXCEPTION', 'Error: TLS could not be established!', $observed['error'] ? $observed['error']->getMessage() : null);
		}

		// A third-party throwing handler is not the stock contract. Preserve its
		// ErrorException rather than converting or swallowing application policy.
		\Opencart\System\Library\Mail\DiagnosticFixture::$mode = 'read-fault';
		$sentinel = new ErrorException('Synthetic third-party error policy');
		$mask = error_reporting(E_ALL);
		set_error_handler(static function(int $severity) use ($sentinel): bool {
			if (error_reporting() & $severity) { throw $sentinel; }
			return true;
		});
		$caught = null;
		try { diagnosticMail(1)->send(); } catch (Throwable $error) { $caught = $error; }
		finally { restore_error_handler(); error_reporting($mask); }
		assertion($report, 'SHARED/THROWING_HANDLER_PROPAGATES', true, $caught === $sentinel);
		assertion($report, 'SHARED/THROWING_HANDLER_CLEANUP', true, !is_resource(\Opencart\System\Library\Mail\DiagnosticFixture::$handle));
		if (is_resource(\Opencart\System\Library\Mail\DiagnosticFixture::$handle)) { fclose(\Opencart\System\Library\Mail\DiagnosticFixture::$handle); }
		\Opencart\System\Library\Mail\DiagnosticFixture::$mode = 'network';
		assertion($report, 'SHARED/FACADE_RETURN_TYPE', 'bool', (string)(new ReflectionMethod(\Opencart\System\Library\Mail::class, 'send'))->getReturnType());
		assertion($report, 'SHARED/SMTP_RETURN_TYPE', 'bool', (string)(new ReflectionMethod(\Opencart\System\Library\Mail\Smtp::class, 'send'))->getReturnType());

		$paths = ['upload/system/engine/autoloader.php', 'upload/system/engine/registry.php', 'upload/system/engine/controller.php',
			'upload/system/library/log.php', 'upload/system/library/mail.php', 'upload/system/library/mail/smtp.php',
			'upload/system/library/mail/transport_exception.php', 'upload/catalog/controller/startup/error.php', 'upload/admin/controller/startup/error.php'];
		foreach ($paths as $path) {
			$report['sources'][] = ['path' => $path, 'sha256' => is_file($root . '/' . $path) ? hash_file('sha256', $root . '/' . $path) : null];
		}
		$ids = array_column($report['assertions'], 'id');
		if (!$ids || count($ids) !== count(array_unique($ids))) { throw new RuntimeException('Invalid diagnostic assertion inventory'); }
		$report['completed'] = true;
		$exit = (int)in_array(false, array_column($report['assertions'], 'pass'), true);
	} catch (Throwable $error) {
		$report['harness_error'] = get_class($error) . ': ' . $error->getMessage();
	} finally {
		if (isset($reserved) && is_resource($reserved)) { fclose($reserved); }
		foreach (glob($temp . '/*') ?: [] as $path) { unlink($path); }
		if (is_dir($temp)) { rmdir($temp); }
		$report['fixture_cleanup'] = !file_exists($temp);
	}
	$report['exit'] = $exit;
	$report['assertion_count'] = count($report['assertions']);
	$report['failed'] = array_column(array_filter($report['assertions'], fn(array $row): bool => !$row['pass']), 'id');
	echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
	exit($exit);
}
