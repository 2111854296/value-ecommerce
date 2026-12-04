<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;

/** Internal metadata only. Caller must authorize merchant, creator, actor and content rights.
 * Immutable version metadata and product links; no upload, playback, publishing, or commissions.
 */
final class VideoDraftService
{
    private static function q(PDO $db,string $sql,array $args=[]):\PDOStatement
    {
        $st=$db->prepare($sql);$st->execute($args);return $st;
    }
    private static function active(PDO $db,int $user):void
    {
        if($user<1||!self::q($db,'SELECT id FROM users WHERE id=? AND status=1',[$user])->fetchColumn())throw new DomainException('INACTIVE_USER');
    }
    private static function tx(PDO $db,int $actor,int $merchant,string $key,callable $fn):array
    {
        if($db->inTransaction())throw new \LogicException('Service owns transaction');
        if(!preg_match('/^[a-z0-9_-]{1,80}$/D',$key))throw new DomainException('INVALID_KEY');
        $db->beginTransaction();
        try{
            self::active($db,$actor);
            if($merchant<1||!self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn())throw new DomainException('INVALID_MERCHANT');
            $result=$fn();$db->commit();return $result;
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
    private static function result(array $row,array $expected,string $state):array
    {
        foreach($expected as $k=>$v)if((string)$row[$k]!==(string)$v)throw new DomainException('IDEMPOTENCY_CONFLICT');
        if($row['state']!==$state)throw new DomainException('INVALID_STATE');
        return ['id'=>(string)$row['id'],'state'=>$state];
    }
    public static function content(PDO $db,int $actor,int $merchant,int $creator,string $kind,string $key):array
    {
        if(!in_array($kind,['merchant','creator'],true))throw new DomainException('INVALID_KIND');
        return self::tx($db,$actor,$merchant,$key,function()use($db,$actor,$merchant,$creator,$kind,$key){
            self::active($db,$creator);
            self::q($db,'INSERT INTO video_content(merchant_id,creator_user_id,actor_user_id,creator_kind,content_key) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id',[$merchant,$creator,$actor,$kind,$key]);
            $row=self::q($db,'SELECT * FROM video_content WHERE merchant_id=? AND content_key=? FOR UPDATE',[$merchant,$key])->fetch(PDO::FETCH_ASSOC);
            return self::result($row,['creator_user_id'=>$creator,'actor_user_id'=>$actor,'creator_kind'=>$kind],'draft');
        });
    }
    public static function version(PDO $db,int $actor,int $merchant,int $video,string $key,string $title,string $hash,array $products):array
    {
        if($title===''||trim($title)!==$title||!mb_check_encoding($title,'UTF-8')||mb_strlen($title,'UTF-8')>160||preg_match('/[\x00-\x1f\x7f]/',$title))throw new DomainException('INVALID_TITLE');
        if(!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new DomainException('INVALID_HASH');
        if(!array_is_list($products)||count($products)>50)throw new DomainException('INVALID_PRODUCTS');
        foreach($products as $product)if(!is_int($product)||$product<1)throw new DomainException('INVALID_PRODUCTS');
        if(count(array_unique($products))!==count($products))throw new DomainException('INVALID_PRODUCTS');
        sort($products,SORT_NUMERIC);
        return self::tx($db,$actor,$merchant,$key,function()use($db,$actor,$merchant,$video,$key,$title,$hash,$products){
            if(!self::q($db,"SELECT id FROM video_content WHERE merchant_id=? AND id=? AND state='draft' FOR UPDATE",[$merchant,$video])->fetchColumn())throw new DomainException('VIDEO_NOT_FOUND');
            $row=self::q($db,'SELECT * FROM video_versions WHERE merchant_id=? AND video_id=? AND version_key=? FOR UPDATE',[$merchant,$video,$key])->fetch(PDO::FETCH_ASSOC);
            if($row){
                $r=self::result($row,['actor_user_id'=>$actor,'title'=>$title,'content_hash'=>$hash],'draft');
                // Locking read: an earlier actor lookup can establish a stale REPEATABLE READ snapshot.
                $links=array_map('intval',self::q($db,'SELECT product_id FROM video_version_products WHERE merchant_id=? AND version_id=? ORDER BY product_id FOR UPDATE',[$merchant,$row['id']])->fetchAll(PDO::FETCH_COLUMN));
                if($links!==$products)throw new DomainException('IDEMPOTENCY_CONFLICT');
                return $r;
            }
            self::q($db,'INSERT INTO video_versions(merchant_id,video_id,actor_user_id,version_key,title,content_hash) VALUES (?,?,?,?,?,?)',[$merchant,$video,$actor,$key,$title,$hash]);
            $id=$db->lastInsertId();
            foreach($products as $product){
                if(!self::q($db,'SELECT id FROM products WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$product])->fetchColumn())throw new DomainException('PRODUCT_NOT_FOUND');
                self::q($db,'INSERT INTO video_version_products(merchant_id,version_id,product_id) VALUES (?,?,?)',[$merchant,$id,$product]);
            }
            return ['id'=>$id,'state'=>'draft'];
        });
    }
    public static function review(PDO $db,int $actor,int $merchant,int $version,string $key):array
    {
        return self::tx($db,$actor,$merchant,$key,function()use($db,$actor,$merchant,$version,$key){
            if(!self::q($db,"SELECT v.id FROM video_versions v JOIN video_content c ON c.merchant_id=v.merchant_id AND c.id=v.video_id WHERE v.merchant_id=? AND v.id=? AND v.state='draft' AND c.state='draft' FOR UPDATE",[$merchant,$version])->fetchColumn())throw new DomainException('VERSION_NOT_FOUND');
            $r=self::q($db,'SELECT * FROM video_review_requests WHERE merchant_id=? AND request_key=? FOR UPDATE',[$merchant,$key])->fetch(PDO::FETCH_ASSOC);
            if($r)return self::result($r,['actor_user_id'=>$actor,'version_id'=>$version],'pending_review');
            if(self::q($db,'SELECT id FROM video_review_requests WHERE merchant_id=? AND version_id=?',[$merchant,$version])->fetchColumn())throw new DomainException('REVIEW_ALREADY_REQUESTED');
            self::q($db,'INSERT INTO video_review_requests(merchant_id,version_id,actor_user_id,request_key) VALUES (?,?,?,?)',[$merchant,$version,$actor,$key]);
            return ['id'=>$db->lastInsertId(),'state'=>'pending_review'];
        });
    }
}
