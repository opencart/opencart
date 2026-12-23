<?php
namespace Template;
/**
 * What a template can use in the Twig sandbox. In the sandbox, filters such as map() do not accept the name of a PHP
 * function. Template code that does not come from a file, such as an edit in the theme editor, can also only use the tags,
 * filters and functions listed here. They format the data that the controller passes to the template.
 *
 * The class \Twig\Sandbox\SecurityPolicy is not used here, because its parameters are not the same in all versions of Twig.
 */
class Policy implements \Twig\Sandbox\SecurityPolicyInterface {
	private $edited;

	// Not embed, because the sandbox of older Twig versions does not check the template name in it
	private $tags = array(
		'apply', 'autoescape', 'block', 'do', 'extends', 'for', 'from', 'guard', 'if', 'import', 'include', 'macro',
		'set', 'types', 'use', 'with'
	);

	private $filters = array(
		'abs', 'batch', 'capitalize', 'column', 'convert_encoding', 'date', 'date_modify', 'default', 'e', 'escape',
		'filter', 'find', 'first', 'format', 'invoke', 'join', 'json_encode', 'keys', 'last', 'length', 'lower',
		'map', 'merge', 'nl2br', 'number_format', 'raw', 'reduce', 'replace', 'reverse', 'round', 'shuffle',
		'slice', 'sort', 'spaceless', 'split', 'striptags', 'title', 'trim', 'upper', 'url_encode'
	);

	// Not constant, because it can read the database password, and not enum and enum_cases
	private $functions = array(
		'attribute', 'block', 'cycle', 'date', 'include', 'include_only', 'max', 'min', 'parent', 'random', 'range',
		'source'
	);

	/**
	 * Constructor
	 *
	 * @param	bool	$edited	the template code does not come from a file
	 */
	public function __construct($edited) {
		$this->edited = $edited;
	}

	/**
	 * Check the tags, filters, functions and tests of a template
	 *
	 * @param	array	$tags
	 * @param	array	$filters
	 * @param	array	$functions
	 * @param	array	$tests
	 */
	public function checkSecurity($tags, $filters, $functions, $tests = array()): void {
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
	 * Check the call of a method
	 *
	 * A template can use the objects that the controller passes to it. The exception is \Closure: every template can create
	 * one with an arrow function, and its fromCallable() method returns any PHP function.
	 *
	 * @param	object	$obj
	 * @param	string	$method
	 */
	public function checkMethodAllowed($obj, $method): void {
		if ($obj instanceof \Closure && strtolower($method) != '__invoke') {
			throw new \Twig\Sandbox\SecurityNotAllowedMethodError('Calling "' . $method . '" method on a "Closure" object is not allowed.', 'Closure', $method);
		}
	}

	/**
	 * Every property of an object from the controller can be read
	 *
	 * @param	object	$obj
	 * @param	string	$property
	 */
	public function checkPropertyAllowed($obj, $property): void {
	}
}
