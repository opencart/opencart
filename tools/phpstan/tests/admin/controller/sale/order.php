<?php
/**
 * Example for ModifyPermissionRule: startup/permission does not ask for the permission if somebody sends data to a page in
 * its list $exclude
 */
class ControllerModifyPermissionExclude extends Controller {
	public function invoice() {
		if (isset($this->request->post['selected'])) {
			$this->model_tool_example->deleteExample(1); // @phpstan-ignore opencart.modifyPermission
		}
	}
}
