<?php
namespace Opencart\Catalog\Controller\Information;
/**
 * Class Withdrawal
 *
 * A public declaration page. It identifies an order by id and email, stores the
 * chosen lines, and mails the declaration back. It does not refund, restock, or
 * decide whether the right of withdrawal applies.
 *
 * @package Opencart\Catalog\Controller\Information
 */
class Withdrawal extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->response->addHeader('Cache-Control: no-store');

		if (!$this->enabled()) {
			$this->page(['step' => 'disabled']);

			return;
		}

		$step = (string)($this->session->data['withdrawal_step'] ?? 'lookup');

		if ($step === 'done') {
			$this->page([
				'step'        => 'done',
				'declaration' => (string)($this->session->data['withdrawal_declaration'] ?? ''),
				'mailed'      => !empty($this->session->data['withdrawal_mailed'])
			]);
			$this->clear();

			return;
		}

		$order = $this->matchedOrder();

		if (!$order) {
			$this->clear();
			$this->page(['step' => 'lookup']);

			return;
		}

		$this->load->model('information/withdrawal');

		if ($step === 'review') {
			$this->page([
				'step'        => 'review',
				'declaration' => (string)($this->session->data['withdrawal_declaration'] ?? ''),
				'lines'       => $this->session->data['withdrawal_lines'] ?? []
			]);

			return;
		}

		$this->page([
			'step'     => 'products',
			'products' => $this->model_information_withdrawal->getOrderProducts((int)$order['order_id'])
		]);
	}

	/**
	 * Lookup
	 *
	 * @return void
	 */
	public function lookup(): void {
		$this->response->addHeader('Cache-Control: no-store');
		$this->load->language('information/withdrawal');

		if (!$this->enabled() || !$this->tokenOk()) {
			$this->page(['step' => 'lookup', 'warning' => $this->language->get('error_token')]);

			return;
		}

		$this->load->model('information/withdrawal');

		$order = $this->model_information_withdrawal->getOrder((int)($this->request->post['order_id'] ?? 0), trim((string)($this->request->post['email'] ?? '')));

		if (!$order) {
			$this->clear();
			$this->page(['step' => 'lookup', 'warning' => $this->language->get('error_not_found')]);

			return;
		}

		$this->session->data['withdrawal_order_id'] = (int)$order['order_id'];
		$this->session->data['withdrawal_email'] = (string)$order['email'];
		$this->session->data['withdrawal_step'] = 'products';
		unset($this->session->data['withdrawal_lines'], $this->session->data['withdrawal_declaration'], $this->session->data['withdrawal_date']);

		$this->response->redirect($this->url->link('information/withdrawal', 'language=' . $this->config->get('config_language')));
	}

	/**
	 * Review
	 *
	 * @return void
	 */
	public function review(): void {
		$this->response->addHeader('Cache-Control: no-store');
		$this->load->language('information/withdrawal');

		$order = $this->matchedOrder();

		if (!$this->enabled() || !$order || !$this->tokenOk()) {
			$this->response->redirect($this->url->link('information/withdrawal', 'language=' . $this->config->get('config_language')));
		}

		$this->load->model('information/withdrawal');

		$lines = $this->model_information_withdrawal->choose((int)$order['order_id'], (array)($this->request->post['quantity'] ?? []), !empty($this->request->post['all']));

		if (!$lines) {
			$this->page([
				'step'     => 'products',
				'products' => $this->model_information_withdrawal->getOrderProducts((int)$order['order_id']),
				'warning'  => $this->language->get(empty($this->request->post['quantity']) && empty($this->request->post['all']) ? 'error_empty' : 'error_selection')
			]);

			return;
		}

		$date = date('Y-m-d H:i:s');
		$this->session->data['withdrawal_lines'] = $lines;
		$this->session->data['withdrawal_date'] = $date;
		$this->session->data['withdrawal_declaration'] = $this->declaration((int)$order['order_id'], $date, $lines);
		$this->session->data['withdrawal_step'] = 'review';

		$this->response->redirect($this->url->link('information/withdrawal', 'language=' . $this->config->get('config_language')));
	}

	/**
	 * Confirm
	 *
	 * @return void
	 */
	public function confirm(): void {
		$this->response->addHeader('Cache-Control: no-store');
		$this->load->language('information/withdrawal');

		$order = $this->matchedOrder();
		$lines = $this->session->data['withdrawal_lines'] ?? [];
		$date = (string)($this->session->data['withdrawal_date'] ?? '');

		if (!$this->enabled() || !$order || !$this->tokenOk() || !$lines || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $date)) {
			$this->response->redirect($this->url->link('information/withdrawal', 'language=' . $this->config->get('config_language')));
		}

		$this->load->model('information/withdrawal');

		$posted = [];

		foreach ($lines as $line) {
			$posted[(int)$line['order_product_id']] = (int)$line['quantity'];
		}

		$lines = $this->model_information_withdrawal->choose((int)$order['order_id'], $posted, false);

		if (!$lines) {
			$this->session->data['withdrawal_step'] = 'products';
			$this->page([
				'step'     => 'products',
				'products' => $this->model_information_withdrawal->getOrderProducts((int)$order['order_id']),
				'warning'  => $this->language->get('error_selection')
			]);

			return;
		}

		$declaration = $this->declaration((int)$order['order_id'], $date, $lines);

		$withdrawal_id = $this->model_information_withdrawal->addWithdrawal([
			'store_id'    => (int)$this->config->get('config_store_id'),
			'order_id'    => (int)$order['order_id'],
			'language_id' => (int)$this->config->get('config_language_id'),
			'declaration' => $declaration,
			'date_added'  => $date,
			'lines'       => $lines
		]);

		$this->load->model('checkout/order');

		$this->model_checkout_order->addHistory((int)$order['order_id'], (int)$order['order_status_id'], $declaration, false);

		$mailed = $this->load->controller('mail/withdrawal', [
			'email'       => (string)$order['email'],
			'declaration' => $declaration
		]);

		$this->model_information_withdrawal->editNotified($withdrawal_id, !empty($mailed['customer']) ? 1 : 0, !empty($mailed['store']) ? 1 : 0);

		$this->clear();
		$this->session->data['withdrawal_step'] = 'done';
		$this->session->data['withdrawal_declaration'] = $declaration;
		$this->session->data['withdrawal_mailed'] = !empty($mailed['customer']) && !empty($mailed['store']);

		$this->response->redirect($this->url->link('information/withdrawal', 'language=' . $this->config->get('config_language')));
	}

	/**
	 * @param array<string, mixed> $data
	 *
	 * @return void
	 */
	private function page(array $data): void {
		$this->load->language('information/withdrawal');

		$this->document->setTitle($this->language->get('heading_title'));

		$language = (string)$this->config->get('config_language');

		if (empty($this->session->data['withdrawal_token'])) {
			$this->session->data['withdrawal_token'] = bin2hex(random_bytes(16));
		}

		$data['heading_title'] = $this->language->get('heading_title');
		$data['token'] = $this->session->data['withdrawal_token'];
		$data['action_lookup'] = $this->url->link('information/withdrawal.lookup', 'language=' . $language);
		$data['action_review'] = $this->url->link('information/withdrawal.review', 'language=' . $language);
		$data['action_confirm'] = $this->url->link('information/withdrawal.confirm', 'language=' . $language);
		$data['back'] = $this->url->link('information/withdrawal', 'language=' . $language);
		$data['breadcrumbs'] = [
			[
				'text' => $this->language->get('text_home'),
				'href' => $this->url->link('common/home', 'language=' . $language)
			],
			[
				'text' => $this->language->get('heading_title'),
				'href' => $this->url->link('information/withdrawal', 'language=' . $language)
			]
		];
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['header'] = $this->load->controller('common/header');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('information/withdrawal', $data));
	}

	/**
	 * @return bool
	 */
	private function enabled(): bool {
		return (bool)$this->config->get('config_withdrawal_status');
	}

	/**
	 * @return bool
	 */
	private function tokenOk(): bool {
		$posted = (string)($this->request->post['token'] ?? '');
		$stored = (string)($this->session->data['withdrawal_token'] ?? '');

		return $stored !== '' && hash_equals($stored, $posted);
	}

	/**
	 * The order already matched in this session, checked again before it is shown or stored.
	 *
	 * @return array<string, mixed>
	 */
	private function matchedOrder(): array {
		$order_id = (int)($this->session->data['withdrawal_order_id'] ?? 0);
		$email = (string)($this->session->data['withdrawal_email'] ?? '');

		if ($order_id < 1 || $email === '') {
			return [];
		}

		$this->load->model('information/withdrawal');

		return $this->model_information_withdrawal->getOrder($order_id, $email);
	}

	/**
	 * @param int                                 $order_id
	 * @param string                              $date
	 * @param array<int, array<string, mixed>>    $lines
	 *
	 * @return string
	 */
	private function declaration(int $order_id, string $date, array $lines): string {
		$this->load->language('information/withdrawal');

		$text = $this->language->get('text_declaration_title') . "\n";
		$text .= sprintf($this->language->get('text_declaration_order'), $order_id) . "\n";
		$text .= sprintf($this->language->get('text_declaration_date'), $date) . "\n\n";
		$text .= $this->language->get('text_declaration_intro') . "\n";

		foreach ($lines as $line) {
			$text .= sprintf($this->language->get('text_declaration_line'), $line['name'], $line['quantity']) . "\n";
		}

		return $text;
	}

	/**
	 * @return void
	 */
	private function clear(): void {
		unset(
			$this->session->data['withdrawal_order_id'],
			$this->session->data['withdrawal_email'],
			$this->session->data['withdrawal_lines'],
			$this->session->data['withdrawal_date'],
			$this->session->data['withdrawal_declaration'],
			$this->session->data['withdrawal_step'],
			$this->session->data['withdrawal_mailed']
		);
	}
}
