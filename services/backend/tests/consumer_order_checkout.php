<?php
declare(strict_types=1);
use app\ConsumerOrderCheckout as Checkout;
foreach(['ConsumerCatalogRead','OrderDraftService','OrderStockService','ConsumerOrderCheckout','ConsumerCheckoutSession'] as $class)require dirname(__DIR__).'/src/app/'.$class.'.php';
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('VALUE_CI_USE_V2')!=='1')exit(1);
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$n=0;
function check(bool $ok,string $message):void{global $n;if(!$ok)throw new RuntimeException($message);$n++;}
function reject(callable $fn,string $code):void{try{$fn();}catch(DomainException $e){check($e->getMessage()===$code,$code);return;}throw new RuntimeException('Expected '.$code);}
$db->beginTransaction();
try{
    $db->exec("INSERT INTO users(id,public_id,status) VALUES(995301,'ci-checkout-a',1),(995302,'ci-checkout-b',1),(995303,'ci-checkout-disabled',0)");
    $db->exec("INSERT INTO merchants(id,public_id,name,status,review_status,approved_at) VALUES(995301,'ci-checkout-merchant','CI Cart',1,'approved','2020-01-01')");
    $db->exec("INSERT INTO stores(id,merchant_id,name,status) VALUES(995301,995301,'CI Store',1),(995302,995301,'CI Closed',0)");
    $db->exec("INSERT INTO product_categories(id,merchant_id,name,visibility) VALUES(995301,995301,'CI Category',1)");
    $db->exec("INSERT INTO products(id,merchant_id,category_id,name,status,review_status,published_at) VALUES(995301,995301,995301,'CI Cart Product',1,'approved','2020-01-01')");
    $db->exec("INSERT INTO product_skus(id,merchant_id,product_id,sku_code,price,sale_status) VALUES(995301,995301,995301,'CI-CHECKOUT-SKU',12.34,1)");
    $db->exec("INSERT INTO inventory(merchant_id,store_id,sku_id,quantity,reserved_quantity) VALUES(995301,995301,995301,8,2),(995301,995302,995301,8,0)");
    $db->exec("UPDATE product_skus SET spec_label='CI Red / L' WHERE id=995301");
    $db->commit();
}finally{if($db->inTransaction())$db->rollBack();}
$buyer=995301;$merchant=995301;$store=995301;
$auth=static fn(PDO $db):string=>'995301';$wrong=static fn(PDO $db):string=>'995302';
$policy=static fn(array $scope):bool=>$scope['buyer_id']==='995301'&&$scope['merchant_id']==='995301'&&in_array($scope['action'],['quote','create','create_unconfirmed_internal','reserve','cancel','snapshot'],true);
$items=[['sku_id'=>995301,'quantity'=>2]];
$create=fn(string $key,?callable $a=null,?callable $p=null)=>Checkout::create($db,$merchant,$buyer,$store,$key,$items,$a,$p);
$snapshot=static fn()=>[(int)$db->query('SELECT COUNT(*) FROM orders WHERE merchant_id=995301')->fetchColumn(),(int)$db->query('SELECT COUNT(*) FROM order_items WHERE merchant_id=995301')->fetchColumn(),(int)$db->query('SELECT COUNT(*) FROM order_status_events WHERE merchant_id=995301')->fetchColumn(),$db->query('SELECT quantity,reserved_quantity FROM inventory WHERE merchant_id=995301 ORDER BY store_id')->fetchAll()];
$before=$snapshot();
$confirmedOnly=static fn(array $scope):bool=>$scope['action']==='create';
reject(fn()=>$create('ci-confirmed-only-denied',$auth,$confirmedOnly),'FORBIDDEN');
check($snapshot()===$before,'confirmed grant cannot create unconfirmed order');
reject(fn()=>$create('ci-checkout-disabled'),'CHECKOUT_DISABLED');
reject(fn()=>$create('ci-checkout-denied',$wrong,$policy),'FORBIDDEN');
reject(fn()=>$create('ci-checkout-denied',$auth,static fn(array $scope):bool=>false),'FORBIDDEN');
$db->exec("UPDATE products SET review_status='draft' WHERE id=995301");
reject(fn()=>$create('ci-checkout-draft',$auth,$policy),'SKU_UNAVAILABLE');
$db->exec("UPDATE products SET review_status='approved' WHERE id=995301");
$db->exec('UPDATE product_skus SET sale_status=0 WHERE id=995301');
reject(fn()=>$create('ci-checkout-sku',$auth,$policy),'SKU_UNAVAILABLE');
$db->exec('UPDATE product_skus SET sale_status=1 WHERE id=995301');
$db->exec('UPDATE merchants SET closed_at=UTC_TIMESTAMP() WHERE id=995301');
reject(fn()=>$create('ci-checkout-merchant',$auth,$policy),'SKU_UNAVAILABLE');
$db->exec('UPDATE merchants SET closed_at=NULL WHERE id=995301');
check($snapshot()===$before,'failed drafts leave no order, line, audit or inventory mutation');
$order=$create('ci-checkout-ok',$auth,$policy);$public=$order['public_id'];
check($order['total_amount']==='24.68'&&$order['status']==='draft'&&!$order['replayed'],'server price snapshot');
reject(fn()=>$create('ci-checkout-ok',$wrong,$policy),'FORBIDDEN');
check($create('ci-checkout-ok',$auth,$policy)['replayed'],'authenticated replay');
$move=fn(string $action,string $key,?callable $a=null,?callable $p=null)=>Checkout::transition($db,$merchant,$buyer,$public,$action,$key,null,$a,$p);
reject(fn()=>$move('reserve','ci-reserve',$wrong,$policy),'FORBIDDEN');
$beforeReserve=$snapshot();
$db->exec('UPDATE products SET status=0 WHERE id=995301');
reject(fn()=>$move('reserve','ci-reserve',$auth,$policy),'SKU_UNAVAILABLE');
check($snapshot()===$beforeReserve,'unavailable reserve no partial writes');
$db->exec('UPDATE products SET status=1 WHERE id=995301');
// Change the current catalog price after draft creation. Never rewrite the accepted draft.
$db->exec('UPDATE product_skus SET price=13.34 WHERE id=995301');
reject(fn()=>$move('reserve','ci-reserve',$auth,$policy),'PRICE_CHANGED');
check($snapshot()===$beforeReserve,'price drift leaves reservation and order state unchanged');
check($create('ci-checkout-ok',$auth,$policy)['total_amount']==='24.68','draft replay preserves original price');
$db->exec('UPDATE product_skus SET price=12.34 WHERE id=995301');
$amountUpdate=$db->prepare('UPDATE orders SET total_amount=? WHERE merchant_id=995301 AND public_id=?');
$amountUpdate->execute(['24.67',$public]);
reject(fn()=>$move('reserve','ci-reserve',$auth,$policy),'ORDER_AMOUNT_MISMATCH');
check($snapshot()===$beforeReserve,'amount mismatch rolls back reservation rows and counters');
$amountUpdate->execute(['24.68',$public]);
$badLine=$db->prepare('UPDATE order_items i JOIN orders o ON o.merchant_id=i.merchant_id AND o.id=i.order_id SET i.line_amount=? WHERE o.merchant_id=995301 AND o.public_id=?');
$badLine->execute(['24.67',$public]);
reject(fn()=>$move('reserve','ci-reserve',$auth,$policy),'ORDER_AMOUNT_MISMATCH');
check($snapshot()===$beforeReserve,'line amount mismatch does not reserve inventory or write audit');
$badLine->execute(['24.68',$public]);
check($move('reserve','ci-reserve',$auth,$policy)['status']==='reserved','eligible reservation');
check((int)$db->query('SELECT reserved_quantity FROM inventory WHERE merchant_id=995301 AND store_id=995301')->fetchColumn()===4,'reservation exactly once');
check($move('reserve','ci-reserve',$auth,$policy)['replayed'],'reservation replay');
$db->exec('UPDATE product_skus SET price=14.00 WHERE id=995301');
check($move('reserve','ci-reserve',$auth,$policy)['replayed'],'committed reservation replay not repriced');
reject(fn()=>Checkout::transition($db,$merchant,995302,$public,'cancel','ci-foreign',null,$wrong,static fn(array $scope):bool=>true),'FORBIDDEN');
$db->exec('UPDATE products SET status=0 WHERE id=995301');
// A corrupted reservation must not release another order's stock.
$reservationQuantity=$db->prepare('UPDATE order_stock_reservations r JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id SET r.quantity=? WHERE o.merchant_id=995301 AND o.public_id=?');
$reservationQuantity->execute([1,$public]);
$beforeBadRelease=$snapshot();
reject(fn()=>$move('cancel','ci-cancel',$auth,$policy),'INVALID_RESERVATION');
check($snapshot()===$beforeBadRelease,'mismatched reservation cannot change inventory, order lines or audit');
$state=$db->prepare('SELECT status FROM orders WHERE merchant_id=995301 AND public_id=?');
$state->execute([$public]);check($state->fetchColumn()==='reserved','mismatched reservation leaves order reserved');
$reservationQuantity->execute([2,$public]);
check($move('cancel','ci-cancel',$auth,$policy)['status']==='cancelled','release allowed after off shelf');
check((int)$db->query('SELECT reserved_quantity FROM inventory WHERE merchant_id=995301 AND store_id=995301')->fetchColumn()===2,'original reserved quantity restored');
check($move('cancel','ci-cancel',$auth,$policy)['replayed'],'cancel replay');
reject(fn()=>$move('cancel','ci-cancel',$wrong,$policy),'FORBIDDEN');
// Read-only quote and confirmation; no new order on stale quote.
$db->exec('UPDATE products SET status=1 WHERE id=995301');
$db->exec('UPDATE product_skus SET price=12.34 WHERE id=995301');
$quote=fn(?callable $a=null,?callable $p=null)=>Checkout::quote($db,$merchant,$buyer,$store,$items,$a,$p);
$beforeQuote=$snapshot();
reject(fn()=>$quote(),'CHECKOUT_DISABLED');
reject(fn()=>$quote($wrong,$policy),'FORBIDDEN');
$q=$quote($auth,$policy);
check($q['merchandise_subtotal']==='24.68'&&$q['items'][0]['unit_price']==='12.34'&&$q['items'][0]['line_amount']==='24.68','exact merchandise quote');
check($snapshot()===$beforeQuote&&$quote($auth,$policy)===$q,'quote read only and stable');
$confirmed=fn(string $fingerprint,?callable $a=null)=>Checkout::createConfirmed($db,$merchant,$buyer,$store,'ci-confirmed',$items,$fingerprint,$a,$policy);
$db->exec('UPDATE product_skus SET price=13.34 WHERE id=995301');
reject(fn()=>$confirmed($q['quote_fingerprint'],$auth),'QUOTE_CHANGED');
check($snapshot()===$beforeQuote,'stale quote leaves no writes');
$new=$quote($auth,$policy);
check($new['merchandise_subtotal']==='26.68'&&$new['quote_fingerprint']!==$q['quote_fingerprint'],'changed quote fingerprint');
reject(fn()=>$confirmed($new['quote_fingerprint'],$wrong),'FORBIDDEN');
$order2=$confirmed($new['quote_fingerprint'],$auth);
check($order2['total_amount']==='26.68'&&!$order2['replayed'],'confirmed draft exact subtotal');
reject(fn()=>$confirmed($q['quote_fingerprint'],$auth),'IDEMPOTENCY_CONFLICT');
$db->exec('UPDATE product_skus SET price=15.00 WHERE id=995301');
check($confirmed($new['quote_fingerprint'],$auth)['replayed'],'confirmed replay preserves amount');
check($confirmed($new['quote_fingerprint'],$auth)['total_amount']==='26.68','confirmed replay exact snapshot');
$read=fn(?callable $a=null,?callable $p=null)=>Checkout::snapshot($db,$merchant,$buyer,$order2['public_id'],$a,$p);
$beforeRead=$snapshot();
reject(fn()=>$read(),'CHECKOUT_DISABLED');
reject(fn()=>$read($wrong,$policy),'FORBIDDEN');
reject(fn()=>Checkout::snapshot($db,$merchant,995302,$order2['public_id'],$wrong,static fn(array $scope):bool=>true),'ORDER_NOT_FOUND');
$detail=$read($auth,$policy);
check($detail['merchandise_subtotal']==='26.68'&&$detail['items'][0]['unit_price']==='13.34'&&$detail['items'][0]['line_amount']==='26.68','saved order prices independent of catalog');
$db->exec("UPDATE products SET name='Changed catalog name',status=0 WHERE id=995301");
check($read($auth,$policy)===$detail,'saved name and price unchanged after catalog edit');
check($snapshot()===$beforeRead,'snapshot read only');
$amountUpdate->execute(['26.67',$order2['public_id']]);
reject(fn()=>$read($auth,$policy),'ORDER_AMOUNT_MISMATCH');
$amountUpdate->execute(['26.68',$order2['public_id']]);
check($read($auth,$policy)===$detail,'snapshot restored');
// Resource-scoped authorization: a grant for one order/store cannot authorize another.
$scopeRead=static fn(array $scope):bool=>$scope['action']==='snapshot'&&$scope['order_public_id']===$order2['public_id'];
check($read($auth,$scopeRead)===$detail,'order-specific read grant');
reject(fn()=>Checkout::snapshot($db,$merchant,$buyer,$public,$auth,$scopeRead),'FORBIDDEN');
$scopeQuote=static fn(array $scope):bool=>$scope['action']==='quote'&&$scope['store_id']==='995301'&&$scope['items']===$items;
$db->exec('UPDATE products SET status=1 WHERE id=995301');
check($quote($auth,$scopeQuote)['merchandise_subtotal']==='30.00','store and item scoped quote grant');
reject(fn()=>Checkout::quote($db,$merchant,$buyer,$store,[['sku_id'=>995301,'quantity'=>1]],$auth,$scopeQuote),'FORBIDDEN');
$scopeCreate=static fn(array $scope):bool=>$scope['action']==='create'&&$scope['quote_fingerprint']===$new['quote_fingerprint']&&$scope['idempotency_key']==='ci-confirmed'&&$scope['items']===$items;
check(Checkout::createConfirmed($db,$merchant,$buyer,$store,'ci-confirmed',$items,$new['quote_fingerprint'],$auth,$scopeCreate)['replayed'],'scoped confirmed replay');
reject(fn()=>Checkout::createConfirmed($db,$merchant,$buyer,$store,'ci-other-key',$items,$new['quote_fingerprint'],$auth,$scopeCreate),'FORBIDDEN');
$scopeCancel=static fn(array $scope):bool=>$scope['action']==='cancel'&&$scope['order_public_id']===$public&&$scope['idempotency_key']==='ci-cancel'&&$scope['expires_at']===null;
check($move('cancel','ci-cancel',$auth,$scopeCancel)['replayed'],'order and operation specific cancel replay');
reject(fn()=>$move('cancel','ci-other-key',$auth,$scopeCancel),'FORBIDDEN');
// Real hashed consumer sessions; all tokens are randomly generated synthetic fixtures.
$oldFlag=getenv('CONSUMER_AUTH_ENABLED');
$tokens=[];$insert=$db->prepare("INSERT INTO auth_sessions(token_hash,user_id,portal,merchant_id,expires_at) VALUES (?,?,?,?,UTC_TIMESTAMP()+INTERVAL 1 HOUR)");
foreach (['valid'=>[995301,'consumer',null],'other'=>[995302,'consumer',null],'admin'=>[995301,'admin',null],'expired'=>[995301,'consumer',null],'revoked'=>[995301,'consumer',null],'disabled'=>[995303,'consumer',null]] as $kind=>$fields) {
    $tokens[$kind]=bin2hex(random_bytes(32));$insert->execute([hash('sha256',$tokens[$kind]),...$fields]);
}
$change=$db->prepare('UPDATE auth_sessions SET expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE token_hash=?');$change->execute([hash('sha256',$tokens['expired'])]);
$revoke=$db->prepare('UPDATE auth_sessions SET revoked_at=UTC_TIMESTAMP() WHERE token_hash=?');$revoke->execute([hash('sha256',$tokens['revoked'])]);
try {
    putenv('CONSUMER_AUTH_ENABLED=0');
    reject(fn()=>\app\ConsumerCheckoutSession::authenticator($tokens['valid']),'CHECKOUT_DISABLED');
    putenv('CONSUMER_AUTH_ENABLED=1');
    reject(fn()=>\app\ConsumerCheckoutSession::authenticator('bad-token'),'FORBIDDEN');
    $real=\app\ConsumerCheckoutSession::authenticator($tokens['valid']);
    check($read($real,$policy)===$detail,'real consumer session resolves owner');
    foreach (['other','admin','expired','revoked','disabled'] as $kind) {
        reject(fn()=>$read(\app\ConsumerCheckoutSession::authenticator($tokens[$kind]),$policy),'FORBIDDEN');
    }
    reject(fn()=>$read(\app\ConsumerCheckoutSession::authenticator(bin2hex(random_bytes(32))),$policy),'FORBIDDEN');
    reject(fn()=>$read($real,static fn(array $scope):bool=>false),'FORBIDDEN');
    check($confirmed($new['quote_fingerprint'],$real)['replayed'],'real session confirmed replay');
    $revoke->execute([hash('sha256',$tokens['valid'])]);
    reject(fn()=>$confirmed($new['quote_fingerprint'],$real),'FORBIDDEN');
    putenv('CONSUMER_AUTH_ENABLED=0');
    reject(fn()=>$read($real,$policy),'FORBIDDEN');
} finally {
    foreach ($tokens as $token) $revoke->execute([hash('sha256',$token)]);
    putenv($oldFlag===false?'CONSUMER_AUTH_ENABLED':'CONSUMER_AUTH_ENABLED='.$oldFlag);
}
// V2 persisted SKU metadata and line amount do not follow current catalog edits.
check($detail['items'][0]['sku_code']==='CI-CHECKOUT-SKU'&&$detail['items'][0]['spec_label']==='CI Red / L','persisted SKU specification');
$db->exec("UPDATE product_skus SET sku_code='CI-CHANGED-SKU',spec_label='CI Blue / M' WHERE id=995301");
check($read($auth,$policy)===$detail,'historical SKU metadata stays unchanged');
$lineUpdate=$db->prepare('UPDATE order_items i JOIN orders o ON o.merchant_id=i.merchant_id AND o.id=i.order_id SET i.line_amount=? WHERE o.merchant_id=995301 AND o.public_id=?');
$lineUpdate->execute(['26.67',$order2['public_id']]);
reject(fn()=>$read($auth,$policy),'ORDER_AMOUNT_MISMATCH');
$lineUpdate->execute(['26.68',$order2['public_id']]);
check($read($auth,$policy)===$detail,'line snapshot restored');
// Delivery snapshot: existing V2 table; PII never accepted directly from client.
$db->exec("INSERT INTO user_addresses(id,user_id,recipient_name,recipient_phone,street_address) VALUES(995301,995301,'Synthetic A','00000000001','Synthetic Street A'),(995302,995302,'Synthetic B','00000000002','Synthetic Street B')");
$deliveryPolicy=static fn(array $scope):bool=>$scope['buyer_id']==='995301'&&$scope['merchant_id']==='995301'&&in_array($scope['action'],['quote','create','snapshot','delivery_snapshot'],true);
$deliveryQuote=fn(int $address)=>Checkout::quote($db,$merchant,$buyer,$store,$items,$auth,$deliveryPolicy,$address);
reject(fn()=>$deliveryQuote(995302),'ADDRESS_NOT_FOUND');
$delivery=$deliveryQuote(995301);
check($delivery['delivery_address']['street_address']==='Synthetic Street A','owner address quoted');
$deliveryCreate=fn(string $fingerprint,int $address=995301)=>Checkout::createConfirmed($db,$merchant,$buyer,$store,'ci-delivery-confirmed',$items,$fingerprint,$auth,$deliveryPolicy,$address);
$beforeDelivery=$snapshot();
$db->exec("UPDATE user_addresses SET street_address='Synthetic Street Updated' WHERE id=995301");
reject(fn()=>$deliveryCreate($delivery['quote_fingerprint']),'QUOTE_CHANGED');
check($snapshot()===$beforeDelivery,'changed address leaves no order or inventory writes');
$delivery=$deliveryQuote(995301);
$deliveryOrder=$deliveryCreate($delivery['quote_fingerprint']);
$deliveryRead=fn(callable $p)=>Checkout::snapshot($db,$merchant,$buyer,$deliveryOrder['public_id'],$auth,$p);
check(!array_key_exists('delivery_address',$deliveryRead($policy)),'ordinary order grant excludes PII');
$storedDelivery=$deliveryRead($deliveryPolicy)['delivery_address'];
check($storedDelivery['street_address']==='Synthetic Street Updated','address persisted in order transaction');
$db->exec("UPDATE user_addresses SET street_address='Synthetic Street Later',archived_at=UTC_TIMESTAMP() WHERE id=995301");
check($deliveryRead($deliveryPolicy)['delivery_address']===$storedDelivery,'archived address does not change history');
check($deliveryCreate($delivery['quote_fingerprint'])['replayed'],'successful address draft replay preserves history');
reject(fn()=>$deliveryCreate($delivery['quote_fingerprint'],995302),'IDEMPOTENCY_CONFLICT');
reject(fn()=>$deliveryQuote(995301),'ADDRESS_NOT_FOUND');
reject(fn()=>Checkout::snapshot($db,$merchant,995302,$deliveryOrder['public_id'],$wrong,static fn(array $scope):bool=>true),'ORDER_NOT_FOUND');
// Cancel an unreserved draft without touching inventory or the immutable snapshot.
$cancelDraft=fn(string $key,?callable $a=null,?callable $p=null)=>Checkout::transition($db,$merchant,$buyer,$deliveryOrder['public_id'],'cancel',$key,null,$a,$p);
$beforeCancelDraft=$snapshot();
reject(fn()=>$cancelDraft('ci-draft-cancel',$wrong,$policy),'FORBIDDEN');
reject(fn()=>$cancelDraft('ci-draft-cancel',$auth,static fn(array $scope):bool=>false),'FORBIDDEN');
check($snapshot()===$beforeCancelDraft,'unauthorized draft cancellation has no writes');
$cancelled=$cancelDraft('ci-draft-cancel',$auth,$policy);
check($cancelled['status']==='cancelled'&&!$cancelled['replayed'],'unreserved draft cancelled');
$afterCancelDraft=$snapshot();
check($afterCancelDraft[0]===$beforeCancelDraft[0]&&$afterCancelDraft[1]===$beforeCancelDraft[1]&&$afterCancelDraft[2]===$beforeCancelDraft[2]+1&&$afterCancelDraft[3]===$beforeCancelDraft[3],'only one audit event and no inventory mutation');
check($cancelDraft('ci-draft-cancel',$auth,$policy)['replayed'],'draft cancellation replay');
reject(fn()=>$cancelDraft('ci-draft-cancel',$wrong,$policy),'FORBIDDEN');
reject(fn()=>$cancelDraft('ci-draft-cancel-other',$auth,$policy),'INVALID_STATE');
reject(fn()=>Checkout::transition($db,$merchant,$buyer,$deliveryOrder['public_id'],'reserve','ci-reserve-cancelled',null,$auth,$policy),'INVALID_STATE');
check($deliveryRead($deliveryPolicy)['delivery_address']===$storedDelivery,'cancel preserves delivery snapshot');
check($snapshot()===$afterCancelDraft,'replay and rejected transitions leave state untouched');
// Residual reservation on a draft: isolated synthetic anomaly, never repair implicitly.
$residual=$create('ci-residual-reservation',$auth,$policy);
$residualId=$residual['public_id'];
$insertResidual=$db->prepare('INSERT INTO order_stock_reservations(merchant_id,order_id,store_id,sku_id,quantity) SELECT merchant_id,id,store_id,995301,1 FROM orders WHERE merchant_id=995301 AND public_id=?');
$insertResidual->execute([$residualId]);
$readResidual=$db->prepare('SELECT r.store_id,r.sku_id,r.quantity,r.released_at FROM order_stock_reservations r JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id WHERE o.merchant_id=995301 AND o.public_id=?');
$readResidual->execute([$residualId]);$residualRows=$readResidual->fetchAll();
check(count($residualRows)===1 && (int)$residualRows[0]['quantity']===1 && $residualRows[0]['released_at']===null,'synthetic residual reservation exists');
$residualBefore=$snapshot();
foreach(['reserve','cancel'] as $action){
    reject(fn()=>Checkout::transition($db,$merchant,$buyer,$residualId,$action,'ci-residual-'.$action,null,$auth,$policy),'INVALID_RESERVATION');
    $readResidual->execute([$residualId]);
    check($readResidual->fetchAll()===$residualRows && $snapshot()===$residualBefore,'residual rejection preserves records, inventory and audit');
}
$state->execute([$residualId]);check($state->fetchColumn()==='draft','residual rejection preserves draft status');
// Leave the isolated anomaly in the disposable CI database; no DELETE privilege or repair path.
// C handoff policy wrapper cannot accidentally grant the legacy entry.
reject(fn()=>Checkout::integrationPolicy(null),'CHECKOUT_DISABLED');
$integration=Checkout::integrationPolicy(static fn(array $scope):bool=>true);
$beforeIntegration=$snapshot();
reject(fn()=>$create('ci-integration-legacy',$auth,$integration),'FORBIDDEN');
check($snapshot()===$beforeIntegration,'integration policy cannot authorize legacy create');
$integrationScoped=Checkout::integrationPolicy($scopeCreate);
check(Checkout::createConfirmed($db,$merchant,$buyer,$store,'ci-confirmed',$items,$new['quote_fingerprint'],$auth,$integrationScoped)['replayed'],'integration preserves confirmed resource grant');
reject(fn()=>Checkout::createConfirmed($db,$merchant,$buyer,$store,'ci-integration-other',$items,$new['quote_fingerprint'],$auth,$integrationScoped),'FORBIDDEN');
check($snapshot()===$beforeIntegration,'integration replay and denial have no writes');
echo "R1-03A/B/C/D internal V2 checkout real MySQL: $n checks passed (authorization, sessions, quote, snapshot integrity, reservation, draft cancellation, release and replay)\n";
