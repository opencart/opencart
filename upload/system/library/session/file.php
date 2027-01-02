<?php
namespace Opencart\System\Library\Session;
/**
 * Class File
 *
 * @package Opencart\System\Library\Session
 */
class File {
	/**
	 * @var object
	 */
	private object $config;

	/**
	 * Constructor
	 *
	 * @param \Opencart\System\Engine\Registry $registry
	 */
	public function __construct(\Opencart\System\Engine\Registry $registry) {
		$this->config = $registry->get('config');
	}

	/**
	 * Read
	 *
	 * @param string $session_id
	 *
	 * @return array<mixed>
	 */
	public function read(string $session_id): array {
		$file = DIR_SESSION . 'sess_' . basename($session_id);

		$handle = is_file($file) ? @fopen($file, 'r') : false;

		if (!$handle) {
			return [];
		}

		// Wait until another request has written the whole file
		flock($handle, LOCK_SH);

		$data = json_decode((string)stream_get_contents($handle), true);

		fclose($handle);

		return is_array($data) ? $data : [];
	}

	/**
	 * Write
	 *
	 * @param string       $session_id
	 * @param array<mixed> $data
	 *
	 * @return bool
	 */
	public function write(string $session_id, array $data): bool {
		file_put_contents(DIR_SESSION . 'sess_' . basename($session_id), json_encode($data), LOCK_EX);

		return true;
	}

	/**
	 * Change
	 *
	 * Changes a session and extends its time, but only if it still exists. No other request can change the session between
	 * the moment when its data is read and the moment when the new data is written.
	 *
	 * @param string                               $session_id
	 * @param callable(array<mixed>): array<mixed> $change     gets the data and returns the new data, it can be called more than once
	 *
	 * @return bool false if the session does not exist or could not be changed
	 */
	public function change(string $session_id, callable $change): bool {
		$file = DIR_SESSION . 'sess_' . basename($session_id);

		// The mode r+ does not create the file
		$handle = is_file($file) ? @fopen($file, 'r+') : false;

		if (!$handle) {
			return false;
		}

		flock($handle, LOCK_EX);

		$data = json_decode((string)stream_get_contents($handle), true);

		$json = (string)json_encode($change(is_array($data) ? $data : []));

		ftruncate($handle, 0);
		rewind($handle);
		fwrite($handle, $json);
		fclose($handle);

		return true;
	}

	/**
	 * Destroy
	 *
	 * @param string $session_id
	 *
	 * @return void
	 */
	public function destroy(string $session_id): void {
		$file = DIR_SESSION . 'sess_' . basename($session_id);

		if (is_file($file)) {
			unlink($file);
		}
	}

	/**
	 * GC
	 *
	 * @return void
	 */
	public function gc(): void {
		if (round(mt_rand(1, $this->config->get('session_divisor') / $this->config->get('session_probability'))) == 1) {
			$expire = time() - $this->config->get('session_expire');

			$files = glob(DIR_SESSION . 'sess_*');

			foreach ($files as $file) {
				if (is_file($file) && filemtime($file) < $expire) {
					unlink($file);
				}
			}
		}
	}
}
