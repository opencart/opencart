<?php
namespace Opencart\System\Library\Template;
/**
 * Class Nonce
 *
 * Prepares the source code of the templates for the Content Security Policy, also the templates of themes and extensions:
 *
 * - The script tags get the nonce of the page.
 * - The policy blocks inline event handlers such as onclick="...". If there is a csp.js, they are renamed, and csp.js adds them
 *   to the element. The nonce is a part of the new name, because the value of an attribute can be read with CSS.
 * - csp.js is loaded at the start of the page. Emails do not get it. They have no scripts, event handlers or base tag.
 *
 * Script tags and event handlers in the data of a template do not get the nonce, so the browser does not run them.
 *
 * @package Opencart\System\Library\Template
 */
class Nonce extends \Twig\Extension\AbstractExtension implements \Twig\Extension\GlobalsInterface, \Twig\NodeVisitor\NodeVisitorInterface {
	/**
	 * Inline event handlers such as onclick="..."
	 */
	private const HANDLER = '(?<=^|[\s"\'])on(?:abort|animation\w+|blur|change|click|contextmenu|copy|cut|dblclick|drag\w*|drop|error|focus\w*|input|invalid|key\w+|load\w*|mouse\w+|paste|pointer\w+|reset|resize|scroll\w*|search|select\w*|submit|toggle|touch\w+|transition\w+|wheel)(?=\s*=\s*\\\?["\'])';
	/**
	 * @var string
	 */
	private string $nonce;
	/**
	 * @var string
	 */
	private string $script;
	/**
	 * @var bool the template is a page with scripts
	 */
	private bool $page = false;
	/**
	 * @var bool the current place in the template is in a script
	 */
	private bool $inside = false;

	/**
	 * Constructor
	 *
	 * @param string $nonce
	 * @param string $script URL of csp.js, empty if the templates have no inline event handlers
	 */
	public function __construct(string $nonce, string $script = '') {
		$this->nonce = $nonce;
		$this->script = $script;
	}

	/**
	 * Get Globals
	 *
	 * @return array<string, string>
	 */
	public function getGlobals(): array {
		$name = 'data-csp-' . $this->nonce;

		return [
			'csp_nonce'   => $this->nonce,
			'csp_script'  => $this->script ? "\n" . '  <script src="' . $this->script . '" nonce="' . $this->nonce . '"></script>' : '',
			'csp_handler' => $this->script ? $name . ' ' . $name . '-' : ''
		];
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
	 * @return int after the values are escaped, because that depends on the name of the attribute
	 */
	public function getPriority(): int {
		return 2;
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
		if ($node instanceof \Twig\Node\ModuleNode || $node instanceof \Twig\Node\BlockNode || $node instanceof \Twig\Node\MacroNode) {
			$this->inside = false;
		}

		if ($node instanceof \Twig\Node\ModuleNode) {
			$this->page = (bool)preg_match('/<script|<base[\s\/>]|' . self::HANDLER . '/i', $node->getSourceContext()->getCode());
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
		if (!$node instanceof \Twig\Node\TextNode) {
			return $node;
		}

		$line = $node->getTemplateLine();
		$data = $node->getAttribute('data');

		$nodes = [];
		$text = '';
		$start = 0;

		preg_match_all('/(^[ \t]*)?<(\/?)script(?![^\s\/>])|<head(?:\s[^>]*)?>|' . self::HANDLER . '/im', $data, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

		foreach ($matches as $match) {
			$end = $match[0][1] + strlen($match[0][0]);

			if ($match[2][0] === null) {
				if ($match[0][0][0] != '<') {
					// An event handler
					$nodes[] = new \Twig\Node\TextNode($text . substr($data, $start, $match[0][1] - $start), $line);
					$nodes[] = $this->getVariable('csp_handler', $line);

					$text = '';
					$start = $match[0][1];
				} elseif ($this->page && !$this->inside) {
					// The start of the page
					$nodes[] = new \Twig\Node\TextNode($text . substr($data, $start, $end - $start), $line);
					$nodes[] = $this->getVariable('csp_script', $line);

					$text = '';
					$start = $end;
				}

				continue;
			}

			if ($match[2][0]) {
				$this->inside = false;

				continue;
			}

			// In a script, only a tag at the start of a line is a real one, for example after an else. The others are in a string.
			if ($this->inside && $match[1][0] === null) {
				continue;
			}

			$this->inside = true;

			$nodes[] = new \Twig\Node\TextNode($text . substr($data, $start, $end - $start) . ' nonce="', $line);
			$nodes[] = $this->getVariable('csp_nonce', $line);

			$text = '"';
			$start = $end;
		}

		if (!$nodes) {
			return $node;
		}

		$nodes[] = new \Twig\Node\TextNode($text . substr($data, $start), $line);

		// During an upgrade a store with its own storage directory can still have a Twig without this class
		return class_exists(\Twig\Node\Nodes::class) ? new \Twig\Node\Nodes($nodes, $line) : new \Twig\Node\Node($nodes, [], $line);
	}

	/**
	 * Get Variable
	 *
	 * @param string $name
	 * @param int    $line
	 *
	 * @return \Twig\Node\PrintNode prints a global variable
	 */
	private function getVariable(string $name, int $line): \Twig\Node\PrintNode {
		if (class_exists(\Twig\Node\Expression\Variable\ContextVariable::class)) {
			return new \Twig\Node\PrintNode(new \Twig\Node\Expression\Variable\ContextVariable($name, $line), $line);
		}

		return new \Twig\Node\PrintNode(new \Twig\Node\Expression\NameExpression($name, $line), $line);
	}
}
