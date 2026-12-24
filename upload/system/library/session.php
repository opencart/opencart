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
	protected $session_id;
	protected $stored = array();
	protected $cookie = '';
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
			$this->session_id = $session_id;
		} else {
			exit('Error: Invalid session ID!');
		}
		
		$this->data = $this->adaptor->read($session_id);
		
		$this->stored = $this->data;
		
		return $session_id;
	}
	
	/**
	 * Sends the session ID to the browser. The login gives the browser a new ID. A page that is still loading must not
	 * replace it with the old one, so the cookie is only sent if it is new, or if half of its time is over and the session
	 * has not ended.
	 *
	 * @param	string	$name	name of the cookie
 	*/
	public function setCookie($name) {
		$this->cookie = $name;
		
		$lifetime = (int)ini_get('session.cookie_lifetime');
		
		$date = isset($this->data['cookie_date']) ? $this->data['cookie_date'] : 0;
		
		if (!isset($_COOKIE[$name]) || $_COOKIE[$name] !== $this->session_id || ($lifetime && $this->data && $date < time() - $lifetime / 2)) {
			if ($lifetime) {
				$this->data['cookie_date'] = time();
			}
			
			setcookie($name, $this->session_id, array(
				'expires'  => $lifetime ? time() + $lifetime : 0,
				'path'     => ini_get('session.cookie_path'),
				'domain'   => ini_get('session.cookie_domain'),
				'secure'   => (bool)ini_get('session.cookie_secure'),
				'httponly' => true,
				'samesite' => ini_get('session.cookie_samesite')
			));
		}
	}
	
	/**
	 * Replaces the session ID with a new one and keeps the data. This is done at every login and logout, so that nobody can
	 * go on with an ID from before. A session without a cookie keeps its ID, because it is the token of the API.
	 *
	 * @return	string
 	*/
	public function regenerate() {
		if ($this->cookie) {
			$data = $this->data;
			
			$this->adaptor->destroy($this->session_id);
			
			$this->start();
			
			$this->data = $data;
			
			$this->setCookie($this->cookie);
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
				$this->adaptor->write($this->session_id, $this->data);
			}
		} elseif (method_exists($this->adaptor, 'update')) {
			$this->adaptor->update($this->session_id, ($this->data !== $this->stored) ? $this->data : null);
		} else {
			// The adaptor of an extension does not have to have the method update()
			$data = $this->adaptor->read($this->session_id);
			
			if ($data) {
				$this->adaptor->write($this->session_id, ($this->data !== $this->stored) ? $this->data : $data);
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
		
		$this->adaptor->destroy($this->session_id);
	}
}
