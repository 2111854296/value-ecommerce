<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;
use InvalidArgumentException;
use LogicException;

/**
 * Internal write primitives. Default deny; trusted server policy must explicitly
 * approve exact actor, action and target. Never bind policy to request input.
 * Caller owns transaction and MUST roll back on any exception.
 * No routes or production policy are provided by this candidate.
 */
final class AppMessagingWrite
{
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    private static function actor(PDO $db,string $actor): void
    {
        if(!$db->inTransaction())throw new LogicException('Transaction required');
        if(!preg_match('/\A[1-9][0-9]{0,19}\z/D',$actor)||(strlen($actor)===20&&strcmp($actor,'18446744073709551615')>0))throw new InvalidArgumentException('INVALID_REQUEST');
        if(self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$actor])->fetchColumn()===false)throw new DomainException('FORBIDDEN');
    }
    private static function permit(?callable $policy,string $action,string $actor,array $targets): void
    {
        if($policy===null||$policy($action,$actor,$targets)!==true)throw new DomainException('CAPABILITY_DISABLED');
    }
    private static function key(string $key,int $max=80): string
    {
        if(strlen($key)>$max||!preg_match('/\A[A-Za-z0-9_-]+\z/D',$key))throw new InvalidArgumentException('INVALID_REQUEST');
        return $key;
    }
    private static function body(string $v,int $max): string
    {
        if(!mb_check_encoding($v,'UTF-8')||trim($v)===''||mb_strlen($v,'UTF-8')>$max||strlen($v)>60000||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$v))throw new InvalidArgumentException('INVALID_REQUEST');
        return $v;
    }
    private static function uuid(): string
    {
        $b=random_bytes(16);$b[6]=chr((ord($b[6])&15)|64);$b[8]=chr((ord($b[8])&63)|128);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex($b),4));
    }
    /** Exact explicit recipient set, no broadcast or external delivery. */
    public static function publish(PDO $db,string $actor,string $request,string $title,string $body,array $recipients,?callable $policy=null): array
    {
        self::actor($db,$actor);self::key($request);self::body($title,200);self::body($body,10000);
        if(!array_is_list($recipients)||count($recipients)<1||count($recipients)>100)throw new InvalidArgumentException('INVALID_REQUEST');
        foreach($recipients as $r){if(!is_string($r))throw new InvalidArgumentException('INVALID_REQUEST');self::key($r,36);}
        if(count(array_unique($recipients,SORT_STRING))!==count($recipients))throw new InvalidArgumentException('INVALID_REQUEST');
        sort($recipients,SORT_STRING);
        self::permit($policy,'publish',$actor,$recipients);
        $ids=[];
        foreach($recipients as $r){
            $row=self::q($db,'SELECT CAST(id AS CHAR) AS id,public_id FROM users WHERE public_id=? AND status=1 FOR UPDATE',[$r])->fetch(PDO::FETCH_ASSOC);
            if(!$row||$row['public_id']!==$r)throw new DomainException('NOT_FOUND');
            $ids[]=$row['id'];
        }
        $prior=self::q($db,'SELECT CAST(id AS CHAR) AS id,public_id,title,body_text FROM app_notifications WHERE publisher_user_id=? AND publish_key=? FOR UPDATE',[$actor,$request])->fetch(PDO::FETCH_ASSOC);
        if($prior){
            $existing=self::q($db,'SELECT CAST(user_id AS CHAR) FROM app_notification_inbox WHERE notification_id=? FOR UPDATE',[$prior['id']])->fetchAll(PDO::FETCH_COLUMN);
            sort($existing,SORT_STRING);$expected=$ids;sort($expected,SORT_STRING);
            if($prior['title']!==$title||$prior['body_text']!==$body||$existing!==$expected)throw new DomainException('IDEMPOTENCY_CONFLICT');
            return ['public_id'=>$prior['public_id'],'recipient_count'=>count($ids)];
        }
        $public=self::uuid();
        self::q($db,'INSERT INTO app_notifications(public_id,publisher_user_id,publish_key,title,body_text,published_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP())',[$public,$actor,$request,$title,$body]);
        $id=$db->lastInsertId();
        foreach($ids as $recipient)self::q($db,'INSERT INTO app_notification_inbox(user_id,notification_id,received_at) VALUES(?,?,UTC_TIMESTAMP())',[$recipient,$id]);
        return ['public_id'=>$public,'recipient_count'=>count($ids)];
    }
    /** Existing two-member conversation only. Creation policy remains blocked. */
    public static function send(PDO $db,string $actor,string $conversation,string $request,string $body,?callable $policy=null): array
    {
        self::actor($db,$actor);self::key($conversation,36);self::key($request);self::body($body,4000);
        self::permit($policy,'send',$actor,[$conversation]);
        $member=self::q($db,'SELECT CAST(c.id AS CHAR) FROM app_private_conversations c JOIN app_private_members p ON p.conversation_id=c.id WHERE c.public_id=? AND p.user_id=? FOR UPDATE',[$conversation,$actor])->fetchColumn();
        if($member===false)throw new DomainException('NOT_FOUND');
        $members=self::q($db,'SELECT CAST(p.user_id AS CHAR) AS id,u.status FROM app_private_members p JOIN users u ON u.id=p.user_id WHERE p.conversation_id=? ORDER BY p.user_id FOR UPDATE',[$member])->fetchAll(PDO::FETCH_ASSOC);
        if(count($members)!==2||array_filter($members,static fn($r)=>(int)$r['status']!==1))throw new DomainException('FORBIDDEN');
        $prior=self::q($db,'SELECT public_id,body_text,created_at FROM app_private_messages WHERE conversation_id=? AND sender_user_id=? AND request_key=? FOR UPDATE',[$member,$actor,$request])->fetch(PDO::FETCH_ASSOC);
        if($prior){
            if($prior['body_text']!==$body)throw new DomainException('IDEMPOTENCY_CONFLICT');
            unset($prior['body_text']);return $prior;
        }
        $public=self::uuid();
        self::q($db,'INSERT INTO app_private_messages(public_id,conversation_id,sender_user_id,request_key,body_text,created_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP())',[$public,$member,$actor,$request,$body]);
        return self::q($db,'SELECT public_id,created_at FROM app_private_messages WHERE public_id=?',[$public])->fetch(PDO::FETCH_ASSOC);
    }
}
