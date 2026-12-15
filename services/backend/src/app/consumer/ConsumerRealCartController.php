<?php
declare(strict_types=1);
namespace app\consumer;

use app\ConsumerCart;
use think\Request;
use think\Response;

final class ConsumerRealCartController
{
    private static function error(string $code,int $status): Response
    {
        return json(['code'=>$code,'message'=>$code],$status)->header(['Cache-Control'=>'no-store']);
    }
    private static function number(mixed $value,int $max): int
    {
        if(!is_string($value)||!preg_match('/\A[1-9][0-9]{0,4}\z/D',$value)||(int)$value>$max) throw new \InvalidArgumentException();
        return (int)$value;
    }
    private static function id(mixed $value): string
    {
        if(!is_string($value)||!preg_match('/\A[1-9][0-9]{0,19}\z/D',$value)||(strlen($value)===20&&strcmp($value,'18446744073709551615')>0)) throw new \InvalidArgumentException();
        return $value;
    }
    private static function body(Request $r,array $allowed,array $required): array
    {
        $type=strtolower(trim(explode(';',(string)$r->header('content-type',''))[0]));
        $raw=$r->getContent();
        if($type!=='application/json'||strlen($raw)>4096) throw new \InvalidArgumentException();
        $body=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        if(!is_array($body)||array_is_list($body)||array_diff(array_keys($body),$allowed)||array_diff($required,array_keys($body))) throw new \InvalidArgumentException();
        if(array_key_exists('quantity',$body)&&(!is_int($body['quantity'])||$body['quantity']<1||$body['quantity']>1000)) throw new \InvalidArgumentException();
        if(array_key_exists('selected',$body)&&!is_bool($body['selected'])) throw new \InvalidArgumentException();
        return $body;
    }
    public static function handle(Request $r,string $action): Response
    {
        if(getenv('CONSUMER_CART_ENABLED')!=='1') return self::error('CAPABILITY_DISABLED',503);
        if(in_array($action,['checkout-preview','checkout-confirmation'],true) && getenv('CONSUMER_CHECKOUT_PREVIEW_ENABLED')!=='1') return self::error('CAPABILITY_DISABLED',503);
        $context=ConsumerAuthService::consumerContext($r);
        if($context instanceof Response) return $context;
        $db=$context['db'];
        $actor=$context['session']['user_id'];
        try {
            $q=$r->get(false);
            if(!is_array($q)) throw new \InvalidArgumentException();
            $db->beginTransaction();
            // Recheck the verified portal session under the same transaction as the write.
            if(!ConsumerAuthService::recheckConsumerSession($db,$r,$actor)) {
                $db->rollBack();return self::error('UNAUTHENTICATED',401);
            }
            if($action==='list'){
                if(array_diff(array_keys($q),['page','page_size'])||$r->getContent()!=='') throw new \InvalidArgumentException();
                $data=ConsumerCart::list($db,$actor,self::number($q['page']??'1',10000),self::number($q['page_size']??'20',100));
            } elseif($action==='checkout-preview'||$action==='checkout-confirmation'){
                if($q!==[]) throw new \InvalidArgumentException();
                $confirm=$action==='checkout-confirmation';
                $fields=$confirm?['address_id','snapshot_token']:['address_id'];
                $b=self::body($r,$fields,$fields);
                $expected=$confirm?$b['snapshot_token']:null;
                if($confirm&&(!is_string($expected)||!preg_match('/\A[a-f0-9]{64}\z/D',$expected))) throw new \InvalidArgumentException();
                // Authorization has already been rechecked in this transaction.
                $sessionKey=substr((string)$r->header('authorization',''),7);
                $data=ConsumerCheckoutPreview::preview($db,$actor,self::id($b['address_id']),$sessionKey,$expected);
            } elseif($action==='put'){
                if($q!==[]) throw new \InvalidArgumentException();
                $b=self::body($r,['sku_id','store_id','quantity','selected'],['sku_id','store_id','quantity']);
                $data=ConsumerCart::put($db,$actor,self::id($b['sku_id']),self::id($b['store_id']),$b['quantity'],$b['selected']??true);
            } elseif($action==='update'){
                if($q!==[]) throw new \InvalidArgumentException();
                $b=self::body($r,['quantity','selected'],[]);
                $data=ConsumerCart::update($db,$actor,self::id($r->route('id')),$b['quantity']??null,$b['selected']??null);
            } elseif($action==='remove'){
                if($q!==[]||$r->getContent()!=='') throw new \InvalidArgumentException();
                ConsumerCart::remove($db,$actor,self::id($r->route('id')));
                $data=['deleted'=>true];
            } elseif($action==='select-store'||$action==='select-all'){
                if($q!==[]) throw new \InvalidArgumentException();
                $b=self::body($r,['selected'],['selected']);
                $store=$action==='select-store'?self::id($r->route('store_id')):null;
                $data=ConsumerCart::selectBatch($db,$actor,$store,$b['selected']);
            } elseif($action==='remove-selected'){
                if($q!==[]||$r->getContent()!=='') throw new \InvalidArgumentException();
                $data=ConsumerCart::removeSelected($db,$actor);
            } else { throw new \LogicException(); }
            $db->commit();
            return json(['data'=>$data])->header(['Cache-Control'=>'no-store']);
        } catch(\InvalidArgumentException|\JsonException) {
            if($db->inTransaction())$db->rollBack();
            return self::error('INVALID_REQUEST',422);
        } catch(\DomainException $e) {
            if($db->inTransaction())$db->rollBack();
            return match($e->getMessage()){
                'NOT_FOUND'=>self::error('NOT_FOUND',404),
                'FORBIDDEN'=>self::error('UNAUTHENTICATED',401),
                'SKU_UNAVAILABLE'=>self::error('SKU_UNAVAILABLE',409),
                'INSUFFICIENT_STOCK'=>self::error('INSUFFICIENT_STOCK',409),
                'EMPTY_SELECTION','SELECTION_LIMIT','MULTI_STORE_UNSUPPORTED','ADDRESS_INCOMPLETE','INVALID_QUANTITY','INVALID_PRICE','CHECKOUT_CHANGED'=>self::error($e->getMessage(),409),
                default=>self::error('SERVICE_UNAVAILABLE',503),
            };
        } catch(\Throwable) {
            if($db->inTransaction())$db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }
}
