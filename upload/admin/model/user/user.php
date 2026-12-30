<?php
namespace Opencart\Admin\Model\User;
/**
 * Class User
 *
 * Can be loaded using $this->load->model('user/user');
 *
 * @package Opencart\Admin\Model\User
 */
class User extends \Opencart\System\Engine\Model {
	/**
	 * Add User
	 *
	 * Create a new user record in the database.
	 *
	 * @param array<string, mixed> $data array of data
	 *
	 * @return int
	 *
	 * @example
	 *
	 * $user_data = [
	 *     'username'      => 'Username',
	 *     'user_group_id' => 1,
	 *     'password'      => '',
	 *     'firstname'     => 'John',
	 *     'lastname'      => 'Doe',
	 *     'email'         => 'demo@opencart.com',
	 *     'image'         => 'user_image',
	 *     'status'        => 0
	 * ];
	 *
	 * $this->load->model('user/user');
	 *
	 * $user_id = $this->model_user_user->addUser($user_data);
	 */
	public function addUser(array $data): int {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "user` SET `username` = '" . $this->db->escape((string)$data['username']) . "', `user_group_id` = '" . (int)$data['user_group_id'] . "', `password` = '" . $this->db->escape(password_hash(html_entity_decode($data['password'], ENT_QUOTES, 'UTF-8'), PASSWORD_DEFAULT)) . "', `firstname` = '" . $this->db->escape((string)$data['firstname']) . "', `lastname` = '" . $this->db->escape((string)$data['lastname']) . "', `email` = '" . $this->db->escape((string)$data['email']) . "', `image` = '" . $this->db->escape((string)$data['image']) . "', `status` = '" . (bool)($data['status'] ?? 0) . "', `date_added` = NOW()");

		return $this->db->getLastId();
	}

	/**
	 * Edit User
	 *
	 * Edit user status record in the database.
	 *
	 * @param int                  $user_id primary key of the user record
	 * @param array<string, mixed> $data    array of data
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $user_data = [
	 *     'username'      => 'Username',
	 *     'user_group_id' => 1,
	 *     'password'      => '',
	 *     'firstname'     => 'John',
	 *     'lastname'      => 'Doe',
	 *     'email'         => 'demo@opencart.com',
	 *     'image'         => 'user_image',
	 *     'status'        => 1
	 * ];
	 *
	 * $this->load->model('user/user');
	 *
	 * $this->model_user_user->editUser($user_id, $user_data);
	 */
	public function editUser(int $user_id, array $data): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "user` SET `username` = '" . $this->db->escape((string)$data['username']) . "', `user_group_id` = '" . (int)$data['user_group_id'] . "', `firstname` = '" . $this->db->escape((string)$data['firstname']) . "', `lastname` = '" . $this->db->escape((string)$data['lastname']) . "', `email` = '" . $this->db->escape((string)$data['email']) . "', `image` = '" . $this->db->escape((string)$data['image']) . "', `status` = '" . (bool)($data['status'] ?? 0) . "' WHERE `user_id` = '" . (int)$user_id . "'");

		if ($data['password']) {
			$this->db->query("UPDATE `" . DB_PREFIX . "user` SET `password` = '" . $this->db->escape(password_hash(html_entity_decode($data['password'], ENT_QUOTES, 'UTF-8'), PASSWORD_DEFAULT)) . "' WHERE `user_id` = '" . (int)$user_id . "'");
		}
	}

	/**
	 * Edit Password
	 *
	 * Edit user password record in the database.
	 *
	 * @param int    $user_id  primary key of the user record
	 * @param string $password
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $this->model_user_user->editPassword($user_id, $password);
	 */
	public function editPassword(int $user_id, $password): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "user` SET `password` = '" . $this->db->escape(password_hash(html_entity_decode($password, ENT_QUOTES, 'UTF-8'), PASSWORD_DEFAULT)) . "' WHERE `user_id` = '" . (int)$user_id . "'");
	}

	/**
	 * Delete User
	 *
	 * Delete user record in the database.
	 *
	 * @param int $user_id primary key of the user record
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $this->model_user_user->deleteUser($user_id);
	 */
	public function deleteUser(int $user_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "user` WHERE `user_id` = '" . (int)$user_id . "'");

		$this->deleteAuthorizes($user_id);
		$this->deleteLogins($user_id);
	}

	/**
	 * Get User
	 *
	 * Get the record of the user record in the database.
	 *
	 * @param int $user_id primary key of the user record
	 *
	 * @return array<string, mixed> user record that has user ID
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $user_info = $this->model_user_user->getUser($user_id);
	 */
	public function getUser(int $user_id): array {
		$query = $this->db->query("SELECT *, (SELECT `ug`.`name` FROM `" . DB_PREFIX . "user_group` `ug` WHERE `ug`.`user_group_id` = `u`.`user_group_id`) AS `user_group` FROM `" . DB_PREFIX . "user` `u` WHERE `u`.`user_id` = '" . (int)$user_id . "'");

		return $query->row;
	}

	/**
	 * Get User By Username
	 *
	 * @param string $username
	 *
	 * @return array<string, mixed>
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $user_info = $this->model_user_user->getUserByUsername($username);
	 */
	public function getUserByUsername(string $username): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "user` WHERE `username` = '" . $this->db->escape($username) . "'");

		return $query->row;
	}

	/**
	 * Get User By Email
	 *
	 * @param string $email
	 *
	 * @return array<string, mixed>
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $user_info = $this->model_user_user->getUserByEmail($email);
	 */
	public function getUserByEmail(string $email): array {
		$query = $this->db->query("SELECT DISTINCT * FROM `" . DB_PREFIX . "user` WHERE LCASE(`email`) = '" . $this->db->escape(oc_strtolower($email)) . "'");

		return $query->row;
	}

	/**
	 * Get User By Code
	 *
	 * @param string $code
	 *
	 * @return array<string, mixed>
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $user_info = $this->model_user_user->getUserByCode($code);
	 */
	public function getUserByCode(string $code): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "user` WHERE `code` = '" . $this->db->escape($code) . "' AND `code` != ''");

		return $query->row;
	}

	/**
	 * Get Users
	 *
	 * Get the record of the user records in the database.
	 *
	 * @param array<string, mixed> $data array of filters
	 *
	 * @return array<int, array<string, mixed>> user records
	 *
	 * @example
	 *
	 * $filter_data = [
	 *     'filter_username'      => 'Username',
	 *     'filter_name'          => 'User Name',
	 *     'filter_email'         => 'demo@opencart.com',
	 *     'filter_user_group_id' => 1,
	 *     'filter_status'        => 1,
	 *     'filter_ip'            => '',
	 *     'sort'                 => 'username',
	 *     'order'                => 'DESC',
	 *     'start'                => 0,
	 *     'limit'                => 10
	 * ];
	 *
	 * $this->load->model('user/user');
	 *
	 * $results = $this->model_user_user->getUsers($filter_data);
	 */
	public function getUsers(array $data = []): array {
		$sql = "SELECT *, CONCAT(`u`.`firstname`, ' ', `u`.`lastname`) AS `name`, (SELECT `ug`.`name` FROM `" . DB_PREFIX . "user_group` `ug` WHERE `ug`.`user_group_id` = `u`.`user_group_id`) AS `user_group` FROM `" . DB_PREFIX . "user` `u`";

		$implode = [];

		if (!empty($data['filter_username'])) {
			$implode[] = "LCASE(`u`.`username`) LIKE '" . $this->db->escape(oc_strtolower($data['filter_username']) . '%') . "'";
		}

		if (!empty($data['filter_name'])) {
			$implode[] = "LCASE(CONCAT(`u`.`firstname`, ' ', `u`.`lastname`)) LIKE '" . $this->db->escape('%' . oc_strtolower($data['filter_name']) . '%') . "'";
		}

		if (!empty($data['filter_email'])) {
			$implode[] = "LCASE(`u`.`email`) LIKE '" . $this->db->escape(oc_strtolower($data['filter_email']) . '%') . "'";
		}

		if (!empty($data['filter_user_group_id'])) {
			$implode[] = "`u`.`user_group_id` = '" . (int)$data['filter_user_group_id'] . "'";
		}

		if (!empty($data['filter_ip'])) {
			$implode[] = "`u`.`user_id` IN (SELECT `user_id` FROM `" . DB_PREFIX . "user_login` WHERE `ip` LIKE '" . $this->db->escape('%' . oc_strtolower($data['filter_ip']) . '%') . "')";
		}

		if (isset($data['filter_status']) && $data['filter_status'] !== '') {
			$implode[] = "`u`.`status` = '" . (int)$data['filter_status'] . "'";
		}

		if ($implode) {
			$sql .= " WHERE " . implode(" AND ", $implode);
		}

		$sort_data = [
			'username',
			'name',
			'u.email',
			'user_group',
			'status',
			'ip',
			'u.date_added'
		];

		if (isset($data['sort']) && in_array($data['sort'], $sort_data, true)) {
			$sql .= " ORDER BY " . $data['sort'];
		} else {
			$sql .= " ORDER BY `username`";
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

			$sql .= " LIMIT " . (int)$data['start'] . "," . (int)$data['limit'];
		}

		$query = $this->db->query($sql);

		return $query->rows;
	}

	/**
	 * Get Total Users
	 *
	 * Get the total number of total user records in the database.
	 *
	 * @param array<string, mixed> $data array of filters
	 *
	 * @return int total number of user records
	 *
	 * @example
	 *
	 * $filter_data = [
	 *     'filter_username'      => 'Username',
	 *     'filter_name'          => 'User Name',
	 *     'filter_email'         => 'demo@opencart.com',
	 *     'filter_user_group_id' => 1,
	 *     'filter_status'        => 1,
	 *     'filter_ip'            => '',
	 *     'sort'                 => 'username',
	 *     'order'                => 'DESC',
	 *     'start'                => 0,
	 *     'limit'                => 10
	 * ];
	 *
	 * $this->load->model('user/user');
	 *
	 * $user_total = $this->model_user_user->getTotalUsers($filter_data);
	 */
	public function getTotalUsers(array $data = []): int {
		$sql = "SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "user` `u` ";

		$implode = [];

		if (!empty($data['filter_username'])) {
			$implode[] = "LCASE(`u`.`username`) LIKE '" . $this->db->escape(oc_strtolower($data['filter_username']) . '%') . "'";
		}

		if (!empty($data['filter_name'])) {
			$implode[] = "LCASE(CONCAT(`u`.`firstname`, ' ', `u`.`lastname`)) LIKE '" . $this->db->escape('%' . oc_strtolower($data['filter_name']) . '%') . "'";
		}

		if (!empty($data['filter_email'])) {
			$implode[] = "LCASE(`u`.`email`) LIKE '" . $this->db->escape(oc_strtolower($data['filter_email']) . '%') . "'";
		}

		if (!empty($data['filter_user_group_id'])) {
			$implode[] = "`u`.`user_group_id` = '" . (int)$data['filter_user_group_id'] . "'";
		}

		if (!empty($data['filter_ip'])) {
			$implode[] = "`u`.`user_id` IN (SELECT `user_id` FROM `" . DB_PREFIX . "user_login` WHERE `ip` LIKE '" . $this->db->escape('%' . oc_strtolower($data['filter_ip']) . '%') . "')";
		}

		if (isset($data['filter_status']) && $data['filter_status'] !== '') {
			$implode[] = "`u`.`status` = '" . (int)$data['filter_status'] . "'";
		}

		if ($implode) {
			$sql .= " WHERE " . implode(" AND ", $implode);
		}

		$query = $this->db->query($sql);

		return (int)$query->row['total'];
	}

	/**
	 * Get Total Users By Group ID
	 *
	 * Get the total number of total users by group records in the database.
	 *
	 * @param int $user_group_id primary key of the user group record
	 *
	 * @return int total number of user records that have user group ID
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $user_total = $this->model_user_user->getTotalUsersByGroupId($user_group_id);
	 */
	public function getTotalUsersByGroupId(int $user_group_id): int {
		$query = $this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "user` WHERE `user_group_id` = '" . (int)$user_group_id . "'");

		return (int)$query->row['total'];
	}

	/**
	 * Get Total Users By Email
	 *
	 * @param string $email
	 *
	 * @return int
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $user_total = $this->model_user_user->getTotalusersByEmail($email);
	 */
	public function getTotalUsersByEmail(string $email): int {
		$query = $this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "user` WHERE LCASE(`email`) = '" . $this->db->escape(oc_strtolower($email)) . "'");

		return (int)$query->row['total'];
	}

	/**
	 * Add Login
	 *
	 * Create a new user login record in the database.
	 *
	 * @param int                  $user_id primary key of the user record
	 * @param array<string, mixed> $data    array of data
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $user_login_data = [
	 *     'ip'         => '',
	 *     'user_agent' => ''
	 * ];
	 *
	 * $this->load->model('user/user');
	 *
	 * $this->model_user_user->addLogin($user_id, $user_login_data);
	 */
	public function addLogin(int $user_id, array $data): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "user_login` SET `user_id` = '" . (int)$user_id . "', `ip` = '" . $this->db->escape($data['ip']) . "', `user_agent` = '" . $this->db->escape($data['user_agent']) . "', `date_added` = NOW()");
	}

	/**
	 * Delete User Logins
	 *
	 * Delete user login records in the database.
	 *
	 * @param int $user_id primary key of the user record
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $this->model_user_user->deleteLogins($user_id);
	 */
	public function deleteLogins(int $user_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "user_login` WHERE `user_id` = '" . (int)$user_id . "'");
	}

	/**
	 * Get Logins
	 *
	 * Get the record of the user login records in the database.
	 *
	 * @param int $user_id primary key of the user record
	 * @param int $start
	 * @param int $limit
	 *
	 * @return array<int, array<string, mixed>> login records that have user ID
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $results = $this->model_user_user->getLogins($user_id, $start, $limit);
	 */
	public function getLogins(int $user_id, int $start = 0, int $limit = 10): array {
		if ($start < 0) {
			$start = 0;
		}

		if ($limit < 1) {
			$limit = 10;
		}

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "user_login` WHERE `user_id` = '" . (int)$user_id . "' ORDER BY `date_added` DESC LIMIT " . (int)$start . "," . (int)$limit);

		if ($query->num_rows) {
			return $query->rows;
		} else {
			return [];
		}
	}

	/**
	 * Get Total Logins
	 *
	 * Get the total number of total user login records in the database.
	 *
	 * @param int $user_id primary key of the user record
	 *
	 * @return int total number of login records that have user ID
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $login_total = $this->model_user_user->getTotalLogins($user_id);
	 */
	public function getTotalLogins(int $user_id): int {
		$query = $this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "user_login` WHERE `user_id` = '" . (int)$user_id . "'");

		if ($query->num_rows) {
			return (int)$query->row['total'];
		} else {
			return 0;
		}
	}

	/**
	 * Add Login Attempt
	 *
	 * Count a login attempt for a username, attempts older than 1 hour are removed.
	 *
	 * @param string $username
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $this->model_user_user->addLoginAttempt($username);
	 */
	public function addLoginAttempt(string $username): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "user_login_attempt` WHERE `date_added` < DATE_SUB(NOW(), INTERVAL 1 HOUR)");

		$this->db->query("INSERT INTO `" . DB_PREFIX . "user_login_attempt` SET `username` = '" . $this->db->escape($username) . "', `total` = '1', `date_added` = NOW() ON DUPLICATE KEY UPDATE `total` = `total` + 1");
	}

	/**
	 * Delete Login Attempts
	 *
	 * Delete the login attempts of a username in the database.
	 *
	 * @param string $username
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $this->model_user_user->deleteLoginAttempts($username);
	 */
	public function deleteLoginAttempts(string $username): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "user_login_attempt` WHERE `username` = '" . $this->db->escape($username) . "'");
	}

	/**
	 * Get Total Login Attempts
	 *
	 * Get the total number of login attempts for a username in the database.
	 *
	 * @param string $username
	 *
	 * @return int total number of login attempts
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $attempt_total = $this->model_user_user->getTotalLoginAttempts($username);
	 */
	public function getTotalLoginAttempts(string $username): int {
		$query = $this->db->query("SELECT `total` FROM `" . DB_PREFIX . "user_login_attempt` WHERE `username` = '" . $this->db->escape($username) . "'");

		if ($query->num_rows) {
			return (int)$query->row['total'];
		} else {
			return 0;
		}
	}

	/**
	 * Confirm Password
	 *
	 * Check the password of a logged in user again, before a change that can give access to the admin. A wrong password counts as a login attempt.
	 *
	 * @param int    $user_id  primary key of the user record
	 * @param string $password
	 *
	 * @return string language key of the error, empty if the password is right
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $error = $this->model_user_user->confirmPassword($this->user->getId(), $password);
	 */
	public function confirmPassword(int $user_id, string $password): string {
		$user_info = $this->getUser($user_id);

		if (!$user_info || !$password) {
			return 'error_current_password';
		}

		// Count before the password is checked, so parallel requests cannot get past the limit
		$this->addLoginAttempt($user_info['username']);

		if ($this->getTotalLoginAttempts($user_info['username']) > ((int)$this->config->get('config_login_attempts') ?: 5)) {
			return 'error_attempts';
		}

		if (!password_verify($password, $user_info['password'])) {
			return 'error_current_password';
		}

		$this->deleteLoginAttempts($user_info['username']);

		return '';
	}

	/**
	 * Add Authorize
	 *
	 * Create a new user authorize record in the database.
	 *
	 * @param int                  $user_id primary key of the user record
	 * @param array<string, mixed> $data    array of data
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $user_authorize_data = [
	 *     'token'      => '',
	 *     'ip'         => '',
	 *     'user_agent' => '',
	 *     'expire'     => 90
	 * ];
	 *
	 * $this->load->model('user/user');
	 *
	 * $this->model_user_user->addAuthorize($user_id, $user_authorize_data);
	 */
	public function addAuthorize(int $user_id, array $data): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "user_authorize` SET `user_id` = '" . (int)$user_id . "', `token` = '" . $this->db->escape(oc_token_hash($data['token'])) . "', `ip` = '" . $this->db->escape($data['ip']) . "', `user_agent` = '" . $this->db->escape($data['user_agent']) . "', `date_added` = NOW(), `date_expire` = DATE_ADD(NOW(), INTERVAL " . (int)$data['expire'] . " DAY)");
	}

	/**
	 * Edit Authorize Status
	 *
	 * Edit user authorize status record in the database.
	 *
	 * @param int  $user_authorize_id primary key of the user authorize record
	 * @param bool $status
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $this->model_user_user->editAuthorizeStatus($user_authorize_id, $status);
	 */
	public function editAuthorizeStatus(int $user_authorize_id, bool $status): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "user_authorize` SET `status` = '" . (bool)$status . "' WHERE `user_authorize_id` = '" . (int)$user_authorize_id . "'");
	}

	/**
	 * Add Authorize Attempt
	 *
	 * Count an attempt to enter the security code. The database adds it, so parallel requests are all counted.
	 *
	 * @param int $user_authorize_id primary key of the user authorize record
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $this->model_user_user->addAuthorizeAttempt($user_authorize_id);
	 */
	public function addAuthorizeAttempt(int $user_authorize_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "user_authorize` SET `total` = `total` + 1 WHERE `user_authorize_id` = '" . (int)$user_authorize_id . "'");
	}

	/**
	 * Edit Authorize Total
	 *
	 * Edit user authorize total record in the database.
	 *
	 * @param int $user_authorize_id primary key of the user authorize record
	 * @param int $total
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $this->model_user_user->editAuthorizeTotal($user_authorize_id, $total);
	 */
	public function editAuthorizeTotal(int $user_authorize_id, int $total): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "user_authorize` SET `total` = '" . (int)$total . "' WHERE `user_authorize_id` = '" . (int)$user_authorize_id . "'");
	}

	/**
	 * Edit Authorize Total By User ID
	 *
	 * Edit user authorize total by user record in the database.
	 *
	 * @param int $user_id primary key of the user record
	 * @param int $total
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $this->model_user_user->editAuthorizeTotalByUserId($user_id, $total);
	 */
	public function editAuthorizeTotalByUserId(int $user_id, int $total): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "user_authorize` SET `total` = '" . (int)$total . "' WHERE `user_id` = '" . (int)$user_id . "'");
	}

	/**
	 * Delete User Authorizes
	 *
	 * Delete user authorize records in the database.
	 *
	 * @param int $user_id           primary key of the user record
	 * @param int $user_authorize_id primary key of the user authorize record
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $this->model_user_user->deleteAuthorizes($user_id, $user_authorize_id);
	 */
	public function deleteAuthorizes(int $user_id, int $user_authorize_id = 0): void {
		$sql = "DELETE FROM `" . DB_PREFIX . "user_authorize` WHERE `user_id` = '" . (int)$user_id . "'";

		if ($user_authorize_id) {
			$sql .= " AND `user_authorize_id` = '" . (int)$user_authorize_id . "'";
		}

		$this->db->query($sql);
	}

	/**
	 * Delete Other User Authorizes
	 *
	 * Forget the trusted devices of the user, except the one with the given token. Devices which did not enter the
	 * code yet stay, because their failed attempts still count.
	 *
	 * @param int    $user_id primary key of the user record
	 * @param string $token   token of the device to keep
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $this->model_user_user->deleteOtherAuthorizes($user_id, $token);
	 */
	public function deleteOtherAuthorizes(int $user_id, string $token = ''): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "user_authorize` WHERE `user_id` = '" . (int)$user_id . "' AND `status` = '1' AND `token` != '" . $this->db->escape(oc_token_hash($token)) . "'");
	}

	/**
	 * Get Authorize
	 *
	 * Get the record of the user authorize record in the database.
	 *
	 * @param int $user_authorize_id primary key of the user authorize record
	 *
	 * @return array<string, mixed> authorize record that has user authorize ID
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $authorize_info = $this->model_user_user->getAuthorize($user_authorize_id);
	 */
	public function getAuthorize(int $user_authorize_id): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "user_authorize` WHERE `user_authorize_id` = '" . (int)$user_authorize_id . "'");

		return $query->row;
	}

	/**
	 * Get Authorize By Token
	 *
	 * @param int    $user_id primary key of the user record
	 * @param string $token
	 *
	 * @return array<string, mixed> authorize record that has user ID, token
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $authorize_info = $this->model_user_user->getAuthorizeByToken($user_id, $token);
	 */
	public function getAuthorizeByToken(int $user_id, string $token): array {
		$query = $this->db->query("SELECT *, (SELECT SUM(`total`) FROM `" . DB_PREFIX . "user_authorize` WHERE `user_id` = '" . (int)$user_id . "' AND `date_expire` > NOW()) AS `attempts` FROM `" . DB_PREFIX . "user_authorize` WHERE `user_id` = '" . (int)$user_id . "' AND `token` = '" . $this->db->escape(oc_token_hash($token)) . "' AND `date_expire` > NOW()");

		return $query->row;
	}

	/**
	 * Get Authorize Attempts
	 *
	 * Sum of failed code entries over all unexpired authorize records of a user.
	 *
	 * @param int $user_id primary key of the user record
	 *
	 * @return int
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $attempts = $this->model_user_user->getAuthorizeAttempts($user_id);
	 */
	public function getAuthorizeAttempts(int $user_id): int {
		$query = $this->db->query("SELECT SUM(`total`) AS `attempts` FROM `" . DB_PREFIX . "user_authorize` WHERE `user_id` = '" . (int)$user_id . "' AND `date_expire` > NOW()");

		return (int)$query->row['attempts'];
	}

	/**
	 * Get Authorizes
	 *
	 * Get the record of the user authorize records in the database.
	 *
	 * @param int $user_id
	 * @param int $start
	 * @param int $limit
	 * @param int $user_id primary key of the user record
	 *
	 * @return array<int, array<string, mixed>> authorize records
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $results = $this->model_user_user->getAuthorizes($user_id, $start, $limit);
	 */
	public function getAuthorizes(int $user_id, int $start = 0, int $limit = 10): array {
		if ($start < 0) {
			$start = 0;
		}

		if ($limit < 1) {
			$limit = 10;
		}

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "user_authorize` WHERE `user_id` = '" . (int)$user_id . "' LIMIT " . (int)$start . "," . (int)$limit);

		if ($query->num_rows) {
			return $query->rows;
		} else {
			return [];
		}
	}

	/**
	 * Get Total Authorizes
	 *
	 * Get the total number of total user authorize records in the database.
	 *
	 * @param int $user_id primary key of the user record
	 *
	 * @return int total number of authorize records that have user ID
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $authorize_total = $this->model_user_user->getTotalAuthorizes($user_id);
	 */
	public function getTotalAuthorizes(int $user_id): int {
		$query = $this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "user_authorize` WHERE `user_id` = '" . (int)$user_id . "'");

		if ($query->num_rows) {
			return (int)$query->row['total'];
		} else {
			return 0;
		}
	}

	/**
	 * Reset User Authorizes
	 *
	 * Reset user authorize record in the database.
	 *
	 * @param int $user_id primary key of the user record
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $this->model_user_user->resetAuthorizes($user_id);
	 */
	public function resetAuthorizes(int $user_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "user_authorize` SET `total` = '0' WHERE `user_id` = '" . (int)$user_id . "'");
	}

	/**
	 * Reserve Token
	 *
	 * Reserve a token if there is no valid one of this type yet. Of several requests at the same time only one gets it. addToken() replaces the reserved record.
	 *
	 * @param int    $user_id primary key of the user record
	 * @param string $type
	 *
	 * @return bool false if there is a valid token already
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $reserved = $this->model_user_user->reserveToken($user_id, $type);
	 */
	public function reserveToken(int $user_id, string $type): bool {
		$this->db->query("START TRANSACTION");

		// Lock the user, so that only one request at a time gets to the check
		$this->db->query("SELECT `user_id` FROM `" . DB_PREFIX . "user` WHERE `user_id` = '" . (int)$user_id . "' FOR UPDATE");

		$query = $this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "user_token` WHERE `user_id` = '" . (int)$user_id . "' AND `type` = '" . $this->db->escape($type) . "' AND DATE_ADD(`date_added`, INTERVAL 10 MINUTE) >= NOW()");

		$reserved = !$query->row['total'];

		if ($reserved) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "user_token` SET `user_id` = '" . (int)$user_id . "', `code` = '', `type` = '" . $this->db->escape($type) . "', `date_added` = NOW()");
		}

		$this->db->query("COMMIT");

		return $reserved;
	}

	/**
	 * Add Token
	 *
	 * Create a new user token record in the database.
	 *
	 * @param int    $user_id primary key of the user record
	 * @param string $type
	 * @param string $code
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $this->model_user_user->addToken($user_id, $code, $type);
	 */
	public function addToken(int $user_id, string $type, string $code): void {
		// In one step, so that reserveToken() always finds a token
		$this->db->query("START TRANSACTION");

		$this->db->query("DELETE FROM `" . DB_PREFIX . "user_token` WHERE `user_id` = '" . (int)$user_id . "' AND `type` = '" . $this->db->escape($type) . "'");

		$this->db->query("INSERT INTO `" . DB_PREFIX . "user_token` SET `user_id` = '" . (int)$user_id . "', `code` = '" . $this->db->escape(oc_token_hash($code)) . "', `type` = '" . $this->db->escape($type) . "', `date_added` = NOW()");

		$this->db->query("COMMIT");
	}

	/**
	 * Get Token By Code
	 *
	 * @param string $code
	 *
	 * @return array<string, mixed> token record that has user ID, code
	 *
	 * @example
	 *
	 * $this->load->model('user/user');
	 *
	 * $token_info = $this->model_user_user->getTokenByCode($user_id, $code);
	 */
	public function getTokenByCode(string $code): array {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "user_token` WHERE DATE_ADD(`date_added`, INTERVAL 10 MINUTE) < NOW()");

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "user_token` `ut` LEFT JOIN `" . DB_PREFIX . "user` `u` ON (`ut`.`user_id` = `u`.`user_id`) WHERE `ut`.`code` = '" . $this->db->escape(oc_token_hash($code)) . "'");

		return $query->row;
	}

	/**
	 * Delete Token By Code
	 *
	 * @param string $code
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('account/customer');
	 *
	 * $this->model_account_customer->deleteToken($customer_id);
	 */
	public function deleteTokenByCode(string $code): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "user_token` WHERE `code` = '" . $this->db->escape(oc_token_hash($code)) . "'");
	}
}
