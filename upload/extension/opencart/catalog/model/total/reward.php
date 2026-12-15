<?php
namespace Opencart\Catalog\Model\Extension\Opencart\Total;
/**
 * Class Reward
 *
 * Can be called from $this->load->model('extension/opencart/total/reward');
 *
 * @package Opencart\Catalog\Model\Extension\Opencart\Total
 */
class Reward extends \Opencart\System\Engine\Model {
	/**
	 * Get Total
	 *
	 * @param array<int, array<string, mixed>> $totals
	 * @param array<int, float>                $taxes
	 * @param float                            $total
	 *
	 * @return void
	 */
	public function getTotal(array &$totals, array &$taxes, float &$total): void {
		if (isset($this->session->data['reward'])) {
			$this->load->language('extension/opencart/total/reward', 'reward');

			$points = $this->customer->getRewardPoints();

			if ($this->session->data['reward'] <= $points && $this->session->data['reward'] > 0) {
				$discount_total = 0;

				$points_total = 0;

				foreach ($this->cart->getProducts() as $product) {
					if ($product['points']) {
						$points_total += $product['points'];
					}
				}

				$reward = min((int)$this->session->data['reward'], $points_total);

				if ($reward > 0) {
					foreach ($this->cart->getProducts() as $product) {
						$discount = 0;

						if ($product['points'] && $points_total) {
							$discount = $product['total'] * ($reward / $points_total);

							if ($product['tax_class_id']) {
								$tax_rates = $this->tax->getRates($product['total'] - ($product['total'] - $discount), $product['tax_class_id']);

								foreach ($tax_rates as $tax_rate) {
									if ($tax_rate['type'] == 'P') {
										$tax_rate_id = (int)$tax_rate['tax_rate_id'];

										if (!isset($taxes[$tax_rate_id])) {
											$taxes[$tax_rate_id] = 0.0;
										}

										$taxes[$tax_rate_id] -= (float)$tax_rate['amount'];
									}
								}
							}
						}

						$discount_total += $discount;
					}

					$totals[] = [
						'extension'  => 'opencart',
						'code'       => 'reward',
						'title'      => sprintf($this->language->get('reward_text_reward'), -$reward),
						'value'      => -$discount_total,
						'sort_order' => (int)$this->config->get('total_reward_sort_order')
					];

					$total -= $discount_total;
				}
			}
		}
	}

	/**
	 * Confirm
	 *
	 * @param array<string, mixed> $order_info
	 * @param array<string, mixed> $order_total
	 *
	 * @return int
	 */
	public function confirm(array $order_info, array $order_total): int {
		$this->load->language('extension/opencart/total/reward');

		$points = 0.0;

		$start = strpos($order_total['title'], '(');
		$end = strrpos($order_total['title'], ')');

		if ($start !== false && $end !== false) {
			$points = (float)substr($order_total['title'], $start + 1, $end - ($start + 1));
		}

		$points = (int)$points;

		if (!$order_info['customer_id'] || $points >= 0) {
			return (int)$this->config->get('config_fraud_status_id');
		}

		// Reward
		$this->load->model('account/reward');

		// Hold a lock on the customer's reward points from the balance check to the insert, so that concurrent order confirmations can not spend the same points twice
		$lock = DB_PREFIX . 'customer_reward_' . (int)$order_info['customer_id'];

		$query = $this->db->query("SELECT GET_LOCK('" . $this->db->escape($lock) . "', 10) AS `lock`");

		if (empty($query->row['lock'])) {
			return (int)$this->config->get('config_fraud_status_id');
		}

		// The order total title holds the redeemed points as a negative number
		$status = $this->model_account_reward->getRewardTotal($order_info['customer_id']) >= abs($points);

		if ($status) {
			$this->model_account_reward->addReward($order_info['customer_id'], $order_info['order_id'], sprintf($this->language->get('text_order_id'), (int)$order_info['order_id']), $points);
		}

		$this->db->query("DO RELEASE_LOCK('" . $this->db->escape($lock) . "')");

		if (!$status) {
			return (int)$this->config->get('config_fraud_status_id');
		}

		return 0;
	}

	/**
	 * Unconfirm
	 *
	 * @param array<string, mixed> $order_info
	 *
	 * @return void
	 */
	public function unconfirm(array $order_info): void {
		$this->load->model('account/reward');

		$this->model_account_reward->deleteRewardsByOrderId($order_info['order_id']);
	}
}
