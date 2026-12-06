<?php
declare(strict_types=1);
use app\CatalogPublicationScope as Scope;
foreach (['CatalogImageUpload','CatalogDraftInput','CatalogDraftRead','CatalogPublicationScope'] as $class) require dirname(__DIR__).'/src/app/'.$class.'.php';
if (PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('VALUE_CI_USE_V2')!=='1') exit(1);
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$checks=0;
function check(bool $ok,string $name): void {global $checks;if (!$ok) throw new RuntimeException('Failed: '.$name);$checks++;}
function reject(callable $fn,string $code): void {
    try {$fn();} catch (DomainException $e) {check($e->getMessage()===$code,$code);return;}
    throw new RuntimeException('Expected '.$code);
}
$head=$db->query("SELECT CAST(id AS CHAR) AS id,CAST(revision AS CHAR) AS revision FROM catalog_product_drafts WHERE merchant_id=101 AND product_id=101")->fetch();
check($head!==false&&$head['revision']==='8','latest draft after isolated removal');
$draft=$head['id'];
$db->beginTransaction();
try {
    $baseline=Scope::inspect($db,'101','101',$draft,'8');
    check(!$baseline['execution_allowed']&&count($baseline)===5,'hashes only, no execution');
    $verify=static fn()=>Scope::verify($db,'101','101',$draft,'8',$baseline['catalog_fingerprint'],$baseline['draft_fingerprint']);
    check($verify()===$baseline,'stable preflight');
    reject(fn()=>Scope::inspect($db,'102','101',$draft,'8'),'NOT_FOUND');
    reject(fn()=>Scope::inspect($db,'101','101',$draft,'7'),'VERSION_CONFLICT');
    foreach ([
        "UPDATE products SET name=CONCAT(name,' CI') WHERE merchant_id=101 AND id=101",
        "UPDATE product_skus SET price=price+0.01 WHERE merchant_id=101 AND product_id=101 AND id=201",
        "UPDATE product_skus SET cost_price=123.45 WHERE merchant_id=101 AND product_id=101 AND id=201",
        "UPDATE product_options SET sort_order=sort_order+1 WHERE merchant_id=101 AND product_id=101",
        "UPDATE product_media SET sort_order=sort_order+1 WHERE merchant_id=101 AND product_id=101 AND media_kind='image'",
        "UPDATE platform_catalog_categories SET category_name=CONCAT(category_name,' CI') WHERE id=(SELECT platform_category_id FROM product_catalog_links WHERE merchant_id=101 AND product_id=101)",
        "UPDATE product_categories SET name=CONCAT(name,' CI') WHERE merchant_id=101 AND id=(SELECT category_id FROM products WHERE merchant_id=101 AND id=101)"
    ] as $sql) {
        $db->exec('SAVEPOINT scope_probe');
        check($db->exec($sql)>0,'fixture changed');
        reject($verify,'PUBLICATION_SCOPE_CONFLICT');
        $db->exec('ROLLBACK TO SAVEPOINT scope_probe');
        check($verify()===$baseline,'restored fingerprint');
    }
    $db->exec('SAVEPOINT scope_probe');
    $st=$db->prepare("UPDATE catalog_product_draft_revisions SET payload=JSON_SET(payload,'$.name','Changed draft name') WHERE merchant_id=101 AND draft_id=? AND revision=8");
    $st->execute([$draft]);
    reject($verify,'PUBLICATION_SCOPE_CONFLICT');
    $db->exec('ROLLBACK TO SAVEPOINT scope_probe');
    check($verify()===$baseline,'draft fingerprint restored');
    $db->rollBack();
} finally {if ($db->inTransaction()) $db->rollBack();}
$db->beginTransaction();
try {check(Scope::inspect($db,'101','101',$draft,'8')===$baseline,'independent transaction stable');$db->commit();}
finally {if ($db->inTransaction()) $db->rollBack();}
echo "Catalog publication scope real MySQL: $checks checks passed (catalog and draft fingerprints, stale scope, no write or publication)\n";
