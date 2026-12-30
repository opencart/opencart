<?php
class ControllerCommonLogout extends Controller {
	public function index() {
		$this->user->logout();

		unset($this->session->data['user_token']);

		// A new session ID, so that a page that is still loading can not bring back the old session. The cart of a guest goes with it
		$session_id = $this->session->getId();

		$this->session->regenerate();

		$this->db->query("UPDATE " . DB_PREFIX . "cart SET session_id = '" . $this->db->escape($this->session->getId()) . "' WHERE api_id = '0' AND customer_id = '0' AND session_id = '" . $this->db->escape($session_id) . "'");

		$this->response->redirect($this->url->link('common/login', '', true));
	}
}