<?php
/**
 * @package		OpenCart
 *
 * @author		Daniel Kerr
 * @copyright	Copyright (c) 2005 - 2022, OpenCart, Ltd. (https://www.opencart.com/)
 * @license		https://opensource.org/licenses/GPL-3.0
 *
 * @see		https://www.opencart.com
 */
namespace Opencart\System\Library;
/**
 * Class Session
 */
class Session {
	/**
	 * @var object
	 */
	protected object $adaptor;
	/**
	 * @var bool
	 */
	protected bool $admin;
	/**
	 * @var string
	 */
	protected string $session_id;
	/**
	 * @var array<mixed>
	 */
	public array $data = [];
	/**
	 * @var array<mixed> the data in the storage when this request has started the session
	 */
	protected array $stored = [];

	/**
	 * Constructor
	 *
	 * @param string                           $adaptor
	 * @param \Opencart\System\Engine\Registry $registry
	 */
	public function __construct(string $adaptor, \Opencart\System\Engine\Registry $registry) {
		$this->admin = $registry->get('config')->get('application') == 'Admin';

		$class = 'Opencart\System\Library\Session\\' . $adaptor;

		if (class_exists($class)) {
			$this->adaptor = new $class($registry);
			register_shutdown_function([&$this, 'close']);
			register_shutdown_function([&$this, 'gc']);
		} else {
			throw new \Exception('Error: Could not load session adaptor ' . $adaptor . ' session!');
		}
	}

	/**
	 * Get Session ID
	 *
	 * @return string
	 */
	public function getId(): string {
		return $this->session_id;
	}

	/**
	 * Get Hash
	 *
	 * Get the value to store instead of a session ID, for example in the database, in a file name or in a cache key.
	 *
	 * Anyone who has a session ID can use the session, so the ID must only be in the cookie of the visitor. The session
	 * ID is random, so a plain SHA-256 is enough. It is cut to 32 characters, the size of the columns in the database.
	 *
	 * The admin has another hash for the same ID, so a session of the storefront cannot be opened in the admin.
	 *
	 * @param string $session_id default is the current session ID
	 *
	 * @return string
	 */
	public function getHash(string $session_id = ''): string {
		$hash = substr(oc_token_hash($session_id ?: $this->session_id), 0, 32);

		return $this->admin ? $this->getAdminHash($hash) : $hash;
	}

	/**
	 * Get Admin Hash
	 *
	 * @param string $preview
	 *
	 * @return string
	 */
	protected function getAdminHash(string $preview): string {
		// A session ID cannot have a colon, so this is never the hash of a session of the storefront
		return substr(oc_token_hash('admin:' . $preview), 0, 32);
	}

	/**
	 * Get Preview
	 *
	 * Get the token that the admin gives to the storefront, see setPreview(). It is a hash of the session ID, so it does
	 * not open the admin.
	 *
	 * @return string
	 */
	public function getPreview(): string {
		return substr(oc_token_hash($this->session_id), 0, 32);
	}

	/**
	 * Set Preview
	 *
	 * Add the user who is logged in to the admin to a session of the storefront, for example to show the store in
	 * maintenance mode. The storefront gets nothing else from the session of the admin and cannot change it.
	 *
	 * Call it on every page, so the user is also removed when the session of the admin has ended.
	 *
	 * @param string $preview token from getPreview()
	 *
	 * @return void
	 */
	public function setPreview(string $preview): void {
		unset($this->data['user_id'], $this->data['user_hash']);

		if ($preview) {
			$data = $this->adaptor->read($this->getAdminHash($preview));

			$this->data += array_intersect_key($data, ['user_id' => true, 'user_hash' => true]);
		}
	}

	/**
	 * Start
	 *
	 * Starts a session.
	 *
	 * @param string $session_id
	 *
	 * @return string returns the current session ID
	 */
	public function start(string $session_id = ''): string {
		if (!$session_id) {
			$session_id = substr(bin2hex(openssl_random_pseudo_bytes(26)), 0, 26);
		}

		if (preg_match('/^[a-zA-Z0-9,\-]{22,52}$/', $session_id)) {
			$this->session_id = $session_id;
		} else {
			throw new \Exception('Error: Invalid session ID!');
		}

		// The adaptor only gets the hash, so the session ID is not in the storage
		$this->data = $this->adaptor->read($this->getHash());

		$this->stored = $this->data;

		return $session_id;
	}

	/**
	 * Regenerate
	 *
	 * Replaces the session ID with a new one and keeps the session data.
	 * Call it whenever the privilege level changes (login), so a session ID known before login cannot be reused after it.
	 *
	 * @return string returns the new session ID
	 */
	public function regenerate(): string {
		$data = $this->data;

		$this->adaptor->destroy($this->getHash());

		$session_id = $this->start();

		$this->data = $data;

		return $session_id;
	}

	/**
	 * Close
	 *
	 * Writes the session data to storage
	 *
	 * The requests of a visitor can run at the same time. So a request does not write data that it has not changed, and it can
	 * not bring back a session that another request has ended. Otherwise a page that is still loading could undo a logout.
	 *
	 * @return void
	 */
	public function close(): void {
		$session_id = $this->getHash();

		if (!$this->stored) {
			// A new session, it does not have to be in the storage as long as it is empty
			if ($this->data) {
				$this->adaptor->write($session_id, $this->data);
			}
		} elseif (method_exists($this->adaptor, 'change')) {
			$removed = array_diff_key($this->stored, $this->data);
			$changed = array_filter($this->data, fn ($value, $key): bool => !array_key_exists($key, $this->stored) || $value !== $this->stored[$key], ARRAY_FILTER_USE_BOTH);

			// Another request can have changed other values since this one has read the session, so keep these
			$this->adaptor->change($session_id, fn (array $data): array => $changed + array_diff_key($data, $removed));
		} else {
			// The adaptor of an extension does not have to have the method change()
			$data = $this->adaptor->read($session_id);

			if ($data) {
				$this->adaptor->write($session_id, ($this->data !== $this->stored) ? $this->data : $data);
			}
		}

		$this->stored = $this->data;
	}

	/**
	 * Take
	 *
	 * Removes a value from the session and returns it. If several requests take the same value at the same time, only one of
	 * them gets it. So use this for values that are only valid once, such as the code of a captcha.
	 *
	 * @param string $key
	 *
	 * @return mixed null if there is no such value, or if another request has already taken it
	 */
	public function take(string $key) {
		$value = $this->data[$key] ?? null;

		// A value that this request has set itself is not in the storage yet
		if (isset($this->stored[$key]) && $value === $this->stored[$key] && method_exists($this->adaptor, 'change')) {
			$taken = null;

			$success = $this->adaptor->change($this->getHash(), function(array $data) use ($key, &$taken): array {
				$taken = $data[$key] ?? null;

				unset($data[$key]);

				return $data;
			});

			$value = $success ? $taken : null;

			unset($this->stored[$key]);
		}

		unset($this->data[$key]);

		return $value;
	}

	/**
	 * Destroy
	 *
	 * Deletes the current session from storage
	 *
	 * @return void
	 */
	public function destroy(): void {
		$this->data = [];
		$this->stored = [];

		$this->adaptor->destroy($this->getHash());
	}

	/**
	 * GC
	 *
	 * Garbage Collection
	 *
	 * @return void
	 */
	public function gc(): void {
		$this->adaptor->gc();
	}
}
