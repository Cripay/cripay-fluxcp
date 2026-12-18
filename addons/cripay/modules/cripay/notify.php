<?php
/**
 * Cripay's webhook endpoint: https://<your FluxCP>/?module=cripay&action=notify (the admin page shows the exact
 * address). Paste it in the Cripay console → Developers → Webhooks. See src/Webhook.php for what it does.
 *
 * @license MIT
 */

if (!defined('FLUX_ROOT')) exit;

require_once FLUX_ADDON_DIR . '/cripay/runtime.php';

$cripayStatus = 500;
$cripayBody = 'error';
try {
	try {
		$cripay = cripay_fluxcp();
	} catch (\Throwable $cripayException) {
		cripay_fluxcp_log('Cripay: the add-on could not reach its tables, Cripay retries the event: ' . $cripayException->getMessage());
		throw $cripayException;
	}
	list($cripayStatus, $cripayBody) = \Cripay\FluxCP\Webhook::handle(
		(string) file_get_contents('php://input'),
		$_SERVER,
		$cripay['settings'],
		$cripay['store'],
		$cripay['site'],
		time(),
		'cripay_fluxcp_log'
	);
} catch (\Throwable $cripayException) {
	$cripayStatus = 500;
	$cripayBody = 'error';
}

while (ob_get_level() > 0) {
	ob_end_clean();
}
http_response_code($cripayStatus);
header('Content-Type: text/plain; charset=utf-8');
echo $cripayBody;
exit;
