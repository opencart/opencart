<?php
/*
Upgrade Process

1. Check for latest version

2. Download a copy of the latest version

3. Add and replace the files with the ones from latest version

4. Redirect to upgrade page
*/
namespace Opencart\Admin\Controller\Tool;
/**
 * Class Upgrade
 *
 * @package Opencart\Admin\Controller\Tool
 */
class Upgrade extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('tool/upgrade');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('tool/upgrade', 'user_token=' . $this->session->data['user_token'])
		];

		$data['current_version'] = VERSION;
		$data['upgrade'] = false;

		$curl = curl_init(OPENCART_SERVER . 'index.php?route=api/upgrade');

		curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($curl, CURLOPT_FORBID_REUSE, true);
		curl_setopt($curl, CURLOPT_FRESH_CONNECT, true);
		curl_setopt($curl, CURLOPT_FOLLOWLOCATION, true);
		curl_setopt($curl, CURLOPT_MAXREDIRS, 5);
		curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 10);
		curl_setopt($curl, CURLOPT_TIMEOUT, 30);
		curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
		curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
		$this->restrictCurlProtocols($curl, str_starts_with(OPENCART_SERVER, 'https://'));

		$response = curl_exec($curl);

		$status = curl_getinfo($curl, CURLINFO_HTTP_CODE);

		unset($curl);

		if ($response !== false && $status == 200) {
			$response_info = json_decode((string)$response, true);
		} else {
			$response_info = [];
		}

		if (is_array($response_info) && isset($response_info['version'], $response_info['date_added'], $response_info['log'])) {
			$data['latest_version'] = $response_info['version'];
			$data['date_added'] = date($this->language->get('date_format_short'), strtotime($response_info['date_added']));
			$data['log'] = nl2br($response_info['log']);

			if (!version_compare(VERSION, $response_info['version'], '>=')) {
				$data['upgrade'] = true;
			}
		} else {
			$data['latest_version'] = '';
			$data['date_added'] = '';
			$data['log'] = '';
		}

		// For testing
		//$data['latest_version'] = 'master';

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('tool/upgrade', $data));
	}

	/**
	 * Download
	 *
	 * @return void
	 */
	public function download(): void {
		$this->load->language('tool/upgrade');

		$json = [];

		if (isset($this->request->get['version']) && is_string($this->request->get['version'])) {
			$version = $this->request->get['version'];
		} else {
			$version = '';
		}

		if (!$this->user->hasPermission('modify', 'tool/upgrade')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!preg_match('/^\d+\.\d+\.\d+\.\d+\z/', $version) || version_compare($version, VERSION, '<')) {
			$json['error'] = $this->language->get('error_version');
		}

		if (!$json) {
			$file = DIR_DOWNLOAD . 'opencart-' . $version . '.zip';

			$handle = fopen($file, 'w');

			if ($handle === false) {
				$json['error'] = $this->language->get('error_download');
			} else {
				set_time_limit(0);

				$curl = curl_init('https://github.com/opencart/opencart/archive/' . $version . '.zip');

				curl_setopt($curl, CURLOPT_USERAGENT, 'OpenCart ' . VERSION);
				curl_setopt($curl, CURLOPT_FOLLOWLOCATION, true);
				curl_setopt($curl, CURLOPT_MAXREDIRS, 5);
				curl_setopt($curl, CURLOPT_FORBID_REUSE, true);
				curl_setopt($curl, CURLOPT_FRESH_CONNECT, true);
				curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 30);
				curl_setopt($curl, CURLOPT_TIMEOUT, 300);
				curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
				curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
				$this->restrictCurlProtocols($curl, true);
				curl_setopt($curl, CURLOPT_FILE, $handle);

				$result = curl_exec($curl);

				fclose($handle);

				$status = curl_getinfo($curl, CURLINFO_HTTP_CODE);

				if ($result === false || $status != 200) {
					if (is_file($file)) {
						unlink($file);
					}

					$json['error'] = $this->language->get('error_download');
				}

				unset($curl);
			}
		}

		if (!$json) {
			$json['text'] = $this->language->get('text_install');

			$json['next'] = $this->url->link('tool/upgrade.install', 'user_token=' . $this->session->data['user_token'] . '&version=' . urlencode($version), true);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Install
	 *
	 * @return void
	 */
	public function install(): void {
		$this->load->language('tool/upgrade');

		$json = [];

		if (isset($this->request->get['version']) && is_string($this->request->get['version'])) {
			$version = $this->request->get['version'];
		} else {
			$version = '';
		}

		if (!$this->user->hasPermission('modify', 'tool/upgrade')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$file = '';

		if (preg_match('/^\d+\.\d+\.\d+\.\d+\z/', $version) && version_compare($version, VERSION, '>')) {
			$file = DIR_DOWNLOAD . 'opencart-' . $version . '.zip';
			$real_download = realpath(DIR_DOWNLOAD);
			$real_file = is_file($file) ? realpath($file) : false;

			if ($real_download === false || $real_file === false || !str_starts_with(str_replace('\\', '/', $real_file), rtrim(str_replace('\\', '/', $real_download), '/') . '/')) {
				$json['error'] = $this->language->get('error_file');
			} else {
				$file = $real_file;
			}
		} else {
			$json['error'] = $this->language->get('error_version');
		}

		if (!$json) {
			$real_opencart = realpath(DIR_OPENCART);

			if ($real_opencart === false) {
				$json['error'] = sprintf($this->language->get('error_directory'), 'install');
			} else {
				$real_opencart = rtrim(str_replace('\\', '/', $real_opencart), '/') . '/';
				$install_root = $real_opencart . 'install/';

				// Unzip the files
				$zip = new \ZipArchive();

				if ($zip->open($file, \ZipArchive::RDONLY) === true) {
					$remove = 'opencart-' . $version . '/upload/';

					try {
						// Check if any of the files already exist.
						for ($i = 0; $i < $zip->numFiles; $i++) {
							$source = $zip->getNameIndex($i);

							if ($source === false || !str_starts_with($source, $remove)) {
								continue;
							}

							// Reject Unix symlinks and other non-regular/non-directory entries
							if (!$this->isSafeArchiveEntryType($zip, $i)) {
								continue;
							}

							// Only extract the contents of the upload folder
							$destination = str_replace('\\', '/', substr($source, strlen($remove)));

							// Reject empty, absolute, null-byte, or dot-segment traversal paths
							if (!$this->isSafeRelativePath($destination)) {
								continue;
							}

							if (!str_starts_with($destination, 'install/')) {
								continue;
							}

							$is_dir_entry = str_ends_with($destination, '/');
							$dir_part = $is_dir_entry ? rtrim($destination, '/') : dirname($destination);

							// Create directories step by step and ensure none traverse outside install/
							$path = '';
							$contained = true;

							foreach (explode('/', $dir_part) as $directory) {
								if ($directory === '' || $directory === '.') {
									continue;
								}

								$path = $path ? $path . '/' . $directory : $directory;
								$full_dir = $real_opencart . $path;

								if (is_link($full_dir)) {
									$contained = false;

									break;
								}

								if (!is_dir($full_dir) && !@mkdir($full_dir, 0777)) {
									$json['error'] = sprintf($this->language->get('error_directory'), $path);
									$contained = false;

									break;
								}

								$real_dir = realpath($full_dir);

								if ($real_dir === false || !str_starts_with(rtrim(str_replace('\\', '/', $real_dir), '/') . '/', $install_root)) {
									$contained = false;

									break;
								}
							}

							if (isset($json['error'])) {
								break;
							}

							if (!$contained || $is_dir_entry) {
								continue;
							}

							$target = $real_opencart . $destination;
							$real_parent = realpath(dirname($target));

							if ($real_parent === false || !str_starts_with(rtrim(str_replace('\\', '/', $real_parent), '/') . '/', $install_root) || is_link($target) || is_dir($target)) {
								continue;
							}

							$content = $zip->getFromIndex($i);

							if ($content === false) {
								$json['error'] = sprintf($this->language->get('error_copy'), $source, $destination);

								break;
							}

							if (is_file($target)) {
								unlink($target);
							}

							if (file_put_contents($target, $content) === false) {
								$json['error'] = sprintf($this->language->get('error_copy'), $source, $destination);

								break;
							}
						}
					} finally {
						$zip->close();
					}

					if (!$json) {
						$json['text'] = $this->language->get('text_patch');

						$json['next'] = HTTP_CATALOG . 'install/index.php?route=upgrade/upgrade_1&version=' . urlencode($version) . '&admin=' . urlencode(rtrim(substr(DIR_APPLICATION, strlen(DIR_OPENCART), -1)));
					}
				} else {
					$json['error'] = $this->language->get('error_unzip');
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Restrict cURL protocols so redirects cannot downgrade HTTPS requests or switch to non-HTTP schemes.
	 *
	 * @param \CurlHandle $curl
	 * @param bool        $https_only
	 *
	 * @return void
	 */
	private function restrictCurlProtocols(\CurlHandle $curl, bool $https_only): void {
		if (defined('CURLOPT_PROTOCOLS_STR') && defined('CURLOPT_REDIR_PROTOCOLS_STR')) {
			$protocols = $https_only ? 'https' : 'http,https';

			curl_setopt($curl, CURLOPT_PROTOCOLS_STR, $protocols);
			curl_setopt($curl, CURLOPT_REDIR_PROTOCOLS_STR, $protocols);
		} elseif (defined('CURLOPT_PROTOCOLS') && defined('CURLOPT_REDIR_PROTOCOLS')) {
			$protocols = $https_only ? CURLPROTO_HTTPS : (CURLPROTO_HTTP | CURLPROTO_HTTPS);

			curl_setopt($curl, CURLOPT_PROTOCOLS, $protocols);
			curl_setopt($curl, CURLOPT_REDIR_PROTOCOLS, $protocols);
		}
	}

	/**
	 * Check whether a ZIP entry is a regular file or directory (rejecting Unix symlinks and special files).
	 *
	 * @param \ZipArchive $zip
	 * @param int         $index
	 *
	 * @return bool
	 */
	private function isSafeArchiveEntryType(\ZipArchive $zip, int $index): bool {
		$opsys = 0;
		$attr = 0;

		if ($zip->getExternalAttributesIndex($index, $opsys, $attr) && $opsys === \ZipArchive::OPSYS_UNIX) {
			$mode = ($attr >> 16) & 0170000;

			if ($mode !== 0 && $mode !== 0100000 && $mode !== 0040000) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Check whether a normalized archive path is strictly relative without null bytes or dot-segment traversal.
	 *
	 * @param string $path
	 *
	 * @return bool
	 */
	private function isSafeRelativePath(string $path): bool {
		if ($path === '' || str_starts_with($path, '/') || str_contains($path, "\0")) {
			return false;
		}

		foreach (explode('/', rtrim($path, '/')) as $segment) {
			if ($segment === '' || $segment === '.' || $segment === '..') {
				return false;
			}
		}

		return true;
	}
}
