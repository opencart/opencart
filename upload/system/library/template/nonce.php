<?php
namespace Opencart\System\Library\Template;
/**
 * Class Nonce
 *
 * Adds the nonce of the Content Security Policy to the script tags in the source code of the templates. The templates of
 * themes and extensions get it too, without a change. A script tag in the data of a template does not get the nonce, so the
 * browser does not run it.
 *
 * @package Opencart\System\Library\Template
 */
class Nonce extends \Twig\Extension\AbstractExtension implements \Twig\Extension\GlobalsInterface, \Twig\NodeVisitor\NodeVisitorInterface {
	/**
	 * @var string
	 */
	private string $nonce;
	/**
	 * @var bool
	 */
	private bool $script = false;

	/**
	 * Constructor
	 *
	 * @param string $nonce
	 */
	public function __construct(string $nonce) {
		$this->nonce = $nonce;
	}

	/**
	 * Get Globals
	 *
	 * @return array<string, string>
	 */
	public function getGlobals(): array {
		return ['csp_nonce' => $this->nonce];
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
	 * @return int
	 */
	public function getPriority(): int {
		return 0;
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
			$this->script = false;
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

		preg_match_all('/(^[ \t]*)?<(\/?)script(?![^\s\/>])/im', $data, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

		foreach ($matches as $match) {
			if ($match[2][0]) {
				$this->script = false;

				continue;
			}

			// In a script, only a tag at the start of a line is a real one, for example after an else. The others are in a string.
			if ($this->script && $match[1][1] < 0) {
				continue;
			}

			$this->script = true;

			$end = $match[0][1] + strlen($match[0][0]);

			$nodes[] = new \Twig\Node\TextNode($text . substr($data, $start, $end - $start) . ' nonce="', $line);
			$nodes[] = new \Twig\Node\PrintNode($this->getVariable($line), $line);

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
	 * @param int $line
	 *
	 * @return \Twig\Node\Expression\AbstractExpression
	 */
	private function getVariable(int $line): \Twig\Node\Expression\AbstractExpression {
		if (class_exists(\Twig\Node\Expression\Variable\ContextVariable::class)) {
			return new \Twig\Node\Expression\Variable\ContextVariable('csp_nonce', $line);
		}

		return new \Twig\Node\Expression\NameExpression('csp_nonce', $line);
	}
}
