<?php
/**
 * @package		OpenCart
 *
 * @author		Daniel Kerr
 * @copyright	Copyright (c) 2005 - 2022, OpenCart, Ltd. (https://www.opencart.com/)
 * @license		https://opensource.org/licenses/GPL-3.0
 *
 * @see		https://www.opencart.com
 */
namespace Opencart\System\Library;
/**
 * Class Template
 */
class Template {
	/**
	 * @var object
	 */
	private object $adaptor;

	/**
	 * Constructor
	 *
	 * @param string $adaptor
	 */
	public function __construct(string $adaptor) {
		$class = 'Opencart\System\Library\Template\\' . $adaptor;

		if (class_exists($class)) {
			$this->adaptor = new $class();
		} else {
			throw new \Exception('Error: Could not load template adaptor ' . $adaptor . '!');
		}
	}

	/**
	 * Add Path
	 *
	 * @param string $namespace
	 * @param string $directory
	 *
	 * @return void
	 */
	public function addPath(string $namespace, string $directory = ''): void {
		$this->adaptor->addPath($namespace, $directory);
	}

	/**
	 * Set Nonce
	 *
	 * @param string $nonce
	 * @param string $script URL of csp.js, which adds the inline event handlers of the templates
	 *
	 * @return void
	 */
	public function setNonce(string $nonce, string $script = ''): void {
		if (method_exists($this->adaptor, 'setNonce')) {
			$this->adaptor->setNonce($nonce, $script);
		}
	}

	/**
	 * Add Html
	 *
	 * @param string $html code that the templates print without escaping it
	 *
	 * @return void
	 */
	public function addHtml(string $html): void {
		if (method_exists($this->adaptor, 'addHtml')) {
			$this->adaptor->addHtml($html);
		}
	}

	/**
	 * Set Language
	 *
	 * @param array<string, mixed> $language strings of the language files, they can have HTML code
	 *
	 * @return void
	 */
	public function setLanguage(array $language): void {
		if (method_exists($this->adaptor, 'setLanguage')) {
			$this->adaptor->setLanguage($language);
		}
	}

	/**
	 * Set Args
	 *
	 * @param array<string, mixed> $args data for the next template that has no HTML code, other data can have it
	 *
	 * @return void
	 */
	public function setArgs(array $args): void {
		if (method_exists($this->adaptor, 'setArgs')) {
			$this->adaptor->setArgs($args);
		}
	}

	/**
	 * Render
	 *
	 * @param string               $filename
	 * @param array<string, mixed> $data
	 * @param string               $code
	 *
	 * @return string
	 */
	public function render(string $filename, array $data = [], string $code = ''): string {
		return $this->adaptor->render($filename, $data, $code);
	}
}
