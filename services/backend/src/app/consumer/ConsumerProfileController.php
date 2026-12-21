<?php
declare(strict_types=1);

namespace app\consumer;

use think\Request;
use think\Response;

final class ConsumerProfileController
{
    private static function reply(array $data, int $status = 200): Response
    {
        return json($data, $status)->header(['Cache-Control' => 'no-store']);
    }

    private static function error(string $code, int $status): Response
    {
        return self::reply(['code' => $code, 'message' => $code], $status);
    }

    private static function profile(array $ctx): Response
    {
        $q = $ctx['db']->prepare('SELECT public_id,nickname,created_at,updated_at FROM users WHERE id=CAST(? AS UNSIGNED) AND status=1');
        $q->execute([$ctx['session']['user_id']]);
        $row = $q->fetch();
        return $row ? self::reply(['data' => $row]) : self::error('UNAUTHENTICATED', 401);
    }

    public static function show(Request $request): Response
    {
        if ($request->get(false) !== [] || trim((string) $request->getContent()) !== '') {
            return self::error('INVALID_REQUEST', 422);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) { return $ctx; }
        try { return self::profile($ctx); }
        catch (\Throwable) { return self::error('SERVICE_UNAVAILABLE', 503); }
    }

    public static function update(Request $request): Response
    {
        if ($request->get(false) !== [] || strlen((string) $request->getContent()) > 2048) {
            return self::error('INVALID_REQUEST', 422);
        }
        try { $body = json_decode((string) $request->getContent(), true, 8, JSON_THROW_ON_ERROR); }
        catch (\Throwable) { return self::error('INVALID_REQUEST', 422); }
        if (!is_array($body) || array_keys($body) !== ['nickname'] || !is_string($body['nickname'])) {
            return self::error('INVALID_REQUEST', 422);
        }
        $name = trim($body['nickname']);
        if ($name === '' || !mb_check_encoding($name, 'UTF-8') || mb_strlen($name, 'UTF-8') > 80 || preg_match('/[\p{Cc}\p{Cf}]/u', $name)) {
            return self::error('INVALID_REQUEST', 422);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) { return $ctx; }
        try {
            $q = $ctx['db']->prepare('UPDATE users SET nickname=?,updated_at=UTC_TIMESTAMP() WHERE id=CAST(? AS UNSIGNED) AND status=1');
            $q->execute([$name, $ctx['session']['user_id']]);
            return self::profile($ctx);
        } catch (\Throwable) { return self::error('SERVICE_UNAVAILABLE', 503); }
    }

    private static function number(mixed $value, int $max): ?int
    {
        if (!is_string($value) && !is_int($value)) { return null; }
        return preg_match('/^[1-9][0-9]{0,6}$/D', (string) $value) && (int) $value <= $max ? (int) $value : null;
    }

    private static function date(mixed $value): bool
    {
        return is_string($value) && preg_match('/^([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})$/D', $value, $p)
            && checkdate((int) $p[2], (int) $p[3], (int) $p[1]);
    }

    public static function favorites(Request $request): Response
    {
        $p = $request->get(false);
        if (array_diff(array_keys($p), ['page','page_size','sort','date_from','date_to']) !== [] || trim((string) $request->getContent()) !== '') {
            return self::error('INVALID_REQUEST', 422);
        }
        $page = self::number($p['page'] ?? '1', 1000000);
        $size = self::number($p['page_size'] ?? '20', 100);
        $sort = $p['sort'] ?? 'newest';
        $from = $p['date_from'] ?? null; $to = $p['date_to'] ?? null;
        if ($page === null || $size === null || !in_array($sort, ['newest','oldest'], true)
            || ($from !== null && !self::date($from)) || ($to !== null && !self::date($to))
            || ($from !== null && $to !== null && $from > $to)) {
            return self::error('INVALID_REQUEST', 422);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) { return $ctx; }
        try {
            $scope = ' FROM product_favorites WHERE user_id=CAST(? AS UNSIGNED)';
            $args = [$ctx['session']['user_id']];
            if ($from !== null) { $scope .= ' AND created_at>=?'; $args[] = $from.' 00:00:00'; }
            if ($to !== null) { $scope .= ' AND created_at<=?'; $args[] = $to.' 23:59:59'; }
            $q = $ctx['db']->prepare('SELECT COUNT(*)'.$scope); $q->execute($args); $total = (int) $q->fetchColumn();
            $dir = $sort === 'oldest' ? 'ASC' : 'DESC';
            $q = $ctx['db']->prepare('SELECT CAST(merchant_id AS CHAR) AS merchant_id,CAST(product_id AS CHAR) AS product_id,created_at'.$scope.' ORDER BY created_at '.$dir.',merchant_id '.$dir.',product_id '.$dir.' LIMIT '.$size.' OFFSET '.(($page-1)*$size));
            $q->execute($args);
            return self::reply(['data'=>['items'=>$q->fetchAll(),'page'=>$page,'page_size'=>$size,'total'=>$total]]);
        } catch (\Throwable) { return self::error('SERVICE_UNAVAILABLE', 503); }
    }

    public static function sessions(Request $request): Response
    {
        $p = $request->get(false);
        if (array_diff(array_keys($p), ['page','page_size']) !== [] || trim((string) $request->getContent()) !== '') { return self::error('INVALID_REQUEST',422); }
        $page = self::number($p['page'] ?? '1', 1000000);
        $size = self::number($p['page_size'] ?? '20', 100);
        if ($page === null || $size === null) { return self::error('INVALID_REQUEST',422); }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) { return $ctx; }
        try {
            $scope = ' FROM auth_sessions WHERE user_id=CAST(? AS UNSIGNED) AND portal="consumer" AND merchant_id IS NULL';
            $args = [$ctx['session']['user_id']];
            $q = $ctx['db']->prepare('SELECT COUNT(*)'.$scope);
            $q->execute($args); $total = (int) $q->fetchColumn();
            $q = $ctx['db']->prepare('SELECT created_at,expires_at,revoked_at,CASE WHEN revoked_at IS NOT NULL THEN "revoked" WHEN expires_at<=UTC_TIMESTAMP() THEN "expired" ELSE "active" END AS state'.$scope.' ORDER BY created_at DESC,token_hash DESC LIMIT '.$size.' OFFSET '.(($page-1)*$size));
            $q->execute($args);
            return self::reply(['data'=>['items'=>$q->fetchAll(),'page'=>$page,'page_size'=>$size,'total'=>$total]]);
        } catch (\Throwable) { return self::error('SERVICE_UNAVAILABLE',503); }
    }

    public static function securityEvents(Request $request): Response
    {
        $p=$request->get(false);
        if (array_diff(array_keys($p),['page','page_size','date_from','date_to','sort'])!==[] || trim((string)$request->getContent())!=='') return self::error('INVALID_REQUEST',422);
        $page=self::number($p['page']??'1',1000000);
        $size=self::number($p['page_size']??'20',100);
        $from=$p['date_from']??null; $to=$p['date_to']??null; $sort=$p['sort']??'newest';
        if ($page===null || $size===null || !in_array($sort,['newest','oldest'],true) || ($from!==null&&!self::date($from)) || ($to!==null&&!self::date($to)) || ($from!==null&&$to!==null&&$from>$to)) return self::error('INVALID_REQUEST',422);
        $ctx=ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) return $ctx;
        $db=$ctx['db'];
        try {
            $db->beginTransaction();
            $scope=' FROM account_security_events WHERE user_id=CAST(? AS UNSIGNED)';
            $args=[$ctx['session']['user_id']];
            if ($from!==null) {$scope.=' AND created_at>=?';$args[]=$from.' 00:00:00';}
            if ($to!==null) {$scope.=' AND created_at<=?';$args[]=$to.' 23:59:59';}
            $q=$db->prepare('SELECT COUNT(*)'.$scope);$q->execute($args);$total=(string)$q->fetchColumn();
            $dir=$sort==='oldest'?'ASC':'DESC';
            $q=$db->prepare('SELECT event_kind,outcome,channel,created_at'.$scope.' ORDER BY created_at '.$dir.',id '.$dir.' LIMIT '.$size.' OFFSET '.(($page-1)*$size));
            $q->execute($args);$items=$q->fetchAll(\PDO::FETCH_ASSOC);
            $db->commit();
            return self::reply(['data'=>['items'=>$items,'total'=>$total,'page'=>$page,'page_size'=>$size]]);
        } catch (\Throwable) {
            if ($db->inTransaction()) $db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    /** Submitted applications only; no documents, contact PII, internal review notes or role assignment. */
    public static function onboarding(Request $request): Response
    {
        $p=$request->get(false);
        if (array_diff(array_keys($p),['page','page_size','sort','date_from','date_to'])!==[] || trim((string)$request->getContent())!=='') return self::error('INVALID_REQUEST',422);
        $page=self::number($p['page']??'1',1000000);
        $size=self::number($p['page_size']??'20',100);
        $sort=$p['sort']??'newest';$from=$p['date_from']??null;$to=$p['date_to']??null;
        if ($page===null||$size===null||!in_array($sort,['newest','oldest'],true)||($from!==null&&!self::date($from))||($to!==null&&!self::date($to))||($from!==null&&$to!==null&&$from>$to)) return self::error('INVALID_REQUEST',422);
        $ctx=ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) return $ctx;
        $db=$ctx['db'];
        try {
            $db->beginTransaction();
            $scope=' FROM merchant_onboarding_requests WHERE applicant_user_id=CAST(? AS UNSIGNED) AND submitted_at IS NOT NULL AND review_status<>?';
            $args=[$ctx['session']['user_id'],'draft'];
            if ($from!==null) {$scope.=' AND submitted_at>=?';$args[]=$from.' 00:00:00';}
            if ($to!==null) {$scope.=' AND submitted_at<=?';$args[]=$to.' 23:59:59';}
            $q=$db->prepare('SELECT COUNT(*)'.$scope);$q->execute($args);$total=(string)$q->fetchColumn();
            $dir=$sort==='oldest'?'ASC':'DESC';
            $q=$db->prepare('SELECT CAST(id AS CHAR) AS id,legal_name,merchant_kind,review_status,submitted_at,reviewed_at'.$scope.' ORDER BY submitted_at '.$dir.',id '.$dir.' LIMIT '.$size.' OFFSET '.(($page-1)*$size));
            $q->execute($args);$items=$q->fetchAll(\PDO::FETCH_ASSOC);
            $db->commit();
            return self::reply(['data'=>['items'=>$items,'total'=>$total,'page'=>$page,'page_size'=>$size]]);
        } catch (\Throwable) {
            if ($db->inTransaction()) $db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    /** Recorded ordinary membership only; no eligibility or benefit computation. */
    public static function membership(Request $request): Response
    {
        $p=$request->get(false);
        if (array_diff(array_keys($p),['page','page_size','sort'])!==[] || trim((string)$request->getContent())!=='') return self::error('INVALID_REQUEST',422);
        $page=self::number($p['page']??'1',1000000);
        $size=self::number($p['page_size']??'20',100);
        $sort=$p['sort']??'newest';
        if ($page===null || $size===null || !in_array($sort,['newest','oldest'],true)) return self::error('INVALID_REQUEST',422);
        $ctx=ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) return $ctx;
        $db=$ctx['db'];
        try {
            $db->beginTransaction();
            $scope=" FROM membership_records r JOIN membership_tiers t ON t.id=r.tier_id WHERE r.user_id=CAST(? AS UNSIGNED) AND r.reviewed_at IS NOT NULL AND r.status<>'draft' AND t.status<>'draft'";
            $args=[$ctx['session']['user_id']];
            $q=$db->prepare('SELECT COUNT(*)'.$scope);$q->execute($args);$total=(int)$q->fetchColumn();
            $dir=$sort==='oldest'?'ASC':'DESC';
            $q=$db->prepare('SELECT CAST(r.id AS CHAR) AS id,t.tier_code,t.tier_name,r.status AS record_status,t.status AS tier_status,r.starts_at,r.ends_at,r.reviewed_at,r.created_at'.$scope.' ORDER BY r.created_at '.$dir.',r.id '.$dir.' LIMIT '.$size.' OFFSET '.(($page-1)*$size));
            $q->execute($args);$items=$q->fetchAll(\PDO::FETCH_ASSOC);
            $db->commit();
            return self::reply(['data'=>['items'=>$items,'total'=>$total,'page'=>$page,'page_size'=>$size]]);
        } catch (\Throwable) {
            if ($db->inTransaction()) $db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    private static function id(mixed $v): bool
    {
        return is_string($v) && preg_match('/^[1-9][0-9]{0,19}$/D', $v)
            && (strlen($v)<20 || strcmp($v,'18446744073709551615')<=0);
    }

    /** Create only an own reference to a currently eligible public catalog product. */
    public static function addFavorite(Request $request): Response
    {
        if (getenv('CONSUMER_FAVORITES_WRITE_ENABLED') !== '1' || getenv('CONSUMER_CATALOG_ENABLED') !== '1') {
            return self::error('CAPABILITY_DISABLED',503);
        }
        $product=$request->route('product_id');
        if ($request->get(false)!==[] || $request->getContent()!=='') return self::error('INVALID_REQUEST',422);
        if (!self::id($product)) return self::error('NOT_FOUND',404);
        $ctx=ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) return $ctx;
        $db=$ctx['db'];$actor=$ctx['session']['user_id'];
        try {
            $db->beginTransaction();
            if (!ConsumerAuthService::recheckConsumerSession($db,$request,$actor)) {
                $db->rollBack();return self::error('UNAUTHENTICATED',401);
            }
            // Resolve ownership server-side and reuse the public eligibility contract.
            $detail=\app\ConsumerCatalogRead::read($db,['id'=>$product],true);
            $eligible=false;$merchant=null;
            foreach ($detail['skus'] as $sku) {
                $offer=\app\ConsumerCatalogRead::offer($db,$sku['id'],$sku['store_id']);
                if ($offer && $offer['product_id']===$product && $offer['merchant_public_id']===$detail['merchant_public_id']) {
                    $merchant=$offer['merchant_id'];$eligible=true;break;
                }
            }
            if (!$eligible) throw new \DomainException('NOT_FOUND');
            $q=$db->prepare('INSERT INTO product_favorites(user_id,merchant_id,product_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE created_at=created_at');
            $q->execute([$actor,$merchant,$product]);
            $q=$db->prepare('SELECT CAST(merchant_id AS CHAR) AS merchant_id,CAST(product_id AS CHAR) AS product_id,created_at FROM product_favorites WHERE user_id=? AND merchant_id=? AND product_id=?');
            $q->execute([$actor,$merchant,$product]);$row=$q->fetch(\PDO::FETCH_ASSOC);
            if (!$row) throw new \RuntimeException('Missing favorite');
            $db->commit();
            return self::reply(['data'=>$row]);
        } catch (\DomainException $e) {
            if ($db->inTransaction()) $db->rollBack();
            return $e->getMessage()==='NOT_FOUND'?self::error('NOT_FOUND',404):self::error('SERVICE_UNAVAILABLE',503);
        } catch (\Throwable) {
            if ($db->inTransaction()) $db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    public static function removeFavorite(Request $request): Response
    {
        $merchant = $request->route('merchant_id'); $product = $request->route('product_id');
        if ($request->get(false) !== [] || trim((string) $request->getContent()) !== '') { return self::error('INVALID_REQUEST',422); }
        if (!self::id($merchant) || !self::id($product)) { return self::error('NOT_FOUND',404); }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) { return $ctx; }
        try {
            $q = $ctx['db']->prepare('DELETE FROM product_favorites WHERE user_id=CAST(? AS UNSIGNED) AND merchant_id=CAST(? AS UNSIGNED) AND product_id=CAST(? AS UNSIGNED)');
            $q->execute([$ctx['session']['user_id'],$merchant,$product]);
            return self::reply(['data'=>['removed'=>true]]);
        } catch (\Throwable) { return self::error('SERVICE_UNAVAILABLE',503); }
    }
}
