<?php
namespace Opencart\Admin\Controller\Sale;
/**
 * Class Withdrawal
 *
 * @package Opencart\Admin\Controller\Sale
 */
class Withdrawal extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('sale/withdrawal');

		$this->document->setTitle($this->language->get('heading_title'));

		if (isset($this->request->get['page'])) {
			$page = (int)$this->request->get['page'];
		} else {
			$page = 1;
		}

		$limit = (int)$this->config->get('config_pagination_admin');

		if ($limit < 1) {
			$limit = 20;
		}

		$url = '';

		if ($page > 1) {
			$url .= '&page=' . $page;
		}

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('sale/withdrawal', 'user_token=' . $this->session->data['user_token'] . $url)
		];

		$data['withdrawals'] = [];

		$this->load->model('sale/withdrawal');

		$results = $this->model_sale_withdrawal->getWithdrawals(($page - 1) * $limit, $limit);

		foreach ($results as $result) {
			$lines = [];

			foreach ($result['lines'] as $line) {
				$lines[] = $line['name'] . ' × ' . (int)$line['quantity'];
			}

			$data['withdrawals'][] = [
				'withdrawal_id'     => (int)$result['withdrawal_id'],
				'order_id'          => (int)$result['order_id'],
				'order'             => $this->url->link('sale/order.info', 'user_token=' . $this->session->data['user_token'] . '&order_id=' . (int)$result['order_id']),
				'lines'             => implode('<br/>', $lines),
				'date_added'        => date($this->language->get('datetime_format'), strtotime($result['date_added'])),
				'customer_notified' => $result['customer_notified'] ? $this->language->get('text_yes') : $this->language->get('text_no'),
				'store_notified'    => $result['store_notified'] ? $this->language->get('text_yes') : $this->language->get('text_no')
			];
		}

		$withdrawal_total = $this->model_sale_withdrawal->getTotalWithdrawals();

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $withdrawal_total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('sale/withdrawal', 'user_token=' . $this->session->data['user_token'] . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), ($withdrawal_total) ? (($page - 1) * $limit) + 1 : 0, ((($page - 1) * $limit) > ($withdrawal_total - $limit)) ? $withdrawal_total : ((($page - 1) * $limit) + $limit), $withdrawal_total, ceil($withdrawal_total / $limit));

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('sale/withdrawal', $data));
	}
}
