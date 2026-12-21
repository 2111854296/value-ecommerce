<?php
declare(strict_types=1);

namespace app\consumer;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Consumer-only authorization guard for session rows loaded by the C adapter.
 */
final class ConsumerSessionPolicy
{
    public static function accepts(array $session, int $now): bool
    {
        if (($session['portal'] ?? null) !== 'consumer'
            || ($session['merchant_id'] ?? null) !== null
            || ($session['revoked_at'] ?? null) !== null
            || !in_array($session['user_status'] ?? null, [1, '1'], true)
            || (!is_string($session['user_id'] ?? null) && !is_int($session['user_id'] ?? null))
            || !preg_match('/^[1-9][0-9]*$/D', (string) $session['user_id'])
            || !is_string($session['expires_at'] ?? null)) {
            return false;
        }

        $expiresAt = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $session['expires_at'],
            new DateTimeZone('UTC')
        );
        $errors = DateTimeImmutable::getLastErrors();
        if ($expiresAt === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return false;
        }

        return $expiresAt->getTimestamp() > $now;
    }
}
