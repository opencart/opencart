<?php
class ControllerMarketplaceInstall extends Controller {
	public function install() {
		$this->load->language('marketplace/install');

		$json = array();
			
		if (isset($this->request->get['extension_install_id'])) {
			$extension_install_id = (int)$this->request->get['extension_install_id'];
		} else {
			$extension_install_id = 0;
		}
			
		if (!$this->user->hasPermission('modify', 'marketplace/install')) {
			$json['error'] = $this->language->get('error_permission');
		}

		// Make sure the file name is stored in the session.
		if (!isset($this->session->data['install']) || !is_string($this->session->data['install']) || !preg_match('/^[A-Za-z0-9_-]+$/D', $this->session->data['install'])) {
			$json['error'] = $this->language->get('error_file');
		} else {
			$install_file = DIR_UPLOAD . $this->session->data['install'] . '.tmp';

			if (is_link($install_file) || !is_file($install_file)) {
				$json['error'] = $this->language->get('error_file');
			}
		}

		if (!$json) {
			$json['text'] = $this->language->get('text_unzip');

			$json['next'] = str_replace('&amp;', '&', $this->url->link('marketplace/install/unzip', 'user_token=' . $this->session->data['user_token'] . '&extension_install_id=' . $extension_install_id, true));
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function unzip() {
		$this->load->language('marketplace/install');

		$json = array();

		if (isset($this->request->get['extension_install_id'])) {
			$extension_install_id = (int)$this->request->get['extension_install_id'];
		} else {
			$extension_install_id = 0;
		}
		
		if (!$this->user->hasPermission('modify', 'marketplace/install')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->session->data['install']) || !is_string($this->session->data['install']) || !preg_match('/^[A-Za-z0-9_-]+$/D', $this->session->data['install'])) {
			$json['error'] = $this->language->get('error_file');
		} else {
			$file = DIR_UPLOAD . $this->session->data['install'] . '.tmp';

			if (is_link($file) || !is_file($file)) {
				$json['error'] = $this->language->get('error_file');
			}
		}
		
		// Sanitize the filename
		if (!$json) {
			$file = DIR_UPLOAD . $this->session->data['install'] . '.tmp';

			// Safely unzip the files (blocks Zip Slip, symlinks, duplicate entries, and archive bombs)
			if (!Archive::extractZip($file, DIR_UPLOAD . 'tmp-' . $this->session->data['install'])) {
				$json['error'] = $this->language->get('error_unzip');
				unset($this->session->data['install']);
			}

			// Remove Zip
			if (!is_link($file) && is_file($file)) {
				unlink($file);
			}

			if (!$json) {
				$json['text'] = $this->language->get('text_move');

				$json['next'] = str_replace('&amp;', '&', $this->url->link('marketplace/install/move', 'user_token=' . $this->session->data['user_token'] . '&extension_install_id=' . $extension_install_id, true));
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function move() {
		$this->load->language('marketplace/install');
		
		$json = array();

		if (isset($this->request->get['extension_install_id'])) {
			$extension_install_id = (int)$this->request->get['extension_install_id'];
		} else {
			$extension_install_id = 0;
		}

		if (!$this->user->hasPermission('modify', 'marketplace/install')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->session->data['install']) || !is_string($this->session->data['install']) || !preg_match('/^[A-Za-z0-9_-]+$/D', $this->session->data['install'])) {
			$json['error'] = $this->language->get('error_directory');
		} else {
			$tmp_root = DIR_UPLOAD . 'tmp-' . $this->session->data['install'];

			if (is_link($tmp_root) || !is_dir($tmp_root)) {
				$json['error'] = $this->language->get('error_directory');
			}
		}

		if (!$json) {
			$directory = DIR_UPLOAD . 'tmp-' . $this->session->data['install'] . '/';
		
			if (is_dir($directory . 'upload/') && !is_link($directory . 'upload')) {
				$files = array();
	
				// Get a list of files ready to upload
				$path = array($directory . 'upload/*');
	
				while (count($path) != 0) {
					$next = array_shift($path);
	
					foreach ((array)glob($next) as $file) {
						if (!is_link($file) && is_dir($file)) {
							$path[] = $file . '/*';
						}
	
						$files[] = $file;
					}
				}
	
				$allowed = $this->getAllowedInstallPrefixes();
	
				// First we need to do some checks
				foreach ($files as $file) {
					if (is_link($file)) {
						$json['error'] = sprintf($this->language->get('error_allowed'), basename($file));

						break;
					}

					$destination = str_replace('\\', '/', substr($file, strlen($directory . 'upload/')));
					$is_dir = is_dir($file);

					if (!Archive::isAllowedInstallPath($destination, $is_dir, $allowed)) {
						$json['error'] = sprintf($this->language->get('error_allowed'), $destination);

						break;
					}

					list($target_path, $base_dir) = $this->resolveInstallPath($destination);

					if ($target_path === '' || !Archive::isPathWithin($target_path, $base_dir)) {
						$json['error'] = sprintf($this->language->get('error_allowed'), $destination);

						break;
					}
				}
				
				if (!$json) {
					$this->load->model('setting/extension');
	
					foreach ($files as $file) {
						if (is_link($file)) {
							continue;
						}

						$destination = str_replace('\\', '/', substr($file, strlen($directory . 'upload/')));
						list($path, $base_dir) = $this->resolveInstallPath($destination);

						if ($path === '' || !Archive::isPathWithin($path, $base_dir)) {
							continue;
						}
	
						if (is_dir($file) && !is_dir($path)) {
							if (mkdir($path, 0755)) {
								$this->model_setting_extension->addExtensionPath($extension_install_id, $destination);
							}
						}
	
						if (!is_link($file) && is_file($file)) {
							if (rename($file, $path)) {
								$this->model_setting_extension->addExtensionPath($extension_install_id, $destination);
							}
						}
					}
				}
			}
		}

		if (!$json) {
			$json['text'] = $this->language->get('text_xml');

			$json['next'] = str_replace('&amp;', '&', $this->url->link('marketplace/install/xml', 'user_token=' . $this->session->data['user_token'] . '&extension_install_id=' . $extension_install_id, true));
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function xml() {
		$this->load->language('marketplace/install');

		$json = array();
		
		if (isset($this->request->get['extension_install_id'])) {
			$extension_install_id = (int)$this->request->get['extension_install_id'];
		} else {
			$extension_install_id = 0;
		}

		if (!$this->user->hasPermission('modify', 'marketplace/install')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->session->data['install']) || !is_string($this->session->data['install']) || !preg_match('/^[A-Za-z0-9_-]+$/D', $this->session->data['install'])) {
			$json['error'] = $this->language->get('error_directory');
		} else {
			$tmp_root = DIR_UPLOAD . 'tmp-' . $this->session->data['install'];

			if (is_link($tmp_root) || !is_dir($tmp_root)) {
				$json['error'] = $this->language->get('error_directory');
			}
		}

		if (!$json) {
			$file = DIR_UPLOAD . 'tmp-' . $this->session->data['install'] . '/install.xml';

			if (is_file($file) && !is_link($file)) {
				$this->load->model('setting/modification');
				
				// If xml file just put it straight into the DB
				$xml = file_get_contents($file);
	
				if ($xml) {
					try {
						$dom = Archive::loadSafeXml($xml);
	
						$name = $dom->getElementsByTagName('name')->item(0);
	
						if ($name) {
							$name = $name->nodeValue;
						} else {
							$name = '';
						}
	
						$code = $dom->getElementsByTagName('code')->item(0);
	
						if ($code) {
							$code = $code->nodeValue;
	
							// Check to see if the modification is already installed or not.
							$modification_info = $this->model_setting_modification->getModificationByCode($code);
	
							if ($modification_info) {
								$this->model_setting_modification->deleteModification($modification_info['modification_id']);
							}
						} else {
							$json['error'] = $this->language->get('error_code');
						}
	
						$author = $dom->getElementsByTagName('author')->item(0);
	
						if ($author) {
							$author = $author->nodeValue;
						} else {
							$author = '';
						}
	
						$version = $dom->getElementsByTagName('version')->item(0);
	
						if ($version) {
							$version = $version->nodeValue;
						} else {
							$version = '';
						}
	
						$link = $dom->getElementsByTagName('link')->item(0);
	
						if ($link) {
							$link = $link->nodeValue;
						} else {
							$link = '';
						}
	
						if (!$json) {
							
							
							$modification_data = array(
								'extension_install_id' => $extension_install_id,
								'name'                 => $name,
								'code'                 => $code,
								'author'               => $author,
								'version'              => $version,
								'link'                 => $link,
								'xml'                  => $xml,
								'status'               => 1
							);
	
							$this->model_setting_modification->addModification($modification_data);
						}
					} catch (Exception $exception) {
						$json['error'] = sprintf($this->language->get('error_exception'), $exception->getCode(), $exception->getMessage(), $exception->getFile(), $exception->getLine());
					}
				}
			}
		}

		if (!$json) {
			$json['text'] = $this->language->get('text_remove');

			$json['next'] = str_replace('&amp;', '&', $this->url->link('marketplace/install/remove', 'user_token=' . $this->session->data['user_token'], true));
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function remove() {
		$this->load->language('marketplace/install');

		$json = array();

		if (!$this->user->hasPermission('modify', 'marketplace/install')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!isset($this->session->data['install']) || !is_string($this->session->data['install']) || !preg_match('/^[A-Za-z0-9_-]+$/D', $this->session->data['install'])) {
			$json['error'] = $this->language->get('error_directory');
		}

		if (!$json) {
			$directory = DIR_UPLOAD . 'tmp-' . $this->session->data['install'];

			if (!is_link($directory) && is_dir($directory)) {
				Archive::removeDirectory($directory, array(), true);
			}

			$file = DIR_UPLOAD . $this->session->data['install'] . '.tmp';

			if (!is_link($file) && is_file($file)) {
				unlink($file);
			}

			unset($this->session->data['install']);

			$json['success'] = $this->language->get('text_success');
		}
		
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function uninstall() {
		$this->load->language('marketplace/install');

		$json = array();

		if (isset($this->request->get['extension_install_id'])) {
			$extension_install_id = (int)$this->request->get['extension_install_id'];
		} else {
			$extension_install_id = 0;
		}

		if (!$this->user->hasPermission('modify', 'marketplace/install')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('setting/extension');

			$allowed = $this->getAllowedInstallPrefixes();
			$results = $this->model_setting_extension->getExtensionPathsByExtensionInstallId($extension_install_id);

			rsort($results);

			foreach ($results as $result) {
				$source = '';
				$base_dir = '';
				$rel_path = isset($result['path']) ? (string)$result['path'] : '';

				// Only allow deleting paths strictly inside the allowed extension prefixes
				if (Archive::isAllowedInstallPath($rel_path, false, $allowed)) {
					list($source, $base_dir) = $this->resolveInstallPath($rel_path);
				}

				if ($source !== '' && Archive::isPathWithin($source, $base_dir)) {
					if (is_file($source) && !is_link($source)) {
						unlink($source);
					}

					if (is_dir($source) && !is_link($source)) {
						// Collect subdirectories without following symlinks
						$files = array();
						$path = array($source);

						while (count($path) != 0) {
							$next = array_shift($path);
							$entries = scandir($next);

							if ($entries === false) {
								continue;
							}

							foreach (array_diff($entries, array('.', '..')) as $file) {
								$file = $next . '/' . $file;

								if (!is_link($file) && is_dir($file)) {
									$path[] = $file;
								}

								$files[] = $file;
							}
						}

						rsort($files);

						foreach ($files as $file) {
							if (!is_link($file) && is_dir($file) && $this->isDirEmpty($file)) {
								rmdir($file);
							}
						}

						if (!is_link($source) && is_dir($source) && $this->isDirEmpty($source)) {
							rmdir($source);
						}
					}
				}

				$this->model_setting_extension->deleteExtensionPath($result['extension_path_id']);
			}

			// Remove the install
			$this->model_setting_extension->deleteExtensionInstall($extension_install_id);
			
			// Remove any xml modifications
			$this->load->model('setting/modification');

			$this->model_setting_modification->deleteModificationsByExtensionInstallId($extension_install_id);
			
			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}	
	private function getAllowedInstallPrefixes() {
		return array(
			'admin/controller/extension/',
			'admin/language/',
			'admin/model/extension/',
			'admin/view/image/',
			'admin/view/javascript/',
			'admin/view/stylesheet/',
			'admin/view/template/extension/',
			'catalog/controller/extension/',
			'catalog/language/',
			'catalog/model/extension/',
			'catalog/view/javascript/',
			'catalog/view/theme/',
			'system/config/',
			'system/library/',
			'image/catalog/'
		);
	}

	private function resolveInstallPath($destination) {
		if (substr($destination, 0, 6) == 'admin/') {
			return array(DIR_APPLICATION . substr($destination, 6), DIR_APPLICATION);
		}

		if (substr($destination, 0, 8) == 'catalog/') {
			return array(DIR_CATALOG . substr($destination, 8), DIR_CATALOG);
		}

		if (substr($destination, 0, 6) == 'image/') {
			return array(DIR_IMAGE . substr($destination, 6), DIR_IMAGE);
		}

		if (substr($destination, 0, 7) == 'system/') {
			return array(DIR_SYSTEM . substr($destination, 7), DIR_SYSTEM);
		}

		if ($destination == 'admin') {
			return array(rtrim(DIR_APPLICATION, '/\\'), DIR_APPLICATION);
		}

		if ($destination == 'catalog') {
			return array(rtrim(DIR_CATALOG, '/\\'), DIR_CATALOG);
		}

		if ($destination == 'image') {
			return array(rtrim(DIR_IMAGE, '/\\'), DIR_IMAGE);
		}

		if ($destination == 'system') {
			return array(rtrim(DIR_SYSTEM, '/\\'), DIR_SYSTEM);
		}

		return array('', '');
	}

	private function isDirEmpty($dir_name) {
		if (is_link($dir_name) || !is_dir($dir_name)) {
			return false;
		}

		$entries = scandir($dir_name);

		if ($entries === false) {
			return false;
		}

		foreach ($entries as $dir_file) {
			if (!in_array($dir_file, array('.', '..'))) {
				return false;
			}
		}

		return true;
	}
}
