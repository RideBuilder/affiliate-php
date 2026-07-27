<?php

declare(strict_types=1);

use RideBuilder\Affiliate\Transport\Response;
use RideBuilder\Affiliate\Transport\Transport;

/** Records each request and replays a queue of canned responses (repeating the last once exhausted). */
final class RecordingTransport implements Transport
{
    /** @var list<array{method:string,url:string,headers:array,body:mixed}> */
    public array $calls = [];
    private array $queue;
    private array $last;

    public function __construct(array $responses)
    {
        $this->queue = $responses;
        $this->last = $responses[count($responses) - 1];
    }

    public function send(string $method, string $url, array $headers, ?string $body): Response
    {
        $this->calls[] = [
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'body' => $body !== null ? json_decode($body, true) : null,
        ];
        $r = count($this->queue) > 0 ? array_shift($this->queue) : $this->last;
        $b = $r['body'] ?? null;
        return new Response((int) $r['status'], $b !== null ? json_encode($b) : '');
    }
}

/** Numbers compare by value; a `<...>` wildcard requires any non-empty string; objects need the same key set. */
function deep_match(mixed $expected, mixed $actual): bool
{
    if (is_string($expected) && strlen($expected) >= 2 && $expected[0] === '<' && substr($expected, -1) === '>') {
        return is_string($actual) && $actual !== '';
    }
    if (is_bool($expected) || is_bool($actual)) {
        return $expected === $actual;
    }
    if ((is_int($expected) || is_float($expected)) && (is_int($actual) || is_float($actual))) {
        return (float) $expected === (float) $actual;
    }
    if (is_array($expected)) {
        if (!is_array($actual)) {
            return false;
        }
        if (array_is_list($expected) !== array_is_list($actual) || count($expected) !== count($actual)) {
            return false;
        }
        foreach ($expected as $k => $v) {
            if (!array_key_exists($k, $actual) || !deep_match($v, $actual[$k])) {
                return false;
            }
        }
        return true;
    }
    return $expected === $actual;
}

function find_header(array $headers, string $name): ?string
{
    $target = strtolower($name);
    foreach ($headers as $k => $v) {
        if (strtolower((string) $k) === $target) {
            return $v;
        }
    }
    return null;
}
