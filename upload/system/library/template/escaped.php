<?php
namespace Opencart\System\Library\Template;
/**
 * Class Escaped
 *
 * Expression that escapes the value of another expression, when the template is rendered.
 *
 * @package Opencart\System\Library\Template
 */
class Escaped extends \Twig\Node\Expression\AbstractExpression {
	/**
	 * Constructor
	 *
	 * @param \Twig\Node\Node $value
	 * @param string          $place html, text, url or style
	 */
	public function __construct(\Twig\Node\Node $value, string $place) {
		parent::__construct(['value' => $value], ['place' => $place], $value->getTemplateLine());
	}

	/**
	 * Compile
	 *
	 * @param \Twig\Compiler $compiler
	 *
	 * @return void
	 */
	public function compile(\Twig\Compiler $compiler): void {
		$compiler->raw('$this->extensions[')->string(Escape::class)->raw(']->' . $this->getAttribute('place') . '(');
		$compiler->subcompile($this->getNode('value'));
		$compiler->raw(')');
	}
}
