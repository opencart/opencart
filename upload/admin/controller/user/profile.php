<?php
namespace Opencart\Admin\Controller\User;
/**
 * Class Profile
 *
 * @package Opencart\Admin\Controller\User
 */
class Profile extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('user/profile');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->document->addScript('view/javascript/qrcode/qrcode.js');

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('user/profile', 'user_token=' . $this->session->data['user_token'])
		];

		$data['save'] = $this->url->link('user/profile.save', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token']);

		// User
		$this->load->model('user/user');

		$user_info = $this->model_user_user->getUser($this->user->getId());

		if (!empty($user_info)) {
			$data['username'] = $user_info['username'];
		} else {
			$data['username'] = '';
		}

		if (!empty($user_info)) {
			$data['firstname'] = $user_info['firstname'];
		} else {
			$data['firstname'] = '';
		}

		if (!empty($user_info)) {
			$data['lastname'] = $user_info['lastname'];
		} else {
			$data['lastname'] = '';
		}

		if (!empty($user_info)) {
			$data['email'] = $user_info['email'];
		} else {
			$data['email'] = '';
		}

		// Image
		if (!empty($user_info)) {
			$data['image'] = $user_info['image'];
		} else {
			$data['image'] = '';
		}

		$this->load->model('tool/image');

		$data['placeholder'] = $this->model_tool_image->resize('no_image.png', $this->config->get('config_image_default_width'), $this->config->get('config_image_default_height'));

		if ($data['image'] && is_file(DIR_IMAGE . html_entity_decode($data['image'], ENT_QUOTES, 'UTF-8'))) {
			$data['thumb'] = $this->model_tool_image->resize($data['image'], $this->config->get('config_image_default_width'), $this->config->get('config_image_default_height'));
		} else {
			$data['thumb'] = $data['placeholder'];
		}

		$data['totp'] = $this->getTotp();

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('user/profile', $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('user/profile');

		$json = [];

		if (!$this->user->hasPermission('modify', 'user/profile')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$required = [
			'username'      => '',
			'user_group_id' => 0,
			'password'      => '',
			'firstname'     => '',
			'lastname'      => '',
			'email'         => '',
			'image'         => '',
			'status'        => 0
		];

		$post_info = $this->request->post + $required;

		if (!oc_validate_length($post_info['username'], 3, 20)) {
			$json['error']['username'] = $this->language->get('error_username');
		}

		// User
		$this->load->model('user/user');

		$user_info = $this->model_user_user->getUserByUsername($post_info['username']);

		if ($user_info && ($this->user->getId() != $user_info['user_id'])) {
			$json['error']['warning'] = $this->language->get('error_username_exists');
		}

		if (!oc_validate_length($post_info['firstname'], 1, 32)) {
			$json['error']['firstname'] = $this->language->get('error_firstname');
		}

		if (!oc_validate_length($post_info['lastname'], 1, 32)) {
			$json['error']['lastname'] = $this->language->get('error_lastname');
		}

		if (!oc_validate_email($post_info['email'])) {
			$json['error']['email'] = $this->language->get('error_email');
		}

		$user_info = $this->model_user_user->getUserByEmail($post_info['email']);

		if ($user_info && ($this->user->getId() != $user_info['user_id'])) {
			$json['error']['warning'] = $this->language->get('error_email_exists');
		}

		if ($post_info['password']) {
			$password = html_entity_decode($post_info['password'], ENT_QUOTES, 'UTF-8');

			if (!oc_validate_length($password, (int)$this->config->get('config_user_password_length'), 40)) {
				$json['error']['password'] = sprintf($this->language->get('error_password_length'), (int)$this->config->get('config_user_password_length'));
			}

			$required = [];

			if ($this->config->get('config_user_password_uppercase') && !preg_match('/[A-Z]/', $password)) {
				$required[] = $this->language->get('error_password_uppercase');
			}

			if ($this->config->get('config_user_password_lowercase') && !preg_match('/[a-z]/', $password)) {
				$required[] = $this->language->get('error_password_lowercase');
			}

			if ($this->config->get('config_user_password_number') && !preg_match('/[0-9]/', $password)) {
				$required[] = $this->language->get('error_password_number');
			}

			if ($this->config->get('config_user_password_symbol') && !preg_match('/[^a-zA-Z0-9]/', $password)) {
				$required[] = $this->language->get('error_password_symbol');
			}

			if ($required) {
				$json['error']['password'] = sprintf($this->language->get('error_password'), implode(', ', $required), (int)$this->config->get('config_user_password_length'));
			}

			if ($post_info['password'] != $post_info['confirm']) {
				$json['error']['confirm'] = $this->language->get('error_confirm');
			}
		}

		// The session alone is not enough to give access to the admin
		if (!$json) {
			$error = $this->model_user_user->confirmPassword($this->user->getId(), html_entity_decode($post_info['current_password'] ?? '', ENT_QUOTES, 'UTF-8'));

			if ($error) {
				$json['error']['current_password'] = $this->language->get($error);
			}
		}

		if (!$json) {
			unset($post_info['current_password']);

			$user_data = array_merge($post_info, [
				'user_group_id' => $this->user->getGroupId(),
				'status'        => 1,
			]);

			$this->model_user_user->editUser($this->user->getId(), $user_data);

			// Keep this session, all others end with the old password
			if ($post_info['password']) {
				$this->user->login($post_info['username'], html_entity_decode($post_info['password'], ENT_QUOTES, 'UTF-8'));
			}

			// Empty the password field of the form
			$json['current_password'] = '';

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Totp
	 *
	 * @return void
	 */
	public function totp(): void {
		$this->load->language('user/profile');

		$this->response->setOutput($this->getTotp());
	}

	/**
	 * Get Totp
	 *
	 * The form to turn the authenticator app on or off.
	 *
	 * @return string
	 */
	private function getTotp(): string {
		$this->load->model('user/totp');

		$totp_info = $this->model_user_totp->getTotp($this->user->getId());

		$data['status'] = (bool)$totp_info;

		if ($totp_info) {
			$data['action'] = $this->url->link('user/profile.disableTotp', 'user_token=' . $this->session->data['user_token']);
			$data['text_recovery_left'] = sprintf($this->language->get('text_recovery_left'), count((array)json_decode($totp_info['recovery'], true)));
		} else {
			$data['action'] = $this->url->link('user/profile.enableTotp', 'user_token=' . $this->session->data['user_token']);

			if (!isset($this->session->data['totp_secret'])) {
				$this->session->data['totp_secret'] = \Opencart\System\Library\Totp::createSecret();
			}

			$data['secret'] = $this->session->data['totp_secret'];

			$totp = new \Opencart\System\Library\Totp($data['secret']);

			$data['uri'] = $totp->getUri(html_entity_decode($this->config->get('config_name'), ENT_QUOTES, 'UTF-8'), html_entity_decode($this->user->getUsername(), ENT_QUOTES, 'UTF-8'));
		}

		// Shown only once
		$data['recovery'] = $this->session->data['totp_recovery'] ?? [];

		unset($this->session->data['totp_recovery']);

		$data['load'] = $this->url->link('user/profile.totp', 'user_token=' . $this->session->data['user_token']);

		return $this->load->view('user/profile_totp', $data);
	}

	/**
	 * Enable Totp
	 *
	 * @return void
	 */
	public function enableTotp(): void {
		$this->load->language('user/profile');

		$json = [];

		if (!$this->user->hasPermission('modify', 'user/profile')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$this->load->model('user/totp');

		// To replace an app, it has to be turned off first
		if (!isset($this->session->data['totp_secret']) || $this->model_user_totp->getTotp($this->user->getId())) {
			$json['error']['warning'] = $this->language->get('error_totp');
		}

		$step = 0;

		if (!$json) {
			$totp = new \Opencart\System\Library\Totp($this->session->data['totp_secret']);

			$step = $totp->verify(str_replace(' ', '', (string)($this->request->post['totp_code'] ?? '')));

			if (!$step) {
				$json['error']['totp_code'] = $this->language->get('error_totp_code');
			}
		}

		if (!$json) {
			$json = $this->confirmPassword();
		}

		if (!$json) {
			$this->session->data['totp_recovery'] = $this->model_user_totp->addTotp($this->user->getId(), $this->session->data['totp_secret'], $step);

			unset($this->session->data['totp_secret']);

			// All other devices need a code from now on, this one has just used it
			$this->load->model('user/user');

			$this->model_user_user->deleteAuthorizes($this->user->getId());

			$token = oc_token(32);

			$expire = max(1, (int)$this->config->get('config_2fa_expire'));

			$authorize_data = [
				'token'      => $token,
				'ip'         => oc_get_ip(),
				'user_agent' => $this->request->server['HTTP_USER_AGENT'] ?? '',
				'expire'     => $expire
			];

			$this->model_user_user->addAuthorize($this->user->getId(), $authorize_data);

			$token_info = $this->model_user_user->getAuthorizeByToken($this->user->getId(), $token);

			$this->model_user_user->editAuthorizeStatus($token_info['user_authorize_id'], true);

			$option = [
				'expires'  => time() + 60 * 60 * 24 * $expire,
				'secure'   => $this->request->server['HTTPS'],
				'httponly' => true,
				'samesite' => $this->config->get('config_session_samesite')
			];

			setcookie('admin_authorize', $token, $option);

			$json['success'] = $this->language->get('text_totp_enabled');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Disable Totp
	 *
	 * @return void
	 */
	public function disableTotp(): void {
		$this->load->language('user/profile');

		$json = [];

		if (!$this->user->hasPermission('modify', 'user/profile')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$json = $this->confirmPassword();
		}

		if (!$json) {
			$this->load->model('user/totp');

			$this->model_user_totp->deleteTotp($this->user->getId());

			$json['success'] = $this->language->get('text_totp_disabled');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Confirm Password
	 *
	 * The session alone is not enough to change the authenticator app.
	 *
	 * @return array<string, array<string, string>> empty if the password is right
	 */
	private function confirmPassword(): array {
		$this->load->model('user/user');

		$error = $this->model_user_user->confirmPassword($this->user->getId(), html_entity_decode((string)($this->request->post['totp_password'] ?? ''), ENT_QUOTES, 'UTF-8'));

		if ($error) {
			return ['error' => ['totp_password' => $this->language->get($error)]];
		}

		return [];
	}
}
