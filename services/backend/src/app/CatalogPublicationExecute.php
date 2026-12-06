<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;
use InvalidArgumentException;

// Execution transport for an isolated acceptance environment only.
// No receipt issuer, production enable switch or role-based approval.
final class CatalogPublicationExecute
{
    public static function enabled(): bool
    {
        return getenv('VALUE_CI_CATALOG_EXECUTE')==='1'
            &&getenv('RUNNER_ENVIRONMENT')==='github-hosted'
            &&getenv('VALUE_DB_NAME')==='value_ecommerce_ci'
            &&getenv('VALUE_CI_USE_V2')==='1';
    }
    private static function id(mixed $v): string
    {
        if (!is_string($v)||!preg_match('/\A[1-9][0-9]{0,19}\z/D',$v)||strlen($v)===20&&strcmp($v,'18446744073709551615')>0) throw new InvalidArgumentException('INVALID_REQUEST');
        return $v;
    }
    public static function execute(PDO $db,string $actor,string $sessionHash,string $json): array
    {
        if (!self::enabled()) throw new DomainException('PUBLICATION_DISABLED');
        if ($db->inTransaction()) throw new \LogicException('Operation owns transaction');
        if (strlen($json)>4096||!preg_match('/\A[0-9a-f]{64}\z/D',$sessionHash)) throw new InvalidArgumentException('INVALID_REQUEST');
        $body=json_decode($json,true,8,JSON_THROW_ON_ERROR);
        if (!is_array($body)||array_is_list($body)) throw new InvalidArgumentException('INVALID_REQUEST');
        $mode=$body['mode']??null;
        if (!in_array($mode,['create','edit'],true)) throw new InvalidArgumentException('INVALID_REQUEST');
        $fields=['mode','merchant_public_id','draft_id','revision','request_key','receipt_ref'];
        $fields=array_merge($fields,$mode==='create'?['fingerprint']:['product_id','catalog_fingerprint','draft_fingerprint']);
        if (count($body)!==count($fields)||array_diff(array_keys($body),$fields)!==[]) throw new InvalidArgumentException('INVALID_REQUEST');
        $public=$body['merchant_public_id'];
        if (!is_string($public)||!preg_match('/\A[A-Za-z0-9_-]{1,36}\z/D',$public)) throw new InvalidArgumentException('INVALID_REQUEST');
        $draft=self::id($body['draft_id']);$revision=self::id($body['revision']);
        foreach (['request_key','receipt_ref'] as $field) if (!is_string($body[$field])||!preg_match('/\A[A-Za-z0-9_-]{16,64}\z/D',$body[$field])) throw new InvalidArgumentException('INVALID_REQUEST');
        foreach ($mode==='create'?['fingerprint']:['catalog_fingerprint','draft_fingerprint'] as $field) if (!is_string($body[$field])||!preg_match('/\A[0-9a-f]{64}\z/D',$body[$field])) throw new InvalidArgumentException('INVALID_REQUEST');
        $stmt=$db->prepare('SELECT CAST(id AS CHAR) FROM merchants WHERE public_id=? AND status=1');
        $stmt->execute([$public]);$merchant=$stmt->fetchColumn();$stmt->closeCursor();
        if ($merchant===false) throw new DomainException('NOT_FOUND');
        // Both operations recheck the session and role under their own
        // transaction locks; no trust in an earlier HTTP session lookup alone.
        if ($mode==='create') return CatalogProductCreation::execute($db,$actor,$merchant,$draft,$revision,$body['fingerprint'],$body['request_key'],$body['receipt_ref'],$sessionHash);
        $product=self::id($body['product_id']);
        return ['product_id'=>$product]+CatalogPublicationOperation::execute($db,$actor,$merchant,$product,$draft,$revision,$body['catalog_fingerprint'],$body['draft_fingerprint'],$body['request_key'],$body['receipt_ref'],$sessionHash);
    }
}
