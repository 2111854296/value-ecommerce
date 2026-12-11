<?php
declare(strict_types=1);
require_once __DIR__.'/../src/app/ConsumerCatalogRead.php';
require_once __DIR__.'/../src/app/ConsumerCart.php';
use app\ConsumerCart as Cart;
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$n=0;
function check(bool $v,string $m):void{global $n;if(!$v)throw new RuntimeException($m);$n++;}
function reject(callable $f,string $m):void{try{$f();}catch(DomainException|InvalidArgumentException $e){check($e->getMessage()===$m,$m);return;}throw new RuntimeException('Expected '.$m);}
$db->beginTransaction();
try{
    $db->exec("INSERT INTO users(id,public_id,status) VALUES(995001,'ci-cart-a',1),(995002,'ci-cart-b',1),(995003,'ci-cart-disabled',0)");
    $db->exec("INSERT INTO merchants(id,public_id,name,status,review_status,approved_at) VALUES(995001,'ci-cart-merchant','CI Cart',1,'approved','2020-01-01')");
    $db->exec("INSERT INTO stores(id,merchant_id,name,status) VALUES(995001,995001,'CI Store',1),(995002,995001,'CI Closed',0)");
    $db->exec("INSERT INTO product_categories(id,merchant_id,name,visibility) VALUES(995001,995001,'CI Category',1)");
    $db->exec("INSERT INTO products(id,merchant_id,category_id,name,status,review_status,published_at) VALUES(995001,995001,995001,'CI Cart Product',1,'approved','2020-01-01')");
    $db->exec("INSERT INTO product_skus(id,merchant_id,product_id,sku_code,price,sale_status) VALUES(995001,995001,995001,'CI-CART-SKU',12.34,1)");
    $db->exec("INSERT INTO inventory(merchant_id,store_id,sku_id,quantity,reserved_quantity) VALUES(995001,995001,995001,8,2),(995001,995002,995001,8,0)");
    $a='995001';$b='995002';$s='995001';$st='995001';
    check(Cart::list($db,$a)['total']==='0','empty');
    $r=Cart::put($db,$a,$s,$st,2);$id=$r['id'];
    check($r['quantity']===2&&$r['selected']&&$r['available']&&$r['price']==='12.34','put');
    check(Cart::put($db,$a,$s,$st,2)['id']===$id,'absolute replay');
    check(Cart::list($db,$a)['total']==='1','unique row');
    check(Cart::list($db,$b)['total']==='0','isolation');
    reject(fn()=>Cart::update($db,$b,$id,1,true),'NOT_FOUND');
    reject(fn()=>Cart::remove($db,$b,$id),'NOT_FOUND');
    reject(fn()=>Cart::put($db,$a,$s,$st,7),'INSUFFICIENT_STOCK');
    reject(fn()=>Cart::put($db,$a,$s,'995002',1),'SKU_UNAVAILABLE');
    reject(fn()=>Cart::put($db,'995003',$s,$st,1),'FORBIDDEN');
    reject(fn()=>Cart::put($db,$a,$s,$st,0),'INVALID_REQUEST');
    reject(fn()=>Cart::update($db,$a,$id,null,null),'INVALID_REQUEST');
    check(Cart::update($db,$a,$id,6,false)['quantity']===6,'update');
    check(!Cart::list($db,$a)['items'][0]['selected'],'selection persisted');
    check(Cart::list($db,$a,2,1)['items']===[],'paging');
    $db->exec("UPDATE inventory SET reserved_quantity=3 WHERE merchant_id=995001 AND store_id=995001");
    check(!Cart::list($db,$a)['items'][0]['available'],'stock changed');
    reject(fn()=>Cart::update($db,$a,$id,null,true),'INSUFFICIENT_STOCK');
    $db->exec("UPDATE products SET status=0 WHERE id=995001");
    $r=Cart::list($db,$a)['items'][0];
    check(!$r['available']&&$r['name']===null&&$r['price']===null,'revoked product redacted');
    check(!Cart::update($db,$a,$id,null,false)['selected'],'deselect unavailable');
    reject(fn()=>Cart::put($db,$a,$s,$st,1),'SKU_UNAVAILABLE');
    // The application role may delete cart rows, not users or other business tables.
    try {
        $db->exec("DELETE FROM users WHERE id=0");
        throw new RuntimeException('Unexpected DELETE privilege on users');
    } catch (PDOException $e) {
        check((int)($e->errorInfo[1]??0)===1142,'non-cart delete denied');
    }
    Cart::remove($db,$a,$id);
    check(Cart::list($db,$a)['total']==='0','delete unavailable');
    check((string)$db->query('SELECT quantity FROM inventory WHERE merchant_id=995001 AND store_id=995001')->fetchColumn()==='8','cart never decrements stock');
    check((string)$db->query('SELECT reserved_quantity FROM inventory WHERE merchant_id=995001 AND store_id=995001')->fetchColumn()==='3','cart never reserves stock');
    $db->rollBack();
}finally{if($db->inTransaction())$db->rollBack();}
check((string)$db->query('SELECT COUNT(*) FROM shopping_cart_items WHERE user_id BETWEEN 995001 AND 995003')->fetchColumn()==='0','rollback');
echo "A-CATALOG-03A real MySQL: $n checks passed; cart ownership, absolute quantity, stock, revocation, rollback\n";
