<?php
namespace Opencart\System\Library;
/**
 * Class TOTP
 *
 * Time-based one-time passwords (RFC 6238), as created by authenticator apps: SHA-1, 6 digits, a new code every 30 seconds.
 *
 * @package Opencart\System\Library
 */
class Totp {
	/**
	 * @var string Base32 alphabet (RFC 4648)
	 */
	private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
	/**
	 * @var int seconds until the next code
	 */
	private const PERIOD = 30;
	/**
	 * @var string
	 */
	private string $secret;

	/**
	 * Constructor
	 *
	 * @param string $secret base32, as shown to the user
	 */
	public function __construct(string $secret) {
		$this->secret = $secret;
	}

	/**
	 * Create Secret
	 *
	 * @return string 160 bits as base32, the length that RFC 4226 recommends
	 */
	public static function createSecret(): string {
		$secret = '';

		foreach (str_split(random_bytes(32)) as $byte) {
			$secret .= self::ALPHABET[ord($byte) & 31];
		}

		return $secret;
	}

	/**
	 * Get Code
	 *
	 * @param int $step number of the period since 1970
	 *
	 * @return string
	 */
	public function getCode(int $step): string {
		$bits = '';

		foreach (str_split($this->secret) as $character) {
			$bits .= sprintf('%05b', (int)strpos(self::ALPHABET, $character));
		}

		$key = '';

		foreach (str_split($bits, 8) as $byte) {
			if (strlen($byte) == 8) {
				$key .= chr((int)bindec($byte));
			}
		}

		$hash = hash_hmac('sha1', pack('J', $step), $key, true);

		$number = unpack('N', $hash, ord($hash[19]) & 15);

		return sprintf('%06d', ($number[1] & 0x7FFFFFFF) % 1000000);
	}

	/**
	 * Verify
	 *
	 * Also takes the code before and after the current one, for clocks that differ a little.
	 *
	 * @param string $code
	 * @param int    $last step of the last code that was used, only later codes are valid
	 *
	 * @return int the step of the code, 0 if it is wrong
	 */
	public function verify(string $code, int $last = 0): int {
		$step = 0;

		$now = intdiv(time(), self::PERIOD);

		for ($i = $now - 1; $i <= $now + 1; $i++) {
			if (hash_equals($this->getCode($i), $code) && $i > $last) {
				$step = $i;
			}
		}

		return $step;
	}

	/**
	 * Get URI
	 *
	 * The text of the QR code that authenticator apps read.
	 *
	 * @param string $issuer
	 * @param string $account
	 *
	 * @return string
	 */
	public function getUri(string $issuer, string $account): string {
		$issuer = rawurlencode(str_replace(':', '', $issuer));

		return 'otpauth://totp/' . $issuer . ':' . rawurlencode($account) . '?secret=' . $this->secret . '&issuer=' . $issuer;
	}
}
