<?php
namespace Opencart\Catalog\Controller\Information;
/**
 * Class Gdpr
 *
 * Unified GDPR storefront controller:
 * - Open to guests and logged-in customers (no login requirement).
 * - Identical generic response for known, unknown, and duplicate emails.
 * - Keyed-hash rate limiting per email (3/hr) and per IP (10/hr).
 * - Scanner-safe POST confirmation (GET renders confirm button; POST verifies single-use 24h hash).
 *
 * @package Opencart\Catalog\Controller\Information
 */
class Gdpr extends \Opencart\System\Engine\Controller {
	public function index(): ?\Opencart\System\Engine\Action {
		$this->load->model('catalog/information');
		$information_info = $this->model_catalog_information->getInformation((int)$this->config->get('config_gdpr_id'));

		if ($information_info) {
			$this->load->language('information/gdpr');
			$this->document->setTitle($this->language->get('heading_title'));

			$data['breadcrumbs'] = [
				['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/home', 'language=' . $this->config->get('config_language'))],
				['text' => $this->language->get('heading_title'), 'href' => $this->url->link('information/gdpr', 'language=' . $this->config->get('config_language'))],
			];

			$data['action'] = $this->url->link('information/gdpr.action', 'language=' . $this->config->get('config_language'));
			$data['title'] = $information_info['title'];
			$data['gdpr'] = $this->url->link('information/information', 'language=' . $this->config->get('config_language') . '&information_id=' . $information_info['information_id']);
			$data['contact'] = $this->url->link('information/contact', 'language=' . $this->config->get('config_language'));
			$data['email'] = $this->customer->getEmail();
			$data['store'] = $this->config->get('config_name');
			$data['limit'] = $this->config->get('config_gdpr_limit');

			$svc = new \Opencart\System\Library\Gdpr($this->db, $this->config);
			$retCfg = $svc->getRetentionConfig((int)$this->config->get('config_store_id'));
			if ($this->config->get('config_gdpr_remove_immediate')) {
				$data['text_limit'] = str_replace('%', '%%', sprintf($this->language->get('text_limit_immediate'), (int)$retCfg['fraud_days'], $data['contact']));
			}
			$data['text_retention_fiscal'] = sprintf($this->language->get('text_retention_fiscal'), (int)$retCfg['fiscal_value'], \Opencart\System\Library\Gdpr::formatUnit($retCfg['fiscal_unit'], (string)$this->config->get('config_language')));
			$data['text_retention_warranty'] = ((int)$retCfg['warranty_value'] > 0)
				? sprintf($this->language->get('text_retention_warranty'), (int)$retCfg['warranty_value'], \Opencart\System\Library\Gdpr::formatUnit($retCfg['warranty_unit'], (string)$this->config->get('config_language')))
				: '';
			$data['text_retention_reregister'] = $this->language->get('text_retention_reregister');
			$data['text_export_link_validity'] = $this->language->get('text_export_link_validity');

			$data['cancel'] = $this->url->link('account/account', 'language=' . $this->config->get('config_language'));
			$data['column_left'] = $this->load->controller('common/column_left');
			$data['column_right'] = $this->load->controller('common/column_right');
			$data['content_top'] = $this->load->controller('common/content_top');
			$data['content_bottom'] = $this->load->controller('common/content_bottom');
			$data['footer'] = $this->load->controller('common/footer');
			$data['header'] = $this->load->controller('common/header');

			$this->response->setOutput($this->load->view('information/gdpr', $data));

			return null;
		}

		return new \Opencart\System\Engine\Action('error/not_found');
	}

	/**
	 * Submit a GDPR request (guest or logged-in).
	 * Returns identical generic message for known, unknown, and duplicate emails.
	 */
	public function action(): void {
		$this->load->language('information/gdpr');
		$json = [];

		$required = ['email' => '', 'action' => '', 'order_ref' => ''];
		$post_info = $this->request->post + $required;
		$email = trim((string)$post_info['email']);
		$action = trim((string)$post_info['action']);
		$order_ref = trim((string)$post_info['order_ref']);

		if (!oc_validate_email($email)) {
			$json['error']['email'] = $this->language->get('error_email');
		}

		$allowed = ['export', 'portability', 'remove', 'rectify', 'restrict', 'object'];
		if (!in_array($action, $allowed, true)) {
			$json['error']['action'] = $this->language->get('error_action');
		}

		if (!$json) {
			$svc = new \Opencart\System\Library\Gdpr($this->db, $this->config);
			$svc->ensureSchema();

			// Per-IP limit keyed by the client address. The TCP peer is
			// PROXY_REMOTE_ADDR (kept when a proxy rewrote REMOTE_ADDR), else REMOTE_ADDR.
			// Forwarded headers (CF-Connecting-IP / X-Forwarded-For) are used only when that
			// peer is inside the trusted-proxy list (default: Cloudflare published ranges).
			$ip = $svc->resolveClientIp($this->request->server);
			$maxPerEmail = (int)($this->config->get('config_gdpr_rate_email') ?: 3);
			$maxPerIp = (int)($this->config->get('config_gdpr_rate_ip') ?: 10);

			if (!$svc->checkRateLimit('ip', $ip, $maxPerIp, 3600) || !$svc->checkRateLimit('email', $email, $maxPerEmail, 3600)) {
				// Temporary window: counters expire one hour after they start.
				$this->response->addHeader('HTTP/1.1 429 Too Many Requests');
				$this->response->addHeader('Retry-After: 3600');
				$json['error']['warning'] = sprintf(
					$this->language->get('error_rate_limit') !== 'error_rate_limit'
						? $this->language->get('error_rate_limit')
						: 'Too many GDPR requests from this address or network. This limit is temporary: please wait up to an hour, or contact us directly at %s or via our <a href="%s">contact page</a>.',
					htmlspecialchars((string)$this->config->get('config_email'), ENT_QUOTES, 'UTF-8'),
					$this->url->link('information/contact', 'language=' . $this->config->get('config_language'))
				);
			}
		}

		if (!$json) {
			$this->load->model('account/gdpr');
			$results = $this->model_account_gdpr->getGdprsByEmail($email);

			$pending = [];
			$unverified = [];
			foreach ($results as $result) {
				if ($result['action'] !== $action) {
					continue;
				}
				if (in_array((int)$result['status'], [1, 2], true)) {
					// An earlier removal that already has a gdpr_erasure_ledger entry was already executed
					// and is only staying at status 2 while statutory retained records age out — do NOT block
					// a re-registered customer or returning guest from submitting a new removal request.
					if ($action === 'remove' && (int)$result['status'] === 2 && $svc->hasLedgerEntry((int)$result['gdpr_id'])) {
						continue;
					}
					$pending = $result;
					break;
				}
				if ((int)$result['status'] === 0 && !$unverified) {
					$unverified = $result;
				}
			}

			// Always return the EXACT same generic public message (prevents account enumeration)
			$genericMsg = ($this->language->get('text_success_generic') !== 'text_success_generic')
				? $this->language->get('text_success_generic')
				: 'If we hold records for that email address, we have sent a verification link valid for 24 hours. Please check your inbox and click the confirmation button.';

			if ($pending) {
				// Deduplicate: do NOT leak that an open request already exists, and do NOT reset deadline
				$json['success'] = $genericMsg;
			} elseif ($unverified) {
				$newCode = oc_token(32);
				$this->model_account_gdpr->refreshVerificationCode((int)$unverified['gdpr_id'], $newCode);
				$route = 'account/gdpr.addGdpr';
				$args = [$newCode, $email, $action];
				$output = '';
				$this->load->controller('mail/gdpr', $route, $args, $output);
				$json['success'] = $genericMsg;
			} else {
				$token = oc_token(32);
				$this->model_account_gdpr->addGdpr($token, $email, $action, $order_ref);
				$json['success'] = $genericMsg;
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * GET confirmation landing page (scanner-safe: does NOT confirm on GET!).
	 */
	public function success(): ?\Opencart\System\Engine\Action {
		$code = isset($this->request->get['code']) ? trim((string)$this->request->get['code']) : '';
		$this->load->model('account/gdpr');
		$gdpr_info = $this->model_account_gdpr->getGdprByCode($code);

		if ($gdpr_info && (int)$gdpr_info['status'] === 0) {
			$this->load->language('information/gdpr_success');
			$this->document->setTitle($this->language->get('heading_title'));

			$data['breadcrumbs'] = [
				['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/home', 'language=' . $this->config->get('config_language'))],
				['text' => $this->language->get('text_account'), 'href' => $this->url->link('information/gdpr', 'language=' . $this->config->get('config_language'))],
				['text' => $this->language->get('heading_title'), 'href' => $this->url->link('information/gdpr.success', 'language=' . $this->config->get('config_language'))],
			];

			$data['code'] = $code;
			$data['action_label'] = ucfirst((string)$gdpr_info['action']);
			$data['confirm_url'] = $this->url->link('information/gdpr.confirm', 'language=' . $this->config->get('config_language'));
			$data['cancel'] = $this->url->link('common/home', 'language=' . $this->config->get('config_language'));
			$data['column_left'] = $this->load->controller('common/column_left');
			$data['column_right'] = $this->load->controller('common/column_right');
			$data['content_top'] = $this->load->controller('common/content_top');
			$data['content_bottom'] = $this->load->controller('common/content_bottom');
			$data['footer'] = $this->load->controller('common/footer');
			$data['header'] = $this->load->controller('common/header');

			$this->response->setOutput($this->load->view('information/gdpr_confirm', $data));

			return null;
		}

		// Expired, used or unknown codes get a polite page with a way to request a fresh link.
		return $this->linkProblem('confirm');
	}

	/**
	 * POST confirmation handler: verifies single-use 24h token hash, sets status=1, binds immutable IDs.
	 */
	public function confirm(): ?\Opencart\System\Engine\Action {
		if (($this->request->server['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
			return new \Opencart\System\Engine\Action('error/not_found');
		}
		$code = isset($this->request->post['code']) ? trim((string)$this->request->post['code']) : '';
		$this->load->model('account/gdpr');
		$gdpr_info = $this->model_account_gdpr->getGdprByCode($code);

		if ($gdpr_info && (int)$gdpr_info['status'] === 0) {
			$this->load->language('information/gdpr_success');
			$this->document->setTitle($this->language->get('heading_title'));

			$this->model_account_gdpr->confirmGdpr((int)$gdpr_info['gdpr_id']);
			// Trigger editStatus event for optional admin alert
			$this->model_account_gdpr->editStatus((int)$gdpr_info['gdpr_id'], 1);

			$data['breadcrumbs'] = [
				['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/home', 'language=' . $this->config->get('config_language'))],
				['text' => $this->language->get('text_account'), 'href' => $this->url->link('information/gdpr', 'language=' . $this->config->get('config_language'))],
				['text' => $this->language->get('heading_title'), 'href' => $this->url->link('information/gdpr.confirm', 'language=' . $this->config->get('config_language'))],
			];

			$svc = new \Opencart\System\Library\Gdpr($this->db, $this->config);
			$retCfg = $svc->getRetentionConfig((int)$this->config->get('config_store_id'));
			$deadline = !empty($gdpr_info['deadline_at']) ? date('m/d/Y', strtotime((string)$gdpr_info['deadline_at'])) : date('m/d/Y', time() + 30 * 86400);
			if (in_array($gdpr_info['action'], ['export', 'portability'], true)) {
				$data['text_message'] = $this->language->get('text_export') . ' ' . $this->language->get('text_export_validity') . ' (Request #' . (int)$gdpr_info['gdpr_id'] . ', response deadline: ' . $deadline . ').';
			} elseif ($gdpr_info['action'] === 'remove') {
				$contactUrl = $this->url->link('information/contact', 'language=' . $this->config->get('config_language'));
				$retNote = ' ' . sprintf($this->language->get('text_retention_fiscal'), (int)$retCfg['fiscal_value'], \Opencart\System\Library\Gdpr::formatUnit($retCfg['fiscal_unit'], (string)$this->config->get('config_language')));
				if ((int)$retCfg['warranty_value'] > 0) {
					$retNote .= ' ' . sprintf($this->language->get('text_retention_warranty'), (int)$retCfg['warranty_value'], \Opencart\System\Library\Gdpr::formatUnit($retCfg['warranty_unit'], (string)$this->config->get('config_language')));
				}
				$retNote .= ' ' . $this->language->get('text_retention_reregister');
				if ($this->config->get('config_gdpr_remove_immediate')) {
					$data['text_message'] = sprintf($this->language->get('text_remove_immediate'), (int)$retCfg['fraud_days'], $contactUrl) . $retNote . ' (Request #' . (int)$gdpr_info['gdpr_id'] . ', response deadline: ' . $deadline . ').';
				} else {
					$data['text_message'] = sprintf($this->language->get('text_remove'), (int)$retCfg['fraud_days']) . $retNote . ' (Request #' . (int)$gdpr_info['gdpr_id'] . ', response deadline: ' . $deadline . ').';
				}
			} else {
				$data['text_message'] = 'Your GDPR ' . htmlspecialchars((string)$gdpr_info['action'], ENT_QUOTES, 'UTF-8') . ' request (#' . (int)$gdpr_info['gdpr_id'] . ') has been confirmed. Response deadline: ' . $deadline . '.';
			}

			$data['continue'] = $this->url->link('common/home', 'language=' . $this->config->get('config_language'));
			$data['column_left'] = $this->load->controller('common/column_left');
			$data['column_right'] = $this->load->controller('common/column_right');
			$data['content_top'] = $this->load->controller('common/content_top');
			$data['content_bottom'] = $this->load->controller('common/content_bottom');
			$data['footer'] = $this->load->controller('common/footer');
			$data['header'] = $this->load->controller('common/header');

			$this->response->setOutput($this->load->view('common/success', $data));

			return null;
		}

		return $this->linkProblem('confirm');
	}

	/**
	 * Storefront download of a completed export via the emailed link.
	 * GET route=information/gdpr.download&token=... Streams the JSON snapshot with
	 * no-store / noindex headers. Invalid, expired, replaced or erased links get a polite page.
	 */
	public function download(): ?\Opencart\System\Engine\Action {
		$token = isset($this->request->get['token']) ? trim((string)$this->request->get['token']) : '';
		$svc = new \Opencart\System\Library\Gdpr($this->db, $this->config);
		$res = $svc->resolveExportToken($token);

		$this->response->addHeader('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
		$this->response->addHeader('Pragma: no-cache');
		$this->response->addHeader('X-Robots-Tag: noindex, nofollow, noarchive');
		$this->response->addHeader('Referrer-Policy: no-referrer');

		if (!empty($res['ok'])) {
			$this->response->addHeader('Content-Type: application/json; charset=utf-8');
			$this->response->addHeader('Content-Disposition: attachment; filename="gdpr-export-' . (int)$res['gdpr_id'] . '.json"');
			$this->response->addHeader('X-Content-Type-Options: nosniff');
			$this->response->setOutput((string)$res['json']);

			return null;
		}

		return $this->linkProblem('download', (string)($res['why'] ?? 'invalid'));
	}

	/**
	 * Polite page for expired / used / invalid confirmation or download links,
	 * with a link to submit a new request (fresh verification link).
	 *
	 * @param string $kind
	 * @param string $why
	 */
	private function linkProblem(string $kind, string $why = ''): ?\Opencart\System\Engine\Action {
		$this->load->model('catalog/information');
		$information_info = $this->model_catalog_information->getInformation((int)$this->config->get('config_gdpr_id'));
		if (!$information_info) {
			return new \Opencart\System\Engine\Action('error/not_found');
		}
		$this->load->language('information/gdpr');

		$lang = $this->config->get('config_language');
		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/home', 'language=' . $lang)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('information/gdpr', 'language=' . $lang)],
		];

		if ($kind === 'download') {
			$this->document->setTitle('Download link not available');
			$data['heading'] = 'Download link not available';
			$data['message'] = ($why === 'expired')
				? 'This download link has expired. Download links are valid for 7 days.'
				: 'This download link is not valid. It may have been replaced by a newer link, or it may be incomplete.';
			$data['hint'] = 'To get a new copy, submit a new data request and confirm it from your email, or contact us and we will help you.';
		} else {
			$this->document->setTitle('Confirmation link not available');
			$data['heading'] = 'Confirmation link not available';
			$data['message'] = 'This confirmation link has expired, has already been used, or is not valid. Confirmation links are valid for 24 hours and can be used once.';
			$data['hint'] = 'You can request a fresh confirmation link by submitting your request again with the same email address.';
		}

		$data['request_url'] = $this->url->link('information/gdpr', 'language=' . $lang);
		$data['contact_url'] = $this->url->link('information/contact', 'language=' . $lang);
		$data['store_email'] = (string)$this->config->get('config_email');
		$data['continue'] = $this->url->link('common/home', 'language=' . $lang);
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->addHeader('X-Robots-Tag: noindex, nofollow');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput($this->load->view('information/gdpr_link_problem', $data));

		return null;
	}
}
