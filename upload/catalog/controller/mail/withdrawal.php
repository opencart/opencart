<?php
namespace Opencart\Catalog\Controller\Mail;
/**
 * Class Withdrawal
 *
 * Sends the acknowledgement of a withdrawal declaration. This is not an order
 * status mail and it does not refund the order.
 *
 * @package Opencart\Catalog\Controller\Mail
 */
class Withdrawal extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @param array<string, mixed> $args
	 *
	 * @return array<string, int>
	 */
	public function index(array $args = []): array {
		$this->load->language('information/withdrawal');

		$declaration = (string)($args['declaration'] ?? '');
		$email = (string)($args['email'] ?? '');

		if ($declaration === '') {
			return ['customer' => 0, 'store' => 0];
		}

		$store_name = html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8');
		$subject = sprintf($this->language->get('text_subject'), $store_name);

		$data['declaration'] = nl2br($declaration);
		$data['text_mail_note'] = $this->language->get('text_mail_note');
		$data['store'] = $store_name;
		$data['store_url'] = (string)$this->config->get('config_url');

		$html = $this->load->view('mail/withdrawal', $data);

		return [
			'customer' => $this->send($email, $store_name, $subject, $html) ? 1 : 0,
			'store'    => $this->send((string)$this->config->get('config_email'), $store_name, $subject, $html) ? 1 : 0
		];
	}

	/**
	 * @param string $to
	 * @param string $sender
	 * @param string $subject
	 * @param string $html
	 *
	 * @return bool
	 */
	private function send(string $to, string $sender, string $subject, string $html): bool {
		if (!$this->config->get('config_mail_engine') || !oc_validate_email($to)) {
			return false;
		}

		try {
			$mail_option = [
				'parameter'     => $this->config->get('config_mail_parameter'),
				'smtp_hostname' => $this->config->get('config_mail_smtp_hostname'),
				'smtp_username' => $this->config->get('config_mail_smtp_username'),
				'smtp_password' => html_entity_decode((string)$this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8'),
				'smtp_port'     => $this->config->get('config_mail_smtp_port'),
				'smtp_timeout'  => $this->config->get('config_mail_smtp_timeout')
			];

			$mail = new \Opencart\System\Library\Mail($this->config->get('config_mail_engine'), $mail_option);
			$mail->setTo($to);
			$mail->setFrom($this->config->get('config_email'));
			$mail->setSender($sender);
			$mail->setSubject($subject);
			$mail->setHtml($html);
			$mail->send();
		} catch (\Exception $exception) {
			$this->log->write($exception->getMessage());

			return false;
		}

		return true;
	}
}
