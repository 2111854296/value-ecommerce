<?php
declare(strict_types=1);
namespace app\consumer;

use app\ConsumerCatalogRead;
use PDO;
use think\Request;
use think\Response;

final class ConsumerCatalogController
{
    private static function error(string $code,int $status): Response
    {
        return json(['code'=>$code,'message'=>$code],$status)->header(['Cache-Control'=>'no-store']);
    }

    public static function handle(Request $request,string $action): Response
    {
        if(getenv('CONSUMER_CATALOG_ENABLED')!=='1') return self::error('CAPABILITY_DISABLED',503);
        try {
            $query=$request->get(false);
            if(!is_array($query)||trim((string)$request->getContent())!=='') return self::error('INVALID_REQUEST',422);
            if($action==='search' && (!isset($query['keyword']) || !is_string($query['keyword']) || trim($query['keyword'])==='')) {
                return self::error('INVALID_REQUEST',422);
            }
            $key=match($action){'detail','cover','store-detail'=>'id','merchant-detail'=>'merchant_public_id',default=>null};
            if($action==='reviews'){
                if(array_key_exists('id',$query)) return self::error('INVALID_REQUEST',422);
                $query['id']=$request->route('id');
            } elseif($key!==null){
                if($query!==[]) return self::error('INVALID_REQUEST',422);
                $query=[$key=>$request->route($key)];
            }
            $host=getenv('VALUE_DB_HOST');$name=getenv('VALUE_DB_NAME');
            $user=getenv('VALUE_DB_USER');$password=getenv('VALUE_DB_PASSWORD');
            $port=getenv('VALUE_DB_PORT')?:'3306';
            if(!$host||!$name||!$user||$password===false) throw new \RuntimeException('Database unavailable');
            $db=new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",$user,$password,[
                PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,
                PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_TIMEOUT=>3,
            ]);
            $db->beginTransaction();
            $data=match($action){
                'cover'=>ConsumerCatalogRead::cover($db,$query),
                'reviews'=>ConsumerCatalogRead::reviews($db,$query),
                'list','detail','search'=>ConsumerCatalogRead::read($db,$query,$action==='detail'),
                default=>ConsumerCatalogRead::directory($db,$query,$action),
            };
            $db->commit();
            if($action==='cover') return Response::create($data['bytes'],'html',200)->header([
                'Content-Type'=>$data['mime_type'],'Content-Length'=>(string)strlen($data['bytes']),
                'Cache-Control'=>'no-store','X-Content-Type-Options'=>'nosniff',
                'Content-Disposition'=>'inline','Cross-Origin-Resource-Policy'=>'same-origin',
            ]);
            if($action==='detail') self::coverPath($data);
            if(in_array($action,['list','search'],true)) foreach($data['items'] as &$item) self::coverPath($item);
            return json(['data'=>$data])->header(['Cache-Control'=>'no-store']);
        } catch(\InvalidArgumentException) {
            if(isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('INVALID_REQUEST',422);
        } catch(\DomainException $e) {
            if(isset($db)&&$db->inTransaction()) $db->rollBack();
            return $e->getMessage()==='NOT_FOUND'?self::error('NOT_FOUND',404):self::error('SERVICE_UNAVAILABLE',503);
        } catch(\Throwable) {
            if(isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    private static function coverPath(array &$row): void
    {
        if(($row['cover_url']??null)!==null) $row['cover_url']='/api/app/v1/products/'.$row['id'].'/cover';
    }
}
