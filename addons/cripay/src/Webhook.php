<?php

/**
 * Cripay's signed webhook (?module=cripay&action=notify).
 *
 * Answers 400 to an unsigned, forged or stale request; 503 while the add-on is off or has no key or secret; 500 when
 * the credits could not be added (Cripay retries those); and otherwise 200 after carrying out what the shared core
 * decides. A confirmed payment adds its order's credits to the account once: the credits come from the order stored on
 * this site, never from the message.
 *
 * @license MIT
 */

namespace Cripay\FluxCP;

use Cripay\FluxCP\Core\Events;
use Cripay\FluxCP\Core\Money;
use Cripay\FluxCP\Core\Notes;
use Cripay\FluxCP\Core\Signature;

final class Webhook
{
    /**
     * Handles one delivery.
     *
     * @param string        $raw      The request body as received.
     * @param array         $server   Request headers, as in $_SERVER.
     * @param array         $settings Config::read().
     * @param Store         $store    The add-on's, FluxCP's and rAthena's tables.
     * @param string        $site     Config::site() of this installation.
     * @param callable|null $log      Receives a line for the server's log.
     * @return array{0: int, 1: string} HTTP status and body of the answer.
     */
    public static function handle(string $raw, array $server, array $settings, Store $store, string $site, int $now, ?callable $log = null): array
    {
        $log = $log ?? static function (string $line): void {
        };
        if (!$settings['ready']) {
            return [503, 'The Cripay add-on is off, or has no API key or webhook secret yet.'];
        }
        if (!Signature::verify($raw, Signature::header($server, 'X-CryptoPay-Signature'), Signature::header($server, 'X-CryptoPay-Timestamp'), $settings['secret'], $now)) {
            return [400, 'The signature does not match the webhook secret, or the timestamp is more than five minutes off.'];
        }
        $event = json_decode($raw, true);
        if (!is_array($event) || empty($event['type'])) {
            return [400, 'The body is not an event.'];
        }
        try {
            return self::apply($event, $settings, $store, $site, $now, $log);
        } catch (\Throwable $e) {
            $ref = Events::references($event);
            $log(sprintf('Cripay: event %s (%s) of payment %s could not be applied, Cripay retries it: %s', $ref['event_id'], $ref['type'], $ref['payment_id'], $e->getMessage()));

            return [500, 'error'];
        }
    }

    /** Carries out what a verified event does to its order. */
    private static function apply(array $event, array $settings, Store $store, string $site, int $now, callable $log): array
    {
        $ref = Events::references($event);
        $orderId = $ref['panel'] === Config::PANEL && preg_match('/^[1-9]\d{0,9}$/D', $ref['invoice_id']) === 1 ? (int) $ref['invoice_id'] : 0;
        $order = $orderId ? $store->order($orderId) : null;
        $payment = (array) $ref['payment'];
        $paymentId = $ref['payment_id'];
        $record = '';
        if ($paymentId !== '' && $store->credit($paymentId)) {
            $record = 'paid';
        } elseif ($order && $order['payment_id'] === $paymentId && in_array($order['status'], ['pending', 'failed'], true)) {
            $record = $order['status'];
        }
        $decision = Events::decide($event, [
            'panel' => Config::PANEL,
            // The site the order was opened on: an order of another installation never has this id here with this
            // account.
            'site' => $order ? $order['site'] : $site,
            'mode' => $settings['mode'],
            'invoice' => $order ? [
                'client_id' => (string) $order['account_id'],
                'currency' => $order['currency'],
                'paid' => $order['status'] === 'paid',
            ] : null,
            'record' => $record,
            'seen' => $ref['event_id'] !== '' && $store->seen($ref['event_id']),
        ]);
        $action = $decision['action'];
        $reason = $decision['reason'];
        $note = $action === 'ignore' ? '' : Notes::text($reason, $payment);
        if ($action === 'pay' && Money::compare($payment['amount'] ?? null, $order['amount']) === -1) {
            $action = 'note';
            $reason = 'amount_mismatch';
            $note = sprintf('Cripay payment %s was confirmed for %s %s, less than the order\'s %s %s. No credits were added; check the payment in your Cripay console.', $paymentId, (string) $payment['amount'], (string) $payment['currency'], $order['amount'], $order['currency']);
        }

        switch ($action) {
            case 'pay':
                $account = $store->account($order['account_id']);
                if ($account === null) {
                    throw new \RuntimeException(sprintf('account %d of order %d was not found', $order['account_id'], $order['id']));
                }
                $note .= sprintf(' %d credits added to account %s.', $order['credits'], $order['userid']);
                $added = $store->addCredits($order, $payment, $account['email'], $settings['mode'], $note, $now);
                if ($added === 'already_paid') {
                    $reason = 'second_payment';
                    $note = Notes::text('second_payment', $payment);
                    $store->mark($order['id'], null, $paymentId, $note, $now);
                    $log('Cripay: ' . $note . ' Order ' . $order['id'] . '.');
                } elseif ($added === 'duplicate') {
                    $reason = 'already_paid';
                }
                break;
            case 'pending':
                $store->mark($order['id'], 'pending', $paymentId, $note, $now);
                break;
            case 'fail':
                $store->mark($order['id'], 'failed', $paymentId, $note, $now);
                break;
            case 'note':
                $store->mark($order['id'], null, $paymentId, $note, $now);
                $log('Cripay: ' . $note . ' Order ' . $order['id'] . '.');
                break;
        }
        if ($ref['event_id'] !== '') {
            $store->remember($ref, $order ? $order['id'] : 0, $reason, $now);
        }

        return [200, 'ok'];
    }
}
