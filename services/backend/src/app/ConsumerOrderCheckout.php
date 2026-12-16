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
    public static function quote(PDO $db,int $merchant,int $buyer,int $store,array $items,?callable $authenticate=null,?callable $authorize=null): array
    {
        if ($db->inTransaction()) throw new \LogicException('Service owns its transaction');
        if (min($merchant,$buyer,$store)<1) throw new DomainException('INVALID_DRAFT');
        $gate=self::gate($authenticate,$authorize,'quote');
        $db->beginTransaction();
        try {
            $s=$db->prepare('SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE');$s->execute([$merchant]);
            if (!$s->fetchColumn()) throw new DomainException('INVALID_MERCHANT');
            $s=$db->prepare('SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE');$s->execute([$buyer]);
            if (!$s->fetchColumn()) throw new DomainException('INVALID_ACCOUNT');
            if (!$gate($db,$merchant,$buyer,$buyer)) throw new DomainException('FORBIDDEN');
            $s=$db->prepare('SELECT id FROM stores WHERE merchant_id=? AND id=? AND status=1 FOR UPDATE');$s->execute([$merchant,$store]);
            if (!$s->fetchColumn()) throw new DomainException('INVALID_STORE');
            $result=OrderDraftService::quoteLocked($db,$merchant,$buyer,$store,$items,[ConsumerCatalogRead::class,'offer']);
            $db->commit();return $result;
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
    }
    public static function createConfirmed(PDO $db,int $merchant,int $buyer,int $store,string $key,array $items,string $quoteFingerprint,?callable $authenticate=null,?callable $authorize=null): array
    {
        return OrderDraftService::create($db,$merchant,$buyer,$buyer,$store,$key,$items,[ConsumerCatalogRead::class,'offer'],self::gate($authenticate,$authorize,'create'),$quoteFingerprint);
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
