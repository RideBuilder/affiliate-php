<?php

declare(strict_types=1);

// Runs the shared language-neutral fixtures in sdk/conformance/*.json against the PHP client — the same
// cases the Node/.NET/Python SDKs run — so all encode byte-for-byte the same wire contract.
//   php tests/conformance.php

require __DIR__ . '/../autoload.php';
require __DIR__ . '/support.php';

use RideBuilder\Affiliate\CheckoutInput;
use RideBuilder\Affiliate\ReturnInput;
use RideBuilder\Affiliate\RideBuilderClient;
use RideBuilder\Affiliate\RideBuilderException;

function build_responses(array $case): array
{
    if (isset($case['responses'])) {
        $raw = $case['responses'];
    } elseif (isset($case['response'])) {
        $raw = [$case['response']];
    } else {
        $raw = [['status' => 200]];
    }
    return array_map(static fn($r) => ['status' => $r['status'], 'body' => $r['body'] ?? null], $raw);
}

function build_client(array $case, $transport): RideBuilderClient
{
    $cfg = $case['client'];
    return new RideBuilderClient(
        apiKey: $cfg['apiKey'],
        baseUrl: $cfg['baseUrl'] ?? null,
        maxRetries: $cfg['maxRetries'] ?? 3,
        environment: $cfg['environment'] ?? 'production',
        transport: $transport,
    );
}

function invoke(RideBuilderClient $client, string $call, array $args)
{
    return match ($call) {
        'reportCheckout' => $client->reportCheckout(new CheckoutInput($args['orderId'], $args['subtotal'], $args['currency'], $args['clickId'])),
        'reportReturn' => $client->reportReturn(new ReturnInput($args['returnId'], $args['orderId'], $args['refundAmount'], $args['currency'])),
        'healthCheck' => $client->healthCheck(),
        'register' => $client->register(),
        'verify' => $client->verify(),
        'heartbeat' => $client->heartbeat(),
        default => throw new \RuntimeException("unknown call: {$call}"),
    };
}

function result_dict(string $call, $r): array
{
    return match (true) {
        in_array($call, ['reportCheckout', 'reportReturn'], true) => ['accepted' => $r->accepted, 'status' => $r->status],
        in_array($call, ['healthCheck', 'verify', 'heartbeat'], true) => ['ok' => $r->ok, 'status' => $r->status],
        $call === 'register' => ['integrationId' => $r->integrationId, 'status' => $r->status],
    };
}

$confDir = realpath(__DIR__ . '/../../conformance');
$files = glob($confDir . '/*.json');
sort($files);

$passed = 0;
$failures = [];

foreach ($files as $file) {
    foreach (json_decode(file_get_contents($file), true) as $case) {
        $name = $case['name'];
        $fail = static function (string $msg) use (&$failures, $name): void {
            $failures[] = "{$name}: {$msg}";
        };
        $before = count($failures);

        $transport = new RecordingTransport(build_responses($case));
        $client = build_client($case, $transport);
        $expect = $case['expect'];

        $result = null;
        $error = null;
        try {
            $result = invoke($client, $case['call'], $case['args'] ?? []);
        } catch (RideBuilderException $e) {
            $error = $e;
        }

        if (($expect['argError'] ?? false) === true) {
            if ($error === null) {
                $fail('expected the call to throw on bad input');
            }
            if (isset($expect['requestCount']) && count($transport->calls) !== $expect['requestCount']) {
                $fail('requestCount ' . count($transport->calls));
            }
        } else {
            if (isset($expect['request'])) {
                $req = $expect['request'];
                $call = $transport->calls[0] ?? null;
                if ($call === null) {
                    $fail('expected at least one request');
                } else {
                    if (isset($req['method']) && $call['method'] !== $req['method']) {
                        $fail("method {$call['method']}");
                    }
                    if (isset($req['path']) && !str_ends_with($call['url'], $req['path'])) {
                        $fail("path {$call['url']}");
                    }
                    foreach ($req['headers'] ?? [] as $k => $v) {
                        if (find_header($call['headers'], $k) !== $v) {
                            $fail("header {$k}");
                        }
                    }
                    if (isset($req['body']) && !deep_match($req['body'], $call['body'])) {
                        $fail('body ' . json_encode($call['body']));
                    }
                }
            }
            if (isset($expect['requestCount']) && count($transport->calls) !== $expect['requestCount']) {
                $fail('requestCount ' . count($transport->calls));
            }
            if (isset($expect['error'])) {
                if ($error === null) {
                    $fail('expected an error');
                } else {
                    $ee = $expect['error'];
                    if (isset($ee['retryable']) && $error->retryable !== $ee['retryable']) {
                        $fail('retryable');
                    }
                    if (isset($ee['status']) && $error->status !== $ee['status']) {
                        $fail("status {$error->status}");
                    }
                    if (array_key_exists('errorCode', $ee) && $error->errorCode !== $ee['errorCode']) {
                        $fail("errorCode {$error->errorCode}");
                    }
                }
            } elseif ($error !== null) {
                $fail("unexpected error {$error->getMessage()}");
            } elseif (isset($expect['result'])) {
                $actual = result_dict($case['call'], $result);
                if (!deep_match($expect['result'], $actual)) {
                    $fail('result ' . json_encode($actual));
                }
            }
        }

        if (count($failures) === $before) {
            $passed++;
        }
    }
}

$total = $passed + count($failures);
if ($failures) {
    echo "FAILURES:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    echo "conformance: {$passed}/{$total} passed\n";
    exit(1);
}
echo "OK — all {$total} conformance cases passed\n";
exit(0);
