<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;

/** Internal review preparation, not a rank or financial execution service.
 * Caller must authorize every subject, merchant and actor. No public mutation route.
 */
final class ReviewDraftService
{
    private static function q(PDO $db,string $sql,array $args=[]):\PDOStatement
    {
        $st=$db->prepare($sql);$st->execute($args);return $st;
    }
    private static function tx(PDO $db,int $actor,string $key,callable $fn):array
    {
        if($db->inTransaction())throw new \LogicException('Service owns transaction');
        if($actor<1||!preg_match('/^[a-z0-9_-]{1,80}$/D',$key))throw new DomainException('INVALID_DRAFT');
        $db->beginTransaction();
        try{
            if(!self::q($db,'SELECT id FROM users WHERE id=? AND status=1',[$actor])->fetchColumn())throw new DomainException('INACTIVE_ACTOR');
            $r=$fn();$db->commit();return $r;
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
    private static function result(array $row,array $expected):array
    {
        foreach($expected as $key=>$value)if((string)$row[$key]!== (string)$value)throw new DomainException('IDEMPOTENCY_CONFLICT');
        if($row['state']!=='draft')throw new DomainException('INVALID_STATE');
        return ['id'=>(string)$row['id'],'state'=>'draft'];
    }
    public static function rankVersion(PDO $db,int $actor,string $key,array $labels):array
    {
        if(!array_is_list($labels)||count($labels)!==8)throw new DomainException('INVALID_RANKS');
        foreach($labels as $label)if(!is_string($label)||trim($label)!==$label||$label===''||mb_strlen($label,'UTF-8')>100||!mb_check_encoding($label,'UTF-8')||preg_match('/[\x00-\x1f\x7f]/',$label))throw new DomainException('INVALID_RANKS');
        if(count(array_unique($labels))!==8)throw new DomainException('INVALID_RANKS');
        $hash=hash('sha256',json_encode($labels,JSON_THROW_ON_ERROR));
        return self::tx($db,$actor,$key,function()use($db,$actor,$key,$labels,$hash){
            self::q($db,'INSERT INTO rank_config_versions(version_key,actor_user_id,config_hash) VALUES (?,?,?) ON DUPLICATE KEY UPDATE id=id',[$key,$actor,$hash]);
            $row=self::q($db,'SELECT id,actor_user_id,config_hash,state FROM rank_config_versions WHERE version_key=? FOR UPDATE',[$key])->fetch(PDO::FETCH_ASSOC);
            $r=self::result($row,['actor_user_id'=>$actor,'config_hash'=>$hash]);
            $existing=self::q($db,'SELECT ordinal,label FROM rank_definitions WHERE version_id=? ORDER BY ordinal',[$row['id']])->fetchAll(PDO::FETCH_ASSOC);
            if(!$existing){
                foreach($labels as $i=>$label)self::q($db,'INSERT INTO rank_definitions(version_id,ordinal,label) VALUES (?,?,?)',[$row['id'],$i+1,$label]);
            }else{
                if(count($existing)!==8)throw new DomainException('VERSION_INCONSISTENT');
                foreach($existing as $i=>$rank)if((int)$rank['ordinal']!==$i+1||$rank['label']!==$labels[$i])throw new DomainException('VERSION_INCONSISTENT');
            }
            return $r;
        });
    }
    public static function promotion(PDO $db,int $actor,int $user,int $version,int $ordinal,string $key):array
    {
        if(min($user,$version)<1||$ordinal<1||$ordinal>8)throw new DomainException('INVALID_DRAFT');
        return self::tx($db,$actor,$key,function()use($db,$actor,$user,$version,$ordinal,$key){
            if(!self::q($db,'SELECT id FROM users WHERE id=? AND status=1',[$user])->fetchColumn())throw new DomainException('INACTIVE_SUBJECT');
            if(!self::q($db,"SELECT r.ordinal FROM rank_definitions r JOIN rank_config_versions v ON v.id=r.version_id WHERE r.version_id=? AND r.ordinal=? AND v.state='draft'",[$version,$ordinal])->fetchColumn())throw new DomainException('INVALID_RANK');
            self::q($db,'INSERT INTO rank_review_requests(user_id,actor_user_id,version_id,target_ordinal,request_key) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id',[$user,$actor,$version,$ordinal,$key]);
            $row=self::q($db,'SELECT id,actor_user_id,version_id,target_ordinal,state FROM rank_review_requests WHERE user_id=? AND request_key=? FOR UPDATE',[$user,$key])->fetch(PDO::FETCH_ASSOC);
            return self::result($row,['actor_user_id'=>$actor,'version_id'=>$version,'target_ordinal'=>$ordinal]);
        });
    }
    private static function merchant(PDO $db,int $merchant):void
    {
        if(!self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn())throw new DomainException('INVALID_MERCHANT');
    }
    public static function concession(PDO $db,int $actor,int $merchant,string $key):array
    {
        if($merchant<1)throw new DomainException('INVALID_DRAFT');
        return self::tx($db,$actor,$key,function()use($db,$actor,$merchant,$key){
            self::merchant($db,$merchant);
            self::q($db,'INSERT INTO merchant_concession_drafts(merchant_id,actor_user_id,version_key) VALUES (?,?,?) ON DUPLICATE KEY UPDATE id=id',[$merchant,$actor,$key]);
            $row=self::q($db,'SELECT id,actor_user_id,state FROM merchant_concession_drafts WHERE merchant_id=? AND version_key=? FOR UPDATE',[$merchant,$key])->fetch(PDO::FETCH_ASSOC);
            return self::result($row,['actor_user_id'=>$actor]);
        });
    }
    public static function tip(PDO $db,int $actor,int $merchant,int $order,int $config,string $key):array
    {
        if(min($merchant,$order,$config)<1)throw new DomainException('INVALID_DRAFT');
        return self::tx($db,$actor,$key,function()use($db,$actor,$merchant,$order,$config,$key){
            self::merchant($db,$merchant);
            if(!self::q($db,"SELECT id FROM merchant_concession_drafts WHERE merchant_id=? AND id=? AND state='draft'",[$merchant,$config])->fetchColumn())throw new DomainException('INVALID_CONFIG');
            if(!self::q($db,'SELECT id FROM orders WHERE merchant_id=? AND id=?',[$merchant,$order])->fetchColumn())throw new DomainException('ORDER_NOT_FOUND');
            self::q($db,'INSERT INTO merchant_tip_intents(merchant_id,order_id,config_id,actor_user_id,event_key) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id',[$merchant,$order,$config,$actor,$key]);
            $row=self::q($db,'SELECT id,order_id,config_id,actor_user_id,state FROM merchant_tip_intents WHERE merchant_id=? AND event_key=? FOR UPDATE',[$merchant,$key])->fetch(PDO::FETCH_ASSOC);
            return self::result($row,['order_id'=>$order,'config_id'=>$config,'actor_user_id'=>$actor]);
        });
    }
}
