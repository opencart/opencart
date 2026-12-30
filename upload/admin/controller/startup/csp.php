<?php
class ControllerStartupCsp extends Controller {
	public function index() {
		if (!$this->config->get('config_csp_admin')) {
			$this->registry->set('csp', new CSP());

			return;
		}

		// HTML which is loaded with ajax needs the nonce of the page it is added to. Other websites can't send this header.
		if (isset($this->request->server['HTTP_X_CSP_NONCE']) && preg_match('/^[0-9a-f]{32}$/D', $this->request->server['HTTP_X_CSP_NONCE'])) {
			$nonce = $this->request->server['HTTP_X_CSP_NONCE'];
		} else {
			$nonce = bin2hex(random_bytes(16));
		}

		if ($this->request->server['HTTPS']) {
			$server = HTTPS_CATALOG;
		} else {
			$server = HTTP_CATALOG;
		}

		$csp = new CSP($nonce, $server . 'catalog/view/javascript/csp.js');

		$this->registry->set('csp', $csp);

		// The last header with the same name is sent, so this also replaces the default policy of the admin
		$policy = $csp->getPolicy() . "; frame-ancestors 'self'";

		if ($this->config->get('config_csp_admin') == 'report') {
			$this->response->addHeader('Content-Security-Policy-Report-Only: ' . $policy);
		} else {
			$this->response->addHeader('Content-Security-Policy: ' . $policy);
		}
	}
}
