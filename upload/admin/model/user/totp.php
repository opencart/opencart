<?php
namespace Opencart\Admin\Model\User;
/**
 * Class Totp
 *
 * The authenticator apps of the users.
 *
 * Can be loaded using $this->load->model('user/totp');
 *
 * @package Opencart\Admin\Model\User
 */
class Totp extends \Opencart\System\Engine\Model {
	/**
	 * Add Totp
	 *
	 * Turn on the authenticator app of a user. Replaces the one the user had before.
	 *
	 * @param int    $user_id primary key of the user record
	 * @param string $secret
	 * @param int    $step    step of the code that was used to turn it on
	 *
	 * @return array<int, string> recovery codes, only their hashes are stored
	 *
	 * @example
	 *
	 * $this->load->model('user/totp');
	 *
	 * $recovery = $this->model_user_totp->addTotp($user_id, $secret, $step);
	 */
	public function addTotp(int $user_id, string $secret, int $step): array {
		$recovery = [];

		for ($i = 0; $i < 8; $i++) {
			$recovery[] = oc_token(10);
		}

		$this->deleteTotp($user_id);

		$this->db->query("INSERT INTO `" . DB_PREFIX . "user_totp` SET `user_id` = '" . (int)$user_id . "', `secret` = '" . $this->db->escape($secret) . "', `step` = '" . (int)$step . "', `recovery` = '" . $this->db->escape(json_encode(array_map('oc_token_hash', $recovery))) . "', `date_added` = NOW(), `date_attempt` = NOW()");

		return $recovery;
	}

	/**
	 * Delete Totp
	 *
	 * @param int $user_id primary key of the user record
	 *
	 * @return void
	 *
	 * @example
	 *
	 * $this->load->model('user/totp');
	 *
	 * $this->model_user_totp->deleteTotp($user_id);
	 */
	public function deleteTotp(int $user_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "user_totp` WHERE `user_id` = '" . (int)$user_id . "'");
	}

	/**
	 * Get Totp
	 *
	 * @param int $user_id primary key of the user record
	 *
	 * @return array<string, mixed> empty if the user has no authenticator app
	 *
	 * @example
	 *
	 * $this->load->model('user/totp');
	 *
	 * $totp_info = $this->model_user_totp->getTotp($user_id);
	 */
	public function getTotp(int $user_id): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "user_totp` WHERE `user_id` = '" . (int)$user_id . "'");

		return $query->row;
	}

	/**
	 * Confirm Code
	 *
	 * Takes a code of the authenticator app or a recovery code. Both work only once.
	 *
	 * @param int    $user_id primary key of the user record
	 * @param string $code
	 *
	 * @return string key of the error message, empty if the code is right
	 *
	 * @example
	 *
	 * $this->load->model('user/totp');
	 *
	 * $error = $this->model_user_totp->confirmCode($this->user->getId(), $code);
	 */
	public function confirmCode(int $user_id, string $code): string {
		$totp_info = $this->getTotp($user_id);

		if (!$totp_info) {
			return 'error_code';
		}

		// 5 attempts per hour. They are counted before the code is checked, so parallel requests cannot get past the limit.
		$this->db->query("UPDATE `" . DB_PREFIX . "user_totp` SET `attempts` = '0', `date_attempt` = NOW() WHERE `user_id` = '" . (int)$user_id . "' AND `date_attempt` < DATE_SUB(NOW(), INTERVAL 1 HOUR)");
		$this->db->query("UPDATE `" . DB_PREFIX . "user_totp` SET `attempts` = `attempts` + 1 WHERE `user_id` = '" . (int)$user_id . "' AND `attempts` < '5'");

		if (!$this->db->countAffected()) {
			return 'error_code_attempts';
		}

		$code = strtolower((string)preg_replace('/[\s-]+/', '', $code));

		$totp = new \Opencart\System\Library\Totp($totp_info['secret']);

		$step = $totp->verify($code, (int)$totp_info['step']);

		if ($step) {
			$this->db->query("UPDATE `" . DB_PREFIX . "user_totp` SET `step` = '" . (int)$step . "', `attempts` = '0' WHERE `user_id` = '" . (int)$user_id . "' AND `step` < '" . (int)$step . "'");
		} else {
			$recovery = array_diff((array)json_decode($totp_info['recovery'], true), [oc_token_hash($code)]);

			$this->db->query("UPDATE `" . DB_PREFIX . "user_totp` SET `recovery` = '" . $this->db->escape(json_encode(array_values($recovery))) . "', `attempts` = '0' WHERE `user_id` = '" . (int)$user_id . "' AND `recovery` = '" . $this->db->escape($totp_info['recovery']) . "' AND `recovery` != '" . $this->db->escape(json_encode(array_values($recovery))) . "'");
		}

		// Nothing changes if the code is wrong, or if another request was faster with the same code
		return $this->db->countAffected() ? '' : 'error_code';
	}
}
