<?php
namespace Template;
/**
 * Expression that escapes the value of another expression, when the template is rendered
 */
class Escaped extends \Twig\Node\Expression\AbstractExpression {
	/**
	 * Constructor
	 *
	 * @param	object	$value
	 * @param	string	$place	html, text, url or style
	 */
	public function __construct($value, $place) {
		parent::__construct(array('value' => $value), array('place' => $place), $value->getTemplateLine());
	}

	/**
	 * Write the PHP code of the expression
	 *
	 * @param	object	$compiler
	 */
	public function compile(\Twig\Compiler $compiler): void {
		$compiler->raw('$this->extensions[')->string(Escape::class)->raw(']->' . $this->getAttribute('place') . '(');
		$compiler->subcompile($this->getNode('value'));
		$compiler->raw(')');
	}
}
