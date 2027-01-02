<?php
namespace Opencart\System\Library\Session;
/**
 * Class Redis
 *
 * @package Opencart\System\Library\Session
 */
class Redis {
	/**
	 * @var object
	 */
	private object $config;
	/**
	 * @var \Redis
	 */
	private \Redis $redis;
	/**
	 * @var string
	 */
	private string $prefix = '';

	/**
	 * Constructor
	 *
	 * @param \Opencart\System\Engine\Registry $registry
	 */
	public function __construct(\Opencart\System\Engine\Registry $registry) {
		$this->config = $registry->get('config');

		try {
			$this->redis = new \Redis();
			$this->redis->pconnect(CACHE_HOSTNAME, CACHE_PORT);
			$this->prefix = CACHE_PREFIX . '.session.'; // session prefix to identify session keys
		} catch (\RedisException $e) {
			throw new \Exception('Error: Could not connect to Redis session backend! Message: ' . $e->getMessage());
		}
	}

	/**
	 * Read
	 *
	 * @param string $session_id
	 *
	 * @return array<mixed>
	 */
	public function read(string $session_id): array {
		$data = $this->redis->get($this->prefix . $session_id);

		if (!$data) {
			return [];
		}

		$decoded = json_decode($data, true);

		return is_array($decoded) ? $decoded : [];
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
		if ($session_id) {
			$this->redis->set($this->prefix . $session_id, $data ? json_encode($data) : '', $this->config->get('session_expire'));
		}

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
		$key = $this->prefix . $session_id;
		$expire = (int)$this->config->get('session_expire');

		// It only fails if another request has changed the session in between, so then try it again with the new data
		for ($i = 0; $i < 100; $i++) {
			$this->redis->watch($key);

			$stored = $this->redis->get($key);

			if ($stored === false) {
				$this->redis->unwatch();

				return false;
			}

			$data = json_decode($stored, true);

			$new = $change(is_array($data) ? $data : []);

			$this->redis->multi();
			$this->redis->set($key, $new ? json_encode($new) : '', $expire);

			// Redis does not do this if the key has changed since watch()
			if ($this->redis->exec()) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Destroy
	 *
	 * @param string $session_id
	 *
	 * @return bool
	 */
	public function destroy(string $session_id): bool {
		$this->redis->unlink($this->prefix . $session_id);

		return true;
	}

	/**
	 * GC
	 *
	 * @return bool
	 */
	public function gc(): bool {
		// Redis will take care of Garbage Collection itself.

		return true;
	}
}
