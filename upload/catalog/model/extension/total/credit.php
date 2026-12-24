<?php
class ModelExtensionTotalCredit extends Model {
	public function getTotal($total) {
		$this->load->language('extension/total/credit');

		$balance = $this->customer->getBalance();

		if ((float)$balance) {
			$credit = min($balance, $total['total']);

			if ((float)$credit > 0) {
				$total['totals'][] = array(
					'code'       => 'credit',
					'title'      => $this->language->get('text_credit'),
					'value'      => -$credit,
					'sort_order' => $this->config->get('total_credit_sort_order')
				);

				$total['total'] -= $credit;
			}
		}
	}

	public function confirm($order_info, $order_total) {
		$this->load->language('extension/total/credit');

		if ($order_info['customer_id']) {
			$this->load->model('account/customer');

			// Two orders that are confirmed at the same time must not spend the same credit.
			$lock = DB_PREFIX . 'customer_transaction_' . (int)$order_info['customer_id'];

			$query = $this->db->query("SELECT GET_LOCK('" . $this->db->escape($lock) . "', 10) AS locked");

			$status = $query->row['locked'] && round($this->model_account_customer->getTransactionTotal($order_info['customer_id']) + $order_total['value'], 4) >= 0;

			$fraud_status_id = $this->config->get('config_fraud_status_id');

			// Without a fraud status, or with one that counts as accepted, the order goes on, so the amount is taken in any case.
			if ($status || !$fraud_status_id || in_array($fraud_status_id, array_merge($this->config->get('config_processing_status'), $this->config->get('config_complete_status')))) {
				$this->db->query("INSERT INTO " . DB_PREFIX . "customer_transaction SET customer_id = '" . (int)$order_info['customer_id'] . "', order_id = '" . (int)$order_info['order_id'] . "', description = '" . $this->db->escape(sprintf($this->language->get('text_order_id'), (int)$order_info['order_id'])) . "', amount = '" . (float)$order_total['value'] . "', date_added = NOW()");
			}

			$this->db->query("SELECT RELEASE_LOCK('" . $this->db->escape($lock) . "')");

			if (!$status) {
				return $fraud_status_id;
			}
		}
	}

	public function unconfirm($order_id) {
		$this->db->query("DELETE FROM " . DB_PREFIX . "customer_transaction WHERE order_id = '" . (int)$order_id . "'");
	}
}
