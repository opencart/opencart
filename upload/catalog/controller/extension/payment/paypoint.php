<?php
class ControllerExtensionPaymentPaypoint extends Controller {
	public function index() {
		$data['button_confirm'] = $this->language->get('button_confirm');

		$this->load->model('checkout/order');

		if(!isset($this->session->data['order_id'])) {
			return false;
		}

		$order_info = $this->model_checkout_order->getOrder($this->session->data['order_id']);

		$data['merchant'] = $this->config->get('payment_paypoint_merchant');
		$data['trans_id'] = $this->session->data['order_id'];
		$data['amount'] = $this->currency->format($order_info['total'], $order_info['currency_code'], $order_info['currency_value'], false);

		if ($this->config->get('payment_paypoint_password')) {
			$data['digest'] = md5($this->session->data['order_id'] . $this->currency->format($order_info['total'], $order_info['currency_code'], $order_info['currency_value'], false) . $this->config->get('payment_paypoint_password'));
		} else {
			$data['digest'] = '';
		}

		$data['bill_name'] = $order_info['payment_firstname'] . ' ' . $order_info['payment_lastname'];
		$data['bill_addr_1'] = $order_info['payment_address_1'];
		$data['bill_addr_2'] = $order_info['payment_address_2'];
		$data['bill_city'] = $order_info['payment_city'];
		$data['bill_state'] = $order_info['payment_zone'];
		$data['bill_post_code'] = $order_info['payment_postcode'];
		$data['bill_country'] = $order_info['payment_country'];
		$data['bill_tel'] = $order_info['telephone'];
		$data['bill_email'] = $order_info['email'];

		if ($this->cart->hasShipping()) {
			$data['ship_name'] = $order_info['shipping_firstname'] . ' ' . $order_info['shipping_lastname'];
			$data['ship_addr_1'] = $order_info['shipping_address_1'];
			$data['ship_addr_2'] = $order_info['shipping_address_2'];
			$data['ship_city'] = $order_info['shipping_city'];
			$data['ship_state'] = $order_info['shipping_zone'];
			$data['ship_post_code'] = $order_info['shipping_postcode'];
			$data['ship_country'] = $order_info['shipping_country'];
		} else {
			$data['ship_name'] = '';
			$data['ship_addr_1'] = '';
			$data['ship_addr_2'] = '';
			$data['ship_city'] = '';
			$data['ship_state'] = '';
			$data['ship_post_code'] = '';
			$data['ship_country'] = '';
		}

		$data['currency'] = $this->session->data['currency'];
		$data['callback'] = $this->url->link('extension/payment/paypoint/callback', '', true);

		switch ($this->config->get('payment_paypoint_test')) {
			case 'live':
				$status = 'live';
				break;
			case 'successful':
			default:
				$status = 'true';
				break;
			case 'fail':
				$status = 'false';
				break;
		}

		$data['options'] = 'test_status=' . $status . ',dups=false,cb_post=false';

		return $this->load->view('extension/payment/paypoint', $data);
	}

	public function callback() {
		if (isset($this->request->get['trans_id'])) {
			$order_id = $this->request->get['trans_id'];
		} else {
			$order_id = 0;
		}

		$this->load->model('checkout/order');

		$order_info = $this->model_checkout_order->getOrder($order_id);

		$uri = htmlspecialchars_decode($this->request->server['REQUEST_URI'], ENT_COMPAT);

		// Validate the request is from PayPoint. The hash is made from the address without the hash, which is in the address once.
		if ($this->config->get('payment_paypoint_password') && !empty($this->request->get['hash']) && substr_count($uri, 'hash=' . $this->request->get['hash']) == 1) {
			$status = hash_equals(md5(str_replace('hash=' . $this->request->get['hash'], '', $uri) . $this->config->get('payment_paypoint_password')), (string)$this->request->get['hash']);
		} else {
			$status = false;
		}

		if ($order_info && $order_info['payment_code'] == 'paypoint' && $this->config->get('payment_paypoint_merchant')) {
			// PayPoint sends the currency only if it is not GBP
			$currency = isset($this->request->get['currency']) ? $this->request->get['currency'] : 'GBP';

			if (!isset($this->request->get['amount']) || (float)$this->request->get['amount'] != $this->currency->format($order_info['total'], $order_info['currency_code'], $order_info['currency_value'], false) || $currency != $order_info['currency_code']) {
				$status = false;
			}

			if ($this->config->get('payment_paypoint_test') == 'live' && isset($this->request->get['test_status']) && in_array($this->request->get['test_status'], array('true', 'false'))) {
				$status = false;
			}

			$this->load->language('extension/payment/paypoint');

			$data['title'] = sprintf($this->language->get('heading_title'), $this->config->get('config_name'));

			if (!$this->request->server['HTTPS']) {
				$data['base'] = HTTP_SERVER;
			} else {
				$data['base'] = HTTPS_SERVER;
			}

			$data['language'] = $this->language->get('code');
			$data['direction'] = $this->language->get('direction');

			$data['heading_title'] = sprintf($this->language->get('heading_title'), $this->config->get('config_name'));

			$data['text_success_wait'] = sprintf($this->language->get('text_success_wait'), $this->url->link('checkout/success'));
			$data['text_failure_wait'] = sprintf($this->language->get('text_failure_wait'), $this->url->link('checkout/cart'));

			if (isset($this->request->get['code']) && $this->request->get['code'] == 'A' && ($status || !$this->config->get('payment_paypoint_password'))) {
				$message = '';

				if (isset($this->request->get['code'])) {
					$message .= 'code: ' . $this->request->get['code'] . "\n";
				}

				if (isset($this->request->get['auth_code'])) {
					$message .= 'auth_code: ' . $this->request->get['auth_code'] . "\n";
				}

				if (isset($this->request->get['ip'])) {
					$message .= 'ip: ' . $this->request->get['ip'] . "\n";
				}

				if (isset($this->request->get['cv2avs'])) {
					$message .= 'cv2avs: ' . $this->request->get['cv2avs'] . "\n";
				}

				if (isset($this->request->get['valid'])) {
					$message .= 'valid: ' . $this->request->get['valid'] . "\n";
				}

				$this->load->model('checkout/order');

				// The customer can open this address again, for example after a refund. The payment only counts once.
				if ($order_info['order_status_id']) {
					$this->log->write('PayPoint: the message about the payment of order ' . $order_info['order_id'] . ' was sent again. The order keeps its state.');
				} elseif ($status) {
					$this->model_checkout_order->addOrderHistory($order_id, $this->config->get('payment_paypoint_order_status_id'), $message, false);
				} else {
					$this->model_checkout_order->addOrderHistory($order_id, $this->config->get('config_order_status_id'), 'The payment could not be verified, because no digest key is set for PayPoint. Check the payment in your PayPoint account.');
				}

				$data['continue'] = $this->url->link('checkout/success');

				$data['column_left'] = $this->load->controller('common/column_left');
				$data['column_right'] = $this->load->controller('common/column_right');
				$data['content_top'] = $this->load->controller('common/content_top');
				$data['content_bottom'] = $this->load->controller('common/content_bottom');
				$data['footer'] = $this->load->controller('common/footer');
				$data['header'] = $this->load->controller('common/header');

				$this->response->setOutput($this->load->view('extension/payment/paypoint_success', $data));
			} else {
				if (isset($this->request->get['code']) && $this->request->get['code'] == 'A') {
					$this->log->write('PayPoint: the signature, the amount, the currency or the test state of a payment does not match order ' . $order_info['order_id'] . '. Verify Manually. Current order state: ' . $order_info['order_status_id']);
				}

				$data['continue'] = $this->url->link('checkout/cart');

				$data['column_left'] = $this->load->controller('common/column_left');
				$data['column_right'] = $this->load->controller('common/column_right');
				$data['content_top'] = $this->load->controller('common/content_top');
				$data['content_bottom'] = $this->load->controller('common/content_bottom');
				$data['footer'] = $this->load->controller('common/footer');
				$data['header'] = $this->load->controller('common/header');

				$this->response->setOutput($this->load->view('extension/payment/paypoint_failure', $data));
			}
		}
	}
}