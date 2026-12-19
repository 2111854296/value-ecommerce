<?php
declare(strict_types=1);

namespace app\consumer;

use PDO;
use PDOException;
use RuntimeException;
use think\Request;
use think\Response;

final class ConsumerAuthService
{
    private static function response(array $data, int $status = 200): Response
    {
        return json($data, $status)->header(['Cache-Control' => 'no-store']);
    }

    private static function error(string $code, int $status): Response
    {
        return self::response(['code' => $code, 'message' => $code], $status);
    }

    private static function enabled(): bool
    {
        return getenv('CONSUMER_AUTH_ENABLED') === '1';
    }

    private static function database(): PDO
    {
        $host = getenv('VALUE_DB_HOST');
        $name = getenv('VALUE_DB_NAME');
        $user = getenv('VALUE_DB_USER');
        $password = getenv('VALUE_DB_PASSWORD');
        $port = getenv('VALUE_DB_PORT') ?: '3306';
        if (!$host || !$name || !$user || $password === false) {
            throw new RuntimeException('Consumer auth database is not configured');
        }
        $db = new PDO(
            "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
            $user,
            $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 3,
            ]
        );
        // Session expiry is stored/compared in UTC; keep CURRENT_TIMESTAMP aligned.
        $db->exec("SET time_zone = '+00:00'");
        return $db;
    }

    private static function body(Request $request, array $fields): ?array
    {
        if ($request->get(false) !== []) {
            return null;
        }
        $contentType = strtolower(trim(explode(';', (string) $request->header('content-type', ''))[0]));
        if ($contentType !== 'application/json') {
            return null;
        }
        $content = $request->getContent();
        if (strlen($content) > 8192) {
            return null;
        }
        try {
            $body = json_decode($content, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        if (!is_array($body) || array_is_list($body)) {
            return null;
        }
        $keys = array_keys($body);
        sort($keys);
        $expected = $fields;
        sort($expected);
        return $keys === $expected ? $body : null;
    }

    private static function ip(Request $request): string
    {
        $ip = $request->server('REMOTE_ADDR', 'unknown');
        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : 'unknown';
    }

    private static function accountName(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        if ($value === '' || mb_strlen($value, 'UTF-8') > 100 || preg_match('/[\x00-\x1f\x7f]/u', $value)) {
            return null;
        }
        return $value;
    }

    private static function password(mixed $value): ?string
    {
        return is_string($value) && strlen($value) >= 8 && strlen($value) <= 72 && !str_contains($value, "\0")
            ? $value
            : null;
    }

    private static function publicId(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }

    private static function failClosed(): ?Response
    {
        return self::enabled() ? null : self::error('CAPABILITY_DISABLED', 503);
    }

    public static function register(Request $request): Response
    {
        if ($disabled = self::failClosed()) {
            return $disabled;
        }
        if (!ConsumerAuthRateLimiter::allow('register:' . self::ip($request), 5, 3600)) {
            return self::error('RATE_LIMITED', 429);
        }
        $body = self::body($request, ['login', 'password']);
        $login = self::accountName($body['login'] ?? null);
        $password = self::password($body['password'] ?? null);
        if ($body === null || $login === null || $password === null) {
            return self::error('INVALID_REQUEST', 422);
        }

        try {
            $db = self::database();
            $db->beginTransaction();
            $insertUser = $db->prepare('INSERT INTO users (public_id) VALUES (?)');
            $insertUser->execute([self::publicId()]);
            $userId = $db->lastInsertId();
            $insertCredential = $db->prepare('INSERT INTO auth_credentials (user_id, login_name, password_hash) VALUES (?, ?, ?)');
            $insertCredential->execute([$userId, $login, password_hash($password, PASSWORD_DEFAULT)]);
            $db->commit();
            return self::response(['data' => ['registered' => true]], 201);
        } catch (PDOException $e) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            if ($e->getCode() === '23000') {
                return self::error('ACCOUNT_UNAVAILABLE', 409);
            }
            return self::error('SERVICE_UNAVAILABLE', 503);
        } catch (\Throwable) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    public static function login(Request $request): Response
    {
        if ($disabled = self::failClosed()) {
            return $disabled;
        }
        $ip = self::ip($request);
        if (!ConsumerAuthRateLimiter::allow('login-ip:' . $ip, 10, 300)) {
            return self::error('RATE_LIMITED', 429);
        }
        $body = self::body($request, ['login', 'password']);
        $login = self::accountName($body['login'] ?? null);
        $password = $body['password'] ?? null;
        if ($body === null || $login === null || !is_string($password) || strlen($password) < 1 || strlen($password) > 72 || str_contains($password, "\0")) {
            return self::error('INVALID_REQUEST', 422);
        }

        try {
            $db = self::database();
            $db->beginTransaction();
            $query = $db->prepare('SELECT c.user_id, c.password_hash, c.failed_attempts, c.locked_until, u.status FROM auth_credentials c JOIN users u ON u.id=c.user_id WHERE c.login_name=? FOR UPDATE');
            $query->execute([$login]);
            $row = $query->fetch();
            $hash = $row['password_hash'] ?? '$2y$12$0P5U6/7BB.VjkB.ZZCO1b.0iB8Vp6ph5IKCkZc0RSX3NNDR/ApY.q';
            $verified = password_verify($password, $hash);
            $locked = $row && $row['locked_until'] !== null && strtotime($row['locked_until'] . ' UTC') > time();
            if (!$row || !$verified || (int) $row['status'] !== 1 || $locked) {
                if ($row && !$locked) {
                    $attempts = $row['locked_until'] !== null ? 1 : min(5, (int) $row['failed_attempts'] + 1);
                    $update = $db->prepare('UPDATE auth_credentials SET failed_attempts=?,locked_until=? WHERE user_id=?');
                    $update->execute([$attempts, $attempts >= 5 ? gmdate('Y-m-d H:i:s', time() + 900) : null, $row['user_id']]);
                }
                $db->commit();
                return self::error('INVALID_CREDENTIALS', 401);
            }

            $token = bin2hex(random_bytes(32));
            $db->prepare('UPDATE auth_credentials SET failed_attempts=0,locked_until=NULL WHERE user_id=?')->execute([$row['user_id']]);
            $db->prepare('INSERT INTO auth_sessions (token_hash,user_id,portal,merchant_id,expires_at) VALUES (?,?,"consumer",NULL,?)')
                ->execute([hash('sha256', $token), $row['user_id'], gmdate('Y-m-d H:i:s', time() + 28800)]);
            $db->commit();
            return self::response(['data' => [
                'access_token' => $token,
                'token_type' => 'Bearer',
                'expires_in' => 28800,
            ]]);
        } catch (\Throwable) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    private static function token(Request $request): ?string
    {
        $header = $request->header('authorization', '');
        return is_string($header) && preg_match('/^Bearer ([a-f0-9]{64})$/D', $header, $matches)
            ? $matches[1]
            : null;
    }

    private static function session(PDO $db, Request $request, bool $lock = false): ?array
    {
        $token = self::token($request);
        if ($token === null) {
            return null;
        }
        $sql = 'SELECT CAST(s.user_id AS CHAR) AS user_id,s.portal,s.merchant_id,s.revoked_at,s.expires_at,u.status AS user_status,u.public_id FROM auth_sessions s JOIN users u ON u.id=s.user_id WHERE s.token_hash=? AND s.portal="consumer" AND s.merchant_id IS NULL AND s.revoked_at IS NULL AND s.expires_at>UTC_TIMESTAMP() AND u.status=1' . ($lock ? ' FOR UPDATE' : '');
        $query = $db->prepare($sql);
        $query->execute([hash('sha256', $token)]);
        $row = $query->fetch();
        return $row && ConsumerSessionPolicy::accepts($row, time()) ? $row : null;
    }

    public static function me(Request $request): Response
    {
        if ($disabled = self::failClosed()) {
            return $disabled;
        }
        if ($request->get(false) !== []) {
            return self::error('INVALID_REQUEST', 422);
        }
        try {
            $session = self::session(self::database(), $request);
            if ($session === null) {
                return self::error('UNAUTHENTICATED', 401);
            }
            return self::response(['data' => [
                'public_id' => $session['public_id'],
                'portal' => 'consumer',
            ]]);
        } catch (\Throwable) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    public static function consumerContext(Request $request): array|Response
    {
        if ($disabled = self::failClosed()) {
            return $disabled;
        }
        try {
            $db = self::database();
            $session = self::session($db, $request);
            if ($session === null) {
                return self::error('UNAUTHENTICATED', 401);
            }
            return ['db' => $db, 'session' => $session];
        } catch (\Throwable) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    /** Trusted checkout callback; binds authenticated identity to the same PDO transaction. */
    public static function checkoutAuthenticator(Request $request, string $actor): callable
    {
        if (!self::enabled() || !preg_match('/^[1-9][0-9]*$/D', $actor)) {
            throw new \DomainException('CHECKOUT_DISABLED');
        }
        return static function (PDO $db) use ($request, $actor): ?string {
            return self::enabled() && self::recheckConsumerSession($db, $request, $actor) ? $actor : null;
        };
    }

    public static function recheckConsumerSession(PDO $db, Request $request, string $actor): bool
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('Transaction required');
        }
        $session = self::session($db, $request, true);
        return $session !== null && $session['user_id'] === $actor;
    }

    /** Revoke only other active consumer sessions of the authenticated account. */
    public static function revokeOtherSessions(Request $request): Response
    {
        if ($disabled=self::failClosed()) return $disabled;
        if ($request->get(false)!==[] || $request->getContent()!=='') return self::error('INVALID_REQUEST',422);
        try {
            $db=self::database();$db->beginTransaction();
            $initial=self::session($db,$request);
            if ($initial===null) {$db->rollBack();return self::error('UNAUTHENTICATED',401);}
            // Serialize account-wide revocation before locking the current session.
            $lock=$db->prepare('SELECT id FROM users WHERE id=CAST(? AS UNSIGNED) AND status=1 FOR UPDATE');
            $lock->execute([$initial['user_id']]);
            if (!$lock->fetchColumn() || ($session=self::session($db,$request,true))===null) {
                $db->rollBack();return self::error('UNAUTHENTICATED',401);
            }
            $hash=hash('sha256',(string)self::token($request));
            $update=$db->prepare('UPDATE auth_sessions SET revoked_at=UTC_TIMESTAMP()
                WHERE user_id=CAST(? AS UNSIGNED) AND portal="consumer" AND merchant_id IS NULL
                AND token_hash<>? AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP()');
            $update->execute([$session['user_id'],$hash]);
            $count=$update->rowCount();$db->commit();
            return self::response(['data'=>['revoked_count'=>$count]]);
        } catch (\Throwable) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    public static function logout(Request $request): Response
    {
        if ($disabled = self::failClosed()) {
            return $disabled;
        }
        if ($request->get(false) !== [] || $request->getContent() !== '') {
            return self::error('INVALID_REQUEST', 422);
        }
        try {
            $db = self::database();
            $db->beginTransaction();
            $session = self::session($db, $request, true);
            if ($session === null) {
                $db->rollBack();
                return self::error('UNAUTHENTICATED', 401);
            }
            $token = self::token($request);
            $update = $db->prepare('UPDATE auth_sessions SET revoked_at=UTC_TIMESTAMP() WHERE token_hash=? AND portal="consumer" AND revoked_at IS NULL');
            $update->execute([hash('sha256', (string) $token)]);
            $db->commit();
            return self::response(['data' => ['logged_out' => true]]);
        } catch (\Throwable) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }
}
