<?php
class ControllerExtensionPaymentSkrill extends Controller {
	public function index() {
		$this->load->model('checkout/order');

		$this->load->language('extension/payment/skrill');

		if(!isset($this->session->data['order_id'])) {
			return false;
		}

		$data['button_confirm'] = $this->language->get('button_confirm');

		$data['action'] = 'https://www.moneybookers.com/app/payment.pl?p=OpenCart';

		$data['pay_to_email'] = $this->config->get('payment_skrill_email');
		$data['platform'] = '31974336';
		$data['description'] = $this->config->get('config_name');
		$data['transaction_id'] = $this->session->data['order_id'];
		$data['return_url'] = $this->url->link('checkout/success');
		$data['cancel_url'] = $this->url->link('checkout/checkout', '', true);
		$data['status_url'] = $this->url->link('extension/payment/skrill/callback');
		$data['language'] = $this->session->data['language'];
		$data['logo'] = $this->config->get('config_url') . 'image/' . $this->config->get('config_logo');

		$order_info = $this->model_checkout_order->getOrder($this->session->data['order_id']);

		$data['pay_from_email'] = $order_info['email'];
		$data['firstname'] = $order_info['payment_firstname'];
		$data['lastname'] = $order_info['payment_lastname'];
		$data['address'] = $order_info['payment_address_1'];
		$data['address2'] = $order_info['payment_address_2'];
		$data['phone_number'] = $order_info['telephone'];
		$data['postal_code'] = $order_info['payment_postcode'];
		$data['city'] = $order_info['payment_city'];
		$data['state'] = $order_info['payment_zone'];
		$data['country'] = $order_info['payment_iso_code_3'];
		$data['amount'] = $this->currency->format($order_info['total'], $order_info['currency_code'], $order_info['currency_value'], false);
		$data['currency'] = $order_info['currency_code'];

		$products = '';

		foreach ($this->cart->getProducts() as $product) {
			$products .= $product['quantity'] . ' x ' . $product['name'] . ', ';
		}

		$data['detail1_text'] = $products;

		$data['order_id'] = $this->session->data['order_id'];

		return $this->load->view('extension/payment/skrill', $data);
	}

	public function callback() {
		// The number of the order in the signed part of the message
		if (isset($this->request->post['transaction_id'])) {
			$order_id = $this->request->post['transaction_id'];
		} else {
			$order_id = 0;
		}

		$this->load->model('checkout/order');

		$order_info = $this->model_checkout_order->getOrder($order_id);

		if ($order_info && $order_info['payment_code'] == 'skrill' && $this->config->get('payment_skrill_email')) {
			$verified = false;
			$other_currency = false;

			// md5sig validation
			if ($this->config->get('payment_skrill_secret')) {
				$hash  = $this->request->post['merchant_id'];
				$hash .= $this->request->post['transaction_id'];
				$hash .= strtoupper(md5(html_entity_decode($this->config->get('payment_skrill_secret'), ENT_QUOTES, 'UTF-8')));
				$hash .= $this->request->post['mb_amount'];
				$hash .= $this->request->post['mb_currency'];
				$hash .= $this->request->post['status'];

				$md5hash = strtoupper(md5($hash));
				$md5sig = $this->request->post['md5sig'];

				if (hash_equals((string)$md5hash, (string)$md5sig) && strtolower((string)$this->request->post['pay_to_email']) == strtolower($this->config->get('payment_skrill_email'))) {
					// Only the amount in the currency of the Skrill account is signed, so nothing else can be compared with the order
					if ($this->request->post['mb_currency'] == $order_info['currency_code']) {
						$verified = (float)$this->request->post['mb_amount'] == $this->currency->format($order_info['total'], $order_info['currency_code'], $order_info['currency_value'], false);
					} else {
						$other_currency = $this->request->post['status'] == '2' && preg_match('/^[A-Z]{3}$/D', (string)$this->request->post['mb_currency']);
					}
				}
			}

			if ($verified) {
				switch($this->request->post['status']) {
					case '2':
						$this->model_checkout_order->addOrderHistory($order_id, $this->config->get('payment_skrill_order_status_id'), '', true);
						break;
					case '0':
						$this->model_checkout_order->addOrderHistory($order_id, $this->config->get('payment_skrill_pending_status_id'), '', true);
						break;
					case '-1':
						$this->model_checkout_order->addOrderHistory($order_id, $this->config->get('payment_skrill_canceled_status_id'), '', true);
						break;
					case '-2':
						$this->model_checkout_order->addOrderHistory($order_id, $this->config->get('payment_skrill_failed_status_id'), '', true);
						break;
					case '-3':
						$this->model_checkout_order->addOrderHistory($order_id, $this->config->get('payment_skrill_chargeback_status_id'), '', true);
						break;
				}
			} elseif ($other_currency) {
				if (!$order_info['order_status_id']) {
					$this->model_checkout_order->addOrderHistory($order_id, $this->config->get('config_order_status_id'), 'The payment could not be verified, because the Skrill account has another currency than the order. Check the payment in your Skrill account.');
				}
			} elseif ($this->config->get('payment_skrill_secret')) {
				$this->log->write('Skrill: the signature, the account, the amount or the currency of a message does not match order ' . $order_info['order_id'] . '. Verify Manually. Current order state: ' . $order_info['order_status_id']);
			} elseif (!isset($this->request->post['status']) || $this->request->post['status'] != '2') {
				$this->log->write('Skrill: a message for order ' . $order_info['order_id'] . ' does not report a completed payment and cannot be verified, because no secret word is set. Current order state: ' . $order_info['order_status_id']);
			} elseif (!$order_info['order_status_id']) {
				$this->model_checkout_order->addOrderHistory($order_id, $this->config->get('config_order_status_id'), 'The payment could not be verified, because no secret word is set for Skrill. Check the payment in your Skrill account.');
			}
		}
	}
}