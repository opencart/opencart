<?php
namespace Template;
/**
 * Escapes the values that a template prints, for the place where it prints them: between two tags, in an attribute, as the
 * URL of a link or in a style. What is already escaped, such as the input of the forms, does not change. In a script, the
 * template itself has to use |escape('js').
 *
 * This is only done for a template that starts with this comment, which can name the values that are HTML code. Its attributes
 * need quotes.
 *
 *   {# autoescape #}
 *   {# autoescape raw: description, pagination #}
 *
 * All templates of OpenCart have it. The templates of themes and extensions without it print their values like before.
 *
 * Between two tags, this HTML code is not escaped either:
 *
 * - the output of the controllers and the templates that are part of the page
 * - the strings of the language files, but the values that the controller has put into them with sprintf() are escaped
 * - the data of modified controllers and of event handlers
 * - tags that only format a text, such as <br />, <strong> or <span class="price">, without other attributes
 * - a value that the template prints with |raw
 */
class Escape extends \Twig\Extension\AbstractExtension implements \Twig\NodeVisitor\NodeVisitorInterface {
	const COMMENT = '/^\{# autoescape(?: raw: ([\w., ]+))? #\}/';
	const FORMAT = '\/?(?:b|br|del|em|i|ins|p|s|small|span|strong|sub|sup|u)(?: class="[\w -]*")? ?\/?>';

	// Names of the values that are HTML code
	private $raw = array();

	// Code of the original template, if a modification or the theme editor has changed it
	private $original = '';

	// Output of the controllers and the templates, as keys
	private $html = array();

	// HTML code in the data of the template, as keys
	private $data = array();

	// Strings of the language files that have HTML code, as keys
	private $language = array();

	// Values that the template escapes, as keys
	private $values = array();

	private $context;

	/**
	 * Constructor
	 *
	 * @param	string	$raw		names of the values that are HTML code
	 * @param	string	$original	code of the original template, or empty if the template is not changed
	 */
	public function __construct($raw, $original) {
		$this->raw = array_filter(explode(',', str_replace(' ', '', $raw)));
		$this->original = $original;
	}

	/**
	 * Set the HTML code that the template can print between two tags
	 *
	 * @param	array	$html		output of the controllers and the templates, as keys
	 * @param	array	$language	strings of the language files that have HTML code, as keys
	 * @param	array	$data		data of the template
	 * @param	array	$args		the part of the data that has no HTML code
	 */
	public function setHtml($html, $language, $data, $args) {
		$this->html = $html;
		$this->language = $language;
		$this->data = array();

		$this->addData($data, $args);
	}

	public function getNodeVisitors(): array {
		return array($this);
	}

	/**
	 * After the sandbox, so that it still finds the values
	 */
	public function getPriority(): int {
		return 1;
	}

	public function enterNode(\Twig\Node\Node $node, \Twig\Environment $env): \Twig\Node\Node {
		if ($node instanceof \Twig\Node\ModuleNode) {
			// Nobody can know what the values of a modification are, so only those that are also in the original template are escaped
			if ($this->original) {
				$original = $this->original;

				// Twig calls this method for the original template too, which finds its values
				$this->original = '';

				$env->parse($env->tokenize(new \Twig\Source($original, 'original')));

				$this->original = $original;
			}

			$this->context = new Context();

			$this->visit($node);
		}

		return $node;
	}

	public function leaveNode(\Twig\Node\Node $node, \Twig\Environment $env): \Twig\Node\Node {
		return $node;
	}

	/**
	 * Escape a value between two tags
	 *
	 * @param	mixed	$value
	 *
	 * @return	string
	 */
	public function html($value) {
		$html = (string)$value;

		if (strpos($html, '<') === false) {
			return $this->encode($html, ENT_NOQUOTES);
		}

		// Twig returns an object for the HTML code of its set tag and of macros
		if ($value instanceof \Twig\Markup || isset($this->html[$html]) || isset($this->language[$html]) || isset($this->data[$html])) {
			return $html;
		}

		$tag = '/<(?!' . self::FORMAT . ')/i';

		if (preg_match($tag, $html)) {
			$language = preg_grep($tag, array_map('strval', array_keys($this->language)));

			// A string can be a part of another one, so the longest one is the first
			usort($language, function($a, $b) {
				return strlen($b) - strlen($a);
			});

			foreach ($language as $string) {
				$output = $this->format($string, $html);

				if ($output !== '') {
					return $output;
				}
			}
		}

		$parts = preg_split('/(<' . self::FORMAT . ')/i', $html, -1, PREG_SPLIT_DELIM_CAPTURE);

		foreach ($parts as $key => $part) {
			if ($key % 2 == 0) {
				$parts[$key] = $this->encode($part, ENT_NOQUOTES);
			}
		}

		return implode('', $parts);
	}

	/**
	 * Escape a value in an attribute, or in an element that only has text
	 *
	 * @param	mixed	$value
	 *
	 * @return	string
	 */
	public function text($value) {
		return $this->encode((string)$value);
	}

	/**
	 * Escape a value at the start of a URL
	 *
	 * A URL can not have the scheme of a script. Browsers also find a scheme with entities, tabs or line breaks in it, so these
	 * are not possible in front of the first colon.
	 *
	 * @param	mixed	$value
	 *
	 * @return	string
	 */
	public function url($value) {
		$url = (string)$value;

		if (!preg_match('/^\s*(?:(?!javascript:|vbscript:|data:(?!image\/))[a-z][a-z0-9+.-]*:|[^&:\/?#]*(?:[\/?#]|$))/i', $url)) {
			return 'about:invalid';
		}

		return $this->encode($url);
	}

	/**
	 * Escape a value in a style
	 *
	 * @param	mixed	$value
	 *
	 * @return	string
	 */
	public function style($value) {
		return preg_replace('/[^\w\s#%.,+-]/', '', (string)$value);
	}

	/**
	 * Collect the HTML code in the data
	 *
	 * @param	array	$data
	 * @param	array	$args	the part of it that has no HTML code
	 */
	private function addData($data, $args) {
		foreach ($data as $key => $value) {
			if (isset($args[$key]) && $args[$key] === $value) {
				continue;
			}

			if (is_array($value)) {
				$this->addData($value, (isset($args[$key]) && is_array($args[$key])) ? $args[$key] : array());
			} elseif (is_string($value) && strpos($value, '<') !== false) {
				$this->data[$value] = true;
			}
		}
	}

	/**
	 * Encode the special characters of HTML
	 *
	 * @param	string	$value
	 * @param	int		$quotes
	 *
	 * @return	string
	 */
	private function encode($value, $quotes = ENT_QUOTES) {
		// What is an entity already, such as in the input of the forms, stays as it is
		return preg_replace('/&amp;(#?\w+;)/', '&$1', htmlspecialchars($value, $quotes | ENT_SUBSTITUTE, 'UTF-8'));
	}

	/**
	 * Find a string of the language files in the HTML code, and the values that the controller has put into it, for example into
	 * <a href="%s">%s</a>. The values are escaped for their place in the string, and also the text around the string. So the
	 * result only has the tags of the language files.
	 *
	 * @param	string	$string
	 * @param	string	$html
	 *
	 * @return	string	empty, if the string is not in the HTML code
	 */
	private function format($string, $html) {
		$context = new Context();
		$values = array();

		foreach (preg_split('/%%(*SKIP)(*FAIL)|%(?:\d+\$)?[ 0+-]*\d*(?:\.\d+)?[a-z]/i', $string) as $part) {
			$part = str_replace('%%', '%', $part);
			$place = $context->getPlace();
			$position = strpos($html, $part);

			if ($position === false || !in_array($place, array('html', 'text', 'url'), true)) {
				return '';
			}

			$values[] = array($place, substr($html, 0, $position), $part);

			$html = substr($html, $position + strlen($part));

			$context->read($part);
		}

		if ($context->getPlace() != 'html') {
			return '';
		}

		$output = '';

		foreach ($values as $value) {
			$output .= $this->{$value[0]}($value[1]) . $value[2];
		}

		return $output . $this->html($html);
	}

	/**
	 * Find the values that the template prints
	 *
	 * @param	object	$node
	 */
	private function visit($node) {
		if ($node instanceof \Twig\Node\TextNode) {
			$this->context->read($node->getAttribute('data'));

			return;
		}

		if ($node instanceof \Twig\Node\PrintNode) {
			$value = $node->getNode('expr');
			$place = $this->context->getPlace();
			$key = $this->getKey($value);

			if ($place != 'script' && !$this->isRaw($value) && (!$this->original || isset($this->values[$key]))) {
				$node->setNode('expr', new Escaped($value, $place ? $place : 'text'));

				$this->values[$key] = true;
			}

			return;
		}

		$context = $this->context;

		if ($node instanceof \Twig\Node\IfNode) {
			// All branches start at the same place, and in the templates of OpenCart they also end at the same place
			$branches = array();

			foreach ($node->getNode('tests') as $key => $test) {
				if ($key % 2 == 1) {
					$branches[] = $test;
				}
			}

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
	 * Check if a value is not escaped, because the template says that it is HTML code, or because it is a part of the template
	 *
	 * @param	object	$value
	 *
	 * @return	bool
	 */
	private function isRaw($value) {
		$value = $this->getExpression($value);

		if ($value instanceof \Twig\Node\Expression\FilterExpression) {
			// Older versions of Twig have the name in a node
			return ($value->hasAttribute('name') ? $value->getAttribute('name') : $value->getNode('filter')->getAttribute('value')) == 'raw';
		}

		return $this->isConstant($value) || in_array($this->getName($value), $this->raw, true);
	}

	/**
	 * Check if a value only consists of texts in the template, such as in {{ status ? 'selected' }}
	 *
	 * @param	object	$value
	 *
	 * @return	bool
	 */
	private function isConstant($value) {
		if ($value instanceof \Twig\Node\Expression\ConstantExpression) {
			return true;
		}

		// Older versions of Twig have other names for the two sides of the condition
		foreach (array(array('left', 'right'), array('expr2', 'expr3')) as $sides) {
			if ($value->hasNode($sides[0]) && $value->hasNode($sides[1]) && ($value->hasNode('test') || $value->hasNode('expr1'))) {
				return $this->isConstant($value->getNode($sides[0])) && $this->isConstant($value->getNode($sides[1]));
			}
		}

		return false;
	}

	/**
	 * Get a value without the check that the sandbox has put around it
	 *
	 * @param	object	$value
	 *
	 * @return	object
	 */
	private function getExpression($value) {
		return ($value instanceof \Twig\Node\CheckToStringNode) ? $value->getNode('expr') : $value;
	}

	/**
	 * Get the name of a value, such as description or product.description
	 *
	 * @param	object	$value
	 *
	 * @return	string	empty, if the value is another expression
	 */
	private function getName($value) {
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
	 * Get a text that is the same for the same value in two templates
	 *
	 * @param	object	$value
	 *
	 * @return	string
	 */
	private function getKey($value) {
		$value = $this->getExpression($value);

		// Twig does not write names that are also the name of a PHP function, such as date
		return $this->getName($value) ?: (string)$value;
	}
}
