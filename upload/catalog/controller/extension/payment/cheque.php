<?php
class ControllerExtensionPaymentCheque extends Controller {
	public function index() {
		$this->load->language('extension/payment/cheque');

		$data['payable'] = $this->config->get('payment_cheque_payable');
		$data['address'] = nl2br($this->config->get('config_address'));

		return $this->load->view('extension/payment/cheque', $data);
	}

	public function confirm() {
		$json = array();
		
		if (isset($this->session->data['payment_method']['code']) && $this->session->data['payment_method']['code'] == 'cheque') {
			$this->load->language('extension/payment/cheque');

			$this->load->model('checkout/order');

			$order_info = $this->model_checkout_order->getOrder(isset($this->session->data['order_id']) ? $this->session->data['order_id'] : 0);

			if (!$order_info) {
				$json['redirect'] = $this->url->link('checkout/failure', '', true);
			} elseif ($order_info['order_status_id']) {
				// The order is confirmed already, for example because the button was pressed twice.
				$json['redirect'] = $this->url->link('checkout/success');
			} elseif ($order_info['payment_code'] != 'cheque') {
				// The order was not placed with this payment method. Go through the last steps again.
				$json['redirect'] = $this->url->link('checkout/checkout', '', true);
			} else {
				$comment  = $this->language->get('text_payable') . "\n";
				$comment .= $this->config->get('payment_cheque_payable') . "\n\n";
				$comment .= $this->language->get('text_address') . "\n";
				$comment .= $this->config->get('config_address') . "\n\n";
				$comment .= $this->language->get('text_payment') . "\n";

				$this->model_checkout_order->addOrderHistory($order_info['order_id'], $this->config->get('payment_cheque_order_status_id'), $comment, true);

				$json['redirect'] = $this->url->link('checkout/success');
			}
		}
		
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}