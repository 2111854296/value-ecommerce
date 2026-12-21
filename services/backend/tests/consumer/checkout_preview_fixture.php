<?php
declare(strict_types=1);
if (getenv('VALUE_DB_NAME')!=='consumer_api_ci') throw new RuntimeException('Isolated CI database required');
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
switch ($argv[1]??'') {
    case 'snapshot':
        $state=[];
        foreach ($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            if (!preg_match('/\A[a-zA-Z0-9_]+\z/D',$table)) throw new RuntimeException('Unexpected table');
            $rows=array_map(static fn($r)=>json_encode($r,JSON_THROW_ON_ERROR),$db->query('SELECT * FROM '.chr(96).$table.chr(96))->fetchAll(PDO::FETCH_ASSOC));
            sort($rows,SORT_STRING);$state[$table]=$rows;
        }
        ksort($state);
        echo hash('sha256',json_encode($state,JSON_THROW_ON_ERROR)),PHP_EOL;
        break;
    case 'price-change':
        $db->exec("UPDATE product_skus SET price=0.10 WHERE merchant_id=994001 AND id=994001");break;
    case 'low-stock':
        $db->exec("UPDATE inventory SET quantity=1 WHERE merchant_id=994001 AND store_id=994001 AND sku_id=994013");break;
    case 'off-shelf':
        $db->exec("UPDATE products SET status=0 WHERE merchant_id=994001 AND id=994001");break;
    case 'restore':
        $db->exec("UPDATE products SET status=1 WHERE merchant_id=994001 AND id=994001");
        $db->exec("UPDATE product_skus SET price=12.34 WHERE merchant_id=994001 AND id=994001");
        $db->exec("UPDATE inventory SET quantity=5 WHERE merchant_id=994001 AND store_id=994001 AND sku_id=994013");break;
    case 'second-store':
        $db->exec("UPDATE stores SET status=1 WHERE merchant_id=994001 AND id=994002");
        $db->exec("INSERT INTO inventory(merchant_id,store_id,sku_id,quantity,reserved_quantity) VALUES(994001,994002,994013,5,0)");break;
    default: throw new RuntimeException('Unexpected fixture action');
}
