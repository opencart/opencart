<?php
namespace Opencart\Admin\Controller\Customer;
/**
 * Class GDPR
 *
 * @package Opencart\Admin\Controller\Customer
 */
class Gdpr extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('customer/gdpr');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('customer/gdpr', 'user_token=' . $this->session->data['user_token'])
		];

		if ($this->config->get('config_gdpr_remove_immediate')) {
			$data['text_info'] = sprintf($this->language->get('text_info_immediate'), $this->config->get('config_gdpr_limit'));
		} else {
			$data['text_info'] = sprintf($this->language->get('text_info'), $this->config->get('config_gdpr_limit'));
		}

		$data['approve'] = $this->url->link('customer/gdpr.approve', 'user_token=' . $this->session->data['user_token'], true);
		$data['deny'] = $this->url->link('customer/gdpr.deny', 'user_token=' . $this->session->data['user_token'], true);
		$data['delete'] = $this->url->link('customer/gdpr.delete', 'user_token=' . $this->session->data['user_token'], true);

		$data['list'] = $this->getList();

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('customer/gdpr', $data));
	}

	/**
	 * List
	 *
	 * @return void
	 */
	public function list(): void {
		$this->load->language('customer/gdpr');

		$this->response->setOutput($this->getList());
	}

	/**
	 * Get List
	 *
	 * @return string
	 */
	public function getList(): string {
		$this->load->language('customer/gdpr');

		if (isset($this->request->get['filter_email'])) {
			$filter_email = $this->request->get['filter_email'];
		} else {
			$filter_email = '';
		}

		if (isset($this->request->get['filter_action'])) {
			$filter_action = $this->request->get['filter_action'];
		} else {
			$filter_action = '';
		}

		if (isset($this->request->get['filter_status'])) {
			$filter_status = $this->request->get['filter_status'];
		} else {
			$filter_status = '';
		}

		if (isset($this->request->get['filter_date_from'])) {
			$filter_date_from = $this->request->get['filter_date_from'];
		} else {
			$filter_date_from = '';
		}

		if (isset($this->request->get['filter_date_to'])) {
			$filter_date_to = $this->request->get['filter_date_to'];
		} else {
			$filter_date_to = '';
		}

		if (isset($this->request->get['page'])) {
			$page = (int)$this->request->get['page'];
		} else {
			$page = 1;
		}

		$url = '';

		if (isset($this->request->get['filter_email'])) {
			$url .= '&filter_email=' . urlencode(html_entity_decode($this->request->get['filter_email'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_action'])) {
			$url .= '&filter_action=' . $this->request->get['filter_action'];
		}

		if (isset($this->request->get['filter_status'])) {
			$url .= '&filter_status=' . $this->request->get['filter_status'];
		}

		if (isset($this->request->get['filter_date_from'])) {
			$url .= '&filter_date_from=' . $this->request->get['filter_date_from'];
		}

		if (isset($this->request->get['filter_date_to'])) {
			$url .= '&filter_date_to=' . $this->request->get['filter_date_to'];
		}

		$data['action'] = $this->url->link('customer/gdpr.list', 'user_token=' . $this->session->data['user_token'] . $url, true);

		// GDPR
		$data['gdprs'] = [];

		$filter_data = [
			'filter_email'     => $filter_email,
			'filter_action'    => $filter_action,
			'filter_status'    => $filter_status,
			'filter_date_from' => $filter_date_from,
			'filter_date_to'   => $filter_date_to,
			'start'            => ($page - 1) * $this->config->get('config_pagination_admin'),
			'limit'            => $this->config->get('config_pagination_admin')
		];

		$this->load->model('customer/gdpr');

		// Customer
		$this->load->model('customer/customer');

		$results = $this->model_customer_gdpr->getGdprs($filter_data);

		foreach ($results as $result) {
			$customer_info = $this->model_customer_customer->getCustomerByEmail($result['email']);

			if ($customer_info) {
				$edit = $this->url->link('customer/customer.form', 'user_token=' . $this->session->data['user_token'] . '&customer_id=' . $customer_info['customer_id'], true);
			} else {
				$edit = '';
			}

			$data['gdprs'][] = [
				'action'     => $this->language->get('text_' . $result['action']),
				'date_added' => date($this->language->get('date_format_short'), strtotime($result['date_added'])),
				'approve'    => $this->url->link('customer/gdpr.approve', 'user_token=' . $this->session->data['user_token'] . '&gdpr_id=' . $result['gdpr_id'], true),
				'deny'       => $this->url->link('customer/gdpr.deny', 'user_token=' . $this->session->data['user_token'] . '&gdpr_id=' . $result['gdpr_id'], true),
				'edit'       => $edit,
				'delete'     => $this->url->link('customer/gdpr.delete', 'user_token=' . $this->session->data['user_token'] . '&gdpr_id=' . $result['gdpr_id'], true)
			] + $result;
		}

		$url = '';

		if (isset($this->request->get['filter_email'])) {
			$url .= '&filter_email=' . urlencode(html_entity_decode($this->request->get['filter_email'], ENT_QUOTES, 'UTF-8'));
		}

		if (isset($this->request->get['filter_action'])) {
			$url .= '&filter_action=' . $this->request->get['filter_action'];
		}

		if (isset($this->request->get['filter_status'])) {
			$url .= '&filter_status=' . $this->request->get['filter_status'];
		}

		if (isset($this->request->get['filter_date_from'])) {
			$url .= '&filter_date_from=' . $this->request->get['filter_date_from'];
		}

		if (isset($this->request->get['filter_date_to'])) {
			$url .= '&filter_date_to=' . $this->request->get['filter_date_to'];
		}

		$gdpr_total = $this->model_customer_gdpr->getTotalGdprs($filter_data);

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $gdpr_total,
			'page'  => $page,
			'limit' => $this->config->get('config_pagination_admin'),
			'url'   => $this->url->link('customer/gdpr.list', 'user_token=' . $this->session->data['user_token'] . $url . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), ($gdpr_total) ? (($page - 1) * $this->config->get('config_pagination_admin')) + 1 : 0, ((($page - 1) * $this->config->get('config_pagination_admin')) > ($gdpr_total - $this->config->get('config_pagination_admin'))) ? $gdpr_total : ((($page - 1) * $this->config->get('config_pagination_admin')) + $this->config->get('config_pagination_admin')), $gdpr_total, ceil($gdpr_total / $this->config->get('config_pagination_admin')));

		return $this->load->view('customer/gdpr_list', $data);
	}

	/**
	 *  Action Statuses
	 *
	 *	EXPORT
	 *
	 *  unverified = 0
	 *	pending    = 1
	 *	complete   = 3
	 *
	 *	REMOVE
	 *
	 *  unverified = 0
	 *	pending    = 1
	 *	processing = 2
	 *	delete     = 3
	 *
	 *	DENY
	 *
	 *  unverified = 0
	 *	pending    = 1
	 *	processing = 2
	 *	denied     = -1
	 */
	/**
	 * Approve
	 *
	 * @return void
	 */
	public function approve(): void {
		$this->load->language('customer/gdpr');

		$json = [];

		$gdprs = [];

		if (isset($this->request->post['selected'])) {
			$gdprs = (array)$this->request->post['selected'];
		}

		if (isset($this->request->get['gdpr_id'])) {
			$gdprs[] = (int)$this->request->get['gdpr_id'];
		}

		if (!$this->user->hasPermission('modify', 'customer/gdpr')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('customer/gdpr');

			foreach ($gdprs as $gdpr_id) {
				$gdpr_info = $this->model_customer_gdpr->getGdpr($gdpr_id);

				if ($gdpr_info) {
					// If we remove, we want to change the status to processing
					// to give time for store owners to process orders and refunds.
					if ($gdpr_info['action'] == 'export') {
						$this->model_customer_gdpr->editStatus($gdpr_id, 3);
					} elseif ($this->config->get('config_gdpr_remove_immediate')) {
						// Only requests the customer has confirmed by e-mail (pending) or that are still processing
						if (in_array((int)$gdpr_info['status'], [1, 2])) {
							$this->removeImmediately($gdpr_info);
						}
					} else {
						$this->model_customer_gdpr->editStatus($gdpr_id, 2);
					}
				}
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Remove Immediately
	 *
	 * Deletes the customer account straight away. Order and return records that
	 * are still inside the GDPR limit are kept in minimised form (status stays
	 * processing) and the GDPR cron anonymises them once the limit has passed.
	 * If nothing has to be kept the request is completed at once.
	 *
	 * @param array<string, mixed> $gdpr_info
	 *
	 * @return void
	 */
	private function removeImmediately(array $gdpr_info): void {
		$this->load->model('customer/customer');

		$customer_info = $this->model_customer_customer->getCustomerByEmail($gdpr_info['email']);

		$customer_id = $customer_info ? (int)$customer_info['customer_id'] : 0;
		$store_id = (int)$gdpr_info['store_id'];

		$retained = $this->model_customer_gdpr->getTotalRetainedRecords($gdpr_info['email'], $customer_id, $store_id);

		// Status first so the customer e-mail can still greet the customer by name
		$this->model_customer_gdpr->editStatus($gdpr_info['gdpr_id'], $retained ? 2 : 3);

		if ($customer_id) {
			$this->model_customer_customer->deleteCustomer($customer_id);
		}

		$this->model_customer_gdpr->eraseCustomerData($gdpr_info['email'], $customer_id, $store_id);
	}

	/**
	 * Deny
	 *
	 * @return void
	 */
	public function deny(): void {
		$this->load->language('customer/gdpr');

		$json = [];

		$gdprs = [];

		if (isset($this->request->post['selected'])) {
			$gdprs = (array)$this->request->post['selected'];
		}

		if (isset($this->request->get['gdpr_id'])) {
			$gdprs[] = (int)$this->request->get['gdpr_id'];
		}

		if (!$this->user->hasPermission('modify', 'customer/gdpr')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('customer/gdpr');

			foreach ($gdprs as $gdpr_id) {
				$this->model_customer_gdpr->editStatus($gdpr_id, -1);
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Delete
	 *
	 * @return void
	 */
	public function delete(): void {
		$this->load->language('customer/gdpr');

		$json = [];

		$gdprs = [];

		if (isset($this->request->post['selected'])) {
			$gdprs = (array)$this->request->post['selected'];
		}

		if (isset($this->request->get['gdpr_id'])) {
			$gdprs[] = (int)$this->request->get['gdpr_id'];
		}

		if (!$this->user->hasPermission('modify', 'customer/gdpr')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('customer/gdpr');

			foreach ($gdprs as $gdpr_id) {
				$this->model_customer_gdpr->deleteGdpr($gdpr_id);
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
