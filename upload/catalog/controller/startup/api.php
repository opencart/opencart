<?php
namespace Opencart\Catalog\Controller\Startup;
/**
 * Class Api
 *
 * @package Opencart\Catalog\Controller\Startup
 */
class Api extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return \Opencart\System\Engine\Action|null
	 */
	public function index(): ?\Opencart\System\Engine\Action {
		if (isset($this->request->get['route'])) {
			$route = (string)$this->request->get['route'];
		} else {
			$route = '';
		}

		$pos = strrpos($route, '.');
		$controller = ($pos !== false) ? substr($route, 0, $pos) : $route;
		$sanitized = (string)preg_replace('/[^a-zA-Z0-9_\/]/', '', $controller);
		$class_part = str_replace(['_', '/'], ['', '\\'], ucwords($sanitized, '_/'));
		$canonical = trim(str_replace('\\', '/', strtolower((string)preg_replace('~([a-z])([A-Z]|[0-9])~', '\1_\2', $class_part))), '/');

		$allowed = [
			'api/order',
			'api/subscription'
		];

		// Block direct access to other API controllers, extension API controllers, method suffixes, or non-canonical aliases
		if ((str_starts_with($canonical, 'api/') || preg_match('#^extension/[^/]+/api/#', $canonical)) && ($route !== $canonical || !in_array($canonical, $allowed, true))) {
			return new \Opencart\System\Engine\Action('startup/api.permission');
		}

		if (in_array($canonical, $allowed, true)) {
			$status = true;

			$required = [
				'route',
				'call',
				'username',
				'store_id',
				'language',
				'currency',
				'time',
				'signature'
			];

			foreach ($required as $key) {
				if (!isset($this->request->get[$key])) {
					$status = false;
				}
			}

			if ($status) {
				// API
				$this->load->model('user/api');

				$api_info = $this->model_user_api->getApiByUsername((string)$this->request->get['username']);

				if ($api_info) {
					// Check if IP is allowed
					$ip_data = [];

					$results = $this->model_user_api->getIps($api_info['api_id']);

					foreach ($results as $result) {
						$ip_data[] = trim($result['ip']);
					}

					if (!in_array(oc_get_ip(), $ip_data)) {
						$status = false;
					}
				} else {
					$status = false;
				}

				$time = (int)$this->request->get['time'];

				$time_start = time() - 450;
				$time_end = time() + 450;

				if ($time < $time_start || $time > $time_end) {
					$status = false;
				}
			}

			if ($status) {
				$string  = (string)$this->request->get['route'] . "\n";
				$string .= (string)$this->request->get['call'] . "\n";
				$string .= $api_info['username'] . "\n";
				$string .= (string)$this->request->server['HTTP_HOST'] . "\n";
				$string .= (!empty($this->request->server['PHP_SELF']) ? rtrim(dirname($this->request->server['PHP_SELF']), '/') . '/' : '/') . "\n";
				$string .= (int)$this->request->get['store_id'] . "\n";
				$string .= (string)$this->request->get['language'] . "\n";
				$string .= (string)$this->request->get['currency'] . "\n";
				$string .= md5(http_build_query($this->request->post)) . "\n";
				$string .= $time . "\n";

				$signature = base64_encode(hash_hmac('sha1', $string, $api_info['key'], true));

				// A signature is only accepted once, so a copy of a request can not be sent again
				if (!hash_equals($signature, rawurldecode($this->request->get['signature'])) || !$this->model_user_api->addSignature($signature)) {
					$status = false;
				}
			}

			if ($status) {
				$this->model_user_api->addHistory($api_info['api_id'], $this->request->get['call'], oc_get_ip());
			} else {
				return new \Opencart\System\Engine\Action('startup/api.permission');
			}
		}

		return null;
	}

	/**
	 * Permission
	 *
	 * @return void
	 */
	public function permission(): void {
		$this->language->load('error/permission');

		$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 403 Forbidden');
		$this->response->setOutput(json_encode(['error' => $this->language->get('text_error')]));
	}
}
