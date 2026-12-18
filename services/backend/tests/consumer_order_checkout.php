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
$n=0;
require dirname(__DIR__).'/src/app/OrderPaymentIntentService.php';
$paymentQuote=$quote($auth,$policy);
$paymentOrder=Checkout::createConfirmed($db,$merchant,$buyer,$store,'ci-payment-order',$items,$paymentQuote['quote_fingerprint'],$auth,$policy);
$paymentPublic=$paymentOrder['public_id'];
$paymentPolicy=static fn(array $scope):bool=>$scope['action']==='payment_intent_create'&&$scope['merchant_id']==='995301'&&$scope['buyer_id']==='995301'&&$scope['order_public_id']===$paymentPublic&&$scope['currency_code']==='CNY'&&$scope['payment_channel']==='wechat';
$intent=fn(string $key,?callable $a,?callable $p,string $currency='CNY',string $channel='wechat')=>\app\OrderPaymentIntentService::create($db,$merchant,$buyer,$paymentPublic,$key,$channel,$currency,$a,$p);
$paymentCount=static fn()=>(int)$db->query('SELECT COUNT(*) FROM order_payment_intents WHERE merchant_id=995301')->fetchColumn();
$beforePayment=$paymentCount();
reject(fn()=>$intent('ci-pay',null,$paymentPolicy),'PAYMENT_DISABLED');
reject(fn()=>$intent('ci-pay',$auth,null),'PAYMENT_DISABLED');
reject(fn()=>$intent('ci-pay',$wrong,$paymentPolicy),'FORBIDDEN');
reject(fn()=>$intent('ci-pay',$auth,$paymentPolicy),'INVALID_STATE');
check($paymentCount()===$beforePayment,'no draft or unauthorized payment intent');
Checkout::transition($db,$merchant,$buyer,$paymentPublic,'reserve','ci-payment-reserve',null,$auth,$policy);
$beforePaymentState=$snapshot();
reject(fn()=>$intent('ci-pay',$auth,$paymentPolicy,'USD'),'FORBIDDEN');
$pay=$intent('ci-pay',$auth,$paymentPolicy);
check($pay['state']==='draft'&&$pay['requested_amount']===$paymentQuote['merchandise_subtotal']&&!$pay['replayed'],'server amount payment candidate');
check($intent('ci-pay',$auth,$paymentPolicy)['replayed'],'same key replay');
reject(fn()=>$intent('ci-pay-other',$auth,$paymentPolicy),'PAYMENT_INTENT_EXISTS');
reject(fn()=>$intent('ci-pay',$wrong,$paymentPolicy),'FORBIDDEN');
check($paymentCount()===$beforePayment+1&&$snapshot()===$beforePaymentState,'one intent and no order or stock mutation');
check(!isset($pay['provider_reference'])&&!isset($pay['verified_at']),'no fabricated channel success');
// No release or cancellation while an unresolved payment candidate exists.
$paymentBeforeCancel=$snapshot();
reject(fn()=>Checkout::transition($db,$merchant,$buyer,$paymentPublic,'cancel','ci-pay-cancel',null,$auth,$policy),'PAYMENT_INTENT_EXISTS');
reject(fn()=>\app\OrderStockService::transition($db,$merchant,$buyer,$paymentPublic,'cancel','ci-pay-legacy-cancel'),'PAYMENT_INTENT_EXISTS');
check($snapshot()===$paymentBeforeCancel&&$paymentCount()===$beforePayment+1,'payment blocks both cancellation paths without mutation');
$state->execute([$paymentPublic]);check($state->fetchColumn()==='reserved','payment order remains reserved');
$deadlineUpdate=$db->prepare('UPDATE orders SET reservation_expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE merchant_id=? AND public_id=?');
$deadlineUpdate->execute([$merchant,$paymentPublic]);
reject(fn()=>\app\OrderStockService::transition($db,$merchant,$buyer,$paymentPublic,'expire','system-expire'),'PAYMENT_INTENT_EXISTS');
check($snapshot()===$paymentBeforeCancel,'expiry cannot release unresolved payment stock');
reject(fn()=>$intent('ci-pay',$auth,$paymentPolicy),'INVALID_STATE');
echo "R1-04A internal payment intent real MySQL: $n checks passed\n";
$n=0;
$closePolicy=static fn(array $scope):bool=>$scope['action']==='payment_intent_close_unsent'&&$scope['merchant_id']==='995301'&&$scope['buyer_id']==='995301'&&$scope['order_public_id']===$paymentPublic&&$scope['intent_id']===$pay['intent_id'];
$close=fn(?callable $a,?callable $p)=>\app\OrderPaymentIntentService::closeUnsent($db,$merchant,$buyer,$paymentPublic,$pay['intent_id'],$a,$p);
reject(fn()=>$close(null,$closePolicy),'PAYMENT_DISABLED');
reject(fn()=>$close($wrong,$closePolicy),'FORBIDDEN');
reject(fn()=>$close($auth,$paymentPolicy),'FORBIDDEN');
$reference=$db->prepare('UPDATE order_payment_intents SET provider_reference=? WHERE merchant_id=? AND id=?');
$reference->execute(['synthetic-provider-ref',$merchant,$pay['intent_id']]);
reject(fn()=>$close($auth,$closePolicy),'PAYMENT_REQUIRES_RECONCILIATION');
$reference->execute([null,$merchant,$pay['intent_id']]);
$closed=$close($auth,$closePolicy);
check($closed['state']==='internal_closed'&&!$closed['replayed'],'close unsent candidate only');
check($close($auth,$closePolicy)['replayed'],'close replay');
check($snapshot()===$paymentBeforeCancel&&$paymentCount()===$beforePayment+1,'close preserves order stock and payment history');
$expired=\app\OrderStockService::transition($db,$merchant,$buyer,$paymentPublic,'expire','system-expire');
check($expired['status']==='expired'&&!$expired['replayed'],'safe release after internal close');
check($close($auth,$closePolicy)['replayed'],'close replay after expiry');
reject(fn()=>$intent('ci-pay',$auth,$paymentPolicy),'INVALID_STATE');
echo "R1-04B2 unsent payment close real MySQL: $n checks passed\n";


$n=0;
$dispatchQuote=$quote($auth,$policy);
$dispatchOrder=Checkout::createConfirmed($db,$merchant,$buyer,$store,'ci-dispatch-order',$items,$dispatchQuote['quote_fingerprint'],$auth,$policy);
$dispatchPublic=$dispatchOrder['public_id'];
Checkout::transition($db,$merchant,$buyer,$dispatchPublic,'reserve','ci-dispatch-reserve',null,$auth,$policy);
$dispatchPay=\app\OrderPaymentIntentService::create($db,$merchant,$buyer,$dispatchPublic,'ci-dispatch-pay','wechat','CNY',$auth,static fn(array $scope):bool=>$scope['action']==='payment_intent_create');
$dispatchPolicy=static fn(array $scope):bool=>$scope['action']==='payment_intent_claim_dispatch'&&$scope['merchant_id']==='995301'&&$scope['buyer_id']==='995301'&&$scope['order_public_id']===$dispatchPublic&&$scope['intent_id']===$dispatchPay['intent_id']&&$scope['requested_amount']===$dispatchQuote['merchandise_subtotal']&&$scope['currency_code']==='CNY'&&$scope['payment_channel']==='wechat';
$claim=fn(?callable $a,?callable $p)=>\app\OrderPaymentIntentService::claimDispatch($db,$merchant,$buyer,$dispatchPublic,$dispatchPay['intent_id'],$a,$p);
$beforeDispatch=$snapshot();
$dispatchState=$db->prepare('SELECT state FROM order_payment_intents WHERE merchant_id=? AND id=?');
reject(fn()=>$claim(null,$dispatchPolicy),'PAYMENT_DISABLED');
reject(fn()=>$claim($wrong,$dispatchPolicy),'FORBIDDEN');
reject(fn()=>$claim($auth,$paymentPolicy),'FORBIDDEN');
$dispatchState->execute([$merchant,$dispatchPay['intent_id']]);check($dispatchState->fetchColumn()==='draft','denial preserves draft');

$dispatchLine=$db->prepare('UPDATE order_items i JOIN orders o ON o.merchant_id=i.merchant_id AND o.id=i.order_id SET i.line_amount=i.line_amount+? WHERE o.merchant_id=? AND o.public_id=?');
$dispatchLine->execute(['0.01',$merchant,$dispatchPublic]);
reject(fn()=>$claim($auth,$dispatchPolicy),'ORDER_AMOUNT_MISMATCH');
$dispatchState->execute([$merchant,$dispatchPay['intent_id']]);check($dispatchState->fetchColumn()==='draft','invalid amount preserves draft');
$dispatchLine->execute(['-0.01',$merchant,$dispatchPublic]);
$dispatchReservation=$db->prepare('UPDATE order_stock_reservations r JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id SET r.quantity=r.quantity+? WHERE o.merchant_id=? AND o.public_id=?');
$dispatchReservation->execute([1,$merchant,$dispatchPublic]);
reject(fn()=>$claim($auth,$dispatchPolicy),'INVALID_RESERVATION');
$dispatchState->execute([$merchant,$dispatchPay['intent_id']]);check($dispatchState->fetchColumn()==='draft','invalid reservation preserves draft');
$dispatchReservation->execute([-1,$merchant,$dispatchPublic]);
check($snapshot()===$beforeDispatch,'restored snapshots unchanged after rejected claims');
$resolveBinding=static fn(array $scope):array=>['appid'=>'wx-ci-test','mchid'=>'1234567890','out_trade_no'=>$scope['order_public_id']];
$claimBound=fn(callable $resolver)=>\app\OrderPaymentIntentService::claimDispatch($db,$merchant,$buyer,$dispatchPublic,$dispatchPay['intent_id'],$auth,$dispatchPolicy,$resolver);
reject(fn()=>$claimBound(static fn(array $scope):array=>['appid'=>'bad value']),'INVALID_CALLBACK_BINDING');
$dispatchState->execute([$merchant,$dispatchPay['intent_id']]);check($dispatchState->fetchColumn()==='draft','invalid binding preserves draft');
$bindingRows=$db->prepare("SELECT event_key,source_kind,reported_state,reported_amount,currency_code,evidence_sha256,verified_at FROM payment_observation_events WHERE merchant_id=? AND payment_intent_id=?");
$bindingRows->execute([$merchant,$dispatchPay['intent_id']]);check($bindingRows->fetchAll()===[],'invalid binding has no durable evidence');
$claimed=$claimBound($resolveBinding);
check($claimed['state']==='dispatch_pending','dispatch claim persisted');
check($claimed['intent_id']===$dispatchPay['intent_id']&&$claimed['order_public_id']===$dispatchPublic,'dispatch contract binds intent and order');
check($claimed['merchant_id']===(string)$merchant&&$claimed['buyer_id']===(string)$buyer,'dispatch contract binds tenant and payer');
check($claimed['requested_amount']===$dispatchQuote['merchandise_subtotal']&&$claimed['currency_code']==='CNY'&&$claimed['payment_channel']==='wechat','dispatch contract uses persisted amount currency and channel');
$dispatchState->execute([$merchant,$dispatchPay['intent_id']]);check($dispatchState->fetchColumn()==='dispatch_pending','stored uncertainty');
reject(fn()=>$claim($auth,$dispatchPolicy),'PAYMENT_REQUIRES_RECONCILIATION');
reject(fn()=>\app\OrderPaymentIntentService::closeUnsent($db,$merchant,$buyer,$dispatchPublic,$dispatchPay['intent_id'],$auth,static fn(array $scope):bool=>$scope['action']==='payment_intent_close_unsent'),'PAYMENT_REQUIRES_RECONCILIATION');
reject(fn()=>Checkout::transition($db,$merchant,$buyer,$dispatchPublic,'cancel','ci-dispatch-cancel',null,$auth,$policy),'PAYMENT_INTENT_EXISTS');
$deadlineUpdate->execute([$merchant,$dispatchPublic]);
reject(fn()=>\app\OrderStockService::transition($db,$merchant,$buyer,$dispatchPublic,'expire','system-expire'),'PAYMENT_INTENT_EXISTS');
check($snapshot()===$beforeDispatch,'claim and denials preserve order stock and audit');
$bindingRows->execute([$merchant,$dispatchPay['intent_id']]);$bound=$bindingRows->fetchAll();
check(count($bound)===1&&$bound[0]['event_key']==='dispatch_binding_v1'&&$bound[0]['source_kind']==='internal_binding'&&$bound[0]['reported_state']==='dispatch_pending','one internal binding commitment');
$expectedScope=['merchant_id'=>(string)$merchant,'buyer_id'=>(string)$buyer,'order_public_id'=>$dispatchPublic,'intent_id'=>$dispatchPay['intent_id'],'requested_amount'=>$dispatchQuote['merchandise_subtotal'],'currency_code'=>'CNY','payment_channel'=>'wechat'];
$expectedDigest=hash('sha256',json_encode(['v'=>1,'scope'=>$expectedScope,'binding'=>$resolveBinding($expectedScope)],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
check($bound[0]['evidence_sha256']===$expectedDigest&&$bound[0]['reported_amount']===$dispatchQuote['merchandise_subtotal']&&$bound[0]['currency_code']==='CNY'&&$bound[0]['verified_at']===null,'commitment binds exact scope without provider verification');
echo "R1-04B3 dispatch claim real MySQL: $n checks passed\n";


require dirname(__DIR__).'/src/app/WechatPaymentRequestSigner.php';
$n=0;
$key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
if (!$key) throw new RuntimeException('Cannot create ephemeral test key');
$pub=openssl_pkey_get_details($key)['key'];
$target='/v3/pay/transactions/jsapi';
$body='{"amount":{"total":1234}}';
$sign=static fn(string $method,string $path,string $payload,string $nonce='TestNonce123',string $merchant='1234567890')=>\app\WechatPaymentRequestSigner::sign($method,$path,$payload,1700000000,$nonce,$merchant,'AB12',$key);
$header=$sign('POST',$target,$body);
check(str_starts_with($header,'WECHATPAY2-SHA256-RSA2048 mchid="1234567890",nonce_str="TestNonce123",timestamp="1700000000",serial_no="AB12",signature="'),'authorization fields');
check(preg_match('/signature="([^"]+)"$/D',$header,$m)===1,'signature field');
$sig=base64_decode($m[1],true);
check($sig!==false&&openssl_verify("POST\n".$target."\n1700000000\nTestNonce123\n".$body."\n",$sig,$pub,OPENSSL_ALGO_SHA256)===1,'independent RSA verification');
check(openssl_verify("POST\n".$target."\n1700000000\nTestNonce123\n".$body." \n",$sig,$pub,OPENSSL_ALGO_SHA256)===0,'body tampering rejected');
$query='/v3/pay/transactions/out-trade-no/test?mchid=1234567890';
$h=$sign('GET',$query,'');
check(preg_match('/signature="([^"]+)"$/D',$h,$g)===1&&openssl_verify("GET\n".$query."\n1700000000\nTestNonce123\n\n",base64_decode($g[1],true),$pub,OPENSSL_ALGO_SHA256)===1,'query and empty body signed exactly');
reject(fn()=>$sign('GET',$query,'{}'),'INVALID_SIGNING_INPUT');
reject(fn()=>$sign('POST',"https://example.com/v3/test",$body),'INVALID_SIGNING_INPUT');
reject(fn()=>$sign('POST',"/v3/test\n",$body),'INVALID_SIGNING_INPUT');
reject(fn()=>$sign('POST',$target,$body,'bad"nonce'),'INVALID_SIGNING_INPUT');
reject(fn()=>$sign('POST',$target,$body,'TestNonce123','bad"merchant'),'INVALID_SIGNING_INPUT');
echo "R1-04C2 offline request signing: $n checks passed\n";


require dirname(__DIR__).'/src/app/WechatPaymentCallbackVerifier.php';
$n=0;
$callbackBody='{"id":"ci-notification","resource":{"ciphertext":"synthetic"}}';
$callbackTime='1700000000';
$callbackNonce='CallbackNonce123';
$callbackSerial='PUB_KEY_ID_123';
$callbackPublic=openssl_pkey_get_public($pub);
if (!$callbackPublic) throw new RuntimeException('Cannot load ephemeral public key');
if (!openssl_sign($callbackTime."\n".$callbackNonce."\n".$callbackBody."\n",$callbackSig,$key,OPENSSL_ALGO_SHA256)) throw new RuntimeException('Cannot sign callback fixture');
$callbackSig=base64_encode($callbackSig);
$trusted=[$callbackSerial=>$callbackPublic,'AB12'=>$callbackPublic];
$verify=static fn(string $serial,string $ts,string $nonce,string $body,string $sig,array $keys,int $now=1700000000,int $window=300):bool=>\app\WechatPaymentCallbackVerifier::verify($serial,$ts,$nonce,$body,$sig,$keys,$now,$window);
check($verify($callbackSerial,$callbackTime,$callbackNonce,$callbackBody,$callbackSig,$trusted),'valid public key ID callback');
check($verify('AB12',$callbackTime,$callbackNonce,$callbackBody,$callbackSig,$trusted),'valid trusted certificate serial');
check(!$verify('AB13',$callbackTime,$callbackNonce,$callbackBody,$callbackSig,$trusted),'unknown serial');
check(!$verify($callbackSerial,$callbackTime,$callbackNonce,$callbackBody.' ',$callbackSig,$trusted),'raw body tampering');
check(!$verify($callbackSerial,$callbackTime,'OtherNonce',$callbackBody,$callbackSig,$trusted),'nonce tampering');
check(!$verify($callbackSerial,'1700000001',$callbackNonce,$callbackBody,$callbackSig,$trusted),'timestamp tampering');
check(!$verify($callbackSerial,$callbackTime,$callbackNonce,$callbackBody,$callbackSig,$trusted,1700000301),'stale timestamp');
check(!$verify($callbackSerial,$callbackTime,$callbackNonce,$callbackBody,$callbackSig,$trusted,1699999699),'future timestamp');
check(!$verify($callbackSerial,$callbackTime,$callbackNonce,$callbackBody,'WECHATPAY/SIGNTEST/'.$callbackSig,$trusted),'signature probe rejected');
check(!$verify($callbackSerial,$callbackTime,$callbackNonce,$callbackBody,$callbackSig,[]),'missing trust');
check(!$verify($callbackSerial,$callbackTime,$callbackNonce,$callbackBody,$callbackSig,$trusted,1700000000,301),'excessive freshness window denied');
check($verify($callbackSerial,$callbackTime,$callbackNonce,$callbackBody,$callbackSig,$trusted,1700000300),'freshness boundary');
echo "R1-04C3 offline callback verification: $n checks passed\n";


require dirname(__DIR__).'/src/app/WechatPaymentCallbackDecoder.php';
$n=0;
$aesKey=random_bytes(32);
$aad='transaction';
$plain='{"out_trade_no":"ci-order","amount":{"total":1234},"trade_state":"SUCCESS"}';
// JSON transport requires UTF-8; use a fixed synthetic ASCII nonce, unique per fixture encryption.
$aesNonce=bin2hex(random_bytes(6));
$cipher=openssl_encrypt($plain,'aes-256-gcm',$aesKey,OPENSSL_RAW_DATA,$aesNonce,$tag,$aad,16);
if ($cipher===false) throw new RuntimeException('Cannot encrypt fixture');
$resource=['algorithm'=>'AEAD_AES_256_GCM','nonce'=>$aesNonce,'associated_data'=>$aad,'ciphertext'=>base64_encode($cipher.$tag)];
$envelope=['id'=>'ci-decode','resource'=>$resource];
$raw=json_encode($envelope,JSON_THROW_ON_ERROR);
$resign=static function(string $raw)use($callbackTime,$callbackNonce,$key):string{
    if(!openssl_sign($callbackTime."\n".$callbackNonce."\n".$raw."\n",$sig,$key,OPENSSL_ALGO_SHA256))throw new RuntimeException('Cannot sign fixture');
    return base64_encode($sig);
};
$decode=static fn(string $raw,string $sig,string $aes)=>\app\WechatPaymentCallbackDecoder::decode($callbackSerial,$callbackTime,$callbackNonce,$raw,$sig,$trusted,1700000000,300,$aes);
$decoded=$decode($raw,$resign($raw),$aesKey);
check($decoded['resource']->out_trade_no==='ci-order'&&$decoded['resource']->amount->total===1234,'authenticated payload');
check($decoded['envelope']->id==='ci-decode'&&$decoded['evidence_sha256']===hash('sha256',$raw),'raw evidence binding');
reject(fn()=>$decode($raw.' ',$resign($raw),$aesKey),'INVALID_CALLBACK_SIGNATURE');
reject(fn()=>$decode($raw,$resign($raw),substr($aesKey,0,31)),'INVALID_CALLBACK_KEY');
$wrongKey=$aesKey;$wrongKey[0]=chr(ord($wrongKey[0])^1);
reject(fn()=>$decode($raw,$resign($raw),$wrongKey),'CALLBACK_DECRYPTION_FAILED');
$mutate=static fn(array $patch)=>json_encode(['id'=>'ci-decode','resource'=>array_replace($resource,$patch)],JSON_THROW_ON_ERROR);
foreach([['associated_data'=>'wrong'],['nonce'=>'000000000000'],['ciphertext'=>base64_encode($cipher.substr($tag,0,15).chr(ord($tag[15])^1))]] as $patch){
    $bad=$mutate($patch);
    reject(fn()=>$decode($bad,$resign($bad),$aesKey),'CALLBACK_DECRYPTION_FAILED');
}
foreach([['algorithm'=>'invalid'],['ciphertext'=>'!!!'],['nonce'=>'short'],['associated_data'=>123]] as $patch){
    $bad=$mutate($patch);
    reject(fn()=>$decode($bad,$resign($bad),$aesKey),'INVALID_CALLBACK_RESOURCE');
}
$bad='not-json';
reject(fn()=>$decode($bad,$resign($bad),$aesKey),'INVALID_CALLBACK_RESOURCE');
echo "R1-04C4A offline authenticated callback decoding: $n checks passed\n";


require dirname(__DIR__).'/src/app/WechatPaymentCallbackMatcher.php';
$n=0;
$binding=['appid'=>'wx-ci-test','mchid'=>'1234567890','out_trade_no'=>'ci-order-123','requested_amount'=>'12.34','currency_code'=>'CNY','payment_channel'=>'wechat','state'=>'dispatch_pending'];
$payload=['appid'=>$binding['appid'],'mchid'=>$binding['mchid'],'out_trade_no'=>$binding['out_trade_no'],'transaction_id'=>'12345678901234567890','trade_state'=>'SUCCESS','amount'=>['total'=>1234,'currency'=>'CNY']];
$makeCallback=static function(array $payload,array $patch=[])use($aesKey,$aad):string{
    $nonce=bin2hex(random_bytes(6));
    $cipher=openssl_encrypt(json_encode($payload,JSON_THROW_ON_ERROR),'aes-256-gcm',$aesKey,OPENSSL_RAW_DATA,$nonce,$tag,$aad,16);
    if($cipher===false)throw new RuntimeException('Cannot encrypt fixture');
    return json_encode(array_replace(['id'=>'ci-match','event_type'=>'TRANSACTION.SUCCESS','resource_type'=>'encrypt-resource','resource'=>['algorithm'=>'AEAD_AES_256_GCM','original_type'=>'transaction','nonce'=>$nonce,'associated_data'=>$aad,'ciphertext'=>base64_encode($cipher.$tag)]],$patch),JSON_THROW_ON_ERROR);
};
$match=static fn(string $raw,array $binding)=>\app\WechatPaymentCallbackMatcher::match($callbackSerial,$callbackTime,$callbackNonce,$raw,$resign($raw),$trusted,1700000000,300,$aesKey,$binding);
$matched=$match($makeCallback($payload),$binding);
check($matched['event_id']==='ci-match'&&$matched['provider_reference']===$payload['transaction_id']&&$matched['amount_minor']===1234&&$matched['currency_code']==='CNY','matched evidence candidate');
foreach(['appid','mchid','out_trade_no'] as $field){
    reject(fn()=>$match($makeCallback(array_replace($payload,[$field=>'wrong'])),$binding),'CALLBACK_IDENTITY_MISMATCH');
}
foreach([['total'=>1235,'currency'=>'CNY'],['total'=>'1234','currency'=>'CNY'],['total'=>1234,'currency'=>'USD']] as $amount){
    reject(fn()=>$match($makeCallback(array_replace($payload,['amount'=>$amount])),$binding),'CALLBACK_AMOUNT_MISMATCH');
}
foreach([['trade_state'=>'NOTPAY'],['transaction_id'=>''],['sub_mchid'=>'123']] as $patch){
    reject(fn()=>$match($makeCallback(array_replace($payload,$patch)),$binding),'UNSUPPORTED_CALLBACK_EVENT');
}
reject(fn()=>$match($makeCallback($payload,['event_type'=>'REFUND.SUCCESS']),$binding),'UNSUPPORTED_CALLBACK_EVENT');
foreach([['state'=>'draft'],['requested_amount'=>'0.00'],['requested_amount'=>'12.340'],['currency_code'=>'USD'],['payment_channel'=>'other']] as $patch){
    reject(fn()=>$match($makeCallback($payload),array_replace($binding,$patch)),'INVALID_CALLBACK_BINDING');
}
echo "R1-04C4B offline direct merchant callback matching: $n checks passed\n";


$n=0;
$observePolicy=static fn(array $scope):bool=>$scope['action']==='payment_intent_observe_wechat';
$amountMinor=(int)str_replace('.','',$dispatchQuote['merchandise_subtotal']);
$boundPayload=array_replace($payload,$resolveBinding($expectedScope),['amount'=>['total'=>$amountMinor,'currency'=>'CNY']]);
$boundRaw=$makeCallback($boundPayload);
$observe=static fn(string $raw,?callable $policy=null,?callable $resolver=null)=>\app\OrderPaymentIntentService::observeWechat($db,$merchant,$buyer,$dispatchPublic,$dispatchPay['intent_id'],$callbackSerial,$callbackTime,$callbackNonce,$raw,$resign($raw),$trusted,1700000000,300,$aesKey,func_num_args()>=2?$policy:$observePolicy,$resolver??$resolveBinding);
reject(fn()=>$observe($boundRaw,null),'PAYMENT_DISABLED');
reject(fn()=>$observe($boundRaw,static fn(array $s):bool=>false),'FORBIDDEN');
reject(fn()=>$observe($boundRaw,$observePolicy,static fn(array $s):array=>['appid'=>'wrong','mchid'=>'1234567890','out_trade_no'=>$s['order_public_id']]),'CALLBACK_BINDING_MISMATCH');
reject(fn()=>$observe($makeCallback(array_replace($boundPayload,['amount'=>['total'=>$amountMinor+1,'currency'=>'CNY']]))),'CALLBACK_AMOUNT_MISMATCH');
$bindingRows->execute([$merchant,$dispatchPay['intent_id']]);check(count($bindingRows->fetchAll())===1,'denials leave only binding commitment');
$observed=$observe($boundRaw);
check($observed['observation']==='success_observed'&&$observed['state']==='dispatch_pending'&&!$observed['replayed'],'verified observation persisted without payment transition');
check($observe($boundRaw)['replayed']===true,'identical callback replay');
reject(fn()=>$observe($makeCallback($boundPayload)),'CALLBACK_EVENT_CONFLICT');
reject(fn()=>$observe($makeCallback($boundPayload,['id'=>'ci-other-event'])),'PAYMENT_REQUIRES_RECONCILIATION');
$bindingRows->execute([$merchant,$dispatchPay['intent_id']]);check(count($bindingRows->fetchAll())===3,'one binding and two observation commitments');
$dispatchState->execute([$merchant,$dispatchPay['intent_id']]);check($dispatchState->fetchColumn()==='dispatch_pending','observation does not mark paid');
check($snapshot()===$beforeDispatch,'observation preserves stock order and audit');
echo "R1-04C4C2 authenticated callback observation real MySQL: $n checks passed\n";


$n=0;
$recoveryPolicy=static fn(array $s):bool=>$s['action']==='payment_intent_recovery_status';
$recover=static fn(?callable $policy)=>\app\OrderPaymentIntentService::recoveryStatus($db,$merchant,$buyer,$dispatchPublic,$dispatchPay['intent_id'],$policy);
reject(fn()=>$recover(null),'PAYMENT_DISABLED');
reject(fn()=>$recover(static fn(array $s):bool=>false),'FORBIDDEN');
$r=$recover($recoveryPolicy);
check($r['recovery_status']==='verified_observation_pending_application'&&$r['payment_state']==='dispatch_pending'&&$r['order_status']==='reserved'&&!$r['may_resend'],'verified evidence recovery without resend');
$alterObservation=$db->prepare("UPDATE payment_observation_events SET evidence_sha256=? WHERE merchant_id=? AND payment_intent_id=? AND event_key LIKE 'wx_tx_%'");
$alterObservation->execute([str_repeat('0',64),$merchant,$dispatchPay['intent_id']]);
check($recover($recoveryPolicy)['recovery_status']==='manual_reconciliation','inconsistent evidence blocks automatic recovery');
$alterObservation->execute([hash('sha256',$boundRaw),$merchant,$dispatchPay['intent_id']]);
check($recover($recoveryPolicy)['recovery_status']==='verified_observation_pending_application','restored evidence recovery');
check($snapshot()===$beforeDispatch,'recovery preserves stock order audit');
echo "R1-04C4D payment recovery classification real MySQL: $n checks passed\n";


// The isolated CI migration harness installs the explicit additive gate before this test.
$n=0;
$applyPolicy=static fn(array $s):bool=>$s['action']==='payment_intent_apply_observed';
// Synthetic gate deliberately restricted to this fixture. Production requires durable global uniqueness.
$gate=static fn(PDO $d,array $s):bool=>$d->inTransaction()&&$s['intent_id']===$dispatchPay['intent_id']&&$s['provider_reference']===$payload['transaction_id'];
$apply=static fn(?callable $policy,?callable $claim,string $ref)=>\app\OrderPaymentIntentService::applyObservedWechat($db,$merchant,$buyer,$dispatchPublic,$dispatchPay['intent_id'],$ref,$policy,$claim);
$reference=$payload['transaction_id'];
reject(fn()=>$apply(null,$gate,$reference),'PAYMENT_DISABLED');
reject(fn()=>$apply($applyPolicy,null,$reference),'PAYMENT_DISABLED');
reject(fn()=>$apply($applyPolicy,static fn(PDO $d,array $s):bool=>false,$reference),'PAYMENT_REQUIRES_RECONCILIATION');
reject(fn()=>$apply($applyPolicy,$gate,'123456'),'PAYMENT_REQUIRES_RECONCILIATION');
check($snapshot()===$beforeDispatch,'failed application preserves all stock and order data');
$readStock=$db->prepare('SELECT i.sku_id,i.quantity,i.reserved_quantity,r.quantity AS ordered_quantity FROM inventory i JOIN order_stock_reservations r ON r.merchant_id=i.merchant_id AND r.store_id=i.store_id AND r.sku_id=i.sku_id JOIN orders o ON o.merchant_id=r.merchant_id AND o.id=r.order_id WHERE o.merchant_id=? AND o.public_id=? ORDER BY i.sku_id');
$readStock->execute([$merchant,$dispatchPublic]);$stockBefore=$readStock->fetchAll(PDO::FETCH_ASSOC);
$paid=$apply($applyPolicy,$gate,$reference);
check($paid['state']==='verified_paid'&&$paid['order_status']==='paid'&&!$paid['replayed'],'authenticated evidence applied');
$readStock->execute([$merchant,$dispatchPublic]);$stockAfter=$readStock->fetchAll(PDO::FETCH_ASSOC);
check(count($stockBefore)>0&&count($stockBefore)===count($stockAfter),'stock rows retained');
foreach($stockBefore as $i=>$row) {
    check((int)$stockAfter[$i]['quantity']===(int)$row['quantity']-(int)$row['ordered_quantity']&&(int)$stockAfter[$i]['reserved_quantity']===(int)$row['reserved_quantity']-(int)$row['ordered_quantity'],'consume reserved inventory exactly once');
}
check($apply($applyPolicy,$gate,$reference)['replayed']===true,'payment application replay');
$readStock->execute([$merchant,$dispatchPublic]);check($readStock->fetchAll(PDO::FETCH_ASSOC)===$stockAfter,'replay does not consume stock twice');
$dispatchState->execute([$merchant,$dispatchPay['intent_id']]);check($dispatchState->fetchColumn()==='verified_paid','durable payment state');
echo "R1-04E internal payment application real MySQL: $n checks passed\n";


$n=0;
$globalScope=['payment_channel'=>'wechat','provider_reference'=>$reference,'intent_id'=>$dispatchPay['intent_id']];
check(!\app\OrderPaymentIntentService::claimGlobalWechatReference($db,$globalScope),'global ownership requires transaction');
$db->beginTransaction();
check(\app\OrderPaymentIntentService::claimGlobalWechatReference($db,$globalScope),'same intent owns global reference');
check(!\app\OrderPaymentIntentService::claimGlobalWechatReference($db,array_replace($globalScope,['intent_id'=>'1'])),'different intent denied globally');
$db->rollBack();
$duplicate=$db->prepare("INSERT INTO order_payment_intents(merchant_id,order_id,payer_user_id,intent_key,payment_channel,requested_amount,currency_code,state,provider_reference,actor_user_id) SELECT merchant_id,order_id,payer_user_id,'ci-duplicate-global',payment_channel,requested_amount,currency_code,'verified_paid',provider_reference,actor_user_id FROM order_payment_intents WHERE id=?");
try {$duplicate->execute([$dispatchPay['intent_id']]);check(false,'duplicate global reference must fail');} catch(PDOException $e){check((string)$e->getCode()==='23000'&&(int)$e->errorInfo[1]===1062,'database unique key rejects duplicate reference');}
echo "R1-04F global provider reference real MySQL: $n checks passed\n";


// R1-06A: use the actually verified paid fixture, no fabricated payment state.
require dirname(__DIR__).'/src/app/OrderFulfillmentService.php';
$n=0;
$db->exec("INSERT INTO merchant_members(merchant_id,user_id,role_id) SELECT 995301,995302,id FROM roles WHERE code='merchant-owner' AND scope='merchant'");
$merchantAuth=static fn(PDO $d):string=>'995302';
$shipPolicy=static fn(array $s):bool=>$s['action']==='ship'&&$s['merchant_id']==='995301'&&$s['actor_user_id']==='995302';
$ship=static fn(string $key,?callable $a,?callable $p,string $tracking='CI123')=>\app\OrderFulfillmentService::ship($db,$merchant,995302,$dispatchPublic,$key,'CI-CARRIER',$tracking,$a,$p);
reject(fn()=>$ship('ci-ship',null,$shipPolicy),'FULFILLMENT_DISABLED');
reject(fn()=>$ship('ci-ship',$auth,$shipPolicy),'FORBIDDEN');
reject(fn()=>$ship('ci-ship',$merchantAuth,static fn(array $s):bool=>false),'FORBIDDEN');
reject(fn()=>$ship('ci-ship',$merchantAuth,$shipPolicy),'DELIVERY_REQUIRED');
reject(fn()=>\app\OrderFulfillmentService::ship($db,$merchant,995302,$public,'ci-unpaid','CI-CARRIER','CI123',$merchantAuth,$shipPolicy),'PAYMENT_NOT_VERIFIED');
reject(fn()=>\app\OrderFulfillmentService::ship($db,101,995302,$dispatchPublic,'ci-cross','CI-CARRIER','CI123',$merchantAuth,$shipPolicy),'FORBIDDEN');
$db->prepare("INSERT INTO order_delivery_snapshots(merchant_id,order_id,recipient_name,recipient_phone,street_address) SELECT merchant_id,id,'CI Recipient','00000000001','CI Street' FROM orders WHERE merchant_id=? AND public_id=?")->execute([$merchant,$dispatchPublic]);
$shipped=$ship('ci-ship',$merchantAuth,$shipPolicy);
check($shipped['order_status']==='shipped'&&!$shipped['replayed'],'paid order shipped');
check($ship('ci-ship',$merchantAuth,$shipPolicy)['replayed'],'idempotent shipment');
reject(fn()=>$ship('ci-ship',$merchantAuth,$shipPolicy,'CHANGED'),'SHIPMENT_CONFLICT');
reject(fn()=>$ship('ci-other',$merchantAuth,$shipPolicy),'SHIPMENT_CONFLICT');
$shipmentCheck=$db->prepare('SELECT COUNT(*) FROM order_shipments WHERE merchant_id=? AND id=? AND state=? AND shipped_at IS NOT NULL');
$shipmentCheck->execute([$merchant,$shipped['shipment_id'],'shipped']);check((int)$shipmentCheck->fetchColumn()===1,'durable shipment');
$shipmentLines=$db->prepare('SELECT COUNT(*) FROM order_shipment_items s JOIN order_items i ON i.merchant_id=s.merchant_id AND i.order_id=s.order_id AND i.id=s.order_item_id AND i.quantity=s.quantity WHERE s.merchant_id=? AND s.shipment_id=?');
$shipmentLines->execute([$merchant,$shipped['shipment_id']]);check((int)$shipmentLines->fetchColumn()>0,'shipment item quantity matches order');
$trackingCheck=$db->prepare("SELECT COUNT(*) FROM shipment_tracking_events WHERE merchant_id=? AND shipment_id=? AND event_source='merchant' AND verified_at IS NULL");
$trackingCheck->execute([$merchant,$shipped['shipment_id']]);check((int)$trackingCheck->fetchColumn()===1,'one unverified merchant tracking event');
$readStock->execute([$merchant,$dispatchPublic]);check($readStock->fetchAll(PDO::FETCH_ASSOC)===$stockAfter,'shipment does not deduct stock again');
echo "R1-06A internal merchant fulfillment real MySQL: $n checks passed\n";


$n=0;
$receiptPolicy=static fn(array $s):bool=>$s['merchant_id']==='995301'&&$s['buyer_id']==='995301'&&in_array($s['action'],['receive','tracking'],true);
$receive=static fn(?callable $a,?callable $p)=>\app\OrderFulfillmentService::receive($db,$merchant,$buyer,$dispatchPublic,$a,$p);
$tracking=static fn(?callable $a,?callable $p)=>\app\OrderFulfillmentService::tracking($db,$merchant,$buyer,$dispatchPublic,$a,$p);
reject(fn()=>$receive(null,$receiptPolicy),'FULFILLMENT_DISABLED');
reject(fn()=>$receive($wrong,$receiptPolicy),'FORBIDDEN');
reject(fn()=>$receive($auth,static fn(array $s):bool=>false),'FORBIDDEN');
reject(fn()=>\app\OrderFulfillmentService::receive($db,$merchant,995302,$dispatchPublic,$wrong,static fn(array $s):bool=>true),'ORDER_NOT_FOUND');
reject(fn()=>\app\OrderFulfillmentService::tracking($db,$merchant,995302,$dispatchPublic,$wrong,static fn(array $s):bool=>true),'ORDER_NOT_FOUND');
reject(fn()=>\app\OrderFulfillmentService::receive($db,$merchant,$buyer,$public,$auth,$receiptPolicy),'INVALID_SHIPMENT_STATE');
$beforeReceipt=$tracking($auth,$receiptPolicy);
check($beforeReceipt['order_status']==='shipped'&&count($beforeReceipt['shipments'])===1&&$beforeReceipt['shipments'][0]['tracking_number']==='CI123','buyer tracking projection');
$receipt=$receive($auth,$receiptPolicy);
check($receipt['order_status']==='received'&&!$receipt['replayed'],'buyer confirmed receipt');
check($receive($auth,$receiptPolicy)['replayed'],'receipt replay');
$afterReceipt=$tracking($auth,$receiptPolicy);
check($afterReceipt['order_status']==='received'&&count($afterReceipt['shipments'][0]['events'])===2,'one receipt tracking event');
check($afterReceipt['shipments'][0]['delivered_at']===null&&$afterReceipt['shipments'][0]['events'][1]['verified_at']===null&&$afterReceipt['shipments'][0]['events'][1]['event_source']==='buyer','no invented carrier verification');
check(!isset($afterReceipt['shipments'][0]['id'])&&!isset($afterReceipt['shipments'][0]['actor_user_id']),'internal identities excluded');
$readStock->execute([$merchant,$dispatchPublic]);check($readStock->fetchAll(PDO::FETCH_ASSOC)===$stockAfter,'receipt leaves inventory unchanged');
echo "R1-06B internal buyer receipt and tracking real MySQL: $n checks passed\n";


require dirname(__DIR__).'/src/app/OrderRefundIntake.php';
$n=0;
$refundPolicy=static fn(array $s):bool=>$s['action']==='refund_request_submit'&&$s['merchant_id']==='995301'&&$s['buyer_id']==='995301'&&$s['order_public_id']===$dispatchPublic&&$s['requested_amount']===$dispatchQuote['merchandise_subtotal']&&$s['request_kind']==='full_order';
$refund=static fn(string $key,?callable $a,?callable $p,string $reason='ci_reason')=>\app\OrderRefundIntake::submit($db,$merchant,$buyer,$dispatchPublic,$key,$reason,$a,$p);
reject(fn()=>$refund('ci-refund',null,$refundPolicy),'REFUND_DISABLED');
reject(fn()=>$refund('ci-refund',$wrong,$refundPolicy),'FORBIDDEN');
reject(fn()=>$refund('ci-refund',$auth,static fn(array $s):bool=>false),'FORBIDDEN');
reject(fn()=>\app\OrderRefundIntake::submit($db,$merchant,995302,$dispatchPublic,'ci-other','ci_reason',$wrong,static fn(array $s):bool=>true),'ORDER_NOT_FOUND');
reject(fn()=>\app\OrderRefundIntake::submit($db,$merchant,$buyer,$public,'ci-unpaid','ci_reason',$auth,static fn(array $s):bool=>true),'INVALID_STATE');
$beforeRefund=$snapshot();
$r=$refund('ci-refund',$auth,$refundPolicy);
check($r['state']==='submitted'&&!$r['replayed']&&$r['requested_amount']===$dispatchQuote['merchandise_subtotal'],'server derived request amount');
check($refund('ci-refund',$auth,$refundPolicy)['replayed'],'idempotent refund intake');
reject(fn()=>$refund('ci-refund',$auth,$refundPolicy,'changed'),'REFUND_REQUEST_CONFLICT');
reject(fn()=>$refund('ci-refund-other',$auth,$refundPolicy),'REFUND_REQUEST_CONFLICT');
$refundCheck=$db->prepare("SELECT COUNT(*) FROM refund_request_events WHERE merchant_id=? AND refund_request_id=? AND event_kind='submit'");
$refundCheck->execute([$merchant,$r['refund_id']]);check((int)$refundCheck->fetchColumn()===1,'one durable request event');
$refundItems=$db->prepare('SELECT SUM(requested_amount) FROM order_refund_items WHERE merchant_id=? AND refund_request_id=?');
$refundItems->execute([$merchant,$r['refund_id']]);check($refundItems->fetchColumn()===$r['requested_amount'],'request item totals');
check($snapshot()===$beforeRefund,'intake leaves order inventory and order events unchanged');
$dispatchState->execute([$merchant,$dispatchPay['intent_id']]);check($dispatchState->fetchColumn()==='verified_paid','no refund execution');
echo "R1-06C internal refund intake real MySQL: $n checks passed\n";


$n=0;
$refundId=$r['refund_id'];
$reviewPolicy=static fn(array $s):bool=>$s['action']==='refund_request_review'&&$s['merchant_id']==='995301'&&$s['actor_user_id']==='995302'&&$s['refund_id']===$refundId;
$review=static fn(string $decision,?callable $a,?callable $p,string $reason='ci_review')=>\app\OrderRefundIntake::review($db,$merchant,995302,$dispatchPublic,$refundId,$decision,$reason,$a,$p);
reject(fn()=>$review('approved',null,$reviewPolicy),'REFUND_DISABLED');
reject(fn()=>$review('approved',$auth,$reviewPolicy),'FORBIDDEN');
reject(fn()=>$review('approved',$merchantAuth,static fn(array $s):bool=>false),'FORBIDDEN');
reject(fn()=>\app\OrderRefundIntake::review($db,101,995302,$dispatchPublic,$refundId,'approved','ci_review',$merchantAuth,static fn(array $s):bool=>true),'FORBIDDEN');
reject(fn()=>$review('paid',$merchantAuth,$reviewPolicy),'INVALID_REVIEW');
$beforeReview=$snapshot();
$badRefundLine=$db->prepare('UPDATE order_refund_items SET requested_quantity=requested_quantity+? WHERE merchant_id=? AND refund_request_id=?');
$badRefundLine->execute([1,$merchant,$refundId]);
reject(fn()=>$review('approved',$merchantAuth,$reviewPolicy),'REFUND_ITEMS_MISMATCH');
$badRefundLine->execute([-1,$merchant,$refundId]);
$approved=$review('approved',$merchantAuth,$reviewPolicy);
check($approved['state']==='approved'&&!$approved['replayed'],'decision persisted');
check($review('approved',$merchantAuth,$reviewPolicy)['replayed'],'review replay');
reject(fn()=>$review('rejected',$merchantAuth,$reviewPolicy),'REVIEW_CONFLICT');
reject(fn()=>$review('approved',$merchantAuth,$reviewPolicy,'changed'),'REVIEW_CONFLICT');
$reviewCheck=$db->prepare("SELECT COUNT(*) FROM refund_request_events WHERE merchant_id=? AND refund_request_id=? AND event_key='review' AND to_state='approved'");
$reviewCheck->execute([$merchant,$refundId]);check((int)$reviewCheck->fetchColumn()===1,'one review event');
check($snapshot()===$beforeReview,'review does not change order stock or order events');
$dispatchState->execute([$merchant,$dispatchPay['intent_id']]);check($dispatchState->fetchColumn()==='verified_paid','approval is not a refund');
echo "R1-06D internal refund review real MySQL: $n checks passed\n";


$n=0;
$dispatchRefundPolicy=static fn(array $s):bool=>$s['action']==='refund_claim_dispatch'&&$s['merchant_id']==='995301'&&$s['actor_user_id']==='995302'&&$s['refund_id']===$refundId&&$s['requested_amount']===$dispatchQuote['merchandise_subtotal']&&$s['provider_reference']===$reference;
$claimRefund=static fn(?callable $a,?callable $p)=>\app\OrderRefundIntake::claimDispatch($db,$merchant,995302,$dispatchPublic,$refundId,$a,$p);
reject(fn()=>$claimRefund(null,$dispatchRefundPolicy),'REFUND_DISABLED');
reject(fn()=>$claimRefund($auth,$dispatchRefundPolicy),'FORBIDDEN');
reject(fn()=>$claimRefund($merchantAuth,$reviewPolicy),'FORBIDDEN');
reject(fn()=>$claimRefund($merchantAuth,static fn(array $s):bool=>false),'FORBIDDEN');
$beforeRefundDispatch=$snapshot();
$badRefundLine->execute([1,$merchant,$refundId]);
reject(fn()=>$claimRefund($merchantAuth,$dispatchRefundPolicy),'REFUND_ITEMS_MISMATCH');
$badRefundLine->execute([-1,$merchant,$refundId]);
$refundClaim=$claimRefund($merchantAuth,$dispatchRefundPolicy);
check($refundClaim['state']==='dispatch_pending'&&!$refundClaim['may_resend']&&$refundClaim['requested_amount']===$dispatchQuote['merchandise_subtotal'],'durable authorized claim, no funds movement');
reject(fn()=>$claimRefund($merchantAuth,$dispatchRefundPolicy),'REFUND_REQUIRES_RECONCILIATION');
$claimEvent=$db->prepare("SELECT COUNT(*) FROM refund_request_events WHERE merchant_id=? AND refund_request_id=? AND event_key='dispatch-claim' AND from_state='approved' AND to_state='dispatch_pending'");
$claimEvent->execute([$merchant,$refundId]);check((int)$claimEvent->fetchColumn()===1,'one durable claim');
check($snapshot()===$beforeRefundDispatch,'refund claim leaves stock and order unchanged');
$dispatchState->execute([$merchant,$dispatchPay['intent_id']]);check($dispatchState->fetchColumn()==='verified_paid','no actual refund executed');
echo "R1-06E internal refund dispatch claim real MySQL: $n checks passed\n";

$n=0;
$outRefundNo='RFD'.substr($dispatchPublic,0,16);
// Refund channel identity must reuse the durable payment appid/mchid commitment.
$resolveRefundBinding=static fn(array $s):array=>[
    'appid'=>'wx-ci-test',
    'mchid'=>'1234567890',
    'out_refund_no'=>$outRefundNo,
    'transaction_id'=>$reference,
];
$resolvePaymentBinding=$resolveBinding;
$credPolicy=static fn(array $s):bool=>$s['action']==='refund_sign_credential'&&$s['merchant_id']==='995301'&&$s['mchid']==='1234567890'&&$s['serial']==='AB12'&&$s['refund_id']===$refundId;
$bindPolicy=static fn(array $s):bool=>$s['action']==='refund_commit_dispatch_binding'&&$s['merchant_id']==='995301'&&$s['actor_user_id']==='995302'&&$s['refund_id']===$refundId&&$s['provider_reference']===$reference;
$preparePolicy=static fn(array $s):bool=>$s['action']==='refund_prepare_wechat_request'&&$s['merchant_id']==='995301'&&$s['refund_id']===$refundId&&$s['provider_reference']===$reference;
$bindRefund=static fn(?callable $a,?callable $p,?callable $resolver=null,?callable $payResolver=null)=>\app\OrderRefundIntake::commitDispatchBinding($db,$merchant,995302,$dispatchPublic,$refundId,$a,$p,$resolver,$payResolver);
reject(fn()=>$bindRefund(null,$bindPolicy,$resolveRefundBinding,$resolvePaymentBinding),'REFUND_DISABLED');
reject(fn()=>$bindRefund($auth,$bindPolicy,$resolveRefundBinding,$resolvePaymentBinding),'FORBIDDEN');
reject(fn()=>$bindRefund($merchantAuth,$reviewPolicy,$resolveRefundBinding,$resolvePaymentBinding),'FORBIDDEN');
reject(fn()=>$bindRefund($merchantAuth,$bindPolicy,static fn(array $s):array=>['appid'=>'wx-ci-test','mchid'=>'1234567890','out_refund_no'=>$outRefundNo,'transaction_id'=>'999'],$resolvePaymentBinding),'INVALID_REFUND_BINDING');
reject(fn()=>$bindRefund($merchantAuth,$bindPolicy,static fn(array $s):array=>['appid'=>'wx_ci_app','mchid'=>'1900009191','out_refund_no'=>$outRefundNo,'transaction_id'=>$reference],$resolvePaymentBinding),'REFUND_PAYMENT_CHANNEL_MISMATCH');
$beforeRefundBind=$snapshot();
$bound=$bindRefund($merchantAuth,$bindPolicy,$resolveRefundBinding,$resolvePaymentBinding);
check($bound['binding_committed']&&!$bound['may_resend']&&preg_match('/^[a-f0-9]{64}$/D',$bound['binding_digest']),'durable refund binding commitment');
reject(fn()=>$bindRefund($merchantAuth,$bindPolicy,$resolveRefundBinding,$resolvePaymentBinding),'REFUND_REQUIRES_RECONCILIATION');
$bindEvent=$db->prepare("SELECT reason_code FROM refund_request_events WHERE merchant_id=? AND refund_request_id=? AND event_key='dispatch-binding-v1' AND event_kind='dispatch_binding'");
$bindEvent->execute([$merchant,$refundId]);
$storedDigest=$bindEvent->fetchColumn();
check(is_string($storedDigest)&&hash_equals($storedDigest,$bound['binding_digest']),'binding digest persisted once');
$claimRow=$db->prepare('SELECT refund_request_id FROM refund_out_refund_claims WHERE payment_channel=? AND out_refund_no=?');
$claimRow->execute(['wechat',$outRefundNo]);check((string)$claimRow->fetchColumn()===$refundId,'global out_refund_no claimed once');
$prepareRefund=static fn(?callable $a,?callable $p,?callable $resolver=null,?callable $payResolver=null,?callable $cred=null,string $nonce='RefundNonce1',string $serial='AB12',int $actor=995302)=>\app\OrderRefundIntake::prepareWechatRefundRequest($db,$merchant,$actor,$dispatchPublic,$refundId,1700000000,$nonce,$serial,$key,$a,$p,$resolver,$payResolver,$cred);
reject(fn()=>$prepareRefund(null,$preparePolicy,$resolveRefundBinding,$resolvePaymentBinding,$credPolicy),'REFUND_DISABLED');
reject(fn()=>$prepareRefund($auth,$preparePolicy,$resolveRefundBinding,$resolvePaymentBinding,$credPolicy),'FORBIDDEN');
reject(fn()=>$prepareRefund($merchantAuth,$bindPolicy,$resolveRefundBinding,$resolvePaymentBinding,$credPolicy),'FORBIDDEN');
reject(fn()=>$prepareRefund($merchantAuth,$preparePolicy,$resolveRefundBinding,$resolvePaymentBinding,static fn(array $s):bool=>false),'INVALID_SIGNING_CREDENTIAL');
$prepared=$prepareRefund($merchantAuth,$preparePolicy,$resolveRefundBinding,$resolvePaymentBinding,$credPolicy);
check($prepared['method']==='POST'&&$prepared['target']==='/v3/refund/domestic/refunds'&&!$prepared['funds_moved']&&!$prepared['may_resend']&&$prepared['offline_resign'],'offline refund request prepared');
$payload=json_decode($prepared['body'],true,512,JSON_THROW_ON_ERROR);
check($payload['transaction_id']===$reference&&$payload['out_refund_no']===$outRefundNo&&$payload['amount']['refund']===(int)str_replace('.','',$dispatchQuote['merchandise_subtotal']),'refund body matches verified payment');
check(str_starts_with($prepared['authorization'],'WECHATPAY2-SHA256-RSA2048 '),'authorization uses API v3 signer');
$preparedAgain=$prepareRefund($merchantAuth,$preparePolicy,$resolveRefundBinding,$resolvePaymentBinding,$credPolicy,'RefundNonce2');
check($preparedAgain['body']===$prepared['body']&&$preparedAgain['authorization']!==$prepared['authorization']&&!$preparedAgain['may_resend'],'offline resign allowed; HTTP resend still denied');
check($snapshot()===$beforeRefundBind,'binding and prepare leave stock and order unchanged');
$dispatchState->execute([$merchant,$dispatchPay['intent_id']]);check($dispatchState->fetchColumn()==='verified_paid','no channel refund executed');
echo "R1-06F refund channel binding and offline request signing real MySQL: $n checks passed\n";


$n=0;
$dispatchOidStmt=$db->prepare('SELECT id FROM orders WHERE merchant_id=? AND public_id=?');
$dispatchOidStmt->execute([$merchant,$dispatchPublic]);
$dispatchOid=(string)$dispatchOidStmt->fetchColumn();
check(!\app\OrderRefundIntake::claimGlobalOutRefundNo($db,['payment_channel'=>'wechat','out_refund_no'=>$outRefundNo,'merchant_id'=>(string)$merchant,'order_id'=>$dispatchOid,'refund_id'=>$refundId]),'global out_refund claim requires transaction');
$db->beginTransaction();
check(\app\OrderRefundIntake::claimGlobalOutRefundNo($db,['payment_channel'=>'wechat','out_refund_no'=>$outRefundNo,'merchant_id'=>(string)$merchant,'order_id'=>$dispatchOid,'refund_id'=>$refundId]),'same refund reclaims out_refund_no');
check(!\app\OrderRefundIntake::claimGlobalOutRefundNo($db,['payment_channel'=>'wechat','out_refund_no'=>$outRefundNo,'merchant_id'=>(string)$merchant,'order_id'=>$dispatchOid,'refund_id'=>'999999999']),'different refund denied globally');
$db->rollBack();
try {
    $db->prepare('INSERT INTO refund_out_refund_claims(payment_channel,out_refund_no,merchant_id,order_id,refund_request_id) VALUES(?,?,?,?,?)')->execute(['wechat',$outRefundNo,101,101,999999999]);
    check(false,'duplicate out_refund_no must fail');
} catch (PDOException $e) {check((string)$e->getCode()==='23000'&&(int)$e->errorInfo[1]===1062,'database unique key rejects duplicate out_refund_no');}
$db->exec("INSERT INTO users(id,public_id,status) VALUES(995304,'ci-refund-recovery',1)");
$db->exec("INSERT INTO merchant_members(merchant_id,user_id,role_id) SELECT 995301,995304,id FROM roles WHERE code='merchant-owner' AND scope='merchant'");
$recoveryAuth=static fn(PDO $d):string=>'995304';
$recoveryPreparePolicy=static fn(array $s):bool=>$s['action']==='refund_prepare_wechat_request'&&$s['merchant_id']==='995301'&&$s['actor_user_id']==='995304'&&$s['refund_id']===$refundId;
$recoveryCred=static fn(array $s):bool=>$s['action']==='refund_sign_credential'&&$s['merchant_id']==='995301'&&$s['serial']==='AB12'&&$s['refund_id']===$refundId;
$recovered=$prepareRefund($recoveryAuth,$recoveryPreparePolicy,$resolveRefundBinding,$resolvePaymentBinding,$recoveryCred,'RefundNonce3','AB12',995304);
check($recovered['body']===$prepared['body']&&$recovered['offline_resign']&&!$recovered['may_resend'],'authorized recovery actor may offline resign without rebinding');
$badLine=$db->prepare('UPDATE order_refund_items SET requested_quantity=requested_quantity+? WHERE merchant_id=? AND refund_request_id=?');
$badLine->execute([1,$merchant,$refundId]);
reject(fn()=>$prepareRefund($merchantAuth,$preparePolicy,$resolveRefundBinding,$resolvePaymentBinding,$credPolicy),'REFUND_ITEMS_MISMATCH');
$badLine->execute([-1,$merchant,$refundId]);
$amt=$db->prepare('UPDATE order_refund_requests SET requested_amount=? WHERE merchant_id=? AND id=?');
$amt->execute(['0.01',$merchant,$refundId]);
reject(fn()=>$prepareRefund($merchantAuth,$preparePolicy,$resolveRefundBinding,$resolvePaymentBinding,$credPolicy),'INVALID_STATE');
$amt->execute([$dispatchQuote['merchandise_subtotal'],$merchant,$refundId]);
echo "R1-06F-FIX global uniqueness payment-channel bind credential and recovery real MySQL: $n checks passed\n";


require dirname(__DIR__).'/src/app/WechatRefundCallbackMatcher.php';
$n=0;
$refundAmountMinor=(int)str_replace('.','',$dispatchQuote['merchandise_subtotal']);
$refundBinding=['appid'=>'wx-ci-test','mchid'=>'1234567890','out_refund_no'=>$outRefundNo,'transaction_id'=>$reference,'requested_amount'=>$dispatchQuote['merchandise_subtotal'],'currency_code'=>'CNY','payment_channel'=>'wechat','state'=>'dispatch_pending'];
$refundResource=['appid'=>$refundBinding['appid'],'mchid'=>$refundBinding['mchid'],'out_refund_no'=>$refundBinding['out_refund_no'],'transaction_id'=>$refundBinding['transaction_id'],'refund_id'=>'4200001234567890123456789','refund_status'=>'SUCCESS','amount'=>['total'=>$refundAmountMinor,'refund'=>$refundAmountMinor,'currency'=>'CNY']];
$refundAad='refund';
$makeRefundCallback=static function(array $resource,array $patch=[])use($aesKey,$refundAad):string{
    $nonce=bin2hex(random_bytes(6));
    $cipher=openssl_encrypt(json_encode($resource,JSON_THROW_ON_ERROR),'aes-256-gcm',$aesKey,OPENSSL_RAW_DATA,$nonce,$tag,$refundAad,16);
    if($cipher===false)throw new RuntimeException('Cannot encrypt refund fixture');
    return json_encode(array_replace(['id'=>'ci-refund-match','event_type'=>'REFUND.SUCCESS','resource_type'=>'encrypt-resource','resource'=>['algorithm'=>'AEAD_AES_256_GCM','original_type'=>'refund','nonce'=>$nonce,'associated_data'=>$refundAad,'ciphertext'=>base64_encode($cipher.$tag)]],$patch),JSON_THROW_ON_ERROR);
};
$matchRefund=static fn(string $raw,array $binding)=>\app\WechatRefundCallbackMatcher::match($callbackSerial,$callbackTime,$callbackNonce,$raw,$resign($raw),$trusted,1700000000,300,$aesKey,$binding);
$matchedRefund=$matchRefund($makeRefundCallback($refundResource),$refundBinding);
check($matchedRefund['event_id']==='ci-refund-match'&&$matchedRefund['provider_refund_id']===$refundResource['refund_id']&&$matchedRefund['amount_minor']===$refundAmountMinor,'matched refund evidence candidate');
foreach(['appid','mchid','out_refund_no','transaction_id'] as $field){
    reject(fn()=>$matchRefund($makeRefundCallback(array_replace($refundResource,[$field=>'wrong'])),$refundBinding),'REFUND_CALLBACK_IDENTITY_MISMATCH');
}
foreach([['total'=>$refundAmountMinor+1,'refund'=>$refundAmountMinor,'currency'=>'CNY'],['total'=>$refundAmountMinor,'refund'=>$refundAmountMinor,'currency'=>'USD']] as $amount){
    reject(fn()=>$matchRefund($makeRefundCallback(array_replace($refundResource,['amount'=>$amount])),$refundBinding),'REFUND_CALLBACK_AMOUNT_MISMATCH');
}
foreach([['refund_status'=>'PROCESSING'],['refund_id'=>''],['sub_mchid'=>'123']] as $patch){
    reject(fn()=>$matchRefund($makeRefundCallback(array_replace($refundResource,$patch)),$refundBinding),'UNSUPPORTED_REFUND_CALLBACK_EVENT');
}
reject(fn()=>$matchRefund($makeRefundCallback($refundResource,['event_type'=>'TRANSACTION.SUCCESS']),$refundBinding),'UNSUPPORTED_REFUND_CALLBACK_EVENT');
foreach([['state'=>'approved'],['requested_amount'=>'0.00'],['currency_code'=>'USD'],['payment_channel'=>'other']] as $patch){
    reject(fn()=>$matchRefund($makeRefundCallback($refundResource),array_replace($refundBinding,$patch)),'INVALID_REFUND_CALLBACK_BINDING');
}
$queryOk=(object)['status'=>'SUCCESS','refund_id'=>$refundResource['refund_id'],'appid'=>$refundBinding['appid'],'mchid'=>$refundBinding['mchid'],'out_refund_no'=>$outRefundNo,'transaction_id'=>$reference,'amount'=>(object)['total'=>$refundAmountMinor,'refund'=>$refundAmountMinor,'currency'=>'CNY']];
check(\app\WechatRefundCallbackMatcher::matchQuery($queryOk,$refundBinding)['provider_refund_id']===$refundResource['refund_id'],'offline refund query match');
$queryBad=clone $queryOk;$queryBad->status='PROCESSING';
reject(fn()=>\app\WechatRefundCallbackMatcher::matchQuery($queryBad,$refundBinding),'UNSUPPORTED_REFUND_QUERY');
$queryId=clone $queryOk;$queryId->out_refund_no='WRONG1';
reject(fn()=>\app\WechatRefundCallbackMatcher::matchQuery($queryId,$refundBinding),'REFUND_QUERY_IDENTITY_MISMATCH');
echo "R1-06G1 offline refund callback and query matching: $n checks passed\n";


$n=0;
$observeRefundPolicy=static fn(array $s):bool=>$s['action']==='refund_observe_wechat'&&$s['merchant_id']==='995301'&&$s['actor_user_id']==='995302'&&$s['refund_id']===$refundId&&$s['provider_reference']===$reference;
$queryRefundPolicy=static fn(array $s):bool=>$s['action']==='refund_inspect_wechat_query'&&$s['merchant_id']==='995301'&&$s['refund_id']===$refundId;
$boundRefundRaw=$makeRefundCallback($refundResource);
$observeRefund=static fn(string $raw,?callable $a=null,?callable $p=null,?callable $resolver=null,?callable $payResolver=null)=>\app\OrderRefundIntake::observeWechatRefund($db,$merchant,995302,$dispatchPublic,$refundId,$callbackSerial,$callbackTime,$callbackNonce,$raw,$resign($raw),$trusted,1700000000,300,$aesKey,func_num_args()>=2?$a:$merchantAuth,func_num_args()>=3?$p:$observeRefundPolicy,$resolver??$resolveRefundBinding,$payResolver??$resolvePaymentBinding);
reject(fn()=>$observeRefund($boundRefundRaw,null,$observeRefundPolicy,$resolveRefundBinding,$resolvePaymentBinding),'REFUND_DISABLED');
reject(fn()=>$observeRefund($boundRefundRaw,$auth,$observeRefundPolicy,$resolveRefundBinding,$resolvePaymentBinding),'FORBIDDEN');
reject(fn()=>$observeRefund($boundRefundRaw,$merchantAuth,static fn(array $s):bool=>false,$resolveRefundBinding,$resolvePaymentBinding),'FORBIDDEN');
reject(fn()=>$observeRefund($boundRefundRaw,$merchantAuth,$observeRefundPolicy,static fn(array $s):array=>['appid'=>'wrong','mchid'=>'1234567890','out_refund_no'=>$outRefundNo,'transaction_id'=>$reference],$resolvePaymentBinding),'REFUND_BINDING_MISMATCH');
reject(fn()=>$observeRefund($makeRefundCallback(array_replace($refundResource,['amount'=>['total'=>$refundAmountMinor+1,'refund'=>$refundAmountMinor+1,'currency'=>'CNY']]))),'REFUND_CALLBACK_AMOUNT_MISMATCH');
$beforeRefundObserve=$snapshot();
$observedRefund=$observeRefund($boundRefundRaw);
check($observedRefund['observation']==='refund_success_observed'&&$observedRefund['state']==='dispatch_pending'&&!$observedRefund['replayed']&&!$observedRefund['funds_moved'],'verified refund observation persisted without funds movement');
check($observeRefund($boundRefundRaw)['replayed']===true,'identical refund callback replay');
reject(fn()=>$observeRefund($makeRefundCallback($refundResource)),'REFUND_CALLBACK_EVENT_CONFLICT');
reject(fn()=>$observeRefund($makeRefundCallback($refundResource,['id'=>'ci-other-refund-event'])),'REFUND_REQUIRES_RECONCILIATION');
reject(fn()=>$prepareRefund($merchantAuth,$preparePolicy,$resolveRefundBinding,$resolvePaymentBinding,$credPolicy),'REFUND_REQUIRES_RECONCILIATION');
$obsRows=$db->prepare("SELECT COUNT(*) FROM refund_request_events WHERE merchant_id=? AND refund_request_id=? AND event_kind='wechat_refund_callback'");
$obsRows->execute([$merchant,$refundId]);check((int)$obsRows->fetchColumn()===2,'two durable refund observation commitments');
$refundState=$db->prepare('SELECT state FROM order_refund_requests WHERE merchant_id=? AND id=?');
$refundState->execute([$merchant,$refundId]);check($refundState->fetchColumn()==='dispatch_pending','observation does not mark refunded');
check($snapshot()===$beforeRefundObserve,'observation preserves stock order and audit');
$dispatchState->execute([$merchant,$dispatchPay['intent_id']]);check($dispatchState->fetchColumn()==='verified_paid','no payment reversal on observation');
$inspectQuery=static fn(object $body,?callable $a=null,?callable $p=null,?callable $resolver=null,?callable $payResolver=null)=>\app\OrderRefundIntake::inspectWechatRefundQuery($db,$merchant,995302,$dispatchPublic,$refundId,$body,func_num_args()>=2?$a:$merchantAuth,func_num_args()>=3?$p:$queryRefundPolicy,$resolver??$resolveRefundBinding,$payResolver??$resolvePaymentBinding);
reject(fn()=>$inspectQuery($queryOk,null,$queryRefundPolicy,$resolveRefundBinding,$resolvePaymentBinding),'REFUND_DISABLED');
reject(fn()=>$inspectQuery($queryOk,$auth,$queryRefundPolicy,$resolveRefundBinding,$resolvePaymentBinding),'FORBIDDEN');
$inspected=$inspectQuery($queryOk);
check($inspected['query']==='refund_success_observed'&&$inspected['evidence_consistent']&&!$inspected['funds_moved']&&$inspected['state']==='dispatch_pending','offline query verifies against binding without funds movement');
$queryMismatch=clone $queryOk;$queryMismatch->transaction_id='999';
reject(fn()=>$inspectQuery($queryMismatch),'REFUND_QUERY_IDENTITY_MISMATCH');
check($snapshot()===$beforeRefundObserve,'query inspect leaves stock and order unchanged');
echo "R1-06G refund callback observation and offline query inspect real MySQL: $n checks passed\n";


$n=0;
$recoveryRefundPolicy=static fn(array $s):bool=>$s['action']==='refund_recovery_status'&&$s['merchant_id']==='995301'&&$s['refund_id']===$refundId;
$recoverRefund=static fn(?callable $a,?callable $p)=>\app\OrderRefundIntake::recoveryStatus($db,$merchant,995302,$dispatchPublic,$refundId,$a,$p);
reject(fn()=>$recoverRefund(null,$recoveryRefundPolicy),'REFUND_DISABLED');
reject(fn()=>$recoverRefund($auth,$recoveryRefundPolicy),'FORBIDDEN');
reject(fn()=>$recoverRefund($merchantAuth,static fn(array $s):bool=>false),'FORBIDDEN');
$pending=$recoverRefund($merchantAuth,$recoveryRefundPolicy);
check($pending['recovery_status']==='verified_observation_pending_application'&&$pending['refund_state']==='dispatch_pending'&&!$pending['may_resend']&&!$pending['funds_moved'],'verified refund observation awaits application');
$alterRefundObs=$db->prepare("UPDATE refund_request_events SET reason_code=? WHERE merchant_id=? AND refund_request_id=? AND event_key LIKE 'wx_rf_id_%'");
$alterRefundObs->execute([str_repeat('0',64),$merchant,$refundId]);
check($recoverRefund($merchantAuth,$recoveryRefundPolicy)['recovery_status']==='manual_reconciliation','inconsistent refund evidence blocks automatic recovery');
$alterRefundObs->execute([hash('sha256',$boundRefundRaw),$merchant,$refundId]);
check($recoverRefund($merchantAuth,$recoveryRefundPolicy)['recovery_status']==='verified_observation_pending_application','restored refund evidence recovery');
check($snapshot()===$beforeRefundObserve,'refund recovery leaves stock and order unchanged');
echo "R1-06J refund recovery classification real MySQL: $n checks passed\n";


$n=0;
$providerRefundId=$refundResource['refund_id'];
$applyRefundPolicy=static fn(array $s):bool=>$s['action']==='refund_apply_observed'&&$s['merchant_id']==='995301'&&$s['actor_user_id']==='995302'&&$s['refund_id']===$refundId;
$claimRefundRef=static fn(PDO $d,array $s):bool=>$d->inTransaction()&&$s['provider_refund_id']===$providerRefundId&&$s['refund_id']===$refundId;
$applyRefund=static fn(?callable $a,?callable $p,?callable $claim,string $ref)=>\app\OrderRefundIntake::applyObservedWechatRefund($db,$merchant,995302,$dispatchPublic,$refundId,$ref,$a,$p,$claim);
reject(fn()=>$applyRefund(null,$applyRefundPolicy,$claimRefundRef,$providerRefundId),'REFUND_DISABLED');
reject(fn()=>$applyRefund($merchantAuth,$applyRefundPolicy,null,$providerRefundId),'REFUND_DISABLED');
reject(fn()=>$applyRefund($auth,$applyRefundPolicy,$claimRefundRef,$providerRefundId),'FORBIDDEN');
reject(fn()=>$applyRefund($merchantAuth,static fn(array $s):bool=>false,$claimRefundRef,$providerRefundId),'FORBIDDEN');
reject(fn()=>$applyRefund($merchantAuth,$applyRefundPolicy,static fn(PDO $d,array $s):bool=>false,$providerRefundId),'REFUND_REQUIRES_RECONCILIATION');
reject(fn()=>$applyRefund($merchantAuth,$applyRefundPolicy,$claimRefundRef,'999'),'REFUND_REQUIRES_RECONCILIATION');
$beforeRefundApply=$snapshot();
$appliedRefund=$applyRefund($merchantAuth,$applyRefundPolicy,$claimRefundRef,$providerRefundId);
check($appliedRefund['state']==='verified_refunded'&&!$appliedRefund['replayed']&&!$appliedRefund['funds_moved']&&!$appliedRefund['inventory_changed']&&!$appliedRefund['order_status_changed'],'observation applied to refund request only');
check($applyRefund($merchantAuth,$applyRefundPolicy,$claimRefundRef,$providerRefundId)['replayed']===true,'refund apply replay');
$applyEvent=$db->prepare("SELECT COUNT(*) FROM refund_request_events WHERE merchant_id=? AND refund_request_id=? AND event_key='apply-observed' AND to_state='verified_refunded'");
$applyEvent->execute([$merchant,$refundId]);check((int)$applyEvent->fetchColumn()===1,'one durable apply event');
$refundState->execute([$merchant,$refundId]);check($refundState->fetchColumn()==='verified_refunded','durable verified_refunded state');
check($snapshot()===$beforeRefundApply,'apply leaves stock and order unchanged');
$dispatchState->execute([$merchant,$dispatchPay['intent_id']]);check($dispatchState->fetchColumn()==='verified_paid','payment intent unchanged by refund apply');
$orderStatus=$db->prepare('SELECT status FROM orders WHERE merchant_id=? AND public_id=?');
$orderStatus->execute([$merchant,$dispatchPublic]);check($orderStatus->fetchColumn()==='received','order status unchanged by refund apply');
$appliedRecovery=$recoverRefund($merchantAuth,$recoveryRefundPolicy);
check($appliedRecovery['recovery_status']==='verified_refund_applied'&&$appliedRecovery['refund_state']==='verified_refunded'&&!$appliedRecovery['may_resend']&&!$appliedRecovery['funds_moved'],'applied refund evidence recovery without resend');
$providerClaim=$db->prepare('SELECT refund_request_id FROM refund_provider_refund_claims WHERE payment_channel=? AND provider_refund_id=?');
$providerClaim->execute(['wechat',$providerRefundId]);check((string)$providerClaim->fetchColumn()===$refundId,'global provider_refund_id claimed on apply');
echo "R1-06H apply observed WeChat refund real MySQL: $n checks passed\n";


$n=0;
check(!\app\OrderRefundIntake::claimGlobalProviderRefundId($db,['payment_channel'=>'wechat','provider_refund_id'=>$providerRefundId,'merchant_id'=>(string)$merchant,'order_id'=>$dispatchOid,'refund_id'=>$refundId]),'global provider refund claim requires transaction');
$db->beginTransaction();
check(\app\OrderRefundIntake::claimGlobalProviderRefundId($db,['payment_channel'=>'wechat','provider_refund_id'=>$providerRefundId,'merchant_id'=>(string)$merchant,'order_id'=>$dispatchOid,'refund_id'=>$refundId]),'same refund reclaims provider_refund_id');
check(!\app\OrderRefundIntake::claimGlobalProviderRefundId($db,['payment_channel'=>'wechat','provider_refund_id'=>$providerRefundId,'merchant_id'=>(string)$merchant,'order_id'=>$dispatchOid,'refund_id'=>'999999998']),'different refund denied for provider_refund_id');
$db->rollBack();
try {
    $db->prepare('INSERT INTO refund_provider_refund_claims(payment_channel,provider_refund_id,merchant_id,order_id,refund_request_id) VALUES(?,?,?,?,?)')->execute(['wechat',$providerRefundId,101,101,999999998]);
    check(false,'duplicate provider_refund_id must fail');
} catch (PDOException $e) {check((string)$e->getCode()==='23000'&&(int)$e->errorInfo[1]===1062,'database unique key rejects duplicate provider_refund_id');}
check($snapshot()===$beforeRefundApply,'provider refund uniqueness checks leave stock and order unchanged');
$dispatchState->execute([$merchant,$dispatchPay['intent_id']]);check($dispatchState->fetchColumn()==='verified_paid','payment intent unchanged by provider refund uniqueness');
echo "R1-06K global provider refund id uniqueness real MySQL: $n checks passed\n";
