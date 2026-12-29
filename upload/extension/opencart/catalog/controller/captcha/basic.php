<?php
namespace Opencart\Catalog\Controller\Extension\Opencart\Captcha;
/**
 * Class Basic
 *
 * @package Opencart\Catalog\Controller\Extension\Opencart\Captcha
 */
class Basic extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		$this->load->language('extension/opencart/captcha/basic');

		$data['route'] = isset($this->request->get['route']) ? (string)$this->request->get['route'] : '';

		$this->session->data['captcha'] = $this->getCode();

		return $this->load->view('extension/opencart/captcha/basic', $data);
	}

	/**
	 * Validate
	 *
	 * @return string
	 */
	public function validate(): string {
		$this->load->language('extension/opencart/captcha/basic');

		$code = $this->session->data['captcha'] ?? '';

		// Each code can only be used once, the page loads a new image after every attempt
		unset($this->session->data['captcha']);

		if (!$code || !isset($this->request->post['captcha']) || ($code !== $this->request->post['captcha'])) {
			return $this->language->get('error_captcha');
		} else {
			return '';
		}
	}

	/**
	 * Captcha
	 *
	 * @return void
	 */
	public function captcha(): void {
		if (!isset($this->session->data['captcha'])) {
			$this->session->data['captcha'] = $this->getCode();
		}

		$image  = imagecreatetruecolor(150, 35);

		$width  = imagesx($image);
		$height = imagesy($image);

		$black  = imagecolorallocate($image, 0, 0, 0);
		$white  = imagecolorallocate($image, 255, 255, 255);
		$red    = imagecolorallocatealpha($image, 255, 0, 0, 75);
		$green  = imagecolorallocatealpha($image, 0, 255, 0, 75);
		$blue   = imagecolorallocatealpha($image, 0, 0, 255, 75);

		imagefilledrectangle($image, 0, 0, $width, $height, $white);
		imagefilledellipse($image, mt_rand(5, 145), mt_rand(0, 35), 30, 30, $red);
		imagefilledellipse($image, mt_rand(5, 145), mt_rand(0, 35), 30, 30, $green);
		imagefilledellipse($image, mt_rand(5, 145), mt_rand(0, 35), 30, 30, $blue);
		imagefilledrectangle($image, 0, 0, $width, 0, $black);
		imagefilledrectangle($image, $width - 1, 0, $width - 1, $height - 1, $black);
		imagefilledrectangle($image, 0, 0, 0, $height - 1, $black);
		imagefilledrectangle($image, 0, $height - 1, $width, $height - 1, $black);

		imagestring($image, 10, (int)(($width - (strlen($this->session->data['captcha']) * 9)) / 2), (int)(($height - 15) / 2), $this->session->data['captcha'], $black);

		header('Content-type: image/jpeg');
		header('Cache-Control: no-store');

		imagejpeg($image);

		unset($image);
		exit();
	}

	/**
	 * Get Code
	 *
	 * @return string
	 */
	private function getCode(): string {
		return substr(oc_token(100), mt_rand(0, 94), 6);
	}
}
