<?php
// Synthetic preview fixtures only. Never create credentials, real payments or production records.
declare(strict_types=1);
const BASE=600000;
$stage='scope'; $db=null;
function requireTrue(bool $ok): void { if (!$ok) throw new RuntimeException('Fixture check failed'); }
function add(array &$rows,string $table,array $fields,bool $withId=true): int {
    $id=BASE+count($rows[$table]??[])+1;
    $rows[$table][]=$withId?['id'=>$id]+$fields:$fields;
    return $id;
}
function q(PDO $db,string $sql,array $args=[]): PDOStatement {
    $s=$db->prepare($sql); $s->execute($args); return $s;
}
function dateAt(int $i): string { return gmdate('Y-m-d H:i:s', time()-($i%30)*86400-($i%24)*3600); }
function keyAt(string $kind,int $i): string { return sprintf('DEMO-%s-%04d',$kind,$i); }
function hashAt(string $key): string { return hash('sha256','synthetic fixture v1 '.$key); }
function money(int $cents): string { return sprintf('%d.%02d',intdiv($cents,100),$cents%100); }
try {
    $ci=($argv[1]??'')==='--ci';
    $name=$ci?'value_ecommerce_ci':'value_ecommerce_preview';
    requireTrue(PHP_SAPI==='cli' && getenv('VALUE_DB_HOST')==='127.0.0.1' && getenv('VALUE_DB_NAME')===$name && getenv('VALUE_DB_USER')==='preview_app');
    $port=(string)getenv('VALUE_DB_PORT');
    requireTrue(ctype_digit($port) && ($ci?getenv('RUNNER_ENVIRONMENT')==='github-hosted':$port==='18766'));
    if (!$ci) {
        $base=getenv('HOME').'/.local/share/value-ecommerce-admin-preview';
        requireTrue(!is_link($base) && is_file($base.'/.value-ecommerce-managed') && trim((string)file_get_contents($base.'/release/REVISION'))==='2f8c532b2d8d82d502b2d9cb8e78329d250c81a8');
    }
    $db=new PDO("mysql:host=127.0.0.1;port=$port;dbname=$name;charset=utf8mb4",'preview_app',(string)getenv('VALUE_DB_PASSWORD'),[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>8]);
    requireTrue($db->query('SELECT DATABASE()')->fetchColumn()===$name);
    requireTrue(str_starts_with((string)$db->query('SELECT VERSION()')->fetchColumn(),'5.7.'));
    requireTrue((int)q($db,'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=?',[$name])->fetchColumn()===48);
    requireTrue((int)q($db,"SELECT COUNT(*) FROM users u JOIN auth_credentials c ON c.user_id=u.id JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE u.id=1 AND u.public_id='preview-admin' AND c.login_name='admin' AND r.code='platform-admin' AND r.scope='platform'")->fetchColumn()===1);
    $stage='generate'; $rows=[]; $u=[];$m=[];$s=[];$p=[];$sku=[];$prices=[];$orders=[];$amounts=[];$va=[];$regions=[];
    // All identifiers belong to a reserved, explicit synthetic namespace.
    for($i=1;$i<=240;$i++) $u[$i]=add($rows,'users',['public_id'=>keyAt('U',$i),'status'=>$i%23===0?0:1,'created_at'=>dateAt($i)]);
    $actor=$u[1]; // synthetic record, not the real administrator
    $shops=['社区便利','鲜果生鲜','家居生活','数码优选','运动健康','茶饮零食','美妆日用','母婴用品'];
    $goods=['精选水果','家庭清洁套装','便携水杯','原味坚果','家用收纳盒','运动毛巾','充电线','生活纸品','洗护组合','茶饮礼盒'];
    for($i=1;$i<=24;$i++){
        $m[$i]=add($rows,'merchants',['public_id'=>keyAt('M',$i),'name'=>'测试·'.$shops[($i-1)%8].sprintf('%02d',$i),'status'=>$i%11===0?0:1,'created_at'=>dateAt($i)]);
        for($j=1;$j<=2;$j++) $s[$i][$j]=add($rows,'stores',['merchant_id'=>$m[$i],'name'=>'测试·'.$shops[($i-1)%8].sprintf('%02d-%s店',$i,$j===1?'中心':'社区'),'status'=>1]);
        $cat=add($rows,'product_categories',['merchant_id'=>$m[$i],'parent_id'=>null,'name'=>'测试·'.$shops[($i-1)%8]]);
        for($j=1;$j<=5;$j++){
            $g=($i-1)*5+$j;
            $p[$g]=add($rows,'products',['merchant_id'=>$m[$i],'category_id'=>$cat,'name'=>'测试·'.$goods[($g-1)%10].sprintf(' %03d',$g),'status'=>$g%13===0?0:1]);
            for($k=1;$k<=2;$k++){
                $v=($g-1)*2+$k;$prices[$v]=990+($v*379)%15000;
                $sku[$v]=add($rows,'product_skus',['merchant_id'=>$m[$i],'product_id'=>$p[$g],'sku_code'=>keyAt('SKU',$v),'price'=>money($prices[$v])]);
                for($l=1;$l<=2;$l++) add($rows,'inventory',['merchant_id'=>$m[$i],'store_id'=>$s[$i][$l],'sku_id'=>$sku[$v],'quantity'=>($v*17+$l*23)%300,'reserved_quantity'=>0],false);
            }
        }
        for($j=1;$j<=15;$j++){
            $o=($i-1)*15+$j;$v=($i-1)*10+($j-1)%10+1;$qty=($j-1)%4+1;
            $amounts[$o]=money($prices[$v]*$qty);$buyer=$u[($o-1)%200+1];
            $orders[$o]=add($rows,'orders',['merchant_id'=>$m[$i],'store_id'=>$s[$i][($j-1)%2+1],'buyer_id'=>$buyer,'public_id'=>keyAt('O',$o),'idempotency_key'=>keyAt('ORDER-DRAFT',$o),'status'=>'draft','total_amount'=>$amounts[$o],'created_at'=>dateAt($o)]);
            add($rows,'order_items',['merchant_id'=>$m[$i],'order_id'=>$orders[$o],'sku_id'=>$sku[$v],'sku_name_snapshot'=>'测试·'.$goods[(intdiv($v-1,2))%10].' '.$v,'quantity'=>$qty,'unit_price'=>money($prices[$v])]);
            add($rows,'order_status_events',['merchant_id'=>$m[$i],'order_id'=>$orders[$o],'actor_user_id'=>$buyer,'event_key'=>keyAt('ORDER-INIT',$o),'from_status'=>null,'to_status'=>'draft','created_at'=>dateAt($o)]);
        }
    }
    for($i=1;$i<=18;$i++) $regions[$i]=add($rows,'regions',['parent_id'=>$i<=6?null:$regions[($i-7)%6+1],'code'=>keyAt('REGION',$i),'name'=>sprintf('测试·%s区域%02d',$i<=6?'中心':'社区',$i),'level'=>$i<=6?1:2]);
    for($i=1;$i<=12;$i++){
        $provider=add($rows,'service_providers',['user_id'=>$u[200+$i],'status'=>$i%5===0?0:1]);
        add($rows,'provider_regions',['provider_id'=>$provider,'region_id'=>$regions[$i]],false);
        add($rows,'provider_regions',['provider_id'=>$provider,'region_id'=>$regions[($i+5)%18+1]],false);
        $parent=null;
        for($j=1;$j<=3;$j++){
            $team=add($rows,'teams',['provider_id'=>$provider,'parent_id'=>$parent,'name'=>sprintf('测试·运营团队%02d-%d',$i,$j)]);
            if($j===1)$parent=$team;
            for($k=1;$k<=4;$k++) add($rows,'team_members',['provider_id'=>$provider,'team_id'=>$team,'user_id'=>$u[(($i-1)*12+($j-1)*4+$k-1)%240+1]],false);
        }
    }
    for($i=1;$i<=264;$i++){
        $owner=['user_id'=>$i<=240?$u[$i]:null,'merchant_id'=>$i>240?$m[$i-240]:null];
        $first=50+($i*13)%600;$second=10+($i*7)%100;
        $a=add($rows,'contribution_accounts',$owner+['balance_units'=>$first+$second,'revision'=>2,'created_at'=>dateAt($i)]);
        add($rows,'contribution_entries',['account_id'=>$a,'revision'=>1,'event_key'=>keyAt('LEDGER-A',$i),'actor_user_id'=>$actor,'delta_units'=>$first,'before_units'=>0,'after_units'=>$first,'created_at'=>dateAt($i)]);
        add($rows,'contribution_entries',['account_id'=>$a,'revision'=>2,'event_key'=>keyAt('LEDGER-B',$i),'actor_user_id'=>$actor,'delta_units'=>$second,'before_units'=>$first,'after_units'=>$first+$second,'created_at'=>dateAt($i)]);
        $va[$i]=add($rows,'voucher_accounts',$owner+['balance_units'=>0,'created_at'=>dateAt($i)]);
    }
    for($i=1;$i<=12;$i++){
        $batch=add($rows,'voucher_dispatch_batches',['batch_key'=>keyAt('VOUCHER-BATCH',$i),'actor_user_id'=>$actor,'planned_units'=>60,'allocated_units'=>60,'state'=>'draft','created_at'=>dateAt($i)]);
        for($j=1;$j<=6;$j++) add($rows,'voucher_lifecycle_intents',['account_id'=>$va[($i-1)*6+$j],'batch_id'=>$batch,'event_key'=>keyAt('VOUCHER-PLAN',($i-1)*6+$j),'actor_user_id'=>$actor,'event_kind'=>'dispatch','planned_units'=>10,'state'=>'draft','created_at'=>dateAt($i)]);
    }
    for($i=1;$i<=3;$i++){
        $version=add($rows,'rank_config_versions',['version_key'=>keyAt('RANK',$i),'actor_user_id'=>$actor,'config_hash'=>hashAt('rank'.$i),'state'=>'draft','created_at'=>dateAt($i)]);
        for($j=1;$j<=8;$j++) add($rows,'rank_definitions',['version_id'=>$version,'ordinal'=>$j,'label'=>'测试·职级 '.$j],false);
        for($j=1;$j<=16;$j++) add($rows,'rank_review_requests',['user_id'=>$u[($i-1)*16+$j],'actor_user_id'=>$actor,'version_id'=>$version,'target_ordinal'=>($j-1)%8+1,'request_key'=>keyAt('RANK-REVIEW',($i-1)*16+$j),'state'=>'draft','created_at'=>dateAt($j)]);
    }
    for($i=1;$i<=12;$i++){
        $t=add($rows,'task_definitions',['task_key'=>keyAt('TASK',$i),'actor_user_id'=>$actor,'kind'=>'checkin','title'=>sprintf('测试·每日签到任务%02d',$i),'state'=>'draft','created_at'=>dateAt($i)]);
        for($j=1;$j<=8;$j++) add($rows,'task_submissions',['task_id'=>$t,'user_id'=>$u[($i-1)*8+$j],'actor_user_id'=>$actor,'event_key'=>keyAt('TASK-REPORT',($i-1)*8+$j),'evidence_hash'=>hashAt("task-$i-$j"),'state'=>'unverified','created_at'=>dateAt($j)]);
    }
    $placements=[];
    for($i=1;$i<=6;$i++)$placements[$i]=add($rows,'ad_placements',['placement_key'=>keyAt('AD-PLACE',$i),'title'=>sprintf('测试·广告位%02d',$i),'actor_user_id'=>$actor,'state'=>'draft','created_at'=>dateAt($i)]);
    for($i=1;$i<=24;$i++){
        $mid=$m[$i];$merchantActor=$u[160+$i];$v=($i-1)*10+1;
        $supplier=add($rows,'supply_suppliers',['merchant_id'=>$mid,'actor_user_id'=>$merchantActor,'supplier_key'=>keyAt('SUPPLIER',$i),'name'=>sprintf('测试·集采供应商%02d',$i),'state'=>'draft','created_at'=>dateAt($i)]);
        add($rows,'supply_audit_events',['merchant_id'=>$mid,'supplier_id'=>$supplier,'actor_user_id'=>$merchantActor,'operation'=>'supplier_create','event_key'=>keyAt('SUPPLIER',$i),'created_at'=>dateAt($i)]);
        for($j=0;$j<2;$j++){
            $external=keyAt('EXT-SKU',$v+$j);
            add($rows,'supply_sku_mappings',['merchant_id'=>$mid,'supplier_id'=>$supplier,'sku_id'=>$sku[$v+$j],'actor_user_id'=>$merchantActor,'external_sku_key'=>$external,'created_at'=>dateAt($i)]);
            add($rows,'supply_audit_events',['merchant_id'=>$mid,'supplier_id'=>$supplier,'actor_user_id'=>$merchantActor,'operation'=>'sku_map','event_key'=>$external,'created_at'=>dateAt($i)]);
        }
        add($rows,'supply_sync_drafts',['merchant_id'=>$mid,'supplier_id'=>$supplier,'actor_user_id'=>$merchantActor,'request_key'=>keyAt('SYNC',$i),'input_hash'=>hashAt('sync'.$i),'state'=>'draft','created_at'=>dateAt($i)]);
        add($rows,'supply_audit_events',['merchant_id'=>$mid,'supplier_id'=>$supplier,'actor_user_id'=>$merchantActor,'operation'=>'sync_draft','event_key'=>keyAt('SYNC',$i),'created_at'=>dateAt($i)]);
        for($j=1;$j<=2;$j++){
            $n=($i-1)*2+$j;
            $ad=add($rows,'ad_content_drafts',['merchant_id'=>$mid,'placement_id'=>$placements[($n-1)%6+1],'actor_user_id'=>$merchantActor,'version_key'=>keyAt('AD',$n),'title'=>'测试·'.$shops[($i-1)%8].sprintf('活动%02d',$n),'content_hash'=>hashAt('ad'.$n),'state'=>'draft','created_at'=>dateAt($n)]);
            add($rows,'ad_review_requests',['merchant_id'=>$mid,'content_id'=>$ad,'actor_user_id'=>$merchantActor,'request_key'=>keyAt('AD-REVIEW',$n),'state'=>'pending_review','created_at'=>dateAt($n)]);
            for($k=1;$k<=3;$k++)add($rows,'ad_view_reports',['merchant_id'=>$mid,'content_id'=>$ad,'user_id'=>$u[($n-1)*3+$k],'actor_user_id'=>$actor,'event_key'=>keyAt('AD-REPORT',($n-1)*3+$k),'evidence_hash'=>hashAt("ad-report-$n-$k"),'state'=>'unverified','created_at'=>dateAt($n)]);
            $video=add($rows,'video_content',['merchant_id'=>$mid,'creator_user_id'=>$merchantActor,'actor_user_id'=>$merchantActor,'content_key'=>keyAt('VIDEO',$n),'creator_kind'=>$j===1?'merchant':'creator','state'=>'draft','created_at'=>dateAt($n)]);
            for($k=1;$k<=2;$k++){
                $vn=($n-1)*2+$k;
                $vid=add($rows,'video_versions',['merchant_id'=>$mid,'video_id'=>$video,'actor_user_id'=>$merchantActor,'version_key'=>keyAt('VIDEO-VERSION',$vn),'title'=>'测试·'.$shops[($i-1)%8].sprintf('商品介绍%02d-V%d',$n,$k),'content_hash'=>hashAt('video'.$vn),'state'=>'draft','created_at'=>dateAt($n)]);
                add($rows,'video_version_products',['merchant_id'=>$mid,'version_id'=>$vid,'product_id'=>$p[($i-1)*5+$j]],false);
                if($k===2)add($rows,'video_review_requests',['merchant_id'=>$mid,'version_id'=>$vid,'actor_user_id'=>$merchantActor,'request_key'=>keyAt('VIDEO-REVIEW',$n),'state'=>'pending_review','created_at'=>dateAt($n)]);
            }
        }
        for($j=1;$j<=3;$j++){
            $n=($i-1)*3+$j;$o=($i-1)*15+$j;
            $case=add($rows,'risk_review_cases',['merchant_id'=>$mid,'order_id'=>$orders[$o],'actor_user_id'=>$actor,'case_key'=>keyAt('RISK',$n),'category'=>['manual_check','data_inconsistency','reported_issue'][$j-1],'evidence_hash'=>hashAt('risk'.$n),'state'=>['pending','in_review','closed'][$j-1],'revision'=>$j-1,'created_at'=>dateAt($n)]);
            if($j>=2)add($rows,'risk_case_events',['merchant_id'=>$mid,'case_id'=>$case,'actor_user_id'=>$actor,'event_key'=>keyAt('RISK-START',$n),'revision'=>1,'from_state'=>'pending','to_state'=>'in_review','reason_code'=>'manual_triage','created_at'=>dateAt($n)]);
            if($j===3)add($rows,'risk_case_events',['merchant_id'=>$mid,'case_id'=>$case,'actor_user_id'=>$actor,'event_key'=>keyAt('RISK-CLOSE',$n),'revision'=>2,'from_state'=>'in_review','to_state'=>'closed','reason_code'=>'record_complete','created_at'=>dateAt($n)]);
            add($rows,'reconciliation_drafts',['merchant_id'=>$mid,'order_id'=>$orders[$o],'actor_user_id'=>$actor,'request_key'=>keyAt('RECON',$n),'evidence_hash'=>hashAt('recon'.$n),'order_amount_snapshot'=>$amounts[$o],'reported_amount'=>$amounts[$o],'state'=>'draft','created_at'=>dateAt($n)]);
        }
    }
    // Grouped table insertion order is dependency order (foreign keys remain enforced).
    $ordered=['users','merchants','stores','product_categories','products','product_skus','inventory','orders','order_items','order_status_events','regions','service_providers','provider_regions','teams','team_members','contribution_accounts','contribution_entries','voucher_accounts','voucher_dispatch_batches','voucher_lifecycle_intents','rank_config_versions','rank_definitions','rank_review_requests','task_definitions','task_submissions','ad_placements','ad_content_drafts','ad_review_requests','ad_view_reports','supply_suppliers','supply_sku_mappings','supply_sync_drafts','supply_audit_events','video_content','video_versions','video_version_products','video_review_requests','risk_review_cases','risk_case_events','reconciliation_drafts'];
    requireTrue(count($ordered)===count($rows));
    $stage='preflight';
    $db->beginTransaction();
    // No overwrite, no INSERT IGNORE, no DROP/TRUNCATE, no disabled FK checks.
    $sentinel=q($db,"SELECT public_id FROM users WHERE id=? FOR UPDATE",[BASE+1])->fetchColumn();
    $already=$sentinel===keyAt('U',1);
    requireTrue($sentinel===false||$already);
    foreach($ordered as $table){
        $field=array_key_first($rows[$table][0]);$values=array_column($rows[$table],$field);
        $n=(int)q($db,"SELECT COUNT(*) FROM ".$table." WHERE ".$field." BETWEEN ? AND ?",[min($values),max($values)])->fetchColumn();
        requireTrue($n===($already?count($rows[$table]):0));
    }
    if(!$already){
        foreach($ordered as $table){
            $stage='insert-'.$table;
            $columns=array_keys($rows[$table][0]);
            $sql='INSERT INTO '.$table.' ('.implode(',',$columns).') VALUES ('.implode(',',array_fill(0,count($columns),'?')).')';
            $stmt=$db->prepare($sql);
            foreach($rows[$table] as $row){requireTrue(array_keys($row)===$columns);$stmt->execute(array_values($row));requireTrue($stmt->rowCount()===1);}
        }
    }
    $stage='verify';
    foreach($ordered as $table){
        $field=array_key_first($rows[$table][0]);$values=array_column($rows[$table],$field);
        requireTrue((int)q($db,"SELECT COUNT(*) FROM ".$table." WHERE ".$field." BETWEEN ? AND ?",[min($values),max($values)])->fetchColumn()===count($rows[$table]));
    }
    requireTrue((int)q($db,'SELECT COUNT(*) FROM auth_credentials WHERE user_id BETWEEN ? AND ?',[BASE+1,BASE+240])->fetchColumn()===0);
    requireTrue((int)q($db,'SELECT COUNT(*) FROM user_roles WHERE user_id BETWEEN ? AND ?',[BASE+1,BASE+240])->fetchColumn()===0);
    requireTrue((int)q($db,"SELECT COUNT(*) FROM orders o JOIN (SELECT order_id,SUM(quantity*unit_price) total FROM order_items GROUP BY order_id) i ON i.order_id=o.id WHERE o.id BETWEEN ? AND ? AND o.total_amount=i.total AND o.status='draft'",[BASE+1,BASE+360])->fetchColumn()===360);
    requireTrue((int)q($db,'SELECT COUNT(*) FROM contribution_accounts a JOIN contribution_entries e ON e.account_id=a.id AND e.revision=a.revision WHERE a.id BETWEEN ? AND ? AND a.balance_units=e.after_units',[BASE+1,BASE+264])->fetchColumn()===264);
    requireTrue((int)q($db,'SELECT COUNT(*) FROM voucher_dispatch_batches b JOIN (SELECT batch_id,SUM(planned_units) planned FROM voucher_lifecycle_intents GROUP BY batch_id) i ON i.batch_id=b.id WHERE b.id BETWEEN ? AND ? AND b.allocated_units=i.planned AND b.planned_units>=b.allocated_units',[BASE+1,BASE+12])->fetchColumn()===12);
    $db->commit();
    echo ($already?'Existing fixture verified; no rows inserted':'Synthetic fixture committed')."\n";
    foreach($ordered as $table)echo $table.'='.count($rows[$table])."\n";
    echo 'total_rows='.array_sum(array_map('count',$rows))."; tables=".count($ordered)."\n";
} catch(Throwable $e){
    if($db instanceof PDO && $db->inTransaction())$db->rollBack();
    fwrite(STDERR,'Synthetic seed stopped at '.$stage."; no error details or credential values logged.\n");
    exit(1);
}
