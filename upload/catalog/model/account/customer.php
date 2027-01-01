<?php
class ModelAccountCustomer extends Model {
	public function addCustomer($data) {
		if (isset($data['customer_group_id']) && is_array($this->config->get('config_customer_group_display')) && in_array($data['customer_group_id'], $this->config->get('config_customer_group_display'))) {
			$customer_group_id = $data['customer_group_id'];
		} else {
			$customer_group_id = $this->config->get('config_customer_group_id');
		}

		$this->load->model('account/customer_group');

		$customer_group_info = $this->model_account_customer_group->getCustomerGroup($customer_group_id);

		$salt = token(9);
		$password = (new Cart\Password($this->db))->hash(DB_PREFIX . 'customer', $data['password'], $salt);

		$this->db->query("INSERT INTO " . DB_PREFIX . "customer SET customer_group_id = ?, store_id = ?, language_id = ?, firstname = ?, lastname = ?, email = ?, telephone = ?, custom_field = ?, salt = ?, password = ?, newsletter = ?, ip = ?, status = ?, date_added = NOW()", array(
			(int)$customer_group_id,
			(int)$this->config->get('config_store_id'),
			(int)$this->config->get('config_language_id'),
			$data['firstname'],
			$data['lastname'],
			$data['email'],
			$data['telephone'],
			isset($data['custom_field']['account']) ? json_encode($data['custom_field']['account']) : '',
			$salt,
			$password,
			isset($data['newsletter']) ? (int)$data['newsletter'] : 0,
			$this->request->server['REMOTE_ADDR'],
			(int)!$customer_group_info['approval']
		));

		$customer_id = $this->db->getLastId();

		if ($customer_group_info['approval']) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "customer_approval` SET customer_id = ?, type = 'customer', date_added = NOW()", array((int)$customer_id));
		}

		return $customer_id;
	}

	public function editCustomer($customer_id, $data) {
		$this->db->query("UPDATE " . DB_PREFIX . "customer SET firstname = ?, lastname = ?, email = ?, telephone = ?, custom_field = ? WHERE customer_id = ?", array(
			$data['firstname'],
			$data['lastname'],
			$data['email'],
			$data['telephone'],
			isset($data['custom_field']['account']) ? json_encode($data['custom_field']['account']) : '',
			(int)$customer_id
		));
	}

	public function editPassword($email, $password) {
		$salt = token(9);
		$password_hash = (new Cart\Password($this->db))->hash(DB_PREFIX . 'customer', $password, $salt);

		$this->db->query("UPDATE " . DB_PREFIX . "customer SET salt = ?, password = ?, code = '' WHERE LOWER(email) = ?", array($salt, $password_hash, utf8_strtolower($email)));
	}

	public function editAddressId($customer_id, $address_id) {
		$this->db->query("UPDATE " . DB_PREFIX . "customer SET address_id = ? WHERE customer_id = ?", array((int)$address_id, (int)$customer_id));
	}

	public function editCode($email, $code) {
		$this->db->query("UPDATE `" . DB_PREFIX . "customer` SET code = ? WHERE LCASE(email) = ?", array(token_time_hash($code), utf8_strtolower($email)));
	}

	// Of several requests at the same time only one gets true, and then nobody for 10 minutes. The code starts with its time.
	public function reserveCode($email) {
		$now = time();

		$this->db->query("UPDATE `" . DB_PREFIX . "customer` SET code = ? WHERE LCASE(email) = ? AND (code = '' OR LEFT(code, 8) < ? OR LEFT(code, 8) > ?)", array(sprintf('%08x', $now), utf8_strtolower($email), sprintf('%08x', $now - 600), sprintf('%08x', $now)));

		return $this->db->countAffected() > 0;
	}

	public function deleteCode($email) {
		$this->db->query("UPDATE `" . DB_PREFIX . "customer` SET code = '' WHERE LCASE(email) = ?", array(utf8_strtolower($email)));
	}

	public function editNewsletter($newsletter) {
		$this->db->query("UPDATE " . DB_PREFIX . "customer SET newsletter = ? WHERE customer_id = ?", array((int)$newsletter, (int)$this->customer->getId()));
	}

	public function getCustomer($customer_id) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "customer WHERE customer_id = ?", array((int)$customer_id));

		return $query->row;
	}

	public function getCustomerByEmail($email) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "customer WHERE LOWER(email) = ?", array(utf8_strtolower($email)));

		return $query->row;
	}

	public function getCustomerByCode($code) {
		if (!token_time_valid($code)) {
			return array();
		}

		$query = $this->db->query("SELECT customer_id, firstname, lastname, email FROM `" . DB_PREFIX . "customer` WHERE code = ? AND code != ''", array(token_time_hash($code)));

		return $query->row;
	}

	public function getCustomerByToken($token) {
		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "customer WHERE token = ? AND token != ''", array(token_hash($token)));

		$this->db->query("UPDATE " . DB_PREFIX . "customer SET token = ''");

		return $query->row;
	}

	public function getTotalCustomersByEmail($email) {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM " . DB_PREFIX . "customer WHERE LOWER(email) = ?", array(utf8_strtolower($email)));

		return $query->row['total'];
	}

	public function addTransaction($customer_id, $description, $amount = '', $order_id = 0) {
		$this->db->query("INSERT INTO " . DB_PREFIX . "customer_transaction SET customer_id = ?, order_id = ?, description = ?, amount = ?, date_added = NOW()", array((int)$customer_id, (int)$order_id, $description, (float)$amount));
	}

	public function deleteTransactionByOrderId($order_id) {
		$this->db->query("DELETE FROM " . DB_PREFIX . "customer_transaction WHERE order_id = ?", array((int)$order_id));
	}

	public function getTransactionTotal($customer_id) {
		$query = $this->db->query("SELECT SUM(amount) AS total FROM " . DB_PREFIX . "customer_transaction WHERE customer_id = ?", array((int)$customer_id));

		return $query->row['total'];
	}

	public function getTotalTransactionsByOrderId($order_id) {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM " . DB_PREFIX . "customer_transaction WHERE order_id = ?", array((int)$order_id));

		return $query->row['total'];
	}

	public function getRewardTotal($customer_id) {
		$query = $this->db->query("SELECT SUM(points) AS total FROM " . DB_PREFIX . "customer_reward WHERE customer_id = ?", array((int)$customer_id));

		return $query->row['total'];
	}

	public function getIps($customer_id) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "customer_ip` WHERE customer_id = ?", array((int)$customer_id));

		return $query->rows;
	}

	/**
	 * Checks the password of a logged in customer again, before a change that can take over the account or its money. A
	 * wrong password counts as a login attempt. Returns the language key of the error, or an empty string if it is right.
	 */
	public function confirmPassword($customer_id, $password) {
		$customer_info = $this->getCustomer($customer_id);

		if (!$customer_info || !$password || !is_string($password)) {
			return 'error_current_password';
		}

		// The same limit as in account/login
		$login_info = $this->getLoginAttempts($customer_info['email']);

		if ($login_info && ($login_info['total'] >= $this->config->get('config_login_attempts')) && strtotime('-1 hour') < strtotime($login_info['date_modified'])) {
			return 'error_attempts';
		}

		// Count before the password is checked, which takes longer, so that parallel requests are counted too
		$this->addLoginAttempt($customer_info['email']);

		if (!(new Cart\Password($this->db))->verify($password, $customer_info)) {
			return 'error_current_password';
		}

		$this->deleteLoginAttempts($customer_info['email']);

		return '';
	}

	/**
	 * Themes can have a template of their own for a page. If it does not have the field for the current password yet, the
	 * customer can not enter it, so the page does not ask for it.
	 */
	public function hasCurrentPassword($template) {
		return isset($this->request->post['current_password']) || strpos($this->load->view($template), 'name="current_password"') !== false;
	}

	public function addLoginAttempt($email) {
		$normalized_email = utf8_strtolower((string)$email);

		$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "customer_login WHERE email = ?", array($normalized_email));

		$now = date('Y-m-d H:i:s');

		if (!$query->num_rows) {
			$this->db->query("INSERT INTO " . DB_PREFIX . "customer_login SET email = ?, ip = ?, total = 1, date_added = ?, date_modified = ?", array($normalized_email, $this->request->server['REMOTE_ADDR'], $now, $now));
		} else {
			$this->db->query("UPDATE " . DB_PREFIX . "customer_login SET total = (total + 1), date_modified = ? WHERE customer_login_id = ?", array($now, (int)$query->row['customer_login_id']));
		}
	}

	public function getLoginAttempts($email) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "customer_login` WHERE email = ?", array(utf8_strtolower($email)));

		return $query->row;
	}

	public function deleteLoginAttempts($email) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "customer_login` WHERE email = ?", array(utf8_strtolower($email)));
	}

	public function addAffiliate($customer_id, $data) {
		$this->db->query("INSERT INTO " . DB_PREFIX . "customer_affiliate SET `customer_id` = ?, `company` = ?, `website` = ?, `tracking` = ?, `commission` = ?, `tax` = ?, `payment` = ?, `cheque` = ?, `paypal` = ?, `bank_name` = ?, `bank_branch_number` = ?, `bank_swift_code` = ?, `bank_account_name` = ?, `bank_account_number` = ?, custom_field = ?, `status` = ?", array(
			(int)$customer_id,
			$data['company'],
			$data['website'],
			token(64),
			(float)$this->config->get('config_affiliate_commission'),
			$data['tax'],
			$data['payment'],
			$data['cheque'],
			$data['paypal'],
			$data['bank_name'],
			$data['bank_branch_number'],
			$data['bank_swift_code'],
			$data['bank_account_name'],
			$data['bank_account_number'],
			isset($data['custom_field']['affiliate']) ? json_encode($data['custom_field']['affiliate']) : json_encode(array()),
			(int)!$this->config->get('config_affiliate_approval')
		));

		if ($this->config->get('config_affiliate_approval')) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "customer_approval` SET customer_id = ?, type = 'affiliate', date_added = NOW()", array((int)$customer_id));
		}
	}

	public function editAffiliate($customer_id, $data) {
		$this->db->query("UPDATE " . DB_PREFIX . "customer_affiliate SET `company` = ?, `website` = ?, `commission` = ?, `tax` = ?, `payment` = ?, `cheque` = ?, `paypal` = ?, `bank_name` = ?, `bank_branch_number` = ?, `bank_swift_code` = ?, `bank_account_name` = ?, `bank_account_number` = ?, custom_field = ? WHERE `customer_id` = ?", array(
			$data['company'],
			$data['website'],
			(float)$this->config->get('config_affiliate_commission'),
			$data['tax'],
			$data['payment'],
			$data['cheque'],
			$data['paypal'],
			$data['bank_name'],
			$data['bank_branch_number'],
			$data['bank_swift_code'],
			$data['bank_account_name'],
			$data['bank_account_number'],
			isset($data['custom_field']['affiliate']) ? json_encode($data['custom_field']['affiliate']) : json_encode(array()),
			(int)$customer_id
		));
	}

	public function getAffiliate($customer_id) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "customer_affiliate` WHERE `customer_id` = ?", array((int)$customer_id));

		return $query->row;
	}

	public function getAffiliateByTracking($tracking) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "customer_affiliate` WHERE `tracking` = ?", array($tracking));

		return $query->row;
	}			
}
