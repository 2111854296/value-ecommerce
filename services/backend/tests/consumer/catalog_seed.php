<?php
declare(strict_types=1);
if(getenv('VALUE_DB_NAME')!=='consumer_api_ci') throw new RuntimeException('Isolated CI database required');
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->beginTransaction();
try {
    if(($argv[1]??'')==='restore-cart'){
        $db->exec("UPDATE products SET status=1 WHERE id=994001 AND merchant_id=994001");
        $db->commit();exit;
    }
    if(($argv[1]??'')==='revoke'){
        $db->exec("UPDATE products SET status=0 WHERE id IN (994001,994010) AND merchant_id=994001");
        $db->commit();exit;
    }
    $db->exec("INSERT INTO merchants(id,public_id,name,status,review_status,approved_at) VALUES (994001,'catalog-ci-merchant','CI Approved',1,'approved','2020-01-01'),(994002,'catalog-ci-draft','CI Draft',1,'draft',NULL)");
    $db->exec("INSERT INTO stores(id,merchant_id,name,status) VALUES(994001,994001,'Active',1),(994002,994001,'Disabled',0),(994003,994002,'Other',1)");
    $db->exec("INSERT INTO product_categories(id,merchant_id,name,visibility) VALUES(994001,994001,'Visible',1),(994002,994001,'Hidden',0),(994003,994002,'Other',1)");
    $db->exec("INSERT INTO products(id,merchant_id,category_id,name,status,review_status,published_at) VALUES(994001,994001,994001,'CI %_! good',1,'approved','2020-01-01'),(994002,994001,994001,'CI draft',1,'draft','2020-01-01'),(994003,994001,994001,'CI future',1,'approved','2099-01-01'),(994004,994001,994001,'CI reserved',1,'approved','2020-01-01'),(994005,994001,994002,'CI hidden',1,'approved','2020-01-01'),(994006,994002,994003,'CI merchant draft',1,'approved','2020-01-01'),(994007,994001,994001,'CI disabled store',1,'approved','2020-01-01'),(994008,994001,994001,'CI disabled SKU',1,'approved','2020-01-01'),(994009,994001,994001,'CI off shelf',0,'approved','2020-01-01'),(994010,994001,994001,'CI second',1,'approved','2020-01-01'),(994011,994001,994001,'CI archived',1,'approved','2020-01-01'),(994012,994001,994001,'CI presale',1,'approved','2020-01-01')");
    $db->exec("UPDATE products SET archived_at='2020-01-01' WHERE id=994011");
    $db->exec("UPDATE products SET presale_starts_at='2020-01-01' WHERE id=994012");
    $db->exec("INSERT INTO product_skus(id,merchant_id,product_id,sku_code,price,sale_status,cost_price) SELECT id,merchant_id,id,CONCAT('CI-PUBLIC-',id),12.34,IF(id=994008,0,1),1.23 FROM products WHERE id BETWEEN 994001 AND 994012");
    $db->exec("INSERT INTO product_skus(id,merchant_id,product_id,sku_code,price,sale_status) VALUES(994013,994001,994001,'CI-PUBLIC-extra',999999999999.99,1),(994014,994001,994001,'CI-PUBLIC-no-stock',0.01,1)");
    $db->exec("INSERT INTO inventory(merchant_id,store_id,sku_id,quantity,reserved_quantity) SELECT merchant_id,CASE WHEN id=994006 THEN 994003 WHEN id=994007 THEN 994002 ELSE 994001 END,id,5,IF(id=994004,5,0) FROM product_skus WHERE id BETWEEN 994001 AND 994013");

    $root=getenv('VALUE_CATALOG_IMAGE_ROOT');
    if(!$root||!is_dir($root)) throw new RuntimeException('Private fixture directory required');
    $image=imagecreatetruecolor(2,2);
    ob_start();imagepng($image);$bytes=ob_get_clean();imagedestroy($image);
    $name=str_repeat('a',32).'.png';
    $key='catalog-images/'.$name;
    if(file_put_contents($root.'/'.$name,$bytes)!==strlen($bytes)) throw new RuntimeException('Fixture write failed');
    chmod($root.'/'.$name,0600);
    $actor=$db->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn();
    if($actor===false) throw new RuntimeException('Missing synthetic actor');
    $q=$db->prepare("INSERT INTO catalog_image_assets(merchant_id,object_key,content_sha256,mime_type,width_px,height_px,byte_size,created_by) VALUES(994001,?,?,'image/png',2,2,?,?)");
    $q->execute([$key,hash('sha256',$bytes),strlen($bytes),$actor]);
    $q=$db->prepare("UPDATE products SET cover_key=? WHERE id IN (994001,994009)");
    $q->execute([$key]);
    $db->commit();
} finally { if($db->inTransaction())$db->rollBack(); }
echo "C02 synthetic catalog fixture ready\n";
