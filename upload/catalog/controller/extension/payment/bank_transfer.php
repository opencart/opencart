<?php
class ControllerExtensionPaymentBankTransfer extends Controller {
	public function index() {
		$this->load->language('extension/payment/bank_transfer');

		$data['bank'] = nl2br($this->config->get('payment_bank_transfer_bank' . $this->config->get('config_language_id')));

		return $this->load->view('extension/payment/bank_transfer', $data);
	}

	public function confirm() {
		$json = array();
		
		if (isset($this->session->data['payment_method']['code']) && $this->session->data['payment_method']['code'] == 'bank_transfer') {
			$this->load->language('extension/payment/bank_transfer');

			$this->load->model('checkout/order');

			$order_info = $this->model_checkout_order->getOrder(isset($this->session->data['order_id']) ? $this->session->data['order_id'] : 0);

			if (!$order_info) {
				$json['redirect'] = $this->url->link('checkout/failure', '', true);
			} elseif ($order_info['order_status_id']) {
				// The order is confirmed already, for example because the button was pressed twice.
				$json['redirect'] = $this->url->link('checkout/success');
			} elseif ($order_info['payment_code'] != 'bank_transfer') {
				// The order was not placed with this payment method. Go through the last steps again.
				$json['redirect'] = $this->url->link('checkout/checkout', '', true);
			} else {
				$comment  = $this->language->get('text_instruction') . "\n\n";
				$comment .= $this->config->get('payment_bank_transfer_bank' . $this->config->get('config_language_id')) . "\n\n";
				$comment .= $this->language->get('text_payment');

				$this->model_checkout_order->addOrderHistory($order_info['order_id'], $this->config->get('payment_bank_transfer_order_status_id'), $comment, true);

				$json['redirect'] = $this->url->link('checkout/success');
			}
		}
		
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));		
	}
}