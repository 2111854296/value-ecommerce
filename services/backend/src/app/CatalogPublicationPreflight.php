<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;
use InvalidArgumentException;

// Administrator-only query boundary, no writes or receipt issuance.
// The caller must authenticate and lock the active session before entry.
final class CatalogPublicationPreflight
{
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    private static function id(mixed $v): string
    {
        if (!is_string($v)||!preg_match('/\A[1-9][0-9]{0,19}\z/D',$v)||strlen($v)===20&&strcmp($v,'18446744073709551615')>0) throw new InvalidArgumentException('INVALID_REQUEST');
        return $v;
    }
    public static function inspect(PDO $db,array $query): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        if (count($query)!==3||array_diff(array_keys($query),['merchant_public_id','draft_id','revision'])!==[]) throw new InvalidArgumentException('INVALID_REQUEST');
        $public=$query['merchant_public_id']??null;
        if (!is_string($public)||!preg_match('/\A[A-Za-z0-9_-]{1,36}\z/D',$public)) throw new InvalidArgumentException('INVALID_REQUEST');
        $draft=self::id($query['draft_id']??null);$revision=self::id($query['revision']??null);
        // All candidate dependencies must be installed. Old versions fail
        // closed, rather than advertising an execution path.
        foreach (['catalog_product_creation_links','catalog_product_creation_receipts','catalog_publication_receipts','catalog_media_role_operations'] as $table) self::q($db,"SELECT 1 FROM $table LIMIT 0");
        $merchant=self::q($db,'SELECT CAST(id AS CHAR) FROM merchants WHERE public_id=? AND status=1 FOR UPDATE',[$public])->fetchColumn();
        if ($merchant===false) throw new DomainException('NOT_FOUND');
        $head=self::q($db,'SELECT CAST(product_id AS CHAR) AS product_id,CAST(revision AS CHAR) AS revision FROM catalog_product_drafts WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$draft])->fetch();
        if (!$head) throw new DomainException('NOT_FOUND');
        if ($head['revision']!==$revision) throw new DomainException('VERSION_CONFLICT');
        $base=['draft_id'=>$draft,'revision'=>$revision,'execution_allowed'=>false];
        if (CatalogPublicationExecute::enabled()) $base['test_execution_available']=true;
        if ($head['product_id']===null) {
            $created=self::q($db,'SELECT CAST(product_id AS CHAR) AS product_id,CAST(revision AS CHAR) AS revision FROM catalog_product_creation_links WHERE merchant_id=? AND draft_id=? FOR UPDATE',[$merchant,$draft])->fetch();
            if ($created) return $base+['mode'=>'created','product_id'=>$created['product_id'],'created_revision'=>$created['revision'],'approval_required'=>false];
            $scope=CatalogProductCreation::inspect($db,$merchant,$draft,$revision);
            return $base+['mode'=>'create','product_id'=>null,'fingerprint'=>$scope['fingerprint'],'approval_required'=>true];
        }
        $scope=CatalogPublicationScope::inspect($db,$merchant,$head['product_id'],$draft,$revision);
        return $base+['mode'=>'edit','product_id'=>$head['product_id'],'catalog_fingerprint'=>$scope['catalog_fingerprint'],'draft_fingerprint'=>$scope['draft_fingerprint'],'approval_required'=>true];
    }
}
