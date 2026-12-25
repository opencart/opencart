<?php
namespace Template;
/**
 * Prepares the source code of the templates for the Content Security Policy, also the templates of themes and extensions:
 * - The script tags get the nonce of the page.
 * - The policy blocks inline event handlers such as onclick="...". They are renamed, and csp.js adds them to the element.
 *   The nonce is a part of the new name, because the value of an attribute can be read with CSS.
 * - csp.js is loaded at the start of the page. Emails do not get it. They have no scripts, event handlers or base tag.
 *
 * Script tags and event handlers in the data of a template do not get the nonce, so the browser does not run them.
 */
class Nonce extends \Twig\Extension\AbstractExtension implements \Twig\Extension\GlobalsInterface, \Twig\NodeVisitor\NodeVisitorInterface {
	private $csp;
	private $page = false;
	private $script = false;

	/**
	 * Constructor
	 *
	 * @param	\CSP	$csp
	 */
	public function __construct($csp) {
		$this->csp = $csp;
	}

	public function getGlobals(): array {
		return array(
			'csp_nonce'  => $this->csp->getNonce(),
			'csp_script' => $this->csp->getScript()
		);
	}

	public function getNodeVisitors(): array {
		return array($this);
	}

	public function getPriority(): int {
		return 0;
	}

	public function enterNode(\Twig\Node\Node $node, \Twig\Environment $env): \Twig\Node\Node {
		if ($node instanceof \Twig\Node\ModuleNode || $node instanceof \Twig\Node\BlockNode || $node instanceof \Twig\Node\MacroNode) {
			$this->script = false;
		}

		if ($node instanceof \Twig\Node\ModuleNode) {
			$this->page = (bool)preg_match('/<script|<base[\s\/>]|' . \CSP::HANDLER . '/i', $node->getSourceContext()->getCode());
		}

		return $node;
	}

	public function leaveNode(\Twig\Node\Node $node, \Twig\Environment $env): \Twig\Node\Node {
		if (!$node instanceof \Twig\Node\TextNode) {
			return $node;
		}

		$line = $node->getTemplateLine();
		$data = $node->getAttribute('data');

		$nodes = array();
		$text = '';
		$start = 0;

		preg_match_all('/(^[ \t]*)?<(\/?)script(?![^\s\/>])|<head(?:\s[^>]*)?>|' . \CSP::HANDLER . '/im', $data, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

		foreach ($matches as $match) {
			$tag = $match[0][0];
			$end = $match[0][1] + strlen($tag);

			if ($match[2][0] === null && $tag[0] != '<') {
				$nodes[] = new \Twig\Node\TextNode($text . substr($data, $start, $match[0][1] - $start) . 'data-csp-', $line);
				$nodes[] = $this->getVariable('csp_nonce', $line);
				$nodes[] = new \Twig\Node\TextNode(' data-csp-', $line);
				$nodes[] = $this->getVariable('csp_nonce', $line);

				$text = '-' . $tag;
				$start = $end;

				continue;
			}

			if ($match[2][0] === null) {
				if ($this->page && !$this->script) {
					$nodes[] = new \Twig\Node\TextNode($text . substr($data, $start, $end - $start) . "\n" . '<script src="', $line);
					$nodes[] = $this->getVariable('csp_script', $line);
					$nodes[] = new \Twig\Node\TextNode('" nonce="', $line);
					$nodes[] = $this->getVariable('csp_nonce', $line);

					$text = '"></script>';
					$start = $end;
				}

				continue;
			}

			if ($match[2][0]) {
				$this->script = false;

				continue;
			}

			// In a script, only a tag at the start of a line is a real one, for example after an else. The others are in a string.
			if ($this->script && $match[1][0] === null) {
				continue;
			}

			$this->script = true;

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
		return class_exists('\Twig\Node\Nodes') ? new \Twig\Node\Nodes($nodes, $line) : new \Twig\Node\Node($nodes, array(), $line);
	}

	/**
	 * Get a node that prints a global variable
	 *
	 * @param	string	$name
	 * @param	int		$line
	 *
	 * @return	\Twig\Node\PrintNode
	 */
	private function getVariable($name, $line) {
		if (class_exists('\Twig\Node\Expression\Variable\ContextVariable')) {
			return new \Twig\Node\PrintNode(new \Twig\Node\Expression\Variable\ContextVariable($name, $line), $line);
		}

		return new \Twig\Node\PrintNode(new \Twig\Node\Expression\NameExpression($name, $line), $line);
	}
}
