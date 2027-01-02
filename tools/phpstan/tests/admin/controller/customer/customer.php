<?php
/**
 * Example for ModifyPermissionRule: startup/permission asks for the permission before every page in its list $change
 */
class ControllerModifyPermissionChange extends Controller {
	public function login() {
		$this->model_tool_example->deleteExample(1);
	}
}
