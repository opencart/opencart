<?php
namespace Opencart\System\Library\Mail;
/**
 * Class Mail
 *
 * Basic PHP mail class
 */
class Mail {
	/**
	 * @var array<string, mixed>
	 */
	protected array $option = [];

	/**
	 * Constructor
	 *
	 * @param array<string, mixed> $option
	 */
	public function __construct(array $option = []) {
		$this->option = $option;
	}

	/**
	 * Send
	 *
	 * @return bool
	 */
	public function send(): bool {
		if (is_array($this->option['to'])) {
			$to = implode(',', array_map(fn ($addr): string => $this->sanitizeHeader((string)$addr), $this->option['to']));
		} else {
			$to = $this->sanitizeHeader((string)$this->option['to']);
		}

		$from = $this->sanitizeHeader((string)$this->option['from']);
		$reply_to = !empty($this->option['reply_to']) ? $this->sanitizeHeader((string)$this->option['reply_to']) : '';

		$eol = "\r\n";

		$boundary = '----=_NextPart_' . md5((string)time());

		$header  = 'MIME-Version: 1.0' . $eol;
		$header .= 'Date: ' . date('D, d M Y H:i:s O') . $eol;
		$header .= 'From: =?UTF-8?B?' . base64_encode($this->option['sender']) . '?= <' . $from . '>' . $eol;

		if (!$reply_to) {
			$header .= 'Reply-To: =?UTF-8?B?' . base64_encode($this->option['sender']) . '?= <' . $from . '>' . $eol;
		} else {
			$header .= 'Reply-To: =?UTF-8?B?' . base64_encode($reply_to) . '?= <' . $reply_to . '>' . $eol;
		}

		$header .= 'Return-Path: ' . $from . $eol;
		$header .= 'X-Mailer: PHP/' . PHP_VERSION . $eol;
		$header .= 'Content-Type: multipart/mixed; boundary="' . $boundary . '"' . $eol . $eol;

		$message = '--' . $boundary . $eol;

		if (empty($this->option['html'])) {
			$message .= 'Content-Type: text/plain; charset="utf-8"' . $eol;
			$message .= 'Content-Transfer-Encoding: base64' . $eol . $eol;
			$message .= chunk_split(base64_encode($this->option['text'])) . $eol;
		} else {
			$message .= 'Content-Type: multipart/alternative; boundary="' . $boundary . '_alt"' . $eol . $eol;
			$message .= '--' . $boundary . '_alt' . $eol;
			$message .= 'Content-Type: text/plain; charset="utf-8"' . $eol;
			$message .= 'Content-Transfer-Encoding: base64' . $eol . $eol;

			if (!empty($this->option['text'])) {
				$message .= chunk_split(base64_encode($this->option['text'])) . $eol;
			} else {
				$message .= chunk_split(base64_encode(html_entity_decode(strip_tags($this->option['html']), ENT_QUOTES, 'UTF-8'))) . $eol;
			}

			$message .= '--' . $boundary . '_alt' . $eol;
			$message .= 'Content-Type: text/html; charset="utf-8"' . $eol;
			$message .= 'Content-Transfer-Encoding: base64' . $eol . $eol;
			$message .= chunk_split(base64_encode($this->option['html'])) . $eol;
			$message .= '--' . $boundary . '_alt--' . $eol;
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

					$message .= '--' . $boundary . $eol;
					$message .= 'Content-Type: application/octet-stream; name="' . $attachment_name . '"' . $eol;
					$message .= 'Content-Transfer-Encoding: base64' . $eol;
					$message .= 'Content-Disposition: attachment; filename="' . $attachment_name . '"' . $eol;
					$message .= 'Content-ID: <' . urlencode($attachment_name) . '>' . $eol;
					$message .= 'X-Attachment-Id: ' . urlencode($attachment_name) . $eol . $eol;
					$message .= chunk_split(base64_encode($content));
				}
			}
		}

		$message .= '--' . $boundary . '--' . $eol;

		ini_set('sendmail_from', $from);

		if (!empty($this->option['parameter'])) {
			return mail($to, '=?UTF-8?B?' . base64_encode($this->option['subject']) . '?=', $message, $header, $this->option['parameter']);
		} else {
			return mail($to, '=?UTF-8?B?' . base64_encode($this->option['subject']) . '?=', $message, $header);
		}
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
