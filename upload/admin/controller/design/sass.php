<?php
namespace Opencart\Admin\Controller\Design;
/**
 * Class Template
 *
 * Can be loaded using $this->load->controller('design/template');
 *
 * @package Opencart\Admin\Controller\Design
 */
class Template extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('design/template');

		$this->document->setTitle($this->language->get('heading_title'));

		if (isset($this->request->get['filter_store_id'])) {
			$filter_store_id = (int)$this->request->get['filter_store_id'];
		} else {
			$filter_store_id = '';
		}

		if (isset($this->request->get['filter_status'])) {
			$filter_status = $this->request->get['filter_status'];
		} else {
			$filter_status = '';
		}

		$allowed = [
			'filter_store_id',
			'filter_status',
			'page'
		];

		$url = '&' . http_build_query(array_intersect_key($this->request->get, array_flip($allowed)));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('design/template', 'user_token=' . $this->session->data['user_token'] . $url)
		];

		$data['add'] = $this->url->link('design/template.form', 'user_token=' . $this->session->data['user_token'] . $url);
		$data['delete'] = $this->url->link('design/template.delete', 'user_token=' . $this->session->data['user_token']);
		$data['enable']	= $this->url->link('design/template.enable', 'user_token=' . $this->session->data['user_token']);
		$data['disable'] = $this->url->link('design/template.disable', 'user_token=' . $this->session->data['user_token']);

		$data['list'] = $this->getList();

		// Stores
		$data['stores'] = [];

		$data['stores'][] = [
			'store_id' => 0,
			'name'     => $this->config->get('config_name')
		];

		$this->load->model('setting/store');

		$data['stores'] = array_merge($data['stores'], $this->model_setting_store->getStores());

		$data['filter_store_id'] = $filter_store_id;
		$data['filter_status'] = $filter_status;

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('design/template', $data));
	}

	/**
	 * List
	 *
	 * @return void
	 */
	public function list(): void {
		$this->load->language('design/template');

		$this->response->setOutput($this->getList());
	}

	/**
	 * Get List
	 *
	 * @return string
	 */
	public function getList(): string {
		if (isset($this->request->get['filter_store_id'])) {
			$filter_store_id = (int)$this->request->get['filter_store_id'];
		} else {
			$filter_store_id = '';
		}

		if (isset($this->request->get['filter_status'])) {
			$filter_status = $this->request->get['filter_status'];
		} else {
			$filter_status = '';
		}

		if (isset($this->request->get['page'])) {
			$page = (int)$this->request->get['page'];
		} else {
			$page = 1;
		}

		$allowed = [
			'filter_store_id',
			'filter_status',
			'page'
		];

		$url = '&' . http_build_query(array_intersect_key($this->request->get, array_flip($allowed)));

		$data['action'] = $this->url->link('design/template.list', 'user_token=' . $this->session->data['user_token'] . $url);

		$data['templates'] = [];

		$filter_data = [
			'filter_store_id' => $filter_store_id,
			'filter_status'   => $filter_status,
			'start'           => ($page - 1) * $this->config->get('config_pagination_admin'),
			'limit'           => $this->config->get('config_pagination_admin')
		];

		// Templates
		$this->load->model('design/template');
		$this->load->model('setting/store');

		$results = $this->model_design_template->getTemplates($filter_data);

		foreach ($results as $result) {
			$store_info = $this->model_setting_store->getStore($result['store_id']);

			if ($store_info) {
				$store = $store_info['name'];
			} else {
				$store = '';
			}

			$data['templates'][] = [
					'store'      => ($result['store_id'] ? $store : $this->language->get('text_default')),
					'date_added' => date($this->language->get('date_format_short'), strtotime($result['date_added'])),
					'edit'       => $this->url->link('design/template.form', 'user_token=' . $this->session->data['user_token'] . '&template_id=' . $result['template_id'])
				] + $result;
		}

		// Total Templates
		$template_total = $this->model_design_template->getTotalTemplates();

		$allowed = [
			'filter_store_id',
			'filter_status'
		];

		$url = '&' . http_build_query(array_intersect_key($this->request->get, array_flip($allowed)));

		// Pagination
		$data['total'] = $template_total;
		$data['page'] = $page;
		$data['limit'] = $this->config->get('config_pagination_admin');
		$data['pagination'] = $this->url->link('design/template.list', 'user_token=' . $this->session->data['user_token'] . $url . '&page={page}');

		$data['results'] = sprintf($this->language->get('text_pagination'), ($template_total) ? (($page - 1) * $this->config->get('config_pagination_admin')) + 1 : 0, ((($page - 1) * $this->config->get('config_pagination_admin')) > ($template_total - $this->config->get('config_pagination_admin'))) ? $template_total : ((($page - 1) * $this->config->get('config_pagination_admin')) + $this->config->get('config_pagination_admin')), $template_total, ceil($template_total / $this->config->get('config_pagination_admin')));

		return $this->load->view('design/template_list', $data);
	}

	/**
	 * Get Form
	 *
	 * @return void
	 */
	public function form(): void {
		$this->load->language('design/template');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['text_form'] = !isset($this->request->get['template_id']) ? $this->language->get('text_add') : $this->language->get('text_edit');

		$allowed = [
			'filter_store_id',
			'filter_status',
			'page'
		];

		$url = '&' . http_build_query(array_intersect_key($this->request->get, array_flip($allowed)));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('design/template', 'user_token=' . $this->session->data['user_token'] . $url)
		];

		$data['save'] = $this->url->link('design/template.save', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link('design/template', 'user_token=' . $this->session->data['user_token'] . $url);

		// Template
		if (isset($this->request->get['template_id'])) {
			$this->load->model('design/template');

			$template_info = $this->model_design_template->getTemplate((int)$this->request->get['template_id']);
		}

		if (!empty($template_info)) {
			$data['template_id'] = $template_info['template_id'];
		} else {
			$data['template_id'] = 0;
		}

		// Setting
		$data['stores'] = [];

		$data['stores'][] = [
			'store_id' => 0,
			'name'     => $this->config->get('config_name')
		];

		$this->load->model('setting/store');

		$data['stores'] = array_merge($data['stores'], $this->model_setting_store->getStores());

		if (!empty($template_info)) {
			$data['store_id'] = $template_info['store_id'];
		} else {
			$data['store_id'] = 0;
		}

		if (!empty($template_info)) {
			$data['route'] = $template_info['route'];
		} else {
			$data['route'] = '';
		}

		// We grab the files from the default template directory
		$directory = DIR_CATALOG . 'view/stylesheet/';

		$data['stylesheets'] = [];

		$files = oc_directory_read($directory, true);

		foreach ($files as $file) {
			$stylesheet = substr(substr($file, 0, strrpos($file, '.')), strlen($directory));

			if ($stylesheet) {
				$data['stylesheets'][] = $stylesheet;
			}
		}

		$data['templates'] = [];

		// We grab the files from the default template directory
		$directory = DIR_CATALOG . 'view/template/';

		$files = oc_directory_read($directory, true);

		foreach ($files as $file) {
			$template = substr(substr($file, 0, strrpos($file, '.')), strlen($directory));

			if ($template) {
				$data['templates'][] = $template;
			}
		}

		// We grab the files from the extension template directory
		$data['extensions'] = [];

		$directories = oc_directory_read(DIR_EXTENSION, false);

		foreach ($directories as $directory) {
			$extension = basename($directory);

			$path = DIR_EXTENSION . $extension . '/catalog/view/template/';

			$files = oc_directory_read($path, true, '/.+\.twig$/');

			foreach ($files as $file) {
				$template = substr(substr($file, 0, strrpos($file, '.')), strlen($path));

				if ($template) {
					$data['extensions'][] = 'extension/' . $extension . '/' . $template;
				}
			}
		}

		if (!empty($template_info)) {
			$data['code'] = $template_info['code'];
		} else {
			$data['code'] = '';
		}

		if (!empty($template_info)) {
			$data['status'] = $template_info['status'];
		} else {
			$data['status'] = 1;
		}

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('design/template_form', $data));
	}

	/**
	 * Template
	 *
	 * @return void
	 */
	public function template(): void {
		$this->load->language('design/template');

		$json = [];

		if (isset($this->request->get['path'])) {
			$path = $this->request->get['path'];
		} else {
			$path = '';
		}

		// Default template load
		if (substr($path, 0, 10) != 'extension/') {
			$directory = DIR_CATALOG . 'view/template/';
			$file = $directory . $path . '.twig';
		} else {
			// Extension template load
			$part = explode('/', $path);

			if (!isset($part[1]) || !preg_match('/^[a-zA-Z0-9_-]+$/', $part[1])) {
				$directory = '';
				$file = '';
			} else {
				$directory = DIR_EXTENSION . $part[1] . '/catalog/view/template/';

				unset($part[0]);
				unset($part[1]);

				$file = $directory . implode('/', $part) . '.twig';
			}
		}

		$real_directory = $directory !== '' ? realpath($directory) : false;
		$real_file = $file !== '' ? realpath($file) : false;

		if ($real_directory === false || $real_file === false || !is_file($real_file) || !str_starts_with(str_replace('\\', '/', $real_file), rtrim(str_replace('\\', '/', $real_directory), '/') . '/')) {
			$json['code'] = '';
		}

		if (!$json) {
			$json['code'] = file_get_contents($file);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('design/template');

		$json = [];

		$required = [
			'template_id' => 0,
			'route'       => '',
			'code'        => '',
			'status'      => 0
		];

		$post_info = $this->request->post + $required;

		// Check user has permission
		if (!$this->user->hasPermission('modify', 'design/template')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$route = (string)$post_info['route'];

			if (substr($route, 0, 10) != 'extension/') {
				$directory = DIR_CATALOG . 'view/template/';
				$file = $directory . $route . '.html';
			} else {
				// Extension template load
				$part = explode('/', $route);

				if (!isset($part[1]) || !preg_match('/^[a-zA-Z0-9_-]+$/', $part[1])) {
					$directory = '';
					$file = '';
				} else {
					$directory = DIR_EXTENSION . $part[1] . '/catalog/view/template/';

					unset($part[0]);
					unset($part[1]);

					$file = $directory . implode('/', $part) . '.html';
				}
			}

			$real_directory = $directory !== '' ? realpath($directory) : false;
			$real_file = $file !== '' ? realpath($file) : false;

			if ($real_directory === false || $real_file === false || !is_file($real_file) || !str_starts_with(str_replace('\\', '/', $real_file), rtrim(str_replace('\\', '/', $real_directory), '/') . '/')) {
				$json['error'] = $this->language->get('error_file');
			}
		}

		if (!$json) {
			// Template
			$this->load->model('design/template');

			if (!$post_info['template_id']) {
				$json['template_id'] = $this->model_design_template->addTemplate($post_info);
			} else {
				$this->model_design_template->editTemplate($post_info['template_id'], $post_info);
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Enable
	 *
	 * @return void
	 */
	public function enable(): void {
		$this->load->language('design/template');

		$json = [];

		if (isset($this->request->post['selected'])) {
			$selected = (array)$this->request->post['selected'];
		} else {
			$selected = [];
		}

		if (!$this->user->hasPermission('modify', 'design/template')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('design/template');

			foreach ($selected as $template_id) {
				$this->model_design_template->editStatus((int)$template_id, true);
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Disable
	 *
	 * @return void
	 */
	public function disable(): void {
		$this->load->language('design/template');

		$json = [];

		if (isset($this->request->post['selected'])) {
			$selected = (array)$this->request->post['selected'];
		} else {
			$selected = [];
		}

		if (!$this->user->hasPermission('modify', 'design/template')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('design/template');

			foreach ($selected as $template_id) {
				$this->model_design_template->editStatus((int)$template_id, false);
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
		$this->load->language('design/template');

		$json = [];

		if (isset($this->request->post['selected'])) {
			$selected = (array)$this->request->post['selected'];
		} else {
			$selected = [];
		}

		if (isset($this->request->get['template_id'])) {
			$selected[] = (int)$this->request->get['template_id'];
		}

		// Check user has permission
		if (!$this->user->hasPermission('modify', 'design/template')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			// Template
			$this->load->model('design/template');

			foreach ($selected as $template_id) {
				$this->model_design_template->deleteTemplate($template_id);
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
