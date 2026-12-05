<?php
/**
 * Standalone mail failure regression. No database, vendor packages or external mail.
 *
 * Usage: php tests/mail/order_failure.php [source-root]
 * SMTP fixtures bind only to an ephemeral loopback port. The native mail fixture
 * returns a controlled result without invoking the system mail transport.
 * JSON assertions use the same expected results for old and fixed source trees.
 */
namespace Opencart\System\Library\Mail {
	final class NativeTestTransport {
		public static bool $result = true;
		public static int $calls = 0;
		public static ?\Throwable $error = null;
	}

	function mail(string $to, string $subject, string $message, string $headers, string $parameters = ''): bool {
		NativeTestTransport::$calls++;

		return NativeTestTransport::$result;
	}

	final class ExceptionTestTransport {
		public function __construct(array $option = []) {
		}

		public function send(): bool {
			throw NativeTestTransport::$error;
		}
	}
}

namespace {
	function smtpFixture(string $mode): void {
		$listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);

		if (!$listener) {
			exit(2);
		}

		$address = stream_socket_get_name($listener, false);
		echo json_encode(['port' => (int)substr(strrchr($address, ':'), 1)]) . "\n";
		flush();
		$socket = @stream_socket_accept($listener, 5);
		fclose($listener);

		if (!$socket) {
			exit(3);
		}

		stream_set_timeout($socket, 5);
		$receipt = ['stage' => 'greeting', 'outcome' => 'incomplete', 'recipients' => 0, 'accepted' => 0];
		fwrite($socket, "220 fixture.example.invalid ready\r\n");
		$auth = 0;
		$body = false;

		while (($line = fgets($socket)) !== false) {
			$line = rtrim($line, "\r\n");

			if ($body) {
				if ($line !== '.') {
					continue;
				}

				$receipt['stage'] = 'final';
				$receipt['outcome'] = $mode === 'final' ? 'rejected' : 'accepted';
				$receipt['accepted'] = (int)($mode !== 'final');
				fwrite($socket, $mode === 'final' ? "550 SYNTHETIC-RAW-RESPONSE\r\n" : "250 accepted\r\n");
				break;
			}

			if ($auth) {
				if ($auth === 1) {
					$auth = 2;
					fwrite($socket, "334 UGFzc3dvcmQ6\r\n");
				} else {
					$auth = 0;
					$receipt['stage'] = 'auth';
					fwrite($socket, $mode === 'auth' ? "535 SYNTHETIC-RAW-RESPONSE\r\n" : "235 authenticated\r\n");

					if ($mode === 'auth') {
						$receipt['outcome'] = 'rejected';
						break;
					}
				}

				continue;
			}

			if (str_starts_with($line, 'EHLO ')) {
				$receipt['stage'] = 'ehlo';
				fwrite($socket, $mode === 'ehlo' ? "550 SYNTHETIC-RAW-RESPONSE\r\n" : "250 fixture.example.invalid\r\n");

				if ($mode === 'ehlo') {
					$receipt['outcome'] = 'rejected';
					break;
				}
			} elseif ($line === 'STARTTLS') {
				$receipt['stage'] = 'tls';
				$receipt['outcome'] = $mode === 'starttls' ? 'rejected' : 'disconnected';
				fwrite($socket, $mode === 'starttls' ? "550 SYNTHETIC-RAW-RESPONSE\r\n" : "220 start TLS\r\n");

				if ($mode === 'tls') {
					// Consume ClientHello before sending a bad record, so a TCP reset
					// cannot hide the native TLS diagnostic behind a plain disconnect.
					$header = '';
					while (strlen($header) < 5) {
						$part = fread($socket, 5 - strlen($header));
						if ($part === false || $part === '') { break; }
						$header .= $part;
					}
					$length = strlen($header) === 5 ? unpack('n', substr($header, 3, 2))[1] : 0;
					$hello = '';

					while (strlen($hello) < $length) {
						$part = fread($socket, $length - strlen($hello));
						if ($part === false || $part === '') { break; }
						$hello .= $part;
					}

					if (!$length || strlen($hello) !== $length) { exit(5); }
					fwrite($socket, "SYNTHETIC-RAW-RESPONSE\r\n");
				}
				break;
			} elseif ($line === 'AUTH LOGIN') {
				$auth = 1;
				fwrite($socket, "334 VXNlcm5hbWU6\r\n");
			} elseif (str_starts_with($line, 'MAIL FROM:')) {
				fwrite($socket, "250 sender accepted\r\n");
			} elseif (str_starts_with($line, 'RCPT TO:')) {
				$receipt['stage'] = 'rcpt';
				$receipt['recipients']++;

				if ($mode === 'disconnect') {
					$receipt['outcome'] = 'disconnected';
					break;
				}

				$reject = $mode === 'rcpt' || ($mode === 'rcpt-array' && $receipt['recipients'] === 2);
				fwrite($socket, $reject ? "550 SYNTHETIC-RAW-RESPONSE\r\n" : "250 recipient accepted\r\n");

				if ($reject) {
					$receipt['outcome'] = 'rejected';
					break;
				}
			} elseif ($line === 'DATA') {
				$receipt['stage'] = 'data';
				fwrite($socket, $mode === 'data' ? "554 SYNTHETIC-RAW-RESPONSE\r\n" : "354 send data\r\n");

				if ($mode === 'data') {
					$receipt['outcome'] = 'rejected';
					break;
				}

				$body = true;
			} else {
				break;
			}
		}

		fclose($socket);
		echo json_encode($receipt) . "\n";
		exit($receipt['outcome'] === 'incomplete' ? 4 : 0);
	}

	if (($argv[1] ?? '') === '--smtp-fixture') {
		smtpFixture($argv[2] ?? 'success');
	}

	function startSmtp(string $mode): array {
		$process = proc_open([PHP_BINARY, __FILE__, '--smtp-fixture', $mode], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

		if (!is_resource($process)) {
			throw new RuntimeException('SMTP fixture process unavailable');
		}

		fclose($pipes[0]);
		stream_set_timeout($pipes[1], 6);
		$ready = json_decode((string)fgets($pipes[1]), true, 512, JSON_THROW_ON_ERROR);

		if (!isset($ready['port']) || $ready['port'] < 1) {
			throw new RuntimeException('SMTP fixture readiness failed');
		}

		return [$process, $pipes, $ready['port']];
	}

	function finishSmtp(array $fixture): array {
		[$process, $pipes] = $fixture;
		$receipt = json_decode((string)fgets($pipes[1]), true, 512, JSON_THROW_ON_ERROR);
		fclose($pipes[1]);
		$error = stream_get_contents($pipes[2]);
		fclose($pipes[2]);
		$exit = proc_close($process);

		if ($exit !== 0 || $error !== '') {
			throw new RuntimeException('SMTP fixture did not finish cleanly');
		}

		return $receipt;
	}

	function observe(callable $operation): array {
		$warnings = [];
		set_error_handler(function(int $severity, string $message) use (&$warnings): bool {
			if (error_reporting() & $severity) {
				$warnings[] = ['severity' => $severity, 'message' => $message];
			}

			return true;
		});
		$result = null;
		$error = null;

		try {
			$result = $operation();
		} catch (Throwable $caught) {
			$error = $caught;
		} finally {
			restore_error_handler();
		}

		return ['result' => $result, 'error' => $error, 'warnings' => $warnings];
	}

	function check(array &$report, string $id, $expected, $actual): void {
		$report['assertions'][] = ['id' => $id, 'expected' => $expected, 'actual' => $actual, 'pass' => $expected === $actual];
	}

	function makeMail(string $adaptor = 'smtp', int $port = 1, array $options = []): \Opencart\System\Library\Mail {
		$mail = new \Opencart\System\Library\Mail($adaptor, $options + [
			'smtp_hostname' => '127.0.0.1', 'smtp_port' => $port, 'smtp_timeout' => 1,
			'smtp_username' => 'synthetic-user', 'smtp_password' => 'synthetic-password', 'max_attempts' => 0
		]);
		$mail->setTo('buyer@example.invalid');
		$mail->setFrom('store@example.invalid');
		$mail->setSender('Synthetic Store');
		$mail->setSubject('Synthetic order');
		$mail->setText('Synthetic notification');

		return $mail;
	}

	$report = ['completed' => false, 'php' => PHP_VERSION, 'assertions' => [], 'sources' => [], 'test_sha256' => hash_file('sha256', __FILE__)];
	$exit = 2;

	try {
		$root = realpath($argv[1] ?? dirname(__DIR__, 2));

		if (!$root || !is_file($root . '/upload/system/engine/autoloader.php')) {
			throw new RuntimeException('OpenCart source root required');
		}

		require_once $root . '/upload/system/engine/autoloader.php';
		$autoloader = new \Opencart\System\Engine\Autoloader();
		$autoloader->register('Opencart', $root . '/upload/');
		define('DB_PREFIX', 'test_');
		define('HTTP_SERVER', 'http://example.invalid/');
		$transport = 'Opencart\\System\\Library\\Mail\\TransportException';

		class OrderIndexFixture extends \Opencart\Catalog\Controller\Mail\Order {
			public array $calls = [];
			public Closure $operation;

			public function add(array $order_info, int $order_status_id, string $comment, bool $notify): void {
				$this->calls[] = 'add';
				($this->operation)();
			}

			public function history(array $order_info, int $order_status_id, string $comment, bool $notify): void {
				$this->calls[] = 'history';
				($this->operation)();
			}
		}

		function registry(int $status = 1, string $engine = 'mail'): \Opencart\System\Engine\Registry {
			$registry = new \Opencart\System\Engine\Registry();
			$registry->set('config', new class($engine) {
				public array $data;
				public function __construct(string $engine) {
					$this->data = ['config_name' => 'Synthetic Store', 'config_mail_engine' => $engine, 'config_email' => 'store@example.invalid', 'config_language' => 'en-gb', 'config_mail_parameter' => '', 'config_mail_smtp_hostname' => '127.0.0.1', 'config_mail_smtp_username' => 'synthetic-user', 'config_mail_smtp_password' => 'synthetic-password', 'config_mail_smtp_port' => 1, 'config_mail_smtp_timeout' => 1];
				}
				public function get(string $key) { return $this->data[$key] ?? null; }
			});
			$registry->set('log', new class {
				public array $entries = [];
				public function write(string $message): void { $this->entries[] = $message; }
			});
			$registry->set('model_checkout_order', new class($status) {
				public array $order;
				public function __construct(int $status) {
					$this->order = ['order_id' => 42, 'order_status_id' => $status, 'store_id' => 0, 'language_id' => 1, 'customer_id' => 0, 'store_url' => HTTP_SERVER, 'email' => 'buyer@example.invalid', 'date_added' => '2020-01-01'];
				}
				public function getOrder(int $id): array { return $this->order; }
			});
			$registry->set('model_setting_store', new class { public function getStore(int $id): array { return []; } });
			$registry->set('model_localisation_language', new class { public function getLanguage(int $id): array { return ['code' => 'en-gb']; } });
			$registry->set('model_setting_setting', new class { public function getValue(string $key, int $id): string { return 'store@example.invalid'; } });
			$registry->set('load', new class {
				public ?Throwable $error = null;
				public function model(string $route): void { }
				public function language(string $route, string $prefix = '', string $code = ''): void { }
				public function view(string $route, array $data): string {
					if ($this->error) { throw $this->error; }
					return '<p>Synthetic notification</p>';
				}
			});
			$registry->set('language', new class {
				public function all(string $prefix): array { return []; }
				public function get(string $key): string { return $key === 'date_format_short' ? 'Y-m-d' : '%s order %s'; }
			});
			$registry->set('db', new class {
				public ?Throwable $error = null;
				public function query(string $sql): object {
					if ($this->error) { throw $this->error; }
					return (object)['num_rows' => 1, 'row' => ['name' => 'Processing']];
				}
			});

			return $registry;
		}

		$modes = [
			'success' => ['final', 'accepted', 1, 1, ''],
			'success-array' => ['final', 'accepted', 2, 1, ''],
			'ehlo' => ['ehlo', 'rejected', 0, 0, 'Error: EHLO not accepted from server!'],
			'starttls' => ['tls', 'rejected', 0, 0, 'Error: STARTTLS not accepted from server!'],
			'tls' => ['tls', 'disconnected', 0, 0, 'Error: TLS could not be established!'],
			'auth' => ['auth', 'rejected', 0, 0, 'Error: Password not accepted from server!'],
			'rcpt' => ['rcpt', 'rejected', 1, 0, 'Error: RCPT TO not accepted from server!'],
			'rcpt-array' => ['rcpt', 'rejected', 2, 0, 'Error: RCPT TO not accepted from server!'],
			'data' => ['data', 'rejected', 1, 0, 'Error: DATA not accepted from server!'],
			'final' => ['final', 'rejected', 1, 0, 'Error: DATA not accepted from server!'],
			'disconnect' => ['rcpt', 'disconnected', 1, 0, 'Error: RCPT TO not accepted from server!']
		];

		foreach ($modes as $mode => [$stage, $outcome, $recipients, $accepted, $message]) {
			$fixture = startSmtp($mode);
			$mail = makeMail('smtp', $fixture[2], in_array($mode, ['starttls', 'tls']) ? ['smtp_hostname' => 'tls://127.0.0.1'] : []);

			if (str_ends_with($mode, '-array')) {
				$mail->setTo(['first@example.invalid', 'second@example.invalid']);
			}

			$observed = observe(fn() => $mail->send());
			$receipt = finishSmtp($fixture);
			$error = $observed['error'];
			check($report, 'SMTP/' . $mode . '/RESULT', $accepted ? 'accepted' : 'transport', $error ? (is_a($error, $transport) ? 'transport' : get_class($error)) : ($observed['result'] === true ? 'accepted' : 'other'));
			check($report, 'SMTP/' . $mode . '/MESSAGE', $message, $error ? $error->getMessage() : '');
			if ($mode === 'tls') {
				check($report, 'SMTP/' . $mode . '/WARNINGS', true, (bool)$observed['warnings'] && count(array_filter($observed['warnings'],
					fn(array $warning): bool => $warning['severity'] === E_WARNING && str_starts_with($warning['message'], 'stream_socket_enable_crypto():'))) === count($observed['warnings']));
			} else {
				check($report, 'SMTP/' . $mode . '/WARNINGS', [], $observed['warnings']);
			}
			check($report, 'SMTP/' . $mode . '/RECEIPT', ['stage' => $stage, 'outcome' => $outcome, 'recipients' => $recipients, 'accepted' => $accepted], $receipt);
			check($report, 'SMTP/' . $mode . '/EXCEPTION_COMPATIBLE', true, !$error || $error instanceof Exception);
		}

		$reserved = stream_socket_server('tcp://127.0.0.1:0', $errno, $error, STREAM_SERVER_BIND);
		if (!$reserved) { throw new RuntimeException('Unavailable-port fixture failed'); }
		$port = (int)substr(strrchr(stream_socket_get_name($reserved, false), ':'), 1);
		$observed = observe(fn() => makeMail('smtp', $port)->send());
		fclose($reserved);
		check($report, 'SMTP/unavailable/RESULT', true, is_a($observed['error'], $transport));
		check($report, 'SMTP/unavailable/WARNINGS', true, count($observed['warnings']) === 1 &&
			$observed['warnings'][0]['severity'] === E_WARNING && (bool)preg_match('/^fsockopen\(\):.*(?:Connection refused|actively refused)/i', $observed['warnings'][0]['message']));
		check($report, 'SMTP/unavailable/SANITIZED', true, (bool)preg_match('/^Error: Could not connect to SMTP server \([0-9]+\)!$/', $observed['error'] ? $observed['error']->getMessage() : ''));

		foreach (['hostname', 'username', 'password', 'port', 'timeout'] as $option) {
			$observed = observe(fn() => makeMail('smtp', 1, ['smtp_' . $option => ''])->send());
			check($report, 'VALIDATION/smtp_' . $option, ['Exception', 'Error: SMTP ' . $option . ' required!'], [$observed['error'] ? get_class($observed['error']) : null, $observed['error'] ? $observed['error']->getMessage() : '']);
		}

		$mail = new \Opencart\System\Library\Mail('smtp');
		$observed = observe(fn() => $mail->send());
		check($report, 'VALIDATION/mail_to', ['Exception', 'Error: E-Mail to required!'], [$observed['error'] ? get_class($observed['error']) : null, $observed['error'] ? $observed['error']->getMessage() : '']);

		foreach ([true, false] as $accepted) {
			\Opencart\System\Library\Mail\NativeTestTransport::$result = $accepted;
			\Opencart\System\Library\Mail\NativeTestTransport::$calls = 0;
			$observed = observe(fn() => makeMail('mail')->send());
			check($report, 'FACADE/native_' . (int)$accepted, [$accepted, null, 1], [$observed['result'], $observed['error'] ? get_class($observed['error']) : null, \Opencart\System\Library\Mail\NativeTestTransport::$calls]);
		}

		foreach (['new' => [0, true, 'add'], 'new_unchecked' => [0, false, 'add'], 'history' => [1, true, 'history'], 'two_arguments' => [0, false, 'add']] as $name => [$old_status, $notify, $method]) {
			$fixture = startSmtp('rcpt');
			$mail = makeMail('smtp', $fixture[2]);
			$registry = registry($old_status, 'smtp');
			$order = new OrderIndexFixture($registry);
			$order->operation = fn() => $mail->send();
			$route = 'checkout/order.addHistory';
			$args = $name === 'two_arguments' ? [42, 2] : [42, 2, '', $notify];
			$observed = observe(function() use ($order, &$route, &$args): void { $order->index($route, $args); });
			$receipt = finishSmtp($fixture);
			check($report, 'INDEX/' . $name . '/CALLER', null, $observed['error'] ? get_class($observed['error']) : null);
			check($report, 'INDEX/' . $name . '/NOTIFY', false, $args[3] ?? null);
			check($report, 'INDEX/' . $name . '/METHOD', [$method], $order->calls);
			check($report, 'INDEX/' . $name . '/LOG', ['Order #42 mail: Error: RCPT TO not accepted from server!'], $registry->get('log')->entries);
			check($report, 'INDEX/' . $name . '/ACCEPTED', 0, $receipt['accepted']);

			if ($name === 'two_arguments') {
				check($report, 'INDEX/' . $name . '/ARGUMENTS', [42, 2, '', false], $args);
				check($report, 'INDEX/' . $name . '/ROUTE', 'checkout/order.addHistory', $route);
			}
		}

		foreach (['history_unchecked' => [1, 2, false], 'zero_status' => [0, 0, true], 'missing_order' => [0, 2, true]] as $name => [$old_status, $new_status, $notify]) {
			$registry = registry($old_status, 'smtp');
			if ($name === 'missing_order') { $registry->get('model_checkout_order')->order = []; }
			$order = new OrderIndexFixture($registry);
			$order->operation = static function(): void { throw new RuntimeException('Unexpected send'); };
			$route = 'checkout/order.addHistory';
			$args = [42, $new_status, '', $notify];
			$observed = observe(function() use ($order, &$route, &$args): void { $order->index($route, $args); });
			check($report, 'INDEX/' . $name, [null, [], $notify, []], [$observed['error'] ? get_class($observed['error']) : null, $order->calls, $args[3], $registry->get('log')->entries]);
		}

		foreach (['native_success', 'native_false', 'disabled', 'template_error', 'database_error', 'adapter_error'] as $name) {
			$engine = $name === 'disabled' ? '' : ($name === 'adapter_error' ? 'ExceptionTestTransport' : 'mail');
			$registry = registry(1, $engine);
			$sentinel = new DomainException('Synthetic ' . $name);
			if ($name === 'template_error') { $registry->get('load')->error = $sentinel; }
			if ($name === 'database_error') { $registry->get('db')->error = $sentinel; }
			\Opencart\System\Library\Mail\NativeTestTransport::$error = $sentinel;
			\Opencart\System\Library\Mail\NativeTestTransport::$result = $name !== 'native_false';
			\Opencart\System\Library\Mail\NativeTestTransport::$calls = 0;
			$order = new \Opencart\Catalog\Controller\Mail\Order($registry);
			$route = 'checkout/order.addHistory';
			$args = [42, 2, '', true];
			$observed = observe(function() use ($order, &$route, &$args): void { $order->index($route, $args); });
			$negative = str_ends_with($name, '_error');
			check($report, 'HISTORY/' . $name . '/CALLER', true, $negative ? $observed['error'] === $sentinel : $observed['error'] === null);
			check($report, 'HISTORY/' . $name . '/NOTIFY', !in_array($name, ['native_false', 'disabled']), $args[3]);
			check($report, 'HISTORY/' . $name . '/LOG', $name === 'native_false' ? ['Order #42 mail: Error: Mail was not accepted for delivery!'] : [], $registry->get('log')->entries);
			check($report, 'HISTORY/' . $name . '/NATIVE_CALLS', (int)in_array($name, ['native_success', 'native_false']), \Opencart\System\Library\Mail\NativeTestTransport::$calls);
			check($report, 'HISTORY/' . $name . '/WARNINGS', [], $observed['warnings']);
		}

		foreach (['upload/system/engine/autoloader.php', 'upload/system/engine/registry.php', 'upload/system/engine/controller.php', 'upload/system/library/mail.php', 'upload/system/library/mail/mail.php', 'upload/system/library/mail/smtp.php', 'upload/system/library/mail/transport_exception.php', 'upload/catalog/controller/mail/order.php'] as $path) {
			$report['sources'][] = ['path' => $path, 'sha256' => is_file($root . '/' . $path) ? hash_file('sha256', $root . '/' . $path) : null];
		}

		$ids = array_column($report['assertions'], 'id');
		if (!$ids || count($ids) !== count(array_unique($ids))) { throw new RuntimeException('Invalid assertion inventory'); }
		$report['completed'] = true;
		$exit = (int)in_array(false, array_column($report['assertions'], 'pass'), true);
	} catch (Throwable $error) {
		$report['harness_error'] = get_class($error) . ': ' . $error->getMessage();
	}

	$report['exit'] = $exit;
	$report['assertion_count'] = count($report['assertions']);
	$report['failed'] = array_column(array_filter($report['assertions'], fn(array $row): bool => !$row['pass']), 'id');
	echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
	exit($exit);
}
