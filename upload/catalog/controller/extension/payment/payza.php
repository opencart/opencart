<?php
class ControllerExtensionPaymentPayza extends Controller {
	public function index() {
		$data['button_confirm'] = $this->language->get('button_confirm');

		$this->load->model('checkout/order');

		if(!isset($this->session->data['order_id'])) {
			return false;
		}

		$order_info = $this->model_checkout_order->getOrder($this->session->data['order_id']);

		$data['action'] = 'https://secure.payza.com/checkout';

		$data['ap_merchant'] = $this->config->get('payment_payza_merchant');
		$data['ap_amount'] = $this->currency->format($order_info['total'], $order_info['currency_code'], $order_info['currency_value'], false);
		$data['ap_currency'] = $order_info['currency_code'];
		$data['ap_purchasetype'] = 'Item';
		$data['ap_itemname'] = $this->config->get('config_name') . ' - #' . $this->session->data['order_id'];
		$data['ap_itemcode'] = $this->session->data['order_id'];
		$data['ap_returnurl'] = $this->url->link('checkout/success');
		$data['ap_cancelurl'] = $this->url->link('checkout/checkout', '', true);

		return $this->load->view('extension/payment/payza', $data);
	}

	public function callback() {
		if ($this->config->get('payment_payza_security') && isset($this->request->post['ap_securitycode']) && hash_equals($this->config->get('payment_payza_security'), (string)$this->request->post['ap_securitycode'])) {
			$this->load->model('checkout/order');

			$order_info = $this->model_checkout_order->getOrder($this->request->post['ap_itemcode']);

			if (!$order_info || $order_info['payment_code'] != 'payza') {
				return;
			}

			$test = isset($this->request->post['ap_test']) && $this->request->post['ap_test'] == '1';

			if ($this->request->post['ap_status'] == 'Success' && !$test && (float)$this->request->post['ap_totalamount'] == $this->currency->format($order_info['total'], $order_info['currency_code'], $order_info['currency_value'], false) && $this->request->post['ap_currency'] == $order_info['currency_code']) {
				$this->model_checkout_order->addOrderHistory($order_info['order_id'], $this->config->get('payment_payza_order_status_id'));
			}
		}
	}
}