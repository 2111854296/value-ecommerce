<?php
declare(strict_types=1);
namespace app\consumer;

use app\ConsumerTaskRead;
use think\Request;
use think\Response;

final class ConsumerTaskController
{
    private static function error(string $code,int $status):Response
    {
        return json(['code'=>$code,'message'=>$code],$status)->header(['Cache-Control'=>'no-store']);
    }
    public static function handle(Request $request,string $action):Response
    {
        if (getenv('CONSUMER_TASKS_ENABLED')!=='1') return self::error('CAPABILITY_DISABLED',503);
        $ctx=ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) return $ctx;
        try {
            $query=$request->get(false);
            if (!is_array($query)||trim((string)$request->getContent())!=='') return self::error('INVALID_REQUEST',422);
            if ($action==='detail') {
                if ($query!==[]) return self::error('INVALID_REQUEST',422);
                $query=['id'=>$request->route('id')];
            }
            $db=$ctx['db'];$db->beginTransaction();
            $data=ConsumerTaskRead::read($db,(string)$ctx['session']['user_id'],$action,$query);
            $db->commit();
            return json(['data'=>$data])->header(['Cache-Control'=>'no-store']);
        } catch (\InvalidArgumentException) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('INVALID_REQUEST',422);
        } catch (\DomainException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return $e->getMessage()==='NOT_FOUND'?self::error('NOT_FOUND',404):self::error('FORBIDDEN',403);
        } catch (\Throwable) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }
}
