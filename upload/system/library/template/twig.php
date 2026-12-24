<?php
namespace Template;
final class Twig {
	private $data = array();
	private $csp;

	public function set($key, $value) {
		$this->data[$key] = $value;
	}
	
	public function setCsp($csp) {
		$this->csp = $csp;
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

			if ($this->csp) {
				$twig->addExtension(new \CSP\Nonce($this->csp));
			}

			return $twig->render($filename . '.twig', $this->data);
		} catch (\Exception $e) {
			trigger_error('Error: Could not load template ' . $filename . '! ' . $e->getMessage());
			exit();
		}	
	}	
}
