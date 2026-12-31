<?php
class ControllerStartupLogin extends Controller {
	public function index() {
		$route = isset($this->request->get['route']) ? $this->request->get['route'] : '';

		$ignore = array(
			'common/login',
			'common/forgotten',
			'common/reset'
		);

		// User
		$this->registry->set('user', new Cart\User($this->registry));

		// The cookie of the session is only sent to the admin. With this one the storefront finds out who is logged in, for example
		// to show the store in maintenance mode
		if ($this->user->isLogged() || isset($this->request->cookie['OCADMINPREVIEW'])) {
			setcookie('OCADMINPREVIEW', $this->user->isLogged() ? $this->session->getPreview() : '', array(
				'expires'  => (ini_get('session.cookie_lifetime') ? time() + ini_get('session.cookie_lifetime') : 0),
				'path'     => ini_get('session.cookie_path'),
				'domain'   => ini_get('session.cookie_domain'),
				'secure'   => ($this->request->server['HTTPS'] && substr(HTTP_CATALOG, 0, 8) == 'https://'),
				'httponly' => true,
				'samesite' => 'Lax'
			));
		}

		if (!$this->user->isLogged() && !in_array($route, $ignore)) {
			return new Action('common/login');
		}

		if (isset($this->request->get['route'])) {
			$ignore = array(
				'common/login',
				'common/logout',
				'common/forgotten',
				'common/reset',
				'error/not_found',
				'error/permission'
			);

			if (!in_array($route, $ignore) && (!isset($this->request->get['user_token']) || !isset($this->session->data['user_token']) || ($this->request->get['user_token'] != $this->session->data['user_token']))) {
				return new Action('common/login');
			}
		} else {
			if (!isset($this->request->get['user_token']) || !isset($this->session->data['user_token']) || ($this->request->get['user_token'] != $this->session->data['user_token'])) {
				return new Action('common/login');
			}
		}
	}
}
