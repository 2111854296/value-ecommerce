<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;

/** Internal V2 checkout candidate. No public route or payment.
 * The caller must supply a trusted server-side authenticator that resolves the
 * current buyer in the same transaction, and an explicit authorization policy.
 * Never pass a request-provided callable or treat a client buyer ID as identity.
 */
final class ConsumerOrderCheckout
{
    private static function gate(?callable $authenticate,?callable $authorize,string $action): callable
    {
        if($authenticate===null||$authorize===null)throw new DomainException('CHECKOUT_DISABLED');
        return static function(PDO $db,int $merchant,int $buyer,int $actor)use($authenticate,$authorize,$action):bool{
            return $actor===$buyer&&$authenticate($db)===(string)$buyer
                &&$authorize(['merchant_id'=>(string)$merchant,'buyer_id'=>(string)$buyer,'action'=>$action])===true;
        };
    }
    public static function create(PDO $db,int $merchant,int $buyer,int $store,string $key,array $items,?callable $authenticate=null,?callable $authorize=null):array
    {
        return OrderDraftService::create($db,$merchant,$buyer,$buyer,$store,$key,$items,[ConsumerCatalogRead::class,'offer'],self::gate($authenticate,$authorize,'create'));
    }
    public static function transition(PDO $db,int $merchant,int $buyer,string $public,string $action,string $key,?int $expiresAt=null,?callable $authenticate=null,?callable $authorize=null):array
    {
        if(!in_array($action,['reserve','cancel'],true))throw new DomainException('INVALID_TRANSITION');
        return OrderStockService::transition($db,$merchant,$buyer,$public,$action,$key,$expiresAt,[ConsumerCatalogRead::class,'offer'],self::gate($authenticate,$authorize,$action));
    }
}
