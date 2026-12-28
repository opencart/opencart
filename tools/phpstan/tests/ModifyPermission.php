<?php

namespace Opencart\Admin\Controller\Tests;

use Opencart\System\Engine\Controller;

/**
 * Examples for ModifyPermissionRule. PHPStan is the test runner: an example without a comment must not be reported, and
 * PHPStan also fails if an example with "phpstan-ignore" is no longer reported.
 */
class ModifyPermission extends Controller {
	public function safe(): void {
		$json = [];

		if (!$this->user->hasPermission('modify', 'tool/notification')) {
			$json['error'] = 'error';
		}

		if (!$json) {
			$this->model_tool_notification->deleteNotification(1);
		}

		if (empty($json['error'])) {
			$this->model_tool_notification->deleteNotification(1);
		}

		if (!isset($json['error']) && $this->model_tool_notification->getTotalNotifications()) {
			foreach ([1, 2] as $notification_id) {
				$this->remove($notification_id);
			}
		}
	}

	public function safeWithReturn(): void {
		if (!isset($this->session->data['user_token']) || !$this->user->hasPermission('modify', 'tool/notification')) {
			return;
		}

		$this->model_tool_notification->deleteNotification(1);
	}

	public function safeWithElse(): void {
		if (!$this->user->hasPermission('modify', 'tool/notification')) {
			$this->response->setOutput('error');
		} else {
			$this->model_tool_notification->deleteNotification(1);
		}

		if ($this->user->hasPermission('modify', 'tool/notification') && $this->config->get('config_status')) {
			$this->model_tool_notification->deleteNotification(1);
		}
	}

	public function safeRead(): void {
		$sql = "SELECT * FROM `notification`";

		$this->db->query($sql . " LIMIT 1");
		$this->model_tool_notification->getNotifications();
		$this->model_tool_image->resize('image.png', 10, 10);

		fopen('file', 'r');
	}

	public function missing(): void {
		$this->model_tool_notification->deleteNotification(1); // @phpstan-ignore opencart.modifyPermission
		$this->db->query("DELETE FROM `notification`"); // @phpstan-ignore opencart.modifyPermission
		$this->remove(1); // @phpstan-ignore opencart.modifyPermission

		unlink('file'); // @phpstan-ignore opencart.modifyPermission
		fopen('file', 'w'); // @phpstan-ignore opencart.modifyPermission
	}

	public function wrongPermission(): void {
		$json = [];

		if (!$this->user->hasPermission('access', 'tool/notification')) {
			$json['error'] = 'error';
		}

		if (!$json) {
			$this->model_tool_notification->deleteNotification(1); // @phpstan-ignore opencart.modifyPermission
		}
	}

	public function errorNotUsed(): void {
		$json = [];

		if (!$this->user->hasPermission('modify', 'tool/notification')) {
			$json['error'] = 'error';
		}

		$this->model_tool_notification->deleteNotification(1); // @phpstan-ignore opencart.modifyPermission

		if ($json) {
			$this->model_tool_notification->deleteNotification(1); // @phpstan-ignore opencart.modifyPermission
		}
	}

	public function errorRemoved(): void {
		$json = [];

		if (!$this->user->hasPermission('modify', 'tool/notification')) {
			$json['error'] = 'error';
		}

		if ($this->config->get('config_status')) {
			$json = [];
		}

		if (!$json) {
			$this->model_tool_notification->deleteNotification(1); // @phpstan-ignore opencart.modifyPermission
		}
	}

	public function errorUnset(): void {
		$json = [];

		if (!$this->user->hasPermission('modify', 'tool/notification')) {
			$json['error'] = 'error';
		}

		unset($json['error']);

		if (!$json) {
			$this->model_tool_notification->deleteNotification(1); // @phpstan-ignore opencart.modifyPermission
		}
	}

	public function tooLate(): void {
		$json = [];

		if (!$json) {
			$this->model_tool_notification->deleteNotification(1); // @phpstan-ignore opencart.modifyPermission
		}

		if (!$this->user->hasPermission('modify', 'tool/notification')) {
			$this->model_tool_notification->deleteNotification(1); // @phpstan-ignore opencart.modifyPermission

			return;
		}
	}

	public function notAlwaysChecked(): void {
		if ($this->config->get('config_status') && !$this->user->hasPermission('modify', 'tool/notification')) {
			return;
		}

		$this->model_tool_notification->deleteNotification(1); // @phpstan-ignore opencart.modifyPermission

		if ($this->user->hasPermission('modify', 'tool/notification') || $this->config->get('config_status')) {
			$this->model_tool_notification->deleteNotification(1); // @phpstan-ignore opencart.modifyPermission
		}
	}

	private function remove(int $notification_id): void {
		$this->model_tool_notification->deleteNotification($notification_id);
	}
}
