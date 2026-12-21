<?php
declare(strict_types=1);
namespace app\consumer;

use app\ConsumerVideoRead;
use PDO;
use think\Request;
use think\Response;

final class ConsumerPublishedVideoController
{
    private static function error(string $code,int $status):Response
    {
        return json(['code'=>$code,'message'=>$code],$status)->header(['Cache-Control'=>'no-store']);
    }
    public static function handle(Request $request,string $action):Response
    {
        if (getenv('CONSUMER_VIDEO_ENABLED')!=='1' || ($action==='products' && getenv('CONSUMER_CATALOG_ENABLED')!=='1')) {
            return self::error('CAPABILITY_DISABLED',503);
        }
        try {
            $query=$request->get(false);
            if (!is_array($query)||trim((string)$request->getContent())!=='') return self::error('INVALID_REQUEST',422);
            if ($action!=='list') {
                if ($query!==[]) return self::error('INVALID_REQUEST',422);
                $query=['id'=>$request->route('id')];
            }
            $host=getenv('VALUE_DB_HOST');$name=getenv('VALUE_DB_NAME');
            $user=getenv('VALUE_DB_USER');$password=getenv('VALUE_DB_PASSWORD');$port=getenv('VALUE_DB_PORT')?:'3306';
            if (!$host||!$name||!$user||$password===false) throw new \RuntimeException('Database unavailable');
            $db=new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",$user,$password,[
                PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_TIMEOUT=>3]);
            $db->beginTransaction();
            $data=ConsumerVideoRead::read($db,$action,$query);
            $db->commit();
            return json(['data'=>$data])->header(['Cache-Control'=>'no-store']);
        } catch (\InvalidArgumentException) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('INVALID_REQUEST',422);
        } catch (\DomainException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return $e->getMessage()==='NOT_FOUND'?self::error('NOT_FOUND',404):self::error('SERVICE_UNAVAILABLE',503);
        } catch (\Throwable) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }
}
