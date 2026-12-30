<?php
namespace Opencart\Catalog\Controller\Mail;
/**
 * Class Gdpr
 *
 * @package Opencart\Catalog\Controller\Mail
 */
class Gdpr extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * catalog/model/account/gdpr/addGdpr
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 * @param mixed             $output
	 *
	 * @throws \Exception
	 *
	 * @return void
	 */
	public function index(string &$route, array &$args, &$output): void {
		// $args[0] $code
		// $args[1] $email
		// $args[2] $action

		if (isset($args[0])) {
			$code = $args[0];
		} else {
			$code = '';
		}

		if (isset($args[1])) {
			$email = $args[1];
		} else {
			$email = '';
		}

		if (isset($args[2])) {
			$action = $args[2];
		} else {
			$action = '';
		}

		$this->load->language('mail/gdpr');

		$store_name = html_entity_decode($this->config->get('config_name'), ENT_QUOTES, 'UTF-8');

		if ($this->config->get('config_logo')) {
			$data['logo'] = $this->config->get('config_url') . 'image/' . html_entity_decode($this->config->get('config_logo'), ENT_QUOTES, 'UTF-8');
		} else {
			$data['logo'] = '';
		}

		$data['text_request'] = $this->language->get('text_' . $action);

		$data['button_confirm'] = $this->language->get('button_' . $action);

		$data['confirm'] = $this->url->link('information/gdpr.success', 'language=' . $this->config->get('config_language') . '&code=' . $code, true);

		$data['ip'] = oc_get_ip();

		$data['store_name'] = $store_name;
		$data['store_url'] = $this->config->get('config_url');

		if ($this->config->get('config_mail_engine') && $email) {
			$mail_option = [
				'parameter'     => $this->config->get('config_mail_parameter'),
				'smtp_hostname' => $this->config->get('config_mail_smtp_hostname'),
				'smtp_username' => $this->config->get('config_mail_smtp_username'),
				'smtp_password' => html_entity_decode($this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8'),
				'smtp_port'     => $this->config->get('config_mail_smtp_port'),
				'smtp_timeout'  => $this->config->get('config_mail_smtp_timeout')
			];

			$mail = new \Opencart\System\Library\Mail($this->config->get('config_mail_engine'), $mail_option);
			$mail->setTo($email);
			$mail->setFrom($this->config->get('config_email'));
			$mail->setSender($store_name);
			$mail->setSubject(sprintf($this->language->get('text_subject'), $store_name));
			$mail->setHtml($this->load->view('mail/gdpr', $data));
			$mail->send();
		}
	}

	/**
	 * Remove
	 *
	 * catalog/model/account/gdpr/editStatus/after
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 * @param mixed             $output
	 *
	 * @throws \Exception
	 *
	 * @return void
	 */
	public function remove(string &$route, array &$args, &$output): void {
		if (isset($args[0])) {
			$gdpr_id = $args[0];
		} else {
			$gdpr_id = 0;
		}

		if (isset($args[1])) {
			$status = $args[1];
		} else {
			$status = 0;
		}

		// GDPR
		$this->load->model('account/gdpr');

		$gdpr_info = $this->model_account_gdpr->getGdpr($gdpr_id);

		if ($gdpr_info && $gdpr_info['action'] == 'remove' && $status == 3) {
			// Store
			$this->load->model('setting/store');

			$store_info = $this->model_setting_store->getStore($gdpr_info['store_id']);

			if ($store_info) {
				// Setting
				$this->load->model('setting/setting');

				$store_logo = html_entity_decode($this->model_setting_setting->getValue('config_logo', $store_info['store_id']), ENT_QUOTES, 'UTF-8');
				$store_name = html_entity_decode($store_info['name'], ENT_QUOTES, 'UTF-8');
				$store_url = $store_info['url'];
			} else {
				$store_logo = html_entity_decode($this->config->get('config_logo'), ENT_QUOTES, 'UTF-8');
				$store_name = html_entity_decode($this->config->get('config_name'), ENT_QUOTES, 'UTF-8');
				$store_url = HTTP_SERVER;
			}

			// Send the email in the correct language
			$this->load->model('localisation/language');

			$language_info = $this->model_localisation_language->getLanguage($gdpr_info['language_id']);

			if ($language_info) {
				$language_code = $language_info['code'];
			} else {
				$language_code = $this->config->get('config_language');
			}

			// Load the language for any mails using a different country code and prefixing it so that it does not pollute the main data pool.
			$this->load->language('default', 'mail', $language_code);
			$this->load->language('mail/gdpr_delete', 'mail', $language_code);

			// Add language vars to the template folder
			$results = $this->language->all('mail');

			foreach ($results as $key => $value) {
				$data[$key] = $value;
			}

			$subject = sprintf($this->language->get('mail_text_subject'), $store_name);

			// Image
			$this->load->model('tool/image');

			if (is_file(DIR_IMAGE . $store_logo)) {
				$data['logo'] = $store_url . 'image/' . $store_logo;
			} else {
				$data['logo'] = '';
			}

			// Customer
			$this->load->model('account/customer');

			$customer_info = $this->model_account_customer->getCustomerByEmail($gdpr_info['email']);

			if ($customer_info) {
				$data['text_hello'] = sprintf($this->language->get('mail_text_hello'), html_entity_decode($customer_info['firstname'], ENT_QUOTES, 'UTF-8'));
			} else {
				$data['text_hello'] = sprintf($this->language->get('mail_text_hello'), $this->language->get('mail_text_user'));
			}

			$data['store_name'] = $store_name;
			$data['store_url'] = $store_url;
			$data['contact'] = $store_url . 'index.php?route=information/contact';

			if ($this->config->get('config_mail_engine')) {
				$mail_option = [
					'parameter'     => $this->config->get('config_mail_parameter'),
					'smtp_hostname' => $this->config->get('config_mail_smtp_hostname'),
					'smtp_username' => $this->config->get('config_mail_smtp_username'),
					'smtp_password' => html_entity_decode($this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8'),
					'smtp_port'     => $this->config->get('config_mail_smtp_port'),
					'smtp_timeout'  => $this->config->get('config_mail_smtp_timeout')
				];

				$mail = new \Opencart\System\Library\Mail($this->config->get('config_mail_engine'), $mail_option);
				$mail->setTo($gdpr_info['email']);
				$mail->setFrom($this->config->get('config_email'));
				$mail->setSender($store_name);
				$mail->setSubject($subject);
				$mail->setHtml($this->load->view('mail/gdpr_delete', $data));
				$mail->send();
			}
		}
	}

	/**
	 * Alert
	 *
	 * catalog/model/account/gdpr.editStatus/after
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 * @param mixed             $output
	 *
	 * @throws \Exception
	 *
	 * @return void
	 */
	public function alert(string &$route, array &$args, &$output): void {
		if (isset($args[0])) {
			$gdpr_id = $args[0];
		} else {
			$gdpr_id = 0;
		}

		if (isset($args[1])) {
			$status = $args[1];
		} else {
			$status = 0;
		}

		// Send to main admin email if GDPR alert email is enabled
		if ((int)$status === 1 && in_array('gdpr', (array)$this->config->get('config_mail_alert'))) {
			// GDPR
			$this->load->model('account/gdpr');

			$gdpr_info = $this->model_account_gdpr->getGdpr((int)$gdpr_id);

			if ($gdpr_info) {
				$this->load->language('mail/gdpr_alert');

				$store_name = html_entity_decode($this->config->get('config_name'), ENT_QUOTES, 'UTF-8');

				$subject = sprintf($this->language->get('text_subject'), $store_name);

				$data['email'] = $gdpr_info['email'];
				$data['action'] = $this->language->get('text_' . $gdpr_info['action']);

				if (isset($gdpr_info['date_added'])) {
					$data['date_added'] = $gdpr_info['date_added'];
				} else {
					$data['date_added'] = '';
				}

				$data['store'] = $store_name;
				$data['store_url'] = $this->config->get('config_url');

				if ($this->config->get('config_mail_engine')) {
					$mail_option = [
						'parameter'     => $this->config->get('config_mail_parameter'),
						'smtp_hostname' => $this->config->get('config_mail_smtp_hostname'),
						'smtp_username' => $this->config->get('config_mail_smtp_username'),
						'smtp_password' => html_entity_decode($this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8'),
						'smtp_port'     => $this->config->get('config_mail_smtp_port'),
						'smtp_timeout'  => $this->config->get('config_mail_smtp_timeout')
					];

					$mail = new \Opencart\System\Library\Mail($this->config->get('config_mail_engine'), $mail_option);
					$mail->setTo($this->config->get('config_email'));
					$mail->setFrom($this->config->get('config_email'));
					$mail->setSender($store_name);
					$mail->setSubject($subject);
					$mail->setHtml($this->load->view('mail/gdpr_alert', $data));
					$mail->send();

					// Send to additional alert emails if GDPR alert email is enabled
					$emails = explode(',', (string)$this->config->get('config_mail_alert_email'));

					foreach ($emails as $email) {
						$email = trim($email);

						if (oc_strlen($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
							$mail->setTo($email);
							$mail->send();
						}
					}
				}
			}
		}
	}

	/**
	 * Notify the requester that a scheduled cron run carried out or finished a removal.
	 *
	 * @param int  $gdpr_id
	 * @param int  $status
	 * @param bool $first
	 */
	public function cronNotice(int $gdpr_id, int $status, bool $first): void {
		$this->load->model('account/gdpr');
		$gdpr_info = $this->model_account_gdpr->getGdpr($gdpr_id);

		if (!$gdpr_info || $gdpr_info['action'] !== 'remove' || (string)$gdpr_info['email'] === '' || !$this->config->get('config_mail_engine')) {
			return;
		}

		$this->load->model('setting/store');
		$store_info = $this->model_setting_store->getStore($gdpr_info['store_id']);

		if ($store_info) {
			$this->load->model('setting/setting');
			$store_logo = html_entity_decode($this->model_setting_setting->getValue('config_logo', $store_info['store_id']), ENT_QUOTES, 'UTF-8');
			$store_name = html_entity_decode($store_info['name'], ENT_QUOTES, 'UTF-8');
			$store_url = $store_info['url'];
		} else {
			$store_logo = html_entity_decode((string)$this->config->get('config_logo'), ENT_QUOTES, 'UTF-8');
			$store_name = html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8');
			$store_url = HTTP_SERVER;
		}

		$this->load->model('localisation/language');
		$language_info = $this->model_localisation_language->getLanguage($gdpr_info['language_id']);
		$language_code = $language_info ? (string)$language_info['code'] : (string)$this->config->get('config_language');

		$this->load->language('default', 'mail', $language_code);
		$this->load->language('mail/gdpr_delete', 'mail', $language_code);

		$data = [];
		foreach ($this->language->all('mail') as $key => $value) {
			$data[$key] = $value;
		}

		$svc = new \Opencart\System\Library\Gdpr($this->db, $this->config);
		$cfg = $svc->getRetentionConfig((int)$gdpr_info['store_id']);

		$text = $this->language->get('mail_text_deleted_notice');
		if ($status !== 3) {
			$text .= ' ' . sprintf($this->language->get('mail_text_retained_fiscal'), (int)$cfg['fiscal_value'], \Opencart\System\Library\Gdpr::formatUnit($cfg['fiscal_unit'], $language_code));
			if ((int)$cfg['warranty_value'] > 0) {
				$text .= ' ' . sprintf($this->language->get('mail_text_retained_warranty'), (int)$cfg['warranty_value'], \Opencart\System\Library\Gdpr::formatUnit($cfg['warranty_unit'], $language_code));
			}
			$text .= ' ' . $this->language->get('mail_text_retained_reregister');
		} elseif ($first) {
			$text .= ' ' . $this->language->get('mail_text_retained_none');
		} else {
			$text = $this->language->get('mail_text_retention_ended');
		}
		$data['text_delete'] = $text;

		$data['logo'] = ($store_logo && is_file(DIR_IMAGE . $store_logo)) ? $store_url . 'image/' . $store_logo : '';
		// Generic greeting: the same email may already belong to a newly registered account.
		$data['text_hello'] = sprintf($this->language->get('mail_text_hello'), $this->language->get('mail_text_user'));
		$data['store_name'] = $store_name;
		$data['store_url'] = $store_url;
		$data['contact'] = $store_url . 'index.php?route=information/contact&language=' . $language_code;

		$mail = new \Opencart\System\Library\Mail($this->config->get('config_mail_engine'), [
			'parameter'     => $this->config->get('config_mail_parameter'),
			'smtp_hostname' => $this->config->get('config_mail_smtp_hostname'),
			'smtp_username' => $this->config->get('config_mail_smtp_username'),
			'smtp_password' => html_entity_decode((string)$this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8'),
			'smtp_port'     => $this->config->get('config_mail_smtp_port'),
			'smtp_timeout'  => $this->config->get('config_mail_smtp_timeout')
		]);
		$mail->setTo($gdpr_info['email']);
		$mail->setFrom($this->config->get('config_email'));
		$mail->setSender($store_name);
		$mail->setSubject(sprintf($this->language->get('mail_text_subject'), $store_name));
		$mail->setHtml($this->load->view('mail/gdpr_delete', $data));
		$mail->send();
	}
}
