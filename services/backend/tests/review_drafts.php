<?php
declare(strict_types=1);
use app\ReviewDraftService as R;
require dirname(__DIR__).'/src/app/ReviewDraftService.php';
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci')exit(1);
function conn():PDO{return new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);}
$db=conn();$checks=0;
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('Failed: '.$label);$checks++;echo "PASS $label\n";}
function reject(callable $fn,string $code):void{try{$fn();}catch(DomainException $e){check($e->getMessage()===$code,$code);return;}throw new RuntimeException('Expected '.$code);}
function snapshot(PDO $db,array $tables):array{$r=[];foreach($tables as $t)$r[$t]=$db->query("SELECT * FROM $t ORDER BY 1,2")->fetchAll();return $r;}
$protected=['contribution_accounts','contribution_entries','voucher_accounts','voucher_dispatch_batches','voucher_lifecycle_intents','orders','order_status_events','inventory','user_roles','merchant_members'];
$before=snapshot($db,$protected);
$tables=['rank_config_versions','rank_definitions','rank_review_requests','merchant_concession_drafts','merchant_tip_intents'];
$labels=array_map(fn($n)=>'CI rank '.$n,range(1,8));
$version=R::rankVersion($db,101,'rank-v1',$labels);$v=(int)$version['id'];
check($version['state']==='draft','version draft');
check((int)$db->query('SELECT COUNT(*) FROM rank_definitions')->fetchColumn()===8,'eight ordered definitions');
$after=snapshot($db,$tables);
check(R::rankVersion($db,101,'rank-v1',$labels)===$version&&snapshot($db,$tables)===$after,'version replay');
reject(fn()=>R::rankVersion($db,101,'rank-v1',array_reverse($labels)),'IDEMPOTENCY_CONFLICT');
reject(fn()=>R::rankVersion($db,102,'rank-v1',$labels),'IDEMPOTENCY_CONFLICT');
reject(fn()=>R::rankVersion($db,101,'short',array_slice($labels,0,7)),'INVALID_RANKS');
reject(fn()=>R::rankVersion($db,101,'duplicate',array_fill(0,8,'CI same')),'INVALID_RANKS');
reject(fn()=>R::rankVersion($db,103,'inactive',$labels),'INACTIVE_ACTOR');
check(snapshot($db,$tables)===$after,'rejected versions no partial rows');
$v2=(int)R::rankVersion($db,101,'rank-v2',array_reverse($labels))['id'];
check($v2!==$v&&(int)$db->query('SELECT COUNT(*) FROM rank_definitions')->fetchColumn()===16,'independent version snapshot');
$req=R::promotion($db,101,104,$v,2,'review-a');
check($req['state']==='draft'&&R::promotion($db,101,104,$v,2,'review-a')===$req,'promotion review draft idempotent');
reject(fn()=>R::promotion($db,101,104,$v2,2,'review-a'),'IDEMPOTENCY_CONFLICT');
reject(fn()=>R::promotion($db,101,104,$v,3,'review-a'),'IDEMPOTENCY_CONFLICT');
reject(fn()=>R::promotion($db,101,104,99999,2,'missing-rank'),'INVALID_RANK');
reject(fn()=>R::promotion($db,101,104,$v,9,'bad-ordinal'),'INVALID_DRAFT');
reject(fn()=>R::promotion($db,101,103,$v,2,'disabled'),'INACTIVE_SUBJECT');
$a=R::concession($db,101,101,'config-v1');$b=R::concession($db,101,102,'config-v1');
check($a['id']!==$b['id']&&R::concession($db,101,101,'config-v1')===$a,'tenant-scoped config draft');
reject(fn()=>R::concession($db,102,101,'config-v1'),'IDEMPOTENCY_CONFLICT');
reject(fn()=>R::concession($db,101,99999,'missing-merchant'),'INVALID_MERCHANT');
$t=R::tip($db,101,101,101,(int)$a['id'],'tip-a');
check($t['state']==='draft'&&R::tip($db,101,101,101,(int)$a['id'],'tip-a')===$t,'tip intent replay');
reject(fn()=>R::tip($db,101,101,102,(int)$a['id'],'cross-order'),'ORDER_NOT_FOUND');
reject(fn()=>R::tip($db,101,101,101,(int)$b['id'],'cross-config'),'INVALID_CONFIG');
$a2=R::concession($db,101,101,'config-v2');
reject(fn()=>R::tip($db,101,101,101,(int)$a2['id'],'tip-a'),'IDEMPOTENCY_CONFLICT');
check(R::tip($db,101,102,102,(int)$b['id'],'tip-a')['id']!==$t['id'],'tip event key scoped to merchant');
check((int)$db->query('SELECT COUNT(*) FROM merchant_tip_intents')->fetchColumn()===2,'no extra tip records');
foreach(['rank_config_versions','rank_review_requests','merchant_concession_drafts','merchant_tip_intents'] as $table)check((int)$db->query("SELECT COUNT(*) FROM $table WHERE state<>'draft'")->fetchColumn()===0,$table.' no execution');
check(snapshot($db,$protected)===$before,'no role assignment, ledger, voucher, order or inventory mutation');
echo "Review drafts real MySQL: $checks checks passed (rank versions, review drafts, tenant references, replay, no execution)\n";
