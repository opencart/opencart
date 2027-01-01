<?php
namespace Opencart\Admin\Controller\Startup;
/**
 * Class Task
 *
 * @package Opencart\Admin\Controller\Event
 */
class Task extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * Register shutdown function  to start any tasks in the queue.
	 *
	 * Called using model/setting/task.addTask/after
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 * @param mixed             $output
	 *
	 * @return void
	 */
	public function index(): void {
		if (php_sapi_name() !== 'cli') {
			register_shutdown_function([$this, 'start']);
		}
	}

	/*
	 * Start
	 *
	 * Starts task list by command line if queue not running.
	 */
	public function start() {
		$this->load->model('setting/task');

		$task_total = $this->model_setting_task->getTotalTasks(['filter_status' => 'processing']);

		if ($task_total) {
			return;
		}

		// This runs after every request to the admin, also without a login, so only start a process if there is work
		if (!$this->model_setting_task->getTotalTasks(['filter_status' => 'pending'])) {
			return;
		}

		if (strtoupper(substr(php_uname(), 0, 3)) == 'WIN') {
			$read = '';

			$handle = popen('start /B php ' . DIR_APPLICATION . 'index.php start', 'r');

			while(!feof($handle)) $read .= fread($handle, 2096);

			// flush the content to the browser
			flush();

			if ($read) {
				$this->log->write($read);
			}

			pclose($handle);
		} else {
			shell_exec('php ' . DIR_APPLICATION . 'index.php start > /dev/null 2>&1 &');
		}
	}
}