<?php
class ControllerStartupPermission extends Controller {
	public function index() {
		if (isset($this->request->get['route'])) {
			$route = '';

			$part = explode('/', $this->request->get['route']);

			if (isset($part[0])) {
				$route .= $part[0];
			}

			if (isset($part[1])) {
				$route .= '/' . $part[1];
			}

			// If a 3rd part is found we need to check if its under one of the extension folders.
			$extension = array(
				'extension/advertise',
				'extension/dashboard',
				'extension/analytics',
				'extension/captcha',
				'extension/currency',
				'extension/extension',
				'extension/feed',
				'extension/fraud',
				'extension/module',
				'extension/payment',
				'extension/shipping',
				'extension/theme',
				'extension/total',
				'extension/report'
			);

			if (isset($part[2]) && in_array($route, $extension)) {
				$route .= '/' . $part[2];
			}

			// We want to ingore some pages from having its permission checked.
			$ignore = array(
				'common/dashboard',
				'common/login',
				'common/logout',
				'common/forgotten',
				'common/reset',
				'error/not_found',
				'error/permission'
			);

			if (!in_array($route, $ignore) && !$this->user->hasPermission('access', $route)) {
				return new Action('error/permission');
			}

			// These send data, but they only print or show something.
			$exclude = array(
				'extension/advertise/google/list_ads',
				'extension/payment/cardinity/getTransactions',
				'extension/payment/securetrading_ws/downloadTransactions',
				'extension/payment/securetrading_ws/showTransactions',
				'sale/order/invoice',
				'sale/order/shipping'
			);

			// Any other request that sends data needs the modify permission, also when the method does not ask for it.
			if (!in_array($route, $ignore) && !in_array($this->request->get['route'], $exclude) && !in_array($this->request->server['REQUEST_METHOD'], array('GET', 'HEAD')) && !$this->user->hasPermission('modify', $route)) {
				return new Action('error/permission/modify');
			}
		}
	}
}
