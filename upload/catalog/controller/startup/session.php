<?php
namespace Opencart\Catalog\Controller\Startup;
/**
 * Class Session
 *
 * @package Opencart\Catalog\Controller\Startup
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

		// API
		if (isset($this->request->get['route']) && isset($this->request->get['api_token'])) {
			$route = (string)$this->request->get['route'];
			$pos = strrpos($route, '.');
			$controller = ($pos !== false) ? substr($route, 0, $pos) : $route;
			$sanitized = (string)preg_replace('/[^a-zA-Z0-9_\/]/', '', $controller);
			$class_part = str_replace(['_', '/'], ['', '\\'], ucwords($sanitized, '_/'));
			$canonical = trim(str_replace('\\', '/', strtolower((string)preg_replace('~([a-z])([A-Z]|[0-9])~', '\1_\2', $class_part))), '/');
		} else {
			$canonical = '';
		}

		if (str_starts_with($canonical, 'api/') && isset($this->request->get['api_token'])) {
			$this->load->model('setting/api');

			$this->model_setting_api->cleanSessions();

			// Make sure the IP is allowed
			$api_info = $this->model_setting_api->getApiByToken($this->request->get['api_token']);

			if ($api_info) {
				$this->session->start($this->request->get['api_token']);

				$this->model_setting_api->updateSession($api_info['api_session_id']);
			}

			return;
		}

		/*
		We are adding the session cookie outside of the session class as I believe
		PHP messed up in a big way handling sessions. Why in the hell is it so hard to
		have more than one concurrent session using cookies!

		Is it not better to have multiple cookies when accessing parts of the system
		that requires different cookie sessions for security reasons.
		*/

		// Update the session lifetime
		if ($this->config->get('config_session_expire')) {
			$this->config->set('session_expire', $this->config->get('config_session_expire'));
		}

		// Update the session SameSite
		$this->config->set('session_samesite', $this->config->get('config_session_samesite'));

		if (isset($this->request->cookie[$this->config->get('session_name')])) {
			$session_id = $this->request->cookie[$this->config->get('session_name')];
		} else {
			$session_id = '';
		}

		// The admin has its own session, setPreview() adds the user who is logged in there
		$session->start($session_id);
		$session->setPreview((string)($this->request->cookie['admin_preview'] ?? ''));

		$expire = (int)$this->config->get('config_session_expire');

		// The login gives the browser a new session ID. A page that is still loading must not replace it with the old one, so
		// only send the cookie if it is new, or if half of its time is over and the session has not ended.
		if ($session->getId() != $session_id || ($session->data && ($session->data['cookie_date'] ?? 0) < time() - $expire / 2)) {
			$session->data['cookie_date'] = time();

			$option = [
				'expires'  => time() + $expire,
				'path'     => $this->config->get('session_path'),
				'secure'   => $this->request->server['HTTPS'],
				'httponly' => true,
				'samesite' => $this->config->get('session_samesite')
			];

			setcookie($this->config->get('session_name'), $session->getId(), $option);
		}
	}
}
