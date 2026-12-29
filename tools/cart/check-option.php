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


// Behavioural check: run the cart add() action with stubbed registry services
// for a product with a required select option (values 100 and 101) and a
// checkbox option (values 200 and 201). A value that is not a value of the
// option must be rejected and the product must not be added to the cart.
require $root . '/upload/system/engine/registry.php';
require $root . '/upload/system/engine/controller.php';
require $root . '/upload/catalog/controller/checkout/cart.php';

$add = function (array $option) use ($root): array {
	$registry = new \Opencart\System\Engine\Registry();

	$registry->set('load', new class {
		public function language(string $route): void {
		}

		public function model(string $route): void {
		}
	});
	$registry->set('language', new class {
		public function get(string $key): string {
			return match ($key) {
				'error_required' => '%s required!',
				'error_option' => 'Option could not be found!',
				'text_success' => 'success %s %s %s',
				default => $key
			};
		}
	});
	$registry->set('request', new class($option) {
		/** @var array<string, mixed> */
		public array $post;
		/** @var array<string, mixed> */
		public array $get = [];

		public function __construct(array $option) {
			$this->post = ['product_id' => 42, 'quantity' => 1, 'option' => $option];
		}
	});
	$registry->set('model_catalog_product', new class {
		/** @return array<string, mixed> */
		public function getProduct(int $product_id): array {
			return ['product_id' => 42, 'master_id' => 0, 'override' => [], 'variant' => [], 'name' => 'Test'];
		}

		/** @return array<int, array<string, mixed>> */
		public function getOptions(int $product_id): array {
			return [
				['product_option_id' => 10, 'type' => 'select', 'required' => 1, 'name' => 'Size', 'product_option_value' => [['product_option_value_id' => 100], ['product_option_value_id' => 101]]],
				['product_option_id' => 11, 'type' => 'checkbox', 'required' => 0, 'name' => 'Extras', 'product_option_value' => [['product_option_value_id' => 200], ['product_option_value_id' => 201]]]
			];
		}

		/** @return array<int, mixed> */
		public function getSubscriptions(int $product_id): array {
			return [];
		}
	});
	$cart = new class {
		public int $added = 0;

		public function add(int $product_id, int $quantity, array $option, int $subscription_plan_id): void {
			$this->added++;
		}
	};
	$registry->set('cart', $cart);
	$registry->set('url', new class {
		public function link(string $route, string $args = '', bool $js = false): string {
			return 'link:' . $route;
		}
	});
	$registry->set('config', new class {
		public function get(string $key): string {
			return 'en-gb';
		}
	});
	$registry->set('session', new class {
		/** @var array<string, mixed> */
		public array $data = [];
	});
	$response = new class {
		public string $output = '';

		public function addHeader(string $header): void {
		}

		public function setOutput(string $output): void {
			$this->output = $output;
		}
	};
	$registry->set('response', $response);

	(new \Opencart\Catalog\Controller\Checkout\Cart($registry))->add();

	return [(array)json_decode($response->output, true), $cart->added];
};

[$json, $added] = $add([10 => 999999]);

if (!isset($json['error']['option_10']) || $added !== 0) {
	echo "adding a product with a select value that does not exist is not rejected\n";

	$errors++;
}

[$json, $added] = $add([10 => 100, 11 => [999]]);

if (!isset($json['error']['option_11']) || $added !== 0) {
	echo "adding a product with a checkbox value that does not exist is not rejected\n";

	$errors++;
}

[$json, $added] = $add([10 => 100, 11 => [200, 201]]);

if (!isset($json['success']) || $added !== 1) {
	echo "adding a product with valid option values does not work\n";

	$errors++;
}

echo 'cart option checked, ' . $errors . ' errors' . "\n";

exit($errors ? 1 : 0);
