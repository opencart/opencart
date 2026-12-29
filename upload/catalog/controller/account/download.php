<?php
namespace Opencart\Catalog\Controller\Account;
/**
 * Class Download
 *
 * @package Opencart\Catalog\Controller\Account
 */
class Download extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('account/download');

		if (isset($this->request->get['page']) && is_scalar($this->request->get['page'])) {
			$page = max(1, (int)$this->request->get['page']);
		} else {
			$page = 1;
		}

		if (!$this->load->controller('account/login.validate')) {
			$this->session->data['redirect'] = $this->url->link('account/download', 'language=' . $this->config->get('config_language'));

			$this->response->redirect($this->url->link('account/login', 'language=' . $this->config->get('config_language'), true));

			return;
		}

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/home', 'language=' . $this->config->get('config_language'))
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_account'),
			'href' => $this->url->link('account/account', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_downloads'),
			'href' => $this->url->link('account/download', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token'])
		];

		$limit = 10;

		$data['downloads'] = [];

		$this->load->model('account/download');

		$results = $this->model_account_download->getDownloads(($page - 1) * $limit, $limit);

		$suffix = ['B', 'KB', 'MB', 'GB', 'TB', 'PB', 'EB', 'ZB', 'YB'];

		foreach ($results as $result) {
			$filename = isset($result['filename']) && is_string($result['filename']) ? $result['filename'] : '';
			$file = $this->resolveDownloadFile($filename);

			if ($file !== null && is_readable($file)) {
				$file_size = filesize($file);

				if ($file_size === false) {
					continue;
				}

				$size = (float)$file_size;

				$i = 0;

				while (($size / 1024) > 1 && $i < count($suffix) - 1) {
					$size /= 1024;
					$i++;
				}

				$data['downloads'][] = [
					'date_added' => date($this->language->get('date_format_short'), strtotime($result['date_added'])),
					'size'       => round($size, 2) . $suffix[$i],
					'href'       => $this->url->link('account/download.download', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token'] . '&download_id=' . $result['download_id'])
				] + $result;
			}
		}

		$download_total = $this->model_account_download->getTotalDownloads();

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $download_total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('account/download', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token'] . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), ($download_total) ? (($page - 1) * $limit) + 1 : 0, ((($page - 1) * $limit) > ($download_total - $limit)) ? $download_total : ((($page - 1) * $limit) + $limit), $download_total, ceil($download_total / $limit));

		$data['continue'] = $this->url->link('account/account', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token']);

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('account/download', $data));
	}

	/**
	 * Download
	 *
	 * @return void
	 */
	public function download(): void {
		$this->load->language('account/download');

		if (isset($this->request->get['download_id']) && is_scalar($this->request->get['download_id'])) {
			$download_id = max(0, (int)$this->request->get['download_id']);
		} else {
			$download_id = 0;
		}

		if (!$this->load->controller('account/login.validate')) {
			$this->session->data['redirect'] = $this->url->link('account/download', 'language=' . $this->config->get('config_language'));

			$this->response->redirect($this->url->link('account/login', 'language=' . $this->config->get('config_language'), true));

			return;
		}

		$this->load->model('account/download');

		$download_info = $this->model_account_download->getDownload($download_id);

		if ($download_info) {
			$filename = isset($download_info['filename']) && is_string($download_info['filename']) ? $download_info['filename'] : '';
			$raw_mask = isset($download_info['mask']) && is_string($download_info['mask']) ? $download_info['mask'] : '';

			if (!headers_sent()) {
				$file = $this->resolveDownloadFile($filename);
				$streamed = false;

				if ($file !== null && is_readable($file)) {
					$handle = fopen($file, 'r');

					if ($handle !== false) {
						try {
							$stat = fstat($handle);

							if ($stat !== false && ($stat['mode'] & 0170000) === 0100000) {
								$mask = $this->sanitizeDownloadFilename($raw_mask, basename($file));

								header('Content-Type: application/octet-stream');
								header('Content-Description: File Transfer');
								header('X-Content-Type-Options: nosniff');
								header('Content-Disposition: attachment; filename="' . $mask . '"');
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

								$streamed = true;
							}
						} finally {
							fclose($handle);
						}
					}
				}

				if ($streamed) {
					$this->model_account_download->addReport($download_id, oc_get_ip());

					exit();
				}

				$display_name = $this->sanitizeDisplayFilename($filename);

				http_response_code(404);
				header('Content-Type: text/html; charset=utf-8');
				header('X-Content-Type-Options: nosniff');

				exit(htmlspecialchars(sprintf($this->language->get('error_not_found'), $display_name), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
			} else {
				exit(htmlspecialchars($this->language->get('error_headers_sent'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
			}
		} else {
			$this->response->redirect($this->url->link('account/download', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token'], true));
		}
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
	 * @param string $mask
	 * @param string $fallback
	 *
	 * @return string
	 */
	private function sanitizeDownloadFilename(string $mask, string $fallback): string {
		$candidates = [
			html_entity_decode($mask, ENT_QUOTES, 'UTF-8'),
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
	 * Sanitize Display Filename
	 *
	 * @param string $filename
	 *
	 * @return string
	 */
	private function sanitizeDisplayFilename(string $filename): string {
		$name = basename(str_replace('\\', '/', $filename));
		$sanitized = preg_replace('/[\x00-\x1f\x7f]+/', '', $name);

		return $sanitized !== null ? $sanitized : '';
	}
}
