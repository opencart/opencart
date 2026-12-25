<?php
/**
 * Checks that submitted select, radio and checkbox option values are validated.
 *
 * A required option was only checked to be non-empty, so posting a value that
 * does not exist bypassed the required choice and its price was never added.
 * The submitted values must be product_option_value ids of that option.
 *
 *   php tools/cart/check-option.php
 */
namespace Tools\Cart;

$root = dirname(__DIR__, 2);
$file = 'upload/catalog/controller/checkout/cart.php';
$code = (string)file_get_contents($root . '/' . $file);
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
	global $code, $file, $errors;

	if (preg_match_all($pattern, $code) !== $count) {
		echo $file . ' ' . $message . "\n";

		$errors++;
	}
}

check("/\\\$product_option\\['type'\\] == 'select' \\|\\| \\\$product_option\\['type'\\] == 'radio' \\|\\| \\\$product_option\\['type'\\] == 'checkbox'/", 1, 'does not validate select, radio and checkbox option values');
check("/array_column\\(\\\$product_option\\['product_option_value'\\], 'product_option_value_id'\\)/", 1, 'does not compare against the values of the option');
check("/!is_scalar\\(\\\$product_option_value_id\\) \\|\\| !in_array\\(\\(int\\)\\\$product_option_value_id, \\\$product_option_value_ids, true\\)/", 1, 'does not reject a nested-array or non-option value');

echo 'cart option checked, ' . $errors . ' errors' . "\n";

exit($errors ? 1 : 0);
