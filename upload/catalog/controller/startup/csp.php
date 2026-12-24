<?php
namespace Opencart\Catalog\Controller\Startup;
/**
 * Class CSP
 *
 * @package Opencart\Catalog\Controller\Startup
 */
class CSP extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		if (!$this->config->get('config_csp')) {
			$this->registry->set('csp', new \Opencart\System\Library\CSP());

			return;
		}

		// HTML which is loaded with ajax needs the nonce of the page it is added to. Other websites can't send this header.
		$nonce = $this->request->server['HTTP_X_CSP_NONCE'] ?? '';

		if (!preg_match('/^[0-9a-f]{32}$/D', $nonce)) {
			$nonce = bin2hex(random_bytes(16));
		}

		$csp = new \Opencart\System\Library\CSP($nonce);

		$this->registry->set('csp', $csp);
		$this->template->setNonce($nonce);

		if ($this->config->get('config_csp') == 'report') {
			$this->response->addHeader('Content-Security-Policy-Report-Only: ' . $csp->getPolicy());
		} else {
			$this->response->addHeader('Content-Security-Policy: ' . $csp->getPolicy());
		}
	}
}
