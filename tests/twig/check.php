<?php
/**
 * Checks that every value a template prints into a script or an event handler ends with escape('js').
 *
 * A value that is code itself, such as JSON, ends with json_encode() or, when the controller has already encoded it, raw.
 * In quotes, as in JSON.parse('...'), it is not code and also needs escape('js').
 *
 * The template engine does not escape these values, because only the template knows what they are for. Input is escaped for
 * HTML, but in a script a quote or a line break in it still ends the string that the value is in.
 *
 * The template engine escapes the values in the HTML itself, see upload/system/library/template/escape.php. For this, a template
 * has to start with the comment {# autoescape #}, so this is checked, too.
 *
 *   php tests/twig/check.php          checks the templates of the store
 *   php tests/twig/check.php --test   checks the examples in tests/twig/tests
 */
namespace Tests\Twig;

use Template\Escape;
use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Loader\ArrayLoader;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\Node;
use Twig\Node\PrintNode;
use Twig\Node\TextNode;
use Twig\Source;

require __DIR__ . '/../../upload/system/storage/vendor/autoload.php';
require __DIR__ . '/../../upload/system/library/template/context.php';
require __DIR__ . '/../../upload/system/library/template/escaped.php';
require __DIR__ . '/../../upload/system/library/template/escape.php';

/**
 * Class ScriptContext
 *
 * Follows the HTML of a template, to know if the next value is in a script
 */
class ScriptContext {
	private string $state = 'html';
	private string $tag = '';
	private string $attribute = '';
	private string $quote = '';
	private string $value = '';
	private bool $code = true;
	private bool $quoted = false;

	/**
	 * Read
	 *
	 * @param string $html
	 *
	 * @return void
	 */
	public function read(string $html): void {
		$this->quoted = (bool)preg_match('/["\']$/', $html);

		while ($html !== '') {
			switch ($this->state) {
				case 'html':
					if (!preg_match('/<!--|<(\/?[a-z][^\s>\/]*)/i', $html, $match, PREG_OFFSET_CAPTURE)) {
						return;
					}

					$html = substr($html, $match[0][1] + strlen($match[0][0]));

					$this->tag = strtolower($match[1][0] ?? '');
					$this->state = $this->tag === '' ? 'comment' : 'tag';
					$this->code = true;
					break;
				case 'comment':
					$html = $this->after($html, '-->', 'html');
					break;
				case 'script':
					if (!preg_match('/<\/script/i', $html, $match, PREG_OFFSET_CAPTURE)) {
						return;
					}

					$html = substr($html, $match[0][1] + strlen($match[0][0]));

					$this->tag = '/script';
					$this->state = 'tag';
					break;
				case 'tag':
					// The name of an attribute can be split by a Twig tag, but its value starts right after the =
					if (!preg_match('/>|([^\s"\'>\/=]+)\s*=\s*(["\']?)/', $html, $match, PREG_OFFSET_CAPTURE)) {
						return;
					}

					$html = substr($html, $match[0][1] + strlen($match[0][0]));

					if ($match[0][0] === '>') {
						// <script type="text/template"> has HTML in it, which the browser does not run
						$this->state = $this->tag === 'script' && $this->code ? 'script' : 'html';
					} else {
						$this->attribute = strtolower($match[1][0]);
						$this->quote = $match[2][0];
						$this->value = '';
						$this->state = 'value';
					}
					break;
				case 'value':
					$length = $this->quote !== '' ? strcspn($html, $this->quote) : strcspn($html, " \t\r\n>");

					$this->value .= substr($html, 0, $length);

					if ($length === strlen($html)) {
						return;
					}

					$html = substr($html, $this->quote !== '' ? $length + 1 : $length);

					if ($this->attribute === 'type' && strtolower(trim($this->value)) === 'text/template') {
						$this->code = false;
					}

					$this->state = 'tag';
					break;
			}
		}
	}

	/**
	 * Is Script
	 *
	 * @return bool
	 */
	public function isScript(): bool {
		if ($this->state === 'value') {
			return str_starts_with($this->attribute, 'on') || preg_match('/^\s*javascript:/i', $this->value);
		}

		return $this->state === 'script';
	}

	/**
	 * Is Quoted
	 *
	 * @return bool
	 */
	public function isQuoted(): bool {
		return $this->quoted;
	}

	private function after(string $html, string $end, string $state): string {
		$position = strpos($html, $end);

		if ($position === false) {
			return '';
		}

		$this->state = $state;

		return substr($html, $position + strlen($end));
	}
}

/**
 * Is Escaped
 *
 * @param Node $node
 * @param bool $quoted the value is in quotes
 *
 * @return bool
 */
function is_escaped(Node $node, bool $quoted): bool {
	if ($node instanceof ConstantExpression) {
		return true;
	}

	// a ? b : c|escape('js') only escapes c, so both sides are checked
	if ($node->hasNode('test') && $node->hasNode('left') && $node->hasNode('right')) {
		return is_escaped($node->getNode('left'), $quoted) && is_escaped($node->getNode('right'), $quoted);
	}

	if (!$node instanceof FilterExpression) {
		return false;
	}

	$filter = $node->getAttribute('twig_callable')->getName();
	$arguments = iterator_to_array($node->getNode('arguments'));

	// With flags, json_encode() can leave a </script> in the value
	if (!$quoted && ($filter === 'raw' || ($filter === 'json_encode' && !$arguments))) {
		return true;
	}

	if (!in_array($filter, ['escape', 'e'], true)) {
		return false;
	}

	$strategy = $arguments[0] ?? $arguments['strategy'] ?? null;

	return $strategy instanceof ConstantExpression && $strategy->getAttribute('value') === 'js';
}

/**
 * Check
 *
 * @param Node          $node
 * @param ScriptContext $context
 *
 * @return array<int> the lines with a value that is not escaped
 */
function check(Node $node, ScriptContext $context): array {
	if ($node instanceof TextNode) {
		$context->read($node->getAttribute('data'));

		return [];
	}

	if ($node instanceof PrintNode) {
		return $context->isScript() && !is_escaped($node->getNode('expr'), $context->isQuoted()) ? [$node->getTemplateLine()] : [];
	}

	$lines = [];

	foreach ($node as $child) {
		$lines = array_merge($lines, check($child, $context));
	}

	return $lines;
}

/**
 * Render
 *
 * @param string               $code
 * @param string               $original the code before a change, or empty
 * @param array<string, mixed> $info     the data of the example
 *
 * @return array<int, string> the lines that the store prints
 */
function render(string $code, string $original, array $info): array {
	preg_match(Escape::COMMENT, $original ?: $code, $match);

	$escape = new Escape($match[1] ?? '', $original);
	$escape->setHtml(array_fill_keys($info['html'], true), array_fill_keys($info['language'], true), $info['data'], $info['data']);

	$twig = new Environment(new ArrayLoader(['example' => $code]), ['autoescape' => false]);
	$twig->addExtension($escape);

	return explode("\n", $twig->render('example', $info['data']));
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

	try {
		$module = $twig->parse($twig->tokenize(new Source($code, $name)));
	} catch (SyntaxError $e) {
		echo $name . ':' . $e->getTemplateLine() . ' ' . $e->getRawMessage() . "\n";

		$errors++;

		continue;
	}

	$lines = [];

	foreach (['body', 'blocks', 'macros'] as $part) {
		$lines = array_merge($lines, check($module->getNode($part), new ScriptContext()));
	}

	// A mail that is only text does not need the comment
	if (!preg_match(Escape::COMMENT, $code) && !$test && preg_match('/<[a-z!]/i', $code)) {
		echo $name . ':1 does not start with the comment {# autoescape #}' . "\n";

		$errors++;
	}

	// The examples have a comment on every line that has to be reported
	$expected = $test ? array_keys(preg_grep('/\{# report #\}/', explode("\n", "\n" . $code)) ?: []) : [];

	foreach (array_diff($lines, $expected) as $line) {
		echo $name . ':' . $line . ' prints a value into a script without |escape(\'js\')' . "\n";

		$errors++;
	}

	foreach (array_diff($expected, $lines) as $line) {
		echo $name . ':' . $line . ' has to be reported, but is not' . "\n";

		$errors++;
	}

	// If an example has data, the store has to print it like the .html file
	if ($test && is_file(substr($file, 0, -5) . '.json')) {
		$info = json_decode((string)file_get_contents(substr($file, 0, -5) . '.json'), true);
		$html = (string)file_get_contents(substr($file, 0, -5) . '.html');

		// A modification can add its own values, they are printed as they are. The other values are still escaped.
		$changed = "{{ file }}\n" . substr($code, strpos($code, "\n") + 1);

		foreach ([[$html, render($code, '', $info)], [$info['data']['file'] . "\n" . $html, render($changed, $code, $info)]] as $change => [$result, $output]) {
			foreach (explode("\n", $result) as $key => $line) {
				if (($output[$key] ?? null) !== $line) {
					echo substr($name, 0, -5) . '.html:' . ($key + 1) . ' is different' . ($change ? ' after a change' : '') . ': ' . ($output[$key] ?? '') . "\n";

					$errors++;
				}
			}
		}
	}
}

echo count($files) . ' templates checked, ' . $errors . ' errors' . "\n";

exit($files && !$errors ? 0 : 1);
