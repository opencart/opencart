<?php
namespace Session;
class File {
	private $directory;

	public function read($session_id) {
		$file = DIR_SESSION . 'sess_' . basename($session_id);

		$handle = is_file($file) ? @fopen($file, 'r') : false;

		if (!$handle) {
			return array();
		}

		// Wait until another request has written the whole file
		flock($handle, LOCK_SH);

		$data = json_decode((string)stream_get_contents($handle), true);

		fclose($handle);

		return is_array($data) ? $data : array();
	}

	public function write($session_id, $data) {
		file_put_contents(DIR_SESSION . 'sess_' . basename($session_id), json_encode($data), LOCK_EX);

		return true;
	}

	/**
	 * Changes a session and extends its time, but only if it still exists. If the data is null, it stays as it is.
	 */
	public function update($session_id, $data) {
		$file = DIR_SESSION . 'sess_' . basename($session_id);

		// The mode r+ does not create the file
		$handle = is_file($file) ? @fopen($file, 'r+') : false;

		if (!$handle) {
			return false;
		}

		flock($handle, LOCK_EX);

		$json = ($data === null) ? (string)stream_get_contents($handle) : (string)json_encode($data);

		ftruncate($handle, 0);
		rewind($handle);
		fwrite($handle, $json);
		fclose($handle);

		return true;
	}

	public function destroy($session_id) {
		$file = DIR_SESSION . 'sess_' . basename($session_id);

		if (is_file($file)) {
			unlink($file);
		}
	}

	public function __destruct() {
		if (ini_get('session.gc_divisor')) {
			$gc_divisor = ini_get('session.gc_divisor');
		} else {
			$gc_divisor = 1;
		}

		if (ini_get('session.gc_probability')) {
			$gc_probability = ini_get('session.gc_probability');
		} else {
			$gc_probability = 1;
		}

		if ((rand() % $gc_divisor) < $gc_probability) {
			$expire = time() - ini_get('session.gc_maxlifetime');

			$files = glob(DIR_SESSION . 'sess_*');

			foreach ($files as $file) {
				if (filemtime($file) < $expire) {
					unlink($file);
				}
			}
		}
	}
}
