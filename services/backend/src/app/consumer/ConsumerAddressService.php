<?php
declare(strict_types=1);

namespace app\consumer;

use PDO;
use think\Request;
use think\Response;

final class ConsumerAddressService
{
    private const ADDRESS_FIELDS = [
        'recipient_name',
        'recipient_phone',
        'country_code',
        'province_name',
        'city_name',
        'district_name',
        'street_address',
        'postal_code',
        'address_label',
    ];

    private static function response(array $data, int $status = 200): Response
    {
        return json($data, $status)->header(['Cache-Control' => 'no-store']);
    }

    private static function error(string $code, int $status): Response
    {
        return self::response(['code' => $code, 'message' => $code], $status);
    }

    private static function context(Request $request): array|Response
    {
        if ($request->get(false) !== []) {
            return self::error('INVALID_REQUEST', 422);
        }
        return ConsumerAuthService::consumerContext($request);
    }

    private static function id(mixed $value): ?string
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]{0,19}$/D', (string) $value)) {
            return null;
        }
        $value = (string) $value;
        if (strlen($value) === 20 && strcmp($value, '18446744073709551615') > 0) {
            return null;
        }
        return $value;
    }

    private static function body(Request $request, array $allowed, bool $partial = false): ?array
    {
        if ($request->get(false) !== []
            || strtolower(trim(explode(';', (string) $request->header('content-type', ''))[0])) !== 'application/json') {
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
        if ($partial && $body === []) {
            return null;
        }
        foreach (array_keys($body) as $key) {
            if (!in_array($key, $allowed, true)) {
                return null;
            }
        }
        if (!$partial) {
            foreach (['recipient_name', 'recipient_phone', 'province_name', 'city_name', 'district_name', 'street_address'] as $required) {
                if (!array_key_exists($required, $body)) {
                    return null;
                }
            }
        }
        return $body;
    }

    private static function text(mixed $value, int $max, bool $required = false): ?string
    {
        if ($value === null && !$required) {
            return null;
        }
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        if (($required && $value === '')
            || mb_strlen($value, 'UTF-8') > $max
            || preg_match('/[\x00-\x1f\x7f]/u', $value)) {
            return null;
        }
        return $value;
    }

    private static function normalized(array $body): ?array
    {
        $values = [];
        foreach ([
            'recipient_name' => [100, true],
            'recipient_phone' => [32, true],
            'province_name' => [100, true],
            'city_name' => [100, true],
            'district_name' => [100, true],
            'street_address' => [500, true],
            'postal_code' => [20, false],
            'address_label' => [32, false],
        ] as $field => [$max, $required]) {
            if (array_key_exists($field, $body)) {
                $value = self::text($body[$field], $max, $required);
                if ($value === null && $body[$field] !== null) {
                    return null;
                }
                if ($required && $value === null) {
                    return null;
                }
                $values[$field] = $value;
            }
        }
        if (array_key_exists('recipient_phone', $values)
            && !preg_match('/^[+0-9() -]{7,32}$/D', $values['recipient_phone'])) {
            return null;
        }
        if (array_key_exists('country_code', $body)) {
            $country = self::text($body['country_code'], 2, false);
            if ($country !== null && !preg_match('/^[A-Za-z]{2}$/D', $country)) {
                return null;
            }
            $values['country_code'] = $country === null ? null : strtoupper($country);
        }
        return $values;
    }

    private static function record(PDO $db, string $userId, string $addressId): ?array
    {
        $query = $db->prepare(
            'SELECT CAST(a.id AS CHAR) AS id,a.recipient_name,a.recipient_phone,a.country_code,a.province_name,a.city_name,a.district_name,a.street_address,a.postal_code,a.address_label,CASE WHEN d.address_id IS NULL THEN 0 ELSE 1 END AS is_default FROM user_addresses a LEFT JOIN user_address_defaults d ON d.user_id=a.user_id AND d.address_id=a.id WHERE a.user_id=? AND a.id=CAST(? AS UNSIGNED) AND a.archived_at IS NULL'
        );
        $query->execute([$userId, $addressId]);
        $row = $query->fetch();
        if (!$row) {
            return null;
        }
        $row['is_default'] = (bool) $row['is_default'];
        return $row;
    }

    private static function lockOwner(PDO $db, string $userId): bool
    {
        $query = $db->prepare('SELECT id FROM users WHERE id=CAST(? AS UNSIGNED) AND status=1 FOR UPDATE');
        $query->execute([$userId]);
        return $query->fetchColumn() !== false;
    }

    private static function selectDefault(PDO $db, string $userId, string $addressId): void
    {
        $db->prepare('DELETE FROM user_address_defaults WHERE user_id=CAST(? AS UNSIGNED)')->execute([$userId]);
        $db->prepare('INSERT INTO user_address_defaults (user_id,address_id) VALUES (CAST(? AS UNSIGNED),CAST(? AS UNSIGNED))')
            ->execute([$userId, $addressId]);
    }

    public static function listing(Request $request): Response
    {
        $params = $request->get(false);
        if (array_diff(array_keys($params), ['page', 'page_size']) !== [] || trim((string) $request->getContent()) !== '') {
            return self::error('INVALID_REQUEST', 422);
        }
        $page = $params['page'] ?? '1';
        $size = $params['page_size'] ?? '100';
        foreach ([[$page,1000000],[$size,100]] as [$value,$maximum]) {
            if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]{0,6}$/D', (string) $value) || (int) $value > $maximum) {
                return self::error('INVALID_REQUEST', 422);
            }
        }
        $page = (int) $page;
        $size = (int) $size;
        $context = ConsumerAuthService::consumerContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        try {
            $userId = $context['session']['user_id'];
            $db = $context['db'];
            $db->beginTransaction();
            $count = $db->prepare('SELECT COUNT(*) FROM user_addresses WHERE user_id=? AND archived_at IS NULL');
            $count->execute([$userId]);
            $total = (int) $count->fetchColumn();
            $query = $db->prepare(
                'SELECT CAST(a.id AS CHAR) AS id,a.recipient_name,a.recipient_phone,a.country_code,a.province_name,a.city_name,a.district_name,a.street_address,a.postal_code,a.address_label,CASE WHEN d.address_id IS NULL THEN 0 ELSE 1 END AS is_default FROM user_addresses a LEFT JOIN user_address_defaults d ON d.user_id=a.user_id AND d.address_id=a.id WHERE a.user_id=? AND a.archived_at IS NULL ORDER BY a.id DESC LIMIT ' . $size . ' OFFSET ' . (($page - 1) * $size)
            );
            $query->execute([$userId]);
            $rows = $query->fetchAll();
            $db->commit();
            foreach ($rows as &$row) {
                $row['is_default'] = (bool) $row['is_default'];
            }
            unset($row);
            return self::response(['data' => [
                'items' => $rows,
                'truncated' => $total > ($page - 1) * $size + count($rows),
                'page' => $page,
                'page_size' => $size,
                'total' => $total,
            ]]);
        } catch (\Throwable) {
            if (isset($db) && $db->inTransaction()) { $db->rollBack(); }
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    public static function create(Request $request): Response
    {
        $context = self::context($request);
        if ($context instanceof Response) {
            return $context;
        }
        $body = self::body($request, [...self::ADDRESS_FIELDS, 'is_default']);
        $values = $body === null ? null : self::normalized($body);
        if ($values === null || (array_key_exists('is_default', $body ?? []) && !is_bool($body['is_default']))) {
            return self::error('INVALID_REQUEST', 422);
        }
        foreach (self::ADDRESS_FIELDS as $field) {
            if (!array_key_exists($field, $values)) {
                $values[$field] = null;
            }
        }
        try {
            $db = $context['db'];
            $userId = $context['session']['user_id'];
            $db->beginTransaction();
            if (!self::lockOwner($db, $userId)) {
                $db->rollBack();
                return self::error('UNAUTHENTICATED', 401);
            }
            $insert = $db->prepare('INSERT INTO user_addresses (user_id,recipient_name,recipient_phone,country_code,province_name,city_name,district_name,street_address,postal_code,address_label) VALUES (CAST(? AS UNSIGNED),?,?,?,?,?,?,?,?,?)');
            $insert->execute([$userId, $values['recipient_name'], $values['recipient_phone'], $values['country_code'], $values['province_name'], $values['city_name'], $values['district_name'], $values['street_address'], $values['postal_code'], $values['address_label']]);
            $addressId = (string) $db->lastInsertId();
            if (($body['is_default'] ?? false) === true) {
                self::selectDefault($db, $userId, $addressId);
            }
            $record = self::record($db, $userId, $addressId);
            $db->commit();
            return self::response(['data' => ['record' => $record]], 201);
        } catch (\Throwable) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    public static function update(Request $request): Response
    {
        $context = self::context($request);
        if ($context instanceof Response) {
            return $context;
        }
        $addressId = self::id($request->route('id'));
        $body = self::body($request, self::ADDRESS_FIELDS, true);
        $changes = $body === null ? null : self::normalized($body);
        if ($addressId === null || $changes === null) {
            return self::error('INVALID_REQUEST', 422);
        }
        try {
            $db = $context['db'];
            $userId = $context['session']['user_id'];
            $db->beginTransaction();
            if (!self::lockOwner($db, $userId)) {
                $db->rollBack();
                return self::error('UNAUTHENTICATED', 401);
            }
            $current = self::record($db, $userId, $addressId);
            if ($current === null) {
                $db->rollBack();
                return self::error('NOT_FOUND', 404);
            }
            $merged = [];
            foreach (self::ADDRESS_FIELDS as $field) {
                $merged[$field] = array_key_exists($field, $changes) ? $changes[$field] : $current[$field];
            }
            $normalized = self::normalized($merged);
            if ($normalized === null) {
                $db->rollBack();
                return self::error('INVALID_REQUEST', 422);
            }
            $sets = [];
            $args = [];
            foreach ($normalized as $field => $value) {
                $sets[] = $field . '=?';
                $args[] = $value;
            }
            $sets[] = 'updated_at=UTC_TIMESTAMP()';
            $args[] = $userId;
            $args[] = $addressId;
            $update = $db->prepare('UPDATE user_addresses SET ' . implode(',', $sets) . ' WHERE user_id=CAST(? AS UNSIGNED) AND id=CAST(? AS UNSIGNED) AND archived_at IS NULL');
            $update->execute($args);
            $record = self::record($db, $userId, $addressId);
            $db->commit();
            return self::response(['data' => ['record' => $record]]);
        } catch (\Throwable) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    public static function makeDefault(Request $request): Response
    {
        $context = self::context($request);
        if ($context instanceof Response) {
            return $context;
        }
        $addressId = self::id($request->route('id'));
        if ($addressId === null || $request->getContent() !== '') {
            return self::error('INVALID_REQUEST', 422);
        }
        try {
            $db = $context['db'];
            $userId = $context['session']['user_id'];
            $db->beginTransaction();
            if (!self::lockOwner($db, $userId)) {
                $db->rollBack();
                return self::error('UNAUTHENTICATED', 401);
            }
            if (self::record($db, $userId, $addressId) === null) {
                $db->rollBack();
                return self::error('NOT_FOUND', 404);
            }
            self::selectDefault($db, $userId, $addressId);
            $record = self::record($db, $userId, $addressId);
            $db->commit();
            return self::response(['data' => ['record' => $record]]);
        } catch (\Throwable) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    public static function archive(Request $request): Response
    {
        $context = self::context($request);
        if ($context instanceof Response) {
            return $context;
        }
        $addressId = self::id($request->route('id'));
        if ($addressId === null || $request->getContent() !== '') {
            return self::error('INVALID_REQUEST', 422);
        }
        try {
            $db = $context['db'];
            $userId = $context['session']['user_id'];
            $db->beginTransaction();
            if (!self::lockOwner($db, $userId)) {
                $db->rollBack();
                return self::error('UNAUTHENTICATED', 401);
            }
            if (self::record($db, $userId, $addressId) === null) {
                $db->rollBack();
                return self::error('NOT_FOUND', 404);
            }
            $db->prepare('DELETE FROM user_address_defaults WHERE user_id=CAST(? AS UNSIGNED) AND address_id=CAST(? AS UNSIGNED)')
                ->execute([$userId, $addressId]);
            $db->prepare('UPDATE user_addresses SET archived_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP() WHERE user_id=CAST(? AS UNSIGNED) AND id=CAST(? AS UNSIGNED)')
                ->execute([$userId, $addressId]);
            $db->commit();
            return self::response(['data' => ['archived' => true]]);
        } catch (\Throwable) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }
}
