<?php
namespace Opencart\System\Library\Template;
/**
 * Class Twig
 *
 * @package Opencart\System\Library\Template
 */
class Twig {
	/**
	 * @var string
	 */
	protected string $root;
	/**
	 * @var \Twig\Loader\FilesystemLoader
	 */
	protected \Twig\Loader\FilesystemLoader $loader;
	/**
	 * @var string
	 */
	protected string $directory;
	/**
	 * @var array<string, string>
	 */
	protected array $path = [];
	/**
	 * @var string
	 */
	protected string $nonce = '';
	/**
	 * @var Escape
	 */
	protected Escape $escape;
	/**
	 * @var array<string, mixed>|null null, if the next template prints its values without escaping them
	 */
	protected ?array $args = null;

	/**
	 * Constructor
	 */
	public function __construct() {
		// Unfortunately, we have to set the web root directory as the base since Twig confuses which template cache to use.
		$this->root = substr(DIR_OPENCART, 0, -1);

		// We have to add the C directory as the base directory because twig can only accept the first namespace/,
		// rather than a multiple namespace system, which took me less than a minute to write. If symphony is like
		// this, then I have no idea why people use the framework.
		$this->loader = new \Twig\Loader\FilesystemLoader('./', $this->root);

		$this->escape = new Escape();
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
		if (!$directory) {
			$this->directory = $namespace;
		} else {
			$this->path[$namespace] = $directory;
		}
	}

	/**
	 * Set Nonce
	 *
	 * @param string $nonce
	 *
	 * @return void
	 */
	public function setNonce(string $nonce): void {
		$this->nonce = $nonce;
	}

	/**
	 * Add Html
	 *
	 * @param string $html code that the templates print without escaping it
	 *
	 * @return void
	 */
	public function addHtml(string $html): void {
		$this->escape->addHtml($html);
	}

	/**
	 * Set Language
	 *
	 * @param array<string, mixed> $language strings of the language files, they can have HTML code
	 *
	 * @return void
	 */
	public function setLanguage(array $language): void {
		$this->escape->setLanguage($language);
	}

	/**
	 * Set Args
	 *
	 * @param array<string, mixed> $args data for the next template that has no HTML code, other data can have it
	 *
	 * @return void
	 */
	public function setArgs(array $args): void {
		$this->args = $args;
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
		/*
		 * FYI: To all the Twig lovers out there!
		 * The Twig syntax is good, but the implementation and the available methods is a joke!
		 *
		 * All the Symfony developer has done is create a garbage framework by putting 3rd party scripts into DI containers.
		 * The Twig syntax, he ripped it off from Jinja and Django templates then did a garbage implementation!
		 *
		 * The fact that this system cache is just compiling php into more php code instead of html, is a disgrace!
		 */

		$file = $this->getPath($filename);

		// We have to remove the root web directory. VQMod searches for this line, to use its own copy of the template.
		$file = substr($file, strlen($this->root) + 1);

		if ($code) {
			// render from modified template code
			$loader = new \Twig\Loader\ArrayLoader([$file => $code]);
		} else {
			$loader = $this->loader;
		}

		try {
			// Initialize Twig environment
			$config = [
				'charset'     => 'utf-8',
				'autoescape'  => false,
				'debug'       => false,
				'auto_reload' => true,
				'cache'       => DIR_CACHE . 'template/'
			];

			$twig = new \Twig\Environment($loader, $config);

			if ($config['debug']) {
				$twig->addExtension(new \Twig\Extension\DebugExtension());
			}

			// Without the sandbox, filters such as map() can call any PHP function by its name. The class \Twig\Sandbox\Sandbox is
			// not used here, because during an upgrade a store with its own storage directory still has a Twig without that class.
			$twig->addExtension(new \Twig\Extension\SandboxExtension(new Policy((bool)$code), true));

			if ($this->nonce) {
				$twig->addExtension(new Nonce($this->nonce));
			}

			// The templates of themes and of other extensions print their values like before
			$original = $this->getPath(preg_replace('/^extension\/ocmod\//', '', $filename));

			if ($this->args !== null && (str_starts_with($original, $this->directory) || str_starts_with($original, DIR_EXTENSION . 'opencart/')) && is_file($original)) {
				$this->escape->setOriginal(($code || $this->root . '/' . $file != $original) ? $original : '');
				$this->escape->setData($data, $this->args);

				$twig->addExtension($this->escape);
			}

			$this->args = null;

			return $twig->render($file, $data);
		} catch (\Twig\Error\SyntaxError $e) {
			throw new \Exception('Error: Could not load template ' . $filename . '!');
		}
	}

	/**
	 * Get Path
	 *
	 * @param string $filename
	 *
	 * @return string
	 */
	protected function getPath(string $filename): string {
		$path = $this->directory . $filename . '.twig';

		$namespace = '';

		$parts = explode('/', $filename);

		foreach ($parts as $part) {
			if (!$namespace) {
				$namespace .= $part;
			} else {
				$namespace .= '/' . $part;
			}

			if (isset($this->path[$namespace])) {
				$path = $this->path[$namespace] . substr($filename, strlen($namespace) + 1) . '.twig';
			}
		}

		return $path;
	}
}
