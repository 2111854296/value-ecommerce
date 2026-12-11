<?php
declare(strict_types=1);
use app\AppMessagingWrite as Write;
use app\AppMessagingService as Read;
require dirname(__DIR__).'/src/app/AppMessagingWrite.php';
require dirname(__DIR__).'/src/app/AppMessagingService.php';
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('VALUE_CI_USE_V2')!=='1')exit(1);
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->exec("SET time_zone='+00:00'");
$checks=0;
function check(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException('Failed: '.$name);$checks++;}
function reject(callable $f,string $code):void{try{$f();}catch(DomainException|InvalidArgumentException|LogicException $e){check($e->getMessage()===$code,$code);return;}throw new RuntimeException('Expected '.$code);}
$a='991001';$b='991002';$c='991003';$d='991004';
$allow=static fn(string $action,string $actor,array $targets):bool=>$actor==='991001'&&in_array($action,['publish','send'],true);
$deny=static fn()=>false;
reject(fn()=>Write::send($db,$a,'write-conv','key','hello',$allow),'Transaction required');
$db->beginTransaction();
try{
    $db->exec("INSERT INTO users(id,public_id,status) VALUES(991001,'write-a',1),(991002,'write-b',1),(991003,'write-c',1),(991004,'write-disabled',0)");
    $db->exec("INSERT INTO app_private_conversations(id,public_id,creator_user_id) VALUES(101,'write-conv',991001),(102,'write-other',991002),(103,'write-disabled-conv',991001),(104,'write-group',991001)");
    $db->exec("INSERT INTO app_private_members(conversation_id,user_id) VALUES(101,991001),(101,991002),(102,991002),(102,991003),(103,991001),(103,991004),(104,991001),(104,991002),(104,991003)");
    reject(fn()=>Write::publish($db,$a,'key','title','body',['write-b']),'CAPABILITY_DISABLED');
    reject(fn()=>Write::send($db,$a,'write-conv','key','hello'),'CAPABILITY_DISABLED');
    reject(fn()=>Write::send($db,$a,'write-conv','key','hello',$deny),'CAPABILITY_DISABLED');
    reject(fn()=>Write::send($db,$b,'write-conv','key','hello',$allow),'CAPABILITY_DISABLED');
    reject(fn()=>Write::send($db,$d,'write-disabled-conv','key','hello',$allow),'FORBIDDEN');
    reject(fn()=>Write::send($db,$a,'write-other','key','hello',$allow),'NOT_FOUND');
    reject(fn()=>Write::send($db,$a,'write-disabled-conv','key','hello',$allow),'FORBIDDEN');
    reject(fn()=>Write::send($db,$a,'write-group','key','hello',$allow),'FORBIDDEN');
    reject(fn()=>Write::send($db,$a,'write-conv','key','   ',$allow),'INVALID_REQUEST');
    reject(fn()=>Write::send($db,$a,'write-conv','key',str_repeat('中',4001),$allow),'INVALID_REQUEST');
    reject(fn()=>Write::send($db,$a,'write-conv','key',"bad\0body",$allow),'INVALID_REQUEST');
    reject(fn()=>Write::publish($db,$a,'key','title','body',[],$allow),'INVALID_REQUEST');
    reject(fn()=>Write::publish($db,$a,'key','title','body',['write-b','write-b'],$allow),'INVALID_REQUEST');
    reject(fn()=>Write::publish($db,$a,'key','title','body',['write-b','write-disabled'],$allow),'NOT_FOUND');
    check((int)$db->query('SELECT COUNT(*) FROM app_notifications')->fetchColumn()===0,'no partial notice');
    $notice=Write::publish($db,$a,'notice-key','测试','纯文本通知',['write-b','write-c'],$allow);
    check($notice['recipient_count']===2&&strlen($notice['public_id'])===36,'notice result');
    check(Write::publish($db,$a,'notice-key','测试','纯文本通知',['write-c','write-b'],$allow)===$notice,'recipient-order replay');
    reject(fn()=>Write::publish($db,$a,'notice-key','changed','纯文本通知',['write-b','write-c'],$allow),'IDEMPOTENCY_CONFLICT');
    reject(fn()=>Write::publish($db,$a,'notice-key','测试','纯文本通知',['write-b'],$allow),'IDEMPOTENCY_CONFLICT');
    check(Read::inbox($db,$b)['total']==='1'&&Read::inbox($db,$c)['total']==='1'&&Read::inbox($db,$a)['total']==='0','exact recipients only');
    check(Read::notification($db,$b,$notice['public_id'])['body_text']==='纯文本通知','notice read integration');
    $msg=Write::send($db,$a,'write-conv','send-key','你好',$allow);
    check(strlen($msg['public_id'])===36&&array_keys($msg)===['public_id','created_at'],'send projection');
    check(Write::send($db,$a,'write-conv','send-key','你好',$allow)===$msg,'send replay');
    reject(fn()=>Write::send($db,$a,'write-conv','send-key','changed',$allow),'IDEMPOTENCY_CONFLICT');
    check(Read::unread($db,$b)['private_messages']==='1'&&Read::unread($db,$a)['private_messages']==='0','send unread integration');
    check(Read::history($db,$b,'write-conv')['items'][0]['body_text']==='你好','history integration');
    check((int)$db->query('SELECT COUNT(*) FROM app_private_messages')->fetchColumn()===1,'one message');
    check((int)$db->query('SELECT COUNT(*) FROM app_notification_inbox')->fetchColumn()===2,'two deliveries');
    $db->rollBack();
}finally{if($db->inTransaction())$db->rollBack();}
check((int)$db->query('SELECT COUNT(*) FROM app_private_messages')->fetchColumn()===0,'message rollback');
check((int)$db->query('SELECT COUNT(*) FROM app_notification_inbox')->fetchColumn()===0,'delivery rollback');
check((int)$db->query('SELECT COUNT(*) FROM app_notifications')->fetchColumn()===0,'notice rollback');
echo "A-MSG-02B real MySQL write service: $checks checks passed; default deny, exact audience, replay conflict, member scope, rollback; no HTTP routes\n";
