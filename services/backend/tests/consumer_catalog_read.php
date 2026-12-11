<?php
declare(strict_types=1);
require_once __DIR__.'/../src/app/ConsumerCatalogRead.php';
use app\ConsumerCatalogRead as Catalog;
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->exec("SET time_zone='+00:00'");
$n=0;
function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
function reject(callable $fn,string $type,string $message):void{try{$fn();}catch(Throwable $e){check($e instanceof $type&&$e->getMessage()===$message,$message);return;}throw new RuntimeException('Expected '.$message);}
$db->beginTransaction();
try{
    $db->exec("INSERT INTO merchants(id,public_id,name,status,review_status,approved_at) VALUES (994001,'catalog-ci-merchant','CI Approved',1,'approved','2020-01-01'),(994002,'catalog-ci-draft','CI Draft',1,'draft',NULL)");
    $db->exec("INSERT INTO stores(id,merchant_id,name,status) VALUES(994001,994001,'Active',1),(994002,994001,'Disabled',0),(994003,994002,'Other',1)");
    $db->exec("INSERT INTO product_categories(id,merchant_id,name,visibility) VALUES(994001,994001,'Visible',1),(994002,994001,'Hidden',0),(994003,994002,'Other',1)");
    $db->exec("INSERT INTO products(id,merchant_id,category_id,name,status,review_status,published_at) VALUES(994001,994001,994001,'CI %_! good',1,'approved','2020-01-01'),(994002,994001,994001,'CI draft',1,'draft','2020-01-01'),(994003,994001,994001,'CI future',1,'approved','2099-01-01'),(994004,994001,994001,'CI reserved',1,'approved','2020-01-01'),(994005,994001,994002,'CI hidden',1,'approved','2020-01-01'),(994006,994002,994003,'CI merchant draft',1,'approved','2020-01-01'),(994007,994001,994001,'CI disabled store',1,'approved','2020-01-01'),(994008,994001,994001,'CI disabled SKU',1,'approved','2020-01-01'),(994009,994001,994001,'CI off shelf',0,'approved','2020-01-01'),(994010,994001,994001,'CI second',1,'approved','2020-01-01'),(994011,994001,994001,'CI archived',1,'approved','2020-01-01'),(994012,994001,994001,'CI presale',1,'approved','2020-01-01')");
    $db->exec("UPDATE products SET archived_at='2020-01-01' WHERE id=994011");
    $db->exec("UPDATE products SET presale_starts_at='2020-01-01' WHERE id=994012");
    $db->exec("INSERT INTO product_skus(id,merchant_id,product_id,sku_code,price,sale_status,cost_price) SELECT id,merchant_id,id,CONCAT('CI-PUBLIC-',id),12.34,IF(id=994008,0,1),1.23 FROM products WHERE id BETWEEN 994001 AND 994012");
    $db->exec("INSERT INTO product_skus(id,merchant_id,product_id,sku_code,price,sale_status) VALUES(994013,994001,994001,'CI-PUBLIC-extra',999999999999.99,1),(994014,994001,994001,'CI-PUBLIC-no-stock',0.01,1)");
    $db->exec("INSERT INTO inventory(merchant_id,store_id,sku_id,quantity,reserved_quantity) SELECT merchant_id,CASE WHEN id=994006 THEN 994003 WHEN id=994007 THEN 994002 ELSE 994001 END,id,5,IF(id=994004,5,0) FROM product_skus WHERE id BETWEEN 994001 AND 994013");
    $list=Catalog::read($db,['merchant_public_id'=>'catalog-ci-merchant']);
    check($list['total']==='2','exact public count');
    check(array_column($list['items'],'id')===['994010','994001'],'stable tie ordering and default deny');
    $p=Catalog::read($db,['id'=>'994001'],true);
    check($p['min_price']==='12.34'&&$p['max_price']==='999999999999.99','exact eligible price range');
    check(array_column($p['skus'],'id')===['994001','994013'],'eligible SKUs only');
    check($p['skus'][0]['store_id']==='994001','store association');
    check(!array_key_exists('cost_price',$p['skus'][0])&&!array_key_exists('cover_key',$p)&&!array_key_exists('merchant_id',$p),'public projection');
    foreach(['994002','994003','994004','994005','994006','994007','994008','994009','994011','994012','994014'] as $id)reject(fn()=>Catalog::read($db,['id'=>$id],true),DomainException::class,'NOT_FOUND');
    check(Catalog::read($db,['keyword'=>'%_!'])['items'][0]['id']==='994001','literal keyword');
    check(Catalog::read($db,['merchant_public_id'=>'catalog-ci-merchant','page'=>'2','page_size'=>'1'])['items'][0]['id']==='994001','pagination');
    check(Catalog::read($db,['merchant_public_id'=>'catalog-ci-merchant','page'=>'3','page_size'=>'1'])['items']===[],'empty page');
    check(Catalog::read($db,['category_id'=>'994002'])['total']==='0','hidden category');
    foreach([['page'=>'0'],['page_size'=>'101'],['keyword'=>[]],['merchant_id'=>'994001'],['category_id'=>'18446744073709551616']] as $q)reject(fn()=>Catalog::read($db,$q),InvalidArgumentException::class,'INVALID_REQUEST');
    $db->exec("UPDATE products SET status=0 WHERE id=994001");
    reject(fn()=>Catalog::read($db,['id'=>'994001'],true),DomainException::class,'NOT_FOUND');
    $db->rollBack();
}finally{if($db->inTransaction())$db->rollBack();}
check((string)$db->query('SELECT COUNT(*) FROM products WHERE id BETWEEN 994001 AND 994012')->fetchColumn()==='0','rollback fixtures');
echo "A-CATALOG-01A real MySQL: $n checks passed; positive visibility, eligible prices, SKU/store scope, literal search, paging, rollback\n";
