<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='consumer_api_ci'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted')exit(1);
foreach(['WechatPaymentCallbackVerifier','WechatPaymentCallbackDecoder','WechatPaymentCallbackMatcher','WechatPaymentEvidenceService'] as $class)require dirname(__DIR__,2).'/src/app/'.$class.'.php';
$f=json_decode((string)fgets(STDIN),true,512,JSON_THROW_ON_ERROR);
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->exec('SET SESSION innodb_lock_wait_timeout=10');
echo "READY\n";flush();
if(trim((string)fgets(STDIN))!=='GO')exit(2);
$r=\app\WechatPaymentEvidenceService::record($db,'ABC123',(string)$f['now'],$f['nonce'],$f['body'],$f['signature'],['ABC123'=>openssl_pkey_get_public($f['public_key'])],$f['now'],300,base64_decode($f['secret'],true),'123456','ci_app',static fn(array $s):bool=>$s['action']==='payment_callback_evidence'&&$s['merchant_id']==='995301'&&$s['mchid']==='123456'&&$s['appid']==='ci_app');
echo json_encode(['replayed'=>$r['replayed']],JSON_THROW_ON_ERROR)."\n";
