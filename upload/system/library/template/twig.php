<?php
namespace Template;
final class Twig {
	private $data = array();
	private $html = array();
	private $language = array();
	private $args = array();

	public function set($key, $value) {
		$this->data[$key] = $value;
	}

	public function setHtml($html, $language, $args) {
		$this->html = $html;
		$this->language = $language;
		$this->args = $args;
	}
	
	public function render($filename, $code = '') {
		// Code from the theme editor or from an event is already here. This is checked first, because a modification can read
		// a template file into $code below.
		$edited = (bool)$code;

		if (!$code) {
			$file = DIR_TEMPLATE . $filename . '.twig';

			if (is_file($file)) {
				$code = file_get_contents($file);
			} else {
				throw new \Exception('Error: Could not load template ' . $file . '!');
				exit();
			}
		}

		// initialize Twig environment
		$config = array(
			'autoescape'  => false,
			'debug'       => false,
			'auto_reload' => true,
			'cache'       => DIR_CACHE . 'template/'
		);

		try {
			$loader = new \Twig\Loader\ArrayLoader(array($filename . '.twig' => $code));

			$twig = new \Twig\Environment($loader, $config);

			// Without the sandbox, filters such as map() can call any PHP function by its name
			$twig->addExtension(new \Twig\Extension\SandboxExtension(new Policy($edited), true));

			$original = is_file(DIR_TEMPLATE . $filename . '.twig') ? file_get_contents(DIR_TEMPLATE . $filename . '.twig') : '';

			// A template has to ask for this itself, so the templates of themes and extensions print their values like before
			if (preg_match(Escape::COMMENT, $code, $match) || preg_match(Escape::COMMENT, $original, $match)) {
				if ($original !== $code) {
					// The compiled template also depends on the original one
					$loader->setTemplate($filename . '.twig', $code . '{# ' . md5($original) . ' #}');
				}

				$escape = new Escape(isset($match[1]) ? $match[1] : '', ($original !== $code) ? $original : '');
				$escape->setHtml($this->html, $this->language, $this->data, $this->args);

				$twig->addExtension($escape);
			}

			return $twig->render($filename . '.twig', $this->data);
		} catch (\Exception $e) {
			trigger_error('Error: Could not load template ' . $filename . '! ' . $e->getMessage());
			exit();
		}	
	}	
}
