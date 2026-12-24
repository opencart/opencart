<?php
namespace Opencart\Install\Controller\Upgrade;
/**
 * Class Upgrade13
 *
 * Adds the withdrawal tables, the store setting and the administrator permission.
 *
 * @package Opencart\Install\Controller\Upgrade
 */
class Upgrade13 extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('upgrade/upgrade');

		$json = [];

		try {
			$this->load->model('upgrade/upgrade');

			if (!$this->model_upgrade_upgrade->hasTable('withdrawal')) {
				$this->db->query("CREATE TABLE `" . DB_PREFIX . "withdrawal` (`withdrawal_id` int(11) NOT NULL AUTO_INCREMENT, `store_id` int(11) NOT NULL DEFAULT '0', `order_id` int(11) NOT NULL, `language_id` int(11) NOT NULL DEFAULT '0', `declaration` text NOT NULL, `customer_notified` tinyint(1) NOT NULL DEFAULT '0', `store_notified` tinyint(1) NOT NULL DEFAULT '0', `date_added` datetime NOT NULL, PRIMARY KEY (`withdrawal_id`), KEY `order_id` (`order_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
			}

			if (!$this->model_upgrade_upgrade->hasTable('withdrawal_product')) {
				$this->db->query("CREATE TABLE `" . DB_PREFIX . "withdrawal_product` (`withdrawal_product_id` int(11) NOT NULL AUTO_INCREMENT, `withdrawal_id` int(11) NOT NULL, `order_product_id` int(11) NOT NULL, `name` varchar(255) NOT NULL, `quantity` int(4) NOT NULL DEFAULT '0', PRIMARY KEY (`withdrawal_product_id`), KEY `withdrawal_id` (`withdrawal_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
			}

			$setting_records = $this->model_upgrade_upgrade->getRecords('setting');
			$has_withdrawal = false;

			foreach ($setting_records as $row) {
				if ($row['key'] == 'config_withdrawal_status' && $row['store_id'] == 0) {
					$has_withdrawal = true;
				}
			}

			if (!$has_withdrawal) {
				$this->model_upgrade_upgrade->addRecord('setting', [
					'store_id'   => 0,
					'code'       => 'config',
					'key'        => 'config_withdrawal_status',
					'value'      => '0',
					'serialized' => 0
				]);
			}

			foreach ($this->model_upgrade_upgrade->getRecords('user_group') as $group) {
				$permission = json_decode((string)$group['permission'], true);

				if (!is_array($permission)) {
					continue;
				}

				$changed = false;

				foreach (['access', 'modify'] as $type) {
					if (empty($permission[$type]) || !is_array($permission[$type])) {
						continue;
					}

					if (in_array('sale/returns', $permission[$type], true) && !in_array('sale/withdrawal', $permission[$type], true)) {
						$permission[$type][] = 'sale/withdrawal';
						$changed = true;
					}
				}

				if ($changed) {
					$this->db->query("UPDATE `" . DB_PREFIX . "user_group` SET `permission` = '" . $this->db->escape((string)json_encode($permission)) . "' WHERE `user_group_id` = '" . (int)$group['user_group_id'] . "'");
				}
			}
		} catch (\Exception $exception) {
			$json['error'] = sprintf($this->language->get('error_exception'), $exception->getCode(), $exception->getMessage(), $exception->getFile(), $exception->getLine());
		}

		if (!$json) {
			$json['success'] = $this->language->get('text_success');

			$url = '';

			if (isset($this->request->get['admin'])) {
				$url .= '&admin=' . $this->request->get['admin'];
			}

			$json['redirect'] = $this->url->link('install/step_4', $url, true);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
