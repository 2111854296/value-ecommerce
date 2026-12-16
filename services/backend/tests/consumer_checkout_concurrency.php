<?php
declare(strict_types=1);
use app\ConsumerOrderCheckout as Checkout;
foreach(['ConsumerCatalogRead','OrderDraftService','OrderStockService','ConsumerOrderCheckout','ConsumerCheckoutSession','OrderPaymentIntentService'] as $class)require dirname(__DIR__).'/src/app/'.$class.'.php';
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('VALUE_CI_USE_V2')!=='1')exit(1);
function connect(): PDO {
    return new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
}
$db=connect();$observer=connect();$n=0;
function check(bool $ok,string $message):void{global $n;if(!$ok)throw new RuntimeException($message);$n++;}
$db->beginTransaction();
try {
    $db->exec("INSERT INTO users(id,public_id,status) VALUES(995601,'ci-order-race-a',1),(995602,'ci-order-race-b',1),(995603,'ci-order-race-disabled',0)");
    $db->exec("INSERT INTO merchants(id,public_id,name,status,review_status,approved_at) VALUES(995601,'ci-order-race-merchant','CI Cart',1,'approved','2020-01-01')");
    $db->exec("INSERT INTO stores(id,merchant_id,name,status) VALUES(995601,995601,'CI Store',1),(995602,995601,'CI Closed',0)");
    $db->exec("INSERT INTO product_categories(id,merchant_id,name,visibility) VALUES(995601,995601,'CI Category',1)");
    $db->exec("INSERT INTO products(id,merchant_id,category_id,name,status,review_status,published_at) VALUES(995601,995601,995601,'CI Cart Product',1,'approved','2020-01-01')");
    $db->exec("INSERT INTO product_skus(id,merchant_id,product_id,sku_code,price,sale_status) VALUES(995601,995601,995601,'CI-ORDER-RACE-SKU',12.34,1)");
    $db->exec("INSERT INTO inventory(merchant_id,store_id,sku_id,quantity,reserved_quantity) VALUES(995601,995601,995601,8,2),(995601,995602,995601,8,0)");
    $tokens=[];
    $stmt=$db->prepare("INSERT INTO auth_sessions(token_hash,user_id,portal,merchant_id,expires_at) VALUES (?,?,'consumer',NULL,UTC_TIMESTAMP()+INTERVAL 1 HOUR)");
    foreach([995601,995602] as $buyer){$tokens[$buyer]=bin2hex(random_bytes(32));$stmt->execute([hash('sha256',$tokens[$buyer]),$buyer]);}
    $db->commit();
}finally{if($db->inTransaction())$db->rollBack();}
function state(PDO $db):array {
    $queries=['SELECT COUNT(*) FROM orders WHERE merchant_id=995601','SELECT COUNT(*) FROM order_items WHERE merchant_id=995601','SELECT COUNT(*) FROM order_status_events WHERE merchant_id=995601','SELECT reserved_quantity FROM inventory WHERE merchant_id=995601 AND store_id=995601','SELECT COUNT(*) FROM order_stock_reservations WHERE merchant_id=995601 AND released_at IS NULL'];
    return array_map(static fn($q)=>(int)$db->query($q)->fetchColumn(),$queries);
}
function race(PDO $db,PDO $observer,array $tokens,array $requests):array {
    $dir=sys_get_temp_dir().'/checkout-race-'.bin2hex(random_bytes(8));
    if(!mkdir($dir,0700))throw new RuntimeException('Race directory unavailable');
    $workers=[];$out=[];
    try {
        $db->beginTransaction();
        $db->query('SELECT id FROM merchants WHERE id=995601 FOR UPDATE')->fetchColumn();
        $before=state($observer);
        foreach($requests as $i=>$req){
            $file=$dir.'/token'.$i;
            if(file_put_contents($file,$tokens[$req['buyer']])===false||!chmod($file,0600))throw new RuntimeException('Fixture unavailable');
            $cmd=[PHP_BINARY,__DIR__.'/consumer_checkout_worker.php',json_encode($req,JSON_THROW_ON_ERROR),$file,$dir.'/ready'.$i];
            $proc=proc_open($cmd,[0=>['pipe','r'],1=>['file',$dir.'/out'.$i,'w'],2=>['file',$dir.'/err'.$i,'w']],$pipes);
            if(!is_resource($proc))throw new RuntimeException('Worker unavailable');
            fclose($pipes[0]);$workers[$i]=$proc;
        }
        $deadline=microtime(true)+8;
        while((!is_file($dir.'/ready0')||!is_file($dir.'/ready1'))&&microtime(true)<$deadline)usleep(10000);
        check(is_file($dir.'/ready0')&&is_file($dir.'/ready1'),'both workers ready');
        check(state($observer)===$before,'no mutation while merchant locked');
        $db->commit();
        foreach($workers as $i=>$proc){
            $status=proc_close($proc);unset($workers[$i]);
            if($status!==0)throw new RuntimeException('Checkout worker failed: '.$status);
            $out[]=json_decode(file_get_contents($dir.'/out'.$i),true,16,JSON_THROW_ON_ERROR);
        }
        return $out;
    }finally{
        if($db->inTransaction())$db->rollBack();
        foreach($workers as $proc){proc_terminate($proc);proc_close($proc);}
        foreach(glob($dir.'/*') as $f)unlink($f);
        rmdir($dir);
    }
}
function request(int $buyer,string $action,string $key,?string $public=null,int $qty=4):array{return compact('buyer','action','key','public','qty');}
$old=getenv('CONSUMER_AUTH_ENABLED');putenv('CONSUMER_AUTH_ENABLED=1');
try {
    $same=request(995601,'create','race-create-a');
    $r=race($db,$observer,$tokens,[$same,$same]);
    check(isset($r[0]['public_id'],$r[1]['public_id'])&&$r[0]['public_id']===$r[1]['public_id']&&$r[0]['replayed']!==$r[1]['replayed'],'same draft key commits once');
    $a=$r[0]['public_id'];
    check(state($observer)===[1,1,1,2,0],'single draft and audit, no reservation');
    $auth=\app\ConsumerCheckoutSession::authenticator($tokens[995602]);
    $policy=static fn(array $s):bool=>$s['buyer_id']==='995602'&&$s['merchant_id']==='995601'&&$s['action']==='create_unconfirmed_internal';
    $b=Checkout::create($db,995601,995602,995601,'race-create-b',[['sku_id'=>995601,'quantity'=>4]],$auth,$policy)['public_id'];
    $r=race($db,$observer,$tokens,[request(995601,'reserve','race-reserve-a',$a),request(995602,'reserve','race-reserve-b',$b)]);
    $wins=array_keys(array_filter($r,static fn($v)=>($v['status']??null)==='reserved'));
    $loss=array_keys(array_filter($r,static fn($v)=>in_array($v['error']??null,['INSUFFICIENT_STOCK','SKU_UNAVAILABLE'],true)));
    check(count($wins)===1&&count($loss)===1,'only one of two competing orders reserves');
    check(state($observer)===[2,2,3,6,1],'no oversell or losing audit');
    $winner=$wins[0];$buyer=[995601,995602][$winner];$public=[$a,$b][$winner];
    $cancel=request($buyer,'cancel','race-cancel',$public);
    $r=race($db,$observer,$tokens,[$cancel,$cancel]);
    check(($r[0]['status']??null)==='cancelled'&&($r[1]['status']??null)==='cancelled'&&$r[0]['replayed']!==$r[1]['replayed'],'same cancel releases once');
    check(state($observer)===[2,2,4,2,0],'reservation floor restored exactly');
    $loser=$loss[0];$buyer=[995601,995602][$loser];$public=[$a,$b][$loser];
    $r=race($db,$observer,$tokens,[request($buyer,'reserve','race-last-reserve',$public),request($buyer,'cancel','race-last-cancel',$public)]);
    check(($r[1]['status']??null)==='cancelled','cancel wins or follows reserve');
    check(in_array($r[0]['status']??$r[0]['error']??null,['reserved','INVALID_STATE'],true),'reserve only before cancel');
    $final=state($observer);
    check($final[0]===2&&$final[1]===2&&in_array($final[2],[5,6],true)&&$final[3]===2&&$final[4]===0,'race ends cancelled with no stock leak');
    check((int)$observer->query("SELECT COUNT(*) FROM orders WHERE merchant_id=995601 AND status='cancelled'")->fetchColumn()===2,'both orders cancelled');

    // Separate confirmed order, real consumer sessions and merchant lock barrier.
    $buyer=995601;
    $auth=\app\ConsumerCheckoutSession::authenticator($tokens[$buyer]);
    $policy=static fn(array $v):bool=>$v['buyer_id']==='995601'&&$v['merchant_id']==='995601'&&in_array($v['action'],['quote','create','reserve','cancel'],true);
    $items=[['sku_id'=>995601,'quantity'=>2]];
    $quote=Checkout::quote($db,995601,$buyer,995601,$items,$auth,$policy);
    $order=Checkout::createConfirmed($db,995601,$buyer,995601,'race-payment-order',$items,$quote['quote_fingerprint'],$auth,$policy);
    $public=$order['public_id'];
    Checkout::transition($db,995601,$buyer,$public,'reserve','race-payment-reserve',null,$auth,$policy);
    $pay=\app\OrderPaymentIntentService::create($db,995601,$buyer,$public,'race-payment-intent','wechat','CNY',$auth,static fn(array $v):bool=>$v['action']==='payment_intent_create'&&$v['buyer_id']==='995601'&&$v['merchant_id']==='995601');
    $dispatch=request($buyer,'dispatch','race-dispatch',$public);
    $close=request($buyer,'close','race-close',$public);
    $dispatch['intent']=$close['intent']=$pay['intent_id'];
    $before=state($observer);
    $r=race($db,$observer,$tokens,[$dispatch,$close]);
    $dispatchWon=($r[0]['state']??null)==='dispatch_pending';
    $closeWon=($r[1]['state']??null)==='internal_closed';
    check($dispatchWon!==$closeWon,'exactly one payment transition wins');
    check(($dispatchWon?($r[1]['error']??null):($r[0]['error']??null))==='INVALID_STATE','loser cannot change payment state');
    $stmt=$observer->prepare('SELECT state,provider_reference,verified_at FROM order_payment_intents WHERE merchant_id=995601 AND id=?');
    $stmt->execute([$pay['intent_id']]);$row=$stmt->fetch(PDO::FETCH_ASSOC);
    check($row['state']===($dispatchWon?'dispatch_pending':'internal_closed')&&$row['provider_reference']===null&&$row['verified_at']===null,'one durable internal state without provider success');
    check(state($observer)===$before,'payment race does not mutate order or stock');
    // Repeat the winning dispatch or close through two independent processes.
    $r=race($db,$observer,$tokens,$dispatchWon?[$dispatch,$dispatch]:[$close,$close]);
    foreach($r as $v)check($dispatchWon?($v['error']??null)==='PAYMENT_REQUIRES_RECONCILIATION':(($v['state']??null)==='internal_closed'&&($v['replayed']??false)===true),'repeat never sends or closes twice');
    $cancel=request($buyer,'cancel','race-payment-cancel',$public);
    $r=race($db,$observer,$tokens,[$cancel,$cancel]);
    if($dispatchWon){
        foreach($r as $v)check(($v['error']??null)==='PAYMENT_INTENT_EXISTS','unresolved dispatch blocks cancellation');
        check(state($observer)===$before,'unresolved stock retained');
    }else{
        check(($r[0]['status']??null)==='cancelled'&&($r[1]['status']??null)==='cancelled'&&$r[0]['replayed']!==$r[1]['replayed'],'closed payment releases once');
        $after=state($observer);
        check($after[0]===$before[0]&&$after[1]===$before[1]&&$after[2]===$before[2]+1&&$after[3]===$before[3]-2&&$after[4]===$before[4]-1,'exact stock release after close');
    }

    // Both workers compete for a fresh, not previously claimed intent.
    $quote=Checkout::quote($db,995601,$buyer,995601,$items,$auth,$policy);
    $order=Checkout::createConfirmed($db,995601,$buyer,995601,'race-double-dispatch-order',$items,$quote['quote_fingerprint'],$auth,$policy);
    $public=$order['public_id'];
    Checkout::transition($db,995601,$buyer,$public,'reserve','race-double-dispatch-reserve',null,$auth,$policy);
    $pay=\app\OrderPaymentIntentService::create($db,995601,$buyer,$public,'race-double-dispatch-intent','wechat','CNY',$auth,static fn(array $v):bool=>$v['action']==='payment_intent_create'&&$v['buyer_id']==='995601'&&$v['merchant_id']==='995601');
    $dispatch=request($buyer,'dispatch','race-double-dispatch',$public);
    $dispatch['intent']=$pay['intent_id'];
    $before=state($observer);
    $stmt->execute([$pay['intent_id']]);
    check($stmt->fetch(PDO::FETCH_ASSOC)['state']==='draft','fresh intent before double claim');
    $r=race($db,$observer,$tokens,[$dispatch,$dispatch]);
    $wins=array_filter($r,static fn($v)=>($v['state']??null)==='dispatch_pending');
    $losses=array_filter($r,static fn($v)=>($v['error']??null)==='PAYMENT_REQUIRES_RECONCILIATION');
    check(count($wins)===1&&count($losses)===1,'exactly one initial dispatch claim');
    $stmt->execute([$pay['intent_id']]);$row=$stmt->fetch(PDO::FETCH_ASSOC);
    check($row['state']==='dispatch_pending'&&$row['provider_reference']===null&&$row['verified_at']===null,'double claim never fabricates provider evidence');
    check(state($observer)===$before,'double claim preserves stock and order audit');
    $count=$observer->prepare('SELECT COUNT(*) FROM order_payment_intents WHERE merchant_id=995601 AND order_id=(SELECT id FROM orders WHERE merchant_id=995601 AND public_id=?)');
    $count->execute([$public]);check((int)$count->fetchColumn()===1,'single durable intent after double claim');
    $cancel=request($buyer,'cancel','race-double-dispatch-cancel',$public);
    $r=race($db,$observer,$tokens,[$dispatch,$cancel]);
    check(($r[0]['error']??null)==='PAYMENT_REQUIRES_RECONCILIATION'&&($r[1]['error']??null)==='PAYMENT_INTENT_EXISTS','retry and cancellation both blocked');
    check(state($observer)===$before,'retry and cancel leave reserved stock unchanged');
}finally{
    $s=$db->prepare('UPDATE auth_sessions SET revoked_at=UTC_TIMESTAMP() WHERE token_hash=?');
    foreach($tokens as $token)$s->execute([hash('sha256',$token)]);
    putenv($old===false?'CONSUMER_AUTH_ENABLED':'CONSUMER_AUTH_ENABLED='.$old);
}
echo "R1-03C-2 real MySQL independent checkout concurrency: $n checks passed\n";
