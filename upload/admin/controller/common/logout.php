<?php
class ControllerCommonLogout extends Controller {
	public function index() {
		$this->user->logout();

		unset($this->session->data['user_token']);

		// A new session ID, so that a page that is still loading can not bring back the old session
		$this->session->regenerate();

		$this->response->redirect($this->url->link('common/login', '', true));
	}
}