<?php
namespace Opencart\System\Library;
/**
 * Class CSP
 *
 * Content Security Policy which only runs scripts with the nonce of the current page, and scripts loaded by them.
 *
 * @package Opencart\System\Library
 */
class CSP {
	/**
	 * @var string
	 */
	private string $nonce;

	/**
	 * Constructor
	 *
	 * @param string $nonce empty, if there is no policy
	 */
	public function __construct(string $nonce = '') {
		$this->nonce = $nonce;
	}

	/**
	 * Get Nonce
	 *
	 * @return string
	 */
	public function getNonce(): string {
		return $this->nonce;
	}

	/**
	 * Get Policy
	 *
	 * Browsers which know the nonce ignore 'unsafe-inline', https: and http:, they are only for older browsers.
	 *
	 * @return string
	 */
	public function getPolicy(): string {
		return "script-src 'nonce-" . $this->nonce . "' 'strict-dynamic' 'unsafe-inline' https: http:; object-src 'none'; base-uri 'self'; frame-ancestors 'self'";
	}

	/**
	 * Allow
	 *
	 * Adds the nonce to the script tags of HTML code which an administrator has entered, for example for an analytics service.
	 * Never use this for text which can come from customers.
	 *
	 * @param string $html
	 *
	 * @return string
	 */
	public function allow(string $html): string {
		if (!$this->nonce) {
			return $html;
		}

		return preg_replace('/<script(?![^\s\/>])/i', '$0 nonce="' . $this->nonce . '"', $html);
	}
}
