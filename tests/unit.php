<?php

declare(strict_types=1);

// Unit tests for validation, capture, money, and client behavior (plain PHP, zero deps).
//   php tests/unit.php

require __DIR__ . '/../autoload.php';
require __DIR__ . '/support.php';

use RideBuilder\Affiliate\Capture;
use RideBuilder\Affiliate\CheckoutInput;
use RideBuilder\Affiliate\ClickId;
use RideBuilder\Affiliate\RideBuilderClient;
use RideBuilder\Affiliate\RideBuilderException;

$passed = 0;
$failures = [];
function check(bool $cond, string $label): void
{
    global $passed, $failures;
    if ($cond) {
        $passed++;
    } else {
        $failures[] = $label;
    }
}
function throws(callable $fn, string $needle = ''): bool
{
    try {
        $fn();
        return false;
    } catch (RideBuilderException $e) {
        return $needle === '' || str_contains($e->getMessage(), $needle);
    }
}

const VALID = '1e8e6c0a-1111-4111-8111-111111111111';

function client(array $responses, ?array &$transportOut = null): RideBuilderClient
{
    $t = new RecordingTransport($responses);
    $transportOut = $t;
    return new RideBuilderClient(apiKey: 'k', transport: $t);
}

// --- ClickId ---
check(ClickId::isValid(VALID), 'valid click id');
check(ClickId::isValid(strtoupper(VALID)), 'valid click id uppercase');
check(!ClickId::isValid('not-a-uuid'), 'reject non-uuid');
check(!ClickId::isValid('1e8e6c0a-1111-3111-8111-111111111111'), 'reject v3');
check(!ClickId::isValid(null), 'reject null');

// --- Capture ---
check(Capture::fromUrl('https://shop.example.com/l?ref=ridebuilder&click_id=' . VALID) === VALID, 'fromUrl absolute');
check(Capture::fromUrl('/l?ref=ridebuilder&click_id=' . VALID) === VALID, 'fromUrl relative');
check(Capture::fromUrl('/l?ref=other&click_id=' . VALID) === null, 'fromUrl wrong ref');
check(Capture::fromUrl('/l') === null, 'fromUrl no query');
check(Capture::fromQuery(['ref' => 'ridebuilder', 'click_id' => VALID]) === VALID, 'fromQuery');
$cookie = ClickId::COOKIE_NAME . '=' . rawurlencode(json_encode(['click_id' => VALID, 'ref' => 'ridebuilder']));
check(Capture::fromCookieHeader('sid=abc; ' . $cookie) === VALID, 'fromCookieHeader');
check(Capture::fromCookieHeader('sid=abc') === null, 'fromCookieHeader missing');
check(Capture::fromHeaders(['X-RideBuilder-Click-Id' => VALID]) === VALID, 'fromHeaders default');
check(Capture::fromHeaders(['x-ridebuilder-click-id' => VALID]) === VALID, 'fromHeaders case-insensitive');
check(Capture::fromHeaders(['X-RideBuilder-Click-Id' => 'bad']) === null, 'fromHeaders invalid');

// --- money / body emission ---
$t = null;
$c = client([['status' => 202, 'body' => null]], $t);
$c->reportCheckout(new CheckoutInput('O1', 199.99, 'USD', VALID));
$body = $t->calls[0]['body'];
check($body['order_subtotal'] === 199.99 && is_float($body['order_subtotal']), 'subtotal emitted as JSON number 199.99');
check($body === ['order_id' => 'O1', 'order_subtotal' => 199.99, 'currency' => 'USD', 'ref' => 'ridebuilder', 'click_id' => VALID], 'checkout body shape');

check(throws(fn() => client([['status' => 202]])->reportCheckout(new CheckoutInput('O1', '199.999', 'USD', VALID)), '2 decimal places'), 'reject >2dp');
check(throws(fn() => client([['status' => 202]])->reportCheckout(new CheckoutInput('O1', 0, 'USD', VALID)), 'positive'), 'reject zero');
check(throws(fn() => client([['status' => 202]])->reportCheckout(new CheckoutInput('O1', -5, 'USD', VALID)), 'positive'), 'reject negative');
check(throws(fn() => client([['status' => 202]])->reportCheckout(new CheckoutInput('O1', 10, 'usd', VALID)), 'ISO-4217'), 'reject bad currency');

// int and string amounts accepted
$t = null;
client([['status' => 202]], $t)->reportCheckout(new CheckoutInput('O1', '49.95', 'USD', VALID));
// (no exception == pass)
check(true, 'string amount accepted');

// --- retry / errors ---
$t = null;
$c = new RideBuilderClient(apiKey: 'k', transport: ($t = new RecordingTransport([['status' => 500], ['status' => 202]])));
$r = $c->reportCheckout(new CheckoutInput('O1', 199.99, 'USD', VALID));
check($r->accepted && $r->status === 202 && count($t->calls) === 2, 'retries 500 then succeeds');

$t = null;
$c = new RideBuilderClient(apiKey: 'k', transport: ($t = new RecordingTransport([['status' => 400, 'body' => ['error' => 'bad_request']]])));
check(throws(function () use ($c) {
    try {
        $c->reportCheckout(new CheckoutInput('O1', 199.99, 'USD', VALID));
    } catch (RideBuilderException $e) {
        check($e->status === 400 && $e->errorCode === 'bad_request' && $e->retryable === false, '400 error fields');
        throw $e;
    }
}), '400 terminal throws');
check(count($t->calls) === 1, '400 not retried');

// invalid click before HTTP
$t = null;
$c = client([['status' => 202]], $t);
check(throws(fn() => $c->reportCheckout(new CheckoutInput('O1', 199.99, 'USD', 'nope'))), 'invalid click throws');
check(count($t->calls) === 0, 'invalid click: no HTTP');

// empty api key
check(throws(fn() => new RideBuilderClient(apiKey: '')), 'empty api key rejected');

// register identity + verify shape
$t = null;
$c = new RideBuilderClient(apiKey: 'k', environment: 'sandbox', transport: ($t = new RecordingTransport([['status' => 200, 'body' => ['integrationId' => 'int_abc', 'status' => 'connected']]])));
$reg = $c->register();
check($reg->integrationId === 'int_abc' && $t->calls[0]['body']['type'] === 'php_sdk' && $t->calls[0]['body']['environment'] === 'sandbox', 'register identity php_sdk');
check($t->calls[0]['body']['capabilities'] === ['click_capture', 'order_events', 'refund_events'], 'default capabilities');

// clientType/clientVersion override the reported identity (used by the WooCommerce plugin)
$t = null;
$c = new RideBuilderClient(apiKey: 'k', clientType: 'woocommerce_plugin', clientVersion: '1.2.3', transport: ($t = new RecordingTransport([['status' => 200, 'body' => ['integrationId' => 'int_x', 'status' => 'connected']], ['status' => 200, 'body' => ['ok' => true]]])));
$c->register();
$c->heartbeat();
check($t->calls[0]['body']['type'] === 'woocommerce_plugin' && $t->calls[0]['body']['version'] === '1.2.3', 'register identity override');
check($t->calls[1]['body']['type'] === 'woocommerce_plugin' && $t->calls[1]['body']['version'] === '1.2.3', 'heartbeat identity override');

$t = null;
$c = new RideBuilderClient(apiKey: 'k', transport: ($t = new RecordingTransport([['status' => 200, 'body' => ['ok' => true]]])));
$c->verify();
check($t->calls[0]['method'] === 'GET' && $t->calls[0]['body'] === null && str_ends_with($t->calls[0]['url'], '/integration/verify'), 'verify GET no body');

$t = null;
$c = new RideBuilderClient(apiKey: 'secret', transport: ($t = new RecordingTransport([['status' => 202]])));
$c->reportCheckout(new CheckoutInput('O1', 199.99, 'USD', VALID));
check(find_header($t->calls[0]['headers'], 'authorization') === 'Bearer secret', 'authorization header');
check(find_header($t->calls[0]['headers'], 'content-type') === 'application/json', 'content-type on body');

$t = null;
$c = new RideBuilderClient(apiKey: 'k', transport: ($t = new RecordingTransport([['status' => 200, 'body' => ['ok' => true]]])));
$c->healthCheck();
check(find_header($t->calls[0]['headers'], 'content-type') === null, 'no content-type on bodyless health');

$total = $passed + count($failures);
if ($failures) {
    echo "FAILURES:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "units: {$passed}/{$total} passed\n";
    exit(1);
}
echo "OK — all {$total} unit checks passed\n";
exit(0);
