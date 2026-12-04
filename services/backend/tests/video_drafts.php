<?php
declare(strict_types=1);
use app\VideoDraftService as V;
require dirname(__DIR__).'/src/app/VideoDraftService.php';
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci')exit(1);
function conn():PDO{return new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);}
if(($argv[1]??'')==='worker'){
    $r=V::version(conn(),101,101,(int)$argv[2],'race-version','CI concurrent',hash('sha256','CI race'),[101]);
    echo $r['id'];exit(0);
}
$db=conn();$checks=0;
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('Failed: '.$label);$checks++;echo "PASS $label\n";}
function reject(callable $fn,string $code):void{try{$fn();}catch(DomainException $e){check($e->getMessage()===$code,$code);return;}throw new RuntimeException('Expected '.$code);}
function snapshot(PDO $db,array $tables):array{$r=[];foreach($tables as $t)$r[$t]=$db->query("SELECT * FROM $t ORDER BY 1,2")->fetchAll();return $r;}
$protected=['contribution_accounts','contribution_entries','voucher_accounts','voucher_dispatch_batches','voucher_lifecycle_intents','orders','order_status_events','inventory','user_roles','merchant_members','products','task_submissions','ad_view_reports'];
$before=snapshot($db,$protected);
$tables=['video_content','video_versions','video_version_products','video_review_requests'];
$hash=hash('sha256','CI synthetic video');$other=hash('sha256','CI alternate');
$a=V::content($db,101,101,102,'merchant','video-a');$b=V::content($db,101,102,104,'creator','video-a');
check($a['state']==='draft'&&$a['id']!==$b['id'],'merchant and creator metadata');
check(V::content($db,101,101,102,'merchant','video-a')===$a,'content replay');
reject(fn()=>V::content($db,101,101,104,'merchant','video-a'),'IDEMPOTENCY_CONFLICT');
reject(fn()=>V::content($db,101,101,102,'unknown','bad-kind'),'INVALID_KIND');
reject(fn()=>V::content($db,101,101,103,'creator','inactive-creator'),'INACTIVE_USER');
reject(fn()=>V::content($db,103,101,102,'merchant','inactive-actor'),'INACTIVE_USER');
reject(fn()=>V::content($db,101,99999,102,'merchant','invalid-merchant'),'INVALID_MERCHANT');
$aid=(int)$a['id'];$bid=(int)$b['id'];
$v=V::version($db,101,101,$aid,'v1','CI Video A',$hash,[101]);$vid=(int)$v['id'];
check($v['state']==='draft'&&V::version($db,101,101,$aid,'v1','CI Video A',$hash,[101])===$v,'version replay');
reject(fn()=>V::version($db,101,101,$aid,'v1','CI Video A',$other,[101]),'IDEMPOTENCY_CONFLICT');
reject(fn()=>V::version($db,101,101,$aid,'v1','CI Video A',$hash,[]),'IDEMPOTENCY_CONFLICT');
reject(fn()=>V::version($db,101,101,$aid,'dup','CI Video A',$hash,[101,101]),'INVALID_PRODUCTS');
reject(fn()=>V::version($db,101,101,$aid,'bad','CI Video A',$hash,['101']),'INVALID_PRODUCTS');
reject(fn()=>V::version($db,101,101,$aid,'bad-hash','CI Video A','invalid',[]),'INVALID_HASH');
reject(fn()=>V::version($db,101,101,$bid,'cross','CI Video A',$hash,[]),'VIDEO_NOT_FOUND');
$after=snapshot($db,$tables);
reject(fn()=>V::version($db,101,101,$aid,'partial','CI rollback',$hash,[101,102]),'PRODUCT_NOT_FOUND');
check(snapshot($db,$tables)===$after,'partial version and first product rollback');
$v2=V::version($db,101,101,$aid,'v2','CI Video A2',$other,[]);
check($v2['id']!==$v['id']&&(int)$db->query('SELECT COUNT(*) FROM video_version_products')->fetchColumn()===1,'separate immutable version');
$bv=V::version($db,101,102,$bid,'v1','CI Video B',$hash,[102]);
$r=V::review($db,101,101,$vid,'review-a');
check($r['state']==='pending_review'&&V::review($db,101,101,$vid,'review-a')===$r,'review replay');
reject(fn()=>V::review($db,101,101,$vid,'review-new'),'REVIEW_ALREADY_REQUESTED');
reject(fn()=>V::review($db,102,101,$vid,'review-a'),'IDEMPOTENCY_CONFLICT');
reject(fn()=>V::review($db,101,101,(int)$v2['id'],'review-a'),'IDEMPOTENCY_CONFLICT');
reject(fn()=>V::review($db,101,101,(int)$bv['id'],'review-cross'),'VERSION_NOT_FOUND');
check(V::review($db,101,102,(int)$bv['id'],'review-a')['id']!==$r['id'],'merchant scoped review key');
$procs=[];
for($i=0;$i<2;$i++){
    $p=proc_open([PHP_BINARY,__FILE__,'worker',(string)$aid],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($p))throw new RuntimeException('worker start failed');
    fclose($pipes[0]);$procs[]=[$p,$pipes];
}
$res=[];
foreach($procs as [$p,$pipes]){$res[]=trim(stream_get_contents($pipes[1]));$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException('worker failed '.$err);}
check(count($res)===2&&$res[0]!==''&&$res[0]===$res[1],'independent sessions same version');
check((int)$db->query("SELECT COUNT(*) FROM video_versions WHERE version_key='race-version'")->fetchColumn()===1,'one concurrent version');
check((int)$db->query("SELECT COUNT(*) FROM video_version_products p JOIN video_versions v ON v.id=p.version_id WHERE v.version_key='race-version'")->fetchColumn()===1,'one concurrent product link');
foreach(['video_content','video_versions'] as $table)check((int)$db->query("SELECT COUNT(*) FROM $table WHERE state<>'draft'")->fetchColumn()===0,$table.' no publication');
check((int)$db->query("SELECT COUNT(*) FROM video_review_requests WHERE state<>'pending_review'")->fetchColumn()===0,'no approval');
check(snapshot($db,$protected)===$before,'no commerce, reward, role or tracking changes');
echo "Video drafts real MySQL: $checks checks passed (version metadata, product scope, review, rollback, concurrent replay, no publication)\n";
