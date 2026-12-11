<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;
use InvalidArgumentException;
use LogicException;

/**
 * Internal service only. The caller must supply the authenticated consumer's
 * user ID from a verified session, never a request parameter. No HTTP routes.
 * Caller owns transaction and rollback. Every method rechecks active account.
 */
final class AppMessagingService
{
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    private static function actor(PDO $db,string $actor): void
    {
        if (!$db->inTransaction()) throw new LogicException('Transaction required');
        if (!preg_match('/\A[1-9][0-9]{0,19}\z/D',$actor) || (strlen($actor)===20 && strcmp($actor,'18446744073709551615')>0)) throw new InvalidArgumentException('INVALID_REQUEST');
        if (self::q($db,'SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE',[$actor])->fetchColumn()===false) throw new DomainException('FORBIDDEN');
    }
    private static function key(string $value): string
    {
        if (!preg_match('/\A[A-Za-z0-9_-]{1,36}\z/D',$value)) throw new InvalidArgumentException('INVALID_REQUEST');
        return $value;
    }
    private static function page(int $page,int $size): string
    {
        if ($page<1||$page>10000||$size<1||$size>100) throw new InvalidArgumentException('INVALID_REQUEST');
        return ' LIMIT '.$size.' OFFSET '.(($page-1)*$size);
    }
    private static function row(\PDOStatement $s): array
    {
        $row=$s->fetch(PDO::FETCH_ASSOC);
        if ($row===false) throw new DomainException('NOT_FOUND');
        return $row;
    }
    private static function member(PDO $db,string $actor,string $conversation): array
    {
        return self::row(self::q($db,'SELECT CAST(c.id AS CHAR) AS id,p.joined_at FROM app_private_conversations c JOIN app_private_members p ON p.conversation_id=c.id WHERE c.public_id=? AND p.user_id=? FOR UPDATE',[self::key($conversation),$actor]));
    }
    public static function inbox(PDO $db,string $actor,int $page=1,int $size=20,bool $unreadOnly=false): array
    {
        self::actor($db,$actor);$limit=self::page($page,$size);
        $from=' FROM app_notification_inbox i JOIN app_notifications n ON n.id=i.notification_id WHERE i.user_id=?'.($unreadOnly?' AND i.read_at IS NULL':'');
        $total=(string)self::q($db,'SELECT COUNT(*)'.$from,[$actor])->fetchColumn();
        $items=self::q($db,'SELECT n.public_id,n.title,n.published_at,i.received_at,i.read_at'.$from.' ORDER BY i.received_at DESC,i.notification_id DESC'.$limit,[$actor])->fetchAll(PDO::FETCH_ASSOC);
        return ['items'=>$items,'total'=>$total,'page'=>$page,'page_size'=>$size];
    }
    public static function notification(PDO $db,string $actor,string $notice): array
    {
        self::actor($db,$actor);
        return self::row(self::q($db,'SELECT n.public_id,n.title,n.body_text,n.published_at,i.received_at,i.read_at FROM app_notification_inbox i JOIN app_notifications n ON n.id=i.notification_id WHERE i.user_id=? AND n.public_id=?',[$actor,self::key($notice)]));
    }
    public static function readNotification(PDO $db,string $actor,string $notice): array
    {
        self::actor($db,$actor);
        $row=self::row(self::q($db,'SELECT CAST(i.notification_id AS CHAR) AS id FROM app_notification_inbox i JOIN app_notifications n ON n.id=i.notification_id WHERE i.user_id=? AND n.public_id=? FOR UPDATE',[$actor,self::key($notice)]));
        self::q($db,'UPDATE app_notification_inbox SET read_at=UTC_TIMESTAMP() WHERE user_id=? AND notification_id=? AND read_at IS NULL',[$actor,$row['id']]);
        return self::notification($db,$actor,$notice);
    }
    public static function conversations(PDO $db,string $actor,int $page=1,int $size=20): array
    {
        self::actor($db,$actor);$limit=self::page($page,$size);
        $from=' FROM app_private_members p JOIN app_private_conversations c ON c.id=p.conversation_id WHERE p.user_id=?';
        $total=(string)self::q($db,'SELECT COUNT(*)'.$from,[$actor])->fetchColumn();
        $sql='SELECT c.public_id,c.created_at,p.joined_at,CAST((SELECT COUNT(*) FROM app_private_messages m LEFT JOIN app_private_message_receipts r ON r.conversation_id=m.conversation_id AND r.message_id=m.id AND r.user_id=p.user_id WHERE m.conversation_id=c.id AND m.created_at>=p.joined_at AND m.sender_user_id<>p.user_id AND r.message_id IS NULL) AS CHAR) AS unread_count'.$from.' ORDER BY c.id DESC'.$limit;
        return ['items'=>self::q($db,$sql,[$actor])->fetchAll(PDO::FETCH_ASSOC),'total'=>$total,'page'=>$page,'page_size'=>$size];
    }
    public static function history(PDO $db,string $actor,string $conversation,?string $before=null,int $size=20): array
    {
        self::actor($db,$actor);self::page(1,$size);
        $member=self::member($db,$actor,$conversation);
        $args=[$actor,$member['id'],$member['joined_at']];
        $where=' WHERE m.conversation_id=? AND m.created_at>=?';
        if ($before!==null) {
            $cursor=self::row(self::q($db,'SELECT CAST(id AS CHAR) AS id FROM app_private_messages WHERE conversation_id=? AND public_id=? AND created_at>=?',[$member['id'],self::key($before),$member['joined_at']]));
            $where.=' AND m.id<?';$args[]=$cursor['id'];
        }
        $sql='SELECT m.public_id,u.public_id AS sender_public_id,m.body_text,m.created_at,r.read_at FROM app_private_messages m JOIN users u ON u.id=m.sender_user_id LEFT JOIN app_private_message_receipts r ON r.conversation_id=m.conversation_id AND r.message_id=m.id AND r.user_id=?'.$where.' ORDER BY m.id DESC LIMIT '.($size+1);
        $items=self::q($db,$sql,$args)->fetchAll(PDO::FETCH_ASSOC);
        $more=count($items)>$size;
        if ($more) array_pop($items);
        return ['items'=>$items,'next_before'=>$more?$items[count($items)-1]['public_id']:null];
    }
    public static function readMessage(PDO $db,string $actor,string $conversation,string $message): array
    {
        self::actor($db,$actor);$member=self::member($db,$actor,$conversation);
        $row=self::row(self::q($db,'SELECT CAST(id AS CHAR) AS id,CAST(sender_user_id AS CHAR) AS sender FROM app_private_messages WHERE conversation_id=? AND public_id=? AND created_at>=? FOR UPDATE',[$member['id'],self::key($message),$member['joined_at']]));
        if ($row['sender']===$actor) throw new DomainException('INVALID_REQUEST');
        self::q($db,'INSERT INTO app_private_message_receipts(conversation_id,message_id,user_id,read_at) VALUES(?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE read_at=read_at',[$member['id'],$row['id'],$actor]);
        $read=self::q($db,'SELECT read_at FROM app_private_message_receipts WHERE conversation_id=? AND message_id=? AND user_id=?',[$member['id'],$row['id'],$actor])->fetchColumn();
        return ['public_id'=>$message,'read_at'=>$read];
    }
    public static function unread(PDO $db,string $actor): array
    {
        self::actor($db,$actor);
        $notices=(string)self::q($db,'SELECT COUNT(*) FROM app_notification_inbox WHERE user_id=? AND read_at IS NULL',[$actor])->fetchColumn();
        $messages=(string)self::q($db,'SELECT COUNT(*) FROM app_private_members p JOIN app_private_messages m ON m.conversation_id=p.conversation_id AND m.created_at>=p.joined_at LEFT JOIN app_private_message_receipts r ON r.conversation_id=m.conversation_id AND r.message_id=m.id AND r.user_id=p.user_id WHERE p.user_id=? AND m.sender_user_id<>p.user_id AND r.message_id IS NULL',[$actor])->fetchColumn();
        return ['notifications'=>$notices,'private_messages'=>$messages];
    }
}
