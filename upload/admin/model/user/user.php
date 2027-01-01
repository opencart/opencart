<?php
class ModelUserUser extends Model {
	public function addUser($data) {
		$salt = token(9);
		$password = (new Cart\Password($this->db))->hash(DB_PREFIX . 'user', $data['password'], $salt);

		$this->db->query("INSERT INTO `" . DB_PREFIX . "user` SET username = ?, user_group_id = ?, salt = ?, password = ?, firstname = ?, lastname = ?, email = ?, image = ?, status = ?, date_added = NOW()", array($data['username'], (int)$data['user_group_id'], $salt, $password, $data['firstname'], $data['lastname'], $data['email'], $data['image'], (int)$data['status']));

		return $this->db->getLastId();
	}

	public function editUser($user_id, $data) {
		$this->db->query("UPDATE `" . DB_PREFIX . "user` SET username = ?, user_group_id = ?, firstname = ?, lastname = ?, email = ?, image = ?, status = ? WHERE user_id = ?", array($data['username'], (int)$data['user_group_id'], $data['firstname'], $data['lastname'], $data['email'], $data['image'], (int)$data['status'], (int)$user_id));

		if ($data['password']) {
			$salt = token(9);
			$password = (new Cart\Password($this->db))->hash(DB_PREFIX . 'user', $data['password'], $salt);

			$this->db->query("UPDATE `" . DB_PREFIX . "user` SET salt = ?, password = ? WHERE user_id = ?", array($salt, $password, (int)$user_id));
		}
	}

	public function editPassword($user_id, $password) {
		$salt = token(9);
		$password_hash = (new Cart\Password($this->db))->hash(DB_PREFIX . 'user', $password, $salt);

		$this->db->query("UPDATE `" . DB_PREFIX . "user` SET salt = ?, password = ?, code = '' WHERE user_id = ?", array($salt, $password_hash, (int)$user_id));
	}

	public function editCode($email, $code) {
		$this->db->query("UPDATE `" . DB_PREFIX . "user` SET code = ? WHERE LCASE(email) = ?", array(token_time_hash($code), utf8_strtolower($email)));
	}

	// Of several requests at the same time only one gets true, and then nobody for 10 minutes. The code starts with its time.
	public function reserveCode($email) {
		$now = time();

		$this->db->query("UPDATE `" . DB_PREFIX . "user` SET code = ? WHERE LCASE(email) = ? AND (code = '' OR LEFT(code, 8) < ? OR LEFT(code, 8) > ?)", array(sprintf('%08x', $now), utf8_strtolower($email), sprintf('%08x', $now - 600), sprintf('%08x', $now)));

		return $this->db->countAffected() > 0;
	}

	public function deleteCode($email) {
		$this->db->query("UPDATE `" . DB_PREFIX . "user` SET code = '' WHERE LCASE(email) = ?", array(utf8_strtolower($email)));
	}

	public function deleteUser($user_id) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "user` WHERE user_id = ?", array((int)$user_id));
	}

	public function getUser($user_id) {
		$query = $this->db->query("SELECT *, (SELECT ug.name FROM `" . DB_PREFIX . "user_group` ug WHERE ug.user_group_id = u.user_group_id) AS user_group FROM `" . DB_PREFIX . "user` u WHERE u.user_id = ?", array((int)$user_id));

		return $query->row;
	}

	public function getUserByUsername($username) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "user` WHERE username = ?", array($username));

		return $query->row;
	}

	public function getUserByEmail($email) {
		$query = $this->db->query("SELECT DISTINCT * FROM `" . DB_PREFIX . "user` WHERE LCASE(email) = ?", array(utf8_strtolower($email)));

		return $query->row;
	}

	public function getUserByCode($code) {
		if (!token_time_valid($code)) {
			return array();
		}

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "user` WHERE code = ? AND code != ''", array(token_time_hash($code)));

		return $query->row;
	}

	public function getUsers($data = array()) {
		$sql = "SELECT * FROM `" . DB_PREFIX . "user`";
		$params = array();

		$sort_data = array(
			'username',
			'status',
			'date_added'
		);

		if (isset($data['sort']) && in_array($data['sort'], $sort_data, true)) {
			$sql .= " ORDER BY " . $data['sort'];
		} else {
			$sql .= " ORDER BY username";
		}

		if (isset($data['order']) && ($data['order'] == 'DESC')) {
			$sql .= " DESC";
		} else {
			$sql .= " ASC";
		}

		if (isset($data['start']) || isset($data['limit'])) {
			if ($data['start'] < 0) {
				$data['start'] = 0;
			}

			if ($data['limit'] < 1) {
				$data['limit'] = 20;
			}

			$sql .= " LIMIT ?, ?";
			$params[] = (int)$data['start'];
			$params[] = (int)$data['limit'];
		}

		$query = $this->db->query($sql, $params);

		return $query->rows;
	}

	public function getTotalUsers() {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "user`");

		return $query->row['total'];
	}

	public function getTotalUsersByGroupId($user_group_id) {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "user` WHERE user_group_id = ?", array((int)$user_group_id));

		return $query->row['total'];
	}

	public function getTotalUsersByEmail($email) {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "user` WHERE LCASE(email) = ?", array(utf8_strtolower($email)));

		return $query->row['total'];
	}

	/**
	 * Checks the password of a logged in user again, before a change that can give access to the admin. A wrong
	 * password counts as a login attempt. Returns the language key of the error, or an empty string if it is right.
	 */
	public function confirmPassword($user_id, $password) {
		$user_info = $this->getUser($user_id);

		if (!$user_info || !$password || !is_string($password)) {
			return 'error_current_password';
		}

		// The same limit as in common/login
		$login_info = $this->getLoginAttempts($user_info['username']);

		if ($login_info && ($login_info['total'] >= $this->config->get('config_login_attempts')) && strtotime('-1 hour') < strtotime($login_info['date_modified'])) {
			return 'error_attempts';
		}

		// Count before the password is checked, which takes longer, so that parallel requests are counted too
		$this->addLoginAttempt($user_info['username']);

		if (!(new Cart\Password($this->db))->verify($password, $user_info)) {
			return 'error_current_password';
		}

		$this->deleteLoginAttempts($user_info['username']);

		return '';
	}

	/**
	 * The attempts are in the same table as those of the customers, so they are stored under a name that a login in the
	 * storefront cannot use.
	 */
	private function getLoginName($username) {
		// The database also finds a user by other spellings of the username, these must count as one
		$user_info = $this->getUserByUsername((string)$username);

		return 'user:' . hash_hmac('sha256', utf8_strtolower($user_info ? $user_info['username'] : (string)$username), (string)$this->config->get('config_encryption'));
	}

	public function addLoginAttempt($username) {
		$name = $this->getLoginName($username);

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "customer_login WHERE email = ?", array($name));

		$now = date('Y-m-d H:i:s');

		if (!$query->num_rows) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "customer_login SET email = ?, ip = ?, total = 1, date_added = ?, date_modified = ?", array($name, $this->request->server['REMOTE_ADDR'], $now, $now));
		} else {
			$this->db->query("UPDATE " . DB_PREFIX . "customer_login SET total = (total + 1), date_modified = ? WHERE customer_login_id = ?", array($now, (int)$query->row['customer_login_id']));
		}
	}

	public function getLoginAttempts($username) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "customer_login` WHERE email = ?", array($this->getLoginName($username)));

		return $query->row;
	}

	public function deleteLoginAttempts($username) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "customer_login` WHERE email = ?", array($this->getLoginName($username)));
	}
}