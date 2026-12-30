<?php
class ControllerMailAccount extends Controller {
	/**
	 * catalog/model/account/customer/editPassword/after
	 */
	public function password(&$route, &$args, &$output) {
		$this->load->model('account/customer');

		$customer_info = $this->model_account_customer->getCustomerByEmail($args[0]);

		if ($customer_info) {
			$this->send($customer_info['email'], array('password'));
		}
	}

	/**
	 * catalog/model/account/customer/editCustomer/before
	 *
	 * The mail goes to the old address, so it has to be sent before the change.
	 */
	public function email(&$route, &$args) {
		$this->load->model('account/customer');

		$customer_info = $this->model_account_customer->getCustomer($args[0]);

		if ($customer_info && isset($args[1]['email']) && utf8_strtolower($customer_info['email']) != utf8_strtolower($args[1]['email'])) {
			$this->send($customer_info['email'], array('email'));
		}
	}

	private function send($email, $changes) {
		if (!$email || !$changes || !$this->config->get('config_mail_engine')) {
			return;
		}

		// The page that saves the change still needs its own texts, so keep these apart
		$this->load->language('mail/account', 'mail_change');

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
		$data['reset'] = in_array('email', $changes) ? '' : str_replace('&amp;', '&', $this->url->link('account/forgotten', '', true));
		$data['contact'] = str_replace('&amp;', '&', $this->url->link('information/contact', '', true));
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
			$mail->setText($this->load->view('mail/account', $data));
			$mail->send();
		} catch (\Exception $e) {
			// The change must not depend on the mail server
			$this->log->write('Account change mail: ' . $e->getMessage());
		}
	}
}
