<?php
namespace Opencart\Admin\Controller\Customer;
/**
 * Class Gdpr
 *
 * Unified GDPR admin controller:
 * - Confirmation gate: refuses approving unverified (status=0) requests.
 * - Uses shared Gdpr service for immediate & delayed erasure (bound strictly to immutable IDs).
 * - Requires refusal reason (decision_reason) on deny() per GDPR Art. 12(4).
 * - Tracks 30-day statutory response deadlines (Art. 12(3)) with overdue/due-soon flags.
 * - Provides machine-readable JSON export download (Art. 15/20).
 *
 * @package Opencart\Admin\Controller\Customer
 */
class Gdpr extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->load->language('customer/gdpr');
		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('customer/gdpr', 'user_token=' . $this->session->data['user_token'])],
		];

		$data['text_info'] = sprintf($this->language->get('text_info'), $this->config->get('config_gdpr_limit'));
		$data['approve'] = $this->url->link('customer/gdpr.approve', 'user_token=' . $this->session->data['user_token']);
		$data['deny'] = $this->url->link('customer/gdpr.deny', 'user_token=' . $this->session->data['user_token']);
		$data['delete'] = $this->url->link('customer/gdpr.delete', 'user_token=' . $this->session->data['user_token']);
		$data['list'] = $this->getList();
		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('customer/gdpr', $data));
	}

	public function list(): void {
		$this->load->language('customer/gdpr');
		$this->response->setOutput($this->getList());
	}

	public function getList(): string {
		$filter_email = (string)($this->request->get['filter_email'] ?? '');
		$filter_action = (string)($this->request->get['filter_action'] ?? '');
		$filter_status = (string)($this->request->get['filter_status'] ?? '');
		$filter_date_from = (string)($this->request->get['filter_date_from'] ?? '');
		$filter_date_to = (string)($this->request->get['filter_date_to'] ?? '');
		$page = (int)($this->request->get['page'] ?? 1);

		$url = '';
		foreach (['filter_email', 'filter_action', 'filter_status', 'filter_date_from', 'filter_date_to'] as $fk) {
			if (isset($this->request->get[$fk])) {
				$url .= '&' . $fk . '=' . urlencode((string)$this->request->get[$fk]);
			}
		}

		$data['action'] = $this->url->link('customer/gdpr.list', 'user_token=' . $this->session->data['user_token'] . $url, true);
		$data['gdprs'] = [];

		$filter_data = [
			'filter_email'     => $filter_email,
			'filter_action'    => $filter_action,
			'filter_status'    => $filter_status,
			'filter_date_from' => $filter_date_from,
			'filter_date_to'   => $filter_date_to,
			'start'            => ($page - 1) * $this->config->get('config_pagination_admin'),
			'limit'            => $this->config->get('config_pagination_admin')
		];

		$this->load->model('customer/gdpr');
		$this->model_customer_gdpr->getService()->ensureSchema();
		$this->load->model('customer/customer');

		$results = $this->model_customer_gdpr->getGdprs($filter_data);
		$now = time();

		foreach ($results as $result) {
			$cid = (int)($result['customer_id'] ?? 0);
			$edit = '';
			if ($cid > 0) {
				$customer_info = $this->model_customer_customer->getCustomer($cid);
				if ($customer_info) {
					$edit = $this->url->link('customer/customer.form', 'user_token=' . $this->session->data['user_token'] . '&customer_id=' . $cid, true);
				}
			}

			$deadlineRaw = !empty($result['deadline_at']) ? (string)$result['deadline_at'] : date('Y-m-d H:i:s', strtotime((string)$result['date_added']) + 30 * 86400);
			$deadlineTs = strtotime($deadlineRaw) ?: ($now + 30 * 86400);
			$isOpen = in_array((int)$result['status'], [1, 2], true);
			$deadlineState = 'ok';
			if ($isOpen && $deadlineTs < $now) {
				$deadlineState = 'overdue';
			} elseif ($isOpen && ($deadlineTs - $now) <= 7 * 86400) {
				$deadlineState = 'due_soon';
			}

			$actionLabel = $this->language->get('text_' . $result['action']);
			if ($actionLabel === 'text_' . $result['action']) {
				$actionLabel = ucfirst((string)$result['action']);
			}

			$data['gdprs'][] = [
				'gdpr_id'         => (int)$result['gdpr_id'],
				'email'           => (string)$result['email'],
				'subject_label'   => $cid > 0 ? ('Customer #' . $cid) : 'Guest',
				'action'          => $actionLabel,
				'raw_action'      => (string)$result['action'],
				'status'          => (string)$result['status'],
				'date_added'      => date($this->language->get('date_format_short'), strtotime((string)$result['date_added'])),
				'deadline_at'     => date('m/d/Y', $deadlineTs),
				'deadline_state'  => $deadlineState,
				'decision_reason' => (string)($result['decision_reason'] ?? ''),
				'approve'         => $this->url->link('customer/gdpr.approve', 'user_token=' . $this->session->data['user_token'] . '&gdpr_id=' . $result['gdpr_id'], true),
				'deny'            => $this->url->link('customer/gdpr.deny', 'user_token=' . $this->session->data['user_token'] . '&gdpr_id=' . $result['gdpr_id'], true),
				'delete'          => $this->url->link('customer/gdpr.delete', 'user_token=' . $this->session->data['user_token'] . '&gdpr_id=' . $result['gdpr_id'], true),
				'download'        => $this->url->link('customer/gdpr.downloadExport', 'user_token=' . $this->session->data['user_token'] . '&gdpr_id=' . $result['gdpr_id'], true),
				'verified'        => $this->model_customer_gdpr->getService()->isVerified($result),
				'verify_other'    => $this->url->link('customer/gdpr.verifyOther', 'user_token=' . $this->session->data['user_token'] . '&gdpr_id=' . $result['gdpr_id'], true),
				'edit'            => $edit
			];
		}

		$gdpr_total = $this->model_customer_gdpr->getTotalGdprs($filter_data);
		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $gdpr_total,
			'page'  => $page,
			'limit' => $this->config->get('config_pagination_admin'),
			'url'   => $this->url->link('customer/gdpr.list', 'user_token=' . $this->session->data['user_token'] . $url . '&page={page}')
		]);
		$data['results'] = sprintf($this->language->get('text_pagination'), ($gdpr_total) ? (($page - 1) * $this->config->get('config_pagination_admin')) + 1 : 0, ((($page - 1) * $this->config->get('config_pagination_admin')) > ($gdpr_total - $this->config->get('config_pagination_admin'))) ? $gdpr_total : ((($page - 1) * $this->config->get('config_pagination_admin')) + $this->config->get('config_pagination_admin')), $gdpr_total, ceil($gdpr_total / $this->config->get('config_pagination_admin')));

		$svc = $this->model_customer_gdpr->getService();
		$data['unclassified_custom_fields'] = [];
		if (!$svc->hasAnyErasureLedgerEntry()) {
			$data['unclassified_custom_fields'] = $svc->getUnclassifiedCustomFields((int)$this->config->get('config_language_id'));
		}
		$data['custom_field_url'] = $this->url->link('customer/custom_field', 'user_token=' . $this->session->data['user_token']);
		$data['retained_url'] = $this->url->link('customer/gdpr.retained', 'user_token=' . $this->session->data['user_token']);

		return $this->load->view('customer/gdpr_list', $data);
	}

	/**
	 * Approve confirmed GDPR requests only (blocks status=0 unverified requests).
	 */
	public function approve(): void {
		$this->load->language('customer/gdpr');
		$json = [];
		$gdprs = [];

		if (isset($this->request->post['selected'])) {
			$gdprs = (array)$this->request->post['selected'];
		}
		if (isset($this->request->get['gdpr_id'])) {
			$gdprs[] = (int)$this->request->get['gdpr_id'];
		}

		if (!$this->user->hasPermission('modify', 'customer/gdpr')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('customer/gdpr');
			$svc = $this->model_customer_gdpr->service();
			$svc->ensureSchema();

			$skippedUnverified = 0;
			foreach ($gdprs as $gdpr_id) {
				$gdpr_info = $this->model_customer_gdpr->getGdpr((int)$gdpr_id);
				if (!$gdpr_info) {
					continue;
				}

				// Confirmation gate: NEVER approve an unverified (status=0) request
				if ((int)$gdpr_info['status'] === 0) {
					$skippedUnverified++;
					continue;
				}
				if (!in_array((int)$gdpr_info['status'], [1, 2], true)) {
					continue;
				}

				if (in_array($gdpr_info['action'], ['export', 'portability'], true)) {
					$svc->bindSubjectAndRecords((int)$gdpr_id);
					$this->model_customer_gdpr->editStatus((int)$gdpr_id, 3);
				} elseif ($gdpr_info['action'] === 'remove') {
					if ($this->config->get('config_gdpr_remove_immediate')) {
						// Bind & run unified erasure pipeline (preserves fiscal/warranty records & appends ledger)
						$res = $svc->processErasure((int)$gdpr_id, false);
						// Trigger editStatus mail event while requester email is still populated
						$this->model_customer_gdpr->editStatus((int)$gdpr_id, (int)$res['status']);
						if ((int)$res['status'] === 3) {
							$svc->clearRequestEmail((int)$gdpr_id);
						}
					} else {
						// Delayed mode: bind immutable customer_id & record IDs NOW so cron never touches re-registered accounts
						$svc->bindSubjectAndRecords((int)$gdpr_id);
						$this->model_customer_gdpr->editStatus((int)$gdpr_id, 2);
					}
				} else {
					// rectify / restrict / object
					$svc->bindSubjectAndRecords((int)$gdpr_id);
					$this->model_customer_gdpr->editStatus((int)$gdpr_id, 3);
				}
			}

			if ($skippedUnverified > 0 && count($gdprs) === $skippedUnverified) {
				$json['error'] = 'Cannot approve unverified GDPR requests (status = Unverified). The requester must confirm their email first.';
			} else {
				$json['success'] = $this->language->get('text_success');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Deny / refuse a GDPR request — REQUIRES a written decision_reason (GDPR Art. 12(4)).
	 */
	public function deny(): void {
		$this->load->language('customer/gdpr');
		$json = [];
		$gdprs = [];

		if (isset($this->request->post['selected'])) {
			$gdprs = (array)$this->request->post['selected'];
		}
		if (isset($this->request->get['gdpr_id'])) {
			$gdprs[] = (int)$this->request->get['gdpr_id'];
		}

		$reason = trim((string)($this->request->post['reason'] ?? $this->request->get['reason'] ?? ''));

		if (!$this->user->hasPermission('modify', 'customer/gdpr')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif ($reason === '') {
			$json['error'] = 'A refusal reason is required under GDPR Art. 12(4) before denying a request.';
		}

		if (!$json) {
			$this->load->model('customer/gdpr');
			foreach ($gdprs as $gdpr_id) {
				$this->model_customer_gdpr->editDecisionReason((int)$gdpr_id, $reason);
				$this->model_customer_gdpr->editStatus((int)$gdpr_id, -1);
			}
			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Machine-readable JSON access / portability export download (GDPR Art. 15 & Art. 20).
	 */
	public function downloadExport(): void {
		if (!$this->user->hasPermission('access', 'customer/gdpr')) {
			$this->response->addHeader('HTTP/1.1 403 Forbidden');
			$this->response->setOutput('Forbidden');

			return;
		}
		$gdpr_id = (int)($this->request->get['gdpr_id'] ?? 0);
		$this->load->model('customer/gdpr');
		$svc = $this->model_customer_gdpr->getService();
		$svc->ensureSchema();
		$gdpr_info = $this->model_customer_gdpr->getGdpr($gdpr_id);
		if ($gdpr_info && !empty($gdpr_info['export_invalidated'])) {
			$svc->audit($gdpr_id, 'admin_export_download_blocked', (int)$this->user->getId(), (string)$this->user->getUserName(), '', 'export invalidated by erasure');
			$this->response->addHeader('HTTP/1.1 403 Forbidden');
			$this->response->addHeader('Content-Type: text/plain; charset=utf-8');
			$this->response->setOutput('This export is no longer available because the subject was erased.');

			return;
		}
		// No admin download until the request is verified (email link or recorded override).
		if ($gdpr_info && !$svc->isVerified($gdpr_info)) {
			$svc->audit($gdpr_id, 'admin_export_download_blocked', (int)$this->user->getId(), (string)$this->user->getUserName(), '', 'request not verified');
			$this->response->addHeader('HTTP/1.1 403 Forbidden');
			$this->response->addHeader('Content-Type: text/plain; charset=utf-8');
			$this->response->setOutput('This GDPR request has not been verified yet. The requester must confirm it from their email, or an administrator must record "verified by other means" with a reason, before the export can be downloaded.');

			return;
		}
		$data = $svc->buildExportData($gdpr_id);
		if ($data) {
			$svc->audit($gdpr_id, 'admin_export_downloaded', (int)$this->user->getId(), (string)$this->user->getUserName());
		}
		if (!$data) {
			$this->response->addHeader('HTTP/1.1 404 Not Found');
			$this->response->setOutput('Not Found');

			return;
		}
		$this->response->addHeader('Content-Type: application/json; charset=utf-8');
		$this->response->addHeader('Content-Disposition: attachment; filename="gdpr-export-' . $gdpr_id . '.json"');
		$this->response->setOutput(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
	}

	public function delete(): void {
		$this->load->language('customer/gdpr');
		$json = [];
		$gdprs = [];

		if (isset($this->request->post['selected'])) {
			$gdprs = (array)$this->request->post['selected'];
		}
		if (isset($this->request->get['gdpr_id'])) {
			$gdprs[] = (int)$this->request->get['gdpr_id'];
		}

		if (!$this->user->hasPermission('modify', 'customer/gdpr')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('customer/gdpr');
			foreach ($gdprs as $gdpr_id) {
				$this->model_customer_gdpr->deleteGdpr((int)$gdpr_id);
			}
			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Admin override "verified by other means" (requires a recorded reason; logged with who/when/reason).
	 */
	public function verifyOther(): void {
		$this->load->language('customer/gdpr');
		$json = [];
		$gdpr_id = (int)($this->request->get['gdpr_id'] ?? $this->request->post['gdpr_id'] ?? 0);
		$reason = trim((string)($this->request->post['reason'] ?? ''));

		if (!$this->user->hasPermission('modify', 'customer/gdpr')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif ($reason === '') {
			$json['error'] = 'A reason is required to mark a request as verified by other means (how identity was checked).';
		}

		if (!$json) {
			$this->load->model('customer/gdpr');
			$res = $this->model_customer_gdpr->service()->verifyByOtherMeans($gdpr_id, $reason, (int)$this->user->getId(), (string)$this->user->getUserName());
			if (!empty($res['ok'])) {
				$json['success'] = 'Request #' . $gdpr_id . ' marked as verified by other means. The reason was recorded.';
			} else {
				$json['error'] = (string)$res['error'];
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Permission-checked admin view of retained fiscal invoice snapshots, warranty/recall contacts, and standalone return snapshots.
	 * Does NOT grant access to unverified subject exports (verification remains strictly enforced in downloadExport).
	 */
	public function retained(): void {
		if (!$this->user->hasPermission('access', 'customer/gdpr')) {
			$this->response->addHeader('HTTP/1.1 403 Forbidden');
			$this->response->setOutput('Forbidden');

			return;
		}
		$this->load->language('customer/gdpr');
		$this->document->setTitle('GDPR Retained Records');

		$filter_record_type = (string)($this->request->get['filter_record_type'] ?? '');
		$filter_order_id = (string)($this->request->get['filter_order_id'] ?? '');
		$filter_product = (string)($this->request->get['filter_product'] ?? '');
		$filter_store_id = (string)($this->request->get['filter_store_id'] ?? '');
		$page = max(1, (int)($this->request->get['page'] ?? 1));
		$limit = 25;

		$this->load->model('customer/gdpr');
		$svc = $this->model_customer_gdpr->getService();
		$svc->ensureSchema();
		$svc->audit(0, 'retained_records_viewed', (int)$this->user->getId(), (string)$this->user->getUserName(), trim($filter_record_type . ' ' . $filter_order_id . ' ' . $filter_product));

		$filter = [
			'filter_record_type' => $filter_record_type,
			'filter_order_id'    => $filter_order_id,
			'filter_product'     => $filter_product,
			'filter_store_id'    => $filter_store_id,
			'start'              => ($page - 1) * $limit,
			'limit'              => $limit,
		];

		$rows = $svc->getRetainedRecords($filter);
		$total = $svc->getTotalRetainedRecordsFiltered($filter);

		$this->load->model('setting/store');
		$storeMap = [0 => (string)$this->config->get('config_name')];
		$data['stores'] = [['store_id' => 0, 'name' => (string)$this->config->get('config_name')]];
		foreach ($this->model_setting_store->getStores() as $st) {
			$storeMap[(int)$st['store_id']] = (string)$st['name'];
			$data['stores'][] = ['store_id' => (int)$st['store_id'], 'name' => (string)$st['name']];
		}

		$data['records'] = [];
		foreach ($rows as $row) {
			$snap = json_decode((string)($row['snapshot_json'] ?? ''), true);
			if (!is_array($snap)) {
				$snap = [];
			}
			$summary = '';
			$productsSummary = '';
			if ($row['record_type'] === 'invoice_snapshot') {
				$inv = trim((string)($snap['invoice_prefix'] ?? '') . ((int)($snap['invoice_no'] ?? 0) ?: ''));
				$buyer = trim((string)($snap['buyer_firstname'] ?? '') . ' ' . (string)($snap['buyer_lastname'] ?? ''));
				$summary = ($inv ? $inv . ' — ' : '') . $buyer . (!empty($snap['buyer_company']) ? ' (' . $snap['buyer_company'] . ')' : '') . ' — ' . ($snap['currency_code'] ?? '') . ' ' . ($snap['total'] ?? '');
				$pNames = [];
				foreach ((array)($snap['products'] ?? []) as $pr) {
					$pNames[] = (string)($pr['name'] ?? '') . ' x' . (int)($pr['quantity'] ?? 1);
				}
				$productsSummary = implode(', ', $pNames);
			} elseif ($row['record_type'] === 'warranty_contact') {
				$summary = trim((string)($snap['contact_name'] ?? '')) . ' | ' . (string)($snap['contact_email'] ?? '') . (!empty($snap['contact_phone']) ? ' | ' . $snap['contact_phone'] : '');
				$warrantyBits = [];
				foreach ((array)($snap['warranty_custom_fields'] ?? []) as $scope => $map) {
					if (!is_array($map)) {
						continue;
					}
					foreach ($map as $fid => $fval) {
						$valStr = is_array($fval) ? implode(', ', $fval) : (string)$fval;
						if ($valStr !== '') {
							$warrantyBits[] = (string)$scope . ' #' . (string)$fid . ': ' . $valStr;
						}
					}
				}
				if ($warrantyBits) {
					$summary .= ' | ' . implode('; ', $warrantyBits);
				}
				$pNames = [];
				foreach ((array)($snap['products'] ?? []) as $pr) {
					$pNames[] = (string)($pr['name'] ?? '') . ' x' . (int)($pr['quantity'] ?? 1);
				}
				$productsSummary = implode(', ', $pNames);
			} else {
				$summary = trim((string)($snap['contact_name'] ?? '')) . ' (Return #' . (int)($snap['return_id'] ?? $row['record_id']) . ')';
				$productsSummary = (string)($snap['product'] ?? '') . ' x' . (int)($snap['quantity'] ?? 1);
			}

			$data['records'][] = [
				'retained_id'     => (int)$row['retained_id'],
				'gdpr_id'         => (int)$row['gdpr_id'],
				'store_name'      => $storeMap[(int)$row['store_id']] ?? ('Store #' . (int)$row['store_id']),
				'record_type'     => (string)$row['record_type'],
				'record_id'       => (int)$row['record_id'],
				'category'        => (string)$row['category'],
				'retention_until' => (string)$row['retention_until'],
				'legal_hold'      => (int)$row['legal_hold'],
				'summary'         => $summary,
				'products'        => $productsSummary,
				'invoice_url'     => ($row['record_type'] === 'invoice_snapshot') ? $this->url->link('customer/gdpr.invoice', 'user_token=' . $this->session->data['user_token'] . '&retained_id=' . (int)$row['retained_id']) : '',
			];
		}

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('customer/gdpr', 'user_token=' . $this->session->data['user_token'])],
			['text' => 'Retained Records', 'href' => $this->url->link('customer/gdpr.retained', 'user_token=' . $this->session->data['user_token'])],
		];
		$data['back_url'] = $this->url->link('customer/gdpr', 'user_token=' . $this->session->data['user_token']);
		$data['action_url'] = $this->url->link('customer/gdpr.retained', 'user_token=' . $this->session->data['user_token']);
		$data['filter_record_type'] = $filter_record_type;
		$data['filter_order_id'] = $filter_order_id;
		$data['filter_product'] = $filter_product;
		$data['filter_store_id'] = $filter_store_id;
		$data['total'] = $total;
		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('customer/gdpr_retained', $data));
	}

	/**
	 * Permission-checked printable invoice rendered strictly from the immutable invoice_snapshot.
	 */
	public function invoice(): void {
		if (!$this->user->hasPermission('access', 'customer/gdpr')) {
			$this->response->addHeader('HTTP/1.1 403 Forbidden');
			$this->response->setOutput('Forbidden');

			return;
		}
		$retained_id = (int)($this->request->get['retained_id'] ?? 0);
		$this->load->model('customer/gdpr');
		$svc = $this->model_customer_gdpr->getService();
		$rec = $svc->getRetainedRecord($retained_id);
		if (!$rec || $rec['record_type'] !== 'invoice_snapshot') {
			$this->response->addHeader('HTTP/1.1 404 Not Found');
			$this->response->setOutput('Retained invoice snapshot not found.');

			return;
		}
		$svc->audit((int)$rec['gdpr_id'], 'retained_invoice_printed', (int)$this->user->getId(), (string)$this->user->getUserName(), 'retained_id=' . $retained_id);

		$snap = json_decode((string)$rec['snapshot_json'], true);
		if (!is_array($snap)) {
			$snap = [];
		}

		$cfNames = [];
		$q = $this->db->query("SELECT `custom_field_id`, `name` FROM `" . DB_PREFIX . "custom_field_description` WHERE `language_id` = '" . (int)$this->config->get('config_language_id') . "'");
		foreach ($q->rows as $r) {
			$cfNames[(string)$r['custom_field_id']] = (string)$r['name'];
		}

		$fiscalFields = [];
		foreach ((array)($snap['fiscal_custom_fields'] ?? []) as $scope => $map) {
			if (!is_array($map)) {
				continue;
			}
			foreach ($map as $fid => $fval) {
				$valStr = is_array($fval) ? implode(', ', $fval) : (string)$fval;
				if ($valStr !== '') {
					$fiscalFields[] = [
						'scope' => (string)$scope,
						'name'  => $cfNames[(string)$fid] ?? ('Custom Field #' . $fid),
						'value' => $valStr,
					];
				}
			}
		}

		$data['store_name'] = (string)$this->config->get('config_name');
		$data['record'] = $rec;
		$data['snapshot'] = $snap;
		$data['fiscal_fields'] = $fiscalFields;

		$this->response->setOutput($this->load->view('customer/gdpr_invoice', $data));
	}
}
