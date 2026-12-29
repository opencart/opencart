<?php
namespace Opencart\Admin\Controller\Common;
/**
 * Class Logout
 *
 * Can be loaded using $this->load->controller('common/logout');
 *
 * @package Opencart\Admin\Controller\Common
 */
class Logout extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->user->logout();

		unset($this->session->data['user_token']);

		// New session ID after logout, so a page that is still loading cannot bring back the old session
		$this->session->regenerate();

		$option = [
			'expires'  => $this->config->get('config_session_expire') ? time() + (int)$this->config->get('config_session_expire') : 0,
			'path'     => $this->config->get('session_path'),
			'secure'   => $this->request->server['HTTPS'],
			'httponly' => true,
			'samesite' => $this->config->get('config_session_samesite')
		];

		setcookie($this->config->get('session_name'), $this->session->getId(), $option);

		$this->response->redirect($this->url->link('common/login', '', true));
	}
}
