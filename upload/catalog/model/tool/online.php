<?php
namespace Opencart\Catalog\Model\Tool;
/**
 * Class Online
 *
 * Can be called using $this->load->model('tool/online');
 *
 * @package Opencart\Catalog\Model\Tool
 */
class Online extends \Opencart\System\Engine\Model {
	/**
	 * Add Online
	 *
	 * The codes and tokens of the links of the store are not stored, the report does not need them.
	 *
	 * @param string $ip
	 * @param int    $customer_id primary key of the customer record
	 * @param string $url
	 * @param string $referer
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('tool/online');
	 *
	 * $this->model_tool_online->addOnline($ip, $customer_id, $url, $referer);
	 */
	public function addOnline(string $ip, int $customer_id, string $url, string $referer): void {
		// The & of a query string arrives here as &amp;
		$pattern = '/((?:^[^?]*\?|&(?:amp;)?)(?:code|token|[^=&#;]*_token)=)[^&#]*/i';

		$url = (string)preg_replace($pattern, '$1', $url);
		$referer = (string)preg_replace($pattern, '$1', $referer);

		$this->db->query("DELETE FROM `" . DB_PREFIX . "customer_online` WHERE `date_added` < '" . $this->db->escape(date('Y-m-d H:i:s', strtotime('-' . (int)$this->config->get('config_customer_online_expire') . ' hour'))) . "'");
		$this->db->query("REPLACE INTO `" . DB_PREFIX . "customer_online` SET `ip` = '" . $this->db->escape($ip) . "', `customer_id` = '" . (int)$customer_id . "', `url` = '" . $this->db->escape($url) . "', `referer` = '" . $this->db->escape($referer) . "', `date_added` = '" . $this->db->escape(date('Y-m-d H:i:s')) . "'");
	}
}
