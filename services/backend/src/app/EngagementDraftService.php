<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;

/** Internal preparation only. All caller authorization and consent must precede use.
 * Evidence hashes are references, NOT verified completion, views, approval or payment.
 * No external content fetching, ad delivery, click generation, reward or billing.
 */
final class EngagementDraftService
{
    private static function q(PDO $db,string $sql,array $args=[]):\PDOStatement
    {
        $st=$db->prepare($sql);$st->execute($args);return $st;
    }
    private static function title(string $title):void
    {
        if($title===''||trim($title)!==$title||!mb_check_encoding($title,'UTF-8')||mb_strlen($title,'UTF-8')>160||preg_match('/[\x00-\x1f\x7f]/',$title))throw new DomainException('INVALID_TITLE');
    }
    private static function hash(string $hash):void
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new DomainException('INVALID_HASH');
    }
    private static function active(PDO $db,int $user):void
    {
        if($user<1||!self::q($db,'SELECT id FROM users WHERE id=? AND status=1',[$user])->fetchColumn())throw new DomainException('INACTIVE_USER');
    }
    private static function merchant(PDO $db,int $merchant):void
    {
        if($merchant<1||!self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn())throw new DomainException('INVALID_MERCHANT');
    }
    private static function tx(PDO $db,int $actor,string $key,callable $fn):array
    {
        if($db->inTransaction())throw new \LogicException('Service owns transaction');
        if(!preg_match('/^[a-z0-9_-]{1,80}$/D',$key))throw new DomainException('INVALID_KEY');
        $db->beginTransaction();
        try{self::active($db,$actor);$result=$fn();$db->commit();return $result;}
        catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }
    private static function result(array $row,array $expected,string $state):array
    {
        foreach($expected as $k=>$v)if((string)$row[$k]!==(string)$v)throw new DomainException('IDEMPOTENCY_CONFLICT');
        if($row['state']!==$state)throw new DomainException('INVALID_STATE');
        return ['id'=>(string)$row['id'],'state'=>$state];
    }
    public static function task(PDO $db,int $actor,string $key,string $kind,string $title):array
    {
        self::title($title);
        if(!in_array($kind,['checkin','browse','share'],true))throw new DomainException('INVALID_KIND');
        return self::tx($db,$actor,$key,function()use($db,$actor,$key,$kind,$title){
            self::q($db,'INSERT INTO task_definitions(task_key,actor_user_id,kind,title) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE id=id',[$key,$actor,$kind,$title]);
            $r=self::q($db,'SELECT * FROM task_definitions WHERE task_key=? FOR UPDATE',[$key])->fetch(PDO::FETCH_ASSOC);
            return self::result($r,['actor_user_id'=>$actor,'kind'=>$kind,'title'=>$title],'draft');
        });
    }
    public static function submission(PDO $db,int $actor,int $user,int $task,string $key,string $hash):array
    {
        self::hash($hash);
        return self::tx($db,$actor,$key,function()use($db,$actor,$user,$task,$key,$hash){
            self::active($db,$user);
            if(!self::q($db,"SELECT id FROM task_definitions WHERE id=? AND state='draft' FOR UPDATE",[$task])->fetchColumn())throw new DomainException('INVALID_TASK');
            self::q($db,'INSERT INTO task_submissions(task_id,user_id,actor_user_id,event_key,evidence_hash) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id',[$task,$user,$actor,$key,$hash]);
            $r=self::q($db,'SELECT * FROM task_submissions WHERE task_id=? AND user_id=? AND event_key=? FOR UPDATE',[$task,$user,$key])->fetch(PDO::FETCH_ASSOC);
            return self::result($r,['actor_user_id'=>$actor,'evidence_hash'=>$hash],'unverified');
        });
    }
    public static function placement(PDO $db,int $actor,string $key,string $title):array
    {
        self::title($title);
        return self::tx($db,$actor,$key,function()use($db,$actor,$key,$title){
            self::q($db,'INSERT INTO ad_placements(placement_key,title,actor_user_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE id=id',[$key,$title,$actor]);
            $r=self::q($db,'SELECT * FROM ad_placements WHERE placement_key=? FOR UPDATE',[$key])->fetch(PDO::FETCH_ASSOC);
            return self::result($r,['actor_user_id'=>$actor,'title'=>$title],'draft');
        });
    }
    public static function content(PDO $db,int $actor,int $merchant,int $placement,string $key,string $title,string $hash):array
    {
        self::title($title);self::hash($hash);
        return self::tx($db,$actor,$key,function()use($db,$actor,$merchant,$placement,$key,$title,$hash){
            self::merchant($db,$merchant);
            if(!self::q($db,"SELECT id FROM ad_placements WHERE id=? AND state='draft'",[$placement])->fetchColumn())throw new DomainException('INVALID_PLACEMENT');
            self::q($db,'INSERT INTO ad_content_drafts(merchant_id,placement_id,actor_user_id,version_key,title,content_hash) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id',[$merchant,$placement,$actor,$key,$title,$hash]);
            $r=self::q($db,'SELECT * FROM ad_content_drafts WHERE merchant_id=? AND version_key=? FOR UPDATE',[$merchant,$key])->fetch(PDO::FETCH_ASSOC);
            return self::result($r,['actor_user_id'=>$actor,'placement_id'=>$placement,'title'=>$title,'content_hash'=>$hash],'draft');
        });
    }
    private static function requireContent(PDO $db,int $merchant,int $content):void
    {
        if(!self::q($db,"SELECT id FROM ad_content_drafts WHERE merchant_id=? AND id=? AND state='draft' FOR UPDATE",[$merchant,$content])->fetchColumn())throw new DomainException('CONTENT_NOT_FOUND');
    }
    public static function review(PDO $db,int $actor,int $merchant,int $content,string $key):array
    {
        return self::tx($db,$actor,$key,function()use($db,$actor,$merchant,$content,$key){
            self::merchant($db,$merchant);self::requireContent($db,$merchant,$content);
            $prior=self::q($db,'SELECT * FROM ad_review_requests WHERE merchant_id=? AND request_key=? FOR UPDATE',[$merchant,$key])->fetch(PDO::FETCH_ASSOC);
            if($prior)return self::result($prior,['actor_user_id'=>$actor,'content_id'=>$content],'pending_review');
            if(self::q($db,'SELECT id FROM ad_review_requests WHERE merchant_id=? AND content_id=?',[$merchant,$content])->fetchColumn())throw new DomainException('REVIEW_ALREADY_REQUESTED');
            self::q($db,'INSERT INTO ad_review_requests(merchant_id,content_id,actor_user_id,request_key) VALUES (?,?,?,?)',[$merchant,$content,$actor,$key]);
            return ['id'=>$db->lastInsertId(),'state'=>'pending_review'];
        });
    }
    public static function report(PDO $db,int $actor,int $merchant,int $content,int $user,string $key,string $hash):array
    {
        self::hash($hash);
        return self::tx($db,$actor,$key,function()use($db,$actor,$merchant,$content,$user,$key,$hash){
            self::merchant($db,$merchant);self::requireContent($db,$merchant,$content);self::active($db,$user);
            self::q($db,'INSERT INTO ad_view_reports(merchant_id,content_id,user_id,actor_user_id,event_key,evidence_hash) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id',[$merchant,$content,$user,$actor,$key,$hash]);
            $r=self::q($db,'SELECT * FROM ad_view_reports WHERE merchant_id=? AND content_id=? AND user_id=? AND event_key=? FOR UPDATE',[$merchant,$content,$user,$key])->fetch(PDO::FETCH_ASSOC);
            return self::result($r,['actor_user_id'=>$actor,'evidence_hash'=>$hash],'unverified');
        });
    }
}
