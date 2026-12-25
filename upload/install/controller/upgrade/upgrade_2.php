<?php
namespace Opencart\Install\Controller\Upgrade;
/**
 * Class Upgrade2
 *
 * @package Opencart\Install\Controller\Upgrade
 */
class Upgrade2 extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('upgrade/upgrade');

		$json = [];

		if (isset($this->request->get['version'])) {
			if (is_string($this->request->get['version'])) {
				$version = $this->request->get['version'];
			} else {
				$version = '';
				$json['error'] = $this->language->get('error_upgrade');
			}
		} else {
			$version = '';
		}

		if (isset($this->request->get['admin'])) {
			$admin = is_string($this->request->get['admin']) ? rtrim($this->request->get['admin'], '/') : '';
		} else {
			$admin = 'admin';
		}

		if (isset($this->request->get['page'])) {
			$page = max(1, (int)$this->request->get['page']);
		} else {
			$page = 1;
		}

		if (!$json && !preg_match('/^[a-zA-Z0-9_-]+\z/', $admin)) {
			$json['error'] = sprintf($this->language->get('error_admin'), $admin);
		}

		if (!$json && $version !== '' && !preg_match('/^\d+\.\d+\.\d+\.\d+\z/', $version)) {
			$json['error'] = $this->language->get('error_upgrade');
		}

		$total = 0;
		$limit = 200;
		$end = 0;
		$file = '';

		if (!$json && $version !== '') {
			// Get directory constants
			$config = [];

			if (is_file(DIR_OPENCART . 'config.php')) {
				$lines = file(DIR_OPENCART . 'config.php');

				if (is_array($lines)) {
					foreach ($lines as $line) {
						if (preg_match('/define\(\'(.*)\',\s+\'(.*)\'\)/', $line, $match, PREG_OFFSET_CAPTURE)) {
							$config[$match[1][0]] = $match[2][0];
						}
					}
				}
			}

			$file = DIR_DOWNLOAD . 'opencart-' . $version . '.zip';
			$real_download = realpath(DIR_DOWNLOAD);
			$real_file = is_file($file) ? realpath($file) : false;

			if ($real_download === false || $real_file === false || !str_starts_with(str_replace('\\', '/', $real_file), rtrim(str_replace('\\', '/', $real_download), '/') . '/')) {
				$json['error'] = $this->language->get('error_upgrade');
			} else {
				// Unzip the files
				$zip = new \ZipArchive();

				if ($zip->open($real_file, \ZipArchive::RDONLY) === true) {
					$total = $zip->numFiles;

					$start = ($page - 1) * $limit;
					$end = min($total, $start + $limit);

					$remove = 'opencart-' . $version . '/upload/';

					try {
						// Check if any of the files already exist.
						for ($i = $start; $i < $end; $i++) {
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

							if (str_starts_with($destination, 'install/')) {
								continue;
							}

							// Default copy location
							$base = DIR_OPENCART;

							// Fixes admin folder being under a different name
							if (str_starts_with($destination, 'admin/')) {
								$destination = $admin . '/' . substr($destination, 6);
							}

							// We need to use a different path for vendor folders.
							if (str_starts_with($destination, 'system/storage/') && isset($config['DIR_STORAGE'])) {
								$destination = substr($destination, 15);
								$base = $config['DIR_STORAGE'];

								if ($destination === '') {
									continue;
								}
							}

							$real_base = realpath($base);

							if ($real_base === false) {
								continue;
							}

							$real_base = rtrim(str_replace('\\', '/', $real_base), '/') . '/';

							$is_dir_entry = str_ends_with($destination, '/');
							$dir_part = $is_dir_entry ? rtrim($destination, '/') : dirname($destination);

							// Create parent directories step by step and ensure none escape $real_base
							$path = '';
							$contained = true;

							if ($dir_part !== '' && $dir_part !== '.') {
								foreach (explode('/', $dir_part) as $directory) {
									if ($directory === '' || $directory === '.') {
										continue;
									}

									$path = $path ? $path . '/' . $directory : $directory;
									$full_dir = $real_base . $path;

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

									if ($real_dir === false || !str_starts_with(rtrim(str_replace('\\', '/', $real_dir), '/') . '/', $real_base)) {
										$contained = false;

										break;
									}
								}
							}

							if (isset($json['error'])) {
								break;
							}

							if (!$contained || $is_dir_entry) {
								continue;
							}

							$target = $real_base . $destination;
							$real_parent = realpath(dirname($target));

							if ($real_parent === false || !str_starts_with(rtrim(str_replace('\\', '/', $real_parent), '/') . '/', $real_base) || is_link($target) || is_dir($target)) {
								continue;
							}

							$content = $zip->getFromIndex($i);

							if ($content === false) {
								$json['error'] = sprintf($this->language->get('error_copy'), $source, $path);

								break;
							}

							if (is_file($target)) {
								unlink($target);
							}

							if (file_put_contents($target, $content) === false) {
								$json['error'] = sprintf($this->language->get('error_copy'), $source, $path);

								break;
							}
						}
					} finally {
						$zip->close();
					}
				} else {
					$json['error'] = $this->language->get('error_unzip');
				}
			}
		}

		if (!$json) {
			$json['text'] = sprintf($this->language->get('text_patch'), 2, 2, 12);

			$url = '';

			if ($version !== '') {
				$url .= '&version=' . urlencode($version);
			}

			if (isset($this->request->get['admin'])) {
				$url .= '&admin=' . urlencode($admin);
			}

			if ($end < $total) {
				$json['next'] = $this->url->link('upgrade/upgrade_2', $url . '&page=' . ($page + 1), true);
			} else {
				$json['next'] = $this->url->link('upgrade/upgrade_3', $url, true);

				if ($version !== '' && is_file($file)) {
					unlink($file);
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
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
