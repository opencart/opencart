<?php
// Nochex via form will work for both simple "Seller" account and "Merchant" account holders
// Nochex via APC maybe only avaiable to "Merchant" account holders only - site docs a bit vague on this point
class ControllerExtensionPaymentNochex extends Controller {
	public function index() {
		$this->load->language('extension/payment/nochex');

		$this->load->model('checkout/order');

		if(!isset($this->session->data['order_id'])) {
			return false;
		}

		$order_info = $this->model_checkout_order->getOrder($this->session->data['order_id']);

		$data['action'] = 'https://secure.nochex.com/';

		// Nochex minimum requirements
		// The merchant ID is usually your Nochex registered email address but can be altered for "Merchant" accounts see below
		if ($this->config->get('payment_nochex_email') != $this->config->get('payment_nochex_merchant')) {
			// This MUST be changed on your Nochex account!!!!
			$data['merchant_id'] = $this->config->get('payment_nochex_merchant');
		} else {
			$data['merchant_id'] = $this->config->get('payment_nochex_email');
		}

		$data['amount'] = $this->currency->format($order_info['total'], 'GBP', false, false);
		$data['order_id'] = $this->session->data['order_id'];
		$data['description'] = $this->config->get('config_name');

		$data['billing_fullname'] = $order_info['payment_firstname'] . ' ' . $order_info['payment_lastname'];

		if ($order_info['payment_address_2']) {
			$data['billing_address']  = $order_info['payment_address_1'] . "\r\n" . $order_info['payment_address_2'] . "\r\n" . $order_info['payment_city'] . "\r\n" . $order_info['payment_zone'] . "\r\n";
		} else {
			$data['billing_address']  = $order_info['payment_address_1'] . "\r\n" . $order_info['payment_city'] . "\r\n" . $order_info['payment_zone'] . "\r\n";
		}

		$data['billing_postcode'] = $order_info['payment_postcode'];

		if ($this->cart->hasShipping()) {
			$data['delivery_fullname'] = $order_info['shipping_firstname'] . ' ' . $order_info['shipping_lastname'];

			if ($order_info['shipping_address_2']) {
				$data['delivery_address'] = $order_info['shipping_address_1'] . "\r\n" . $order_info['shipping_address_2'] . "\r\n" . $order_info['shipping_city'] . "\r\n" . $order_info['shipping_zone'] . "\r\n";
			} else {
				$data['delivery_address'] = $order_info['shipping_address_1'] . "\r\n" . $order_info['shipping_city'] . "\r\n" . $order_info['shipping_zone'] . "\r\n";
			}

			$data['delivery_postcode'] = $order_info['shipping_postcode'];
		} else {
			$data['delivery_fullname'] = $order_info['payment_firstname'] . ' ' . $order_info['payment_lastname'];

			if ($order_info['payment_address_2']) {
				$data['delivery_address'] = $order_info['payment_address_1'] . "\r\n" . $order_info['payment_address_2'] . "\r\n" . $order_info['payment_city'] . "\r\n" . $order_info['payment_zone'] . "\r\n";
			} else {
				$data['delivery_address'] = $order_info['shipping_address_1'] . "\r\n" . $order_info['payment_city'] . "\r\n" . $order_info['payment_zone'] . "\r\n";
			}

			$data['delivery_postcode'] = $order_info['payment_postcode'];
		}

		$data['email_address'] = $order_info['email'];
		$data['customer_phone_number']= $order_info['telephone'];
		$data['test'] = $this->config->get('payment_nochex_test');
		$data['success_url'] = $this->url->link('checkout/success', '', true);
		$data['cancel_url'] = $this->url->link('checkout/payment', '', true);
		$data['declined_url'] = $this->url->link('extension/payment/nochex/callback', 'method=decline', true);
		$data['callback_url'] = $this->url->link('extension/payment/nochex/callback', 'order=' . $this->session->data['order_id'], true);

		return $this->load->view('extension/payment/nochex', $data);
	}

	public function callback() {
		$this->load->language('extension/payment/nochex');

		if (isset($this->request->get['method']) && $this->request->get['method'] == 'decline') {
			$this->session->data['error'] = $this->language->get('error_declined');

			$this->response->redirect($this->url->link('checkout/cart'));
		}

		// The same values are sent back to Nochex and compared with the order, so they are used as they came
		$message = $_POST;

		if (isset($message['order_id'])) {
			$order_id = (int)$message['order_id'];
		} else {
			$order_id = 0;
		}

		$this->load->model('checkout/order');

		$order_info = $this->model_checkout_order->getOrder($order_id);

		if (!$order_info || $order_info['payment_code'] != 'nochex' || !$this->config->get('payment_nochex_email')) {
			$this->session->data['error'] = $this->language->get('error_no_order');

			$this->response->redirect($this->url->link('checkout/cart'));
		}

		// Fraud Verification Step. Nochex compares the message with the one that it has sent.
		$curl = curl_init('https://www.nochex.com/nochex.dll/apc/apc');

		curl_setopt($curl, CURLOPT_POST, true);
		curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($message, '', '&'));
		curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($curl, CURLOPT_HEADER, false);
		curl_setopt($curl, CURLOPT_TIMEOUT, 30);
		curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);

		$response = curl_exec($curl);

		if (version_compare(phpversion(), '8.0.', '>=')) {
			unset($curl);
		} else {
			curl_close($curl);
		}

		// AUTHORISED confirms the message. The account, the amount and the test state are compared here. The APC sends the account
		// in to_email and the amount of the buyer in amount, the Callback sends them in merchant_id and gross_amount.
		if (isset($message['to_email']) && !isset($message['merchant_id'])) {
			$account = strtolower((string)$message['to_email']);
			$amount = isset($message['amount']) ? $message['amount'] : 0;
			$test = isset($message['status']) && strtolower((string)$message['status']) == 'test';
		} elseif (isset($message['merchant_id']) && !isset($message['to_email'])) {
			$account = strtolower((string)$message['merchant_id']);
			$amount = isset($message['gross_amount']) ? $message['gross_amount'] : (isset($message['amount']) ? $message['amount'] : 0);
			$test = isset($message['transaction_status']) && $message['transaction_status'] == '100';
		} else {
			$account = '';
			$amount = 0;
			$test = false;
		}

		$total = $this->currency->format($order_info['total'], 'GBP', $order_info['currency_code'] == 'GBP' ? $order_info['currency_value'] : false, false);

		if ($this->config->get('payment_nochex_test')) {
			// The form for test payments has a fixed account
			$verified = $account && (float)$amount == $total;
		} else {
			$accounts = array(
				strtolower(html_entity_decode($this->config->get('payment_nochex_email'), ENT_QUOTES, 'UTF-8')),
				strtolower(html_entity_decode($this->config->get('payment_nochex_merchant'), ENT_QUOTES, 'UTF-8'))
			);

			$verified = !$test && $account && in_array($account, $accounts, true) && (float)$amount == $total;
		}

		if (strcmp($response, 'AUTHORISED') == 0 && $verified) {
			$this->model_checkout_order->addOrderHistory($order_id, $this->config->get('payment_nochex_order_status_id'));
		} elseif (!$order_info['order_status_id']) {
			$this->model_checkout_order->addOrderHistory($order_id, $this->config->get('config_order_status_id'), 'Auto-Verification step failed. Manually check the transaction.');
		}

		// Since it returned, the customer should see success.
		// It's up to the store owner to manually verify payment.
		$this->response->redirect($this->url->link('checkout/success', '', true));
	}
}