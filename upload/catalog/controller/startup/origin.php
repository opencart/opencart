<?php
namespace Opencart\Catalog\Controller\Startup;
/**
 * Class Origin
 *
 * The cart and the checkout have no token in their requests, so another website could send them with the session of a customer (CSRF).
 * Browsers say in the headers Sec-Fetch-Site and Origin where a request comes from, and a website can't change these headers.
 *
 * @package Opencart\Catalog\Controller\Startup
 */
class Origin extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return ?\Opencart\System\Engine\Action
	 */
	public function index(): ?\Opencart\System\Engine\Action {
		$route = strtolower((string)($this->request->get['route'] ?? ''));

		// Only the methods which the pages of the store call with ajax. Payment services don't use them to send a customer back.
		if (!preg_match('#^(checkout/[a-z_]+|extension/opencart/(checkout|payment)/[a-z_]+)\.#', $route)) {
			return null;
		}

		// Without a session there is nothing another website could change
		if (!isset($this->request->cookie[$this->config->get('session_name')])) {
			return null;
		}

		if ($this->isAllowed()) {
			return null;
		}

		return new \Opencart\System\Engine\Action('startup/origin.permission');
	}

	/**
	 * Permission
	 *
	 * @return void
	 */
	public function permission(): void {
		$this->load->language('error/permission');

		$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 403 Forbidden');
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(['error' => $this->language->get('text_error')]));
	}

	/**
	 * Is Allowed
	 *
	 * @return bool
	 */
	private function isAllowed(): bool {
		$site = $this->request->server['HTTP_SEC_FETCH_SITE'] ?? '';

		if ($site) {
			return in_array($site, ['same-origin', 'same-site'], true);
		}

		// Browsers send Sec-Fetch-Site only with https
		$origin = $this->request->server['HTTP_ORIGIN'] ?? '';

		// Not a browser or a request which browsers send without the header
		if (!$origin) {
			return true;
		}

		$normalized_origin = $this->normalizeOrigin($origin);

		if ($normalized_origin === '') {
			return false;
		}

		$https = !empty($this->request->server['HTTPS']) && strtolower((string)$this->request->server['HTTPS']) !== 'off';
		$request_origin = $this->normalizeOrigin(($https ? 'https://' : 'http://') . (string)($this->request->server['HTTP_HOST'] ?? ''));
		$config_origin = $this->normalizeOrigin((string)$this->config->get('config_url'));

		return in_array($normalized_origin, array_filter([$request_origin, $config_origin]), true);
	}

	/**
	 * Normalize Origin
	 *
	 * @param string $url
	 *
	 * @return string
	 */
	private function normalizeOrigin(string $url): string {
		$parts = parse_url($url);

		if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
			return '';
		}

		$scheme = strtolower($parts['scheme']);

		if (!in_array($scheme, ['http', 'https'], true)) {
			return '';
		}

		$host = strtolower($parts['host']);
		$port = isset($parts['port']) ? (int)$parts['port'] : null;

		if (($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443)) {
			$port = null;
		}

		return $scheme . '://' . $host . ($port !== null ? ':' . $port : '');
	}
}
