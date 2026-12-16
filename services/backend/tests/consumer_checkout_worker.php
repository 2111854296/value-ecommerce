<?php
declare(strict_types=1);
use app\ConsumerOrderCheckout as Checkout;
foreach(['ConsumerCatalogRead','OrderDraftService','OrderStockService','ConsumerOrderCheckout','ConsumerCheckoutSession','OrderPaymentIntentService'] as $class)require dirname(__DIR__).'/src/app/'.$class.'.php';
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('VALUE_CI_USE_V2')!=='1')exit(1);
function connect(): PDO {
    return new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
}
if($argc!==4)exit(2);
$db=connect();$db->exec('SET SESSION innodb_lock_wait_timeout=15');
$request=json_decode($argv[1],true,16,JSON_THROW_ON_ERROR);
$bearer=trim(file_get_contents($argv[2]));$auth=\app\ConsumerCheckoutSession::authenticator($bearer);
$buyer=(int)$request['buyer'];
$policy=static fn(array $s):bool=>$s['buyer_id']===(string)$buyer&&$s['merchant_id']==='995601'&&in_array($s['action'],['create_unconfirmed_internal','reserve','cancel'],true);
if(file_put_contents($argv[3],'ready')===false)exit(3);
try {
    if(in_array($request['action'],['dispatch','close'],true)){
        $intent=(string)$request['intent'];
        $public=(string)$request['public'];
        $grant=static fn(array $s):bool=>$s['buyer_id']===(string)$buyer&&$s['merchant_id']==='995601'&&$s['order_public_id']===$public&&$s['intent_id']===$intent&&$s['action']===($request['action']==='dispatch'?'payment_intent_claim_dispatch':'payment_intent_close_unsent');
        $result=$request['action']==='dispatch'
            ?\app\OrderPaymentIntentService::claimDispatch($db,995601,$buyer,$public,$intent,$auth,$grant)
            :\app\OrderPaymentIntentService::closeUnsent($db,995601,$buyer,$public,$intent,$auth,$grant);
        echo json_encode($result,JSON_THROW_ON_ERROR);
        exit(0);
    }
    $result=$request['action']==='create'
        ?Checkout::create($db,995601,$buyer,995601,$request['key'],[['sku_id'=>995601,'quantity'=>$request['qty']]],$auth,$policy)
        :Checkout::transition($db,995601,$buyer,$request['public'],$request['action'],$request['key'],null,$auth,$policy);
    echo json_encode($result,JSON_THROW_ON_ERROR);
} catch(DomainException $e){echo json_encode(['error'=>$e->getMessage()],JSON_THROW_ON_ERROR);}
