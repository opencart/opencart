<?php
/**
 * Basic SMTP mail class
 */
namespace Opencart\System\Library\Mail;
/**
 * Class Smtp
 */
class Smtp {
	/**
	 * @var array<string, mixed>
	 */
	protected array $option = [];
	/**
	 * @var array<string, false|int>
	 */
	protected array $default = [
		'smtp_port'    => 25,
		'smtp_timeout' => 5,
		'max_attempts' => 3,
		'verp'         => false
	];

	/**
	 * Constructor
	 *
	 * @param array<string, mixed> $option
	 */
	public function __construct(array $option = []) {
		foreach ($this->default as $key => $value) {
			if (!isset($option[$key])) {
				$option[$key] = $value;
			}
		}

		$this->option = $option;
	}

	/**
	 * Send
	 *
	 * @return bool
	 */
	public function send(): bool {
		if (empty($this->option['smtp_hostname'])) {
			throw new \Exception('Error: SMTP hostname required!');
		}

		if (empty($this->option['smtp_username'])) {
			throw new \Exception('Error: SMTP username required!');
		}

		if (empty($this->option['smtp_password'])) {
			throw new \Exception('Error: SMTP password required!');
		}

		if (empty($this->option['smtp_port'])) {
			throw new \Exception('Error: SMTP port required!');
		}

		if (empty($this->option['smtp_timeout'])) {
			throw new \Exception('Error: SMTP timeout required!');
		}

		if (is_array($this->option['to'])) {
			$recipients = array_map(fn ($addr): string => $this->sanitizeHeader((string)$addr), $this->option['to']);
			$to = implode(',', $recipients);
		} else {
			$to = $this->sanitizeHeader((string)$this->option['to']);
			$recipients = [$to];
		}

		$from = $this->sanitizeHeader((string)$this->option['from']);
		$reply_to = !empty($this->option['reply_to']) ? $this->sanitizeHeader((string)$this->option['reply_to']) : '';

		$boundary = '----=_NextPart_' . md5((string)time());

		$header = 'MIME-Version: 1.0' . PHP_EOL;
		$header .= 'To: <' . $to . '>' . PHP_EOL;
		$header .= 'Subject: =?UTF-8?B?' . base64_encode($this->option['subject']) . '?=' . PHP_EOL;
		$header .= 'Date: ' . date('D, d M Y H:i:s O') . PHP_EOL;
		$header .= 'From: =?UTF-8?B?' . base64_encode($this->option['sender']) . '?= <' . $from . '>' . PHP_EOL;

		if (!$reply_to) {
			$header .= 'Reply-To: =?UTF-8?B?' . base64_encode($this->option['sender']) . '?= <' . $from . '>' . PHP_EOL;
		} else {
			$header .= 'Reply-To: =?UTF-8?B?' . base64_encode($reply_to) . '?= <' . $reply_to . '>' . PHP_EOL;
		}

		$header .= 'Message-ID: <' . base_convert(str_replace(['.', ' '], '', microtime()), 10, 36) . '.' . bin2hex(random_bytes(8)) . substr($from, strrpos($from, '@')) . '>' . PHP_EOL;
		$header .= 'Return-Path: ' . $from . PHP_EOL;
		$header .= 'X-Mailer: PHP/' . PHP_VERSION . PHP_EOL;
		$header .= 'Content-Type: multipart/mixed; boundary="' . $boundary . '"' . PHP_EOL . PHP_EOL;

		$message = '--' . $boundary . PHP_EOL;

		if (empty($this->option['html'])) {
			$message .= 'Content-Type: text/plain; charset="utf-8"' . PHP_EOL;
			$message .= 'Content-Transfer-Encoding: base64' . PHP_EOL . PHP_EOL;
			$message .= chunk_split(base64_encode($this->option['text'])) . PHP_EOL;
		} else {
			$message .= 'Content-Type: multipart/alternative; boundary="' . $boundary . '_alt"' . PHP_EOL . PHP_EOL;
			$message .= '--' . $boundary . '_alt' . PHP_EOL;
			$message .= 'Content-Type: text/plain; charset="utf-8"' . PHP_EOL;
			$message .= 'Content-Transfer-Encoding: base64' . PHP_EOL . PHP_EOL;

			if (!empty($this->option['text'])) {
				$message .= chunk_split(base64_encode($this->option['text'])) . PHP_EOL;
			} else {
				$message .= chunk_split(base64_encode(strip_tags($this->option['html']))) . PHP_EOL;
			}

			$message .= '--' . $boundary . '_alt' . PHP_EOL;
			$message .= 'Content-Type: text/html; charset="utf-8"' . PHP_EOL;
			$message .= 'Content-Transfer-Encoding: base64' . PHP_EOL . PHP_EOL;
			$message .= chunk_split(base64_encode($this->option['html'])) . PHP_EOL;
			$message .= '--' . $boundary . '_alt--' . PHP_EOL;
		}

		if (!empty($this->option['attachments'])) {
			foreach ($this->option['attachments'] as $attachment) {
				if (is_file($attachment)) {
					$size = filesize($attachment);

					if ($size === false || $size === 0) {
						continue;
					}

					$handle = fopen($attachment, 'r');

					if (!$handle) {
						continue;
					}

					$content = fread($handle, $size);

					fclose($handle);

					$attachment_name = str_replace('"', '', $this->sanitizeHeader(basename($attachment)));

					$message .= '--' . $boundary . PHP_EOL;
					$message .= 'Content-Type: application/octet-stream; name="' . $attachment_name . '"' . PHP_EOL;
					$message .= 'Content-Transfer-Encoding: base64' . PHP_EOL;
					$message .= 'Content-Disposition: attachment; filename="' . $attachment_name . '"' . PHP_EOL;
					$message .= 'Content-ID: <' . urlencode($attachment_name) . '>' . PHP_EOL;
					$message .= 'X-Attachment-Id: ' . urlencode($attachment_name) . PHP_EOL . PHP_EOL;
					$message .= chunk_split(base64_encode($content));
				}
			}
		}

		$message .= '--' . $boundary . '--' . PHP_EOL;

		$hostname = $this->option['smtp_hostname'];

		// tls:// always requires STARTTLS, without a prefix it is used if the server offers it and tcp:// never uses it
		$tls_required = str_starts_with($hostname, 'tls://');
		$tls_if_offered = !str_contains($hostname, '://');

		if ($tls_required) {
			$hostname = substr($hostname, 6);
		}

		$handle = fsockopen($hostname, $this->option['smtp_port'], $errno, $errstr, $this->option['smtp_timeout']);

		if (!$handle) {
			throw new TransportException('Error: Could not connect to SMTP server (' . $errno . ')!');
		}

		try {
			if (substr(PHP_OS, 0, 3) != 'WIN') {
				stream_set_timeout($handle, $this->option['smtp_timeout'], 0);
			}

			while ($line = fgets($handle, 515)) {
				if (substr($line, 3, 1) == ' ') {
					break;
				}
			}

			fwrite($handle, 'EHLO ' . getenv('SERVER_NAME') . "\r\n");

			$reply = '';

			while ($line = fgets($handle, 515)) {
				$reply .= $line;

				//some SMTP servers respond with 220 code before responding with 250. hence, we need to ignore 220 response string
				if (substr($reply, 0, 3) == 220 && substr($line, 3, 1) == ' ') {
					$reply = '';

					continue;
				} elseif (substr($line, 3, 1) == ' ') {
					break;
				}
			}

			if (substr($reply, 0, 3) != 250) {
				throw new TransportException('Error: EHLO not accepted from server!');
			}

			// The first line of the reply is the name of the server, the extensions start on the second one
			if ($tls_required || ($tls_if_offered && preg_match('/\n250[ -]STARTTLS\s*$/im', $reply))) {
				fwrite($handle, 'STARTTLS' . "\r\n");

				$this->handleReply($handle, 220, 'Error: STARTTLS not accepted from server!');

				if (!$tls_required) {
					// The admin has not asked for a secure connection, so a certificate that is not valid must not stop the
					// mail. The password was sent unencrypted before, this still hides it from anyone who only listens.
					stream_context_set_option($handle, 'ssl', 'verify_peer', false);
					stream_context_set_option($handle, 'ssl', 'verify_peer_name', false);
				}

				if (stream_socket_enable_crypto($handle, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
					throw new TransportException('Error: TLS could not be established!');
				}

				fwrite($handle, 'EHLO ' . getenv('SERVER_NAME') . "\r\n");

				$this->handleReply($handle, 250, 'Error: EHLO not accepted from server!');
			}

			fwrite($handle, 'AUTH LOGIN' . "\r\n");

			$this->handleReply($handle, 334, 'Error: AUTH LOGIN not accepted from server!');

			fwrite($handle, base64_encode($this->option['smtp_username']) . "\r\n");

			$this->handleReply($handle, 334, 'Error: Username not accepted from server!');

			fwrite($handle, base64_encode($this->option['smtp_password']) . "\r\n");

			$this->handleReply($handle, 235, 'Error: Password not accepted from server!');

			if ($this->option['verp']) {
				fwrite($handle, 'MAIL FROM: <' . $from . '>XVERP' . "\r\n");
			} else {
				fwrite($handle, 'MAIL FROM: <' . $from . '>' . "\r\n");
			}

			$this->handleReply($handle, 250, 'Error: MAIL FROM not accepted from server!');

			foreach ($recipients as $recipient) {
				fwrite($handle, 'RCPT TO: <' . $recipient . '>' . "\r\n");

				$reply = $this->handleReply($handle, false, 'RCPT TO');

				if ((substr($reply, 0, 3) != 250) && (substr($reply, 0, 3) != 251)) {
					throw new TransportException('Error: RCPT TO not accepted from server!');
				}
			}

			fwrite($handle, 'DATA' . "\r\n");

			$this->handleReply($handle, 354, 'Error: DATA not accepted from server!');

			// According to rfc 821 we should not send more than 1000 including the CRLF
			$message = str_replace("\r\n", "\n", $header . $message);
			$message = str_replace("\r", "\n", $message);

			$lines = explode("\n", $message);

			foreach ($lines as $line) {
				// see https://php.watch/versions/8.2/str_split-empty-string-empty-array
				$results = ($line === '') ? [''] : str_split($line, 998);

				foreach ($results as $result) {
					if (str_starts_with($result, '.')) {
						$result = '.' . $result;
					}

					fwrite($handle, $result . "\r\n");
				}
			}

			fwrite($handle, '.' . "\r\n");

			$this->handleReply($handle, 250, 'Error: DATA not accepted from server!');

			return true;
		} finally {
			fclose($handle);
		}
	}

	/**
	 * @param resource     $handle
	 * @param false|int    $status_code
	 * @param false|string $error_text
	 * @param int          $counter
	 *
	 * @return string
	 */
	private function handleReply($handle, $status_code = false, $error_text = false, int $counter = 0): string {
		$reply = '';

		while (($line = fgets($handle, 515)) !== false) {
			$reply .= $line;

			if (substr($line, 3, 1) == ' ') {
				break;
			}
		}

		// Handle slowish server responses (generally due to policy servers)
		if (!$line && empty($reply) && $counter < $this->option['max_attempts']) {
			sleep(1);

			$counter++;

			return $this->handleReply($handle, $status_code, $error_text, $counter);
		}

		if ($status_code) {
			if (substr($reply, 0, 3) != $status_code) {
				throw new TransportException($error_text);
			}
		}

		return $reply;
	}

	/**
	 * Sanitize Header
	 *
	 * @param string $value
	 *
	 * @return string
	 */
	private function sanitizeHeader(string $value): string {
		return str_replace(["\r", "\n", "\0"], '', $value);
	}
}
