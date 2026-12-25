<?php
namespace Opencart\Admin\Controller\Common;
/**
 * Class File Manager
 *
 * Can be loaded using $this->load->controller('common/filemanager');
 *
 * @package Opencart\Admin\Controller\Common
 */
class FileManager extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('common/filemanager');

		$data['error_upload_size'] = sprintf($this->language->get('error_upload_size'), $this->config->get('config_file_max_size'));

		$data['config_file_max_size'] = (int)((float)$this->config->get('config_file_max_size') * 1024 * 1024);

		// Return the target ID for the file manager to set the value
		if (isset($this->request->get['target']) && is_string($this->request->get['target'])) {
			$data['target'] = $this->request->get['target'];
		} else {
			$data['target'] = '';
		}

		// Return the thumbnail for the file manager to show a thumbnail
		if (isset($this->request->get['thumb']) && is_string($this->request->get['thumb'])) {
			$data['thumb'] = $this->request->get['thumb'];
		} else {
			$data['thumb'] = '';
		}

		if (isset($this->request->get['ckeditor']) && is_string($this->request->get['ckeditor'])) {
			$data['ckeditor'] = $this->request->get['ckeditor'];
		} else {
			$data['ckeditor'] = '';
		}

		$data['user_token'] = $this->session->data['user_token'];

		$this->response->setOutput($this->load->view('common/filemanager', $data));
	}

	/**
	 * List
	 *
	 * @return void
	 */
	public function list(): void {
		$this->load->language('common/filemanager');

		$real_base = $this->getRealBase();

		// Make sure we have the correct directory
		$raw_directory = '';

		if (isset($this->request->get['directory']) && is_string($this->request->get['directory'])) {
			$raw_directory = html_entity_decode($this->request->get['directory'], ENT_QUOTES, 'UTF-8');
		}

		$directory = null;
		$current_directory = '';

		if ($real_base !== null) {
			$directory = $this->resolveContainedPath($real_base, $raw_directory, true, true);

			if ($directory === null) {
				$directory = $real_base;
			}

			$current_directory = trim(substr($directory, strlen($real_base)), '/');
		}

		if (isset($this->request->get['filter_name']) && is_string($this->request->get['filter_name'])) {
			$decoded_filter = html_entity_decode($this->request->get['filter_name'], ENT_QUOTES, 'UTF-8');

			if (preg_match('/[\x00-\x1f\x7f]/', $decoded_filter) === 1) {
				$raw_filter_name = '';
				$filter_name = '';
			} else {
				$raw_filter_name = $this->request->get['filter_name'];
				$filter_name = basename(str_replace('\\', '/', $decoded_filter));
			}
		} else {
			$raw_filter_name = '';
			$filter_name = '';
		}

		$filter_case = (isset($this->request->get['filter_case']) && is_scalar($this->request->get['filter_case'])) ? (bool)$this->request->get['filter_case'] : true;

		if (isset($this->request->get['page']) && is_scalar($this->request->get['page'])) {
			$page = max(1, (int)$this->request->get['page']);
		} else {
			$page = 1;
		}

		$target = (isset($this->request->get['target']) && is_string($this->request->get['target'])) ? $this->request->get['target'] : '';
		$thumb = (isset($this->request->get['thumb']) && is_string($this->request->get['thumb'])) ? $this->request->get['thumb'] : '';
		$ckeditor = (isset($this->request->get['ckeditor']) && is_string($this->request->get['ckeditor'])) ? $this->request->get['ckeditor'] : '';

		$allowed = [
			'.ico',
			'.jpg',
			'.jpeg',
			'.png',
			'.gif',
			'.webp'
		];

		$directories = [];
		$files = [];

		$filter_pattern = '';

		if ($filter_name !== '') {
			$collapsed_filter = (string)preg_replace('/\*+/', '*', $filter_name);
			$filter_pattern = '~' . str_replace(['\*', '\?'], ['.*', '.'], preg_quote($collapsed_filter, '~')) . '~' . ($filter_case ? '' : 'i');
		}

		// Get directories and files
		$paths = [];

		if ($real_base !== null) {
			$entries = @scandir($directory);

			if ($entries !== false) {
				$paths = array_diff($entries, ['..', '.']);
			}

			foreach ($paths as $value) {
				if ($value === '' || str_starts_with($value, '.')) {
					continue;
				}

				if ($filter_pattern !== '' && preg_match($filter_pattern, $value) !== 1) {
					continue;
				}

				$entry = $directory . $value;

				if (is_link($entry)) {
					continue;
				}

				$real_entry = realpath($entry);

				if ($real_entry === false) {
					continue;
				}

				$path = rtrim(str_replace('\\', '/', $real_entry), '/');

				if (!str_starts_with($path . '/', $real_base) || $path === rtrim($real_base, '/')) {
					continue;
				}

				if (is_dir($path)) {
					$directories[] = $path;
				} elseif (is_file($path)) {
					$ext_pos = strrpos($value, '.');

					if ($ext_pos !== false && $ext_pos > 0 && in_array(strtolower(substr($value, $ext_pos)), $allowed, true)) {
						$files[] = $path;
					}
				}
			}
		}

		$total = count($files) + count($directories);
		$limit = 16;
		$start = ($page - 1) * $limit;

		$data['directories'] = [];

		// Image
		$data['images'] = [];

		$this->load->model('tool/image');

		if ($paths && $real_base !== null) {
			$url = '';

			if ($target !== '') {
				$url .= '&target=' . urlencode($target);
			}

			if ($thumb !== '') {
				$url .= '&thumb=' . urlencode($thumb);
			}

			if ($ckeditor !== '') {
				$url .= '&ckeditor=' . urlencode($ckeditor);
			}

			// Split the array based on current page number and max number of items per page of 10
			foreach (array_slice(array_merge($directories, $files), $start, $limit) as $path) {
				if (str_starts_with($path . '/', $real_base)) {
					$name = basename($path);
					$relative = oc_substr($path, oc_strlen($real_base));

					if (is_dir($path)) {
						$data['directories'][] = [
							'name' => $name,
							'path' => $relative . '/',
							'href' => $this->url->link('common/filemanager.list', 'user_token=' . $this->session->data['user_token'] . '&directory=' . urlencode($relative) . $url)
						];
					} elseif (is_file($path)) {
						$data['images'][] = [
							'name'  => $name,
							'path'  => $relative,
							'href'  => HTTP_CATALOG . 'image/catalog/' . $relative,
							'thumb' => $this->model_tool_image->resize('catalog/' . $relative, $this->config->get('config_image_default_width'), $this->config->get('config_image_default_height'))
						];
					}
				}
			}
		}

		$data['directory'] = htmlspecialchars($current_directory, ENT_COMPAT, 'UTF-8');
		$data['filter_name'] = $raw_filter_name;
		$data['filter_case'] = $filter_case;

		// Parent
		$url = '';

		if ($current_directory !== '') {
			$pos = strrpos($current_directory, '/');

			if ($pos !== false) {
				$url .= '&directory=' . urlencode(substr($current_directory, 0, $pos));
			}
		}

		if ($target !== '') {
			$url .= '&target=' . urlencode($target);
		}

		if ($thumb !== '') {
			$url .= '&thumb=' . urlencode($thumb);
		}

		if ($ckeditor !== '') {
			$url .= '&ckeditor=' . urlencode($ckeditor);
		}

		$data['parent'] = $this->url->link('common/filemanager.list', 'user_token=' . $this->session->data['user_token'] . $url);

		// Refresh
		$url = '';

		if ($current_directory !== '') {
			$url .= '&directory=' . urlencode($current_directory);
		}

		if ($raw_filter_name !== '') {
			$url .= '&filter_name=' . urlencode(html_entity_decode($raw_filter_name, ENT_QUOTES, 'UTF-8'));
		}

		$url .= '&filter_case=' . (int)$filter_case;

		if ($target !== '') {
			$url .= '&target=' . urlencode($target);
		}

		if ($thumb !== '') {
			$url .= '&thumb=' . urlencode($thumb);
		}

		if ($ckeditor !== '') {
			$url .= '&ckeditor=' . urlencode($ckeditor);
		}

		if (isset($this->request->get['page']) && is_scalar($this->request->get['page'])) {
			$url .= '&page=' . $page;
		}

		$data['refresh'] = $this->url->link('common/filemanager.list', 'user_token=' . $this->session->data['user_token'] . $url);

		$url = '';

		if ($current_directory !== '') {
			$url .= '&directory=' . urlencode($current_directory);
		}

		if ($raw_filter_name !== '') {
			$url .= '&filter_name=' . urlencode(html_entity_decode($raw_filter_name, ENT_QUOTES, 'UTF-8'));
		}

		$url .= '&filter_case=' . (int)$filter_case;

		if ($target !== '') {
			$url .= '&target=' . urlencode($target);
		}

		if ($thumb !== '') {
			$url .= '&thumb=' . urlencode($thumb);
		}

		if ($ckeditor !== '') {
			$url .= '&ckeditor=' . urlencode($ckeditor);
		}

		// Get total number of files and directories
		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('common/filemanager.list', 'user_token=' . $this->session->data['user_token'] . $url . '&page={page}')
		]);

		$this->response->setOutput($this->load->view('common/filemanager_list', $data));
	}

	/**
	 * Upload
	 *
	 * @return void
	 */
	public function upload(): void {
		$this->load->language('common/filemanager');

		$json = [];

		// Check user has permission
		if (!$this->user->hasPermission('modify', 'common/filemanager')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$real_base = $this->getRealBase();
		$directory = null;

		if (!$json) {
			if ($real_base === null) {
				$json['error'] = $this->language->get('error_directory');
			} elseif (isset($this->request->get['directory'])) {
				if (is_string($this->request->get['directory'])) {
					$raw_directory = html_entity_decode($this->request->get['directory'], ENT_QUOTES, 'UTF-8');
					$directory = $this->resolveContainedPath($real_base, $raw_directory, true, true);
				}

				if ($directory === null) {
					$json['error'] = $this->language->get('error_directory');
				}
			} else {
				$directory = $real_base;
			}
		}

		if (!$json && $directory !== null) {
			// Check if multiple files are uploaded or just one
			$files = [];

			if (
				!empty($this->request->files['file']['name'])
				&& is_array($this->request->files['file']['name'])
				&& isset($this->request->files['file']['type'], $this->request->files['file']['tmp_name'], $this->request->files['file']['error'], $this->request->files['file']['size'])
				&& is_array($this->request->files['file']['type'])
				&& is_array($this->request->files['file']['tmp_name'])
				&& is_array($this->request->files['file']['error'])
				&& is_array($this->request->files['file']['size'])
			) {
				foreach (array_keys($this->request->files['file']['name']) as $key) {
					if (
						!isset($this->request->files['file']['name'][$key], $this->request->files['file']['type'][$key], $this->request->files['file']['tmp_name'][$key], $this->request->files['file']['error'][$key], $this->request->files['file']['size'][$key])
						|| !is_string($this->request->files['file']['name'][$key])
						|| !is_string($this->request->files['file']['type'][$key])
						|| !is_string($this->request->files['file']['tmp_name'][$key])
						|| !is_scalar($this->request->files['file']['error'][$key])
						|| !is_scalar($this->request->files['file']['size'][$key])
					) {
						$json['error'] = $this->language->get('error_upload');

						break;
					}

					$files[] = [
						'name'     => $this->request->files['file']['name'][$key],
						'type'     => $this->request->files['file']['type'][$key],
						'tmp_name' => $this->request->files['file']['tmp_name'][$key],
						'error'    => (int)$this->request->files['file']['error'][$key],
						'size'     => (int)$this->request->files['file']['size'][$key]
					];
				}
			} else {
				$json['error'] = $this->language->get('error_upload');
			}

			if (!$json && !$files) {
				$json['error'] = $this->language->get('error_upload');
			}

			$allowed_types = [
				'ico'  => [IMAGETYPE_ICO],
				'jpg'  => [IMAGETYPE_JPEG],
				'jpeg' => [IMAGETYPE_JPEG],
				'png'  => [IMAGETYPE_PNG],
				'gif'  => [IMAGETYPE_GIF],
				'webp' => [IMAGETYPE_WEBP]
			];

			$allowed_mimes = [
				'ico'  => ['image/x-icon', 'image/vnd.microsoft.icon'],
				'jpg'  => ['image/jpeg', 'image/pjpeg'],
				'jpeg' => ['image/jpeg', 'image/pjpeg'],
				'png'  => ['image/png', 'image/x-png'],
				'gif'  => ['image/gif'],
				'webp' => ['image/webp']
			];

			$max_size_bytes = (int)((float)$this->config->get('config_file_max_size') * 1024 * 1024);

			$validated = [];

			if (!$json) {
				foreach ($files as $file) {
					// Return any PHP upload error before inspecting tmp_name
					if ($file['error'] != UPLOAD_ERR_OK) {
						$error_key = 'error_upload_' . $file['error'];
						$error_message = $this->language->get($error_key);
						$json['error'] = ($error_message !== $error_key) ? $error_message : $this->language->get('error_upload');

						break;
					}

					if ($file['tmp_name'] === '' || str_contains($file['tmp_name'], "\0") || is_link($file['tmp_name']) || !is_file($file['tmp_name'])) {
						$json['error'] = $this->language->get('error_upload');

						break;
					}

					// Enforce configured max upload size server-side
					$file_size = filesize($file['tmp_name']);

					if ($file_size === false) {
						$json['error'] = $this->language->get('error_upload');

						break;
					}

					if ($max_size_bytes > 0 && $file_size > $max_size_bytes) {
						$json['error'] = sprintf($this->language->get('error_upload_size'), $this->config->get('config_file_max_size'));

						break;
					}

					// Sanitize and validate the filename
					$raw_name = html_entity_decode($file['name'], ENT_QUOTES, 'UTF-8');

					if (preg_match('/[\x00-\x1f\x7f]/', $raw_name) === 1) {
						$json['error'] = $this->language->get('error_filename');

						break;
					}

					$filename = trim((string)preg_replace('/[\/\\\?%*:|"<>]/', '', basename(str_replace('\\', '/', $raw_name))));

					// Validate the filename length and disallow dotfiles or parent traversal tokens
					if (!oc_validate_length($filename, 4, 255) || str_starts_with($filename, '.') || str_contains($filename, '..')) {
						$json['error'] = $this->language->get('error_filename');

						break;
					}

					// Allowed file extension types
					$ext_pos = strrpos($filename, '.');
					$extension = ($ext_pos !== false && $ext_pos > 0) ? strtolower(substr($filename, $ext_pos + 1)) : '';

					if (!isset($allowed_types[$extension])) {
						$json['error'] = $this->language->get('error_file_type');

						break;
					}

					// Allowed file mime types matching the extension
					if (!in_array(strtolower($file['type']), $allowed_mimes[$extension], true)) {
						$json['error'] = $this->language->get('error_file_type');

						break;
					}

					// Verify real image content matches the extension
					$image_info = @getimagesize($file['tmp_name']);

					if ($image_info === false || !in_array($image_info[2], $allowed_types[$extension], true)) {
						$json['error'] = $this->language->get('error_file_type');

						break;
					}

					$target = $directory . $filename;

					if (is_link($target) || is_dir($target)) {
						$json['error'] = $this->language->get('error_exists');

						break;
					}

					$validated[] = [
						'tmp_name' => $file['tmp_name'],
						'target'   => $target
					];
				}
			}

			if (!$json) {
				foreach ($validated as $item) {
					if (!move_uploaded_file($item['tmp_name'], $item['target'])) {
						$json['error'] = $this->language->get('error_upload');

						break;
					}
				}
			}
		}

		if (!$json) {
			$json['success'] = $this->language->get('text_uploaded');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Folder
	 *
	 * @return void
	 */
	public function folder(): void {
		$this->load->language('common/filemanager');

		$json = [];

		// Check user has permission
		if (!$this->user->hasPermission('modify', 'common/filemanager')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$real_base = $this->getRealBase();
		$directory = null;

		if (!$json) {
			if ($real_base === null) {
				$json['error'] = $this->language->get('error_directory');
			} elseif (isset($this->request->get['directory'])) {
				if (is_string($this->request->get['directory'])) {
					$raw_directory = html_entity_decode($this->request->get['directory'], ENT_QUOTES, 'UTF-8');
					$directory = $this->resolveContainedPath($real_base, $raw_directory, true, true);
				}

				if ($directory === null) {
					$json['error'] = $this->language->get('error_directory');
				}
			} else {
				$directory = $real_base;
			}
		}

		$folder = '';

		if (!$json) {
			if (isset($this->request->post['folder']) && is_string($this->request->post['folder'])) {
				$raw_folder = html_entity_decode($this->request->post['folder'], ENT_QUOTES, 'UTF-8');

				if (preg_match('/[\x00-\x1f\x7f]/', $raw_folder) === 1) {
					$json['error'] = $this->language->get('error_folder');
				} else {
					// Sanitize the folder name
					$folder = trim((string)preg_replace('/[\/\\\?%*&:|"<>]/', '', basename(str_replace('\\', '/', $raw_folder))));
				}
			}

			// Validate the folder name length and disallow dotfiles or parent traversal tokens
			if (!$json && (!oc_validate_length($folder, 3, 128) || str_starts_with($folder, '.') || str_contains($folder, '..'))) {
				$json['error'] = $this->language->get('error_folder');
			}
		}

		if (!$json && $directory !== null) {
			$target = $directory . $folder;

			if (is_link($target) || file_exists($target)) {
				$json['error'] = $this->language->get('error_exists');
			} elseif (!@mkdir($target, 0755)) {
				$json['error'] = $this->language->get('error_directory');
			} else {
				@touch($target . '/index.html');

				$json['success'] = $this->language->get('text_directory');
			}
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
		$this->load->language('common/filemanager');

		$json = [];

		// Check user has permission
		if (!$this->user->hasPermission('modify', 'common/filemanager')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$paths = [];

		if (!$json && isset($this->request->post['path'])) {
			if (is_array($this->request->post['path'])) {
				$paths = $this->request->post['path'];
			} else {
				$json['error'] = $this->language->get('error_delete');
			}
		}

		$real_base = $this->getRealBase();
		$targets = [];

		// Loop through each path to run validations
		if (!$json && $paths) {
			if ($real_base === null) {
				$json['error'] = $this->language->get('error_delete');
			} else {
				foreach ($paths as $path) {
					if (!is_string($path)) {
						$json['error'] = $this->language->get('error_delete');

						break;
					}

					// Convert any html encoded characters.
					$decoded_path = html_entity_decode($path, ENT_QUOTES, 'UTF-8');
					$resolved = $this->resolveContainedPath($real_base, $decoded_path, false, false);

					if ($resolved === null) {
						$json['error'] = $this->language->get('error_delete');

						break;
					}

					$targets[] = $resolved;
				}
			}
		}

		if (!$json) {
			// Loop through each validated target
			foreach ($targets as $target) {
				$files = [];

				// Make path into an array
				$directory = [$target];

				// While the path array is still populated keep looping through
				while ($directory) {
					$next = array_shift($directory);

					if (!is_link($next) && is_dir($next)) {
						$entries = @scandir($next);

						if ($entries !== false) {
							foreach (array_diff($entries, ['..', '.']) as $file) {
								// If directory add to path array
								$directory[] = $next . '/' . $file;
							}
						}
					}

					// Add the file to the files to be deleted array
					$files[] = $next;
				}

				// Delete children before parent directories without following symlinks
				foreach (array_reverse($files) as $file) {
					if (is_link($file)) {
						if (!@unlink($file) && is_dir($file)) {
							@rmdir($file);
						}
					} elseif (is_file($file)) {
						@unlink($file);
					} elseif (is_dir($file)) {
						@rmdir($file);
					}
				}

				clearstatcache(true, $target);

				if (is_link($target) || file_exists($target)) {
					$json['error'] = $this->language->get('error_delete');

					break;
				}
			}

			if (!$json) {
				$json['success'] = $this->language->get('text_delete');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Get Real Base
	 *
	 * @return string|null
	 */
	private function getRealBase(): ?string {
		$real_base = realpath(DIR_IMAGE . 'catalog/');

		if ($real_base === false || !is_dir($real_base)) {
			return null;
		}

		return rtrim(str_replace('\\', '/', $real_base), '/') . '/';
	}

	/**
	 * Resolve Contained Path
	 *
	 * @param string $real_base
	 * @param string $relative
	 * @param bool   $allow_root
	 * @param bool   $require_dir
	 *
	 * @return string|null
	 */
	private function resolveContainedPath(string $real_base, string $relative, bool $allow_root, bool $require_dir): ?string {
		if (preg_match('/[\x00-\x1f\x7f]/', $relative) === 1) {
			return null;
		}

		$normalized = trim(str_replace('\\', '/', $relative), '/');

		if ($normalized === '') {
			return $allow_root ? $real_base : null;
		}

		$base_no_slash = rtrim($real_base, '/');
		$current = $base_no_slash;

		foreach (explode('/', $normalized) as $segment) {
			if ($segment === '') {
				continue;
			}

			if ($segment === '.' || $segment === '..') {
				return null;
			}

			$current .= '/' . $segment;

			if (is_link($current)) {
				return null;
			}
		}

		$real_path = realpath($current);

		if ($real_path === false) {
			return null;
		}

		$real_path_norm = rtrim(str_replace('\\', '/', $real_path), '/');

		if (!str_starts_with($real_path_norm . '/', $real_base)) {
			return null;
		}

		if (!$allow_root && $real_path_norm === $base_no_slash) {
			return null;
		}

		if ($require_dir) {
			if (!is_dir($real_path)) {
				return null;
			}

			return $real_path_norm . '/';
		}

		return $real_path_norm;
	}
}
