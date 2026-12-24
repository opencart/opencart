<?php
namespace Opencart\Admin\Controller\Startup;
/**
 * Class Session
 *
 * @package Opencart\Admin\Controller\Startup
 */
class Session extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @throws \Exception
	 *
	 * @return void
	 */
	public function index(): void {
		$session = new \Opencart\System\Library\Session($this->config->get('session_engine'), $this->registry);
		$this->registry->set('session', $session);

		if (isset($this->request->cookie[$this->config->get('session_name')])) {
			$session_id = $this->request->cookie[$this->config->get('session_name')];
		} else {
			$session_id = '';
		}

		$session->start($session_id);

		// Update the session lifetime
		if ($this->config->get('config_session_expire')) {
			$this->config->set('session_expire', $this->config->get('config_session_expire'));
		}

		$expire = (int)$this->config->get('config_session_expire');

		// The login gives the browser a new session ID. A page that is still loading must not replace it with the old one, so
		// only send the cookie if it is new, or if half of its time is over and the session has not ended.
		if ($session->getId() != $session_id || ($expire && $session->data && ($session->data['cookie_date'] ?? 0) < time() - $expire / 2)) {
			$session->data['cookie_date'] = time();

			// Require higher security for session cookies
			$option = [
				'expires'  => $expire ? time() + $expire : 0,
				'path'     => $this->config->get('session_path'),
				'secure'   => $this->request->server['HTTPS'],
				'httponly' => true,
				'samesite' => $this->config->get('config_session_samesite')
			];

			setcookie($this->config->get('session_name'), $session->getId(), $option);
		}
	}
}
