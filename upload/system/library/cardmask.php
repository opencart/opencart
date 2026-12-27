<?php
/**
 * @package		OpenCart
 * @author		Daniel Kerr
 * @copyright	Copyright (c) 2005 - 2017, OpenCart, Ltd. (https://www.opencart.com/)
 * @license		https://opensource.org/licenses/GPL-3.0
 * @link		https://www.opencart.com
*/

/**
 * Cardmask class
 *
 * Redacts cardholder data and payment secrets from a message before it is
 * written to a payment gateway's debug log. Returns a safe-to-log string:
 * primary account numbers are reduced to their last 4 digits, and security
 * codes, cardholder names, expiry dates and credentials are removed.
 *
 * This only sanitises the copy written to the log. It never alters the data
 * sent to the payment gateway.
 */
class Cardmask {
	/**
	 * @param	mixed	$message	String, array or object about to be logged.
	 *
	 * @return	string	Sanitised, safe-to-log representation.
	 */
	public static function mask($message) {
		$text = is_string($message) ? $message : print_r($message, true);

		// --- 1. XML request payloads (realex_remote / globalpay_remote / firstdata_remote). ---
		// Tag names are matched case-insensitively and allow an optional namespace
		// prefix (e.g. <v1:CardNumber>). The inner content is matched with [^<]*
		// (text only, never across a tag or newline), so every rule is linear and
		// free of catastrophic backtracking.

		// 1a. Remove the content of sensitive leaf elements. A security code directly
		// in <cvn>/<cvv>/... is masked here; one wrapped as <cvn><number>...</number></cvn>
		// is left for 1b, which masks its nested <number>. The attribute part is [^<>]*
		// so it cannot run past the element's own start tag.
		$kill_tags = 'cvv2?|cvc|cvn|cv2|cardcodevalue|cardcode|securitycode'
			. '|chname|cardholdersname|cardholdername|cardholder|cardname|nameoncard'
			. '|expdate|expmonth|expyear|expirymonth|expiryyear|expirationdate|expirydate'
			. '|sha1hash|hash|signature';
		$text = preg_replace('#<((?:\w+:)?(?:' . $kill_tags . '))\b[^<>]*>[^<]*</\1>#i', '<$1>***</$1>', $text);

		// 1b. Card-number elements -> keep last 4 (maskPan strips any separators, so a
		// PAN broken over several lines inside the element is still reduced to last 4).
		$pan_tags = 'number|cardnumber|card_number|pan|accountnumber';
		$text = preg_replace_callback('#(<((?:\w+:)?(?:' . $pan_tags . '))\b[^<>]*>)([^<]*)(</\2>)#i', function ($m) {
			return $m[1] . self::maskPan($m[3]) . $m[4];
		}, $text);

		// --- 2. Arrays dumped via print_r(...) and "key => value" lines. ---
		// Only horizontal whitespace is consumed around "=>", so a rule can never
		// reach across a newline into the next (possibly non-sensitive) line.

		// 2a. Card-number keys -> keep last 4. The whole value is captured so a PAN is
		// masked regardless of how it is grouped (spaces, dashes, NBSP, etc.). Any
		// following lines that hold nothing but digits and digit separators are captured
		// too, so a PAN split over several lines (e.g. a newline injected into the field)
		// is still reduced to last 4. Such continuation lines can never be a sibling key
		// (those contain "[...] =>") or a nested array dump (those contain letters), so
		// legitimate structure is left intact.
		$pan_keys = 'cc_number|card_number|cardnumber|card_no|number|pan|account|accountnumber';
		$text = preg_replace_callback('#(\[[ \t]*(?:' . $pan_keys . ')[ \t]*\][ \t]*=>[ \t]*)([^\r\n]*(?:\r?\n[ \t]*[0-9][0-9 \t-]*)*)#i', function ($m) {
			return $m[1] . self::maskPan($m[2]);
		}, $text);

		// 2b. Remove the value of security-code, cardholder-name, expiry and secret keys.
		$remove_keys = array(
			// security code
			'cc_cvv2', 'cc_cvv', 'cc_cvc', 'cvv2', 'cvv', 'cvc', 'cv2', 'cvn',
			'securitycode', 'security_code', 'card_security_code',
			// cardholder name
			'cc_owner', 'cardholder', 'card_holder', 'chname', 'cc_name', 'card_name', 'name_on_card',
			// expiry / start date
			'cc_expire', 'cc_expire_date_month', 'cc_expire_date_year',
			'cc_start_date_month', 'cc_start_date_year', 'cc_issue',
			'expdate', 'expiry', 'expirydate', 'exp_month', 'exp_year', 'expmonth', 'expyear',
			// secrets / signatures / auth
			'password', 'api_key', 'apikey', 'secret', 'secret_key', 'secret_token',
			'private_key', 'token', 'access_token', 'merchant_password', 'signature',
			'authorization', 'sha1hash', 'hash',
		);
		$remove_alt = implode('|', array_map('preg_quote', $remove_keys));
		$text = preg_replace('#(\[[ \t]*(?:' . $remove_alt . ')[ \t]*\][ \t]*=>[ \t]*)[^\r\n]*#i', '$1***', $text);

		// --- 3. Authorization headers (e.g. cardconnect sends HTTP Basic auth). ---
		// The separator is written as one branch (a colon, or whitespace) rather than two
		// adjacent optional-whitespace runs, so a long run of spaces cannot be re-split
		// between quantifiers when the scheme does not follow.
		$text = preg_replace('#(Authorization(?:[ \t]*:[ \t]*|[ \t]+)(?:Basic|Bearer)[ \t]+)\S+#i', '$1***', $text);

		// --- 4. Safety net: an unbroken 13-19 digit run that passes the Luhn check ---
		// (a primary account number under some key this helper does not list) -> keep
		// last 4. Runs with separators are not matched here, so grouped identifiers
		// such as order numbers are left readable.
		$text = preg_replace_callback('#(?<![0-9])[0-9]{13,19}(?![0-9])#', function ($m) {
			return self::luhn($m[0]) ? self::maskPan($m[0]) : $m[0];
		}, $text);

		return $text;
	}

	/**
	 * Mask a value that is expected to hold a card number.
	 *   - 12+ digits (a PAN): keep the last 4 digits.
	 *   - shorter value made only of digits and separators (e.g. a security code,
	 *     even if padded with tabs or a non-breaking space): remove entirely.
	 *   - value that carries other text (e.g. a merchant account name): leave unchanged.
	 *
	 * @param	string	$value
	 *
	 * @return	string
	 */
	private static function maskPan($value) {
		$value = (string)$value;

		$digits = preg_replace('/\D/', '', $value);
		$len = strlen($digits);

		if ($len >= 12) {
			return str_repeat('*', $len - 4) . substr($digits, -4);
		}

		// Separators here are any whitespace, a dash, or a UTF-8 non-breaking space
		// (0xC2 0xA0); if only those and digits remain, the value is a bare code.
		if ($len > 0 && preg_replace('/[\d\s\-]|\xc2\xa0/', '', $value) === '') {
			return str_repeat('*', $len);
		}

		return $value;
	}

	/**
	 * Luhn (mod-10) check, used by the safety net to avoid masking random digits.
	 *
	 * @param	string	$digits
	 *
	 * @return	bool
	 */
	private static function luhn($digits) {
		$sum = 0;
		$alt = false;

		for ($i = strlen($digits) - 1; $i >= 0; $i--) {
			$n = (int)$digits[$i];

			if ($alt) {
				$n *= 2;

				if ($n > 9) {
					$n -= 9;
				}
			}

			$sum += $n;
			$alt = !$alt;
		}

		return ($sum % 10) === 0;
	}
}
