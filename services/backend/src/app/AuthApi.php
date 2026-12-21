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
        'platform-admin' => ['admin-users','admin-merchants','admin-merchant-onboarding-requests','admin-stores','admin-products','admin-orders','admin-inventory','admin-contribution-accounts','admin-contribution-entries','admin-voucher-accounts','admin-voucher-intents','admin-voucher-batches','admin-providers','admin-regions','admin-teams','admin-rank-definitions','admin-rank-reviews','admin-tasks','admin-task-submissions','admin-ad-placements','admin-ad-reviews','admin-ad-view-reports','admin-video-content','admin-video-versions','admin-video-products','admin-video-reviews','admin-risk-cases','admin-risk-events','admin-refund-requests','admin-refund-events','admin-shipments','admin-shipment-events','admin-supply-suppliers','admin-supply-mappings','admin-supply-sync-drafts','admin-supply-audit-events','admin-reconciliation-drafts'],
        'merchant-owner' => ['merchant-stores','merchant-products','merchant-orders','merchant-inventory','merchant-contribution-accounts','merchant-contribution-entries','merchant-voucher-accounts','merchant-voucher-intents','merchant-concession-drafts','merchant-tip-intents','merchant-ad-content','merchant-ad-view-reports','merchant-video-content','merchant-video-versions','merchant-video-products','merchant-video-reviews','merchant-refund-requests','merchant-refund-events','merchant-shipments','merchant-shipment-events','merchant-supply-suppliers','merchant-supply-mappings','merchant-supply-sync-drafts','merchant-supply-audit-events','merchant-reconciliation-drafts','merchant-onboarding-requests'],
        'merchant-staff' => ['merchant-stores','merchant-products'],
        'provider-owner' => ['provider-overview','provider-regions','provider-teams'],
    ];
    private static function permissions(PDO $db, int $user, string $portal, ?int $merchant): array
    {
        if ($portal === 'admin' && $merchant === null) {
            $roles = self::query($db, "SELECT r.code FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=? AND r.scope='platform' AND r.code='platform-admin'", [$user])->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($portal === 'merchant' && $merchant !== null) {
            $roles = self::query($db, "SELECT r.code FROM merchant_members mm JOIN roles r ON r.id=mm.role_id JOIN merchants m ON m.id=mm.merchant_id WHERE mm.user_id=? AND mm.merchant_id=? AND m.status=1 AND r.scope='merchant' AND r.code IN ('merchant-owner','merchant-staff')", [$user,$merchant])->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($portal === 'provider' && $merchant === null) {
            $roles = self::query($db, "SELECT r.code FROM user_roles ur JOIN roles r ON r.id=ur.role_id JOIN service_providers sp ON sp.user_id=ur.user_id WHERE ur.user_id=? AND r.scope='provider' AND r.code='provider-owner' AND sp.status=1", [$user])->fetchAll(PDO::FETCH_COLUMN);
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
        if ($login === '' || strlen($login)>100 || strlen($password)<1 || strlen($password)>72 || str_contains($password,"\0") || !in_array($portal,['admin','merchant','provider'],true) ||
            ($portal==='merchant' && (!is_string($merchantPublic) || strlen($merchantPublic)>36 || $merchantPublic==='')) ||
            ($portal!=='merchant' && $merchantPublic!==null) ||
            ($portal==='provider' && (array_key_exists('provider_id',$body)||array_key_exists('role',$body)||array_key_exists('merchant_id',$body)))) {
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

    // Object keys only, not public URLs. Restrict to the approved demo namespace.
    private static function catalogImage(?string $key): ?string
    {
        return $key!==null && preg_match('/^demo-products\/[a-z0-9-]{1,80}\.jpg$/D',$key) ? $key : null;
    }

    private static function catalogV2(PDO $db, Request $request, string $kind, ?int $merchant, bool $detail): Response
    {
        if ($kind==='admin-users') {
            $id=$request->get('public_id');
            if (!$detail||!is_string($id)||!preg_match('/^[A-Za-z0-9_-]{1,36}$/D',$id)||$request->get('record_id')!==null) return self::error('INVALID_REQUEST',422);
            $row=self::query($db,'SELECT public_id,status,display_name,nickname FROM users WHERE public_id=?',[$id])->fetch();
            return $row ? self::ok(['record'=>$row]) : self::error('NOT_FOUND',404);
        }
        if (!in_array($kind,['admin-products','merchant-products'],true)) return self::error('FORBIDDEN',403);
        $sql="SELECT CAST(p.id AS CHAR) AS id,m.public_id AS merchant_public_id,m.name AS merchant_name,p.name,p.status,p.spu_code,p.subtitle,p.summary,p.product_kind,p.unit_name,p.review_status,p.cover_key,c.name AS category_name,CAST(pc.id AS CHAR) AS platform_category_id,pc.category_name AS platform_category_name,parent.category_name AS platform_parent_name,root.category_name AS platform_root_name,b.brand_name AS catalog_brand_name FROM products p JOIN merchants m ON m.id=p.merchant_id JOIN product_categories c ON c.merchant_id=p.merchant_id AND c.id=p.category_id LEFT JOIN product_catalog_links l ON l.merchant_id=p.merchant_id AND l.product_id=p.id LEFT JOIN platform_catalog_categories pc ON pc.id=l.platform_category_id LEFT JOIN platform_catalog_categories parent ON parent.id=pc.parent_id LEFT JOIN platform_catalog_categories root ON root.id=parent.parent_id LEFT JOIN catalog_brands b ON b.merchant_id=p.merchant_id AND b.id=l.brand_id WHERE 1=1";
        $args=[];
        if ($kind==='merchant-products') {
            if ($merchant===null) return self::error('FORBIDDEN',403);
            $sql.=' AND p.merchant_id=?';$args[]=$merchant;
        }
        if ($detail) {
            $id=$request->get('record_id');
            if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,19}$/D',$id)||(strlen($id)===20&&strcmp($id,'18446744073709551615')>0)||$request->get('public_id')!==null) return self::error('INVALID_REQUEST',422);
            $db->beginTransaction();
            $record=self::query($db,$sql.' AND p.id=CAST(? AS UNSIGNED)',array_merge($args,[$id]))->fetch();
            if (!$record) {$db->commit();return self::error('NOT_FOUND',404);}
            $record['cover_key']=self::catalogImage($record['cover_key']);
            $owner=self::query($db,'SELECT merchant_id FROM products WHERE id=CAST(? AS UNSIGNED)',[$id])->fetchColumn();
            $skus=self::query($db,"SELECT CAST(id AS CHAR) AS id,sku_code,CAST(price AS CHAR) AS price,spec_label,CAST(list_price AS CHAR) AS list_price,image_key,weight_grams,sale_status FROM product_skus WHERE merchant_id=? AND product_id=CAST(? AS UNSIGNED) ORDER BY id LIMIT 101",[$owner,$id])->fetchAll();
            foreach($skus as &$sku)$sku['image_key']=self::catalogImage($sku['image_key']);
            unset($sku);
            $media=self::query($db,"SELECT CAST(id AS CHAR) AS id,media_kind,object_key,alt_text,sort_order FROM product_media WHERE merchant_id=? AND product_id=CAST(? AS UNSIGNED) AND media_kind='image' ORDER BY sort_order,id LIMIT 101",[$owner,$id])->fetchAll();
            $truncated=count($media)>100||count($skus)>100;
            $media=array_values(array_filter(array_slice($media,0,100),fn($r)=>self::catalogImage($r['object_key'])!==null));
            $db->commit();
            return self::ok(['record'=>$record,'skus'=>array_slice($skus,0,100),'media'=>$media,'truncated'=>$truncated]);
        }
        $p=$request->get('page','1');$n=$request->get('page_size','100');
        if ((!is_string($p)&&!is_int($p))||(!is_string($n)&&!is_int($n))||!preg_match('/^[1-9][0-9]{0,4}$/D',(string)$p)||!preg_match('/^[1-9][0-9]{0,2}$/D',(string)$n)||(int)$p>10000||(int)$n>100) return self::error('INVALID_REQUEST',422);
        $page=(int)$p;$size=(int)$n;$offset=($page-1)*$size;
        $db->beginTransaction();
        $total=(int)self::query($db,'SELECT COUNT(*) FROM ('.$sql.') AS scoped_catalog',$args)->fetchColumn();
        $rows=self::query($db,$sql.' ORDER BY p.id LIMIT '.$size.' OFFSET '.$offset,$args)->fetchAll();
        foreach($rows as &$r)$r['cover_key']=self::catalogImage($r['cover_key']);
        unset($r);
        $db->commit();
        return self::ok(['items'=>$rows,'limit'=>$size,'page'=>$page,'page_size'=>$size,'total'=>$total]);
    }

    public static function read(Request $request, string $kind, bool $detail=false, bool $v2Catalog=false, bool $expandedUser=false, bool $userBusiness=false, bool $expandedCatalog=false, bool $membershipTiers=false): Response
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
            if ($s['portal']==='provider' && ($request->get('provider_id')!==null || $request->get('region_id')!==null || $request->get('team_id')!==null)) return self::error('INVALID_REQUEST',422);
            if ($expandedUser || $userBusiness || $membershipTiers) {
                if ($kind!=='admin-users'||$s['portal']!=='admin'||$merchant!==null) return self::error('FORBIDDEN',403);
                $db->beginTransaction();
                try {
                    $data=$membershipTiers?AdminUserRead::tiers($db,$request->get()):($userBusiness?AdminUserBusinessRead::read($db,$request->get()):AdminUserRead::read($db,$request->get(),$detail));
                    $db->commit();return self::ok($data);
                } catch (\InvalidArgumentException $e) {
                    $db->rollBack();return self::error('INVALID_REQUEST',422);
                } catch (\DomainException $e) {
                    $db->rollBack();return self::error('NOT_FOUND',404);
                }
            }
            if ($expandedCatalog) {
                if ($kind!=='admin-products'||$s['portal']!=='admin'||$merchant!==null) return self::error('FORBIDDEN',403);
                $db->beginTransaction();
                try {
                    $data=$detail?AdminCatalogRead::detail($db,$request->get()):AdminCatalogRead::read($db,$request->get());
                    $db->commit();return self::ok($data);
                } catch (\InvalidArgumentException $e) {
                    $db->rollBack();return self::error('INVALID_REQUEST',422);
                } catch (\DomainException $e) {
                    $db->rollBack();return self::error('NOT_FOUND',404);
                }
            }
            if ($v2Catalog) return self::catalogV2($db,$request,$kind,$merchant,$detail);
            if ($kind==='provider-overview') {
                $row=self::query($db,"SELECT CAST((SELECT COUNT(*) FROM provider_regions pr WHERE pr.provider_id=sp.id) AS CHAR) AS region_count,CAST((SELECT COUNT(*) FROM teams t WHERE t.provider_id=sp.id) AS CHAR) AS team_count,CAST((SELECT COUNT(*) FROM team_members tm WHERE tm.provider_id=sp.id) AS CHAR) AS membership_count FROM service_providers sp JOIN users u ON u.id=sp.user_id AND u.status=1 JOIN user_roles ur ON ur.user_id=sp.user_id JOIN roles ro ON ro.id=ur.role_id AND ro.scope='provider' AND ro.code='provider-owner' WHERE sp.user_id=? AND sp.status=1",[(int)$s['user_id']])->fetch();
                if(!$row)return self::error('FORBIDDEN',403);
                return self::ok($row);
            }
            if ($detail && in_array($kind,['provider-regions','provider-teams'],true)) {
                $id=$request->get('record_id');
                if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,19}$/D',$id)||(strlen($id)===20&&strcmp($id,'18446744073709551615')>0))return self::error('INVALID_REQUEST',422);
                $guard=" JOIN users u ON u.id=sp.user_id AND u.status=1 JOIN user_roles ur ON ur.user_id=sp.user_id JOIN roles ro ON ro.id=ur.role_id AND ro.scope='provider' AND ro.code='provider-owner' WHERE sp.user_id=? AND sp.status=1";
                $db->beginTransaction();
                if($kind==='provider-regions'){
                    $select="SELECT CAST(r.id AS CHAR) AS id,r.code,r.name,r.level FROM provider_regions pr JOIN service_providers sp ON sp.id=pr.provider_id JOIN regions r ON r.id=pr.region_id".$guard;
                    $record=self::query($db,$select." AND r.id=CAST(? AS UNSIGNED)",[(int)$s['user_id'],$id])->fetch();
                    if(!$record){$db->commit();return self::error('NOT_FOUND',404);}
                    $children=self::query($db,$select." AND r.parent_id=CAST(? AS UNSIGNED) ORDER BY r.id LIMIT 101",[(int)$s['user_id'],$id])->fetchAll();
                }else{
                    $select="SELECT CAST(t.id AS CHAR) AS id,t.name,p.name AS parent_name,CAST((SELECT COUNT(*) FROM team_members tm WHERE tm.provider_id=t.provider_id AND tm.team_id=t.id) AS CHAR) AS membership_count FROM teams t JOIN service_providers sp ON sp.id=t.provider_id LEFT JOIN teams p ON p.provider_id=t.provider_id AND p.id=t.parent_id".$guard;
                    $record=self::query($db,$select." AND t.id=CAST(? AS UNSIGNED)",[(int)$s['user_id'],$id])->fetch();
                    if(!$record){$db->commit();return self::error('NOT_FOUND',404);}
                    $children=self::query($db,$select." AND t.parent_id=CAST(? AS UNSIGNED) ORDER BY t.id LIMIT 101",[(int)$s['user_id'],$id])->fetchAll();
                }
                $db->commit();
                return self::ok(['record'=>$record,'children'=>array_slice($children,0,100),'truncated'=>count($children)>100]);
            }
            // Legacy merchant detail is separately tenant-scoped; V2 may
            // be unavailable. Never fall through to platform or order detail.
            if ($detail && $kind==='merchant-products') {
                if ($merchant===null) return self::error('FORBIDDEN',403);
                $id=$request->get('record_id');
                if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,19}$/D',$id)||(strlen($id)===20&&strcmp($id,'18446744073709551615')>0)||$request->get('public_id')!==null) return self::error('INVALID_REQUEST',422);
                $db->beginTransaction();
                $record=self::query($db,"SELECT CAST(p.id AS CHAR) AS id,m.public_id AS merchant_public_id,m.name AS merchant_name,p.name,c.name AS category_name,p.status,CAST((SELECT COUNT(*) FROM product_skus k WHERE k.merchant_id=p.merchant_id AND k.product_id=p.id) AS CHAR) AS sku_count FROM products p JOIN merchants m ON m.id=p.merchant_id JOIN product_categories c ON c.merchant_id=p.merchant_id AND c.id=p.category_id WHERE p.merchant_id=? AND p.id=CAST(? AS UNSIGNED)",[$merchant,$id])->fetch();
                if (!$record) {$db->commit();return self::error('NOT_FOUND',404);}
                $skus=self::query($db,"SELECT CAST(id AS CHAR) AS id,sku_code,CAST(price AS CHAR) AS price FROM product_skus WHERE merchant_id=? AND product_id=CAST(? AS UNSIGNED) ORDER BY id LIMIT 101",[$merchant,$id])->fetchAll();
                $db->commit();
                return self::ok(['record'=>$record,'skus'=>array_slice($skus,0,100),'truncated'=>count($skus)>100]);
            }
            // Platform master data detail is a fixed, whitelisted projection.
            if ($detail && in_array($kind,['admin-users','admin-merchants','admin-stores','admin-products'],true)) {
                $publicKind=in_array($kind,['admin-users','admin-merchants'],true);
                $id=$request->get($publicKind?'public_id':'record_id');
                if ($publicKind) {
                    if (!is_string($id)||!preg_match('/^[A-Za-z0-9_-]{1,36}$/D',$id)||$request->get('record_id')!==null) return self::error('INVALID_REQUEST',422);
                } else {
                    if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,19}$/D',$id)||(strlen($id)===20&&strcmp($id,'18446744073709551615')>0)||$request->get('public_id')!==null) return self::error('INVALID_REQUEST',422);
                }
                $sql=match($kind){
                    'admin-users'=>"SELECT u.public_id,u.status,u.created_at,CAST((SELECT COUNT(*) FROM orders o WHERE o.buyer_id=u.id) AS CHAR) AS order_count FROM users u WHERE u.public_id=?",
                    'admin-merchants'=>"SELECT m.public_id,m.name,m.status,m.created_at,CAST((SELECT COUNT(*) FROM stores s WHERE s.merchant_id=m.id) AS CHAR) AS store_count,CAST((SELECT COUNT(*) FROM products p WHERE p.merchant_id=m.id) AS CHAR) AS product_count FROM merchants m WHERE m.public_id=?",
                    'admin-stores'=>"SELECT CAST(s.id AS CHAR) AS id,m.public_id AS merchant_public_id,m.name AS merchant_name,s.name,s.status,CAST((SELECT COUNT(*) FROM inventory i WHERE i.merchant_id=s.merchant_id AND i.store_id=s.id) AS CHAR) AS inventory_count FROM stores s JOIN merchants m ON m.id=s.merchant_id WHERE s.id=CAST(? AS UNSIGNED)",
                    'admin-products'=>"SELECT CAST(p.id AS CHAR) AS id,m.public_id AS merchant_public_id,m.name AS merchant_name,p.name,c.name AS category_name,p.status,CAST((SELECT COUNT(*) FROM product_skus k WHERE k.merchant_id=p.merchant_id AND k.product_id=p.id) AS CHAR) AS sku_count FROM products p JOIN merchants m ON m.id=p.merchant_id JOIN product_categories c ON c.merchant_id=p.merchant_id AND c.id=p.category_id WHERE p.id=CAST(? AS UNSIGNED)"
                };
                $db->beginTransaction();
                $record=self::query($db,$sql,[$id])->fetch();
                if(!$record){$db->commit();return self::error('NOT_FOUND',404);}
                $skus=[];
                if($kind==='admin-products'){
                    $skus=self::query($db,"SELECT CAST(k.id AS CHAR) AS id,k.sku_code,CAST(k.price AS CHAR) AS price FROM product_skus k JOIN products p ON p.merchant_id=k.merchant_id AND p.id=k.product_id WHERE p.id=CAST(? AS UNSIGNED) ORDER BY k.id LIMIT 101",[$id])->fetchAll();
                }
                $db->commit();
                return self::ok(['record'=>$record,'skus'=>array_slice($skus,0,100),'truncated'=>count($skus)>100]);
            }
            if ($detail && $kind==='admin-risk-cases') {
                $id=$request->get('case_id');
                if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,19}$/D',$id)||(strlen($id)===20&&strcmp($id,'18446744073709551615')>0))return self::error('INVALID_REQUEST',422);
                $db->beginTransaction();
                $case=self::query($db,"SELECT CAST(c.id AS CHAR) AS id,m.public_id AS merchant_public_id,o.public_id AS order_public_id,c.category,c.state,CAST(c.revision AS CHAR) AS revision,c.created_at FROM risk_review_cases c JOIN merchants m ON m.id=c.merchant_id JOIN orders o ON o.merchant_id=c.merchant_id AND o.id=c.order_id WHERE c.id=CAST(? AS UNSIGNED)",[$id])->fetch();
                if(!$case){$db->commit();return self::error('NOT_FOUND',404);}
                $events=self::query($db,"SELECT CAST(e.id AS CHAR) AS id,CAST(c.id AS CHAR) AS case_id,m.public_id AS merchant_public_id,o.public_id AS order_public_id,u.public_id AS actor_public_id,CAST(e.revision AS CHAR) AS revision,e.from_state,e.to_state,e.reason_code,e.created_at FROM risk_case_events e JOIN risk_review_cases c ON c.merchant_id=e.merchant_id AND c.id=e.case_id JOIN merchants m ON m.id=c.merchant_id JOIN orders o ON o.merchant_id=c.merchant_id AND o.id=c.order_id JOIN users u ON u.id=e.actor_user_id WHERE c.id=CAST(? AS UNSIGNED) ORDER BY e.revision LIMIT 101",[$id])->fetchAll();
                $db->commit();
                return self::ok(['case'=>$case,'events'=>array_slice($events,0,100),'truncated'=>count($events)>100]);
            }
            if ($detail && in_array($kind,['admin-refund-requests','merchant-refund-requests'],true)) {
                $id=$request->get('refund_id');
                if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,19}$/D',$id)||(strlen($id)===20&&strcmp($id,'18446744073709551615')>0))return self::error('INVALID_REQUEST',422);
                if ($kind==='merchant-refund-requests' && $merchant===null) return self::error('FORBIDDEN',403);
                $db->beginTransaction();
                try {
                    require_once __DIR__.'/RefundOpsRead.php';
                    $data=RefundOpsRead::detail($db,$id,$kind==='merchant-refund-requests'?$merchant:null);
                    if(!$data){$db->commit();return self::error('NOT_FOUND',404);}
                    $db->commit();
                    return self::ok($data);
                } catch (PDOException $e) {
                    if ($db->inTransaction()) $db->rollBack();
                    return self::error('SERVICE_UNAVAILABLE',503);
                }
            }
            if ($detail && in_array($kind,['admin-shipments','merchant-shipments'],true)) {
                $id=$request->get('shipment_id');
                if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,19}$/D',$id)||(strlen($id)===20&&strcmp($id,'18446744073709551615')>0))return self::error('INVALID_REQUEST',422);
                if ($kind==='merchant-shipments' && $merchant===null) return self::error('FORBIDDEN',403);
                $db->beginTransaction();
                try {
                    require_once __DIR__.'/FulfillmentOpsRead.php';
                    $data=FulfillmentOpsRead::detail($db,$id,$kind==='merchant-shipments'?$merchant:null);
                    if(!$data){$db->commit();return self::error('NOT_FOUND',404);}
                    $db->commit();
                    return self::ok($data);
                } catch (PDOException $e) {
                    if ($db->inTransaction()) $db->rollBack();
                    return self::error('SERVICE_UNAVAILABLE',503);
                }
            }
            if ($detail && $kind==='admin-providers') {
                $id=$request->get('provider_id');
                if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,19}$/D',$id)||(strlen($id)===20&&strcmp($id,'18446744073709551615')>0))return self::error('INVALID_REQUEST',422);
                $db->beginTransaction();
                try {
                    require_once __DIR__.'/ProviderOps.php';
                    $data=ProviderOps::detail($db,$id);
                    if(!$data){$db->commit();return self::error('NOT_FOUND',404);}
                    $db->commit();
                    return self::ok($data);
                } catch (PDOException $e) {
                    if ($db->inTransaction()) $db->rollBack();
                    return self::error('SERVICE_UNAVAILABLE',503);
                }
            }
            if ($detail && in_array($kind,['admin-merchant-onboarding-requests','merchant-onboarding-requests'],true)) {
                $id=$request->get('request_id');
                if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,19}$/D',$id)||(strlen($id)===20&&strcmp($id,'18446744073709551615')>0))return self::error('INVALID_REQUEST',422);
                if ($kind==='merchant-onboarding-requests' && $merchant===null) return self::error('FORBIDDEN',403);
                $db->beginTransaction();
                try {
                    require_once __DIR__.'/MerchantOnboardingOps.php';
                    if (!MerchantOnboardingOps::available($db)) {$db->commit();return self::error('SERVICE_UNAVAILABLE',503);}
                    $data=MerchantOnboardingOps::detail($db,$id,$kind==='merchant-onboarding-requests'?$merchant:null);
                    if(!$data){$db->commit();return self::error('NOT_FOUND',404);}
                    $db->commit();
                    return self::ok($data);
                } catch (PDOException $e) {
                    if ($db->inTransaction()) $db->rollBack();
                    return self::error('SERVICE_UNAVAILABLE',503);
                }
            }
            if ($detail && in_array($kind,['admin-contribution-accounts','merchant-contribution-accounts','admin-voucher-accounts','merchant-voucher-accounts','admin-reconciliation-drafts','merchant-reconciliation-drafts'],true)) {
                $idKey=str_contains($kind,'reconciliation')?'draft_id':'account_id';
                $id=$request->get($idKey);
                if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,19}$/D',$id)||(strlen($id)===20&&strcmp($id,'18446744073709551615')>0))return self::error('INVALID_REQUEST',422);
                if (str_starts_with($kind,'merchant-') && $merchant===null) return self::error('FORBIDDEN',403);
                $db->beginTransaction();
                try {
                    require_once __DIR__.'/LedgerOpsRead.php';
                    $scope=$merchant;
                    $data=match($kind){
                        'admin-contribution-accounts','merchant-contribution-accounts'=>LedgerOpsRead::contributionAccountDetail($db,$id,str_starts_with($kind,'merchant-')?$scope:null),
                        'admin-voucher-accounts','merchant-voucher-accounts'=>LedgerOpsRead::voucherAccountDetail($db,$id,str_starts_with($kind,'merchant-')?$scope:null),
                        default=>LedgerOpsRead::reconciliationDraftDetail($db,$id,str_starts_with($kind,'merchant-')?$scope:null),
                    };
                    if(!$data){$db->commit();return self::error('NOT_FOUND',404);}
                    $db->commit();
                    return self::ok($data);
                } catch (PDOException $e) {
                    if ($db->inTransaction()) $db->rollBack();
                    return self::error('SERVICE_UNAVAILABLE',503);
                }
            }
            if ($detail) {
                $public=$request->get('public_id');
                if (!is_string($public)||!preg_match('/^[A-Za-z0-9_-]{1,36}$/D',$public)) return self::error('INVALID_REQUEST',422);
                $db->beginTransaction();
                $sql='SELECT o.id,o.merchant_id,o.public_id,o.status,o.total_amount,o.created_at,m.name AS merchant_name,st.name AS store_name FROM orders o JOIN merchants m ON m.id=o.merchant_id JOIN stores st ON st.merchant_id=o.merchant_id AND st.id=o.store_id WHERE o.public_id=?';
                $args=[$public];
                if ($merchant!==null) {$sql.=' AND o.merchant_id=?';$args[]=$merchant;}
                $order=self::query($db,$sql,$args)->fetch();
                if (!$order) {$db->commit();return self::error('NOT_FOUND',404);}
                $scope=[$order['merchant_id'],$order['id']];
                $items=self::query($db,'SELECT id,sku_id,sku_name_snapshot,quantity,unit_price FROM order_items WHERE merchant_id=? AND order_id=? ORDER BY id LIMIT 101',$scope)->fetchAll();
                $events=self::query($db,'SELECT e.id,e.from_status,e.to_status,e.created_at FROM order_status_events e WHERE e.merchant_id=? AND e.order_id=? ORDER BY e.id DESC LIMIT 101',$scope)->fetchAll();
                $reservations=self::query($db,'SELECT sku_id,quantity,created_at,released_at FROM order_stock_reservations WHERE merchant_id=? AND order_id=? ORDER BY sku_id LIMIT 101',$scope)->fetchAll();
                $shipments=[];
                require_once __DIR__.'/OrderOpsRead.php';
                if (OrderOpsRead::shipmentsAvailable($db)) {
                    $shipments=OrderOpsRead::shipmentsForOrder($db,(int)$order['merchant_id'],(int)$order['id']);
                }
                $db->commit();
                unset($order['id'],$order['merchant_id']);
                return self::ok([
                    'order'=>$order,
                    'items'=>array_slice($items,0,100),
                    'events'=>array_slice($events,0,100),
                    'reservations'=>array_slice($reservations,0,100),
                    'shipments'=>$shipments,
                    'carrier_verified'=>false,
                    'truncated'=>count($items)>100||count($events)>100||count($reservations)>100||count($shipments)>100,
                ]);
            }
            $rawPage=$request->get('page','1');$rawSize=$request->get('page_size','100');
            if ((!is_string($rawPage)&&!is_int($rawPage))||(!is_string($rawSize)&&!is_int($rawSize))||
                !preg_match('/^[1-9][0-9]{0,4}$/D',(string)$rawPage)||!preg_match('/^[1-9][0-9]{0,2}$/D',(string)$rawSize)) return self::error('INVALID_REQUEST',422);
            $page=(int)$rawPage;$size=(int)$rawSize;
            if ($page>10000||$size>100) return self::error('INVALID_REQUEST',422);
            if (in_array($kind,['merchant-refund-requests','merchant-refund-events','merchant-shipments','merchant-shipment-events','merchant-onboarding-requests'],true) && $merchant===null) return self::error('FORBIDDEN',403);
            if (str_contains($kind,'refund-')) require_once __DIR__.'/RefundOpsRead.php';
            if (str_contains($kind,'shipment')) require_once __DIR__.'/FulfillmentOpsRead.php';
            if (str_contains($kind,'onboarding')) require_once __DIR__.'/MerchantOnboardingOps.php';
            $refundState=null;$shipState=null;$orderStatus=null;$ledgerOwnerType=null;$ledgerAccountId=null;$reconState=null;$onboardStatus=null;$providerStatus=null;
            if (in_array($kind,['admin-refund-requests','merchant-refund-requests'],true)) {
                $rawState=$request->get('state');
                if ($rawState!==null) {
                    if (!is_string($rawState)||!in_array($rawState,['submitted','approved','rejected','dispatch_pending','verified_refunded'],true)) return self::error('INVALID_REQUEST',422);
                    $refundState=$rawState;
                }
            }
            if (in_array($kind,['admin-shipments','merchant-shipments'],true)) {
                $rawState=$request->get('state');
                if ($rawState!==null) {
                    if (!is_string($rawState)||!in_array($rawState,['draft','shipped','delivered'],true)) return self::error('INVALID_REQUEST',422);
                    $shipState=$rawState;
                }
            }
            if (in_array($kind,['admin-orders','merchant-orders'],true)) {
                $rawStatus=$request->get('status');
                if ($rawStatus!==null) {
                    if (!is_string($rawStatus)||!in_array($rawStatus,['draft','reserved','paid','shipped','received','cancelled','expired'],true)) return self::error('INVALID_REQUEST',422);
                    $orderStatus=$rawStatus;
                }
            }
            if (in_array($kind,['admin-contribution-accounts','admin-voucher-accounts'],true)) {
                $rawOwner=$request->get('owner_type');
                if ($rawOwner!==null) {
                    if (!is_string($rawOwner)||!in_array($rawOwner,['user','merchant'],true)) return self::error('INVALID_REQUEST',422);
                    $ledgerOwnerType=$rawOwner;
                }
            }
            if (in_array($kind,['admin-contribution-entries','merchant-contribution-entries'],true)) {
                $rawAccount=$request->get('account_id');
                if ($rawAccount!==null) {
                    if (!is_string($rawAccount)||!preg_match('/^[1-9][0-9]{0,19}$/D',$rawAccount)||(strlen($rawAccount)===20&&strcmp($rawAccount,'18446744073709551615')>0)) return self::error('INVALID_REQUEST',422);
                    $ledgerAccountId=$rawAccount;
                }
            }
            if (in_array($kind,['admin-reconciliation-drafts','merchant-reconciliation-drafts'],true)) {
                $rawState=$request->get('state');
                if ($rawState!==null) {
                    if (!is_string($rawState)||$rawState!=='draft') return self::error('INVALID_REQUEST',422);
                    $reconState=$rawState;
                }
            }
            if (in_array($kind,['admin-merchant-onboarding-requests','merchant-onboarding-requests'],true)) {
                if (!MerchantOnboardingOps::available($db)) return self::error('SERVICE_UNAVAILABLE',503);
                $rawState=$request->get('review_status');
                if ($rawState!==null) {
                    if (!is_string($rawState)||!in_array($rawState,['draft','submitted','approved','rejected'],true)) return self::error('INVALID_REQUEST',422);
                    $onboardStatus=$rawState;
                }
            }
            if ($kind==='admin-providers') {
                require_once __DIR__.'/ProviderOps.php';
                $rawStatus=$request->get('status');
                if ($rawStatus!==null) {
                    if (!is_string($rawStatus)||!in_array($rawStatus,['0','1'],true)) return self::error('INVALID_REQUEST',422);
                    $providerStatus=(int)$rawStatus;
                }
            }
            if (str_contains($kind,'contribution-')||str_contains($kind,'voucher-accounts')||str_contains($kind,'reconciliation-')) require_once __DIR__.'/LedgerOpsRead.php';
            $adminOrdersSql='SELECT o.public_id,m.name AS merchant_name,o.status,o.total_amount,o.created_at FROM orders o JOIN merchants m ON m.id=o.merchant_id';
            $adminOrdersArgs=[];
            if ($orderStatus!==null) {$adminOrdersSql.=' WHERE o.status=?';$adminOrdersArgs[]=$orderStatus;}
            $adminOrdersSql.=' ORDER BY o.id';
            $merchantOrdersSql='SELECT public_id,status,total_amount,created_at FROM orders WHERE merchant_id=?';
            $merchantOrdersArgs=[$merchant];
            if ($orderStatus!==null) {$merchantOrdersSql.=' AND status=?';$merchantOrdersArgs[]=$orderStatus;}
            $merchantOrdersSql.=' ORDER BY id';
            $query=match($kind) {
                'admin-supply-suppliers'=>["SELECT CAST(s.id AS CHAR) AS id,m.public_id AS merchant_public_id,s.name AS supplier_name,s.state,s.created_at FROM supply_suppliers s JOIN merchants m ON m.id=s.merchant_id ORDER BY s.id",[]],
                'admin-supply-mappings'=>["SELECT CAST(x.id AS CHAR) AS id,m.public_id AS merchant_public_id,s.name AS supplier_name,s.state AS supplier_state,x.external_sku_key,k.sku_code,p.name AS product_name,x.created_at FROM supply_sku_mappings x JOIN supply_suppliers s ON s.merchant_id=x.merchant_id AND s.id=x.supplier_id JOIN merchants m ON m.id=x.merchant_id JOIN product_skus k ON k.merchant_id=x.merchant_id AND k.id=x.sku_id JOIN products p ON p.merchant_id=k.merchant_id AND p.id=k.product_id ORDER BY x.id",[]],
                'admin-supply-sync-drafts'=>["SELECT CAST(x.id AS CHAR) AS id,m.public_id AS merchant_public_id,s.name AS supplier_name,s.state AS supplier_state,x.state,x.created_at FROM supply_sync_drafts x JOIN supply_suppliers s ON s.merchant_id=x.merchant_id AND s.id=x.supplier_id JOIN merchants m ON m.id=x.merchant_id ORDER BY x.id",[]],
                'admin-supply-audit-events'=>["SELECT CAST(x.id AS CHAR) AS id,m.public_id AS merchant_public_id,s.name AS supplier_name,x.operation,x.created_at FROM supply_audit_events x JOIN supply_suppliers s ON s.merchant_id=x.merchant_id AND s.id=x.supplier_id JOIN merchants m ON m.id=x.merchant_id ORDER BY x.id",[]],
                'merchant-supply-suppliers'=>["SELECT CAST(s.id AS CHAR) AS id,m.public_id AS merchant_public_id,s.name AS supplier_name,s.state,s.created_at FROM supply_suppliers s JOIN merchants m ON m.id=s.merchant_id WHERE s.merchant_id=? ORDER BY s.id",[$merchant]],
                'merchant-supply-mappings'=>["SELECT CAST(x.id AS CHAR) AS id,m.public_id AS merchant_public_id,s.name AS supplier_name,s.state AS supplier_state,x.external_sku_key,k.sku_code,p.name AS product_name,x.created_at FROM supply_sku_mappings x JOIN supply_suppliers s ON s.merchant_id=x.merchant_id AND s.id=x.supplier_id JOIN merchants m ON m.id=x.merchant_id JOIN product_skus k ON k.merchant_id=x.merchant_id AND k.id=x.sku_id JOIN products p ON p.merchant_id=k.merchant_id AND p.id=k.product_id WHERE x.merchant_id=? ORDER BY x.id",[$merchant]],
                'merchant-supply-sync-drafts'=>["SELECT CAST(x.id AS CHAR) AS id,m.public_id AS merchant_public_id,s.name AS supplier_name,s.state AS supplier_state,x.state,x.created_at FROM supply_sync_drafts x JOIN supply_suppliers s ON s.merchant_id=x.merchant_id AND s.id=x.supplier_id JOIN merchants m ON m.id=x.merchant_id WHERE x.merchant_id=? ORDER BY x.id",[$merchant]],
                'merchant-supply-audit-events'=>["SELECT CAST(x.id AS CHAR) AS id,m.public_id AS merchant_public_id,s.name AS supplier_name,x.operation,x.created_at FROM supply_audit_events x JOIN supply_suppliers s ON s.merchant_id=x.merchant_id AND s.id=x.supplier_id JOIN merchants m ON m.id=x.merchant_id WHERE x.merchant_id=? ORDER BY x.id",[$merchant]],
                'admin-reconciliation-drafts'=>LedgerOpsRead::reconciliationDraftsSql(null,$reconState),
                'merchant-reconciliation-drafts'=>LedgerOpsRead::reconciliationDraftsSql($merchant,$reconState),
                'provider-regions'=>["SELECT CAST(r.id AS CHAR) AS id,r.code,r.name,r.level FROM provider_regions pr JOIN service_providers sp ON sp.id=pr.provider_id JOIN regions r ON r.id=pr.region_id JOIN user_roles ur ON ur.user_id=sp.user_id JOIN roles ro ON ro.id=ur.role_id AND ro.scope='provider' AND ro.code='provider-owner' JOIN users u ON u.id=sp.user_id AND u.status=1 WHERE sp.user_id=? AND sp.status=1 ORDER BY r.id",[(int)$s['user_id']]],
                'provider-teams'=>["SELECT CAST(t.id AS CHAR) AS id,t.name,p.name AS parent_name,CAST((SELECT COUNT(*) FROM team_members tm WHERE tm.provider_id=t.provider_id AND tm.team_id=t.id) AS CHAR) AS membership_count FROM teams t JOIN service_providers sp ON sp.id=t.provider_id LEFT JOIN teams p ON p.provider_id=t.provider_id AND p.id=t.parent_id JOIN user_roles ur ON ur.user_id=sp.user_id JOIN roles ro ON ro.id=ur.role_id AND ro.scope='provider' AND ro.code='provider-owner' JOIN users u ON u.id=sp.user_id AND u.status=1 WHERE sp.user_id=? AND sp.status=1 ORDER BY t.id",[(int)$s['user_id']]],
                'admin-users'=>['SELECT public_id,status,created_at FROM users ORDER BY id',[]],
                'admin-merchants'=>['SELECT public_id,name,status FROM merchants ORDER BY id',[]],
                'admin-stores'=>["SELECT CAST(s.id AS CHAR) AS id,m.public_id AS merchant_public_id,m.name AS merchant_name,s.name,s.status FROM stores s JOIN merchants m ON m.id=s.merchant_id ORDER BY s.id",[]],
                'admin-products'=>["SELECT CAST(p.id AS CHAR) AS id,m.public_id AS merchant_public_id,m.name AS merchant_name,p.name,c.name AS category_name,p.status FROM products p JOIN merchants m ON m.id=p.merchant_id JOIN product_categories c ON c.merchant_id=p.merchant_id AND c.id=p.category_id ORDER BY p.id",[]],
                'merchant-stores'=>['SELECT id,name,status FROM stores WHERE merchant_id=? ORDER BY id',[$merchant]],
                'merchant-products'=>['SELECT id,name,status FROM products WHERE merchant_id=? ORDER BY id',[$merchant]],
                'admin-orders'=>[$adminOrdersSql,$adminOrdersArgs],
                'merchant-orders'=>[$merchantOrdersSql,$merchantOrdersArgs],
                'admin-inventory'=>["SELECT CONCAT(i.store_id,':',i.sku_id) AS id,m.name AS merchant_name,st.name AS store_name,p.name AS product_name,s.sku_code,i.quantity,i.reserved_quantity,CAST(i.quantity AS SIGNED)-CAST(i.reserved_quantity AS SIGNED) AS available_quantity FROM inventory i JOIN merchants m ON m.id=i.merchant_id JOIN stores st ON st.merchant_id=i.merchant_id AND st.id=i.store_id JOIN product_skus s ON s.merchant_id=i.merchant_id AND s.id=i.sku_id JOIN products p ON p.merchant_id=s.merchant_id AND p.id=s.product_id ORDER BY i.merchant_id,i.store_id,i.sku_id",[]],
                'merchant-inventory'=>["SELECT CONCAT(i.store_id,':',i.sku_id) AS id,m.name AS merchant_name,st.name AS store_name,p.name AS product_name,s.sku_code,i.quantity,i.reserved_quantity,CAST(i.quantity AS SIGNED)-CAST(i.reserved_quantity AS SIGNED) AS available_quantity FROM inventory i JOIN merchants m ON m.id=i.merchant_id JOIN stores st ON st.merchant_id=i.merchant_id AND st.id=i.store_id JOIN product_skus s ON s.merchant_id=i.merchant_id AND s.id=i.sku_id JOIN products p ON p.merchant_id=s.merchant_id AND p.id=s.product_id WHERE i.merchant_id=? ORDER BY i.store_id,i.sku_id",[$merchant]],
                'admin-contribution-accounts'=>LedgerOpsRead::contributionAccountsSql(null,$ledgerOwnerType),
                'admin-contribution-entries'=>LedgerOpsRead::contributionEntriesSql(null,$ledgerAccountId),
                'admin-voucher-accounts'=>LedgerOpsRead::voucherAccountsSql(null,$ledgerOwnerType),
                'admin-voucher-intents'=>["SELECT CAST(e.id AS CHAR) AS id,CAST(a.id AS CHAR) AS account_id,CASE WHEN a.user_id IS NOT NULL THEN 'user' ELSE 'merchant' END AS owner_type,COALESCE(u.public_id,m.public_id) AS owner_public_id,e.event_kind,CAST(e.planned_units AS CHAR) AS planned_units,e.state,e.created_at FROM voucher_lifecycle_intents e JOIN voucher_accounts a ON a.id=e.account_id LEFT JOIN users u ON u.id=a.user_id LEFT JOIN merchants m ON m.id=a.merchant_id WHERE ((a.user_id IS NOT NULL AND a.merchant_id IS NULL) OR (a.user_id IS NULL AND a.merchant_id IS NOT NULL)) AND e.state='draft' ORDER BY e.id",[]],
                'merchant-contribution-accounts'=>LedgerOpsRead::contributionAccountsSql($merchant,null),
                'merchant-contribution-entries'=>LedgerOpsRead::contributionEntriesSql($merchant,$ledgerAccountId),
                'merchant-voucher-accounts'=>LedgerOpsRead::voucherAccountsSql($merchant,null),
                'merchant-voucher-intents'=>["SELECT CAST(e.id AS CHAR) AS id,CAST(a.id AS CHAR) AS account_id,CASE WHEN a.user_id IS NOT NULL THEN 'user' ELSE 'merchant' END AS owner_type,COALESCE(u.public_id,m.public_id) AS owner_public_id,e.event_kind,CAST(e.planned_units AS CHAR) AS planned_units,e.state,e.created_at FROM voucher_lifecycle_intents e JOIN voucher_accounts a ON a.id=e.account_id LEFT JOIN users u ON u.id=a.user_id LEFT JOIN merchants m ON m.id=a.merchant_id WHERE a.user_id IS NULL AND a.merchant_id=? AND e.state='draft' ORDER BY e.id",[$merchant]],
                'admin-voucher-batches'=>["SELECT CAST(id AS CHAR) AS id,batch_key,CAST(planned_units AS CHAR) AS planned_units,CAST(allocated_units AS CHAR) AS allocated_units,state,created_at FROM voucher_dispatch_batches WHERE state='draft' ORDER BY id",[]],
                'admin-providers'=>ProviderOps::listSql($providerStatus),
                'admin-regions'=>["SELECT CAST(r.id AS CHAR) AS id,r.code,r.name,r.level,p.code AS parent_code FROM regions r LEFT JOIN regions p ON p.id=r.parent_id ORDER BY r.id",[]],
                'admin-teams'=>["SELECT CAST(t.id AS CHAR) AS id,t.name,u.public_id AS provider_public_id,p.name AS parent_name,(SELECT COUNT(*) FROM team_members tm WHERE tm.provider_id=t.provider_id AND tm.team_id=t.id) AS member_count FROM teams t JOIN service_providers sp ON sp.id=t.provider_id JOIN users u ON u.id=sp.user_id LEFT JOIN teams p ON p.provider_id=t.provider_id AND p.id=t.parent_id ORDER BY t.id",[]],
                'admin-rank-definitions'=>["SELECT CONCAT(v.id,':',r.ordinal) AS id,v.version_key,r.ordinal,r.label,v.state,v.created_at FROM rank_definitions r JOIN rank_config_versions v ON v.id=r.version_id WHERE v.state='draft' ORDER BY v.id,r.ordinal",[]],
                'admin-rank-reviews'=>["SELECT CAST(q.id AS CHAR) AS id,u.public_id AS user_public_id,v.version_key,r.ordinal,r.label,q.state,q.created_at FROM rank_review_requests q JOIN users u ON u.id=q.user_id JOIN rank_config_versions v ON v.id=q.version_id JOIN rank_definitions r ON r.version_id=q.version_id AND r.ordinal=q.target_ordinal WHERE q.state='draft' AND v.state='draft' ORDER BY q.id",[]],
                'merchant-concession-drafts'=>["SELECT CAST(c.id AS CHAR) AS id,m.public_id AS merchant_public_id,c.version_key,c.state,c.created_at FROM merchant_concession_drafts c JOIN merchants m ON m.id=c.merchant_id WHERE c.merchant_id=? AND c.state='draft' ORDER BY c.id",[$merchant]],
                'merchant-tip-intents'=>["SELECT CAST(t.id AS CHAR) AS id,m.public_id AS merchant_public_id,o.public_id AS order_public_id,c.version_key,t.state,t.created_at FROM merchant_tip_intents t JOIN merchants m ON m.id=t.merchant_id JOIN orders o ON o.merchant_id=t.merchant_id AND o.id=t.order_id JOIN merchant_concession_drafts c ON c.merchant_id=t.merchant_id AND c.id=t.config_id WHERE t.merchant_id=? AND t.state='draft' AND c.state='draft' ORDER BY t.id",[$merchant]],
                'admin-tasks'=>["SELECT CAST(id AS CHAR) AS id,task_key,kind,title,state,created_at FROM task_definitions WHERE state='draft' ORDER BY id",[]],
                'admin-task-submissions'=>["SELECT CAST(s.id AS CHAR) AS id,t.title,t.kind,u.public_id AS user_public_id,s.state,s.created_at FROM task_submissions s JOIN task_definitions t ON t.id=s.task_id JOIN users u ON u.id=s.user_id WHERE s.state='unverified' AND t.state='draft' ORDER BY s.id",[]],
                'admin-ad-placements'=>["SELECT CAST(id AS CHAR) AS id,placement_key,title,state,created_at FROM ad_placements WHERE state='draft' ORDER BY id",[]],
                'admin-ad-reviews'=>["SELECT CAST(r.id AS CHAR) AS id,m.public_id AS merchant_public_id,c.title,c.version_key,p.title AS placement_title,r.state,r.created_at FROM ad_review_requests r JOIN ad_content_drafts c ON c.merchant_id=r.merchant_id AND c.id=r.content_id JOIN merchants m ON m.id=r.merchant_id JOIN ad_placements p ON p.id=c.placement_id WHERE r.state='pending_review' AND c.state='draft' ORDER BY r.id",[]],
                'admin-ad-view-reports'=>["SELECT CAST(r.id AS CHAR) AS id,m.public_id AS merchant_public_id,c.title,c.version_key,r.state,r.created_at FROM ad_view_reports r JOIN ad_content_drafts c ON c.merchant_id=r.merchant_id AND c.id=r.content_id JOIN merchants m ON m.id=r.merchant_id WHERE r.state='unverified' AND c.state='draft' ORDER BY r.id",[]],
                'merchant-ad-content'=>["SELECT CAST(c.id AS CHAR) AS id,m.public_id AS merchant_public_id,c.title,c.version_key,p.title AS placement_title,c.state,COALESCE(r.state,'not_requested') AS review_state,c.created_at FROM ad_content_drafts c JOIN merchants m ON m.id=c.merchant_id JOIN ad_placements p ON p.id=c.placement_id LEFT JOIN ad_review_requests r ON r.merchant_id=c.merchant_id AND r.content_id=c.id WHERE c.merchant_id=? AND c.state='draft' ORDER BY c.id",[$merchant]],
                'merchant-ad-view-reports'=>["SELECT CAST(r.id AS CHAR) AS id,m.public_id AS merchant_public_id,c.title,c.version_key,r.state,r.created_at FROM ad_view_reports r JOIN ad_content_drafts c ON c.merchant_id=r.merchant_id AND c.id=r.content_id JOIN merchants m ON m.id=r.merchant_id WHERE r.merchant_id=? AND r.state='unverified' AND c.state='draft' ORDER BY r.id",[$merchant]],
                'admin-video-content'=>["SELECT CAST(c.id AS CHAR) AS id,m.public_id AS merchant_public_id,c.content_key,c.creator_kind,c.state,(SELECT COUNT(*) FROM video_versions v WHERE v.merchant_id=c.merchant_id AND v.video_id=c.id AND v.state='draft') AS version_count,c.created_at FROM video_content c JOIN merchants m ON m.id=c.merchant_id WHERE c.state='draft' ORDER BY c.id",[]],
                'admin-video-versions'=>["SELECT CAST(v.id AS CHAR) AS id,m.public_id AS merchant_public_id,c.content_key,v.version_key,v.title,c.creator_kind,v.state,COALESCE(r.state,'not_requested') AS review_state,v.created_at FROM video_versions v JOIN video_content c ON c.merchant_id=v.merchant_id AND c.id=v.video_id JOIN merchants m ON m.id=v.merchant_id LEFT JOIN video_review_requests r ON r.merchant_id=v.merchant_id AND r.version_id=v.id WHERE c.state='draft' AND v.state='draft' ORDER BY v.id",[]],
                'admin-video-products'=>["SELECT CONCAT(v.id,':',p.id) AS id,m.public_id AS merchant_public_id,c.content_key,v.version_key,v.title,p.name AS product_name,p.status AS product_status FROM video_version_products l JOIN video_versions v ON v.merchant_id=l.merchant_id AND v.id=l.version_id JOIN video_content c ON c.merchant_id=v.merchant_id AND c.id=v.video_id JOIN products p ON p.merchant_id=l.merchant_id AND p.id=l.product_id JOIN merchants m ON m.id=l.merchant_id WHERE c.state='draft' AND v.state='draft' ORDER BY v.id,p.id",[]],
                'admin-video-reviews'=>["SELECT CAST(r.id AS CHAR) AS id,m.public_id AS merchant_public_id,c.content_key,v.version_key,v.title,r.state,r.created_at FROM video_review_requests r JOIN video_versions v ON v.merchant_id=r.merchant_id AND v.id=r.version_id JOIN video_content c ON c.merchant_id=v.merchant_id AND c.id=v.video_id JOIN merchants m ON m.id=r.merchant_id WHERE c.state='draft' AND v.state='draft' AND r.state='pending_review' ORDER BY r.id",[]],
                'merchant-video-content'=>["SELECT CAST(c.id AS CHAR) AS id,m.public_id AS merchant_public_id,c.content_key,c.creator_kind,c.state,(SELECT COUNT(*) FROM video_versions v WHERE v.merchant_id=c.merchant_id AND v.video_id=c.id AND v.state='draft') AS version_count,c.created_at FROM video_content c JOIN merchants m ON m.id=c.merchant_id WHERE c.state='draft' AND c.merchant_id=? ORDER BY c.id",[$merchant]],
                'merchant-video-versions'=>["SELECT CAST(v.id AS CHAR) AS id,m.public_id AS merchant_public_id,c.content_key,v.version_key,v.title,c.creator_kind,v.state,COALESCE(r.state,'not_requested') AS review_state,v.created_at FROM video_versions v JOIN video_content c ON c.merchant_id=v.merchant_id AND c.id=v.video_id JOIN merchants m ON m.id=v.merchant_id LEFT JOIN video_review_requests r ON r.merchant_id=v.merchant_id AND r.version_id=v.id WHERE c.state='draft' AND v.state='draft' AND v.merchant_id=? ORDER BY v.id",[$merchant]],
                'merchant-video-products'=>["SELECT CONCAT(v.id,':',p.id) AS id,m.public_id AS merchant_public_id,c.content_key,v.version_key,v.title,p.name AS product_name,p.status AS product_status FROM video_version_products l JOIN video_versions v ON v.merchant_id=l.merchant_id AND v.id=l.version_id JOIN video_content c ON c.merchant_id=v.merchant_id AND c.id=v.video_id JOIN products p ON p.merchant_id=l.merchant_id AND p.id=l.product_id JOIN merchants m ON m.id=l.merchant_id WHERE c.state='draft' AND v.state='draft' AND l.merchant_id=? ORDER BY v.id,p.id",[$merchant]],
                'merchant-video-reviews'=>["SELECT CAST(r.id AS CHAR) AS id,m.public_id AS merchant_public_id,c.content_key,v.version_key,v.title,r.state,r.created_at FROM video_review_requests r JOIN video_versions v ON v.merchant_id=r.merchant_id AND v.id=r.version_id JOIN video_content c ON c.merchant_id=v.merchant_id AND c.id=v.video_id JOIN merchants m ON m.id=r.merchant_id WHERE c.state='draft' AND v.state='draft' AND r.state='pending_review' AND r.merchant_id=? ORDER BY r.id",[$merchant]],
                'admin-risk-cases'=>["SELECT CAST(c.id AS CHAR) AS id,m.public_id AS merchant_public_id,o.public_id AS order_public_id,c.category,c.state,CAST(c.revision AS CHAR) AS revision,c.created_at FROM risk_review_cases c JOIN merchants m ON m.id=c.merchant_id JOIN orders o ON o.merchant_id=c.merchant_id AND o.id=c.order_id ORDER BY c.id",[]],
                'admin-risk-events'=>["SELECT CAST(e.id AS CHAR) AS id,CAST(c.id AS CHAR) AS case_id,m.public_id AS merchant_public_id,o.public_id AS order_public_id,u.public_id AS actor_public_id,CAST(e.revision AS CHAR) AS revision,e.from_state,e.to_state,e.reason_code,e.created_at FROM risk_case_events e JOIN risk_review_cases c ON c.merchant_id=e.merchant_id AND c.id=e.case_id JOIN merchants m ON m.id=c.merchant_id JOIN orders o ON o.merchant_id=c.merchant_id AND o.id=c.order_id JOIN users u ON u.id=e.actor_user_id ORDER BY e.id",[]],
                'admin-refund-requests'=>RefundOpsRead::listSql(null,$refundState),
                'merchant-refund-requests'=>RefundOpsRead::listSql($merchant,$refundState),
                'admin-refund-events'=>RefundOpsRead::eventsSql(null),
                'merchant-refund-events'=>RefundOpsRead::eventsSql($merchant),
                'admin-shipments'=>FulfillmentOpsRead::listSql(null,$shipState),
                'merchant-shipments'=>FulfillmentOpsRead::listSql($merchant,$shipState),
                'admin-shipment-events'=>FulfillmentOpsRead::eventsSql(null),
                'merchant-shipment-events'=>FulfillmentOpsRead::eventsSql($merchant),
                'admin-merchant-onboarding-requests'=>MerchantOnboardingOps::listSql(null,$onboardStatus),
                'merchant-onboarding-requests'=>MerchantOnboardingOps::listSql($merchant,$onboardStatus),
                default=>null,
            };
            if ($query===null) return self::error('NOT_FOUND',404);
            [$sql,$args]=$query;
            // Both count and page share the exact same fixed tenant-scoped query.
            // Only validated bounded integers enter LIMIT/OFFSET.
            $offset=($page-1)*$size;
            $countSql=preg_replace('/ ORDER BY [^;]+$/D','',$sql);
            $db->beginTransaction();
            $total=(int)self::query($db,'SELECT COUNT(*) FROM ('.$countSql.') AS scoped_rows',$args)->fetchColumn();
            $rows=self::query($db,$sql.' LIMIT '.$size.' OFFSET '.$offset,$args)->fetchAll();
            $db->commit();
            return self::ok(['items'=>$rows,'limit'=>$size,'page'=>$page,'page_size'=>$size,'total'=>$total]);
        } catch (PDOException|\RuntimeException $e) { if (isset($db)&&$db->inTransaction()) $db->rollBack(); return self::error('SERVICE_UNAVAILABLE',503); }
    }



    public static function publicCatalog(Request $request,string $action): Response
    {
        if(getenv('VALUE_PUBLIC_CATALOG_ENABLED')!=='1')return self::error('CAPABILITY_DISABLED',503);
        try{
            $db=self::db();$db->beginTransaction();
            $data=match($action){'cover'=>ConsumerCatalogRead::cover($db,$request->get()),'list','detail'=>ConsumerCatalogRead::read($db,$request->get(),$action==='detail'),default=>ConsumerCatalogRead::directory($db,$request->get(),$action)};
            $db->commit();
            if($action!=='cover')return self::ok($data);
            return Response::create($data['bytes'],'html',200)->header([
                'Content-Type'=>$data['mime_type'],'Content-Length'=>(string)strlen($data['bytes']),
                'Cache-Control'=>'no-store','X-Content-Type-Options'=>'nosniff',
                'Content-Disposition'=>'inline','Cross-Origin-Resource-Policy'=>'same-origin'
            ]);
        }catch(\InvalidArgumentException $e){
            if(isset($db)&&$db->inTransaction())$db->rollBack();
            return self::error('INVALID_REQUEST',422);
        }catch(\DomainException $e){
            if(isset($db)&&$db->inTransaction())$db->rollBack();
            return $e->getMessage()==='NOT_FOUND'?self::error('NOT_FOUND',404):self::error('SERVICE_UNAVAILABLE',503);
        }catch(\Throwable $e){
            if(isset($db)&&$db->inTransaction())$db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    public static function readNotifications(Request $request,bool $detail=false): Response
    {
        try {
            $db=self::db();$db->beginTransaction();
            $s=self::session($db,$request);
            if(!$s){$db->rollBack();return self::error('UNAUTHENTICATED',401);}
            if($s['portal']!=='admin'||$s['merchant_id']!==null){$db->rollBack();return self::error('FORBIDDEN',403);}
            $actor=self::query($db,"SELECT CAST(u.id AS CHAR) FROM auth_sessions s JOIN users u ON u.id=s.user_id AND u.status=1 JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.scope='platform' AND r.code='platform-admin' WHERE s.token_hash=? AND s.portal='admin' AND s.merchant_id IS NULL AND s.revoked_at IS NULL AND s.expires_at>UTC_TIMESTAMP() FOR UPDATE",[$s['token_hash']])->fetchColumn();
            if($actor===false){$db->rollBack();return self::error('FORBIDDEN',403);}
            $data=AdminNotificationRead::read($db,$request->get(),$detail);
            $db->commit();return self::ok($data);
        }catch(\InvalidArgumentException $e){
            if(isset($db)&&$db->inTransaction())$db->rollBack();
            return self::error('INVALID_REQUEST',422);
        }catch(\DomainException $e){
            if(isset($db)&&$db->inTransaction())$db->rollBack();
            return self::error('NOT_FOUND',404);
        }catch(\Throwable $e){
            if(isset($db)&&$db->inTransaction())$db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    public static function readCatalogDraft(Request $request,string $action): Response
    {
        try {
            $db=self::db();
            $db->beginTransaction();
            $s=self::session($db,$request);
            if (!$s) { $db->rollBack(); return self::error('UNAUTHENTICATED',401); }
            if ($s['portal']!=='admin'||$s['merchant_id']!==null||!self::permitted($db,(int)$s['user_id'],'admin',null)) {
                $db->rollBack(); return self::error('FORBIDDEN',403);
            }
            $result=CatalogDraftRead::read($db,$action,$request->get());
            $db->commit();
            return self::ok($result);
        } catch (\InvalidArgumentException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('INVALID_REQUEST',422);
        } catch (\DomainException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return match($e->getMessage()) {
                'NOT_FOUND'=>self::error('NOT_FOUND',404),
                'PREFILL_INCOMPLETE'=>self::error('PREFILL_INCOMPLETE',409),
                default=>self::error('SERVICE_UNAVAILABLE',503)
            };
        } catch (PDOException|\RuntimeException|\JsonException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    public static function videoLifecycleRead(
        Request $request,
        string $expectedPortal
    ): Response {
        try {
            $db = self::db();
            $session = self::session($db, $request);
            if (!$session) {
                return self::error('UNAUTHENTICATED', 401);
            }
            if (!in_array($expectedPortal, ['admin', 'merchant'], true)) {
                return self::error('NOT_FOUND', 404);
            }
            $merchant = $session['merchant_id'] === null
                ? null : (int)$session['merchant_id'];
            $portal = (string)$session['portal'];
            if ($portal !== $expectedPortal) {
                return self::error('FORBIDDEN', 403);
            }
            $permissions = self::permissions(
                $db,
                (int)$session['user_id'],
                $portal,
                $merchant
            );
            $needed = $portal === 'admin'
                ? 'admin-video-reviews'
                : 'merchant-video-versions';
            if ($portal === 'admin') {
                if ($merchant !== null
                    || !in_array($needed, $permissions, true)) {
                    return self::error('FORBIDDEN', 403);
                }
            } elseif ($portal !== 'merchant'
                || $merchant === null
                || !in_array($needed, $permissions, true)) {
                return self::error('FORBIDDEN', 403);
            }
            if ($request->get('merchant_id') !== null
                || $request->get('role') !== null) {
                return self::error('INVALID_REQUEST', 422);
            }
            $rawPage = $request->get('page', '1');
            $rawSize = $request->get('page_size', '100');
            if ((!is_string($rawPage) && !is_int($rawPage))
                || (!is_string($rawSize) && !is_int($rawSize))
                || !preg_match('/^[1-9][0-9]{0,4}$/D', (string)$rawPage)
                || !preg_match('/^[1-9][0-9]{0,2}$/D', (string)$rawSize)) {
                return self::error('INVALID_REQUEST', 422);
            }
            $page = (int)$rawPage;
            $size = (int)$rawSize;
            if ($page > 10000 || $size > 100) {
                return self::error('INVALID_REQUEST', 422);
            }
            $versionId = $request->get('version_id');
            if ($versionId !== null) {
                if (!is_string($versionId)
                    || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $versionId)
                    || (strlen($versionId) === 20
                        && strcmp(
                            $versionId,
                            '18446744073709551615'
                        ) > 0)) {
                    return self::error('INVALID_REQUEST', 422);
                }
            }
            $hasAssets = (bool)self::query(
                $db,
                "SELECT 1 FROM information_schema.tables
                 WHERE table_schema=DATABASE()
                   AND table_name='video_draft_assets'"
            )->fetchColumn();
            $assetSelect = $hasAssets
                ? "CASE WHEN a.id IS NULL THEN '0' ELSE '1' END
                        AS asset_uploaded"
                : "'0' AS asset_uploaded";
            $assetJoin = $hasAssets
                ? "LEFT JOIN video_draft_assets a
                     ON a.merchant_id=v.merchant_id
                    AND a.version_id=v.id"
                : '';
            $sql = "SELECT CAST(v.id AS CHAR) AS id,
                           m.public_id AS merchant_public_id,
                           c.content_key,
                           v.version_key,
                           v.title,
                           v.state AS version_state,
                           c.state AS content_state,
                           CAST(r.id AS CHAR) AS review_id,
                           COALESCE(r.state,'not_requested')
                               AS review_state,
                           {$assetSelect},
                           v.created_at
                    FROM video_versions v
                    JOIN video_content c
                      ON c.merchant_id=v.merchant_id
                     AND c.id=v.video_id
                    JOIN merchants m ON m.id=v.merchant_id
                    LEFT JOIN video_review_requests r
                      ON r.merchant_id=v.merchant_id
                     AND r.version_id=v.id
                    {$assetJoin}
                    WHERE 1=1";
            $args = [];
            if ($portal === 'merchant') {
                $sql .= ' AND v.merchant_id=?';
                $args[] = $merchant;
            }
            if ($versionId !== null) {
                $sql .= ' AND v.id=?';
                $args[] = $versionId;
            }
            $sql .= ' ORDER BY v.id';
            $offset = ($page - 1) * $size;
            $db->beginTransaction();
            $total = (int)self::query(
                $db,
                'SELECT COUNT(*) FROM ('.$sql.') AS scoped_rows',
                $args
            )->fetchColumn();
            $rows = self::query(
                $db,
                $sql.' LIMIT '.$size.' OFFSET '.$offset,
                $args
            )->fetchAll();
            $db->commit();
            if ($versionId !== null) {
                if ($rows === []) {
                    return self::error('NOT_FOUND', 404);
                }
                return self::ok(['item' => $rows[0]]);
            }
            return self::ok([
                'items' => $rows,
                'limit' => $size,
                'page' => $page,
                'page_size' => $size,
                'total' => $total,
            ]);
        } catch (PDOException|\RuntimeException $e) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }

    public static function videoLifecycle(
        Request $request,
        string $action
    ): Response {
        try {
            $db = self::db();
            $session = self::session($db, $request);
            if (!$session) {
                return self::error('UNAUTHENTICATED', 401);
            }
            if (!in_array(
                $action,
                ['submit', 'decide', 'publish', 'unpublish'],
                true
            )) {
                return self::error('INVALID_REQUEST', 422);
            }
            $actor = (string)$session['user_id'];
            $merchant = $session['merchant_id'] === null
                ? null : (string)$session['merchant_id'];
            $isMerchant = $action === 'submit';
            if ($isMerchant) {
                if ($session['portal'] !== 'merchant'
                    || $merchant === null) {
                    return self::error('FORBIDDEN', 403);
                }
            } elseif ($session['portal'] !== 'admin'
                || $merchant !== null) {
                return self::error('FORBIDDEN', 403);
            }
            $authenticate = static function (
                PDO $d
            ) use ($session, $isMerchant, $merchant): string {
                if ($isMerchant) {
                    $sql = "SELECT CAST(u.id AS CHAR)
                            FROM auth_sessions s
                            JOIN users u ON u.id=s.user_id
                            JOIN merchant_members mm
                              ON mm.user_id=u.id
                             AND mm.merchant_id=s.merchant_id
                            JOIN roles r ON r.id=mm.role_id
                            WHERE s.token_hash=?
                              AND s.portal='merchant'
                              AND s.merchant_id=?
                              AND s.revoked_at IS NULL
                              AND s.expires_at>UTC_TIMESTAMP()
                              AND u.status=1
                              AND r.scope='merchant'
                              AND r.code='merchant-owner'
                            FOR UPDATE";
                    $args = [
                        $session['token_hash'], $merchant
                    ];
                } else {
                    $sql = "SELECT CAST(u.id AS CHAR)
                            FROM auth_sessions s
                            JOIN users u ON u.id=s.user_id
                            JOIN user_roles ur ON ur.user_id=u.id
                            JOIN roles r ON r.id=ur.role_id
                            WHERE s.token_hash=?
                              AND s.portal='admin'
                              AND s.merchant_id IS NULL
                              AND s.revoked_at IS NULL
                              AND s.expires_at>UTC_TIMESTAMP()
                              AND u.status=1
                              AND r.scope='platform'
                              AND r.code='platform-admin'
                            FOR UPDATE";
                    $args = [$session['token_hash']];
                }
                $id = self::query(
                    $d, $sql, $args
                )->fetchColumn();
                return $id === false ? '' : (string)$id;
            };
            $db->beginTransaction();
            $authorized = $authenticate($db) === $actor;
            $db->commit();
            if (!$authorized) {
                return self::error('FORBIDDEN', 403);
            }
            $flag = match ($action) {
                'submit' => 'VALUE_VIDEO_REVIEW_SUBMIT_ENABLED',
                'decide' => 'VALUE_VIDEO_REVIEW_DECIDE_ENABLED',
                default => 'VALUE_VIDEO_PUBLICATION_ENABLED',
            };
            if (getenv($flag) !== '1') {
                return self::error('VIDEO_OPERATION_DISABLED', 503);
            }
            if ($request->get() !== []) {
                return self::error('INVALID_REQUEST', 422);
            }
            $type = $request->header('content-type', '');
            if (!is_string($type)
                || !preg_match(
                    '~\Aapplication/json(?:\s*;.*)?\z~iD',
                    $type
                )) {
                return self::error('INVALID_REQUEST', 422);
            }
            $raw = $request->getContent();
            if (!is_string($raw)
                || strlen($raw) > 8192) {
                return self::error('INVALID_REQUEST', 422);
            }
            $input = json_decode(
                $raw, true, 8, JSON_THROW_ON_ERROR
            );
            if (!is_array($input)) {
                return self::error('INVALID_REQUEST', 422);
            }
            $keys = array_keys($input);
            sort($keys);
            $expected = match ($action) {
                'submit' => ['request_key', 'version_id'],
                'decide' => ['decision', 'reason', 'review_id'],
                default => ['review_id'],
            };
            if ($keys !== $expected) {
                return self::error('INVALID_REQUEST', 422);
            }
            foreach ($input as $value) {
                if (!is_string($value)) {
                    return self::error('INVALID_REQUEST', 422);
                }
            }
            if ($isMerchant) {
                require_once __DIR__ . '/VideoReviewSubmission.php';
                return self::ok(
                    VideoReviewSubmission::submit(
                        $db,
                        $actor,
                        $merchant,
                        $input['version_id'],
                        $input['request_key'],
                        $authenticate
                    )
                );
            }
            $reviewId = $input['review_id'];
            if (!preg_match(
                '/\A[1-9][0-9]{0,19}\z/D',
                $reviewId
            ) || (strlen($reviewId) === 20
                && strcmp(
                    $reviewId, '18446744073709551615'
                ) > 0)) {
                return self::error('INVALID_REQUEST', 422);
            }
            // Candidate policy is deliberately restricted to
            // disposable CI until production grants are confirmed.
            if (getenv('RUNNER_ENVIRONMENT') !== 'github-hosted'
                || getenv('VALUE_DB_NAME') !== 'value_ecommerce_ci'
                || getenv('VALUE_CI_USE_V2') !== '1') {
                return self::error('VIDEO_POLICY_UNAVAILABLE', 503);
            }
            if ($action === 'decide') {
                require_once __DIR__ . '/VideoReviewDecision.php';
                $authorize = static fn(array $scope): bool =>
                    ($scope['action'] ?? null)
                        === 'video_review_decision'
                    && ($scope['reviewer_user_id'] ?? null)
                        === $actor
                    && ($scope['review_id'] ?? null)
                        === $reviewId
                    && ($scope['decision'] ?? null)
                        === $input['decision'];
                return self::ok(
                    VideoReviewDecision::decide(
                        $db,
                        $actor,
                        $reviewId,
                        $input['decision'],
                        $input['reason'],
                        $authenticate,
                        $authorize
                    )
                );
            }
            require_once __DIR__ . '/VideoPublication.php';
            require_once __DIR__ . '/VideoMediaInspection.php';
            if ($action === 'publish') {
                $asset = self::query(
                    $db,
                    "SELECT a.object_key,a.content_sha256,
                            a.mime_type,a.size_bytes,
                            CAST(r.merchant_id AS CHAR) AS merchant_id,
                            CAST(r.version_id AS CHAR) AS version_id,
                            CAST(v.video_id AS CHAR) AS video_id
                     FROM video_review_requests r
                     JOIN video_review_decisions d
                       ON d.review_id=r.id
                     JOIN video_draft_assets a
                       ON a.merchant_id=r.merchant_id
                      AND a.version_id=r.version_id
                     JOIN video_versions v
                       ON v.merchant_id=r.merchant_id
                      AND v.id=r.version_id
                     WHERE r.id=?
                       AND BINARY r.state='approved'
                       AND BINARY d.decision='approved'
                       AND d.content_sha256=a.content_sha256
                       AND v.content_hash=a.content_sha256",
                    [$reviewId]
                )->fetch(PDO::FETCH_ASSOC);
                if (!$asset) {
                    return self::error('REVIEW_REQUIRED', 409);
                }
                $inspection = VideoMediaInspection::inspect($asset);
                $duration = $inspection['duration_ms'];
            } else {
                // Emergency withdrawal must not depend on draft storage
                // or external media inspection availability.
                $asset = self::query(
                    $db,
                    "SELECT CAST(r.merchant_id AS CHAR) AS merchant_id,
                            CAST(r.version_id AS CHAR) AS version_id,
                            CAST(v.video_id AS CHAR) AS video_id,
                            v.content_hash AS content_sha256,
                            p.duration_ms
                     FROM video_review_requests r
                     JOIN video_versions v
                       ON v.merchant_id=r.merchant_id
                      AND v.id=r.version_id
                     JOIN video_playback_assets p
                       ON p.merchant_id=v.merchant_id
                      AND p.version_id=v.id
                      AND p.video_id=v.video_id
                     WHERE r.id=?",
                    [$reviewId]
                )->fetch(PDO::FETCH_ASSOC);
                if (!$asset) {
                    return self::error('INVALID_STATE', 409);
                }
                $duration = (int)$asset['duration_ms'];
            }
            $authorize = static fn(array $scope): bool =>
                ($scope['action'] ?? null) === 'video_' . $action
                && ($scope['actor_user_id'] ?? null) === $actor
                && ($scope['review_id'] ?? null) === $reviewId
                && ($scope['merchant_id'] ?? null)
                    === $asset['merchant_id']
                && ($scope['version_id'] ?? null)
                    === $asset['version_id']
                && ($scope['video_id'] ?? null)
                    === $asset['video_id']
                && ($scope['content_sha256'] ?? null)
                    === $asset['content_sha256']
                && ($scope['duration_ms'] ?? null) === $duration;
            return self::ok(
                VideoPublication::execute(
                    $db,
                    $actor,
                    $reviewId,
                    $action,
                    $duration,
                    $authenticate,
                    $authorize
                )
            );
        } catch (\JsonException|\InvalidArgumentException $e) {
            return self::error('INVALID_REQUEST', 422);
        } catch (\DomainException $e) {
            $code = $e->getMessage();
            $status = match ($code) {
                'FORBIDDEN' => 403,
                'VERSION_NOT_FOUND',
                'REVIEW_NOT_FOUND',
                'NOT_FOUND' => 404,
                'INVALID_REQUEST',
                'INVALID_VIDEO' => 422,
                'MEDIA_REQUIRED',
                'REVIEW_REQUIRED',
                'INVALID_STATE',
                'REVIEW_ALREADY_REQUESTED',
                'IDEMPOTENCY_CONFLICT',
                'CONTENT_HASH_MISMATCH',
                'MEDIA_INTEGRITY_FAILED',
                'MEDIA_METADATA_MISMATCH',
                'OTHER_VERSION_PUBLISHED',
                'PLAYBACK_ASSET_CONFLICT',
                'MERCHANT_UNAVAILABLE' => 409,
                default => 503,
            };
            return self::error(
                $status === 503 ? 'SERVICE_UNAVAILABLE' : $code,
                $status
            );
        } catch (\Throwable $e) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        } finally {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
        }
    }
    public static function uploadVideoDraftAsset(
        Request $request
    ): Response {
        $source = null;
        try {
            $db = self::db();
            $session = self::session($db, $request);
            if (!$session) {
                return self::error('UNAUTHENTICATED', 401);
            }
            if ($session['portal'] !== 'merchant'
                || $session['merchant_id'] === null) {
                return self::error('FORBIDDEN', 403);
            }
            $actor = (string)$session['user_id'];
            $merchant = (string)$session['merchant_id'];
            $authenticate = static function (
                PDO $d
            ) use ($session, $merchant): string {
                $id = self::query(
                    $d,
                    "SELECT CAST(u.id AS CHAR)
                     FROM auth_sessions s
                     JOIN users u ON u.id=s.user_id
                     JOIN merchant_members mm
                       ON mm.user_id=u.id
                      AND mm.merchant_id=s.merchant_id
                     JOIN roles r ON r.id=mm.role_id
                     WHERE s.token_hash=?
                       AND s.portal='merchant'
                       AND s.merchant_id=?
                       AND s.revoked_at IS NULL
                       AND s.expires_at>UTC_TIMESTAMP()
                       AND u.status=1
                       AND r.scope='merchant'
                       AND r.code='merchant-owner'
                     FOR UPDATE",
                    [$session['token_hash'], $merchant]
                )->fetchColumn();
                return $id === false ? '' : (string)$id;
            };
            $db->beginTransaction();
            $authorized = $authenticate($db) === $actor;
            $db->commit();
            if (!$authorized) {
                return self::error('FORBIDDEN', 403);
            }
            if (getenv('VALUE_VIDEO_UPLOAD_ENABLED') !== '1') {
                return self::error('MEDIA_UPLOAD_DISABLED', 503);
            }
            $limit = getenv('VALUE_VIDEO_MAX_UPLOAD_BYTES');
            if (!is_string($limit)
                || !preg_match('/\A[1-9][0-9]{0,9}\z/D', $limit)) {
                return self::error('MEDIA_UPLOAD_DISABLED', 503);
            }
            if ($request->get() !== []) {
                return self::error('INVALID_REQUEST', 422);
            }
            $type = $request->header('content-type', '');
            if (!is_string($type)
                || !preg_match(
                    '~\Amultipart/form-data\s*;~i',
                    $type
                )) {
                return self::error('INVALID_MEDIA', 422);
            }
            $fields = $_POST;
            $keys = array_keys($fields);
            sort($keys);
            if ($keys !== ['content_sha256', 'version_id']) {
                return self::error('INVALID_REQUEST', 422);
            }
            $version = $fields['version_id'];
            $sha = $fields['content_sha256'];
            if (!is_string($version)
                || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $version)
                || !is_string($sha)
                || !preg_match('/\A[a-f0-9]{64}\z/D', $sha)) {
                return self::error('INVALID_REQUEST', 422);
            }
            if (array_keys($_FILES) !== ['video']) {
                return self::error('INVALID_MEDIA', 422);
            }
            $file = $_FILES['video'];
            if (!is_array($file)
                || !isset($file['error'], $file['tmp_name'], $file['size'])
                || !is_int($file['error'])
                || !is_string($file['tmp_name'])
                || !is_int($file['size'])) {
                return self::error('INVALID_MEDIA', 422);
            }
            if (in_array(
                $file['error'],
                [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE],
                true
            )) {
                return self::error('MEDIA_TOO_LARGE', 413);
            }
            if ($file['error'] !== UPLOAD_ERR_OK
                || $file['size'] < 1
                || !is_uploaded_file($file['tmp_name'])) {
                return self::error('INVALID_MEDIA', 422);
            }
            if ($file['size'] > (int)$limit) {
                return self::error('MEDIA_TOO_LARGE', 413);
            }
            $source = @fopen($file['tmp_name'], 'rb');
            if ($source === false) {
                return self::error('MEDIA_UNAVAILABLE', 503);
            }
            require_once __DIR__ . '/VideoDraftAssetService.php';
            $result = VideoDraftAssetService::ingest(
                $db,
                $actor,
                $merchant,
                $version,
                $source,
                $sha,
                $authenticate
            );
            return self::ok($result);
        } catch (\DomainException $e) {
            return match ($e->getMessage()) {
                'FORBIDDEN' => self::error('FORBIDDEN', 403),
                'VERSION_NOT_FOUND' => self::error('NOT_FOUND', 404),
                'INVALID_REQUEST' => self::error('INVALID_REQUEST', 422),
                'INVALID_MEDIA' => self::error('INVALID_MEDIA', 422),
                'MEDIA_TOO_LARGE' => self::error('MEDIA_TOO_LARGE', 413),
                'CONTENT_HASH_MISMATCH' =>
                    self::error('CONTENT_HASH_MISMATCH', 409),
                'MEDIA_INTEGRITY_FAILED' =>
                    self::error('MEDIA_INTEGRITY_FAILED', 409),
                'IDEMPOTENCY_CONFLICT' =>
                    self::error('IDEMPOTENCY_CONFLICT', 409),
                'MEDIA_UPLOAD_DISABLED' =>
                    self::error('MEDIA_UPLOAD_DISABLED', 503),
                default => self::error('MEDIA_UNAVAILABLE', 503),
            };
        } catch (\Throwable $e) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        } finally {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            if (is_resource($source)) {
                fclose($source);
            }
        }
    }
    public static function previewVideo(Request $request): Response
    {
        try {
            $db = self::db();
            $session = self::session($db, $request);
            if (!$session) {
                return self::error('UNAUTHENTICATED', 401);
            }
            if ($session['portal'] !== 'admin'
                || $session['merchant_id'] !== null) {
                return self::error('FORBIDDEN', 403);
            }
            $videoId = $request->get('video_id');
            if (!is_string($videoId)
                || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $videoId)) {
                return self::error('INVALID_REQUEST', 422);
            }
            require_once __DIR__ . '/VideoPlaybackResponse.php';
            $authenticate = static function (PDO $d) use ($session): string {
                $actor = self::query(
                    $d,
                    "SELECT CAST(u.id AS CHAR)
                     FROM auth_sessions s
                     JOIN users u ON u.id=s.user_id AND u.status=1
                     JOIN user_roles ur ON ur.user_id=u.id
                     JOIN roles r ON r.id=ur.role_id
                     WHERE s.token_hash=?
                       AND s.portal='admin'
                       AND s.merchant_id IS NULL
                       AND s.revoked_at IS NULL
                       AND s.expires_at>UTC_TIMESTAMP()
                       AND r.scope='platform'
                       AND r.code='platform-admin'
                     FOR UPDATE",
                    [$session['token_hash']]
                )->fetchColumn();
                return $actor === false ? '' : (string)$actor;
            };
            $authorize = static function (array $scope) use (
                $session,
                $videoId
            ): bool {
                return ($scope['action'] ?? null)
                    === 'video_playback_content'
                    && ($scope['actor_user_id'] ?? null)
                    === (string)$session['user_id']
                    && ($scope['video_id'] ?? null) === $videoId;
            };
            $range = $request->header('range', '');
            if (!is_string($range)) {
                return self::error('INVALID_REQUEST', 422);
            }
            return VideoPlaybackResponse::content(
                $db,
                $videoId,
                $range === '' ? null : $range,
                $authenticate,
                $authorize
            );
        } catch (\DomainException $e) {
            return match ($e->getMessage()) {
                'UNAUTHENTICATED' => self::error('UNAUTHENTICATED', 401),
                'FORBIDDEN' => self::error('FORBIDDEN', 403),
                'INVALID_REQUEST' => self::error('INVALID_REQUEST', 422),
                'NOT_FOUND' => self::error('NOT_FOUND', 404),
                default => self::error('MEDIA_UNAVAILABLE', 503),
            };
        } catch (\Throwable $e) {
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }
    public static function readCatalogImage(Request $request,bool $content,bool $linked=false): Response
    {
        try {
            $db=self::db();$db->beginTransaction();
            $s=self::session($db,$request);
            if (!$s) {$db->rollBack();return self::error('UNAUTHENTICATED',401);}
            if ($s['portal']!=='admin'||$s['merchant_id']!==null) {$db->rollBack();return self::error('FORBIDDEN',403);}
            $actor=self::query($db,"SELECT CAST(u.id AS CHAR) FROM auth_sessions s JOIN users u ON u.id=s.user_id AND u.status=1 JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.scope='platform' AND r.code='platform-admin' WHERE s.token_hash=? AND s.portal='admin' AND s.merchant_id IS NULL AND s.revoked_at IS NULL AND s.expires_at>UTC_TIMESTAMP() FOR UPDATE",[$s['token_hash']])->fetchColumn();
            if ($actor===false) { $db->rollBack(); return self::error('FORBIDDEN',403); }
            $data=$linked?CatalogImageUpload::readLinked($db,$request->get()):CatalogImageUpload::read($db,$request->get(),$content);
            $db->commit();
            if (!$content) return self::ok($data);
            // Fixed trusted MIME and no-store, no direct static URL or URL credentials.
            return Response::create($data['bytes'],'html',200)->header([
                'Content-Type'=>$data['mime_type'],
                'Content-Length'=>(string)strlen($data['bytes']),
                'Cache-Control'=>'no-store',
                'X-Content-Type-Options'=>'nosniff',
                'Content-Disposition'=>'inline',
                'Cross-Origin-Resource-Policy'=>'same-origin'
            ]);
        } catch (\InvalidArgumentException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('INVALID_IMAGE',422);
        } catch (\DomainException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return $e->getMessage()==='NOT_FOUND'?self::error('NOT_FOUND',404):self::error('SERVICE_UNAVAILABLE',503);
        } catch (\Throwable $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    public static function uploadCatalogImage(Request $request): Response
    {
        try {
            $db=self::db();$db->beginTransaction();
            $s=self::session($db,$request);
            if (!$s) {$db->rollBack();return self::error('UNAUTHENTICATED',401);}
            if ($s['portal']!=='admin'||$s['merchant_id']!==null) {$db->rollBack();return self::error('FORBIDDEN',403);}
            $actor=self::query($db,"SELECT CAST(u.id AS CHAR) FROM auth_sessions s JOIN users u ON u.id=s.user_id AND u.status=1 JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.scope='platform' AND r.code='platform-admin' WHERE s.token_hash=? AND s.portal='admin' AND s.merchant_id IS NULL AND s.revoked_at IS NULL AND s.expires_at>UTC_TIMESTAMP() FOR UPDATE",[$s['token_hash']])->fetchColumn();
            if ($actor===false) { $db->rollBack(); return self::error('FORBIDDEN',403); }
            $mime=(string)$request->header('content-type','');
            $length=$request->header('content-length','');
            if ($length!==''&&(!ctype_digit((string)$length)||(float)$length>CatalogImageUpload::MAX_BYTES)) {$db->rollBack();return self::error('INVALID_IMAGE',422);}
            $data=CatalogImageUpload::store($db,$actor,$request->get(),$mime,$request->getContent());
            $db->commit();
            return self::ok($data);
        } catch (\InvalidArgumentException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('INVALID_IMAGE',422);
        } catch (\DomainException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return match($e->getMessage()) {
                'NOT_FOUND'=>self::error('NOT_FOUND',404),
                'MEDIA_QUOTA_EXCEEDED'=>self::error('MEDIA_QUOTA_EXCEEDED',409),
                default=>self::error('SERVICE_UNAVAILABLE',503)
            };
        } catch (\Throwable $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    // Read-only preparation of a publication request. Not an approval issuer
    // and not an execution endpoint. Hold the active admin session/role lock
    // for the same transaction as the latest draft and catalog scope.
    public static function executeCatalogPublication(Request $request): Response
    {
        try {
            $db=self::db();
            $s=self::session($db,$request);
            if (!$s) return self::error('UNAUTHENTICATED',401);
            if ($s['portal']!=='admin'||$s['merchant_id']!==null||!self::permitted($db,(int)$s['user_id'],'admin',null)) return self::error('FORBIDDEN',403);
            if (!CatalogPublicationExecute::enabled()) return self::error('PUBLICATION_DISABLED',503);
            if ($request->get()!==[]) return self::error('INVALID_REQUEST',422);
            $result=CatalogPublicationExecute::execute($db,(string)$s['user_id'],$s['token_hash'],$request->getContent());
            return self::ok($result);
        } catch (\InvalidArgumentException|\JsonException $e) {
            return self::error('INVALID_REQUEST',422);
        } catch (\DomainException $e) {
            $code=$e->getMessage();
            $status=match($code) {
                'UNAUTHENTICATED'=>401,'FORBIDDEN'=>403,'NOT_FOUND'=>404,
                'INVALID_REQUEST','INVALID_CATEGORY'=>422,
                'PUBLICATION_APPROVAL_REQUIRED','VERSION_CONFLICT','PUBLICATION_SCOPE_CONFLICT','IDEMPOTENCY_CONFLICT','CATALOG_ALREADY_CREATED','PUBLICATION_SKU_SCOPE_UNSUPPORTED','PUBLICATION_OPTION_SCOPE_UNSUPPORTED','PUBLICATION_PARAMETER_REMOVAL_UNSUPPORTED','PUBLICATION_DRAFT_INCOMPATIBLE','MEDIA_DRAFT_INCOMPATIBLE','MEDIA_NOT_AVAILABLE','PREFILL_INCOMPLETE','SKU_CODE_CONFLICT','SPU_CODE_CONFLICT'=>409,
                default=>503
            };
            return self::error($status===503?'SERVICE_UNAVAILABLE':$code,$status);
        } catch (\Throwable $e) {
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    public static function catalogPublicationPreflight(Request $request): Response
    {
        try {
            $db=self::db();$db->beginTransaction();
            $s=self::session($db,$request);
            if (!$s) {$db->rollBack();return self::error('UNAUTHENTICATED',401);}
            if ($s['portal']!=='admin'||$s['merchant_id']!==null) {$db->rollBack();return self::error('FORBIDDEN',403);}
            $actor=self::query($db,"SELECT CAST(u.id AS CHAR) FROM auth_sessions s JOIN users u ON u.id=s.user_id AND u.status=1 JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.scope='platform' AND r.code='platform-admin' WHERE s.token_hash=? AND s.portal='admin' AND s.merchant_id IS NULL AND s.revoked_at IS NULL AND s.expires_at>UTC_TIMESTAMP() FOR UPDATE",[$s['token_hash']])->fetchColumn();
            if ($actor===false) {$db->rollBack();return self::error('FORBIDDEN',403);}
            $result=CatalogPublicationPreflight::inspect($db,$request->get());
            $db->commit();
            return self::ok($result);
        } catch (\InvalidArgumentException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('INVALID_REQUEST',422);
        } catch (\DomainException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            $code=$e->getMessage();
            $status=match($code) {
                'NOT_FOUND'=>404,
                'INVALID_REQUEST','INVALID_CATEGORY'=>422,
                'VERSION_CONFLICT','PUBLICATION_DRAFT_INCOMPATIBLE','PUBLICATION_SKU_SCOPE_UNSUPPORTED','PREFILL_INCOMPLETE','MEDIA_NOT_AVAILABLE','SPU_CODE_CONFLICT','SKU_CODE_CONFLICT','CATALOG_ALREADY_CREATED'=>409,
                default=>503
            };
            return self::error($status===503?'SERVICE_UNAVAILABLE':$code,$status);
        } catch (\Throwable $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    // Candidate transport only. Owner membership is rechecked under locks;
    // no grants to staff, platform sessions, or publication/approval endpoints.
    public static function merchantCatalogDraft(Request $request,string $action): Response
    {
        try {
            $db=self::db();$db->beginTransaction();
            $s=self::session($db,$request);
            if (!$s) {$db->rollBack();return self::error('UNAUTHENTICATED',401);}
            if ($s['portal']!=='merchant'||$s['merchant_id']===null) {$db->rollBack();return self::error('FORBIDDEN',403);}
            $actor=self::query($db,"SELECT CAST(u.id AS CHAR) FROM auth_sessions s JOIN users u ON u.id=s.user_id AND u.status=1 JOIN merchant_members mm ON mm.user_id=u.id AND mm.merchant_id=s.merchant_id JOIN roles r ON r.id=mm.role_id AND r.scope='merchant' AND r.code='merchant-owner' JOIN merchants m ON m.id=mm.merchant_id AND m.status=1 WHERE s.token_hash=? AND s.portal='merchant' AND s.revoked_at IS NULL AND s.expires_at>UTC_TIMESTAMP() FOR UPDATE",[$s['token_hash']])->fetchColumn();
            if ($actor===false) {$db->rollBack();return self::error('FORBIDDEN',403);}
            if (getenv('VALUE_CI_MERCHANT_DRAFTS')!=='1'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci'||getenv('VALUE_CI_USE_V2')!=='1') {$db->rollBack();return self::error('MERCHANT_DRAFTS_DISABLED',503);}
            $merchant=(string)$s['merchant_id'];
            if ($action==='save') {
                if ($request->get()!==[]) {$db->rollBack();return self::error('INVALID_REQUEST',422);}
                self::query($db,'SELECT id FROM merchant_catalog_drafts LIMIT 0');
                $input=CatalogDraftInput::parse($request->getContent());
                $result=CatalogDraftService::save($db,$actor,$input,$merchant);
            } else {
                $result=CatalogDraftRead::read($db,$action,$request->get(),$merchant);
            }
            $db->commit();return self::ok($result);
        } catch (\InvalidArgumentException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('INVALID_REQUEST',422);
        } catch (\DomainException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            $code=$e->getMessage();
            $status=match($code) {
                'NOT_FOUND'=>404,'INVALID_CATEGORY'=>422,
                'IDEMPOTENCY_CONFLICT','VERSION_CONFLICT','DRAFT_EXISTS','SKU_CODE_CONFLICT','ATTRIBUTES_REQUIRED','SPU_CODE_CONFLICT','SPECIFICATIONS_REQUIRED','PREFILL_INCOMPLETE','MEDIA_NOT_AVAILABLE','MEDIA_REQUIRED'=>409,
                default=>503
            };
            return self::error($status===503?'SERVICE_UNAVAILABLE':$code,$status);
        } catch (\Throwable $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    // Independent merchant image candidate. Session and ownership are server-derived.
    // Same tenant registry as catalog drafts; no public static URL, delete or publication.
    public static function merchantCatalogImage(Request $request,string $action): Response
    {
        try {
            $db=self::db();$db->beginTransaction();
            $s=self::session($db,$request);
            if (!$s) {$db->rollBack();return self::error('UNAUTHENTICATED',401);}
            if ($s['portal']!=='merchant'||$s['merchant_id']===null) {$db->rollBack();return self::error('FORBIDDEN',403);}
            $actor=self::query($db,"SELECT CAST(u.id AS CHAR) FROM auth_sessions s JOIN users u ON u.id=s.user_id AND u.status=1 JOIN merchant_members mm ON mm.user_id=u.id AND mm.merchant_id=s.merchant_id JOIN roles r ON r.id=mm.role_id AND r.scope='merchant' AND r.code='merchant-owner' JOIN merchants m ON m.id=mm.merchant_id AND m.status=1 WHERE s.token_hash=? AND s.portal='merchant' AND s.revoked_at IS NULL AND s.expires_at>UTC_TIMESTAMP() FOR UPDATE",[$s['token_hash']])->fetchColumn();
            if ($actor===false) {$db->rollBack();return self::error('FORBIDDEN',403);}
            if (getenv('VALUE_CI_MERCHANT_IMAGES')!=='1'||getenv('VALUE_CI_MERCHANT_DRAFTS')!=='1'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci'||getenv('VALUE_CI_USE_V2')!=='1') {$db->rollBack();return self::error('MERCHANT_IMAGES_DISABLED',503);}
            $merchant=(string)$s['merchant_id'];
            $public=self::query($db,'SELECT public_id FROM merchants WHERE id=? AND status=1',[$merchant])->fetchColumn();
            if (!is_string($public)) throw new \DomainException('NOT_FOUND');
            $query=$request->get();
            if ($action==='upload'||$action==='list') {
                if ($query!==[]) throw new \InvalidArgumentException('INVALID_IMAGE');
            } elseif ($action==='content') {
                if (array_diff(array_keys($query),['object_key','product_id'])!==[]||!isset($query['object_key'])||!is_string($query['object_key'])) throw new \InvalidArgumentException('INVALID_IMAGE');
            } else throw new \InvalidArgumentException('INVALID_IMAGE');
            $query=['merchant_public_id'=>$public]+$query;
            if ($action==='upload') {
                $mime=(string)$request->header('content-type','');
                $length=$request->header('content-length','');
                if ($length!==''&&(!ctype_digit((string)$length)||(float)$length>CatalogImageUpload::MAX_BYTES)) throw new \InvalidArgumentException('INVALID_IMAGE');
                $data=CatalogImageUpload::store($db,(string)$actor,$query,$mime,$request->getContent(),$merchant);
            } else $data=CatalogImageUpload::read($db,$query,$action==='content');
            $db->commit();
            if ($action!=='content') return self::ok($data);
            return Response::create($data['bytes'],'html',200)->header([
                'Content-Type'=>$data['mime_type'],
                'Content-Length'=>(string)strlen($data['bytes']),
                'Cache-Control'=>'no-store',
                'X-Content-Type-Options'=>'nosniff',
                'Content-Disposition'=>'inline',
                'Cross-Origin-Resource-Policy'=>'same-origin'
            ]);
        } catch (\InvalidArgumentException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('INVALID_IMAGE',422);
        } catch (\DomainException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return match($e->getMessage()) {
                'NOT_FOUND'=>self::error('NOT_FOUND',404),
                'MEDIA_QUOTA_EXCEEDED'=>self::error('MEDIA_QUOTA_EXCEEDED',409),
                default=>self::error('SERVICE_UNAVAILABLE',503)
            };
        } catch (\Throwable $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    // Review intake candidate only; no decision, receipt or catalog write.
    public static function merchantCatalogReview(Request $request,string $portal,string $action): Response
    {
        try {
            $db=self::db();$db->beginTransaction();
            $s=self::session($db,$request);
            if (!$s) {$db->rollBack();return self::error('UNAUTHENTICATED',401);}
            if ($s['portal']!==$portal||($portal==='merchant'&&$s['merchant_id']===null)||($portal==='admin'&&$s['merchant_id']!==null)) {$db->rollBack();return self::error('FORBIDDEN',403);}
            if ($portal==='merchant') {
            $actor=self::query($db,"SELECT CAST(u.id AS CHAR) FROM auth_sessions s JOIN users u ON u.id=s.user_id AND u.status=1 JOIN merchant_members mm ON mm.user_id=u.id AND mm.merchant_id=s.merchant_id JOIN roles r ON r.id=mm.role_id AND r.scope='merchant' AND r.code='merchant-owner' JOIN merchants m ON m.id=mm.merchant_id AND m.status=1 WHERE s.token_hash=? AND s.portal='merchant' AND s.revoked_at IS NULL AND s.expires_at>UTC_TIMESTAMP() FOR UPDATE",[$s['token_hash']])->fetchColumn();
            } else {
            $actor=self::query($db,"SELECT CAST(u.id AS CHAR) FROM auth_sessions s JOIN users u ON u.id=s.user_id AND u.status=1 JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.scope='platform' AND r.code='platform-admin' WHERE s.token_hash=? AND s.portal='admin' AND s.merchant_id IS NULL AND s.revoked_at IS NULL AND s.expires_at>UTC_TIMESTAMP() FOR UPDATE",[$s['token_hash']])->fetchColumn();
            }
            if ($actor===false) {$db->rollBack();return self::error('FORBIDDEN',403);}
            if (getenv('VALUE_CI_MERCHANT_REVIEWS')!=='1'||getenv('VALUE_CI_MERCHANT_DRAFTS')!=='1'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci'||getenv('VALUE_CI_USE_V2')!=='1') {$db->rollBack();return self::error('MERCHANT_REVIEWS_DISABLED',503);}
            $merchant=$portal==='merchant'?(string)$s['merchant_id']:null;
            if ($action==='submit') {
                if ($merchant===null||$request->get()!==[]) throw new \InvalidArgumentException('INVALID_REQUEST');
                $data=MerchantCatalogReviewCandidate::submit($db,$merchant,(string)$actor,$request->getContent());
            } else $data=MerchantCatalogReviewCandidate::read($db,$request->get(),$merchant,$action==='detail');
            $db->commit();return self::ok($data);
        } catch (\InvalidArgumentException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('INVALID_REQUEST',422);
        } catch (\DomainException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return match($e->getMessage()) {
                'NOT_FOUND'=>self::error('NOT_FOUND',404),
                'VERSION_CONFLICT','IDEMPOTENCY_CONFLICT','REVIEW_CANDIDATE_EXISTS'=>self::error($e->getMessage(),409),
                default=>self::error('SERVICE_UNAVAILABLE',503)
            };
        } catch (\Throwable $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    public static function saveCatalogDraft(Request $request): Response
    {
        try {
            $db=self::db();
            $db->beginTransaction();
            $s=self::session($db,$request);
            if (!$s) { $db->rollBack(); return self::error('UNAUTHENTICATED',401); }
            if ($s['portal']!=='admin' || $s['merchant_id']!==null) { $db->rollBack(); return self::error('FORBIDDEN',403); }
            $actor=self::query($db,"SELECT CAST(u.id AS CHAR) FROM auth_sessions s JOIN users u ON u.id=s.user_id AND u.status=1 JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.scope='platform' AND r.code='platform-admin' WHERE s.token_hash=? AND s.portal='admin' AND s.merchant_id IS NULL AND s.revoked_at IS NULL AND s.expires_at>UTC_TIMESTAMP() FOR UPDATE",[$s['token_hash']])->fetchColumn();
            if ($actor===false) { $db->rollBack(); return self::error('FORBIDDEN',403); }
            if ($request->get('merchant_id')!==null || $request->get('role')!==null) { $db->rollBack(); return self::error('INVALID_REQUEST',422); }
            self::query($db,'SELECT id FROM catalog_product_drafts LIMIT 0');
            $input=CatalogDraftInput::parse($request->getContent());
            $result=CatalogDraftService::save($db,$actor,$input);
            $db->commit();
            return self::ok($result);
        } catch (\InvalidArgumentException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('INVALID_REQUEST',422);
        } catch (\DomainException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            $code=$e->getMessage();
            $status=match($code) {
                'NOT_FOUND'=>404,
                'INVALID_CATEGORY'=>422,
                'IDEMPOTENCY_CONFLICT','VERSION_CONFLICT','DRAFT_EXISTS','SKU_CODE_CONFLICT','ATTRIBUTES_REQUIRED','SPU_CODE_CONFLICT','SPECIFICATIONS_REQUIRED','PREFILL_INCOMPLETE','MEDIA_NOT_AVAILABLE','MEDIA_REQUIRED','CATALOG_ALREADY_CREATED'=>409,
                default=>503
            };
            return self::error($status===503?'SERVICE_UNAVAILABLE':$code,$status);
        } catch (PDOException|\RuntimeException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    /** Merchant-owner review of a submitted refund request. No channel refund or inventory change. */
    public static function reviewRefund(Request $request): Response
    {
        try {
            $db=self::db();
            $s=self::session($db,$request);
            if (!$s) return self::error('UNAUTHENTICATED',401);
            if ($s['portal']!=='merchant' || $s['merchant_id']===null) return self::error('FORBIDDEN',403);
            $merchant=(int)$s['merchant_id'];
            $permissions=self::permissions($db,(int)$s['user_id'],'merchant',$merchant);
            if (!in_array('merchant-refund-requests',$permissions,true)) return self::error('FORBIDDEN',403);
            if ($request->get('merchant_id')!==null || $request->get('role')!==null) return self::error('INVALID_REQUEST',422);
            $body=json_decode($request->getContent(),true);
            if (!is_array($body)
                || !is_string($body['order_public_id']??null) || !preg_match('/^[a-f0-9]{32}$/D',$body['order_public_id'])
                || !is_string($body['refund_id']??null) || !preg_match('/^[1-9][0-9]{0,19}$/D',$body['refund_id'])
                || !is_string($body['decision']??null) || !in_array($body['decision'],['approved','rejected'],true)
                || !is_string($body['reason_code']??null) || !preg_match('/^[a-z0-9_-]{1,64}$/D',$body['reason_code'])) {
                return self::error('INVALID_REQUEST',422);
            }
            require_once __DIR__.'/OrderRefundIntake.php';
            $actor=(int)$s['user_id'];
            $tokenHash=$s['token_hash'];
            $auth=static function(PDO $d) use ($tokenHash,$merchant,$actor): string {
                $stmt=$d->prepare('SELECT user_id FROM auth_sessions WHERE token_hash=? AND portal=? AND merchant_id=? AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP()');
                $stmt->execute([$tokenHash,'merchant',$merchant]);
                $ok=$stmt->fetchColumn();
                return $ok!==false&&(int)$ok===$actor?(string)$actor:'';
            };
            $authorize=static function(array $scope) use ($merchant,$actor,$body): bool {
                return ($scope['action']??null)==='refund_request_review'
                    && ($scope['merchant_id']??null)===(string)$merchant
                    && ($scope['actor_user_id']??null)===(string)$actor
                    && ($scope['refund_id']??null)===$body['refund_id']
                    && ($scope['decision']??null)===$body['decision'];
            };
            $result=OrderRefundIntake::review($db,$merchant,$actor,$body['order_public_id'],$body['refund_id'],$body['decision'],$body['reason_code'],$auth,$authorize);
            return self::ok($result);
        } catch (\DomainException $e) {
            $code=$e->getMessage();
            return match($code) {
                'FORBIDDEN'=>self::error('FORBIDDEN',403),
                'REFUND_NOT_FOUND','ORDER_NOT_FOUND'=>self::error('NOT_FOUND',404),
                'REFUND_DISABLED'=>self::error('SERVICE_UNAVAILABLE',503),
                'INVALID_REVIEW','INVALID_STATE','INVALID_ACCOUNT','INVALID_MERCHANT','PAYMENT_NOT_VERIFIED','REVIEW_CONFLICT','REFUND_ITEMS_MISMATCH','EMPTY_ORDER'=>self::error($code,422),
                default=>self::error('SERVICE_UNAVAILABLE',503)
            };
        } catch (PDOException|\RuntimeException $e) {
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    /** Merchant-owner whole-order express ship. No carrier API or invented delivery verification. */
    public static function shipOrder(Request $request): Response
    {
        try {
            $db=self::db();
            $s=self::session($db,$request);
            if (!$s) return self::error('UNAUTHENTICATED',401);
            if ($s['portal']!=='merchant' || $s['merchant_id']===null) return self::error('FORBIDDEN',403);
            $merchant=(int)$s['merchant_id'];
            $permissions=self::permissions($db,(int)$s['user_id'],'merchant',$merchant);
            if (!in_array('merchant-shipments',$permissions,true)) return self::error('FORBIDDEN',403);
            if ($request->get('merchant_id')!==null || $request->get('role')!==null) return self::error('INVALID_REQUEST',422);
            $body=json_decode($request->getContent(),true);
            if (!is_array($body)
                || !is_string($body['order_public_id']??null) || !preg_match('/^[a-f0-9]{32}$/D',$body['order_public_id'])
                || !is_string($body['shipment_key']??null) || !preg_match('/^[a-z0-9_-]{1,60}$/D',$body['shipment_key'])
                || !is_string($body['carrier_code']??null) || !preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$body['carrier_code'])
                || !is_string($body['tracking_number']??null) || !preg_match('/^[A-Za-z0-9_-]{1,100}$/D',$body['tracking_number'])) {
                return self::error('INVALID_REQUEST',422);
            }
            require_once __DIR__.'/OrderFulfillmentService.php';
            $actor=(int)$s['user_id'];
            $tokenHash=$s['token_hash'];
            $auth=static function(PDO $d) use ($tokenHash,$merchant,$actor): string {
                $stmt=$d->prepare('SELECT user_id FROM auth_sessions WHERE token_hash=? AND portal=? AND merchant_id=? AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP()');
                $stmt->execute([$tokenHash,'merchant',$merchant]);
                $ok=$stmt->fetchColumn();
                return $ok!==false&&(int)$ok===$actor?(string)$actor:'';
            };
            $authorize=static function(array $scope) use ($merchant,$actor,$body): bool {
                return ($scope['action']??null)==='ship'
                    && ($scope['merchant_id']??null)===(string)$merchant
                    && ($scope['actor_user_id']??null)===(string)$actor
                    && ($scope['order_public_id']??null)===$body['order_public_id']
                    && ($scope['shipment_key']??null)===$body['shipment_key']
                    && ($scope['carrier_code']??null)===$body['carrier_code']
                    && ($scope['tracking_number']??null)===$body['tracking_number'];
            };
            $result=OrderFulfillmentService::ship($db,$merchant,$actor,$body['order_public_id'],$body['shipment_key'],$body['carrier_code'],$body['tracking_number'],$auth,$authorize);
            return self::ok($result);
        } catch (\DomainException $e) {
            $code=$e->getMessage();
            return match($code) {
                'FORBIDDEN'=>self::error('FORBIDDEN',403),
                'ORDER_NOT_FOUND'=>self::error('NOT_FOUND',404),
                'FULFILLMENT_DISABLED'=>self::error('SERVICE_UNAVAILABLE',503),
                'INVALID_SHIPMENT','INVALID_STATE','INVALID_ACCOUNT','INVALID_MERCHANT','PAYMENT_NOT_VERIFIED','DELIVERY_REQUIRED','SHIPMENT_CONFLICT','EMPTY_ORDER','INVALID_ORDER_ITEM'=>self::error($code,422),
                default=>self::error('SERVICE_UNAVAILABLE',503)
            };
        } catch (PDOException|\RuntimeException $e) {
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    /** Platform enable/disable provider record. No commission or settlement. */
    public static function setProviderStatus(Request $request): Response
    {
        try {
            $db=self::db();
            $s=self::session($db,$request);
            if (!$s) return self::error('UNAUTHENTICATED',401);
            if ($s['portal']!=='admin' || $s['merchant_id']!==null) return self::error('FORBIDDEN',403);
            $permissions=self::permissions($db,(int)$s['user_id'],'admin',null);
            if (!in_array('admin-providers',$permissions,true)) return self::error('FORBIDDEN',403);
            if ($request->get('merchant_id')!==null || $request->get('role')!==null) return self::error('INVALID_REQUEST',422);
            $body=json_decode($request->getContent(),true);
            if (!is_array($body)
                || !is_string($body['provider_id']??null) || !preg_match('/^[1-9][0-9]{0,19}$/D',$body['provider_id'])
                || !array_key_exists('status',$body) || !in_array($body['status'],[0,1,'0','1'],true)
                || !is_string($body['reason_code']??null) || !preg_match('/^[a-z0-9_-]{1,64}$/D',$body['reason_code'])) {
                return self::error('INVALID_REQUEST',422);
            }
            require_once __DIR__.'/ProviderOps.php';
            $actor=(int)$s['user_id'];
            $tokenHash=$s['token_hash'];
            $status=(int)$body['status'];
            $auth=static function(PDO $d) use ($tokenHash,$actor): string {
                $stmt=$d->prepare('SELECT user_id FROM auth_sessions WHERE token_hash=? AND portal=? AND merchant_id IS NULL AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP()');
                $stmt->execute([$tokenHash,'admin']);
                $ok=$stmt->fetchColumn();
                return $ok!==false&&(int)$ok===$actor?(string)$actor:'';
            };
            $authorize=static function(array $scope) use ($actor,$body,$status): bool {
                return ($scope['action']??null)==='provider_status_set'
                    && ($scope['actor_user_id']??null)===(string)$actor
                    && ($scope['provider_id']??null)===$body['provider_id']
                    && ($scope['status']??null)===$status
                    && ($scope['reason_code']??null)===$body['reason_code'];
            };
            $result=ProviderOps::setStatus($db,$actor,$body['provider_id'],$status,$body['reason_code'],$auth,$authorize);
            return self::ok($result);
        } catch (\DomainException $e) {
            $code=$e->getMessage();
            return match($code) {
                'FORBIDDEN'=>self::error('FORBIDDEN',403),
                'NOT_FOUND'=>self::error('NOT_FOUND',404),
                'PROVIDER_OPS_DISABLED'=>self::error('SERVICE_UNAVAILABLE',503),
                'INVALID_STATUS','INVALID_ACCOUNT','STATUS_CONFLICT'=>self::error($code,422),
                default=>self::error('SERVICE_UNAVAILABLE',503)
            };
        } catch (PDOException|\RuntimeException $e) {
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    /** Platform admin review of merchant onboarding. No settlement or fund movement. */
    public static function reviewMerchantOnboarding(Request $request): Response
    {
        try {
            $db=self::db();
            $s=self::session($db,$request);
            if (!$s) return self::error('UNAUTHENTICATED',401);
            if ($s['portal']!=='admin' || $s['merchant_id']!==null) return self::error('FORBIDDEN',403);
            $permissions=self::permissions($db,(int)$s['user_id'],'admin',null);
            if (!in_array('admin-merchant-onboarding-requests',$permissions,true)) return self::error('FORBIDDEN',403);
            if ($request->get('merchant_id')!==null || $request->get('role')!==null) return self::error('INVALID_REQUEST',422);
            $body=json_decode($request->getContent(),true);
            if (!is_array($body)
                || !is_string($body['request_id']??null) || !preg_match('/^[1-9][0-9]{0,19}$/D',$body['request_id'])
                || !is_string($body['decision']??null) || !in_array($body['decision'],['approved','rejected'],true)
                || !is_string($body['reason_code']??null) || !preg_match('/^[a-z0-9_-]{1,64}$/D',$body['reason_code'])) {
                return self::error('INVALID_REQUEST',422);
            }
            $reasonText=$body['review_reason']??null;
            if ($reasonText!==null && (!is_string($reasonText) || strlen($reasonText)<1 || strlen($reasonText)>500)) {
                return self::error('INVALID_REQUEST',422);
            }
            require_once __DIR__.'/MerchantOnboardingOps.php';
            if (!MerchantOnboardingOps::available($db)) return self::error('SERVICE_UNAVAILABLE',503);
            $actor=(int)$s['user_id'];
            $tokenHash=$s['token_hash'];
            $auth=static function(PDO $d) use ($tokenHash,$actor): string {
                $stmt=$d->prepare('SELECT user_id FROM auth_sessions WHERE token_hash=? AND portal=? AND merchant_id IS NULL AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP()');
                $stmt->execute([$tokenHash,'admin']);
                $ok=$stmt->fetchColumn();
                return $ok!==false&&(int)$ok===$actor?(string)$actor:'';
            };
            $authorize=static function(array $scope) use ($actor,$body): bool {
                return ($scope['action']??null)==='merchant_onboarding_review'
                    && ($scope['actor_user_id']??null)===(string)$actor
                    && ($scope['request_id']??null)===$body['request_id']
                    && ($scope['decision']??null)===$body['decision']
                    && ($scope['reason_code']??null)===$body['reason_code'];
            };
            $result=MerchantOnboardingOps::review($db,$actor,$body['request_id'],$body['decision'],$body['reason_code'],$reasonText,$auth,$authorize);
            return self::ok($result);
        } catch (\DomainException $e) {
            $code=$e->getMessage();
            return match($code) {
                'FORBIDDEN'=>self::error('FORBIDDEN',403),
                'NOT_FOUND'=>self::error('NOT_FOUND',404),
                'ONBOARDING_DISABLED'=>self::error('SERVICE_UNAVAILABLE',503),
                'INVALID_REVIEW','INVALID_ACCOUNT','REVIEW_CONFLICT'=>self::error($code,422),
                default=>self::error('SERVICE_UNAVAILABLE',503)
            };
        } catch (PDOException|\RuntimeException $e) {
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    /** Merchant-owner submits a draft onboarding request. */
    public static function submitMerchantOnboarding(Request $request): Response
    {
        try {
            $db=self::db();
            $s=self::session($db,$request);
            if (!$s) return self::error('UNAUTHENTICATED',401);
            if ($s['portal']!=='merchant' || $s['merchant_id']===null) return self::error('FORBIDDEN',403);
            $merchant=(int)$s['merchant_id'];
            $permissions=self::permissions($db,(int)$s['user_id'],'merchant',$merchant);
            if (!in_array('merchant-onboarding-requests',$permissions,true)) return self::error('FORBIDDEN',403);
            if ($request->get('merchant_id')!==null || $request->get('role')!==null) return self::error('INVALID_REQUEST',422);
            $body=json_decode($request->getContent(),true);
            if (!is_array($body)
                || !is_string($body['request_id']??null) || !preg_match('/^[1-9][0-9]{0,19}$/D',$body['request_id'])
                || !is_string($body['idempotency_key']??null) || !preg_match('/^[A-Za-z0-9_-]{16,64}$/D',$body['idempotency_key'])) {
                return self::error('INVALID_REQUEST',422);
            }
            require_once __DIR__.'/MerchantOnboardingOps.php';
            if (!MerchantOnboardingOps::available($db)) return self::error('SERVICE_UNAVAILABLE',503);
            $actor=(int)$s['user_id'];
            $tokenHash=$s['token_hash'];
            $auth=static function(PDO $d) use ($tokenHash,$merchant,$actor): string {
                $stmt=$d->prepare('SELECT user_id FROM auth_sessions WHERE token_hash=? AND portal=? AND merchant_id=? AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP()');
                $stmt->execute([$tokenHash,'merchant',$merchant]);
                $ok=$stmt->fetchColumn();
                return $ok!==false&&(int)$ok===$actor?(string)$actor:'';
            };
            $authorize=static function(array $scope) use ($merchant,$actor,$body): bool {
                return ($scope['action']??null)==='merchant_onboarding_submit'
                    && ($scope['merchant_id']??null)===(string)$merchant
                    && ($scope['actor_user_id']??null)===(string)$actor
                    && ($scope['request_id']??null)===$body['request_id']
                    && ($scope['idempotency_key']??null)===$body['idempotency_key'];
            };
            $result=MerchantOnboardingOps::submit($db,$merchant,$actor,$body['request_id'],$body['idempotency_key'],$auth,$authorize);
            return self::ok($result);
        } catch (\DomainException $e) {
            $code=$e->getMessage();
            return match($code) {
                'FORBIDDEN'=>self::error('FORBIDDEN',403),
                'NOT_FOUND'=>self::error('NOT_FOUND',404),
                'ONBOARDING_DISABLED'=>self::error('SERVICE_UNAVAILABLE',503),
                'INVALID_SUBMIT','INVALID_STATE','INVALID_ACCOUNT','INVALID_MERCHANT','ALREADY_SUBMITTED','IDEMPOTENCY_CONFLICT'=>self::error($code,422),
                default=>self::error('SERVICE_UNAVAILABLE',503)
            };
        } catch (PDOException|\RuntimeException $e) {
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    /** Read formal product status gates. Does not lift SALE_NOT_READY or invent stock. */
    public static function inspectCatalogProductStatus(Request $request): Response
    {
        try {
            $db=self::db();
            $s=self::session($db,$request);
            if (!$s) return self::error('UNAUTHENTICATED',401);
            if ($s['portal']!=='admin' || $s['merchant_id']!==null) return self::error('FORBIDDEN',403);
            $permissions=self::permissions($db,(int)$s['user_id'],'admin',null);
            if (!in_array('admin-products',$permissions,true)) return self::error('FORBIDDEN',403);
            if ($request->get('merchant_id')!==null || $request->get('role')!==null) return self::error('INVALID_REQUEST',422);
            $productId=$request->get('product_id');
            if (!is_string($productId) || !preg_match('/^[1-9][0-9]{0,19}$/D',$productId) || (strlen($productId)===20 && strcmp($productId,'18446744073709551615')>0)) {
                return self::error('INVALID_REQUEST',422);
            }
            require_once __DIR__.'/CatalogProductStatus.php';
            $db->beginTransaction();
            try {
                $merchant=self::query($db,'SELECT CAST(merchant_id AS CHAR) FROM products WHERE id=CAST(? AS UNSIGNED) FOR UPDATE',[$productId])->fetchColumn();
                if ($merchant===false) {
                    $db->rollBack();
                    return self::error('NOT_FOUND',404);
                }
                $state=CatalogProductStatus::inspect($db,(string)$merchant,$productId);
                $db->commit();
                return self::ok(CatalogProductStatus::project($state,(string)$merchant,$productId));
            } catch (\DomainException $e) {
                if ($db->inTransaction()) $db->rollBack();
                $code=$e->getMessage();
                return match($code) {
                    'NOT_FOUND'=>self::error('NOT_FOUND',404),
                    'INVALID_REQUEST','PREFILL_INCOMPLETE','INVALID_CATEGORY'=>self::error($code,422),
                    default=>self::error('SERVICE_UNAVAILABLE',503)
                };
            } catch (\Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                throw $e;
            }
        } catch (PDOException|\RuntimeException $e) {
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    /**
     * Platform formal approve / publish / unpublish.
     * Keeps CatalogProductStatus gates: approve does not publish; publish requires stock.
     */
    public static function transitionCatalogProductStatus(Request $request): Response
    {
        try {
            $db=self::db();
            $s=self::session($db,$request);
            if (!$s) return self::error('UNAUTHENTICATED',401);
            if ($s['portal']!=='admin' || $s['merchant_id']!==null) return self::error('FORBIDDEN',403);
            $permissions=self::permissions($db,(int)$s['user_id'],'admin',null);
            if (!in_array('admin-products',$permissions,true)) return self::error('FORBIDDEN',403);
            if ($request->get('merchant_id')!==null || $request->get('role')!==null) return self::error('INVALID_REQUEST',422);
            $body=json_decode($request->getContent(),true);
            if (!is_array($body)
                || !is_string($body['product_id']??null) || !preg_match('/^[1-9][0-9]{0,19}$/D',$body['product_id']) || (strlen($body['product_id'])===20 && strcmp($body['product_id'],'18446744073709551615')>0)
                || !is_string($body['action']??null) || !in_array($body['action'],['approve','publish','unpublish'],true)
                || !is_string($body['expected_fingerprint']??null) || !preg_match('/\A[0-9a-f]{64}\z/D',$body['expected_fingerprint'])
                || !is_string($body['request_key']??null) || !preg_match('/\A[0-9a-f]{32}\z/D',$body['request_key'])) {
                return self::error('INVALID_REQUEST',422);
            }
            require_once __DIR__.'/CatalogProductStatus.php';
            $productId=$body['product_id'];
            $action=$body['action'];
            $expected=$body['expected_fingerprint'];
            $key=$body['request_key'];
            $db->beginTransaction();
            try {
                $merchant=self::query($db,'SELECT CAST(merchant_id AS CHAR) FROM products WHERE id=CAST(? AS UNSIGNED) FOR UPDATE',[$productId])->fetchColumn();
                if ($merchant===false) {
                    $db->rollBack();
                    return self::error('NOT_FOUND',404);
                }
                $merchant=(string)$merchant;
                $authorize=static function(array $context) use ($s,$merchant,$productId,$action,$expected,$key): bool {
                    return ($context['actor_user_id']??null)===(string)$s['user_id']
                        && ($context['merchant_id']??null)===$merchant
                        && ($context['product_id']??null)===$productId
                        && ($context['action']??null)===$action
                        && ($context['fingerprint']??null)===$expected
                        && ($context['request_key']??null)===$key;
                };
                $result=CatalogProductStatus::transition($db,$s['token_hash'],$merchant,$productId,$action,$expected,$key,$authorize);
                $db->commit();
                return self::ok([
                    'action'=>$result['action'],
                    'before'=>CatalogProductStatus::project($result['before'],$merchant,$productId),
                    'after'=>CatalogProductStatus::project($result['after'],$merchant,$productId),
                ]);
            } catch (\DomainException $e) {
                if ($db->inTransaction()) $db->rollBack();
                $code=$e->getMessage();
                return match($code) {
                    'FORBIDDEN'=>self::error('FORBIDDEN',403),
                    'NOT_FOUND'=>self::error('NOT_FOUND',404),
                    'STATUS_TRANSITION_DISABLED'=>self::error('SERVICE_UNAVAILABLE',503),
                    'VERSION_CONFLICT','IDEMPOTENCY_CONFLICT'=>self::error($code,409),
                    'INVALID_REQUEST','STATUS_CONFLICT','SALE_NOT_READY','PREFILL_INCOMPLETE','INVALID_CATEGORY'=>self::error($code,422),
                    default=>self::error('SERVICE_UNAVAILABLE',503)
                };
            } catch (\Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                throw $e;
            }
        } catch (PDOException|\RuntimeException $e) {
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    /** Platform audit-only catalog review decision. publication_allowed always false. */
    public static function decideMerchantCatalogReview(Request $request): Response
    {
        try {
            $db=self::db();$db->beginTransaction();
            $s=self::session($db,$request);
            if (!$s) {$db->rollBack();return self::error('UNAUTHENTICATED',401);}
            if ($s['portal']!=='admin'||$s['merchant_id']!==null) {$db->rollBack();return self::error('FORBIDDEN',403);}
            $actor=self::query($db,"SELECT CAST(u.id AS CHAR) FROM auth_sessions s JOIN users u ON u.id=s.user_id AND u.status=1 JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id AND r.scope='platform' AND r.code='platform-admin' WHERE s.token_hash=? AND s.portal='admin' AND s.merchant_id IS NULL AND s.revoked_at IS NULL AND s.expires_at>UTC_TIMESTAMP() FOR UPDATE",[$s['token_hash']])->fetchColumn();
            if ($actor===false) {$db->rollBack();return self::error('FORBIDDEN',403);}
            if (getenv('VALUE_CI_MERCHANT_REVIEWS')!=='1'||getenv('VALUE_CI_MERCHANT_DRAFTS')!=='1'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci'||getenv('VALUE_CI_USE_V2')!=='1') {$db->rollBack();return self::error('MERCHANT_REVIEWS_DISABLED',503);}
            $body=json_decode($request->getContent(),true);
            if (!is_array($body)
                || !is_string($body['merchant_id']??null)
                || !is_string($body['candidate_id']??null)
                || !is_string($body['revision']??null)
                || !is_string($body['decision']??null) || !in_array($body['decision'],['accept_candidate','reject_candidate'],true)
                || !is_string($body['idempotency_key']??null) || !preg_match('/\A[0-9a-f]{32}\z/D',$body['idempotency_key'])) {
                $db->rollBack();return self::error('INVALID_REQUEST',422);
            }
            require_once __DIR__.'/MerchantCatalogReviewDecision.php';
            $policy=static fn(array $v):bool=>$v['actor_user_id']===(string)$actor
                && $v['merchant_id']===$body['merchant_id']
                && $v['candidate_id']===$body['candidate_id']
                && $v['decision']===$body['decision'];
            $data=MerchantCatalogReviewDecision::record($db,$s['token_hash'],$body['merchant_id'],$body['candidate_id'],$body['revision'],$body['decision'],$body['idempotency_key'],$policy);
            $db->commit();
            return self::ok($data);
        } catch (\InvalidArgumentException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('INVALID_REQUEST',422);
        } catch (\DomainException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return match($e->getMessage()) {
                'NOT_FOUND'=>self::error('NOT_FOUND',404),
                'FORBIDDEN'=>self::error('FORBIDDEN',403),
                'VERSION_CONFLICT','REVIEW_DECISION_CONFLICT','REVIEW_DISABLED'=>self::error($e->getMessage(),$e->getMessage()==='REVIEW_DISABLED'?503:409),
                default=>self::error('SERVICE_UNAVAILABLE',503)
            };
        } catch (\Throwable $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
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
