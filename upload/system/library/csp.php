<?php
/**
* Content Security Policy which only runs the scripts with the nonce of the current page, and the scripts loaded by them
*/
class CSP {
	// Inline event handlers such as onclick="..."
	const HANDLER = '(?<=^|[\s"\'])on(?:abort|animation\w+|blur|change|click|contextmenu|copy|cut|dblclick|drag\w*|drop|error|focus\w*|input|invalid|key\w+|load\w*|mouse\w+|paste|pointer\w+|reset|resize|scroll\w*|search|select\w*|submit|toggle|touch\w+|transition\w+|wheel)(?=\s*=\s*\\\\?["\'])';

	private $nonce;
	private $script;

	/**
	 * Constructor
	 *
	 * @param	string	$nonce	empty, if there is no policy
	 * @param	string	$script	URL of csp.js
	 */
	public function __construct($nonce = '', $script = '') {
		$this->nonce = $nonce;
		$this->script = $script;
	}

	/**
	 * Get the nonce of the current page
	 *
	 * @return	string
	 */
	public function getNonce() {
		return $this->nonce;
	}

	/**
	 * Get the URL of the script that every page needs
	 *
	 * @return	string
	 */
	public function getScript() {
		return $this->script;
	}

	/**
	 * Get the value of the header. Browsers which know the nonce ignore 'unsafe-inline', https: and http:, they are only
	 * for older browsers.
	 * eval() stays possible, because many extensions use it.
	 *
	 * @return	string
	 */
	public function getPolicy() {
		return "script-src 'nonce-" . $this->nonce . "' 'strict-dynamic' 'unsafe-eval' 'unsafe-inline' https: http:; object-src 'none'; base-uri 'self'";
	}

	/**
	 * Allow the scripts and event handlers in HTML code which an administrator has entered, for example for an analytics
	 * service. Never use this for text which can come from customers.
	 *
	 * @param	string	$html
	 *
	 * @return	string
	 */
	public function allow($html) {
		if (!$this->nonce) {
			return $html;
		}

		$html = preg_replace('/<script(?![^\s\/>])/i', '$0 nonce="' . $this->nonce . '"', $html);

		return preg_replace('/' . self::HANDLER . '/i', 'data-csp-' . $this->nonce . ' data-csp-' . $this->nonce . '-$0', $html);
	}
}
