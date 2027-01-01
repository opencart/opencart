<?php
class ControllerStartupDatabase extends Controller {
	public function index() {
		if (is_file(DIR_OPENCART . 'config.php') && filesize(DIR_OPENCART . 'config.php') > 0) {
			$lines = file(DIR_OPENCART . 'config.php');
			
			foreach ($lines as $line) {
				if (strpos(strtoupper($line), 'DB_') !== false) {
					eval($line);
				}
			}
			
			if (defined('DB_PORT')) {
				$port = DB_PORT;
			} else {
				$port = ini_get('mysqli.default_port');
			}
			
			$ssl = array(
				'ca'   => defined('DB_SSL_CA') ? DB_SSL_CA : '',
				'cert' => defined('DB_SSL_CERT') ? DB_SSL_CERT : '',
				'key'  => defined('DB_SSL_KEY') ? DB_SSL_KEY : ''
			);
			
			$this->registry->set('db', new DB(DB_DRIVER, DB_HOSTNAME, DB_USERNAME, DB_PASSWORD, DB_DATABASE, $port, $ssl));
		}
	}
}