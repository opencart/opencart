<?php
class ControllerStartupOrigin extends Controller {
	/**
	 * Another site can send a form to the store with the session of a customer who is logged in (CSRF).
	 * The browser says in the headers Sec-Fetch-Site and Origin where a request comes from, and no
	 * site can change these headers. So the store does not carry out the forms of other sites.
	 *
	 * @param	string	$route
	 */
	public function index($route) {
		// The class Action finds the same method with other slashes, with capital letters and with more parts at the end
		$route = strtolower(trim(preg_replace('/\/+/', '/', $route), '/'));

		// Links and buttons that change something without a form
		$links = array(
			'account/address/delete*',
			'extension/credit_card/sagepay_direct/delete*',
			'extension/credit_card/sagepay_server/delete*',
			'extension/credit_card/squareup/forget*',
			'extension/payment/bank_transfer/confirm*',
			'extension/payment/cheque/confirm*',
			'extension/payment/cod/confirm*',
			'extension/payment/free_checkout/confirm*',
			'extension/recurring/paypal/disablerecurring*',
			'extension/recurring/paypal/enablerecurring*',
			'extension/recurring/squareup/cancel*'
		);

		if ($this->isInList($route, $links) && $this->isForeign(false)) {
			$this->response->redirect($this->url->link('account/account', '', true));
		}

		// Payment services send the customer back with a form too, for example to checkout/success
		// or to extension/payment/..., so these pages are not in this list
		$forms = array(
			'account/*',
			'affiliate/*',
			'checkout/cart/*',
			'checkout/guest/*',
			'checkout/guest_shipping/*',
			'checkout/login/*',
			'checkout/payment_address/*',
			'checkout/payment_method/*',
			'checkout/register/*',
			'checkout/shipping_address/*',
			'checkout/shipping_method/*',
			'extension/total/*',
			'product/compare/*',
			'product/product/*'
		);

		if ($this->isInList($route, $forms) && $this->request->server['REQUEST_METHOD'] == 'POST' && $this->isForeign(true)) {
			// The page of the store, without the data of the form
			$this->response->redirect($this->url->link($route, '', true));
		}
	}

	private function isInList($route, $list) {
		foreach ($list as $pattern) {
			if (fnmatch($pattern, $route)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Does the request come from another site?
	 *
	 * @param	bool	$direct		Accept requests from the address bar or from a mail program
	 *
	 * @return	bool
	 */
	private function isForeign($direct) {
		$site = isset($this->request->server['HTTP_SEC_FETCH_SITE']) ? $this->request->server['HTTP_SEC_FETCH_SITE'] : '';
		$origin = isset($this->request->server['HTTP_ORIGIN']) ? $this->request->server['HTTP_ORIGIN'] : '';

		if ($site == 'same-origin' || $site == 'same-site' || ($site == 'none' && $direct)) {
			return false;
		}

		// Not a browser, or a very old one
		if (!$site && !$origin) {
			return false;
		}

		// From http to https, from another address of the store or from a site that the store trusts
		$host = $this->getHost($origin);

		$urls = array_merge(array($this->request->server['HTTP_HOST'], $this->config->get('config_url'), $this->config->get('config_ssl')), (array)$this->config->get('site_trusted'));

		foreach ($urls as $url) {
			if ($host && $this->getHost($url) === $host) {
				return false;
			}
		}

		$route = preg_replace('/[^a-zA-Z0-9_\/]/', '', (string)$this->request->get['route']);

		$this->log->write('Refused a request for ' . $route . ' from ' . ($origin ? $origin : 'outside of the store') . '. Forms of other sites need an entry in site_trusted, see system/config/catalog.php');

		return true;
	}

	private function getHost($url) {
		$host = parse_url(strpos((string)$url, '://') ? $url : 'http://' . $url, PHP_URL_HOST);

		return preg_replace('/^www\./', '', strtolower((string)$host));
	}
}
