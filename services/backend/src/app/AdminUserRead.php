<?php
declare(strict_types=1);
namespace app;
use PDO;
use InvalidArgumentException;
use DomainException;

final class AdminUserRead
{
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    private static function number(mixed $v,int $min,int $max): int
    {
        if ((!is_string($v)&&!is_int($v))||!preg_match('/\A(?:0|[1-9][0-9]{0,4})\z/D',(string)$v)||(int)$v<$min||(int)$v>$max) throw new InvalidArgumentException('INVALID_REQUEST');
        return (int)$v;
    }
    public static function tiers(PDO $db,array $query): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        if (array_diff(array_keys($query),['page','page_size','keyword'])!==[]) throw new InvalidArgumentException('INVALID_REQUEST');
        $page=self::number($query['page']??'1',1,10000);
        $size=self::number($query['page_size']??'20',1,100);
        $where=' WHERE 1=1';$args=[];
        if (array_key_exists('keyword',$query)) {
            $k=$query['keyword'];
            if (!is_string($k)||!preg_match('/\A[^\p{C}]{1,120}\z/uD',$k)||trim($k)!==$k||trim($k)==='') throw new InvalidArgumentException('INVALID_REQUEST');
            $where.=' AND (t.tier_code=? OR LOCATE(?,t.tier_name)>0)';$args=[$k,$k];
        }
        $total=(int)self::q($db,'SELECT COUNT(*) FROM membership_tiers t'.$where,$args)->fetchColumn();
        $sql='SELECT CAST(t.id AS CHAR) AS id,t.tier_code,t.tier_name,t.description,CAST(t.sort_order AS CHAR) AS sort_order,t.status,t.created_at,t.updated_at,CAST((SELECT COUNT(*) FROM membership_records r WHERE r.tier_id=t.id) AS CHAR) AS record_count FROM membership_tiers t';
        $rows=self::q($db,$sql.$where.' ORDER BY t.sort_order,t.id LIMIT '.$size.' OFFSET '.(($page-1)*$size),$args)->fetchAll();
        return ['items'=>$rows,'total'=>$total,'page'=>$page,'page_size'=>$size];
    }
    public static function read(PDO $db,array $query,bool $detail): array
    {
        if (array_diff(array_keys($query),$detail?['public_id']:['page','page_size','keyword','status'])!==[]) throw new InvalidArgumentException('INVALID_REQUEST');
        $where=' WHERE 1=1';$args=[];
        if ($detail) {
            $id=$query['public_id']??null;
            if (!is_string($id)||!preg_match('/\A[A-Za-z0-9_-]{1,36}\z/D',$id)) throw new InvalidArgumentException('INVALID_REQUEST');
            $where.=' AND u.public_id=?';$args[]=$id;
        } else {
            $page=self::number($query['page']??'1',1,10000);
            $size=self::number($query['page_size']??'20',1,100);
            if (array_key_exists('keyword',$query)) {
                $k=$query['keyword'];
                if (!is_string($k)||!preg_match('/\A[^\p{C}]{1,120}\z/uD',$k)||trim($k)!==$k||trim($k)==='') throw new InvalidArgumentException('INVALID_REQUEST');
                // Literal substring, not SQL wildcard syntax. Never search restricted contact fields.
                $where.=" AND (u.public_id=? OR LOCATE(?,COALESCE(u.nickname,''))>0 OR LOCATE(?,COALESCE(u.display_name,''))>0)";
                array_push($args,$k,$k,$k);
            }
            if (array_key_exists('status',$query)) {$where.=' AND u.status=?';$args[]=self::number($query['status'],0,255);}
        }
        $sql="SELECT u.public_id,u.status,u.nickname,u.display_name,u.registration_channel,u.created_at,u.updated_at,u.last_login_at,u.closed_at,u.locale,u.timezone_name,
          CASE WHEN u.avatar_key IS NULL OR u.avatar_key='' THEN 0 ELSE 1 END AS has_avatar,
          CASE WHEN u.phone_e164 IS NULL OR u.phone_e164='' THEN NULL WHEN u.phone_e164 REGEXP '^[+][0-9]{5,15}$' THEN CONCAT('***',RIGHT(u.phone_e164,4)) ELSE '***' END AS phone_masked,
          CASE WHEN u.email IS NULL OR u.email='' THEN NULL ELSE '***@***' END AS email_masked,
          u.phone_verified_at,u.email_verified_at,
          CAST((SELECT COUNT(*) FROM orders o WHERE o.buyer_id=u.id) AS CHAR) AS order_count,
          CAST((SELECT COUNT(*) FROM membership_records mr WHERE mr.user_id=u.id) AS CHAR) AS membership_record_count,
          CAST((SELECT COUNT(*) FROM customer_label_links cl WHERE cl.user_id=u.id) AS CHAR) AS label_count,
          CAST(latest.id AS CHAR) AS latest_membership_record_id, latest.status AS latest_membership_record_status,
          mt.tier_name AS latest_membership_tier_name,mt.status AS latest_membership_tier_status
          FROM users u
          LEFT JOIN membership_records latest ON latest.id=(SELECT mr.id FROM membership_records mr WHERE mr.user_id=u.id ORDER BY mr.id DESC LIMIT 1)
          LEFT JOIN membership_tiers mt ON mt.id=latest.tier_id";
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        if (!$detail) {
            // COUNT uses identical user filters, without evaluating per-row aggregates for every result.
            $total=(int)self::q($db,'SELECT COUNT(*) FROM users u'.$where,$args)->fetchColumn();
            $rows=self::q($db,$sql.$where.' ORDER BY u.id LIMIT '.$size.' OFFSET '.(($page-1)*$size),$args)->fetchAll();
            return ['items'=>$rows,'total'=>$total,'page'=>$page,'page_size'=>$size,'limit'=>$size];
        }
        $record=self::q($db,$sql.$where,$args)->fetch();
        if (!$record) throw new DomainException('NOT_FOUND');
        $members=self::q($db,"SELECT CAST(mr.id AS CHAR) AS id,mt.tier_code,mt.tier_name,mt.status AS tier_status,mr.source_kind,mr.status,mr.starts_at,mr.ends_at,mr.reviewed_at,mr.created_at FROM membership_records mr JOIN users u ON u.id=mr.user_id JOIN membership_tiers mt ON mt.id=mr.tier_id WHERE u.public_id=? ORDER BY mr.id DESC LIMIT 101",[$id])->fetchAll();
        $labels=self::q($db,"SELECT CAST(l.id AS CHAR) AS id,l.label_code,l.label_name,l.status,cl.created_at FROM customer_label_links cl JOIN users u ON u.id=cl.user_id JOIN customer_labels l ON l.id=cl.label_id WHERE u.public_id=? ORDER BY l.id LIMIT 101",[$id])->fetchAll();
        $security=self::q($db,"SELECT e.event_kind,e.outcome,e.channel,e.created_at FROM account_security_events e JOIN users u ON u.id=e.user_id WHERE u.public_id=? ORDER BY e.id DESC LIMIT 101",[$id])->fetchAll();
        return ['record'=>$record,'membership_records'=>array_slice($members,0,100),'labels'=>array_slice($labels,0,100),'security_events'=>array_slice($security,0,100),'truncated'=>count($members)>100||count($labels)>100||count($security)>100];
    }
}
