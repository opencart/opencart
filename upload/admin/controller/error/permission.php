<?php
namespace Opencart\Admin\Controller\Error;
/**
 * Class Permission
 *
 * @package Opencart\Admin\Controller\Error
 */
class Permission extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('error/permission');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link(explode('.', $this->request->get['route'])[0], 'user_token=' . $this->session->data['user_token'])
		];

		$this->response->addheader($this->request->server['SERVER_PROTOCOL'] . ' 401 Unauthorized');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('error/permission', $data));
	}

	/**
	 * Modify
	 *
	 * The answer to a request that sends data without the modify permission: JSON for a script, the page for a plain form.
	 *
	 * @return void
	 */
	public function modify(): void {
		// A browser that opens a page asks for HTML, a script for JSON or for anything
		if (str_contains($this->request->server['HTTP_ACCEPT'] ?? '', 'text/html')) {
			$this->index();

			return;
		}

		$this->load->language('error/permission');

		// Use the text of the page, if it has one
		$this->load->language(explode('.', $this->request->get['route'])[0]);

		$json = [];

		$json['error'] = $this->language->get('error_permission');

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
