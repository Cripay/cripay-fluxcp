<?php
/**
 * The player's page, ?module=cripay: the credit packages with a pay button each, the status of an order
 * (&order=<id>), and the account's latest orders. Pressing a button opens the package's Cripay payment and sends the
 * player to its checkout. The view is themes/default/cripay/index.php.
 *
 * @license MIT
 */

if (!defined('FLUX_ROOT')) exit;

$this->loginRequired('Log in to pay with crypto.');

require_once FLUX_ADDON_DIR . '/cripay/runtime.php';

$title = 'Pay with Crypto';
$cripayError = '';
$cripayNotice = '';
$cripayOrder = null;
$cripayOrders = array();
$cripaySettings = null;
$cripayAdmin = $auth->actionAllowed('cripay', 'admin');
$cripayHttps = Flux::config('ForceHTTPS') || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
$cripayPage = $this->url('cripay', 'index', array('_host' => true, '_https' => $cripayHttps));
$cripayOrderUrl = static function ($id) use ($cripayPage) {
	return $cripayPage . (strpos($cripayPage, '?') === false ? '?' : '&') . 'order=' . $id;
};

try {
	$cripay = cripay_fluxcp();
} catch (\Throwable $cripayException) {
	cripay_fluxcp_log('Cripay: the add-on could not reach its tables: ' . $cripayException->getMessage());
	$cripay = null;
	$cripayError = 'Crypto payments are not available right now. Try again later.';
}

if ($cripay) {
	$cripaySettings = $cripay['settings'];
	$cripayStore = $cripay['store'];
	$cripayAccountId = (int) $session->account->account_id;
	$cripayServer = $session->loginAthenaGroup ? (string) $session->loginAthenaGroup->serverName : '';

	if ($cripayServer !== $cripay['server']) {
		$cripayNotice = sprintf('Crypto payments add credits on %s only. Log in to that server to pay with crypto.', $cripay['server']);
		$cripaySettings = null;
	} elseif (!$cripaySettings['ready'] || !$cripaySettings['packages']) {
		$cripayNotice = 'Crypto payments are not available right now.';
		if ($cripayAdmin) {
			$cripayNotice .= ' Admin: turn the add-on on and enter the API key, the webhook secret and at least one package in Admin → Cripay.';
		}
		$cripaySettings = null;
	} else {
		if (strtoupper(isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET') === 'POST' && isset($_POST['cripay_package'])) {
			if (!cripay_fluxcp_token_ok()) {
				$cripayError = 'The form expired. Press the button again.';
			} else {
				$cripayResult = \Cripay\FluxCP\Purchase::start(
					$cripaySettings,
					$cripayStore,
					array(
						'account_id' => $cripayAccountId,
						'userid' => (string) $session->account->userid,
						'email' => (string) $session->account->email,
						'server' => $cripayServer,
					),
					is_string($_POST['cripay_package']) ? $_POST['cripay_package'] : '',
					array('site' => $cripay['site'], 'return' => $cripayOrderUrl('{order}'), 'back' => $cripayPage),
					time(),
					'cripay_fluxcp_log'
				);
				if ($cripayResult['ok']) {
					while (ob_get_level() > 0) {
						ob_end_clean();
					}
					header('Location: ' . $cripayResult['url'], true, 303);
					exit;
				}
				$cripayErrors = array(
					'package' => 'Choose one of the packages.',
					'rate_unavailable' => 'The exchange rate is not available right now. Try again in a few minutes.',
					'unsupported_currency' => 'This price cannot be paid in crypto. Contact the server team.',
					'unavailable' => 'Crypto payments are not available right now. Try again later.',
				);
				$cripayError = isset($cripayErrors[$cripayResult['error']]) ? $cripayErrors[$cripayResult['error']] : $cripayErrors['unavailable'];
			}
		}

		$cripayOrderId = is_string($params->get('order')) && preg_match('/^[1-9]\d{0,9}$/D', $params->get('order')) === 1 ? (int) $params->get('order') : 0;
		$cripayOrder = $cripayOrderId ? $cripayStore->order($cripayOrderId) : null;
		if ($cripayOrder && $cripayOrder['account_id'] !== $cripayAccountId) {
			$cripayOrder = null;
		}
		$cripayOrders = $cripayStore->orders(5, $cripayAccountId);
	}
}

$cripayStatuses = array(
	'open' => 'Waiting for your payment.',
	'pending' => 'A transfer arrived. The credits are added when the full payment is confirmed.',
	'paid' => 'Paid. The credits were added to your account.',
	'failed' => 'Not paid. You can buy the package again.',
);
