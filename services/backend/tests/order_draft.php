<?php
declare(strict_types=1);
use app\OrderDraftService;
require dirname(__DIR__).'/src/app/OrderDraftService.php';
if (PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci') exit(1);
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec("UPDATE products SET status=1 WHERE id IN (101,102)");
$db->exec("INSERT INTO product_skus(id,merchant_id,product_id,sku_code,price) VALUES (101,101,101,'ci-sku-a',12.50),(102,101,101,'ci-sku-b',0.10),(103,102,102,'ci-other',20.00),(104,101,101,'ci-expensive',999999999999.99)");
$db->exec("INSERT INTO inventory(merchant_id,store_id,sku_id,quantity) VALUES (101,101,101,10),(101,101,102,3),(102,102,103,10),(101,101,104,10)");
$checks=0;
function check(bool $ok,string $name): void { global $checks; if(!$ok) throw new RuntimeException('Failed: '.$name); $checks++; echo "PASS $name\n"; }
function reject(callable $fn,string $code): void {
    try { $fn(); } catch (DomainException $e) { check($e->getMessage()===$code,$code); return; }
    throw new RuntimeException('Expected '.$code);
}
function snapshot(PDO $db): array {
    $result=[];
    foreach (['orders','order_items','order_status_events'] as $table) $result[]=(int)$db->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    $result[]=$db->query("SELECT merchant_id,store_id,sku_id,quantity FROM inventory ORDER BY merchant_id,store_id,sku_id")->fetchAll();
    return $result;
}
function draft(PDO $db,string $key,array $items,int $store=101): array {
    return OrderDraftService::create($db,101,104,102,$store,$key,$items);
}
$a=[['sku_id'=>101,'quantity'=>2],['sku_id'=>102,'quantity'=>3]];
$before=snapshot($db);
$r=draft($db,'draft-test-a',$a);
check($r['total_amount']==='25.30'&&$r['status']==='draft'&&!$r['replayed'],'server exact decimal total');
$after=snapshot($db);
check($after[0]===$before[0]+1&&$after[1]===$before[1]+2&&$after[2]===$before[2]+1,'header lines event atomically persisted');
check($after[3]===$before[3],'stock unchanged by draft');
$again=draft($db,'draft-test-a',array_reverse($a));
check($again['replayed']&&$again['public_id']===$r['public_id']&&$again['total_amount']==='25.30','canonical retry returns original');
check(snapshot($db)===$after,'retry no duplicate rows');
reject(fn()=>draft($db,'draft-test-a',[['sku_id'=>101,'quantity'=>1]]),'IDEMPOTENCY_CONFLICT');
reject(fn()=>draft($db,'wrong-store',$a,102),'INVALID_STORE');
reject(fn()=>draft($db,'wrong-sku',[['sku_id'=>101,'quantity'=>1],['sku_id'=>103,'quantity'=>1]]),'SKU_UNAVAILABLE');
check(snapshot($db)===$after,'rollback header and first line on foreign sku');
reject(fn()=>draft($db,'no-stock',[['sku_id'=>101,'quantity'=>1],['sku_id'=>102,'quantity'=>4]]),'INSUFFICIENT_STOCK');
check(snapshot($db)===$after,'rollback header and first line on stock failure');
reject(fn()=>draft($db,'bad-price',[['sku_id'=>101,'quantity'=>1,'price'=>'0.01']]),'INVALID_ITEM');
reject(fn()=>draft($db,'zero-qty',[['sku_id'=>101,'quantity'=>0]]),'INVALID_ITEM');
reject(fn()=>draft($db,'dup-sku',[['sku_id'=>101,'quantity'=>1],['sku_id'=>101,'quantity'=>1]]),'INVALID_ITEM');
reject(fn()=>draft($db,'overflow',[['sku_id'=>104,'quantity'=>2]]),'AMOUNT_OVERFLOW');
check(snapshot($db)===$after,'all failed drafts leave rows and inventory unchanged');
$db->exec("UPDATE product_skus SET price=20.00 WHERE id=101");
$replay=draft($db,'draft-test-a',$a);
check($replay['total_amount']==='25.30'&&$replay['replayed'],'price snapshot retained after catalog update');
$st=$db->prepare("SELECT e.actor_user_id,e.to_status FROM order_status_events e JOIN orders o ON o.id=e.order_id AND o.merchant_id=e.merchant_id WHERE o.public_id=?");
$st->execute([$r['public_id']]);$event=$st->fetch();
check((int)$event['actor_user_id']===102&&$event['to_status']==='draft','actor audit recorded');
echo "Order draft real MySQL: $checks checks passed (transaction, pricing, retry, rollback, tenant scope, audit)\n";
