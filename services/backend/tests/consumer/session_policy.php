<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/app/consumer/ConsumerSessionPolicy.php';

use app\consumer\ConsumerSessionPolicy;

$now = 1_800_000_000;
$valid = [
    'portal' => 'consumer',
    'merchant_id' => null,
    'revoked_at' => null,
    'user_status' => 1,
    'user_id' => '42',
    'expires_at' => gmdate('Y-m-d H:i:s', $now + 60),
];
assert(ConsumerSessionPolicy::accepts($valid, $now));

foreach ([
    ['portal' => 'admin'],
    ['portal' => 'merchant'],
    ['portal' => 'provider'],
    ['merchant_id' => '7'],
    ['revoked_at' => '2026-12-06 00:00:00'],
    ['user_status' => 0],
    ['user_id' => '0'],
    ['user_id' => '42.0'],
    ['expires_at' => gmdate('Y-m-d H:i:s', $now)],
    ['expires_at' => 'not-a-date'],
] as $override) {
    assert(!ConsumerSessionPolicy::accepts(array_merge($valid, $override), $now));
}

assert(!ConsumerSessionPolicy::accepts([], $now));
echo "C-01B candidate session policy: consumer-only, active, unrevoked, unexpired, no merchant scope passed; cross-portal and malformed cases denied\n";
