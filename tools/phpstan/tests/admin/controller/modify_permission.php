<?php
/**
 * Examples for ModifyPermissionRule. PHPStan is the test runner: an example without a comment must not be reported, and
 * PHPStan also fails if an example with "phpstan-ignore" is no longer reported.
 */
class ControllerModifyPermission extends Controller {
	private $error = array();

	public function safe() {
		$json = array();

		if (!$this->user->hasPermission('modify', 'tool/example')) {
			$json['error'] = 'error';
		}

		if (!$json) {
			$this->model_tool_example->deleteExample(1);
		}

		if (empty($json['error'])) {
			$this->model_tool_example->deleteExample(1);
		}

		if (!isset($json['error']) && $this->model_tool_example->getTotalExamples()) {
			foreach (array(1, 2) as $example_id) {
				$this->remove($example_id);
			}
		}
	}

	public function safeWithReturn() {
		if (!isset($this->session->data['user_token']) || !$this->user->hasPermission('modify', 'tool/example')) {
			return;
		}

		$this->model_tool_example->deleteExample(1);
	}

	public function safeWithRedirect() {
		if (!$this->user->hasPermission('modify', 'tool/example')) {
			$this->response->redirect('error');
		}

		$this->model_tool_example->deleteExample(1);
	}

	public function safeWithElse() {
		if (!$this->user->hasPermission('modify', 'tool/example')) {
			$this->response->setOutput('error');
		} else {
			$this->model_tool_example->deleteExample(1);
		}

		if ($this->user->hasPermission('modify', 'tool/example') && $this->config->get('config_status')) {
			$this->model_tool_example->deleteExample(1);
		}
	}

	public function safeWithValidate() {
		if (isset($this->request->get['example_id']) && $this->validate()) {
			$this->model_tool_example->deleteExample(1);
		}

		if ($this->validateAll()) {
			$this->model_tool_example->deleteExample(1);
		}

		if (!$this->validate()) {
			return;
		}

		$this->model_tool_example->deleteExample(1);
	}

	// startup/permission asks for the permission if a request sends data
	public function safeWithPost() {
		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			$this->model_tool_example->addExample($this->request->post);
		}

		if (isset($this->request->post['selected'])) {
			$this->model_tool_example->deleteExample(1);
		}

		$selected = $this->request->post['selected'];

		if (!empty($selected)) {
			$this->model_tool_example->deleteExample(1);
		}

		if (empty($this->request->post['selected'])) {
			return;
		}

		$this->model_tool_example->deleteExample(1);
	}

	public function safeRead() {
		$sql = "SELECT * FROM `example`";

		$this->db->query($sql . " LIMIT 1");
		$this->model_tool_example->getExamples();
		$this->model_tool_example->isExample(1);
		$this->model_tool_example->log('example');
		$this->model_tool_image->resize('image.png', 10, 10);

		fopen('file', 'r');
	}

	// A route can not open a method that needs parameters
	public function safeEvent($route, $args) {
		$this->model_tool_example->deleteExample(1);
	}

	// startup/permission asks for the permission before every method with this name
	public function uninstall() {
		$this->model_tool_example->deleteExample(1);
	}

	public function missing() {
		$this->model_tool_example->deleteExample(1); // @phpstan-ignore opencart.modifyPermission
		$this->db->query("DELETE FROM `example`"); // @phpstan-ignore opencart.modifyPermission
		$this->remove(1); // @phpstan-ignore opencart.modifyPermission

		unlink('file'); // @phpstan-ignore opencart.modifyPermission
		fopen('file', 'w'); // @phpstan-ignore opencart.modifyPermission
	}

	public function wrongPermission() {
		$json = array();

		if (!$this->user->hasPermission('access', 'tool/example')) {
			$json['error'] = 'error';
		}

		if (!$json) {
			$this->model_tool_example->deleteExample(1); // @phpstan-ignore opencart.modifyPermission
		}
	}

	public function errorNotUsed() {
		$json = array();

		if (!$this->user->hasPermission('modify', 'tool/example')) {
			$json['error'] = 'error';
		}

		$this->model_tool_example->deleteExample(1); // @phpstan-ignore opencart.modifyPermission

		if ($json) {
			$this->model_tool_example->deleteExample(1); // @phpstan-ignore opencart.modifyPermission
		}
	}

	public function errorRemoved() {
		$json = array();

		if (!$this->user->hasPermission('modify', 'tool/example')) {
			$json['error'] = 'error';
		}

		if ($this->config->get('config_status')) {
			$json = array();
		}

		if (!$json) {
			$this->model_tool_example->deleteExample(1); // @phpstan-ignore opencart.modifyPermission
		}
	}

	public function errorUnset() {
		$json = array();

		if (!$this->user->hasPermission('modify', 'tool/example')) {
			$json['error'] = 'error';
		}

		unset($json['error']);

		if (!$json) {
			$this->model_tool_example->deleteExample(1); // @phpstan-ignore opencart.modifyPermission
		}
	}

	public function tooLate() {
		$json = array();

		if (!$json) {
			$this->model_tool_example->deleteExample(1); // @phpstan-ignore opencart.modifyPermission
		}

		if (!$this->user->hasPermission('modify', 'tool/example')) {
			$this->model_tool_example->deleteExample(1); // @phpstan-ignore opencart.modifyPermission

			return;
		}
	}

	public function notAlwaysChecked() {
		if ($this->config->get('config_status') && !$this->user->hasPermission('modify', 'tool/example')) {
			return;
		}

		$this->model_tool_example->deleteExample(1); // @phpstan-ignore opencart.modifyPermission

		if ($this->user->hasPermission('modify', 'tool/example') || $this->config->get('config_status')) {
			$this->model_tool_example->deleteExample(1); // @phpstan-ignore opencart.modifyPermission
		}
	}

	public function wrongValidate() {
		if ($this->validateForm()) {
			$this->model_tool_example->deleteExample(1); // @phpstan-ignore opencart.modifyPermission
		}

		if ($this->validateSometimes()) {
			$this->model_tool_example->deleteExample(1); // @phpstan-ignore opencart.modifyPermission
		}

		if ($this->validateAndForget()) {
			$this->model_tool_example->deleteExample(1); // @phpstan-ignore opencart.modifyPermission
		}

		if (!$this->validate()) {
			$this->model_tool_example->deleteExample(1); // @phpstan-ignore opencart.modifyPermission
		}
	}

	public function notAlwaysPost() {
		if ($this->request->server['REQUEST_METHOD'] == 'GET') {
			$this->model_tool_example->deleteExample(1); // @phpstan-ignore opencart.modifyPermission
		}

		if (isset($this->request->get['selected'])) {
			$this->model_tool_example->deleteExample(1); // @phpstan-ignore opencart.modifyPermission
		}

		if (empty($this->request->post['selected'])) {
			$this->model_tool_example->deleteExample(1); // @phpstan-ignore opencart.modifyPermission
		}

		if (isset($this->request->post['selected'])) {
			$selected = $this->request->post['selected'];
		} else {
			$selected = $this->request->get['selected'];
		}

		if ($selected) {
			$this->model_tool_example->deleteExample(1); // @phpstan-ignore opencart.modifyPermission
		}
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'tool/example')) {
			$this->error['warning'] = 'error';
		}

		if (empty($this->request->get['example_id'])) {
			$this->error['example_id'] = 'error';
		}

		return !$this->error;
	}

	protected function validateAll() {
		if ($this->config->get('config_status')) {
			return false;
		}

		return $this->validate();
	}

	protected function validateForm() {
		if (empty($this->request->get['example_id'])) {
			$this->error['example_id'] = 'error';
		}

		return !$this->error;
	}

	protected function validateSometimes() {
		if (!$this->user->hasPermission('modify', 'tool/example')) {
			$this->error['warning'] = 'error';
		}

		if ($this->config->get('config_status')) {
			return true;
		}

		return !$this->error;
	}

	protected function validateAndForget() {
		if (!$this->user->hasPermission('modify', 'tool/example')) {
			$this->error['warning'] = 'error';
		}

		$this->error = array();

		return !$this->error;
	}

	private function remove($example_id) {
		$this->model_tool_example->deleteExample($example_id);
	}
}
