<?php
namespace Opencart\System\Library\Template;
/**
 * Class Escape
 *
 * Escapes every value that a template prints, for the place where it prints it: between two tags, in an attribute, as the URL
 * of a link or in a style. What is already escaped, such as the input of the forms, does not change. In a script, the template
 * itself has to use |escape('js').
 *
 * Between two tags, this HTML code is not escaped:
 *
 * - the output of the controllers and the templates that are part of the page
 * - the strings of the language files, but the values that the controller has put into them with sprintf() are escaped
 * - the data of extensions, of controllers that OCMOD has modified and of the event handlers of view/before
 * - the names of payment and shipping methods and the titles of totals, because extensions add icons to them
 * - line breaks, like nl2br() adds them
 * - a value that the template prints with |raw
 *
 * @package Opencart\System\Library\Template
 */
class Escape extends \Twig\Extension\AbstractExtension implements \Twig\NodeVisitor\NodeVisitorInterface {
	/**
	 * Names and titles that extensions have saved with the order, they can have HTML code between two tags
	 *
	 * @var array<int, string>
	 */
	private const HTML = [
		'order.payment_method',
		'order.shipping_method',
		'order.title',
		'order_total.title',
		'payment_method',
		'payment_method_name',
		'shipping_method',
		'shipping_method_name',
		'total.title'
	];
	/**
	 * @var array<string, bool> the output of the controllers and the templates
	 */
	private array $html = [];
	/**
	 * @var array<string, bool> the HTML code in the data of the template
	 */
	private array $data = [];
	/**
	 * @var array<string, mixed>
	 */
	private array $language = [];
	/**
	 * @var string
	 */
	private string $original = '';
	/**
	 * @var array<string, bool>
	 */
	private array $values = [];
	/**
	 * @var Context place of the next value in the template
	 */
	private Context $context;

	/**
	 * Add Html
	 *
	 * @param string $html code that the templates print between two tags without escaping it
	 *
	 * @return void
	 */
	public function addHtml(string $html): void {
		$this->html[$html] = true;
	}

	/**
	 * Set Data
	 *
	 * @param array<int|string, mixed> $data data of the template that is rendered next
	 * @param array<int|string, mixed> $args the part of it that has no HTML code
	 *
	 * @return void
	 */
	public function setData(array $data, array $args): void {
		$this->data = [];

		$this->addData($data, $args);
	}

	/**
	 * Set Language
	 *
	 * @param array<string, mixed> $language strings of the language files, they can have HTML code
	 *
	 * @return void
	 */
	public function setLanguage(array $language): void {
		$this->language = $language;
	}

	/**
	 * Set Original
	 *
	 * If a modification or the theme editor has changed a template, only the values that are also in the original template are
	 * escaped, because nobody can know what the other ones are.
	 *
	 * @param string $file path of the original template, or empty if the template is not changed
	 *
	 * @return void
	 */
	public function setOriginal(string $file): void {
		$this->original = $file;
	}

	/**
	 * Get Node Visitors
	 *
	 * @return array<int, \Twig\NodeVisitor\NodeVisitorInterface>
	 */
	public function getNodeVisitors(): array {
		return [$this];
	}

	/**
	 * Get Priority
	 *
	 * @return int after the sandbox, so that it still finds the values
	 */
	public function getPriority(): int {
		return 1;
	}

	/**
	 * Enter Node
	 *
	 * @param \Twig\Node\Node   $node
	 * @param \Twig\Environment $env
	 *
	 * @return \Twig\Node\Node
	 */
	public function enterNode(\Twig\Node\Node $node, \Twig\Environment $env): \Twig\Node\Node {
		if ($node instanceof \Twig\Node\ModuleNode) {
			$original = $this->original;

			if ($original) {
				// Twig calls this method for the original template too, which finds its values
				$this->original = '';
				$this->values = [];

				$env->parse($env->tokenize(new \Twig\Source((string)file_get_contents($original), $original)));

				$this->original = $original;
			}

			$this->context = new Context();

			$this->visit($node);
		}

		return $node;
	}

	/**
	 * Leave Node
	 *
	 * @param \Twig\Node\Node   $node
	 * @param \Twig\Environment $env
	 *
	 * @return \Twig\Node\Node
	 */
	public function leaveNode(\Twig\Node\Node $node, \Twig\Environment $env): \Twig\Node\Node {
		return $node;
	}

	/**
	 * Html
	 *
	 * @param mixed $value
	 *
	 * @return string
	 */
	public function html($value): string {
		$html = (string)$value;

		if (!str_contains($html, '<')) {
			return $this->encode($html, ENT_NOQUOTES);
		}

		// Twig returns an object for the HTML code of its set tag and of macros
		if ($value instanceof \Twig\Markup || isset($this->html[$html]) || isset($this->data[$html])) {
			return $html;
		}

		$tag = '/<(?!br ?\/?>)/i';

		if (preg_match($tag, $html)) {
			$language = array_filter($this->language, fn ($string): bool => is_string($string) && preg_match($tag, $string));

			// A string can be a part of another one, so the longest one is the first
			usort($language, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

			foreach ($language as $string) {
				$output = $this->format($string, $html);

				if ($output !== '') {
					return $output;
				}
			}
		}

		$parts = preg_split('/(<br ?\/?>)/i', $html, -1, PREG_SPLIT_DELIM_CAPTURE);

		foreach ($parts as $key => $part) {
			if ($key % 2 == 0) {
				$parts[$key] = $this->encode($part, ENT_NOQUOTES);
			}
		}

		return implode('', $parts);
	}

	/**
	 * Text
	 *
	 * @param mixed $value
	 *
	 * @return string
	 */
	public function text($value): string {
		return $this->encode((string)$value);
	}

	/**
	 * Url
	 *
	 * A URL can not have the scheme of a script. Browsers also find a scheme with entities, tabs or line breaks in it, so these
	 * are not possible in front of the first colon.
	 *
	 * @param mixed $value
	 *
	 * @return string
	 */
	public function url($value): string {
		$url = (string)$value;

		if (!preg_match('/^\s*(?:(?!javascript:|vbscript:|data:(?!image\/))[a-z][a-z0-9+.-]*:|[^&:\/?#]*(?:[\/?#]|$))/i', $url)) {
			return 'about:invalid';
		}

		return $this->encode($url);
	}

	/**
	 * Style
	 *
	 * What could end the value is written as its CSS code, so that the address of a picture works with every file name.
	 *
	 * @param mixed $value
	 *
	 * @return string
	 */
	public function style($value): string {
		$style = html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8');

		return preg_replace_callback('/[^\w #%.,+\/:\x80-\xff-]/', fn (array $match): string => '\\' . dechex(ord($match[0])) . ' ', $style);
	}

	/**
	 * Add Data
	 *
	 * @param array<int|string, mixed> $data
	 * @param array<int|string, mixed> $args
	 *
	 * @return void
	 */
	private function addData(array $data, array $args): void {
		foreach ($data as $key => $value) {
			if (isset($args[$key]) && $args[$key] === $value) {
				continue;
			}

			if (is_array($value)) {
				$this->addData($value, (isset($args[$key]) && is_array($args[$key])) ? $args[$key] : []);
			} elseif (is_string($value) && str_contains($value, '<')) {
				$this->data[$value] = true;
			}
		}
	}

	/**
	 * Encode
	 *
	 * @param string $value
	 * @param int    $quotes
	 *
	 * @return string
	 */
	private function encode(string $value, int $quotes = ENT_QUOTES): string {
		// What is an entity already, such as in the input of the forms, stays as it is
		return preg_replace('/&amp;(#?\w+;)/', '&$1', htmlspecialchars($value, $quotes | ENT_SUBSTITUTE, 'UTF-8'));
	}

	/**
	 * Format
	 *
	 * Finds a string of the language files in the HTML code, and the values that the controller has put into it, for example into
	 * <a href="%s">%s</a>. The values are escaped for their place in the string, and also the text around the string. So the
	 * result only has the tags of the language files.
	 *
	 * @param string $string
	 * @param string $html
	 *
	 * @return string empty, if the string is not in the HTML code
	 */
	private function format(string $string, string $html): string {
		$context = new Context();
		$values = [];

		foreach (preg_split('/%%(*SKIP)(*FAIL)|%(?:\d+\$)?[ 0+-]*\d*(?:\.\d+)?[a-z]/i', $string) as $part) {
			$part = str_replace('%%', '%', $part);
			$place = $context->getPlace();
			$position = strpos($html, $part);

			if ($position === false || !in_array($place, ['html', 'text', 'url'], true)) {
				return '';
			}

			$values[] = [$place, substr($html, 0, $position), $part];

			$html = substr($html, $position + strlen($part));

			$context->read($part);
		}

		if ($context->getPlace() != 'html') {
			return '';
		}

		$output = '';

		foreach ($values as [$place, $value, $part]) {
			$output .= $this->{$place}($value) . $part;
		}

		return $output . $this->html($html);
	}

	/**
	 * Visit
	 *
	 * @param \Twig\Node\Node $node
	 *
	 * @return void
	 */
	private function visit(\Twig\Node\Node $node): void {
		if ($node instanceof \Twig\Node\TextNode) {
			$this->context->read($node->getAttribute('data'));

			return;
		}

		if ($node instanceof \Twig\Node\PrintNode) {
			$value = $node->getNode('expr');
			$place = $this->context->getPlace();
			$key = $this->getKey($value);

			$raw = $this->isRaw($value) || ($place == 'html' && in_array($key, self::HTML, true));

			if ($place != 'script' && !$raw && (!$this->original || isset($this->values[$key]))) {
				$node->setNode('expr', new Escaped($value, $place ?: 'text'));

				$this->values[$key] = true;
			}

			return;
		}

		$context = $this->context;

		if ($node instanceof \Twig\Node\IfNode) {
			// All branches start at the same place. That they also end at the same place is what tools/twig/check.php checks.
			$branches = array_filter(iterator_to_array($node->getNode('tests')), fn (int $key): bool => $key % 2 == 1, ARRAY_FILTER_USE_KEY);

			if ($node->hasNode('else')) {
				$branches[] = $node->getNode('else');
			}

			foreach ($branches as $branch) {
				$this->context = clone $context;

				$this->visit($branch);
			}

			return;
		}

		$separate = $node instanceof \Twig\Node\SetNode || $node instanceof \Twig\Node\BlockNode || $node instanceof \Twig\Node\MacroNode;

		if ($separate) {
			$this->context = new Context();
		}

		foreach ($node as $child) {
			$this->visit($child);
		}

		if ($separate) {
			$this->context = $context;
		}
	}

	/**
	 * Is Raw
	 *
	 * @param \Twig\Node\Node $value
	 *
	 * @return bool
	 */
	private function isRaw(\Twig\Node\Node $value): bool {
		$value = $this->getExpression($value);

		if (!$value instanceof \Twig\Node\Expression\FilterExpression) {
			return false;
		}

		// Older versions of Twig have the name in a node
		return ($value->hasAttribute('name') ? $value->getAttribute('name') : $value->getNode('filter')->getAttribute('value')) == 'raw';
	}

	/**
	 * Get Expression
	 *
	 * @param \Twig\Node\Node $value
	 *
	 * @return \Twig\Node\Node the value without the check that the sandbox has put around it
	 */
	private function getExpression(\Twig\Node\Node $value): \Twig\Node\Node {
		return ($value instanceof \Twig\Node\CheckToStringNode) ? $value->getNode('expr') : $value;
	}

	/**
	 * Get Name
	 *
	 * @param \Twig\Node\Node $value
	 *
	 * @return string such as description or product.description, it is empty if the value is another expression
	 */
	private function getName(\Twig\Node\Node $value): string {
		if ($value instanceof \Twig\Node\Expression\NameExpression) {
			return $value->getAttribute('name');
		}

		if ($value instanceof \Twig\Node\Expression\GetAttrExpression && $value->getNode('attribute') instanceof \Twig\Node\Expression\ConstantExpression) {
			$name = $this->getName($value->getNode('node'));

			return $name ? $name . '.' . $value->getNode('attribute')->getAttribute('value') : '';
		}

		return '';
	}

	/**
	 * Get Key
	 *
	 * @param \Twig\Node\Node $value
	 *
	 * @return string the same for the same value in two templates
	 */
	private function getKey(\Twig\Node\Node $value): string {
		$value = $this->getExpression($value);

		// Twig does not write names that are also the name of a PHP function, such as date
		return $this->getName($value) ?: (string)$value;
	}
}
