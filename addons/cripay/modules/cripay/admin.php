<?php
/**
 * Admin → Cripay, ?module=cripay&action=admin: the add-on's settings, the webhook address to paste in the Cripay
 * console, whether the add-on is ready, and the latest orders with their payment and notes. The view is
 * themes/default/cripay/admin.php.
 *
 * @license MIT
 */

if (!defined('FLUX_ROOT')) exit;

require_once FLUX_ADDON_DIR . '/cripay/runtime.php';

$title = 'Cripay';
$cripayHttps = Flux::config('ForceHTTPS') || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
$cripayWebhookUrl = $this->url('cripay', 'notify', array('_host' => true, '_https' => $cripayHttps));
$cripayPlayerUrl = $this->url('cripay', 'index', array('_host' => true, '_https' => $cripayHttps));
$cripayError = '';
$cripaySaved = '';
$cripayProblems = array();
$cripayAdvice = '';
$cripayOrders = array();

try {
	$cripay = cripay_fluxcp();
} catch (\Throwable $cripayException) {
	$cripay = null;
	$cripayError = 'The add-on could not reach its tables: ' . $cripayException->getMessage();
}

if ($cripay) {
	if (strtoupper(isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET') === 'POST' && isset($_POST['cripay_save'])) {
		if (!cripay_fluxcp_token_ok()) {
			$cripayError = 'The form expired. Save again.';
		} else {
			$cripay['store']->saveSettings(\Cripay\FluxCP\Config::fromForm($_POST, $cripay['saved']));
			$cripay = cripay_fluxcp_reload($cripay);
			$cripaySaved = 'Settings saved.';
		}
	}
	$cripaySettings = $cripay['settings'];
	if (!$cripaySettings['enabled']) {
		$cripayProblems[] = 'The add-on is off.';
	}
	if ($cripaySettings['mode'] === '') {
		$cripayProblems[] = 'The API key is missing or is not a Cripay secret key (cpr_test_… or cpr_live_…).';
	}
	if (!\Cripay\FluxCP\Core\Api::isWebhookSecret($cripaySettings['secret'])) {
		$cripayProblems[] = 'The webhook secret is missing or is not one (whsec_…).';
	}
	if (!$cripaySettings['packages']) {
		$cripayProblems[] = 'There are no credit packages.';
	}
	foreach ($cripaySettings['invalid'] as $cripayLine) {
		$cripayProblems[] = 'This package line is not "price = credits" and is left out: ' . $cripayLine;
	}
	$cripayEngine = $cripay['store']->creditsEngine();
	if ($cripayEngine !== '' && strtolower($cripayEngine) !== 'innodb') {
		$cripayAdvice = sprintf(
			'%s uses %s, as FluxCP creates it, and a %s write cannot be rolled back. The add-on adds the credits as the last step before it commits, so only a failed commit could leave credits added for an order still marked unpaid. Converting the table to InnoDB makes the whole step one transaction and changes nothing for FluxCP: ALTER TABLE %s ENGINE=InnoDB;',
			$cripay['store']->creditsTable(),
			$cripayEngine,
			$cripayEngine,
			$cripay['store']->creditsTable()
		);
	}
	$cripayOrders = $cripay['store']->orders(100);
}

$cripayValue = static function ($field) use ($cripay) {
	return (string) (isset($cripay['saved'][$field]) ? $cripay['saved'][$field] : \Cripay\FluxCP\Config::DEFAULTS[$field]);
};
$cripayFields = array(
	array('api_key', 'API key', 'Your secret key from the Cripay console → Developers: cpr_test_… while you test, cpr_live_… to take real payments. Leave empty to keep the saved one.', 'password'),
	array('webhook_secret', 'Webhook secret', 'The signing secret (whsec_…) of the webhook endpoint you add in the Cripay console → Developers → Webhooks, with the webhook URL above. Leave empty to keep the saved one.', 'password'),
	array('currency', 'Currency', 'The currency of the package prices, as a three-letter code: USD, EUR, BRL…', 'text'),
	array('packages', 'Credit packages', 'One package per line, as "price = credits". For example "5.00 = 500" sells 500 credits for 5.00.', 'textarea'),
	array('accepted_assets', 'Accepted coins', 'Optional, comma-separated, for example "USDT, USDC". Empty accepts every coin your Cripay account accepts.', 'text'),
	array('accepted_chains', 'Accepted networks', 'Optional, comma-separated network ids, for example "tron, polygon". Empty accepts every network your Cripay account accepts.', 'text'),
	array('payment_window', 'Payment window (minutes)', 'How long the player has to send the payment, from 5 to 2880.', 'number'),
	array('api_url', 'API URL', 'Leave empty. Only for testing against another Cripay API.', 'text'),
);
