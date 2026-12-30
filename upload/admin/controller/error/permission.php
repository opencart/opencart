<?php
class ControllerErrorPermission extends Controller {
	private $error = '';

	public function index() {
		$this->load->language('error/permission');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = array();

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link($this->request->get['route'], 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['text_permission'] = $this->error ? $this->error : $this->language->get('text_permission');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('error/permission', $data));
	}

	// The answer to a request that sends data without the modify permission: JSON for a script, the page for a form.
	public function modify() {
		$this->load->language('error/permission');

		// Use the text of the page, if it has one
		$part = explode('/', $this->request->get['route']);

		$this->load->language(implode('/', array_slice($part, 0, $part[0] == 'extension' ? 3 : 2)));

		$this->error = $this->language->get('error_permission');

		// A browser that opens a page asks for HTML, a script for JSON or for anything
		if (isset($this->request->server['HTTP_ACCEPT']) && strpos($this->request->server['HTTP_ACCEPT'], 'text/html') !== false) {
			$this->index();

			return;
		}

		// The scripts of the payment extensions show the message, the others the error
		$json = array(
			'error' => $this->error,
			'msg'   => $this->error
		);

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
