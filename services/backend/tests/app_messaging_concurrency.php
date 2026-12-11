<?php
declare(strict_types=1);
use app\AppMessagingWrite as Write;
use app\AppMessagingService as Read;
require dirname(__DIR__).'/src/app/AppMessagingWrite.php';
require dirname(__DIR__).'/src/app/AppMessagingService.php';
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('VALUE_CI_USE_V2')!=='1')exit(1);
function connect(): PDO {
    $db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $db->exec("SET time_zone='+00:00'");
    $db->exec('SET SESSION innodb_lock_wait_timeout=15');
    return $db;
}
function check(bool $ok,string $label): void {
    if(!$ok)throw new RuntimeException('Failed: '.$label);
}
$policy=static fn(string $action,string $actor,array $targets):bool=>$actor==='992001'&&(($action==='send'&&$targets===['concurrent-conv'])||($action==='publish'&&$targets===['concurrent-b']));
$db=connect();
if(($argv[1]??'')==='worker'){
    $mode=$argv[2]??'';
    $dir=$argv[3]??'';
    if(!is_dir($dir)||!in_array($mode,['send','publish','receipt','conflict'],true))exit(2);
    $db->beginTransaction();
    try{
        // Parent already owns the actor lock. Signal immediately before the
        // conflicting SELECT FOR UPDATE in the actual service, not a fake result.
        file_put_contents($dir.'/ready.tmp',(string)$db->query('SELECT CONNECTION_ID()')->fetchColumn());
        rename($dir.'/ready.tmp',$dir.'/ready');
        $result=match($mode){
            'send'=>Write::send($db,'992001','concurrent-conv','same-send','concurrent body',$policy),
            'publish'=>Write::publish($db,'992001','same-publish','Concurrent notice','body',['concurrent-b'],$policy),
            'receipt'=>Read::readMessage($db,'992002','concurrent-conv',trim(file_get_contents($dir.'/message'))),
            'conflict'=>Write::send($db,'992001','concurrent-conv','same-send','different body',$policy)
        };
        $db->commit();
        echo json_encode(['result'=>$result],JSON_THROW_ON_ERROR);
    }catch(DomainException $e){
        if($db->inTransaction())$db->rollBack();
        echo json_encode(['error'=>$e->getMessage()],JSON_THROW_ON_ERROR);
    }finally{
        if($db->inTransaction())$db->rollBack();
    }
    exit;
}
if(isset($argv[1]))exit(2);
check((int)$db->query('SELECT COUNT(*) FROM app_private_messages')->fetchColumn()===0,'empty message fixture');
$db->beginTransaction();
try{
    $db->exec("INSERT INTO users(id,public_id,status) VALUES(992001,'concurrent-a',1),(992002,'concurrent-b',1),(992003,'concurrent-c',1)");
    $db->exec("INSERT INTO app_private_conversations(id,public_id,creator_user_id) VALUES(201,'concurrent-conv',992001)");
    $db->exec("INSERT INTO app_private_members(conversation_id,user_id) VALUES(201,992001),(201,992002)");
    $db->commit();
}finally{if($db->inTransaction())$db->rollBack();}
$dir=sys_get_temp_dir().'/msg-ci-'.bin2hex(random_bytes(10));
if(!mkdir($dir,0700))throw new RuntimeException('Cannot create test directory');
function race(PDO $db,string $dir,string $mode,callable $first): array {
    @unlink($dir.'/ready');
    $process=null;$pipes=[];
    $db->beginTransaction();
    try{
        $result=$first();
        $process=proc_open([PHP_BINARY,__FILE__,'worker',$mode,$dir],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if(!is_resource($process))throw new RuntimeException('Cannot start independent connection');
        fclose($pipes[0]);unset($pipes[0]);
        $deadline=microtime(true)+4;
        while(!is_file($dir.'/ready')&&microtime(true)<$deadline)usleep(20000);
        check(is_file($dir.'/ready'),'worker reached competing call');
        // Native prepared statements can show Execute, not Query, in PROCESSLIST.
        // Prove the exact waiting/blocking transaction pair via InnoDB metadata.
        $workerId=trim(file_get_contents($dir.'/ready'));
        $parentId=(string)$db->query('SELECT CONNECTION_ID()')->fetchColumn();
        $container=getenv('DB_CONTAINER');
        check(is_string($container)&&preg_match('/\A[a-f0-9]{12,64}\z/D',$container)===1,'isolated CI container ID');
        check(ctype_digit($workerId)&&ctype_digit($parentId)&&$workerId!==$parentId,'distinct MySQL connections');
        $sql='SELECT COUNT(*) FROM information_schema.innodb_lock_waits w JOIN information_schema.innodb_trx r ON r.trx_id=w.requesting_trx_id JOIN information_schema.innodb_trx b ON b.trx_id=w.blocking_trx_id WHERE r.trx_mysql_thread_id='.$workerId.' AND b.trx_mysql_thread_id='.$parentId;
        $observed=false;$deadline=microtime(true)+5;
        while(microtime(true)<$deadline){
            $lines=[];$status=1;
            exec('docker exec '.escapeshellarg($container).' mysql -uroot -N -B -e '.escapeshellarg($sql),$lines,$status);
            check($status===0,'InnoDB metadata query succeeded');
            if(trim(implode("\n",$lines))==='1'){$observed=true;break;}
            usleep(100000);
        }
        check($observed,'independent transaction waited on exact parent transaction');
        $db->commit();
        stream_set_timeout($pipes[1],12);
        stream_set_timeout($pipes[2],12);
        $out=stream_get_contents($pipes[1]);
        $err=stream_get_contents($pipes[2]);
        fclose($pipes[1]);fclose($pipes[2]);$pipes=[];
        $exit=proc_close($process);$process=null;
        check($exit===0&&$err==='','worker completed successfully');
        return [$result,json_decode($out,true,512,JSON_THROW_ON_ERROR)];
    }finally{
        if($db->inTransaction())$db->rollBack();
        foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);
        if(is_resource($process)){proc_terminate($process);proc_close($process);}
    }
}
try{
    [$first,$second]=race($db,$dir,'send',fn()=>Write::send($db,'992001','concurrent-conv','same-send','concurrent body',$policy));
    check($second===['result'=>$first],'concurrent send returns same result');
    file_put_contents($dir.'/message',$first['public_id']);
    [$first,$second]=race($db,$dir,'conflict',fn()=>Write::send($db,'992001','concurrent-conv','same-send','concurrent body',$policy));
    check($second===['error'=>'IDEMPOTENCY_CONFLICT'],'concurrent conflicting payload rejected');
    [$first,$second]=race($db,$dir,'publish',fn()=>Write::publish($db,'992001','same-publish','Concurrent notice','body',['concurrent-b'],$policy));
    check($second===['result'=>$first],'concurrent publication returns same result');
    [$first,$second]=race($db,$dir,'receipt',fn()=>Read::readMessage($db,'992002','concurrent-conv',trim(file_get_contents($dir.'/message'))));
    check($second===['result'=>$first],'concurrent receipt preserves first timestamp');
    foreach(['app_private_messages','app_notifications','app_notification_inbox','app_private_message_receipts'] as $table)
        check((int)$db->query('SELECT COUNT(*) FROM '.$table)->fetchColumn()===1,'exactly one persisted '.$table);
    $db->beginTransaction();
    try{
        check(Read::unread($db,'992002')===['notifications'=>'1','private_messages'=>'0'],'recipient state');
        check(Read::unread($db,'992003')===['notifications'=>'0','private_messages'=>'0'],'unrelated user isolated');
        $db->commit();
    }finally{if($db->inTransaction())$db->rollBack();}
    echo "A-MSG-03 real MySQL: 4 independent-connection lock races passed; same-key send/publish/receipt replay, conflicting payload rejected, exact row counts and user isolation\n";
}finally{
    foreach(glob($dir.'/*') as $file)unlink($file);
    rmdir($dir);
}
