<?php
namespace Opencart\Catalog\Controller\Cron;
/**
 * Class Gdpr
 *
 * Delegates both immediate and delayed erasure sweeps to the unified GDPR service,
 * operating strictly on fixed customer_id and record IDs (never matching by email).
 * Sends the requester a notice before a completed request's email address is cleared.
 *
 * @package Opencart\Catalog\Controller\Cron
 */
class Gdpr extends \Opencart\System\Engine\Controller {
	public function index(int $cron_id, string $code, string $cycle, string $date_added, string $date_modified): void {
		$svc = new \Opencart\System\Library\Gdpr($this->db, $this->config);
		$svc->runCronSweep(function (int $gdpr_id, int $status, bool $first): void {
			try {
				$mail = new \Opencart\Catalog\Controller\Mail\Gdpr($this->registry);
				$mail->cronNotice($gdpr_id, $status, $first);
			} catch (\Throwable $e) {
				$this->log->write('GDPR cron notification failed for request #' . $gdpr_id . ': ' . $e->getMessage());
			}
		});
	}
}
