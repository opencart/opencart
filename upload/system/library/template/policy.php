<?php
namespace Opencart\System\Library\Template;
/**
 * Class Policy
 *
 * What a template can use in the Twig sandbox. In the sandbox, filters such as map() do not accept the name of a PHP
 * function. Template code that does not come from a file, such as an edit in the theme editor, can also only use the tags,
 * filters and functions listed here. They format the data that the controller passes to the template.
 *
 * The class \Twig\Sandbox\SecurityPolicy is not used here, because its parameters are not the same in all versions of Twig 3.
 *
 * @package Opencart\System\Library\Template
 */
class Policy implements \Twig\Sandbox\SecurityPolicyInterface {
	/**
	 * @var bool
	 */
	private bool $edited;
	/**
	 * Not embed, because the sandbox of older Twig versions does not check the template name in it
	 *
	 * @var array<string>
	 */
	private array $tags = [
		'apply', 'autoescape', 'block', 'do', 'extends', 'for', 'from', 'guard', 'if', 'import', 'include', 'macro',
		'set', 'types', 'use', 'with'
	];
	/**
	 * @var array<string>
	 */
	private array $filters = [
		'abs', 'batch', 'capitalize', 'column', 'convert_encoding', 'date', 'date_modify', 'default', 'e', 'escape',
		'filter', 'find', 'first', 'format', 'invoke', 'join', 'json_encode', 'keys', 'last', 'length', 'lower',
		'map', 'merge', 'nl2br', 'number_format', 'raw', 'reduce', 'replace', 'reverse', 'round', 'shuffle',
		'slice', 'sort', 'spaceless', 'split', 'striptags', 'title', 'trim', 'upper', 'url_encode'
	];
	/**
	 * Not constant, because it can read the database password, and not enum and enum_cases
	 *
	 * @var array<string>
	 */
	private array $functions = [
		'attribute', 'block', 'cycle', 'date', 'dump', 'include', 'include_only', 'max', 'min', 'parent', 'random',
		'range', 'source'
	];

	/**
	 * Constructor
	 *
	 * @param bool $edited the template code does not come from a file
	 */
	public function __construct(bool $edited) {
		$this->edited = $edited;
	}

	/**
	 * Check Security
	 *
	 * @param array<string> $tags
	 * @param array<string> $filters
	 * @param array<string> $functions
	 * @param array<string> $tests
	 *
	 * @return void
	 */
	public function checkSecurity($tags, $filters, $functions, array $tests = []): void {
		if (!$this->edited) {
			return;
		}

		foreach ($tags as $tag) {
			if (!in_array($tag, $this->tags, true)) {
				throw new \Twig\Sandbox\SecurityNotAllowedTagError('Tag "' . $tag . '" is not allowed.', $tag);
			}
		}

		foreach ($filters as $filter) {
			if (!in_array($filter, $this->filters, true)) {
				throw new \Twig\Sandbox\SecurityNotAllowedFilterError('Filter "' . $filter . '" is not allowed.', $filter);
			}
		}

		foreach ($functions as $function) {
			if (!in_array($function, $this->functions, true)) {
				throw new \Twig\Sandbox\SecurityNotAllowedFunctionError('Function "' . $function . '" is not allowed.', $function);
			}
		}

		// Since version 3.28, Twig passes the tests that are not safe, such as constant: it can check a guess of the database password
		if ($tests) {
			throw new \Twig\Sandbox\SecurityError('Test "' . implode('", "', $tests) . '" is not allowed.');
		}
	}

	/**
	 * Check Method Allowed
	 *
	 * A template can use the objects that the controller passes to it. The exception is \Closure: every template can create
	 * one with an arrow function, and its fromCallable() method returns any PHP function.
	 *
	 * @param object $obj
	 * @param string $method
	 *
	 * @return void
	 */
	public function checkMethodAllowed($obj, $method): void {
		if ($obj instanceof \Closure && strtolower($method) != '__invoke') {
			throw new \Twig\Sandbox\SecurityNotAllowedMethodError('Calling "' . $method . '" method on a "Closure" object is not allowed.', \Closure::class, $method);
		}
	}

	/**
	 * Check Property Allowed
	 *
	 * @param object $obj
	 * @param string $property
	 *
	 * @return void
	 */
	public function checkPropertyAllowed($obj, $property): void {}
}
