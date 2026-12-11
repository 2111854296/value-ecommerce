<?php
declare(strict_types=1);
namespace app;

use PDO;
use InvalidArgumentException;
use DomainException;
use LogicException;

/** Platform notification projection only; caller must enforce platform-admin. */
final class AdminNotificationRead
{
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    private static function number(mixed $v,int $max): int
    {
        if((!is_string($v)&&!is_int($v))||!preg_match('/\A[1-9][0-9]{0,4}\z/D',(string)$v)||(int)$v>$max)throw new InvalidArgumentException('INVALID_REQUEST');
        return (int)$v;
    }
    public static function read(PDO $db,array $query,bool $detail=false): array
    {
        if(!$db->inTransaction())throw new LogicException('Transaction required');
        $allowed=$detail?['public_id']:['page','page_size','keyword'];
        if(array_diff(array_keys($query),$allowed)!==[])throw new InvalidArgumentException('INVALID_REQUEST');
        $fields='n.public_id,n.title,n.published_at,u.public_id AS publisher_public_id,CAST((SELECT COUNT(*) FROM app_notification_inbox i WHERE i.notification_id=n.id) AS CHAR) AS recipient_count,CAST((SELECT COUNT(*) FROM app_notification_inbox i WHERE i.notification_id=n.id AND i.read_at IS NOT NULL) AS CHAR) AS read_count,CAST((SELECT COUNT(*) FROM app_notification_inbox i WHERE i.notification_id=n.id AND i.read_at IS NULL) AS CHAR) AS unread_count';
        $from=' FROM app_notifications n JOIN users u ON u.id=n.publisher_user_id WHERE 1=1';
        if($detail){
            $id=$query['public_id']??null;
            if(!is_string($id)||!preg_match('/\A[A-Za-z0-9_-]{1,36}\z/D',$id))throw new InvalidArgumentException('INVALID_REQUEST');
            $record=self::q($db,'SELECT '.$fields.',n.body_text'.$from.' AND n.public_id=?',[$id])->fetch(PDO::FETCH_ASSOC);
            if(!$record)throw new DomainException('NOT_FOUND');
            return ['record'=>$record];
        }
        $page=self::number($query['page']??'1',10000);$size=self::number($query['page_size']??'20',100);
        $keyword=$query['keyword']??'';
        if(!is_string($keyword)||!mb_check_encoding($keyword,'UTF-8')||mb_strlen($keyword,'UTF-8')>200||preg_match('/[\x00-\x1f\x7f]/',$keyword))throw new InvalidArgumentException('INVALID_REQUEST');
        $args=[];
        if($keyword!==''){
            // Literal search; wildcard characters are not a query language.
            $from.=" AND n.title LIKE ? ESCAPE '!'";
            $args[]='%'.strtr($keyword,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        }
        $total=(string)self::q($db,'SELECT COUNT(*)'.$from,$args)->fetchColumn();
        $items=self::q($db,'SELECT '.$fields.$from.' ORDER BY n.published_at DESC,n.id DESC LIMIT '.$size.' OFFSET '.(($page-1)*$size),$args)->fetchAll(PDO::FETCH_ASSOC);
        return ['items'=>$items,'total'=>$total,'page'=>$page,'page_size'=>$size];
    }
}
