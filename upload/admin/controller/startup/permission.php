<?php
namespace Opencart\Admin\Controller\Startup;
/**
 * Class Permission
 *
 * @package Opencart\Admin\Controller\Startup
 */
class Permission extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return \Opencart\System\Engine\Action|null
	 */
	public function index(): ?\Opencart\System\Engine\Action {
		if (isset($this->request->get['route'])) {
			$pos = strrpos($this->request->get['route'], '.');

			if ($pos === false) {
				$route = $this->request->get['route'];
			} else {
				$route = substr($this->request->get['route'], 0, $pos);
			}

			// We want to ignore some pages from having its permission checked.
			$ignore = [
				'common/dashboard',
				'common/login',
				'common/logout',
				'common/forgotten',
				'common/authorize',
				'common/language',
				'error/not_found',
				'error/permission'
			];

			if (!in_array($route, $ignore) && !$this->user->hasPermission('access', $route)) {
				return new \Opencart\System\Engine\Action('error/permission');
			}

			// These send data without the modify permission of their own page: the orders are only printed, and the addresses
			// ask for the modify permission of customers.
			$exclude = [
				'customer/address.delete',
				'customer/address.save',
				'sale/order.invoice',
				'sale/order.shipping'
			];

			// Any other request that sends data needs the modify permission, also when the method does not ask for it.
			if (!in_array($route, $ignore) && !in_array($this->request->get['route'], $exclude) && !in_array($this->request->server['REQUEST_METHOD'], ['GET', 'HEAD']) && !$this->user->hasPermission('modify', $route)) {
				return new \Opencart\System\Engine\Action('error/permission.modify');
			}
		}

		return null;
	}
}
