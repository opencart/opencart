<?php
namespace Opencart\Admin\Controller\Mail;
/**
 * Class User
 *
 * Tells users of the admin about a change of their password or email
 *
 * @package Opencart\Admin\Controller\Mail
 */
class User extends \Opencart\System\Engine\Controller {
	/**
	 * Password
	 *
	 * admin/model/user/user.editPassword/after
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 * @param mixed             $output
	 *
	 * @throws \Exception
	 *
	 * @return void
	 */
	public function password(string &$route, array &$args, &$output): void {
		$this->load->model('user/user');

		$user_info = $this->model_user_user->getUser((int)($args[0] ?? 0));

		if ($user_info) {
			$this->send($user_info['email'], ['password']);
		}
	}

	/**
	 * Edit
	 *
	 * admin/model/user/user.editUser/before
	 *
	 * The mail goes to the old address, so it has to be sent before the change.
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 *
	 * @throws \Exception
	 *
	 * @return void
	 */
	public function edit(string &$route, array &$args): void {
		$this->load->model('user/user');

		$user_info = $this->model_user_user->getUser((int)($args[0] ?? 0));

		if ($user_info) {
			$changes = [];

			if (!empty($args[1]['password'])) {
				$changes[] = 'password';
			}

			if (isset($args[1]['email']) && oc_strtolower($user_info['email']) != oc_strtolower($args[1]['email'])) {
				$changes[] = 'email';
			}

			$this->send($user_info['email'], $changes);
		}
	}

	/**
	 * Send
	 *
	 * @param string        $email
	 * @param array<string> $changes password, email
	 *
	 * @throws \Exception
	 *
	 * @return void
	 */
	private function send(string $email, array $changes): void {
		if (!$changes || !$this->config->get('config_mail_engine')) {
			return;
		}

		// The page that saves the change still needs its own texts, so use a prefix
		$this->load->language('mail/user', 'mail');

		$store_name = html_entity_decode($this->config->get('config_name'), ENT_QUOTES, 'UTF-8');

		$data = $this->language->all('mail');

		$data['text_greeting'] = sprintf($this->language->get('mail_text_greeting'), $store_name);

		$data['changes'] = [];

		foreach ($changes as $change) {
			$data['changes'][] = $this->language->get('mail_text_' . $change);
		}

		// A reset link would go to the new address
		$data['reset'] = in_array('email', $changes) ? '' : $this->url->link('common/forgotten', '', true);
		$data['ip'] = oc_get_ip();
		$data['store'] = $store_name;
		$data['store_url'] = HTTP_CATALOG;

		$mail_option = [
			'parameter'     => $this->config->get('config_mail_parameter'),
			'smtp_hostname' => $this->config->get('config_mail_smtp_hostname'),
			'smtp_username' => $this->config->get('config_mail_smtp_username'),
			'smtp_password' => html_entity_decode($this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8'),
			'smtp_port'     => $this->config->get('config_mail_smtp_port'),
			'smtp_timeout'  => $this->config->get('config_mail_smtp_timeout')
		];

		try {
			$mail = new \Opencart\System\Library\Mail($this->config->get('config_mail_engine'), $mail_option);
			$mail->setTo($email);
			$mail->setFrom($this->config->get('config_email'));
			$mail->setSender($store_name);
			$mail->setSubject(sprintf($this->language->get('mail_text_subject'), $store_name));
			$mail->setHtml($this->load->view('mail/user', $data));
			$mail->send();
		} catch (\Opencart\System\Library\Mail\TransportException $e) {
			// The change must not depend on the mail server
			$this->log->write('Account change mail: ' . $e->getMessage());
		}
	}
}
