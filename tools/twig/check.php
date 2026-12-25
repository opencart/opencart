<?php
/**
 * Checks that every value that a template prints is escaped.
 *
 * The store itself escapes the values in the HTML of its templates, see upload/system/library/template/escape.php. For this, each
 * value needs one place where it can be escaped: it can not be in a tag or in an attribute without quotes, and the place must
 * not depend on the branches of an if in front of it.
 *
 * Only the template knows what a value in a script or an event handler is for, so there it has to end with escape('js').
 *
 *   php tools/twig/check.php          checks the templates of the store
 *   php tools/twig/check.php --test   checks the examples in tools/twig/tests
 */
namespace Tools\Twig;

use Opencart\System\Library\Template\Context;
use Opencart\System\Library\Template\Escape;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\ForNode;
use Twig\Node\IfNode;
use Twig\Node\Node;
use Twig\Node\PrintNode;
use Twig\Node\SetNode;
use Twig\Node\TextNode;
use Twig\Source;

require __DIR__ . '/../../upload/system/storage/vendor/autoload.php';
require __DIR__ . '/../../upload/system/library/template/context.php';
require __DIR__ . '/../../upload/system/library/template/escape.php';
require __DIR__ . '/../../upload/system/library/template/escaped.php';

/**
 * Is Escaped
 *
 * @param Node $node
 *
 * @return bool
 */
function is_escaped(Node $node): bool {
	if ($node instanceof ConstantExpression) {
		return true;
	}

	// a ? b : c|escape('js') only escapes c, so both sides are checked
	if ($node->hasNode('test') && $node->hasNode('left') && $node->hasNode('right')) {
		return is_escaped($node->getNode('left')) && is_escaped($node->getNode('right'));
	}

	if (!$node instanceof FilterExpression || !in_array($node->getAttribute('twig_callable')->getName(), ['escape', 'e'], true)) {
		return false;
	}

	$arguments = iterator_to_array($node->getNode('arguments'));
	$strategy = $arguments[0] ?? $arguments['strategy'] ?? null;

	return $strategy instanceof ConstantExpression && $strategy->getAttribute('value') === 'js';
}

/**
 * Check
 *
 * @param Node                   $node
 * @param array<string, Context> $contexts where the HTML can be, it depends on the branches in front of the node
 *
 * @return array<int, string> the lines with an error
 */
function check(Node $node, array &$contexts): array {
	if ($node instanceof TextNode) {
		foreach ($contexts as $context) {
			$context->read($node->getAttribute('data'));
		}

		$contexts = merge($contexts);

		return [];
	}

	if ($node instanceof PrintNode) {
		$places = array_unique(array_map(fn (Context $context): string => $context->getPlace(), array_values($contexts)));

		if (count($places) > 1) {
			return [$node->getTemplateLine() => 'prints a value at a place that depends on an if or a loop'];
		}

		if ($places[0] === '') {
			return [$node->getTemplateLine() => 'prints a value into a tag, into an attribute without quotes or behind another value at the start of a URL'];
		}

		if ($places[0] === 'script' && !is_escaped($node->getNode('expr'))) {
			return [$node->getTemplateLine() => 'prints a value into a script without |escape(\'js\')'];
		}

		return [];
	}

	$errors = [];

	if ($node instanceof IfNode) {
		$ends = [];

		// The tests are a list of conditions and what they are for, one after the other
		$branches = array_column(array_chunk(iterator_to_array($node->getNode('tests')), 2), 1);

		if ($node->hasNode('else')) {
			$branches[] = $node->getNode('else');
		} else {
			$ends[] = $contexts;
		}

		foreach ($branches as $branch) {
			$end = merge($contexts);

			$errors += check($branch, $end);

			$ends[] = $end;
		}

		$contexts = merge(...$ends);
	} elseif ($node instanceof ForNode) {
		// The second time, the loop starts where it has ended the first time
		for ($i = 0; $i < 2; $i++) {
			$end = merge($contexts);

			$errors += check($node->getNode('body'), $end);

			$contexts = merge($contexts, $end);
		}

		if ($node->hasNode('else')) {
			$errors += check($node->getNode('else'), $contexts);
		}
	} elseif ($node instanceof SetNode) {
		$value = merge([new Context()]);

		foreach ($node as $child) {
			$errors += check($child, $value);
		}
	} else {
		foreach ($node as $child) {
			$errors += check($child, $contexts);
		}
	}

	return $errors;
}

/**
 * Merge
 *
 * @param array<int|string, Context> ...$contexts
 *
 * @return array<string, Context> a copy of every different one
 */
function merge(array ...$contexts): array {
	$merged = [];

	foreach (array_merge(...array_map('array_values', $contexts)) as $context) {
		$merged[serialize($context)] = clone $context;
	}

	return $merged;
}

$test = in_array('--test', $argv, true);
$root = dirname(__DIR__, 2);

$twig = new Environment(new ArrayLoader(), ['autoescape' => false]);

$files = [];

foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($test ? __DIR__ . '/tests' : $root . '/upload', \FilesystemIterator::SKIP_DOTS)) as $file) {
	if ($file->getExtension() === 'twig' && !str_contains(str_replace('\\', '/', $file->getPathname()), '/system/storage/')) {
		$files[] = $file->getPathname();
	}
}

sort($files);

$errors = 0;

foreach ($files as $file) {
	$code = (string)file_get_contents($file);
	$name = str_replace('\\', '/', substr($file, strlen($root) + 1));

	$module = $twig->parse($twig->tokenize(new Source($code, $name)));

	$lines = [];

	foreach (['body', 'blocks', 'macros'] as $part) {
		$contexts = merge([new Context()]);

		$lines += check($module->getNode($part), $contexts);
	}

	// The examples have a comment on every line that has to be reported
	$expected = $test ? preg_grep('/\{# report #\}/', explode("\n", "\n" . $code)) : [];

	foreach (array_diff_key($lines, $expected) as $line => $error) {
		echo $name . ':' . $line . ' ' . $error . "\n";

		$errors++;
	}

	foreach (array_diff_key($expected, $lines) as $line => $error) {
		echo $name . ':' . $line . ' has to be reported, but is not' . "\n";

		$errors++;
	}

	// If an example has data, the store has to print it like the .html file
	$json = substr($file, 0, -5) . '.json';

	if ($test && is_file($json)) {
		$info = json_decode((string)file_get_contents($json), true);

		$escape = new Escape();
		$escape->setLanguage($info['language']);

		foreach ($info['html'] as $html) {
			$escape->addHtml($html);
		}

		$html = (string)file_get_contents(substr($file, 0, -5) . '.html');

		// A modification can add its own values, they are printed as they are. The other values are still escaped.
		foreach (['' => $html, "{{ file }}\n" => $info['data']['file'] . "\n" . $html] as $change => $result) {
			$escape->setOriginal($change ? $file : '');

			$store = new Environment(new ArrayLoader([$name => $change . $code]), ['autoescape' => false]);
			$store->addExtension($escape);

			$output = explode("\n", $store->render($name, $info['data']));

			foreach (explode("\n", $result) as $key => $line) {
				if (!isset($output[$key]) || $output[$key] !== $line) {
					echo substr($name, 0, -5) . '.html:' . ($key + 1) . ' is different' . ($change ? ' after a change' : '') . ': ' . ($output[$key] ?? '') . "\n";

					$errors++;
				}
			}
		}
	}
}

echo count($files) . ' templates checked, ' . $errors . ' errors' . "\n";

exit($files && !$errors ? 0 : 1);
