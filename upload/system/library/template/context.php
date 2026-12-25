<?php
namespace Template;
/**
 * Follows the HTML code of a template, to know in which place of the page the template prints its next value
 */
class Context {
	// Only their end tag ends the content of these elements
	const CONTENT = array(
		'script'   => 'script',
		'style'    => 'style',
		'textarea' => 'text',
		'title'    => 'text'
	);

	const URL = array('action', 'data', 'formaction', 'href', 'src', 'xlink:href');

	// html, content, comment, tag or value
	private $state = 'html';

	// The element, if the state is content, or if it will be content after the tag
	private $element = '';

	private $attribute = '';
	private $quote = '';

	// The value of the attribute up to here, with {{ }} for what the template has printed
	private $value = '';

	/**
	 * Read the next part of the HTML code
	 *
	 * @param	string	$html
	 */
	public function read($html) {
		while ($html !== '') {
			switch ($this->state) {
				case 'html':
					// The name of an element can come from an if or a value after the <
					$pattern = '/<(!--|\/?[a-z][^\s\/>]*|\/?\z)/i';
					break;
				case 'content':
					$pattern = '/<\/' . $this->element . '(?=[\s\/>])/i';
					break;
				case 'comment':
					$pattern = '/-->/';
					break;
				case 'tag':
					// The name of an attribute can be in several parts, because of an if in it, but its value starts right after the =
					$pattern = '/>|([^\s"\'>\/=]+)\s*=\s*(["\']?)/';
					break;
				default:
					$pattern = $this->quote ? '/' . $this->quote . '/' : '/(?=[\s>])/';
			}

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
	 * Get the place of the value that the template prints now
	 *
	 * @return	string	html, text, url, script or style. It is empty if the value can not be escaped, because it is in a tag, in an
	 *					attribute without quotes or behind another value at the start of a URL.
	 */
	public function getPlace() {
		if ($this->state == 'html') {
			return 'html';
		}

		if ($this->state == 'content') {
			return self::CONTENT[$this->element];
		}

		if ($this->state == 'comment') {
			return 'text';
		}

		if ($this->state == 'tag') {
			return '';
		}

		$value = $this->value;

		$this->value .= '{{ }}';

		if (!$this->quote) {
			return '';
		}

		if (strpos($this->attribute, 'on') === 0 || preg_match('/^\s*javascript:/i', $value)) {
			return 'script';
		}

		if ($this->attribute == 'style') {
			return 'style';
		}

		if (!in_array($this->attribute, self::URL, true) || trim(str_replace('{{ }}', '', $value)) !== '') {
			return 'text';
		}

		return (trim($value) === '') ? 'url' : '';
	}
}
