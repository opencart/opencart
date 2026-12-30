<?php
namespace Opencart\Catalog\Controller\Mail;
/**
 * Class Account
 *
 * Tells customers about a change of their password or email
 *
 * @package Opencart\Catalog\Controller\Mail
 */
class Account extends \Opencart\System\Engine\Controller {
	/**
	 * Password
	 *
	 * catalog/model/account/customer.editPassword/after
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
		$this->load->model('account/customer');

		$customer_info = $this->model_account_customer->getCustomerByEmail((string)($args[0] ?? ''));

		if ($customer_info) {
			$this->send($customer_info['email'], ['password']);
		}
	}

	/**
	 * Email
	 *
	 * catalog/model/account/customer.editCustomer/before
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
	public function email(string &$route, array &$args): void {
		$this->load->model('account/customer');

		$customer_info = $this->model_account_customer->getCustomer((int)($args[0] ?? 0));

		if ($customer_info && isset($args[1]['email']) && oc_strtolower($customer_info['email']) != oc_strtolower($args[1]['email'])) {
			$this->send($customer_info['email'], ['email']);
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
		$this->load->language('mail/account', 'mail');

		$store_name = html_entity_decode($this->config->get('config_name'), ENT_QUOTES, 'UTF-8');

		$data = $this->language->all('mail');

		$data['text_greeting'] = sprintf($this->language->get('mail_text_greeting'), $store_name);

		$data['changes'] = [];

		foreach ($changes as $change) {
			$data['changes'][] = $this->language->get('mail_text_' . $change);
		}

		// A reset link would go to the new address
		$data['reset'] = in_array('email', $changes) ? '' : $this->url->link('account/forgotten', 'language=' . $this->config->get('config_language'), true);
		$data['contact'] = $this->url->link('information/contact', 'language=' . $this->config->get('config_language'), true);
		$data['ip'] = oc_get_ip();
		$data['store'] = $store_name;
		$data['store_url'] = $this->config->get('config_url');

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
			$mail->setHtml($this->load->view('mail/account', $data));
			$mail->send();
		} catch (\Opencart\System\Library\Mail\TransportException $e) {
			// The change must not depend on the mail server
			$this->log->write('Account change mail: ' . $e->getMessage());
		}
	}
}
