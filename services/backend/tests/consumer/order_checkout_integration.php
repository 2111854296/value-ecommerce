<?php
declare(strict_types=1);
use app\ConsumerOrderCheckout as Checkout;
foreach(['ConsumerCatalogRead','OrderDraftService','OrderStockService','ConsumerOrderCheckout','ConsumerCheckoutSession'] as $class)require dirname(__DIR__,2).'/src/app/'.$class.'.php';
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='consumer_api_ci'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted')exit(1);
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
$policy=static fn(array $scope):bool=>$scope['buyer_id']==='995301'&&$scope['merchant_id']==='995301'&&in_array($scope['action'],['quote','create','reserve','cancel','snapshot'],true);
$items=[['sku_id'=>995301,'quantity'=>2]];
$create=fn(string $key,?callable $a=null,?callable $p=null)=>Checkout::create($db,$merchant,$buyer,$store,$key,$items,$a,$p);
$snapshot=static fn()=>[(int)$db->query('SELECT COUNT(*) FROM orders WHERE merchant_id=995301')->fetchColumn(),(int)$db->query('SELECT COUNT(*) FROM order_items WHERE merchant_id=995301')->fetchColumn(),(int)$db->query('SELECT COUNT(*) FROM order_status_events WHERE merchant_id=995301')->fetchColumn(),$db->query('SELECT quantity,reserved_quantity FROM inventory WHERE merchant_id=995301 ORDER BY store_id')->fetchAll()];
$before=$snapshot();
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
check($move('reserve','ci-reserve',$auth,$policy)['status']==='reserved','eligible reservation');
check((int)$db->query('SELECT reserved_quantity FROM inventory WHERE merchant_id=995301 AND store_id=995301')->fetchColumn()===4,'reservation exactly once');
check($move('reserve','ci-reserve',$auth,$policy)['replayed'],'reservation replay');
$db->exec('UPDATE product_skus SET price=14.00 WHERE id=995301');
check($move('reserve','ci-reserve',$auth,$policy)['replayed'],'committed reservation replay not repriced');
reject(fn()=>Checkout::transition($db,$merchant,995302,$public,'cancel','ci-foreign',null,$wrong,static fn(array $scope):bool=>true),'FORBIDDEN');
$db->exec('UPDATE products SET status=0 WHERE id=995301');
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
echo "R1-03A/B/C internal V2 checkout real MySQL: $n checks passed (authorization, sessions, quote, snapshot integrity, reservation, draft cancellation, release and replay)\n";

// C-05: isolated synthetic payment intent lifecycle, no provider dispatch.
require dirname(__DIR__,2).'/src/app/OrderPaymentIntentService.php';
$db->exec("UPDATE user_addresses SET archived_at=NULL WHERE id=995301 AND user_id=995301");
$paymentPolicy=static fn(array $scope):bool=>$scope['merchant_id']==='995301'&&$scope['buyer_id']==='995301'&&in_array($scope['action'],['quote','create','reserve','cancel','payment_intent_create','payment_intent_close_unsent'],true);
$q=Checkout::quote($db,$merchant,$buyer,$store,$items,$auth,$paymentPolicy,995301);
$o=Checkout::createConfirmed($db,$merchant,$buyer,$store,'ci-payment-draft',$items,$q['quote_fingerprint'],$auth,$paymentPolicy,995301);
$publicPay=$o['public_id'];
$intent=fn(?callable $a=null,?callable $p=null,string $key='ci-payment-intent')=>\app\OrderPaymentIntentService::create($db,$merchant,$buyer,$publicPay,$key,'ci_test','CNY',$a,$p);
reject(fn()=>$intent(),'PAYMENT_DISABLED');
reject(fn()=>$intent($wrong,$paymentPolicy),'FORBIDDEN');
reject(fn()=>$intent($auth,$paymentPolicy),'INVALID_STATE');
Checkout::transition($db,$merchant,$buyer,$publicPay,'reserve','ci-payment-reserve',time()+3600,$auth,$paymentPolicy);
$pay=$intent($auth,$paymentPolicy);
check($pay['state']==='draft'&&$pay['requested_amount']===$q['merchandise_subtotal']&&!$pay['replayed'],'synthetic internal intent amount');
check($intent($auth,$paymentPolicy)['replayed'],'intent replay');
reject(fn()=>$intent($auth,$paymentPolicy,'ci-payment-other'),'PAYMENT_INTENT_EXISTS');
$close=fn(?callable $a=null,?callable $p=null)=>\app\OrderPaymentIntentService::closeUnsent($db,$merchant,$buyer,$publicPay,(string)$pay['intent_id'],$a,$p);
$cancelPay=static fn(string $id,string $key)=>Checkout::transition($db,$merchant,$buyer,$id,'cancel',$key,null,$auth,$paymentPolicy);
$beforeCancelPay=$snapshot();
reject(fn()=>$cancelPay($publicPay,'ci-cancel-open-intent'),'PAYMENT_REQUIRES_RECONCILIATION');
check(!$db->inTransaction() && $snapshot()===$beforeCancelPay,'open intent blocks stock release');
reject(fn()=>$close($wrong,$paymentPolicy),'FORBIDDEN');
check($close($auth,$paymentPolicy)['state']==='internal_closed','close unsent intent');
check($close($auth,$paymentPolicy)['replayed'],'close replay');
reject(fn()=>$intent($auth,$paymentPolicy),'IDEMPOTENCY_CONFLICT');
echo "C-05 internal payment intent synthetic lifecycle: 10 checks passed; no provider call\n";

// A dispatch claim is internal only: no provider calls, no success assertion.
$dispatchPolicy=static fn(array $scope):bool=>$scope['merchant_id']==='995301'&&$scope['buyer_id']==='995301'&&in_array($scope['action'],['quote','create','reserve','payment_intent_create','payment_intent_claim_dispatch','payment_intent_close_unsent'],true);
$q2=Checkout::quote($db,$merchant,$buyer,$store,[['sku_id'=>995301,'quantity'=>1]],$auth,$dispatchPolicy,995301);
$o2=Checkout::createConfirmed($db,$merchant,$buyer,$store,'ci-dispatch-draft',[['sku_id'=>995301,'quantity'=>1]],$q2['quote_fingerprint'],$auth,$dispatchPolicy,995301);
Checkout::transition($db,$merchant,$buyer,$o2['public_id'],'reserve','ci-dispatch-reserve',time()+3600,$auth,$dispatchPolicy);
$p2=\app\OrderPaymentIntentService::create($db,$merchant,$buyer,$o2['public_id'],'ci-dispatch-intent','ci_test','CNY',$auth,$dispatchPolicy);
$claim=fn(?callable $a=null,?callable $p=null)=>\app\OrderPaymentIntentService::claimDispatch($db,$merchant,$buyer,$o2['public_id'],(string)$p2['intent_id'],$a,$p);
reject(fn()=>$claim(),'PAYMENT_DISABLED');
reject(fn()=>$claim($wrong,$dispatchPolicy),'FORBIDDEN');
reject(fn()=>$claim($auth,static fn(array $scope):bool=>false),'FORBIDDEN');
check($claim($auth,$dispatchPolicy)['state']==='dispatch_pending','persist uncertainty before dispatch');
reject(fn()=>$claim($auth,$dispatchPolicy),'PAYMENT_REQUIRES_RECONCILIATION');
reject(fn()=>\app\OrderPaymentIntentService::closeUnsent($db,$merchant,$buyer,$o2['public_id'],(string)$p2['intent_id'],$auth,$dispatchPolicy),'INVALID_STATE');
$verify=$db->prepare('SELECT state,provider_reference,verified_at FROM order_payment_intents WHERE id=?');$verify->execute([$p2['intent_id']]);$row=$verify->fetch(PDO::FETCH_ASSOC);
check($row['state']==='dispatch_pending'&&$row['provider_reference']===null&&$row['verified_at']===null,'claim is not payment success');
echo "C-05 internal dispatch safety: 7 checks passed; no provider call\n";


// C-05 synthetic WeChat binding. No transport, real account, or paid transition.
$beforeBindingChecks=$n;
$bindingPolicy=static fn(array $scope):bool=>$scope['merchant_id']==='995301'&&$scope['buyer_id']==='995301'&&in_array($scope['action'],['quote','create','reserve','payment_intent_create','payment_intent_claim_dispatch','payment_intent_bind_wechat'],true);
$makeWechat=static function(string $key)use($db,$merchant,$buyer,$store,$auth,$bindingPolicy):array{
    $items=[['sku_id'=>995301,'quantity'=>1]];
    $q=Checkout::quote($db,$merchant,$buyer,$store,$items,$auth,$bindingPolicy,995301);
    $o=Checkout::createConfirmed($db,$merchant,$buyer,$store,$key.'-draft',$items,$q['quote_fingerprint'],$auth,$bindingPolicy,995301);
    Checkout::transition($db,$merchant,$buyer,$o['public_id'],'reserve',$key.'-reserve',time()+3600,$auth,$bindingPolicy);
    return \app\OrderPaymentIntentService::create($db,$merchant,$buyer,$o['public_id'],$key.'-intent','wechat','CNY',$auth,$bindingPolicy);
};
$wx=$makeWechat('ci-wx-bind');
$binding=['appid'=>'ci_app','mchid'=>'123456','out_trade_no'=>'CI_bind_001'];
$claimWx=fn(?array $b=null,?callable $policy=null)=>\app\OrderPaymentIntentService::claimDispatch($db,$merchant,$buyer,$wx['order_public_id'],$wx['intent_id'],$auth,$policy??$bindingPolicy,$b);
reject(fn()=>$claimWx(),'INVALID_DISPATCH_BINDING');
reject(fn()=>$claimWx(array_replace($binding,['mchid'=>'bad'])),'INVALID_DISPATCH_BINDING');
reject(fn()=>$claimWx($binding,static fn(array $scope):bool=>$scope['action']==='payment_intent_claim_dispatch'),'FORBIDDEN');
$lookup=$db->prepare('SELECT appid,mchid,out_trade_no,requested_amount,currency_code FROM payment_dispatch_bindings WHERE payment_intent_id=?');
$lookup->execute([$wx['intent_id']]);check($lookup->fetch()===false,'denied binding leaves no rows');
$stockFilter='merchant_id=995301 AND store_id=995301 AND sku_id=995301';
$held=(int)$db->query("SELECT reserved_quantity FROM inventory WHERE $stockFilter")->fetchColumn();
$db->exec("UPDATE inventory SET reserved_quantity=0 WHERE $stockFilter");
try {
    reject(fn()=>$claimWx($binding),'INVENTORY_REQUIRES_RECONCILIATION');
    $lookup->execute([$wx['intent_id']]);
    check(!$db->inTransaction() && $lookup->fetch()===false,'shortage cannot claim or bind');
} finally {
    $db->exec("UPDATE inventory SET reserved_quantity=$held WHERE $stockFilter");
}
// Inject an expired deadline between intake and the guarded write. The whole transaction must roll back.
$deadlineStart=$n;
$expireDuringBind=static function(array $scope)use($db,$wx,$bindingPolicy):bool {
    if ($scope['action']==='payment_intent_bind_wechat') {
        $stmt=$db->prepare('UPDATE orders SET reservation_expires_at=UTC_TIMESTAMP() WHERE merchant_id=995301 AND public_id=?');
        $stmt->execute([$wx['order_public_id']]);
    }
    return $bindingPolicy($scope);
};
reject(fn()=>$claimWx($binding,$expireDuringBind),'INVALID_STATE');
$lookup->execute([$wx['intent_id']]);
check(!$db->inTransaction() && $lookup->fetch()===false,'expired claim rolls back tentative binding');
$verify->execute([$wx['intent_id']]);
check($verify->fetch()['state']==='draft','expired claim leaves intent unclaimed');
echo 'C-05 dispatch deadline: '.($n-$deadlineStart)." checks passed\n";
check($claimWx($binding)['state']==='dispatch_pending','wechat binding and claim committed');
$lookup->execute([$wx['intent_id']]);$bound=$lookup->fetch();
check($bound['appid']==='ci_app'&&$bound['mchid']==='123456'&&$bound['out_trade_no']==='CI_bind_001'&&$bound['requested_amount']===$wx['requested_amount']&&$bound['currency_code']==='CNY','exact persisted identity and amount');
reject(fn()=>$claimWx($binding),'PAYMENT_REQUIRES_RECONCILIATION');
$verify->execute([$wx['intent_id']]);$row=$verify->fetch();
check($row['state']==='dispatch_pending'&&$row['provider_reference']===null&&$row['verified_at']===null,'binding is not payment success');
echo 'C-05 atomic WeChat dispatch binding: '.($n-$beforeBindingChecks)." checks passed; no provider call\n";


// C-05 authenticated evidence, exact replay and conflicting callbacks; no payment transition.
foreach(['WechatPaymentCallbackVerifier','WechatPaymentCallbackDecoder','WechatPaymentCallbackMatcher','WechatPaymentEvidenceService'] as $class)require dirname(__DIR__,2).'/src/app/'.$class.'.php';
$startEvidence=$n;
$privateKey=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
$publicKey=openssl_pkey_get_public(openssl_pkey_get_details($privateKey)['key']);
$secret=random_bytes(32);$now=time();$nonce='SyntheticNonce';
$amountParts=explode('.',$wx['requested_amount']);$minor=(int)$amountParts[0]*100+(int)$amountParts[1];
$makeCallback=static function(string $event,string $transaction,int $total)use($privateKey,$secret,$now,$nonce):array{
    $payload=['appid'=>'ci_app','mchid'=>'123456','out_trade_no'=>'CI_bind_001','trade_state'=>'SUCCESS','transaction_id'=>$transaction,'amount'=>['total'=>$total,'currency'=>'CNY']];
    $iv=bin2hex(random_bytes(6));$aad='transaction';
    $encrypted=openssl_encrypt(json_encode($payload,JSON_THROW_ON_ERROR),'aes-256-gcm',$secret,OPENSSL_RAW_DATA,$iv,$tag,$aad);
    $body=json_encode(['id'=>$event,'event_type'=>'TRANSACTION.SUCCESS','resource_type'=>'encrypt-resource','resource'=>['original_type'=>'transaction','algorithm'=>'AEAD_AES_256_GCM','nonce'=>$iv,'associated_data'=>$aad,'ciphertext'=>base64_encode($encrypted.$tag)]],JSON_THROW_ON_ERROR);
    openssl_sign($now."\n".$nonce."\n".$body."\n",$sig,$privateKey,OPENSSL_ALGO_SHA256);
    return [$body,base64_encode($sig)];
};
$callback=$makeCallback('ci_event_001','123456789',$minor);
$grant=static fn(array $s):bool=>$s['action']==='payment_callback_evidence'&&$s['merchant_id']==='995301'&&$s['mchid']==='123456'&&$s['appid']==='ci_app';
$record=static fn(array $msg,?callable $policy=null,string $merchantCode='123456')=>\app\WechatPaymentEvidenceService::record($db,'ABC123',(string)$now,$nonce,$msg[0],$msg[1],['ABC123'=>$publicKey],$now,300,$secret,$merchantCode,'ci_app',$policy);
reject(fn()=>$record($callback),'PAYMENT_DISABLED');
reject(fn()=>$record($callback,static fn(array $scope):bool=>false),'FORBIDDEN');
reject(fn()=>$record([$callback[0].' ',$callback[1]],$grant),'INVALID_CALLBACK_SIGNATURE');
reject(fn()=>$record($callback,$grant,'654321'),'CALLBACK_IDENTITY_MISMATCH');
reject(fn()=>$record($makeCallback('ci_wrong_amount','123456789',$minor+1),$grant),'CALLBACK_AMOUNT_MISMATCH');
$evidenceCount=$db->prepare('SELECT COUNT(*) FROM wechat_callback_evidence WHERE payment_intent_id=?');
$evidenceCount->execute([$wx['intent_id']]);check((int)$evidenceCount->fetchColumn()===0,'denied callback has no evidence write');
reject(fn()=>\app\OrderPaymentIntentService::inspectWechatConfirmation(
    $db,$merchant,$buyer,$wx['order_public_id'],$wx['intent_id'],static fn()=>true),'CALLBACK_REQUIRES_RECONCILIATION');
$startEvidence++;
$first=$record($callback,$grant);check($first['evidence_recorded']&&!$first['replayed']&&$first['payment_state']==='not_confirmed','authenticated evidence stored only');
check($record($callback,$grant)['replayed'],'exact callback replay');
reject(fn()=>$record($makeCallback('ci_event_002','123456789',$minor),$grant),'CALLBACK_REQUIRES_RECONCILIATION');
reject(fn()=>$record($makeCallback('ci_event_001','987654321',$minor),$grant),'CALLBACK_REQUIRES_RECONCILIATION');
$evidenceCount->execute([$wx['intent_id']]);check((int)$evidenceCount->fetchColumn()===1,'one evidence row');
$verify->execute([$wx['intent_id']]);$row=$verify->fetch();check($row['state']==='dispatch_pending'&&$row['provider_reference']===null&&$row['verified_at']===null,'evidence never confirms payment');
echo 'C-05 authenticated callback evidence and replay: '.($n-$startEvidence)." checks passed; no payment transition\n";


// Independent connections race for the same authenticated callback on a fresh binding.
$raceStart=$n;
$race=$makeWechat('ci-wx-race');
$raceBinding=array_replace($binding,['out_trade_no'=>'CI_bind_race']);
\app\OrderPaymentIntentService::claimDispatch($db,$merchant,$buyer,$race['order_public_id'],$race['intent_id'],$auth,$bindingPolicy,$raceBinding);
$racePayload=['appid'=>'ci_app','mchid'=>'123456','out_trade_no'=>'CI_bind_race','trade_state'=>'SUCCESS','transaction_id'=>'123456790','amount'=>['total'=>$minor,'currency'=>'CNY']];
$iv=bin2hex(random_bytes(6));$aad='transaction';
$encrypted=openssl_encrypt(json_encode($racePayload,JSON_THROW_ON_ERROR),'aes-256-gcm',$secret,OPENSSL_RAW_DATA,$iv,$tag,$aad);
$raceBody=json_encode(['id'=>'ci_event_race','event_type'=>'TRANSACTION.SUCCESS','resource_type'=>'encrypt-resource','resource'=>['original_type'=>'transaction','algorithm'=>'AEAD_AES_256_GCM','nonce'=>$iv,'associated_data'=>$aad,'ciphertext'=>base64_encode($encrypted.$tag)]],JSON_THROW_ON_ERROR);
openssl_sign($now."\n".$nonce."\n".$raceBody."\n",$raceSig,$privateKey,OPENSSL_ALGO_SHA256);
$fixture=json_encode(['body'=>$raceBody,'signature'=>base64_encode($raceSig),'secret'=>base64_encode($secret),'public_key'=>openssl_pkey_get_details($privateKey)['key'],'now'=>$now,'nonce'=>$nonce],JSON_THROW_ON_ERROR);
$workers=[];
try{
    for($i=0;$i<2;$i++){
        $proc=proc_open([PHP_BINARY,__DIR__.'/wechat_callback_worker.php'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
        if(!is_resource($proc))throw new RuntimeException('worker startup failed');
        $workers[]=['proc'=>$proc,'pipes'=>$pipes];
        fwrite($pipes[0],$fixture."\n");fflush($pipes[0]);
    }
    // Both workers connect before either is released.
    foreach($workers as $w){stream_set_timeout($w['pipes'][1],15);check(trim((string)fgets($w['pipes'][1]))==='READY','callback worker ready');}
    foreach($workers as $w){fwrite($w['pipes'][0],"GO\n");fclose($w['pipes'][0]);}
    $results=[];
    foreach($workers as &$w){
        $line=fgets($w['pipes'][1]);$results[]=json_decode((string)$line,true,512,JSON_THROW_ON_ERROR);
        fclose($w['pipes'][1]);fclose($w['pipes'][2]);
        $exit=proc_close($w['proc']);$w['proc']=null;check($exit===0,'worker completed');
    }
    unset($w);
    $replays=array_column($results,'replayed');sort($replays);
    check($replays===[false,true],'exactly one writer and one replay');
    $evidenceCount->execute([$race['intent_id']]);check((int)$evidenceCount->fetchColumn()===1,'one concurrent evidence row');
    $verify->execute([$race['intent_id']]);$row=$verify->fetch();
    check($row['state']==='dispatch_pending'&&$row['provider_reference']===null&&$row['verified_at']===null,'concurrent callback leaves payment unconfirmed');
}finally{
    foreach($workers as $w){if(is_resource($w['proc'])){proc_terminate($w['proc']);foreach($w['pipes'] as $pipe)if(is_resource($pipe))fclose($pipe);proc_close($w['proc']);}}
}
echo 'C-05 concurrent authenticated callbacks: '.($n-$raceStart)." checks passed; independent connections\n";

// C-05: consistency under locks does not authorize settlement.
$inspectionStart=$n;
$inspect=static fn(?callable $policy=null)=>\app\OrderPaymentIntentService::inspectWechatConfirmation(
    $db,$merchant,$buyer,$wx['order_public_id'],$wx['intent_id'],$policy);
$inspectionPolicy=static fn(array $s):bool=>$s['merchant_id']==='995301' && $s['buyer_id']==='995301'
    && $s['intent_id']===$wx['intent_id'] && $s['order_public_id']===$wx['order_public_id']
    && ($s['action']==='payment_confirmation_inspect' ||
        ($s['action']==='payment_confirmation_check_binding' && $s['mchid']==='123456'
        && $s['appid']==='ci_app' && $s['requested_amount']===$wx['requested_amount'] && $s['currency_code']==='CNY'));
$beforeInspection=$snapshot();
reject(fn()=>$inspect(),'PAYMENT_DISABLED');
reject(fn()=>$inspect(static fn(array $s)=>false),'FORBIDDEN');
reject(fn()=>$inspect(static fn(array $s)=>$s['action']==='payment_confirmation_inspect'),'FORBIDDEN');
check(!$db->inTransaction(),'binding rejection releases locks');
reject(fn()=>\app\OrderPaymentIntentService::inspectWechatConfirmation(
    $db,$merchant,$buyer+1,$wx['order_public_id'],$wx['intent_id'],static fn()=>true),'INVALID_STATE');
reject(fn()=>\app\OrderPaymentIntentService::inspectWechatConfirmation(
    $db,$merchant,$buyer,$wx['order_public_id'],$race['intent_id'],static fn()=>true),'INVALID_STATE');
$lineUpdate->execute(['0.01',$wx['order_public_id']]);
try {
    reject(fn()=>$inspect($inspectionPolicy),'ORDER_AMOUNT_MISMATCH');
} finally {
    $lineUpdate->execute([$wx['requested_amount'],$wx['order_public_id']]);
}
$result=$inspect($inspectionPolicy);
check($result['evidence_consistent'] && $result['payment_state']==='not_confirmed','consistent evidence only');
check($inspect($inspectionPolicy)===$result,'repeatable inspection');
check($beforeInspection===$snapshot(),'no stock or order event changes');
$verify->execute([$wx['intent_id']]);
$row=$verify->fetch();
check($row['state']==='dispatch_pending' && $row['provider_reference']===null && $row['verified_at']===null,'no settlement');
echo 'C-05 confirmation inspection: '.($n-$inspectionStart)." checks passed\n";

$coverageStart=$n;
$stockKey='merchant_id=995301 AND store_id=995301 AND sku_id=995301';
$originalReserved=(int)$db->query("SELECT reserved_quantity FROM inventory WHERE $stockKey")->fetchColumn();
$activeUnits=(int)$db->query("SELECT SUM(quantity) FROM order_stock_reservations WHERE $stockKey AND released_at IS NULL")->fetchColumn();
check($activeUnits>=2 && $originalReserved>=$activeUnits,'multiple active orders share one inventory row');
$setReserved=$db->prepare("UPDATE inventory SET reserved_quantity=? WHERE $stockKey");
try {
    foreach ([0,1] as $shortfall) {
        $setReserved->execute([$shortfall]);
        $shortSnapshot=$snapshot();
        reject(fn()=>$inspect($inspectionPolicy),'INVENTORY_REQUIRES_RECONCILIATION');
        check(!$db->inTransaction() && $snapshot()===$shortSnapshot,'shortage releases locks without stock correction');
    }
    $setReserved->execute([$activeUnits]);
    check($inspect($inspectionPolicy)===$result,'exact coverage excludes released reservations');
} finally {
    $setReserved->execute([$originalReserved]);
}
check($snapshot()===$beforeInspection && $inspect($inspectionPolicy)===$result,'other stock holds remain intact');
$verify->execute([$wx['intent_id']]);
$row=$verify->fetch();
check($row['state']==='dispatch_pending' && $row['verified_at']===null,'stock check never settles payment');
echo 'C-05 inventory coverage: '.($n-$coverageStart)." checks passed\n";

$cancelStart=$n;
$beforeBlocked=$snapshot();
reject(fn()=>$cancelPay($o2['public_id'],'ci-cancel-pending'),'PAYMENT_REQUIRES_RECONCILIATION');
reject(fn()=>$cancelPay($wx['order_public_id'],'ci-cancel-evidence'),'PAYMENT_REQUIRES_RECONCILIATION');
reject(fn()=>Checkout::transition($db,$merchant,$buyer,$wx['order_public_id'],'cancel','ci-cancel-wrong',null,$wrong,$paymentPolicy),'FORBIDDEN');
check(!$db->inTransaction() && $snapshot()===$beforeBlocked,'payment holds survive cancellation attempts');
check($inspect($inspectionPolicy)===$result,'evidence and reservation still consistent');
$cancelClosed=$cancelPay($publicPay,'ci-cancel-closed');
check($cancelClosed['status']==='cancelled' && !$cancelClosed['replayed'],'unsent closed intent permits cancellation');
$afterClosed=$snapshot();
check($afterClosed[2]===$beforeBlocked[2]+1 && $afterClosed[3]!==$beforeBlocked[3],'one release and one audit event');
check($cancelPay($publicPay,'ci-cancel-closed')['replayed'] && $snapshot()===$afterClosed,'closed intent release exactly once');
echo 'C-05 payment cancellation interlock: '.($n-$cancelStart)." checks passed; plus 4 pre-dispatch checks\n";

$cancelRaceStart=$n;
$competing=$makeWechat('ci-cancel-race');
$raceBefore=$snapshot();
$trade=array_replace($binding,['out_trade_no'=>'CI_cancel_race']);
$proc=proc_open([PHP_BINARY,__DIR__.'/cancel_dispatch_worker.php'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
if (!is_resource($proc)) throw new RuntimeException('cancel worker startup failed');
try {
    stream_set_timeout($pipes[1],15);
    fwrite($pipes[0],json_encode(['public'=>$competing['order_public_id']],JSON_THROW_ON_ERROR)."\n");
    fflush($pipes[0]);
    check(trim((string)fgets($pipes[1]))==='READY','cancel worker connected');
    // Release the second connection while the dispatch transaction holds the order lock.
    $racePolicy=static function(array $scope)use($pipes,$bindingPolicy):bool {
        if ($scope['action']==='payment_intent_bind_wechat') {
            fwrite($pipes[0],"GO\n");
            fflush($pipes[0]);
        }
        return $bindingPolicy($scope);
    };
    $dispatch=\app\OrderPaymentIntentService::claimDispatch($db,$merchant,$buyer,$competing['order_public_id'],
        $competing['intent_id'],$auth,$racePolicy,$trade);
    check($dispatch['state']==='dispatch_pending','dispatch claimed once');
    check(trim((string)fgets($pipes[1]))==='BLOCKED','competing cancellation rejected');
    foreach ($pipes as $pipe) fclose($pipe);
    $exit=proc_close($proc);
    check($exit===0,'cancel worker completed');
} finally {
    if (is_resource($proc)) {
        proc_terminate($proc);
        foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
        proc_close($proc);
    }
}
$lookup->execute([$competing['intent_id']]);
check($lookup->fetch()['out_trade_no']==='CI_cancel_race' && $lookup->fetch()===false,'one durable binding');
$verify->execute([$competing['intent_id']]);
check($verify->fetch()['state']==='dispatch_pending' && $snapshot()===$raceBefore,'competing cancel preserves stock and events');
$state=$db->prepare('SELECT status FROM orders WHERE merchant_id=995301 AND public_id=?');
$state->execute([$competing['order_public_id']]);
check($state->fetchColumn()==='reserved','order remains reserved');
echo 'C-05 concurrent dispatch and cancellation: '.($n-$cancelRaceStart)." checks passed\n";


// Public review visibility uses the same catalog eligibility and merchant scope.
$db->beginTransaction();
try {
    $source=$db->prepare('SELECT o.id AS order_id,o.buyer_id,i.id AS item_id,i.sku_id,s.product_id
        FROM orders o JOIN order_items i ON i.merchant_id=o.merchant_id AND i.order_id=o.id
        JOIN product_skus s ON s.merchant_id=i.merchant_id AND s.id=i.sku_id
        WHERE o.merchant_id=? AND o.public_id=? ORDER BY i.id LIMIT 1');
    $source->execute([$merchant,$wx['order_public_id']]);
    $item=$source->fetch(PDO::FETCH_ASSOC);
    check((bool)$item,'review fixture order item exists');
    $insert=$db->prepare("INSERT INTO product_reviews(merchant_id,order_id,order_item_id,buyer_id,product_id,sku_id,product_rating,service_rating,review_text,anonymous_flag,moderation_status,published_at)
        VALUES(?,?,?,?,?,?,5,4,'CI review',1,'pending',NULL)");
    $insert->execute([$merchant,$item['order_id'],$item['item_id'],$item['buyer_id'],$item['product_id'],$item['sku_id']]);
    $reviewId=$db->lastInsertId();
    $query=['id'=>(string)$item['product_id'],'page'=>'1','page_size'=>'100'];
    $pending=\app\ConsumerCatalogRead::reviews($db,$query);
    $update=$db->prepare("UPDATE product_reviews SET moderation_status='approved',published_at=UTC_TIMESTAMP() WHERE merchant_id=? AND id=?");
    $update->execute([$merchant,$reviewId]);
    $published=\app\ConsumerCatalogRead::reviews($db,$query);
    check($published['total']===$pending['total']+1,'approved published review appears');
    $row=array_values(array_filter($published['items'],static fn(array $r):bool=>(string)$r['id']===(string)$reviewId))[0]??null;
    check($row!==null && !isset($row['buyer_id']) && !isset($row['merchant_id']) && !isset($row['anonymous_flag']),'public review omits identity');
    $db->prepare('UPDATE product_reviews SET published_at=UTC_TIMESTAMP()+INTERVAL 1 DAY WHERE merchant_id=? AND id=?')->execute([$merchant,$reviewId]);
    check(\app\ConsumerCatalogRead::reviews($db,$query)['total']===$pending['total'],'future review hidden');
    $db->prepare('UPDATE product_reviews SET published_at=UTC_TIMESTAMP(),archived_at=UTC_TIMESTAMP() WHERE merchant_id=? AND id=?')->execute([$merchant,$reviewId]);
    check(\app\ConsumerCatalogRead::reviews($db,$query)['total']===$pending['total'],'archived review hidden');
    echo "C-02 public review visibility: 5 checks passed\n";
} finally {
    if ($db->inTransaction()) $db->rollBack();
}


require_once dirname(__DIR__,2).'/src/app/ConsumerTaskRead.php';
require_once dirname(__DIR__,2).'/src/app/EngagementDraftService.php';
$taskA=\app\EngagementDraftService::task($db,995301,'ci-task-read-a','checkin','CI published task');
$taskB=\app\EngagementDraftService::task($db,995301,'ci-task-read-b','browse','CI draft task');
$subA=\app\EngagementDraftService::submission($db,995301,995301,(int)$taskA['id'],'ci-sub-a',str_repeat('a',64));
$subB=\app\EngagementDraftService::submission($db,995301,995302,(int)$taskA['id'],'ci-sub-b',str_repeat('b',64));
\app\EngagementDraftService::submission($db,995301,995301,(int)$taskB['id'],'ci-sub-draft',str_repeat('c',64));
$db->beginTransaction();
try {
    $db->prepare("UPDATE task_definitions SET state='published' WHERE id=?")->execute([$taskA['id']]);
    $list=\app\ConsumerTaskRead::read($db,'995301','list',[]);
    check(in_array($taskA['id'],array_column($list['items'],'id'),true),'published task visible');
    reject(fn()=>\app\ConsumerTaskRead::read($db,'995301','detail',['id'=>$taskB['id']]),'NOT_FOUND');
    $mine=\app\ConsumerTaskRead::read($db,'995301','submissions',[]);
    $other=\app\ConsumerTaskRead::read($db,'995302','submissions',[]);
    check(in_array($subA['id'],array_column($mine['items'],'id'),true) && !in_array($subB['id'],array_column($mine['items'],'id'),true),'own submissions only');
    check(in_array($subB['id'],array_column($other['items'],'id'),true) && !in_array($subA['id'],array_column($other['items'],'id'),true),'second user isolated');
    check(!isset($mine['items'][0]['evidence_hash']) && !isset($mine['items'][0]['actor_user_id']),'evidence and actor omitted');
    check($mine['items'][0]['state']==='unverified','submission is not completion');
    reject(fn()=>\app\ConsumerTaskRead::read($db,'995303','list',[]),'FORBIDDEN');
    echo "C-07 task read isolation: 7 checks passed\n";
} finally {if($db->inTransaction())$db->rollBack();}


require_once dirname(__DIR__,2).'/src/app/ConsumerVideoRead.php';
require_once dirname(__DIR__,2).'/src/app/VideoDraftService.php';
$video=\app\VideoDraftService::content($db,995301,995301,995301,'merchant','ci-video-read');
$version=\app\VideoDraftService::version($db,995301,995301,(int)$video['id'],'ci-video-v1','CI video',str_repeat('d',64),[995301]);
$review=\app\VideoDraftService::review($db,995301,995301,(int)$version['id'],'ci-video-review');
$db->beginTransaction();
try {
    $id=(string)$video['id'];
    reject(fn()=>\app\ConsumerVideoRead::read($db,'detail',['id'=>$id]),'NOT_FOUND');
    $db->prepare("UPDATE video_content SET state='published' WHERE merchant_id=? AND id=?")->execute([995301,$id]);
    $db->prepare("UPDATE video_versions SET state='published' WHERE merchant_id=? AND id=?")->execute([995301,$version['id']]);
    reject(fn()=>\app\ConsumerVideoRead::read($db,'detail',['id'=>$id]),'NOT_FOUND');
    $db->prepare("UPDATE video_review_requests SET state='approved' WHERE merchant_id=? AND version_id=?")->execute([995301,$version['id']]);
    $detail=\app\ConsumerVideoRead::read($db,'detail',['id'=>$id]);
    check($detail['title']==='CI video' && !isset($detail['content_hash']),'approved metadata only');
    $products=\app\ConsumerVideoRead::read($db,'products',['id'=>$id]);
    check(count($products['items'])===1 && $products['items'][0]['id']==='995301','eligible linked product');
    $db->exec('UPDATE products SET status=0 WHERE merchant_id=995301 AND id=995301');
    check(\app\ConsumerVideoRead::read($db,'products',['id'=>$id])['items']===[],'hidden product excluded');
    $db->exec('UPDATE merchants SET closed_at=UTC_TIMESTAMP() WHERE id=995301');
    reject(fn()=>\app\ConsumerVideoRead::read($db,'detail',['id'=>$id]),'NOT_FOUND');
    echo "C-07 published video visibility: 6 checks passed\n";
} finally {if($db->inTransaction())$db->rollBack();}
