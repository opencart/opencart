<?php
namespace Opencart\Admin\Controller\Marketplace;
/**
 * Class Modification
 *
 * @package Opencart\Admin\Controller\Marketplace
 */
class Modification extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('marketplace/modification');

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
			'href' => $this->url->link('marketplace/modification', 'user_token=' . $this->session->data['user_token'] . $url)
		];

		$data['delete'] = $this->url->link('marketplace/modification.delete', 'user_token=' . $this->session->data['user_token']);
		$data['download'] = $this->url->link('tool/log.download', 'user_token=' . $this->session->data['user_token'] . '&filename=ocmod.log');
		$data['upload'] = $this->url->link('tool/installer.upload', 'user_token=' . $this->session->data['user_token']);

		$data['list'] = $this->getList();

		// Log
		$data['log'] = $this->getLog();

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('marketplace/modification', $data));
	}

	/**
	 * List
	 *
	 * @return void
	 */
	public function list(): void {
		$this->load->language('marketplace/modification');

		$this->response->setOutput($this->getList());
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
			$sort = 'name';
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

		$data['action'] = $this->url->link('marketplace/modification.list', 'user_token=' . $this->session->data['user_token'] . $url);

		// Modification
		$data['modifications'] = [];

		$filter_data = [
			'sort'  => $sort,
			'order' => $order,
			'start' => ($page - 1) * $this->config->get('config_pagination_admin'),
			'limit' => $this->config->get('config_pagination_admin')
		];

		$this->load->model('setting/modification');

		$results = $this->model_setting_modification->getModifications($filter_data);

		foreach ($results as $result) {
			$data['modifications'][] = [
				'date_added' => date($this->language->get('date_format_short'), strtotime($result['date_added'])),
				'enable'     => $this->url->link('marketplace/modification.enable', 'user_token=' . $this->session->data['user_token'] . '&modification_id=' . $result['modification_id']),
				'disable'    => $this->url->link('marketplace/modification.disable', 'user_token=' . $this->session->data['user_token'] . '&modification_id=' . $result['modification_id'])
			] + $result;
		}

		$url = '';

		if ($order == 'ASC') {
			$url .= '&order=DESC';
		} else {
			$url .= '&order=ASC';
		}

		$data['sort_name'] = $this->url->link('marketplace/modification', 'user_token=' . $this->session->data['user_token'] . '&sort=name' . $url, true);
		$data['sort_author'] = $this->url->link('marketplace/modification', 'user_token=' . $this->session->data['user_token'] . '&sort=author' . $url, true);
		$data['sort_version'] = $this->url->link('marketplace/modification', 'user_token=' . $this->session->data['user_token'] . '&sort=version' . $url, true);
		$data['sort_date_added'] = $this->url->link('marketplace/modification', 'user_token=' . $this->session->data['user_token'] . '&sort=date_added' . $url, true);

		$url = '';

		if (isset($this->request->get['sort']) && is_string($this->request->get['sort'])) {
			$url .= '&sort=' . urlencode($this->request->get['sort']);
		}

		if (isset($this->request->get['order']) && is_string($this->request->get['order'])) {
			$url .= '&order=' . urlencode($this->request->get['order']);
		}

		$modification_total = $this->model_setting_modification->getTotalModifications();

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $modification_total,
			'page'  => $page,
			'limit' => $this->config->get('config_pagination_admin'),
			'url'   => $this->url->link('marketplace/modification.list', 'user_token=' . $this->session->data['user_token'] . $url . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), ($modification_total) ? (($page - 1) * $this->config->get('config_pagination_admin')) + 1 : 0, ((($page - 1) * $this->config->get('config_pagination_admin')) > ($modification_total - $this->config->get('config_pagination_admin'))) ? $modification_total : ((($page - 1) * $this->config->get('config_pagination_admin')) + $this->config->get('config_pagination_admin')), $modification_total, ceil($modification_total / $this->config->get('config_pagination_admin')));

		$data['sort'] = $sort;
		$data['order'] = $order;

		return $this->load->view('marketplace/modification_list', $data);
	}

	/**
	 * Refresh
	 *
	 * @throws \Exception
	 *
	 * @return void
	 */
	public function refresh(): void {
		$this->load->language('marketplace/modification');

		$json = [];

		if (!$this->user->hasPermission('modify', 'marketplace/modification')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			// Just before files are deleted, if config settings say maintenance mode is off then turn it on
			$maintenance = $this->config->get('config_maintenance');

			// Setting
			$this->load->model('setting/setting');

			$this->model_setting_setting->editValue('config', 'config_maintenance', '1');

			try {
				// Clear all modification files safely without following symlinks
				$this->clearModifications();

				// Begin
				$xmls = [];

				// This is purely so developers can run mods directly and have them run without upload after each change.
				$system_base = realpath(DIR_SYSTEM);

				if ($system_base !== false) {
					$system_base = rtrim(str_replace('\\', '/', $system_base), '/') . '/';

					$dev_files = glob(DIR_SYSTEM . '*.ocmod.xml');

					if (is_array($dev_files)) {
						foreach ($dev_files as $dev_file) {
							$real_dev_file = realpath($dev_file);

							if ($real_dev_file !== false && is_file($real_dev_file) && str_starts_with(str_replace('\\', '/', $real_dev_file), $system_base)) {
								$dev_content = file_get_contents($real_dev_file);

								if ($dev_content !== false) {
									$xmls[] = $dev_content;
								}
							}
						}
					}
				}

				$this->load->model('setting/modification');

				$results = $this->model_setting_modification->getModifications();

				foreach ($results as $result) {
					if (!empty($result['status']) && isset($result['xml']) && is_string($result['xml'])) {
						$xmls[] = $result['xml'];
					}
				}

				// Log
				$log = [];

				$original = [];
				$modification = [];

				foreach ($xmls as $xml) {
					if (trim($xml) === '') {
						continue;
					}

					$dom = new \DOMDocument('1.0', 'UTF-8');
					$dom->preserveWhiteSpace = false;

					$previous_errors = libxml_use_internal_errors(true);

					try {
						$loaded = $dom->loadXML($xml, LIBXML_NONET);
					} finally {
						libxml_clear_errors();
						libxml_use_internal_errors($previous_errors);
					}

					if (!$loaded || $dom->doctype !== null) {
						$log[] = 'ERROR: Invalid or disallowed XML modification document (skipped)';
						$log[] = '----------------------------------------------------------------';

						continue;
					}

					$modification_node = $dom->getElementsByTagName('modification')->item(0);

					if (!$modification_node instanceof \DOMElement) {
						$log[] = 'ERROR: Missing <modification> root element (skipped)';
						$log[] = '----------------------------------------------------------------';

						continue;
					}

					$name_node = $dom->getElementsByTagName('name')->item(0);

					// Log
					$log[] = 'MOD: ' . ($name_node ? $name_node->textContent : '');

					// Store a backup recovery of the modification code in case we need to use it if an abort attribute is used.
					$recovery = $modification;

					$file_nodes = $modification_node->getElementsByTagName('file');

					foreach ($file_nodes as $file_node) {
						$operations = $file_node->getElementsByTagName('operation');

						$paths = explode('|', str_replace('\\', '/', $file_node->getAttribute('path')));

						foreach ($paths as $entry_path) {
							if ($entry_path === '' || str_contains($entry_path, "\0") || str_starts_with($entry_path, '/') || in_array('..', explode('/', $entry_path), true)) {
								continue;
							}

							// Never allow OCMOD rules to target the generated OCMOD cache directory itself.
							if ($entry_path === 'extension/ocmod' || str_starts_with($entry_path, 'extension/ocmod/')) {
								continue;
							}

							$path = '';
							$base_dir = '';
							$prefix_key = '';

							// Get the full path of the files that are going to be used for modification
							if (str_starts_with($entry_path, 'catalog/')) {
								$path = DIR_CATALOG . substr($entry_path, 8);
								$base_dir = DIR_CATALOG;
								$prefix_key = 'catalog/';
							} elseif (str_starts_with($entry_path, 'admin/')) {
								$path = DIR_APPLICATION . substr($entry_path, 6);
								$base_dir = DIR_APPLICATION;
								$prefix_key = 'admin/';
							} elseif (str_starts_with($entry_path, 'extension/')) {
								$path = DIR_EXTENSION . substr($entry_path, 10);
								$base_dir = DIR_EXTENSION;
								$prefix_key = 'extension/';
							} elseif (str_starts_with($entry_path, 'system/')) {
								$path = DIR_SYSTEM . substr($entry_path, 7);
								$base_dir = DIR_SYSTEM;
								$prefix_key = 'system/';
							}

							if ($path) {
								$real_base = realpath($base_dir);

								if ($real_base === false) {
									continue;
								}

								$real_base = rtrim(str_replace('\\', '/', $real_base), '/') . '/';

								$matched_files = oc_glob($path);

								if ($matched_files) {
									foreach ($matched_files as $matched_file) {
										if (is_link($matched_file)) {
											continue;
										}

										$real_file = realpath($matched_file);

										if ($real_file === false || !is_file($real_file)) {
											continue;
										}

										$real_file_norm = str_replace('\\', '/', $real_file);

										if (!str_starts_with($real_file_norm, $real_base)) {
											continue;
										}

										$relative_path = substr($real_file_norm, strlen($real_base));

										if ($prefix_key === 'extension/' && ($relative_path === 'ocmod' || str_starts_with($relative_path, 'ocmod/'))) {
											continue;
										}

										$key = $prefix_key . $relative_path;

										// If file contents is not already in the modification array we need to load it.
										if (!isset($modification[$key])) {
											$content = file_get_contents($real_file);

											if ($content === false) {
												continue;
											}

											$normalized = preg_replace('~\r?\n~', "\n", $content);

											if ($normalized === null) {
												$normalized = $content;
											}

											$modification[$key] = $normalized;
											$original[$key] = $normalized;

											// Log
											$log[] = PHP_EOL . 'FILE: ' . $key;
										} else {
											// Log
											$log[] = PHP_EOL . 'FILE: (sub modification) ' . $key;
										}

										foreach ($operations as $operation) {
											$error = $operation->getAttribute('error');

											// Ignoreif
											$ignoreif = $operation->getElementsByTagName('ignoreif')->item(0);

											if ($ignoreif instanceof \DOMElement) {
												if ($ignoreif->getAttribute('regex') != 'true') {
													if (strpos($modification[$key], $ignoreif->textContent) !== false) {
														continue;
													}
												} else {
													$ignore_matched = @preg_match($ignoreif->textContent, $modification[$key]);

													if ($ignore_matched === 1) {
														continue;
													}
												}
											}

											$search_node = $operation->getElementsByTagName('search')->item(0);
											$add_node = $operation->getElementsByTagName('add')->item(0);

											if (!$search_node instanceof \DOMElement || !$add_node instanceof \DOMElement) {
												$log[] = 'ERROR: Missing <search> or <add> element in operation (skipped)';

												continue;
											}

											$status = false;

											// Search and replace
											if ($search_node->getAttribute('regex') != 'true') {
												// Search
												$search = $search_node->textContent;
												$trim = $search_node->getAttribute('trim');
												$index = $search_node->getAttribute('index');

												// Trim line if no trim attribute is set or is set to true.
												if (!$trim || $trim == 'true') {
													$search = trim($search);
												}

												// Add
												$add = $add_node->textContent;
												$trim = $add_node->getAttribute('trim');
												$position = $add_node->getAttribute('position');
												$offset = (int)$add_node->getAttribute('offset');

												// Trim line if is set to true.
												if ($trim == 'true') {
													$add = trim($add);
												}

												// Log
												$log[] = 'CODE: ' . $search;

												// Check if using indexes
												if ($index !== '') {
													$indexes = explode(',', $index);
												} else {
													$indexes = '';
												}

												// Get all the matches
												$i = 0;

												$lines = explode("\n", $modification[$key]);

												for ($line_id = 0; $line_id < count($lines); $line_id++) {
													$line = $lines[$line_id];

													// Status
													$match = false;

													// Check to see if the line matches the search code.
													if (stripos($line, $search) !== false) {
														// If indexes are not used then just set the found status to true.
														if (!$indexes) {
															$match = true;
														} elseif (in_array($i, $indexes)) {
															$match = true;
														}

														$i++;
													}

													// Now for replacing or adding to the matched elements
													if ($match) {
														switch ($position) {
															default:
															case 'replace':
																$new_lines = explode("\n", $add);

																if ($offset < 0) {
																	array_splice($lines, $line_id + $offset, abs($offset) + 1, [str_replace($search, $add, $line)]);

																	$line_id -= $offset;
																} else {
																	array_splice($lines, $line_id, $offset + 1, [str_replace($search, $add, $line)]);
																}
																break;
															case 'before':
																$new_lines = explode("\n", $add);

																array_splice($lines, $line_id - $offset, 0, $new_lines);

																$line_id += count($new_lines);
																break;
															case 'after':
																$new_lines = explode("\n", $add);

																array_splice($lines, ($line_id + 1) + $offset, 0, $new_lines);

																$line_id += count($new_lines);
																break;
														}

														// Log
														$log[] = 'LINE: ' . $line_id;

														$status = true;
													}
												}

												$modification[$key] = implode("\n", $lines);
											} else {
												$search = trim($search_node->textContent);
												$limit = (int)$search_node->getAttribute('limit');
												$replace = trim($add_node->textContent);

												// Limit
												if (!$limit) {
													$limit = -1;
												}

												// Log
												$match = [];

												$matched = @preg_match_all($search, $modification[$key], $match, PREG_OFFSET_CAPTURE);

												if ($matched === false) {
													$log[] = 'REGEX ERROR: ' . $search;
												} else {
													// Remove part of the result if a limit is set.
													if ($limit > 0) {
														$match[0] = array_slice($match[0], 0, $limit);
													}

													if ($match[0]) {
														$log[] = 'REGEX: ' . $search;

														for ($i = 0; $i < count($match[0]); $i++) {
															$log[] = 'LINE: ' . (substr_count(substr($modification[$key], 0, $match[0][$i][1]), "\n") + 1);
														}

														// Make the modification
														$replaced = @preg_replace($search, $replace, $modification[$key], $limit);

														if ($replaced !== null) {
															$modification[$key] = $replaced;
															$status = true;
														} else {
															$log[] = 'REGEX ERROR: ' . $search;
														}
													}
												}
											}

											if (!$status) {
												// Abort applying this modification completely.
												if ($error == 'abort') {
													$modification = $recovery;
													// Log
													$log[] = 'NOT FOUND - ABORTING!';
													break 4;
												}
												// Skip current operation or break
												elseif ($error == 'skip') {
													// Log
													$log[] = 'NOT FOUND - OPERATION SKIPPED!';
													continue;
												}
												// Break current operations
												else {
													// Log
													$log[] = 'NOT FOUND - OPERATIONS ABORTED!';
													break;
												}
											}
										}
									}
								}
							}
						}
					}

					// Log
					$log[] = '----------------------------------------------------------------';
				}

				// Log
				if (!is_link(DIR_LOGS . 'ocmod.log')) {
					$ocmod = new \Opencart\System\Library\Log('ocmod.log');
					$ocmod->write(implode("\n", $log));
				}

				// Write all modification files safely inside the canonical OCMOD cache root
				$ocmod_base = realpath(DIR_EXTENSION . 'ocmod');

				if ($ocmod_base !== false) {
					$ocmod_base = rtrim(str_replace('\\', '/', $ocmod_base), '/') . '/';

					foreach ($modification as $key => $value) {
						// Only create a file if there are changes and path stays inside ocmod directory
						if ($original[$key] != $value) {
							$this->writeModificationFile($ocmod_base, $key, $value);
						}
					}
				}
			} finally {
				// Maintenance mode back to original settings
				$this->model_setting_setting->editValue('config', 'config_maintenance', $maintenance);
			}

			// Do not return success message if refresh() was called with $data
			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Log
	 *
	 * @return void
	 */
	public function log(): void {
		$this->response->setOutput($this->getLog());
	}

	/**
	 * getLog
	 *
	 * @return string
	 */
	public function getLog(): string {
		$file = DIR_LOGS . 'ocmod.log';
		$real_logs = realpath(DIR_LOGS);

		if ($real_logs === false || is_link($file) || !is_file($file)) {
			return '';
		}

		$real_file = realpath($file);

		if ($real_file === false) {
			return '';
		}

		$real_logs_norm = rtrim(str_replace('\\', '/', $real_logs), '/') . '/';
		$real_file_norm = str_replace('\\', '/', $real_file);

		if (!str_starts_with($real_file_norm, $real_logs_norm)) {
			return '';
		}

		$content = file_get_contents($real_file, false, null, 0, 3145728);

		if ($content === false) {
			return '';
		}

		return htmlentities($content, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	/**
	 * Clear
	 *
	 * @return void
	 */
	public function clear(): void {
		$this->load->language('marketplace/modification');

		$json = [];

		if (!$this->user->hasPermission('modify', 'marketplace/modification')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->clearModifications();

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
		$this->load->language('marketplace/modification');

		$json = [];

		if (isset($this->request->get['modification_id']) && is_scalar($this->request->get['modification_id'])) {
			$modification_id = (int)$this->request->get['modification_id'];
		} else {
			$modification_id = 0;
		}

		if (!$this->user->hasPermission('modify', 'marketplace/modification')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('setting/modification');

			$this->model_setting_modification->editStatus($modification_id, true);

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
		$this->load->language('marketplace/modification');

		$json = [];

		if (isset($this->request->get['modification_id']) && is_scalar($this->request->get['modification_id'])) {
			$modification_id = (int)$this->request->get['modification_id'];
		} else {
			$modification_id = 0;
		}

		if (!$this->user->hasPermission('modify', 'marketplace/modification')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('setting/modification');

			$this->model_setting_modification->editStatus($modification_id, false);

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
		$this->load->language('marketplace/modification');

		$json = [];

		if (isset($this->request->post['selected']) && is_array($this->request->post['selected'])) {
			$selected = $this->request->post['selected'];
		} else {
			$selected = [];
		}

		if (!$this->user->hasPermission('modify', 'marketplace/modification')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('setting/modification');

			foreach ($selected as $modification_id) {
				if (is_scalar($modification_id)) {
					$this->model_setting_modification->deleteModification((int)$modification_id);
				}
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Clear all generated OCMOD files inside DIR_EXTENSION . 'ocmod/' without following symlinks
	 *
	 * @return void
	 */
	private function clearModifications(): void {
		$ocmod_dir = realpath(DIR_EXTENSION . 'ocmod');

		if ($ocmod_dir === false || !is_dir($ocmod_dir)) {
			return;
		}

		$ocmod_dir = rtrim(str_replace('\\', '/', $ocmod_dir), '/');
		$ocmod_base = $ocmod_dir . '/';

		$this->removeDirectoryContents($ocmod_dir, $ocmod_base, true);
	}

	/**
	 * Recursively remove contents of a directory within the OCMOD cache root without following symlinks
	 *
	 * @param string $dir
	 * @param string $ocmod_base
	 * @param bool   $is_root
	 *
	 * @return void
	 */
	private function removeDirectoryContents(string $dir, string $ocmod_base, bool $is_root = false): void {
		$entries = @scandir($dir);

		if ($entries === false) {
			return;
		}

		foreach ($entries as $entry) {
			if ($entry === '.' || $entry === '..') {
				continue;
			}

			$full_path = $dir . '/' . $entry;

			// Preserve the root index.html placeholder unless it has been replaced by a symlink.
			if ($is_root && $entry === 'index.html' && !is_link($full_path)) {
				continue;
			}

			if (is_link($full_path)) {
				// Remove the symlink itself without recursing into or modifying its target.
				if (!@unlink($full_path) && is_dir($full_path)) {
					@rmdir($full_path);
				}

				continue;
			}

			$real_path = realpath($full_path);

			if ($real_path === false) {
				continue;
			}

			$real_path = str_replace('\\', '/', $real_path);

			if (!str_starts_with($real_path, $ocmod_base)) {
				continue;
			}

			if (is_dir($real_path)) {
				$this->removeDirectoryContents(rtrim($real_path, '/'), $ocmod_base);
				@rmdir($real_path);
			} elseif (is_file($real_path)) {
				@unlink($real_path);
			}
		}
	}

	/**
	 * Safely write a modified file inside the canonical OCMOD cache root without following symlinks
	 *
	 * @param string $ocmod_base
	 * @param string $key
	 * @param string $content
	 *
	 * @return bool
	 */
	private function writeModificationFile(string $ocmod_base, string $key, string $content): bool {
		$normalized = str_replace('\\', '/', $key);

		if ($normalized === '' || str_contains($normalized, "\0") || str_starts_with($normalized, '/') || str_ends_with($normalized, '/')) {
			return false;
		}

		$segments = explode('/', $normalized);

		foreach ($segments as $segment) {
			if ($segment === '' || $segment === '.' || $segment === '..') {
				return false;
			}
		}

		$filename = array_pop($segments);
		$current = rtrim($ocmod_base, '/');

		foreach ($segments as $segment) {
			$next = $current . '/' . $segment;

			if (is_link($next)) {
				return false;
			}

			if (!is_dir($next) && !@mkdir($next, 0777)) {
				return false;
			}

			$real_next = realpath($next);

			if ($real_next === false) {
				return false;
			}

			$real_next_norm = rtrim(str_replace('\\', '/', $real_next), '/');

			if (!str_starts_with($real_next_norm . '/', $ocmod_base)) {
				return false;
			}

			$current = $real_next_norm;
		}

		$target_file = $current . '/' . $filename;

		if (is_link($target_file) || is_dir($target_file)) {
			return false;
		}

		if (!str_starts_with($current . '/', $ocmod_base)) {
			return false;
		}

		$handle = @fopen($target_file, 'w');

		if ($handle === false) {
			return false;
		}

		$written = fwrite($handle, $content);
		fclose($handle);

		return $written !== false;
	}
}
