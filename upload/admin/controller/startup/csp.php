<?php
namespace Opencart\Admin\Controller\Startup;
/**
 * Class CSP
 *
 * @package Opencart\Admin\Controller\Startup
 */
class CSP extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		if (!$this->config->get('config_csp_admin')) {
			$this->registry->set('csp', new \Opencart\System\Library\CSP());

			return;
		}

		// HTML which is loaded with ajax needs the nonce of the page it is added to. Other websites can't send this header.
		$nonce = $this->request->server['HTTP_X_CSP_NONCE'] ?? '';

		if (!preg_match('/^[0-9a-f]{32}$/D', $nonce)) {
			$nonce = bin2hex(random_bytes(16));
		}

		$this->registry->set('csp', new \Opencart\System\Library\CSP($nonce));
		$this->template->setNonce($nonce, HTTP_SERVER . 'view/javascript/csp.js');

		$this->setHeader($this->csp->getPolicy());
	}

	/**
	 * Editor
	 *
	 * Called from the header of pages with CKEditor 4, which only works with inline scripts and event handlers.
	 *
	 * @return void
	 */
	public function editor(): void {
		if ($this->csp->getNonce()) {
			$this->setHeader("object-src 'none'; base-uri 'self'");
		}
	}

	/**
	 * Set Header
	 *
	 * The last header with the same name is sent, so this also replaces the default policy of the admin.
	 *
	 * @param string $policy
	 *
	 * @return void
	 */
	private function setHeader(string $policy): void {
		$name = $this->config->get('config_csp_admin') == 'report' ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';

		$this->response->addHeader($name . ': ' . $policy . "; frame-ancestors 'self'");
	}
}
