<?php
/**
 * @package		OpenCart
 * @author		Daniel Kerr
 * @copyright	Copyright (c) 2005 - 2017, OpenCart, Ltd. (https://www.opencart.com/)
 * @license		https://opensource.org/licenses/GPL-3.0
 * @link		https://www.opencart.com
*/

/**
* Session class
*/
class Session {
	protected $adaptor;
	protected $config;
	protected $session_id;
	protected $stored = array();
	protected $cookie = false;
	protected $admin = false;
	public $data = array();

	/**
	 * Constructor
	 *
	 * @param	string	$adaptor
	 * @param	object	$registry
 	*/
	public function __construct($adaptor, $registry = '') {
		$class = 'Session\\' . $adaptor;
		
		if (class_exists($class)) {
			if ($registry) {
				$this->adaptor = new $class($registry);
				$this->config = $registry->get('config');
			} else {
				$this->adaptor = new $class();
			}	
			
			register_shutdown_function(array($this, 'close'));
		} else {
			trigger_error('Error: Could not load cache adaptor ' . $adaptor . ' session!');
			exit();
		}	
	}
	
	/**
	 * 
	 *
	 * @return	string
 	*/	
	public function getId() {
		return $this->session_id;
	}

	/**
	 * Makes this a session of the admin. Call it before start(). Sessions that the admin opens for the API do not get this,
	 * because the storefront uses them.
 	*/
	public function setAdmin() {
		$this->admin = true;
	}
	
	/**
	 * The name of a session in the storage. For the admin it is a hash of the ID. So an ID from the storefront does not open
	 * a session of the admin, and neither do the names in the storage.
	 *
	 * @param	string	$session_id
	 *
	 * @return	string
 	*/
	protected function getKey($session_id) {
		return $this->admin ? $this->getAdminKey($this->getPreview($session_id)) : $session_id;
	}
	
	protected function getAdminKey($preview) {
		return substr(hash('sha256', 'admin:' . $preview), 0, 32);
	}
	
	/**
	 * The token with which the storefront finds out who is logged in to the admin, see setPreview(). It is a hash of the ID, so
	 * it does not open the admin.
	 *
	 * @param	string	$session_id	the ID of this session if it is empty
	 *
	 * @return	string
 	*/
	public function getPreview($session_id = '') {
		return substr(hash('sha256', $session_id ? $session_id : $this->session_id), 0, 32);
	}
	
	/**
	 * Adds the user who is logged in to the admin to a session of the storefront, for example to show the store in maintenance
	 * mode. This is done on every page, so the user is also removed when the session of the admin has ended.
	 *
	 * @param	string	$preview	the token from getPreview()
 	*/
	public function setPreview($preview) {
		$data = array();
		
		if (is_string($preview) && preg_match('/^[0-9a-f]{32}$/', $preview)) {
			$data = $this->adaptor->read($this->getAdminKey($preview));
		}
		
		foreach (array('user_id', 'user_hash') as $key) {
			if (isset($data[$key])) {
				$this->data[$key] = $data[$key];
			} else {
				unset($this->data[$key]);
			}
		}
		
		// From a session that the admin and the storefront have shared before
		unset($this->data['user_token']);
	}
	
	/**
	 *
	 *
	 * @param	string	$session_id
	 *
	 * @return	string
 	*/	
	public function start($session_id = '') {
		if (!$session_id) {
			if (function_exists('random_bytes')) {
				$session_id = substr(bin2hex(random_bytes(26)), 0, 26);
			} else {
				$session_id = substr(bin2hex(openssl_random_pseudo_bytes(26)), 0, 26);
			}
		}

		if (preg_match('/^[a-zA-Z0-9,\-]{22,52}$/', $session_id)) {
			// Did the ID come with the cookie? If an extension starts the session once more, for example for an app, it has its own ID
			$this->cookie = !$this->session_id && in_array($session_id, $_COOKIE, true);

			$this->session_id = $session_id;
		} else {
			exit('Error: Invalid session ID!');
		}
		
		$this->data = $this->adaptor->read($this->getKey($session_id));
		
		$this->stored = $this->data;
		
		return $session_id;
	}
	
	/**
	 * Replaces the session ID with a new one and keeps the data. This is done at every login and logout, so that nobody can
	 * go on with an ID from before. The cookie that the page has set gets the new ID and keeps everything else, because a
	 * modification can have changed it. An ID that did not come with the cookie stays, it belongs to the API or to an app.
	 *
	 * @return	string
 	*/
	public function regenerate() {
		$name = $this->config ? $this->config->get('session_name') : '';
		
		$cookies = preg_grep('/^Set-Cookie:/i', headers_list());
		$pattern = '/^Set-Cookie: ' . preg_quote($name, '/') . '=[^;]*/';
		
		if ($this->cookie && preg_grep($pattern, $cookies) && !headers_sent()) {
			$data = $this->data;
			
			$this->adaptor->destroy($this->getKey($this->session_id));
			
			$this->start();
			
			$this->data = $data;
			
			header_remove('Set-Cookie');
			
			// Some payment extensions have sent the cookie once more, for the domain. It would bring back the old ID
			if (substr_count($_SERVER['HTTP_COOKIE'], $name . '=') > 1) {
				setcookie($name, '', 1, '/', $_SERVER['SERVER_NAME']);
			}
			
			foreach ($cookies as $cookie) {
				header(preg_replace($pattern, 'Set-Cookie: ' . $name . '=' . $this->session_id, $cookie), false);
			}
		}
		
		return $this->session_id;
	}
	
	/**
	 * The requests of a visitor can run at the same time. So a request does not write data that it has not changed, and it
	 * can not bring back a session that another request has ended. Otherwise a page that is still loading could undo a logout.
 	*/
	public function close() {
		if (!$this->session_id) {
			return;
		}
		
		if (!$this->stored) {
			// A new session, it does not have to be in the storage as long as it is empty
			if ($this->data) {
				$this->adaptor->write($this->getKey($this->session_id), $this->data);
			}
		} elseif (method_exists($this->adaptor, 'update')) {
			$this->adaptor->update($this->getKey($this->session_id), ($this->data !== $this->stored) ? $this->data : null);
		} else {
			// The adaptor of an extension does not have to have the method update()
			$data = $this->adaptor->read($this->getKey($this->session_id));
			
			if ($data) {
				$this->adaptor->write($this->getKey($this->session_id), ($this->data !== $this->stored) ? $this->data : $data);
			}
		}
		
		$this->stored = $this->data;
	}
	
	/**
	 * 
 	*/	
	public function destroy() {
		$this->data = array();
		
		$this->stored = array();
		
		$this->adaptor->destroy($this->getKey($this->session_id));
	}
}
