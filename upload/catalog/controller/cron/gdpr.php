<?php
namespace Opencart\Catalog\Controller\Cron;
/**
 * Class Gdpr
 *
 * @package Opencart\Catalog\Controller\Cron
 */
class Gdpr extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @param int    $cron_id
	 * @param string $code
	 * @param string $cycle
	 * @param string $date_added
	 * @param string $date_modified
	 *
	 * @return void
	 */
	public function index(int $cron_id, string $code, string $cycle, string $date_added, string $date_modified): void {
		// GDPR
		$this->load->model('account/gdpr');

		// Customer
		$this->load->model('account/customer');

		$fiscal_years = max(0, (int)$this->config->get('config_gdpr_fiscal_limit'));

		if ($this->config->get('config_gdpr_remove_immediate')) {
			// Accounts are deleted when the request is approved. Finish the requests
			// that still have orders or returns inside the GDPR limit.
			foreach ($this->model_account_gdpr->getRemovals() as $result) {
				$customer_info = $this->model_account_customer->getCustomerByEmail($result['email']);

				$customer_id = $customer_info ? (int)$customer_info['customer_id'] : 0;

				if ($customer_id) {
					$this->model_account_customer->deleteCustomer($customer_id);
				}

				$this->model_account_gdpr->eraseCustomerData($result['email'], $customer_id, (int)$result['store_id']);

				if (!$this->model_account_gdpr->getTotalRetainedRecords($result['email'], 0, (int)$result['store_id'])) {
					$this->model_account_gdpr->editStatus($result['gdpr_id'], 3);
				}
			}
		} else {
			$results = $this->model_account_gdpr->getExpires();

			foreach ($results as $result) {
				$this->model_account_gdpr->editStatus($result['gdpr_id'], 3);

				$customer_info = $this->model_account_customer->getCustomerByEmail($result['email']);

				$customer_id = $customer_info ? (int)$customer_info['customer_id'] : 0;

				if ($customer_id) {
					$this->model_account_customer->deleteCustomer($customer_id);
				}

				// Without a fiscal limit this path still only deletes the account,
				// which is what a shop on the single GDPR clock already does.
				if ($fiscal_years > 0) {
					$this->model_account_gdpr->anonymiseRecords($result['email'], $customer_id, (int)$result['store_id']);
				}
			}
		}

		// A finished request can still have an invoice inside its own fiscal year.
		// Visit it again so the name and address go once that year has ended.
		if ($fiscal_years > 0) {
			foreach ($this->model_account_gdpr->getCompletedRemovals() as $result) {
				$this->model_account_gdpr->anonymiseRecords($result['email'], 0, (int)$result['store_id']);
			}
		}
	}
}
