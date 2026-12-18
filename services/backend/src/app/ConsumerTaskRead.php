<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;
use InvalidArgumentException;

/** Read-only task projection. Publication and verification remain separate workflows. */
final class ConsumerTaskRead
{
    private static function q(PDO $db,string $sql,array $args=[]):\PDOStatement
    {
        $q=$db->prepare($sql);$q->execute($args);return $q;
    }
    private static function number(mixed $v,int $max):int
    {
        if (!is_string($v)||!preg_match('/^[1-9][0-9]{0,6}$/D',$v)||(int)$v>$max) {
            throw new InvalidArgumentException('INVALID_REQUEST');
        }
        return (int)$v;
    }
    public static function read(PDO $db,string $user,string $action,array $query):array
    {
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        if (!preg_match('/^[1-9][0-9]{0,19}$/D',$user)||!self::q($db,'SELECT id FROM users WHERE id=CAST(? AS UNSIGNED) AND status=1',[$user])->fetchColumn()) {
            throw new DomainException('FORBIDDEN');
        }
        $allowed=match($action){'list','submissions'=>['page','page_size'],'detail'=>['id'],default=>throw new InvalidArgumentException('INVALID_REQUEST')};
        if (array_diff(array_keys($query),$allowed)!==[]) throw new InvalidArgumentException('INVALID_REQUEST');
        if ($action==='detail') {
            $id=$query['id']??null;
            if (!is_string($id)||!preg_match('/^[1-9][0-9]{0,19}$/D',$id)
                ||(strlen($id)===20&&strcmp($id,'18446744073709551615')>0)) throw new InvalidArgumentException('INVALID_REQUEST');
            $row=self::q($db,"SELECT CAST(id AS CHAR) AS id,kind,title FROM task_definitions
                WHERE id=CAST(? AS UNSIGNED) AND BINARY state='published'",[$id])->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new DomainException('NOT_FOUND');
            // Own latest submission projection only; never returns evidence_hash or reward fields.
            $mine=self::q($db,"SELECT CAST(id AS CHAR) AS id,state,created_at FROM task_submissions
                WHERE task_id=CAST(? AS UNSIGNED) AND user_id=CAST(? AS UNSIGNED) ORDER BY id DESC LIMIT 1",[$id,$user])->fetch(PDO::FETCH_ASSOC);
            $row['own_submission']=$mine===false?null:$mine;
            return $row;
        }
        $page=self::number($query['page']??'1',10000);
        $size=self::number($query['page_size']??'20',100);
        if ($action==='submissions') {
            $scope=" FROM task_submissions s JOIN task_definitions t ON t.id=s.task_id
                WHERE s.user_id=CAST(? AS UNSIGNED) AND BINARY t.state='published'";
            $args=[$user];
            $fields='CAST(s.id AS CHAR) AS id,CAST(t.id AS CHAR) AS task_id,t.kind,t.title,s.state';
            $order='s.id DESC';
        } else {
            $scope=" FROM task_definitions t WHERE BINARY t.state='published'";
            $args=[];$fields='CAST(t.id AS CHAR) AS id,t.kind,t.title';$order='t.id DESC';
        }
        $total=(string)self::q($db,'SELECT COUNT(*)'.$scope,$args)->fetchColumn();
        $items=self::q($db,'SELECT '.$fields.$scope.' ORDER BY '.$order.' LIMIT '.$size.' OFFSET '.(($page-1)*$size),$args)->fetchAll(PDO::FETCH_ASSOC);
        return ['items'=>$items,'total'=>$total,'page'=>$page,'page_size'=>$size];
    }
}
