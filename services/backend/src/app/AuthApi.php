<?php
declare(strict_types=1);

namespace app;

use PDO;
use PDOException;
use think\Request;
use think\Response;

final class AuthApi
{
    private static function db(): PDO
    {
        $host = getenv('VALUE_DB_HOST');
        $name = getenv('VALUE_DB_NAME');
        $user = getenv('VALUE_DB_USER');
        $pass = getenv('VALUE_DB_PASSWORD');
        $port = getenv('VALUE_DB_PORT') ?: '3306';
        if (!$host || !$name || !$user || $pass === false || $pass === '') {
            throw new \RuntimeException('Database unavailable');
        }
        $pdo = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 3,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
        return $pdo;
    }

    private static function query(PDO $db, string $sql, array $args = []): \PDOStatement
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($args);
        return $stmt;
    }

    private static function error(string $code, int $status): Response
    {
        return json(['code' => $code, 'message' => $code], $status)->header(['Cache-Control' => 'no-store']);
    }

    private static function ok(array $data): Response
    {
        return json(['data' => $data])->header(['Cache-Control' => 'no-store']);
    }

    // Default deny; current role assignments are loaded for every request.
    private const GRANTS = [
        'platform-admin' => ['admin-users','admin-merchants','admin-orders'],
        'merchant-owner' => ['merchant-stores','merchant-products','merchant-orders'],
        'merchant-staff' => ['merchant-stores','merchant-products'],
    ];
    private static function permissions(PDO $db, int $user, string $portal, ?int $merchant): array
    {
        if ($portal === 'admin' && $merchant === null) {
            $roles = self::query($db, "SELECT r.code FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND r.scope='platform' AND r.code='platform-admin'", [$user])->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($portal === 'merchant' && $merchant !== null) {
            $roles = self::query($db, "SELECT r.code FROM merchant_members mm JOIN roles r ON r.id=mm.role_id JOIN merchants m ON m.id=mm.merchant_id WHERE mm.user_id=? AND mm.merchant_id=? AND m.status=1 AND r.scope='merchant' AND r.code IN ('merchant-owner','merchant-staff')", [$user,$merchant])->fetchAll(PDO::FETCH_COLUMN);
        } else return [];
        $grants=[];
        foreach ($roles as $role) $grants=array_merge($grants,self::GRANTS[$role]??[]);
        $grants=array_values(array_unique($grants));
        sort($grants);
        return $grants;
    }
    private static function permitted(PDO $db, int $user, string $portal, ?int $merchant): bool
    {
        return self::permissions($db,$user,$portal,$merchant)!==[];
    }

    public static function login(Request $request): Response
    {
        $body = json_decode($request->getContent(), true);
        if (!is_array($body) || !is_string($body['login'] ?? null) || !is_string($body['password'] ?? null) || !is_string($body['portal'] ?? null)) {
            return self::error('INVALID_REQUEST',422);
        }
        $login = trim($body['login']); $password = $body['password']; $portal = $body['portal'];
        $merchantPublic = $body['merchant'] ?? null;
        if ($login === '' || strlen($login)>100 || strlen($password)<1 || strlen($password)>72 || str_contains($password,"\0") || !in_array($portal,['admin','merchant'],true) ||
            ($portal==='merchant' && (!is_string($merchantPublic) || strlen($merchantPublic)>36 || $merchantPublic==='')) ||
            ($portal==='admin' && $merchantPublic!==null)) {
            return self::error('INVALID_REQUEST',422);
        }
        try {
            $db = self::db();
            $db->beginTransaction();
            $row = self::query($db, 'SELECT c.*,u.status FROM auth_credentials c JOIN users u ON u.id=c.user_id WHERE c.login_name=? FOR UPDATE', [$login])->fetch();
            // Dummy hash is only for a missing account timing check; never authenticates.
            $hash = $row['password_hash'] ?? '$2y$12$0P5U6/7BB.VjkB.ZZCO1b.0iB8Vp6ph5IKCkZc0RSX3NNDR/ApY.q';
            $verified = password_verify($password,$hash);
            $locked = $row && $row['locked_until'] !== null && strtotime($row['locked_until'].' UTC') > time();
            if (!$row || !$verified || (int)$row['status']!==1 || $locked) {
                if ($row && !$locked) {
                    $attempts = $row['locked_until'] !== null ? 1 : min(5,(int)$row['failed_attempts']+1);
                    self::query($db,'UPDATE auth_credentials SET failed_attempts=?,locked_until=? WHERE user_id=?',[$attempts,$attempts>=5?gmdate('Y-m-d H:i:s',time()+900):null,$row['user_id']]);
                }
                $db->commit();
                return self::error('INVALID_CREDENTIALS',401);
            }
            $merchant = null;
            if ($portal==='merchant') {
                $value = self::query($db,'SELECT id FROM merchants WHERE public_id=? AND status=1',[$merchantPublic])->fetchColumn();
                if ($value === false) { $db->commit(); return self::error('FORBIDDEN',403); }
                $merchant=(int)$value;
            }
            if (!self::permitted($db,(int)$row['user_id'],$portal,$merchant)) {
                $db->commit(); return self::error('FORBIDDEN',403);
            }
            $token = bin2hex(random_bytes(32));
            self::query($db,'UPDATE auth_credentials SET failed_attempts=0,locked_until=NULL WHERE user_id=?',[$row['user_id']]);
            self::query($db,'INSERT INTO auth_sessions(token_hash,user_id,portal,merchant_id,expires_at) VALUES (?,?,?,?,?)',[hash('sha256',$token),$row['user_id'],$portal,$merchant,gmdate('Y-m-d H:i:s',time()+28800)]);
            $db->commit();
            return self::ok(['access_token'=>$token,'token_type'=>'Bearer','expires_in'=>28800,'portal'=>$portal]);
        } catch (PDOException|\RuntimeException $e) {
            if (isset($db) && $db->inTransaction()) { $db->rollBack(); }
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    private static function session(PDO $db, Request $request): ?array
    {
        $header = $request->header('authorization','');
        if (!is_string($header) || !preg_match('/^Bearer ([a-f0-9]{64})$/D',$header,$m)) return null;
        $row = self::query($db,'SELECT s.token_hash,s.user_id,s.portal,s.merchant_id,u.public_id FROM auth_sessions s JOIN users u ON u.id=s.user_id WHERE s.token_hash=? AND s.revoked_at IS NULL AND s.expires_at>UTC_TIMESTAMP() AND u.status=1',[hash('sha256',$m[1])])->fetch();
        return $row ?: null;
    }

    public static function read(Request $request, string $kind): Response
    {
        try {
            $db=self::db(); $s=self::session($db,$request);
            if (!$s) return self::error('UNAUTHENTICATED',401);
            $merchant=$s['merchant_id']===null?null:(int)$s['merchant_id'];
            $permissions=self::permissions($db,(int)$s['user_id'],$s['portal'],$merchant);
            if ($permissions===[]) return self::error('FORBIDDEN',403);
            if ($kind==='me') return self::ok(['user'=>$s['public_id'],'portal'=>$s['portal'],'permissions'=>$permissions]);
            if (!in_array($kind,$permissions,true)) return self::error('FORBIDDEN',403);
            // No client-supplied tenant or role may override the session.
            if ($request->get('merchant_id')!==null || $request->get('role')!==null) return self::error('INVALID_REQUEST',422);
            $rows = match($kind) {
                'admin-users'=>self::query($db,'SELECT public_id,status,created_at FROM users ORDER BY id LIMIT 100')->fetchAll(),
                'admin-merchants'=>self::query($db,'SELECT public_id,name,status FROM merchants ORDER BY id LIMIT 100')->fetchAll(),
                'merchant-stores'=>self::query($db,'SELECT id,name,status FROM stores WHERE merchant_id=? ORDER BY id LIMIT 100',[$merchant])->fetchAll(),
                'merchant-products'=>self::query($db,'SELECT id,name,status FROM products WHERE merchant_id=? ORDER BY id LIMIT 100',[$merchant])->fetchAll(),
                'admin-orders'=>self::query($db,'SELECT o.public_id,m.name AS merchant_name,o.status,o.total_amount,o.created_at FROM orders o JOIN merchants m ON m.id=o.merchant_id ORDER BY o.id LIMIT 100')->fetchAll(),
                'merchant-orders'=>self::query($db,'SELECT public_id,status,total_amount,created_at FROM orders WHERE merchant_id=? ORDER BY id LIMIT 100',[$merchant])->fetchAll(),
                default=>null,
            };
            if ($rows===null) return self::error('NOT_FOUND',404);
            return self::ok(['items'=>$rows,'limit'=>100]);
        } catch (PDOException|\RuntimeException $e) { return self::error('SERVICE_UNAVAILABLE',503); }
    }

    public static function logout(Request $request): Response
    {
        try {
            $db=self::db(); $s=self::session($db,$request);
            if (!$s) return self::error('UNAUTHENTICATED',401);
            self::query($db,'UPDATE auth_sessions SET revoked_at=UTC_TIMESTAMP() WHERE token_hash=?',[$s['token_hash']]);
            return self::ok(['revoked'=>true]);
        } catch (PDOException|\RuntimeException $e) { return self::error('SERVICE_UNAVAILABLE',503); }
    }
}
