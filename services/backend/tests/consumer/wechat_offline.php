<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted')exit(1);
foreach(['WechatPaymentRequestSigner','WechatPaymentCallbackVerifier','WechatPaymentCallbackDecoder','WechatPaymentCallbackMatcher'] as $name)require dirname(__DIR__,2).'/src/app/'.$name.'.php';
use app\WechatPaymentCallbackMatcher as Matcher;
use app\WechatPaymentRequestSigner as Signer;
$n=0;
function check(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('offline assertion failed');$n++;}
function reject(callable $f,string $code):void{try{$f();}catch(DomainException $e){check($e->getMessage()===$code);return;}throw new RuntimeException('expected rejection');}
$key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
$pub=openssl_pkey_get_public(openssl_pkey_get_details($key)['key']);
$now=time();$serial='ABC123';$nonce='SyntheticNonce';$secret=random_bytes(32);
$header=Signer::sign('POST','/v3/pay/transactions/jsapi','{}',$now,$nonce,'123456',$serial,$key);
check(str_starts_with($header,'WECHATPAY2-SHA256-RSA2048 '));
reject(fn()=>Signer::sign('GET','/v3/pay/transactions/jsapi','{}',$now,$nonce,'123456',$serial,$key),'INVALID_SIGNING_INPUT');
$payload=['appid'=>'ci_app','mchid'=>'123456','out_trade_no'=>'CI_order_001','trade_state'=>'SUCCESS','transaction_id'=>'123456789','amount'=>['total'=>1234,'currency'=>'CNY']];
$expected=['appid'=>'ci_app','mchid'=>'123456','out_trade_no'=>'CI_order_001','requested_amount'=>'12.34','currency_code'=>'CNY','payment_channel'=>'wechat','state'=>'dispatch_pending'];
$make=static function(array $payload)use($secret,$key,$now,$nonce):array{
    $iv=random_bytes(12); // printable 12-byte IV for JSON transport
    $iv=bin2hex(substr($iv,0,6));$aad='transaction';
    $ct=openssl_encrypt(json_encode($payload,JSON_THROW_ON_ERROR),'aes-256-gcm',$secret,OPENSSL_RAW_DATA,$iv,$tag,$aad);
    $body=json_encode(['id'=>'ci_event_001','event_type'=>'TRANSACTION.SUCCESS','resource_type'=>'encrypt-resource','resource'=>['original_type'=>'transaction','algorithm'=>'AEAD_AES_256_GCM','nonce'=>$iv,'associated_data'=>$aad,'ciphertext'=>base64_encode($ct.$tag)]],JSON_THROW_ON_ERROR);
    openssl_sign($now."\n".$nonce."\n".$body."\n",$sig,$key,OPENSSL_ALGO_SHA256);
    return [$body,base64_encode($sig)];
};
[$body,$sig]=$make($payload);
$match=static fn(string $body,string $sig,array $expected,string $serial='ABC123')=>Matcher::match($serial,(string)$now,$nonce,$body,$sig,['ABC123'=>$pub],$now,300,$secret,$expected);
$r=$match($body,$sig,$expected);
check($r['amount_minor']===1234&&$r['provider_reference']==='123456789'&&$r['evidence_sha256']===hash('sha256',$body));
reject(fn()=>$match($body.' ',$sig,$expected),'INVALID_CALLBACK_SIGNATURE');
reject(fn()=>$match($body,$sig,$expected,'FFFF'),'INVALID_CALLBACK_SIGNATURE');
reject(fn()=>$match($body,$sig,array_replace($expected,['mchid'=>'999999'])),'CALLBACK_IDENTITY_MISMATCH');
reject(fn()=>$match($body,$sig,array_replace($expected,['requested_amount'=>'12.35'])),'CALLBACK_AMOUNT_MISMATCH');
reject(fn()=>$match($body,$sig,array_replace($expected,['state'=>'draft'])),'INVALID_CALLBACK_BINDING');
echo "C-05 offline WeChat signing and callback matching: $n checks passed; no network or payment writes\n";
