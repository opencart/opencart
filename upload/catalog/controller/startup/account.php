<?php
namespace Opencart\Catalog\Controller\Startup;
/**
 * Class Account
 *
 * The account pages ask account/login.validate if the customer is logged in and if the request has the customer token. This
 * asks it for all of them before the page is loaded, so a page that does not ask, or does not stop, is not open to everybody.
 *
 * @package Opencart\Catalog\Controller\Startup
 */
class Account extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return \Exception|\Opencart\System\Engine\Action|null
	 */
	public function index(): null|\Exception|\Opencart\System\Engine\Action {
		$route = (string)($this->request->get['route'] ?? '');

		if (!str_starts_with($route, 'account/')) {
			return null;
		}

		// Remove any method call for checking ignore pages.
		$controller = explode('.', $route)[0];

		// Pages which also work without a login
		$ignore = [
			'account/authorize',
			'account/custom_field',
			'account/forgotten',
			'account/login',
			'account/logout',
			'account/register',
			'account/success',
			'account/returns.add',
			'account/returns.save',
			'account/returns.success',
			'account/wishlist.add',
			'account/wishlist.remove'
		];

		if (in_array($controller, $ignore, true) || in_array($route, $ignore, true)) {
			return null;
		}

		$result = $this->load->controller('account/login.validate');

		if ($result === true) {
			return null;
		}

		// The check can't be loaded, for example because of a modification. The framework shows the error page then.
		if ($result instanceof \Exception) {
			$this->log->write($result->getMessage());

			return $result;
		}

		$this->session->data['redirect'] = $this->url->link($controller, 'language=' . $this->config->get('config_language'));

		// The forms and buttons of the account pages expect JSON
		if (str_contains((string)($this->request->server['HTTP_ACCEPT'] ?? ''), 'application/json')) {
			return new \Opencart\System\Engine\Action('startup/account.permission');
		}

		$this->response->redirect($this->url->link('account/login', 'language=' . $this->config->get('config_language'), true));

		return null;
	}

	/**
	 * Permission
	 *
	 * @return void
	 */
	public function permission(): void {
		$json['redirect'] = $this->url->link('account/login', 'language=' . $this->config->get('config_language'), true);

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
