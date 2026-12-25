<?php
namespace Opencart\Admin\Controller\Catalog;
/**
 * Class Download
 *
 * Can be loaded using $this->load->controller('catalog/download');
 *
 * @package Opencart\Admin\Controller\Catalog
 */
class Download extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('catalog/download');

		$this->document->setTitle($this->language->get('heading_title'));

		$url = '';

		if (isset($this->request->get['sort']) && is_string($this->request->get['sort'])) {
			$url .= '&sort=' . urlencode($this->request->get['sort']);
		}

		if (isset($this->request->get['order']) && is_string($this->request->get['order'])) {
			$url .= '&order=' . urlencode($this->request->get['order']);
		}

		if (isset($this->request->get['page']) && is_scalar($this->request->get['page'])) {
			$url .= '&page=' . max(1, (int)$this->request->get['page']);
		}

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('catalog/download', 'user_token=' . $this->session->data['user_token'] . $url)
		];

		$data['add'] = $this->url->link('catalog/download.form', 'user_token=' . $this->session->data['user_token'] . $url);
		$data['delete'] = $this->url->link('catalog/download.delete', 'user_token=' . $this->session->data['user_token']);

		$data['user_token'] = $this->session->data['user_token'];

		$data['list'] = $this->load->controller('catalog/download.getList');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('catalog/download', $data));
	}

	/**
	 * List
	 *
	 * @return void
	 */
	public function list(): void {
		$this->load->language('catalog/download');

		$this->response->setOutput($this->load->controller('catalog/download.getList'));
	}

	/**
	 * Get List
	 *
	 * @return string
	 */
	public function getList(): string {
		if (isset($this->request->get['sort']) && is_string($this->request->get['sort'])) {
			$sort = $this->request->get['sort'];
		} else {
			$sort = 'dd.name';
		}

		if (isset($this->request->get['order']) && is_string($this->request->get['order'])) {
			$order = $this->request->get['order'];
		} else {
			$order = 'ASC';
		}

		if (isset($this->request->get['page']) && is_scalar($this->request->get['page'])) {
			$page = max(1, (int)$this->request->get['page']);
		} else {
			$page = 1;
		}

		$url = '';

		if (isset($this->request->get['sort']) && is_string($this->request->get['sort'])) {
			$url .= '&sort=' . urlencode($this->request->get['sort']);
		}

		if (isset($this->request->get['order']) && is_string($this->request->get['order'])) {
			$url .= '&order=' . urlencode($this->request->get['order']);
		}

		if (isset($this->request->get['page']) && is_scalar($this->request->get['page'])) {
			$url .= '&page=' . $page;
		}

		$data['action'] = $this->url->link('catalog/download.list', 'user_token=' . $this->session->data['user_token'] . $url);

		// Download
		$data['downloads'] = [];

		$limit = max(1, (int)$this->config->get('config_pagination_admin'));

		$filter_data = [
			'sort'  => $sort,
			'order' => $order,
			'start' => ($page - 1) * $limit,
			'limit' => $limit
		];

		$this->load->model('catalog/download');

		$results = $this->model_catalog_download->getDownloads($filter_data);

		foreach ($results as $result) {
			$data['downloads'][] = [
				'date_added' => date($this->language->get('date_format_short'), strtotime($result['date_added'])),
				'edit'       => $this->url->link('catalog/download.form', 'user_token=' . $this->session->data['user_token'] . '&download_id=' . $result['download_id'] . $url)
			] + $result;
		}

		$url = '';

		if ($order == 'ASC') {
			$url .= '&order=DESC';
		} else {
			$url .= '&order=ASC';
		}

		$data['sort_name'] = $this->url->link('catalog/download.list', 'user_token=' . $this->session->data['user_token'] . '&sort=dd.name' . $url);
		$data['sort_date_added'] = $this->url->link('catalog/download.list', 'user_token=' . $this->session->data['user_token'] . '&sort=d.date_added' . $url);

		$url = '';

		if (isset($this->request->get['sort']) && is_string($this->request->get['sort'])) {
			$url .= '&sort=' . urlencode($this->request->get['sort']);
		}

		if (isset($this->request->get['order']) && is_string($this->request->get['order'])) {
			$url .= '&order=' . urlencode($this->request->get['order']);
		}

		$download_total = $this->model_catalog_download->getTotalDownloads();

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $download_total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('catalog/download.list', 'user_token=' . $this->session->data['user_token'] . $url . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), ($download_total) ? (($page - 1) * $limit) + 1 : 0, ((($page - 1) * $limit) > ($download_total - $limit)) ? $download_total : ((($page - 1) * $limit) + $limit), $download_total, ceil($download_total / $limit));

		$data['sort'] = $sort;
		$data['order'] = $order;

		return $this->load->view('catalog/download_list', $data);
	}

	/**
	 * Form
	 *
	 * @return void
	 */
	public function form(): void {
		$this->load->language('catalog/download');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['text_form'] = !isset($this->request->get['download_id']) ? $this->language->get('text_add') : $this->language->get('text_edit');

		// Use the ini_get('upload_max_filesize') for the max file size
		$upload_max_filesize = (string)ini_get('upload_max_filesize');

		$data['error_upload_size'] = sprintf($this->language->get('error_upload_size'), $upload_max_filesize);

		$max_size = $this->parseIniSize($upload_max_filesize);

		$data['config_file_max_size'] = $max_size > 0 ? $max_size : PHP_INT_MAX;

		$url = '';

		if (isset($this->request->get['sort']) && is_string($this->request->get['sort'])) {
			$url .= '&sort=' . urlencode($this->request->get['sort']);
		}

		if (isset($this->request->get['order']) && is_string($this->request->get['order'])) {
			$url .= '&order=' . urlencode($this->request->get['order']);
		}

		if (isset($this->request->get['page']) && is_scalar($this->request->get['page'])) {
			$url .= '&page=' . max(1, (int)$this->request->get['page']);
		}

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('catalog/download', 'user_token=' . $this->session->data['user_token'] . $url)
		];

		$data['save'] = $this->url->link('catalog/download.save', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link('catalog/download', 'user_token=' . $this->session->data['user_token'] . $url);
		$data['upload'] = $this->url->link('catalog/download.upload', 'user_token=' . $this->session->data['user_token']);

		$download_info = [];

		if (isset($this->request->get['download_id']) && is_scalar($this->request->get['download_id'])) {
			$this->load->model('catalog/download');

			$download_info = $this->model_catalog_download->getDownload(max(0, (int)$this->request->get['download_id']));
		}

		if (!empty($download_info)) {
			$data['download_id'] = $download_info['download_id'];
		} else {
			$data['download_id'] = 0;
		}

		// Language
		$this->load->model('localisation/language');

		$data['languages'] = $this->model_localisation_language->getLanguages();

		if (!empty($download_info)) {
			$data['download_description'] = $this->model_catalog_download->getDescriptions($download_info['download_id']);
		} else {
			$data['download_description'] = [];
		}

		if (!empty($download_info)) {
			$data['filename'] = $download_info['filename'];
		} else {
			$data['filename'] = '';
		}

		if (!empty($download_info)) {
			$data['mask'] = $download_info['mask'];
		} else {
			$data['mask'] = '';
		}

		$data['report'] = $this->getReport();

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('catalog/download_form', $data));
	}

	/**
	 * Save
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('catalog/download');

		$json = [];

		if (!$this->user->hasPermission('modify', 'catalog/download')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$post_info = [
			'download_id'          => 0,
			'download_description' => [],
			'filename'             => '',
			'mask'                 => ''
		];

		if (!$json) {
			$raw_post = $this->request->post + $post_info;

			$post_info['download_id'] = is_scalar($raw_post['download_id']) ? max(0, (int)$raw_post['download_id']) : 0;

			if (!is_array($raw_post['download_description'])) {
				$json['error']['warning'] = $this->language->get('error_warning');
			} else {
				foreach ($raw_post['download_description'] as $language_id => $value) {
					if (!is_int($language_id) || $language_id < 1) {
						$json['error']['warning'] = $this->language->get('error_warning');

						continue;
					}

					if (!is_array($value) || !isset($value['name']) || !is_string($value['name']) || !oc_validate_length($value['name'], 3, 64)) {
						$json['error']['name_' . $language_id] = $this->language->get('error_name');
					} else {
						$post_info['download_description'][$language_id] = [
							'name' => $value['name']
						];
					}
				}
			}

			$filename = is_string($raw_post['filename']) ? html_entity_decode($raw_post['filename'], ENT_QUOTES, 'UTF-8') : '';
			$mask = is_string($raw_post['mask']) ? html_entity_decode($raw_post['mask'], ENT_QUOTES, 'UTF-8') : '';

			if (!oc_validate_length($filename, 3, 128)) {
				$json['error']['filename'] = $this->language->get('error_filename');
			} elseif (!$this->isValidDownloadFilename($filename)) {
				$json['error']['filename'] = $this->language->get('error_filename_character');
			} else {
				$base = $this->getDownloadDirectory();

				if ($base === null) {
					$json['error']['filename'] = $this->language->get('error_directory');
				} else {
					$candidate = $base . $filename;

					if (is_link($candidate)) {
						$json['error']['filename'] = $this->language->get('error_directory');
					} elseif (!file_exists($candidate)) {
						$json['error']['filename'] = $this->language->get('error_exists');
					} else {
						$real = realpath($candidate);

						if ($real === false || !str_starts_with(str_replace('\\', '/', $real), $base) || is_link($real)) {
							$json['error']['filename'] = $this->language->get('error_directory');
						} elseif (!is_file($real)) {
							$json['error']['filename'] = $this->language->get('error_exists');
						} else {
							$post_info['filename'] = $filename;
						}
					}
				}
			}

			if (!oc_validate_length($mask, 3, 128)) {
				$json['error']['mask'] = $this->language->get('error_mask');
			} elseif (!$this->isValidDownloadFilename($mask)) {
				$json['error']['mask'] = $this->language->get('error_mask_character');
			} else {
				$post_info['mask'] = $mask;
			}

			if (isset($json['error']) && !isset($json['error']['warning'])) {
				$json['error']['warning'] = $this->language->get('error_warning');
			}
		}

		if (!$json) {
			$this->load->model('catalog/download');

			if (!$post_info['download_id']) {
				$json['download_id'] = $this->model_catalog_download->addDownload($post_info);
			} else {
				$this->model_catalog_download->editDownload($post_info['download_id'], $post_info);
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
		$this->load->language('catalog/download');

		$json = [];

		if (isset($this->request->post['selected'])) {
			$selected = (array)$this->request->post['selected'];
		} else {
			$selected = [];
		}

		if (!$this->user->hasPermission('modify', 'catalog/download')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$download_ids = [];

		if (!$json) {
			// Product
			$this->load->model('catalog/product');

			foreach ($selected as $download_id) {
				if (!is_scalar($download_id)) {
					continue;
				}

				$id = (int)$download_id;
				$download_ids[] = $id;

				$product_total = $this->model_catalog_product->getTotalDownloadsByDownloadId($id);

				if ($product_total) {
					$json['error'] = sprintf($this->language->get('error_product'), $product_total);
				}
			}
		}

		if (!$json) {
			$this->load->model('catalog/download');

			foreach ($download_ids as $download_id) {
				$this->model_catalog_download->deleteDownload($download_id);
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Report
	 *
	 * @return void
	 */
	public function report(): void {
		$this->load->language('catalog/download');

		$this->response->setOutput($this->getReport());
	}

	/**
	 * Get Report
	 *
	 * @return string
	 */
	private function getReport(): string {
		if (isset($this->request->get['download_id']) && is_scalar($this->request->get['download_id'])) {
			$download_id = max(0, (int)$this->request->get['download_id']);
		} else {
			$download_id = 0;
		}

		if (isset($this->request->get['page']) && is_scalar($this->request->get['page']) && isset($this->request->get['route']) && $this->request->get['route'] == 'catalog/download.report') {
			$page = max(1, (int)$this->request->get['page']);
		} else {
			$page = 1;
		}

		$limit = 10;

		$data['reports'] = [];

		// Download
		$this->load->model('catalog/download');

		// Customer
		$this->load->model('customer/customer');

		// Store
		$this->load->model('setting/store');

		$results = $this->model_catalog_download->getReports($download_id, ($page - 1) * $limit, $limit);

		foreach ($results as $result) {
			$store_info = $this->model_setting_store->getStore($result['store_id']);

			if ($store_info) {
				$store = $store_info['name'];
			} elseif (!$result['store_id']) {
				$store = $this->config->get('config_name');
			} else {
				$store = '';
			}

			$data['reports'][] = [
				'ip'         => $result['ip'],
				'account'    => $this->model_customer_customer->getTotalCustomersByIp($result['ip']),
				'store'      => $store,
				'country'    => $result['country'],
				'date_added' => date($this->language->get('datetime_format'), strtotime($result['date_added'])),
				'filter_ip'  => $this->url->link('customer/customer', 'user_token=' . $this->session->data['user_token'] . '&filter_ip=' . urlencode((string)$result['ip']))
			];
		}

		$report_total = $this->model_catalog_download->getTotalReports($download_id);

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $report_total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('catalog/download.report', 'user_token=' . $this->session->data['user_token'] . '&download_id=' . $download_id . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), ($report_total) ? (($page - 1) * $limit) + 1 : 0, ((($page - 1) * $limit) > ($report_total - $limit)) ? $report_total : ((($page - 1) * $limit) + $limit), $report_total, ceil($report_total / $limit));

		return $this->load->view('catalog/download_report', $data);
	}

	/**
	 * Upload
	 *
	 * @return void
	 */
	public function upload(): void {
		$this->load->language('catalog/download');

		$json = [];

		// Check user has permission
		if (!$this->user->hasPermission('modify', 'catalog/download')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$file_info = null;

		if (!$json) {
			if (!isset($this->request->files['file']) || !is_array($this->request->files['file'])) {
				$json['error'] = $this->language->get('error_upload_4');
			} else {
				$file_info = $this->request->files['file'];
				$raw_error = $file_info['error'] ?? UPLOAD_ERR_NO_FILE;

				if (is_int($raw_error) || (is_string($raw_error) && preg_match('/\A[0-9]+\z/', $raw_error) === 1)) {
					$error_code = (int)$raw_error;
				} else {
					$error_code = 999;
				}

				if ($error_code !== UPLOAD_ERR_OK) {
					$error_key = 'error_upload_' . $error_code;
					$error_message = $this->language->get($error_key);

					$json['error'] = ($error_message !== $error_key) ? $error_message : $this->language->get('error_upload_999');
				}
			}
		}

		$filename = '';
		$tmp_name = '';
		$mime_type = '';

		if (!$json && $file_info !== null) {
			$raw_name = $file_info['name'] ?? '';
			$raw_tmp = $file_info['tmp_name'] ?? '';
			$raw_type = $file_info['type'] ?? '';

			if (!is_string($raw_name) || $raw_name === '' || !is_string($raw_tmp) || $raw_tmp === '' || !is_string($raw_type)) {
				$json['error'] = $this->language->get('error_upload_4');
			} elseif (preg_match('/[\x00-\x1f\x7f]/', $raw_tmp) || is_link($raw_tmp) || !is_file($raw_tmp) || !is_readable($raw_tmp) || !is_uploaded_file($raw_tmp)) {
				$json['error'] = $this->language->get('error_upload_7');
			} else {
				$tmp_name = $raw_tmp;
				$mime_type = strtolower(trim($raw_type));
				$filename = html_entity_decode($raw_name, ENT_QUOTES, 'UTF-8');
			}
		}

		if (!$json) {
			$file_size = filesize($tmp_name);
			$max_size = $this->parseIniSize((string)ini_get('upload_max_filesize'));

			if ($file_size === false) {
				$json['error'] = $this->language->get('error_upload_7');
			} elseif ($max_size > 0 && $file_size > $max_size) {
				$json['error'] = $this->language->get('error_upload_1');
			}
		}

		if (!$json) {
			// Validate the filename length and characters
			if (!oc_validate_length($filename, 3, 128)) {
				$json['error'] = $this->language->get('error_filename');
			} elseif (!$this->isValidDownloadFilename($filename)) {
				$json['error'] = $this->language->get('error_filename_character');
			}
		}

		if (!$json) {
			// Allowed file extension types
			$allowed = [];

			$extension_allowed = preg_replace('~\r?\n~', "\n", (string)$this->config->get('config_file_ext_allowed'));

			$filetypes = explode("\n", (string)$extension_allowed);

			foreach ($filetypes as $filetype) {
				$filetype = strtolower(trim($filetype));

				if ($filetype !== '') {
					$allowed[] = $filetype;
				}
			}

			$dot_pos = strrpos($filename, '.');
			$extension = ($dot_pos !== false && $dot_pos > 0) ? strtolower(substr($filename, $dot_pos + 1)) : '';

			if ($extension === '' || !in_array($extension, $allowed, true)) {
				$json['error'] = $this->language->get('error_file_type');
			}
		}

		if (!$json) {
			// Allowed file mime types
			$allowed = [];

			$mime_allowed = preg_replace('~\r?\n~', "\n", (string)$this->config->get('config_file_mime_allowed'));

			$filetypes = explode("\n", (string)$mime_allowed);

			foreach ($filetypes as $filetype) {
				$filetype = strtolower(trim($filetype));

				if ($filetype !== '') {
					$allowed[] = $filetype;
				}
			}

			if ($mime_type === '' || !in_array($mime_type, $allowed, true)) {
				$json['error'] = $this->language->get('error_file_type');
			}
		}

		if (!$json) {
			$base = $this->getDownloadDirectory();

			if ($base === null) {
				$json['error'] = $this->language->get('error_directory');
			} else {
				$file = $filename . '.' . oc_token(32);
				$target = $base . $file;

				if (!is_writable($base) || is_link($target) || file_exists($target)) {
					$json['error'] = $this->language->get('error_upload_7');
				} elseif (!move_uploaded_file($tmp_name, $target)) {
					$json['error'] = $this->language->get('error_upload_7');
				} else {
					$json['filename'] = $file;
					$json['mask'] = $filename;

					$json['success'] = $this->language->get('text_upload');
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Download
	 *
	 * @return void
	 */
	public function download(): void {
		$this->load->language('catalog/download');

		if (!$this->user->hasPermission('access', 'catalog/download')) {
			$this->response->redirect($this->url->link('error/permission', 'user_token=' . $this->session->data['user_token'], true));

			return;
		}

		if (isset($this->request->get['filename']) && is_string($this->request->get['filename'])) {
			$filename = html_entity_decode($this->request->get['filename'], ENT_QUOTES, 'UTF-8');
		} else {
			$filename = '';
		}

		$file = $this->resolveDownloadFile($filename);

		if ($file !== null && is_readable($file)) {
			$handle = fopen($file, 'r');

			if ($handle !== false) {
				$stat = fstat($handle);

				if ($stat !== false && ($stat['mode'] & 0170000) === 0100000) {
					if (!headers_sent()) {
						$disposition_name = $this->sanitizeDownloadFilename($filename, basename($file));

						try {
							header('Content-Type: application/octet-stream');
							header('Content-Description: File Transfer');
							header('X-Content-Type-Options: nosniff');
							header('Content-Disposition: attachment; filename="' . $disposition_name . '"');
							header('Content-Transfer-Encoding: binary');
							header('Expires: 0');
							header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
							header('Pragma: public');
							header('Content-Length: ' . $stat['size']);

							while (ob_get_level()) {
								$status = ob_get_status();

								if (!isset($status['flags']) || !is_int($status['flags']) || !($status['flags'] & PHP_OUTPUT_HANDLER_REMOVABLE) || !ob_end_clean()) {
									break;
								}
							}

							while (!feof($handle)) {
								$chunk = fread($handle, 65536);

								if ($chunk === false) {
									break;
								}

								echo $chunk;
							}
						} finally {
							fclose($handle);
						}

						exit();
					}

					fclose($handle);

					return;
				}

				fclose($handle);
			}
		}

		$this->load->language('error/not_found');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('error/not_found', 'user_token=' . $this->session->data['user_token'])
		];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('error/not_found', $data));
	}

	/**
	 * Autocomplete
	 *
	 * @return void
	 */
	public function autocomplete(): void {
		$json = [];

		if (isset($this->request->get['filter_name']) && is_string($this->request->get['filter_name'])) {
			$this->load->model('catalog/download');

			$filter_data = [
				'filter_name' => $this->request->get['filter_name'],
				'start'       => 0,
				'limit'       => max(1, (int)$this->config->get('config_autocomplete_limit'))
			];

			$results = $this->model_catalog_download->getDownloads($filter_data);

			foreach ($results as $result) {
				$json[] = [
					'download_id' => $result['download_id'],
					'name'        => strip_tags(html_entity_decode($result['name'], ENT_QUOTES, 'UTF-8'))
				];
			}
		}

		$sort_order = [];

		foreach ($json as $key => $value) {
			$sort_order[$key] = $value['name'];
		}

		array_multisort($sort_order, SORT_ASC, $json);

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Get Download Directory
	 *
	 * @return ?string
	 */
	private function getDownloadDirectory(): ?string {
		$base = realpath(DIR_DOWNLOAD);

		if ($base === false || !is_dir($base)) {
			return null;
		}

		return rtrim(str_replace('\\', '/', $base), '/') . '/';
	}

	/**
	 * Is Valid Download Filename
	 *
	 * @param string $filename
	 *
	 * @return bool
	 */
	private function isValidDownloadFilename(string $filename): bool {
		if ($filename === '' || $filename === '.' || $filename === '..') {
			return false;
		}

		if (str_contains($filename, '/') || str_contains($filename, '\\') || preg_match('/[\x00-\x1f\x7f]/', $filename)) {
			return false;
		}

		return preg_match('/\A[a-zA-Z\p{Cyrillic}0-9._-]+\z/u', $filename) === 1;
	}

	/**
	 * Resolve Download File
	 *
	 * @param string $filename
	 *
	 * @return ?string
	 */
	private function resolveDownloadFile(string $filename): ?string {
		if ($filename === '' || $filename === '.' || $filename === '..') {
			return null;
		}

		if (str_contains($filename, '/') || str_contains($filename, '\\') || preg_match('/[\x00-\x1f\x7f]/', $filename)) {
			return null;
		}

		$base = $this->getDownloadDirectory();

		if ($base === null) {
			return null;
		}

		$candidate = $base . $filename;

		if (is_link($candidate)) {
			return null;
		}

		$real = realpath($candidate);

		if ($real === false) {
			return null;
		}

		$normalized = str_replace('\\', '/', $real);

		if (!str_starts_with($normalized, $base)) {
			return null;
		}

		if (is_link($real) || !is_file($real)) {
			return null;
		}

		return $real;
	}

	/**
	 * Sanitize Download Filename
	 *
	 * @param string $filename
	 * @param string $fallback
	 *
	 * @return string
	 */
	private function sanitizeDownloadFilename(string $filename, string $fallback): string {
		$candidates = [
			$filename,
			$fallback
		];

		foreach ($candidates as $candidate) {
			$candidate = basename(str_replace('\\', '/', $candidate));
			$candidate = str_replace(['"', '\\', ';', '/'], '', $candidate);
			$sanitized = preg_replace('/[\x00-\x1f\x7f]+/', '', $candidate);

			if ($sanitized === null) {
				continue;
			}

			$sanitized = trim($sanitized);

			if ($sanitized !== '' && $sanitized !== '.' && $sanitized !== '..') {
				return $sanitized;
			}
		}

		return 'download';
	}

	/**
	 * Parse INI Size
	 *
	 * @param string $value
	 *
	 * @return int
	 */
	private function parseIniSize(string $value): int {
		$value = trim($value);

		if ($value === '' || !preg_match('/\A([+-]?(?:0[xX][0-9a-fA-F]+|0[0-7]*|[1-9][0-9]*))/', $value, $match)) {
			return 0;
		}

		$bytes = intval($match[1], 0);

		if ($bytes <= 0) {
			return 0;
		}

		$multipliers = [
			'k' => 1024,
			'm' => 1048576,
			'g' => 1073741824
		];

		$unit = strtolower(substr($value, -1));

		if (isset($multipliers[$unit])) {
			if ($bytes > intdiv(PHP_INT_MAX, $multipliers[$unit])) {
				return PHP_INT_MAX;
			}

			$bytes *= $multipliers[$unit];
		}

		return $bytes;
	}
}
