<?php
class ControllerMailUser extends Controller {
	/**
	 * admin/model/user/user/editPassword/after
	 */
	public function password(&$route, &$args, &$output) {
		$this->load->model('user/user');

		$user_info = $this->model_user_user->getUser($args[0]);

		if ($user_info) {
			$this->send($user_info['email'], array('password'));
		}
	}

	/**
	 * admin/model/user/user/editUser/before
	 *
	 * The mail goes to the old address, so it has to be sent before the change.
	 */
	public function edit(&$route, &$args) {
		$this->load->model('user/user');

		$user_info = $this->model_user_user->getUser($args[0]);

		if ($user_info) {
			$changes = array();

			if (!empty($args[1]['password'])) {
				$changes[] = 'password';
			}

			if (isset($args[1]['email']) && utf8_strtolower($user_info['email']) != utf8_strtolower($args[1]['email'])) {
				$changes[] = 'email';
			}

			$this->send($user_info['email'], $changes);
		}
	}

	private function send($email, $changes) {
		if (!$email || !$changes || !$this->config->get('config_mail_engine')) {
			return;
		}

		// The page that saves the change still needs its own texts, so keep these apart
		$this->load->language('mail/user', 'mail_change');

		$language = $this->language->get('mail_change');

		$store_name = html_entity_decode($this->config->get('config_name'), ENT_QUOTES, 'UTF-8');

		$data['text_greeting'] = sprintf($language->get('text_greeting'), $store_name);
		$data['text_ip'] = $language->get('text_ip');
		$data['text_warning'] = $language->get('text_warning');
		$data['text_reset'] = $language->get('text_reset');
		$data['text_contact'] = $language->get('text_contact');

		$data['changes'] = array();

		foreach ($changes as $change) {
			$data['changes'][] = $language->get('text_' . $change);
		}

		// A reset link would go to the new address
		$data['reset'] = in_array('email', $changes) ? '' : str_replace('&amp;', '&', $this->url->link('common/forgotten', '', true));
		$data['ip'] = $this->request->server['REMOTE_ADDR'];

		try {
			$mail = new Mail($this->config->get('config_mail_engine'));
			$mail->parameter = $this->config->get('config_mail_parameter');
			$mail->smtp_hostname = $this->config->get('config_mail_smtp_hostname');
			$mail->smtp_username = $this->config->get('config_mail_smtp_username');
			$mail->smtp_password = html_entity_decode($this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8');
			$mail->smtp_port = $this->config->get('config_mail_smtp_port');
			$mail->smtp_timeout = $this->config->get('config_mail_smtp_timeout');

			$mail->setTo($email);
			$mail->setFrom($this->config->get('config_email'));
			$mail->setSender($store_name);
			$mail->setSubject(sprintf($language->get('text_subject'), $store_name));
			$mail->setText($this->load->view('mail/user', $data));
			$mail->send();
		} catch (\Exception $e) {
			// The change must not depend on the mail server
			$this->log->write('Account change mail: ' . $e->getMessage());
		}
	}
}
