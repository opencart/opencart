<?php
namespace Opencart\Admin\Controller\Tool;
/**
 * Class Backup
 *
 * @package Opencart\Admin\Controller\Tool
 */
class Backup extends \Opencart\System\Engine\Controller {
	private const MAX_RESTORE_LINE_BYTES = 16777216;

	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('tool/backup');

		$this->document->setTitle($this->language->get('heading_title'));

		// Use the ini_get('upload_max_filesize') for the max file size
		$upload_max_filesize = (string)ini_get('upload_max_filesize');

		$data['error_upload_size'] = sprintf($this->language->get('error_upload_size'), $upload_max_filesize);

		$max_size = $this->parseIniSize($upload_max_filesize);

		$data['config_file_max_size'] = $max_size > 0 ? $max_size : PHP_INT_MAX;

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('tool/backup', 'user_token=' . $this->session->data['user_token'])
		];

		$data['upload'] = $this->url->link('tool/backup.upload', 'user_token=' . $this->session->data['user_token']);

		$data['tables'] = $this->getAllowedTables();

		$data['history'] = $this->getHistory();

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('tool/backup', $data));
	}

	/**
	 * History
	 *
	 * @return void
	 */
	public function history(): void {
		$this->load->language('tool/backup');

		$this->response->setOutput($this->getHistory());
	}

	/**
	 * Get History
	 *
	 * @return string
	 */
	public function getHistory(): string {
		$this->load->language('tool/backup');

		$data['histories'] = [];

		$real_base = $this->getBackupDirectory();

		if ($real_base !== null) {
			$files = scandir($real_base);

			if ($files !== false) {
				$suffix = [
					'B',
					'KB',
					'MB',
					'GB',
					'TB',
					'PB',
					'EB',
					'ZB',
					'YB'
				];

				foreach ($files as $entry) {
					$file = $this->resolveExistingBackupFile($entry);

					if ($file === null) {
						continue;
					}

					$raw_size = filesize($file);
					$mtime = filemtime($file);

					if ($raw_size === false || $mtime === false) {
						continue;
					}

					$size = (float)$raw_size;
					$i = 0;

					while (($size / 1024) > 1 && $i < count($suffix) - 1) {
						$size /= 1024;

						$i++;
					}

					$data['histories'][] = [
						'filename'   => $entry,
						'size'       => round($size, 2) . $suffix[$i],
						'date_added' => date($this->language->get('datetime_format'), $mtime),
						'download'   => $this->url->link('tool/backup.download', 'user_token=' . $this->session->data['user_token'] . '&filename=' . urlencode($entry))
					];
				}
			}
		}

		return $this->load->view('tool/backup_history', $data);
	}

	/**
	 * Backup
	 *
	 * @return void
	 */
	public function backup(): void {
		$this->load->language('tool/backup');

		$json = [];

		if (isset($this->request->get['filename'])) {
			if (is_string($this->request->get['filename'])) {
				$filename = html_entity_decode($this->request->get['filename'], ENT_QUOTES, 'UTF-8');
			} else {
				$filename = '';
			}
		} else {
			// The random part keeps others from guessing the name, in case the storage directory can be reached from the web
			$filename = date('Y-m-d H.i.s') . ' ' . oc_token(16) . '.sql';
		}

		if (isset($this->request->get['table']) && is_string($this->request->get['table'])) {
			$table = $this->request->get['table'];
		} else {
			$table = '';
		}

		if (isset($this->request->post['backup']) && is_array($this->request->post['backup'])) {
			$backup = array_values(array_filter($this->request->post['backup'], 'is_string'));
		} else {
			$backup = [];
		}

		if (isset($this->request->get['page']) && is_scalar($this->request->get['page'])) {
			$page = min(max(1, (int)$this->request->get['page']), intdiv(PHP_INT_MAX, 200));
		} else {
			$page = 1;
		}

		if (!$this->user->hasPermission('modify', 'tool/backup')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json && !$this->isValidSqlFilename($filename)) {
			$json['error'] = $this->language->get('error_file_type');
		}

		$file = null;

		if (!$json) {
			if ($this->getBackupDirectory() === null) {
				$json['error'] = $this->language->get('error_directory');
			} else {
				$file = $this->resolveWritableBackupFile($filename);

				if ($file === null) {
					$json['error'] = $this->language->get('error_file_type');
				}
			}
		}

		if (!$json) {
			$allowed = $this->getAllowedTables();

			if (!in_array($table, $allowed, true)) {
				$json['error'] = sprintf($this->language->get('error_table'), $table);
			}
		}

		if (!$json && $file !== null) {
			$output = '';

			$escaped_table = str_replace('`', '``', $table);

			if ($page == 1) {
				$output .= 'TRUNCATE TABLE `' . $escaped_table . '`;' . "\n\n";
			}

			$results = $this->model_tool_backup->getRecords($table, ($page - 1) * 200, 200);

			foreach ($results as $result) {
				$fields = [];

				foreach (array_keys($result) as $value) {
					$fields[] = '`' . str_replace('`', '``', (string)$value) . '`';
				}

				$values = [];

				foreach (array_values($result) as $value) {
					if ($value !== null) {
						$value = str_replace(['\\', "\x00", "\n", "\r", "\x1a", '\'', '"'], ['\\\\', '\0', '\n', '\r', '\Z', '\\\'', '\"'], (string)$value);
						$values[] = '\'' . $value . '\'';
					} else {
						$values[] = 'NULL';
					}
				}

				$output .= 'INSERT INTO `' . $escaped_table . '` (' . implode(', ', $fields) . ') VALUES (' . implode(', ', $values) . ');' . "\n";
			}

			$position = array_search($table, $backup, true);

			$record_total = $this->model_tool_backup->getTotalRecords($table);

			if (($page * 200) >= $record_total) {
				$output .= "\n";

				if ($position !== false && isset($backup[$position + 1])) {
					$table = $backup[$position + 1];
				} else {
					$table = '';
				}
			}

			$handle = fopen($file, 'a');

			if ($handle === false) {
				$json['error'] = $this->language->get('error_upload_7');
			} else {
				$written = true;

				try {
					$length = strlen($output);
					$offset = 0;

					while ($offset < $length) {
						$bytes = fwrite($handle, substr($output, $offset));

						if ($bytes === false || $bytes === 0) {
							$written = false;

							break;
						}

						$offset += $bytes;
					}
				} finally {
					fclose($handle);
				}

				if (!$written) {
					$json['error'] = $this->language->get('error_upload_7');
				}
			}

			if (!$json) {
				if ($position !== false) {
					$json['progress'] = round(($position / count($backup)) * 100);
				} else {
					$json['progress'] = 0;
				}

				if (!$table) {
					$json['success'] = $this->language->get('text_success');
				} elseif (($page * 200) >= $record_total) {
					$json['text'] = sprintf($this->language->get('text_backup'), $table, ($page - 1) * 200, $record_total);

					$json['next'] = $this->url->link('tool/backup.backup', 'user_token=' . $this->session->data['user_token'] . '&filename=' . urlencode($filename) . '&table=' . urlencode($table) . '&page=1', true);
				} else {
					$json['text'] = sprintf($this->language->get('text_backup'), $table, ($page - 1) * 200, $page * 200);

					$json['next'] = $this->url->link('tool/backup.backup', 'user_token=' . $this->session->data['user_token'] . '&filename=' . urlencode($filename) . '&table=' . urlencode($table) . '&page=' . ($page + 1), true);
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Restore
	 *
	 * @return void
	 */
	public function restore(): void {
		$this->load->language('tool/backup');

		$json = [];

		if (isset($this->request->get['filename']) && is_string($this->request->get['filename'])) {
			$filename = html_entity_decode($this->request->get['filename'], ENT_QUOTES, 'UTF-8');
		} else {
			$filename = '';
		}

		if (isset($this->request->get['position']) && is_scalar($this->request->get['position'])) {
			$position = max(0, (int)$this->request->get['position']);
		} else {
			$position = 0;
		}

		if (!$this->user->hasPermission('modify', 'tool/backup')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json && !$this->isValidSqlFilename($filename)) {
			$json['error'] = $this->language->get('error_file_type');
		}

		$file = null;

		if (!$json) {
			if ($this->getBackupDirectory() === null) {
				$json['error'] = $this->language->get('error_directory');
			} else {
				$file = $this->resolveExistingBackupFile($filename);

				if ($file === null) {
					$json['error'] = $this->language->get('error_file');
				}
			}
		}

		if (!$json && $file !== null) {
			$size = filesize($file);
			$handle = $size !== false ? fopen($file, 'r') : false;

			if ($size === false || $handle === false) {
				if ($handle !== false) {
					fclose($handle);
				}

				$json['error'] = $this->language->get('error_file');
			} else {
				$allowed = $this->getAllowedTables();

				$position = min($position, $size);

				try {
					if (fseek($handle, $position, SEEK_SET) !== 0) {
						$json['error'] = $this->language->get('error_file');
					} else {
						// We set $i so we can batch execute the queries rather than do them all at once.
						$i = 0;

						while (!feof($handle) && ($i < 100)) {
							$line = $this->readRestoreLine($handle, self::MAX_RESTORE_LINE_BYTES);

							if ($line === null) {
								break;
							}

							$trimmed = rtrim($line, "\r\n");

							if (str_ends_with($trimmed, ';')) {
								$statement = $this->buildValidatedRestoreStatement(substr($trimmed, 0, -1), $allowed);

								if ($statement !== null) {
									$this->db->query($statement); // @phpstan-ignore opencart.unsafeSql (a validated backup statement)
								}
							}

							$i++;
						}

						$new_position = ftell($handle);

						if ($new_position === false) {
							$json['error'] = $this->language->get('error_file');
						} else {
							if ($size > 0 && $new_position > 0) {
								$json['progress'] = min(100, round(($new_position / $size) * 100));
							} else {
								$json['progress'] = 0;
							}

							if ($new_position < $size && !feof($handle)) {
								$json['text'] = sprintf($this->language->get('text_restore'), $new_position, $size);

								$json['next'] = $this->url->link('tool/backup.restore', 'user_token=' . $this->session->data['user_token'] . '&filename=' . urlencode($filename) . '&position=' . $new_position, true);
							} else {
								$json['success'] = $this->language->get('text_success');

								$this->cache->delete('*');
							}
						}
					}
				} finally {
					fclose($handle);
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Upload
	 *
	 * @return void
	 */
	public function upload(): void {
		$this->load->language('tool/backup');

		$json = [];

		// Check user has permission
		if (!$this->user->hasPermission('modify', 'tool/backup')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$upload = isset($this->request->files['upload']) && is_array($this->request->files['upload']) ? $this->request->files['upload'] : [];

		if (!$json) {
			if (!isset($upload['error'])) {
				$error_code = UPLOAD_ERR_NO_FILE;
			} elseif (is_int($upload['error']) || (is_string($upload['error']) && ctype_digit($upload['error']))) {
				$error_code = (int)$upload['error'];
			} else {
				$error_code = 999;
			}

			if ($error_code !== UPLOAD_ERR_OK) {
				$allowed_errors = [
					UPLOAD_ERR_INI_SIZE,
					UPLOAD_ERR_FORM_SIZE,
					UPLOAD_ERR_PARTIAL,
					UPLOAD_ERR_NO_FILE,
					UPLOAD_ERR_NO_TMP_DIR,
					UPLOAD_ERR_CANT_WRITE,
					UPLOAD_ERR_EXTENSION
				];

				if (in_array($error_code, $allowed_errors, true)) {
					$json['error'] = $this->language->get('error_upload_' . $error_code);
				} else {
					$json['error'] = $this->language->get('error_upload_999');
				}
			} elseif (!isset($upload['name']) || !is_string($upload['name']) || $upload['name'] === '' || !isset($upload['tmp_name']) || !is_string($upload['tmp_name']) || $upload['tmp_name'] === '' || str_contains($upload['tmp_name'], "\0") || !is_file($upload['tmp_name'])) {
				$json['error'] = $this->language->get('error_upload_4');
			}
		}

		$filename = '';

		if (!$json) {
			$filename = html_entity_decode($upload['name'], ENT_QUOTES, 'UTF-8');

			if (!$this->isValidSqlFilename($filename)) {
				$json['error'] = $this->language->get('error_file_type');
			}
		}

		if (!$json) {
			$upload_max_filesize = (string)ini_get('upload_max_filesize');
			$max_size = $this->parseIniSize($upload_max_filesize);
			$file_size = filesize($upload['tmp_name']);

			if ($file_size === false) {
				$json['error'] = $this->language->get('error_upload_4');
			} elseif ($max_size > 0 && $file_size > $max_size) {
				$json['error'] = sprintf($this->language->get('error_upload_size'), $upload_max_filesize);
			}
		}

		$file = null;

		if (!$json) {
			if ($this->getBackupDirectory() === null) {
				$json['error'] = $this->language->get('error_directory');
			} else {
				$file = $this->resolveWritableBackupFile($filename);

				if ($file === null) {
					$json['error'] = $this->language->get('error_file_type');
				}
			}
		}

		if (!$json && $file !== null) {
			if (move_uploaded_file($upload['tmp_name'], $file)) {
				$json['success'] = $this->language->get('text_success');
			} else {
				$json['error'] = $this->language->get('error_upload_7');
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
		$this->load->language('tool/backup');

		if (isset($this->request->get['filename']) && is_string($this->request->get['filename'])) {
			$filename = html_entity_decode($this->request->get['filename'], ENT_QUOTES, 'UTF-8');
		} else {
			$filename = '';
		}

		// Check user has permission
		if (!$this->user->hasPermission('modify', 'tool/backup')) {
			$this->response->redirect($this->url->link('error/permission', 'user_token=' . $this->session->data['user_token'], true));

			return;
		}

		$file = $this->resolveExistingBackupFile($filename);

		if ($file === null) {
			$this->response->redirect($this->url->link('error/not_found', 'user_token=' . $this->session->data['user_token'], true));

			return;
		}

		$size = filesize($file);

		if ($size === false) {
			$this->response->redirect($this->url->link('error/not_found', 'user_token=' . $this->session->data['user_token'], true));

			return;
		}

		if (!headers_sent()) {
			header('Content-Type: application/octet-stream');
			header('X-Content-Type-Options: nosniff');
			header('Content-Disposition: attachment; filename="' . $filename . '"');
			header('Expires: 0');
			header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
			header('Pragma: public');
			header('Content-Length: ' . $size);

			while (ob_get_level()) {
				ob_end_clean();
			}

			readfile($file);

			exit();
		} else {
			exit($this->language->get('error_headers_sent'));
		}
	}

	/**
	 * Delete
	 *
	 * @return void
	 */
	public function delete(): void {
		$this->load->language('tool/backup');

		$json = [];

		if (isset($this->request->get['filename']) && is_string($this->request->get['filename'])) {
			$filename = html_entity_decode($this->request->get['filename'], ENT_QUOTES, 'UTF-8');
		} else {
			$filename = '';
		}

		// Check user has permission
		if (!$this->user->hasPermission('modify', 'tool/backup')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json && !$this->isValidSqlFilename($filename)) {
			$json['error'] = $this->language->get('error_file_type');
		}

		$file = null;

		if (!$json) {
			if ($this->getBackupDirectory() === null) {
				$json['error'] = $this->language->get('error_directory');
			} else {
				$file = $this->resolveExistingBackupFile($filename);

				if ($file === null) {
					$json['error'] = $this->language->get('error_file');
				}
			}
		}

		if (!$json && $file !== null) {
			if (unlink($file)) {
				$json['success'] = $this->language->get('text_success');
			} else {
				$json['error'] = $this->language->get('error_file');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Get Ignored Tables
	 *
	 * @return array<int, string>
	 */
	private function getIgnoredTables(): array {
		return [
			DB_PREFIX . 'user',
			DB_PREFIX . 'user_group',
			DB_PREFIX . 'user_authorize',
			DB_PREFIX . 'user_token',
			DB_PREFIX . 'api',
			DB_PREFIX . 'api_ip',
			DB_PREFIX . 'session'
		];
	}

	/**
	 * Get Allowed Tables
	 *
	 * @return array<int, string>
	 */
	private function getAllowedTables(): array {
		$this->load->model('tool/backup');

		$ignored = array_map('strtolower', $this->getIgnoredTables());
		$allowed = [];

		foreach ($this->model_tool_backup->getTables() as $table) {
			if (!in_array(strtolower($table), $ignored, true)) {
				$allowed[] = $table;
			}
		}

		return $allowed;
	}

	/**
	 * Is Valid SQL Filename
	 *
	 * @param string $filename
	 *
	 * @return bool
	 */
	private function isValidSqlFilename(string $filename): bool {
		if (!oc_validate_length($filename, 5, 128) || strlen($filename) > 255 || trim($filename) !== $filename) {
			return false;
		}

		if (str_starts_with($filename, '.') || str_contains($filename, '/') || str_contains($filename, '\\') || str_contains($filename, '..')) {
			return false;
		}

		if (preg_match('/[\x00-\x1f\x7f";]/', $filename)) {
			return false;
		}

		return preg_match('/\.sql\z/i', $filename) === 1;
	}

	/**
	 * Get Backup Directory
	 *
	 * @return ?string
	 */
	private function getBackupDirectory(): ?string {
		$base = rtrim(DIR_STORAGE, '/\\') . '/backup';

		if (!is_dir($base)) {
			return null;
		}

		$real_base = realpath($base);

		if ($real_base === false) {
			return null;
		}

		return rtrim(str_replace('\\', '/', $real_base), '/');
	}

	/**
	 * Resolve Existing Backup File
	 *
	 * @param string $filename
	 *
	 * @return ?string
	 */
	private function resolveExistingBackupFile(string $filename): ?string {
		if (!$this->isValidSqlFilename($filename)) {
			return null;
		}

		$real_base = $this->getBackupDirectory();

		if ($real_base === null) {
			return null;
		}

		$candidate = $real_base . '/' . $filename;

		if (is_link($candidate) || !is_file($candidate)) {
			return null;
		}

		$real_file = realpath($candidate);

		if ($real_file === false) {
			return null;
		}

		$real_file = str_replace('\\', '/', $real_file);

		if (!str_starts_with($real_file, $real_base . '/') || dirname($real_file) !== $real_base) {
			return null;
		}

		return $real_file;
	}

	/**
	 * Resolve Writable Backup File
	 *
	 * @param string $filename
	 *
	 * @return ?string
	 */
	private function resolveWritableBackupFile(string $filename): ?string {
		if (!$this->isValidSqlFilename($filename)) {
			return null;
		}

		$real_base = $this->getBackupDirectory();

		if ($real_base === null) {
			return null;
		}

		$candidate = $real_base . '/' . $filename;

		if (is_link($candidate) || is_dir($candidate)) {
			return null;
		}

		if (file_exists($candidate)) {
			if (!is_file($candidate)) {
				return null;
			}

			$real_file = realpath($candidate);

			if ($real_file === false) {
				return null;
			}

			$real_file = str_replace('\\', '/', $real_file);

			if (!str_starts_with($real_file, $real_base . '/') || dirname($real_file) !== $real_base) {
				return null;
			}

			return $real_file;
		}

		return $candidate;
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

		if ($value === '' || !preg_match('/^([+-]?(?:0[xX][0-9a-fA-F]+|0[0-7]*|[1-9][0-9]*))/', $value, $match)) {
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

	/**
	 * Read Restore Line
	 *
	 * @param resource $handle
	 * @param int      $max_bytes
	 *
	 * @return ?string
	 */
	private function readRestoreLine($handle, int $max_bytes): ?string {
		$line = '';
		$read_any = false;
		$exceeded = false;

		while (($chunk = fgets($handle, 65536)) !== false) {
			$read_any = true;

			if (!$exceeded) {
				if (strlen($line) + strlen($chunk) <= $max_bytes) {
					$line .= $chunk;
				} else {
					$line = '';
					$exceeded = true;
				}
			}

			if (str_ends_with($chunk, "\n")) {
				break;
			}
		}

		if (!$read_any) {
			return null;
		}

		return $line;
	}

	/**
	 * Parse Backtick Identifier
	 *
	 * @param string $statement
	 * @param int    $pos
	 * @param int    $len
	 *
	 * @return ?array{value: string, next: int}
	 */
	private function parseBacktickIdentifier(string $statement, int $pos, int $len): ?array {
		if ($pos >= $len || $statement[$pos] !== '`') {
			return null;
		}

		$pos++;
		$raw_start = $pos;
		$raw_end = $pos;
		$value = '';
		$closed = false;

		while ($pos < $len) {
			$span = strcspn($statement, '`', $pos);

			if ($span > 0) {
				$value .= substr($statement, $pos, $span);
				$pos += $span;
			}

			if ($pos >= $len) {
				break;
			}

			if ($pos + 1 < $len && $statement[$pos + 1] === '`') {
				$value .= '`';
				$pos += 2;
			} else {
				$raw_end = $pos;
				$pos++;
				$closed = true;

				break;
			}
		}

		if (!$closed || $value === '') {
			return null;
		}

		$raw = substr($statement, $raw_start, $raw_end - $raw_start);

		// Reject ':' in identifiers so neither DB\PDO::query()'s placeholder regex nor PDO emulated prepares can rewrite identifiers.
		if (str_contains($raw, ':')) {
			return null;
		}

		return [
			'value' => $value,
			'next'  => $pos
		];
	}

	/**
	 * Build Validated Restore Statement
	 *
	 * @param string             $statement
	 * @param array<int, string> $allowed
	 *
	 * @return ?string
	 */
	private function buildValidatedRestoreStatement(string $statement, array $allowed): ?string {
		if (str_contains($statement, "\0") || str_contains($statement, "\r") || str_contains($statement, "\n")) {
			return null;
		}

		$allowed_map = [];

		foreach ($allowed as $allowed_table) {
			$allowed_map[strtolower($allowed_table)] = $allowed_table;
		}

		$len = strlen($statement);

		if (str_starts_with($statement, 'TRUNCATE TABLE ')) {
			$table_ident = $this->parseBacktickIdentifier($statement, 15, $len);

			if ($table_ident === null || $table_ident['next'] !== $len) {
				return null;
			}

			$table_key = strtolower($table_ident['value']);

			if (!isset($allowed_map[$table_key])) {
				return null;
			}

			return 'TRUNCATE TABLE `' . str_replace('`', '``', $allowed_map[$table_key]) . '`';
		}

		if (!str_starts_with($statement, 'INSERT INTO ')) {
			return null;
		}

		$table_ident = $this->parseBacktickIdentifier($statement, 12, $len);

		if ($table_ident === null) {
			return null;
		}

		$table_key = strtolower($table_ident['value']);

		if (!isset($allowed_map[$table_key])) {
			return null;
		}

		$table = $allowed_map[$table_key];
		$pos = $table_ident['next'];
		$pos += strspn($statement, " \t", $pos);

		if ($pos >= $len || $statement[$pos] !== '(') {
			return null;
		}

		$pos++;
		$columns = [];

		// Phase 1: Parse and validate the full statement before calling $this->db->escape().
		// Parse backtick-quoted column list: (`col1`, `col2`, ...)
		while (true) {
			$pos += strspn($statement, " \t", $pos);

			$col_ident = $this->parseBacktickIdentifier($statement, $pos, $len);

			if ($col_ident === null) {
				return null;
			}

			$columns[] = $col_ident['value'];
			$pos = $col_ident['next'];
			$pos += strspn($statement, " \t", $pos);

			if ($pos < $len && $statement[$pos] === ',') {
				$pos++;
			} elseif ($pos < $len && $statement[$pos] === ')') {
				$pos++;

				break;
			} else {
				return null;
			}
		}

		$column_count = count($columns);
		$pos += strspn($statement, " \t", $pos);

		if ($pos + 6 > $len || substr_compare($statement, 'VALUES', $pos, 6, true) !== 0) {
			return null;
		}

		$pos += 6;
		$pos += strspn($statement, " \t", $pos);

		$rows = [];

		// Parse one or more value tuples containing only SQL string, NULL, or numeric literals
		while (true) {
			if ($pos >= $len || $statement[$pos] !== '(') {
				return null;
			}

			$pos++;
			$row = [];

			while (true) {
				$pos += strspn($statement, " \t", $pos);

				if ($pos >= $len) {
					return null;
				}

				$ch = $statement[$pos];

				if ($ch === '\'') {
					$pos++;
					$closed = false;
					$raw = '';

					while ($pos < $len) {
						$span = strcspn($statement, "\\'", $pos);

						if ($span > 0) {
							$raw .= substr($statement, $pos, $span);
							$pos += $span;
						}

						if ($pos >= $len) {
							break;
						}

						if ($statement[$pos] === '\\') {
							if ($pos + 1 >= $len) {
								return null;
							}

							$next = $statement[$pos + 1];
							$raw .= match ($next) {
								'0'     => "\x00",
								'b'     => "\x08",
								'n'     => "\n",
								'r'     => "\r",
								't'     => "\t",
								'Z'     => "\x1a",
								'\\'    => '\\',
								'\''    => '\'',
								'"'     => '"',
								'%'     => '\%',
								'_'     => '\_',
								default => $next
							};

							$pos += 2;
						} else {
							if ($pos + 1 < $len && $statement[$pos + 1] === '\'') {
								$raw .= '\'';
								$pos += 2;
							} else {
								$pos++;
								$closed = true;

								break;
							}
						}
					}

					if (!$closed) {
						return null;
					}

					$row[] = [
						'type'  => 'string',
						'value' => $raw
					];
				} elseif ($pos + 4 <= $len && substr_compare($statement, 'NULL', $pos, 4, true) === 0 && ($pos + 4 === $len || str_contains(" \t,)", $statement[$pos + 4]))) {
					$pos += 4;
					$row[] = [
						'type'  => 'raw',
						'value' => 'NULL'
					];
				} elseif ($ch === '-' || ($ch >= '0' && $ch <= '9')) {
					$num_start = $pos;

					if ($ch === '-') {
						$pos++;
					}

					$digits = strspn($statement, '0123456789', $pos);

					if ($digits === 0) {
						return null;
					}

					$pos += $digits;

					if ($pos < $len && $statement[$pos] === '.') {
						$pos++;
						$frac = strspn($statement, '0123456789', $pos);

						if ($frac === 0) {
							return null;
						}

						$pos += $frac;
					}

					if ($pos < $len && !str_contains(" \t,)", $statement[$pos])) {
						return null;
					}

					$row[] = [
						'type'  => 'raw',
						'value' => substr($statement, $num_start, $pos - $num_start)
					];
				} else {
					return null;
				}

				$pos += strspn($statement, " \t", $pos);

				if ($pos < $len && $statement[$pos] === ',') {
					$pos++;
				} elseif ($pos < $len && $statement[$pos] === ')') {
					$pos++;

					break;
				} else {
					return null;
				}
			}

			if (count($row) !== $column_count) {
				return null;
			}

			$rows[] = $row;
			$pos += strspn($statement, " \t", $pos);

			if ($pos < $len && $statement[$pos] === ',') {
				$pos++;
				$pos += strspn($statement, " \t", $pos);
			} else {
				break;
			}
		}

		if ($pos !== $len) {
			return null;
		}

		// Phase 2: Rebuild the validated statement using driver-appropriate escaping/binding.
		$escaped_table = str_replace('`', '``', $table);
		$escaped_columns = [];

		foreach ($columns as $column) {
			$escaped_columns[] = '`' . str_replace('`', '``', $column) . '`';
		}

		$rebuilt_rows = [];

		foreach ($rows as $row) {
			$rebuilt_values = [];

			foreach ($row as $item) {
				if ($item['type'] === 'string') {
					$rebuilt_values[] = '\'' . $this->db->escape($item['value']) . '\'';
				} else {
					$rebuilt_values[] = $item['value'];
				}
			}

			$rebuilt_rows[] = '(' . implode(', ', $rebuilt_values) . ')';
		}

		return 'INSERT INTO `' . $escaped_table . '` (' . implode(', ', $escaped_columns) . ') VALUES ' . implode(', ', $rebuilt_rows);
	}
}
