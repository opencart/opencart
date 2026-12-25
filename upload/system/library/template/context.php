<?php
namespace Opencart\System\Library\Template;
/**
 * Class Context
 *
 * Follows the HTML code of a template, to know in which place of the page the template prints its next value.
 *
 * @package Opencart\System\Library\Template
 */
class Context {
	/**
	 * Only their end tag ends the content of these elements
	 *
	 * @var array<string, string>
	 */
	private const CONTENT = ['script' => 'script', 'style' => 'style', 'textarea' => 'text', 'title' => 'text'];
	/**
	 * @var array<int, string>
	 */
	private const URL = ['action', 'data', 'formaction', 'href', 'src', 'xlink:href'];
	/**
	 * @var string html, content, comment, tag or value
	 */
	private string $state = 'html';
	/**
	 * @var string the element, if the state is content, or if it will be content after the tag
	 */
	private string $element = '';
	/**
	 * @var string
	 */
	private string $attribute = '';
	/**
	 * @var string
	 */
	private string $quote = '';
	/**
	 * @var string the value of the attribute up to here, with {{ }} for what the template has printed
	 */
	private string $value = '';

	/**
	 * Read
	 *
	 * @param string $html
	 *
	 * @return void
	 */
	public function read(string $html): void {
		while ($html !== '') {
			$pattern = match ($this->state) {
				// The name of an element can come from an if or a value after the <
				'html'    => '/<(!--|\/?[a-z][^\s\/>]*|\/?\z)/i',
				'content' => '/<\/' . $this->element . '(?=[\s\/>])/i',
				'comment' => '/-->/',
				// The name of an attribute can be in several parts, because of an if in it, but its value starts right after the =
				'tag'   => '/>|([^\s"\'>\/=]+)\s*=\s*(["\']?)/',
				default => $this->quote ? '/' . $this->quote . '/' : '/(?=[\s>])/'
			};

			$found = preg_match($pattern, $html, $match, PREG_OFFSET_CAPTURE);

			if ($this->state == 'value') {
				$this->value .= $found ? substr($html, 0, $match[0][1]) : $html;
			}

			if (!$found) {
				return;
			}

			$html = substr($html, $match[0][1] + strlen($match[0][0]));

			switch ($this->state) {
				case 'html':
					$name = strtolower($match[1][0]);

					$this->state = ($name == '!--') ? 'comment' : 'tag';
					$this->element = isset(self::CONTENT[$name]) ? $name : '';
					break;
				case 'content':
					$this->state = 'tag';
					$this->element = '';
					break;
				case 'comment':
					$this->state = 'html';
					break;
				case 'tag':
					if (isset($match[1])) {
						$this->state = 'value';
						$this->attribute = strtolower($match[1][0]);
						$this->quote = $match[2][0];
						$this->value = '';
					} else {
						$this->state = $this->element ? 'content' : 'html';
					}
					break;
				case 'value':
					$this->state = 'tag';
					$this->attribute = '';
					$this->quote = '';
					$this->value = '';
					break;
			}
		}
	}

	/**
	 * Get Place
	 *
	 * @return string of the value that the template prints now: html, text, url, script or style. It is empty if the value can not be
	 *                escaped, because it is in a tag, in an attribute without quotes or behind another value at the start of a URL.
	 */
	public function getPlace(): string {
		switch ($this->state) {
			case 'html':
				return 'html';
			case 'content':
				return self::CONTENT[$this->element];
			case 'comment':
				return 'text';
			case 'value':
				$value = $this->value;

				$this->value .= '{{ }}';

				if (!$this->quote) {
					return '';
				}

				if (str_starts_with($this->attribute, 'on') || preg_match('/^\s*javascript:/i', $value)) {
					return 'script';
				}

				if ($this->attribute == 'style') {
					return 'style';
				}

				if (!in_array($this->attribute, self::URL, true) || trim(str_replace('{{ }}', '', $value)) !== '') {
					return 'text';
				}

				return (trim($value) === '') ? 'url' : '';
			default:
				return '';
		}
	}
}
