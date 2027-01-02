<?php
/**
 * Example for ModifyPermissionRule: startup/permission never asks for the permission for a page in its list $ignore
 */
class ControllerModifyPermissionIgnore extends Controller {
	public function index() {
		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			$this->model_tool_example->deleteExample(1); // @phpstan-ignore opencart.modifyPermission
		}
	}
}
