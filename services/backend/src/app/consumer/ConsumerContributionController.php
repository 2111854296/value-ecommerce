<?php
declare(strict_types=1);
namespace app\consumer;

use think\Request;
use think\Response;

final class ConsumerContributionController
{
    private static function reply(array $data,int $status=200): Response
    {
        return json($data,$status)->header(['Cache-Control'=>'no-store']);
    }
    private static function error(string $code,int $status): Response
    {
        return self::reply(['code'=>$code,'message'=>$code],$status);
    }
    private static function number(mixed $v,int $max): ?int
    {
        return (is_string($v)||is_int($v))&&preg_match('/^[1-9][0-9]{0,6}$/D',(string)$v)&&(int)$v<=$max?(int)$v:null;
    }
    private static function date(mixed $v): bool
    {
        return is_string($v)&&preg_match('/^([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})$/D',$v,$m)&&checkdate((int)$m[2],(int)$m[3],(int)$m[1]);
    }
    public static function handle(Request $request,string $action): Response
    {
        $ctx=ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) return $ctx;
        if ($action==='rules') return self::error('CAPABILITY_DISABLED',503);
        $p=$request->get(false);
        $allowed=$action==='entries'?['page','page_size','sort','date_from','date_to']:[];
        if (array_diff(array_keys($p),$allowed)!==[]||trim((string)$request->getContent())!=='') return self::error('INVALID_REQUEST',422);
        $page=self::number($p['page']??'1',1000000);
        $size=self::number($p['page_size']??'20',100);
        $sort=$p['sort']??'newest';$from=$p['date_from']??null;$to=$p['date_to']??null;
        if ($page===null||$size===null||!in_array($sort,['newest','oldest'],true)||($from!==null&&!self::date($from))||($to!==null&&!self::date($to))||($from!==null&&$to!==null&&$from>$to)) return self::error('INVALID_REQUEST',422);
        $db=$ctx['db'];$actor=(string)$ctx['session']['user_id'];
        try {
            $db->beginTransaction();
            $q=$db->prepare('SELECT CAST(id AS CHAR) AS id,CAST(balance_units AS CHAR) AS balance_units,CAST(revision AS CHAR) AS revision,created_at FROM contribution_accounts WHERE user_id=? AND merchant_id IS NULL');
            $q->execute([$actor]);$account=$q->fetch(\PDO::FETCH_ASSOC);
            if (!$account) {$db->rollBack();return self::error('NOT_FOUND',404);}
            if ($action==='account') {
                unset($account['id']);$db->commit();return self::reply(['data'=>$account]);
            }
            $scope=' FROM contribution_entries WHERE account_id=?';$args=[$account['id']];
            if ($from!==null) {$scope.=' AND created_at>=?';$args[]=$from.' 00:00:00';}
            if ($to!==null) {$scope.=' AND created_at<=?';$args[]=$to.' 23:59:59';}
            $q=$db->prepare('SELECT COUNT(*)'.$scope);$q->execute($args);$total=(string)$q->fetchColumn();
            $dir=$sort==='oldest'?'ASC':'DESC';
            $q=$db->prepare('SELECT CAST(revision AS CHAR) AS revision,CAST(delta_units AS CHAR) AS delta_units,CAST(before_units AS CHAR) AS before_units,CAST(after_units AS CHAR) AS after_units,created_at'.$scope.' ORDER BY revision '.$dir.' LIMIT '.$size.' OFFSET '.(($page-1)*$size));
            $q->execute($args);$items=$q->fetchAll(\PDO::FETCH_ASSOC);
            $db->commit();
            return self::reply(['data'=>['items'=>$items,'total'=>$total,'page'=>$page,'page_size'=>$size]]);
        } catch (\Throwable) {
            if ($db->inTransaction()) $db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }
}
