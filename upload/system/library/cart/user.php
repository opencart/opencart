<?php
namespace Cart;
class User {
	private $user_id;
	private $user_group_id;
	private $username;
	private $permission = array();
	private $db;
	private $request;
	private $session;

	public function __construct($registry) {
		$this->db = $registry->get('db');
		$this->request = $registry->get('request');
		$this->session = $registry->get('session');

		if (isset($this->session->data['user_id'])) {
			$user_query = $this->db->query("SELECT * FROM " . DB_PREFIX . "user WHERE user_id = '" . (int)$this->session->data['user_id'] . "' AND status = '1'");

			// The session ends when the password was changed
			$user_query = (new Password($this->db))->session($user_query, $this->session, 'user_hash');

			if ($user_query->num_rows) {
				$this->user_id = $user_query->row['user_id'];
				$this->username = $user_query->row['username'];
				$this->user_group_id = $user_query->row['user_group_id'];

				$this->db->query("UPDATE " . DB_PREFIX . "user SET ip = '" . $this->db->escape($this->request->server['REMOTE_ADDR']) . "' WHERE user_id = '" . (int)$this->session->data['user_id'] . "'");

				$user_group_query = $this->db->query("SELECT permission FROM " . DB_PREFIX . "user_group WHERE user_group_id = '" . (int)$user_query->row['user_group_id'] . "'");

				$permissions = json_decode($user_group_query->row['permission'], true);

				if (is_array($permissions)) {
					foreach ($permissions as $key => $value) {
						$this->permission[$key] = $value;
					}
				}
			} else {
				$this->logout();

				// The same as in common/logout
				unset($this->session->data['user_token']);
			}
		}
	}

	public function login($username, $password) {
		$user_query = $this->db->query("SELECT * FROM " . DB_PREFIX . "user WHERE username = '" . $this->db->escape($username) . "' AND status = '1'");

		$user_query = (new Password($this->db))->login(DB_PREFIX . 'user', 'user_id', $user_query, $password);

		if ($user_query->num_rows) {
			// A new session ID, so that nobody can go on with the one from before the login. The cart of a guest in this browser goes with it
			$session_id = $this->session->getId();

			$this->session->regenerate();

			$this->db->query("UPDATE " . DB_PREFIX . "cart SET session_id = '" . $this->db->escape($this->session->getId()) . "' WHERE api_id = '0' AND customer_id = '0' AND session_id = '" . $this->db->escape($session_id) . "'");

			$this->session->data['user_id'] = $user_query->row['user_id'];
			$this->session->data['user_hash'] = hash('sha256', $user_query->row['password']);

			$this->user_id = $user_query->row['user_id'];
			$this->username = $user_query->row['username'];
			$this->user_group_id = $user_query->row['user_group_id'];

			$user_group_query = $this->db->query("SELECT permission FROM " . DB_PREFIX . "user_group WHERE user_group_id = '" . (int)$user_query->row['user_group_id'] . "'");

			$permissions = json_decode($user_group_query->row['permission'], true);

			if (is_array($permissions)) {
				foreach ($permissions as $key => $value) {
					$this->permission[$key] = $value;
				}
			}

			return true;
		} else {
			return false;
		}
	}

	public function logout() {
		unset($this->session->data['user_id']);
		unset($this->session->data['user_hash']);

		$this->user_id = '';
		$this->username = '';
	}

	public function hasPermission($key, $value) {
		if (isset($this->permission[$key])) {
			return in_array($value, $this->permission[$key]);
		} else {
			return false;
		}
	}

	// Whoever may manage both users and user groups can reach every permission. This needs all four permissions, because the
	// page can not be used without access. Without a parameter the permissions of the user are checked.
	public function hasFullAccess($permission = null) {
		if ($permission === null) {
			$permission = $this->permission;
		}

		foreach (array('access', 'modify') as $key) {
			foreach (array('user/user', 'user/user_permission') as $route) {
				if (!isset($permission[$key]) || !in_array($route, (array)$permission[$key], true)) {
					return false;
				}
			}
		}

		return true;
	}

	// The first of these permissions that the user does not have, and so may not give to others. Empty if there is none.
	public function getMissingPermission($permission) {
		// An administrator needs this after an upgrade, to add the permissions of new pages
		if ($this->hasFullAccess()) {
			return '';
		}

		foreach ($permission as $key => $routes) {
			foreach ((array)$routes as $route) {
				if (!is_string($route) || !$this->hasPermission($key, $route)) {
					return (is_string($route) ? $route : '?') . ' (' . $key . ')';
				}
			}
		}

		return '';
	}

	public function isLogged() {
		return $this->user_id;
	}

	public function getId() {
		return $this->user_id;
	}

	public function getUserName() {
		return $this->username;
	}

	public function getGroupId() {
		return $this->user_group_id;
	}
}