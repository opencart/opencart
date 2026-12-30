<?php
namespace Opencart\Catalog\Controller\Cron;
/**
 * Class Cron
 *
 * @package Opencart\Catalog\Controller\Cron
 */
class Cron extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->model('setting/cron');

		$results = $this->model_setting_cron->getCrons();

		foreach ($results as $result) {
			if ($result['status'] && (strtotime('+1 ' . $result['cycle'], strtotime($result['date_modified'])) < (time() + 10))) {
				// The jobs before this one can take a while. Another request must not start the same job in that time.
				if ($this->model_setting_cron->startCron($result['cron_id'], $result['date_modified'])) {
					$this->load->controller($result['action'], $result['cron_id'], $result['code'], $result['cycle'], $result['date_added'], $result['date_modified']);
				}
			}
		}
	}
}
