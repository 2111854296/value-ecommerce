<?php
declare(strict_types=1);
use app\ReviewDraftService as R;
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci')exit(1);
require dirname(__DIR__).'/src/app/ReviewDraftService.php';
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->exec("INSERT INTO regions(id,parent_id,code,name,level) VALUES (301,NULL,'CI-R-A','CI Region A',1),(302,301,'CI-R-B','CI Region B',2)");
$db->exec("INSERT INTO service_providers(id,user_id,status) VALUES (301,102,1),(302,103,0)");
$db->exec("INSERT INTO provider_regions(provider_id,region_id) VALUES (301,301),(302,302)");
$db->exec("INSERT INTO teams(id,provider_id,parent_id,name) VALUES (301,301,NULL,'CI Team A'),(302,301,301,'CI Team Child'),(303,302,NULL,'CI Team B')");
$db->exec("INSERT INTO team_members(provider_id,team_id,user_id) VALUES (301,301,104),(302,303,105)");
$v=(int)R::rankVersion($db,101,'ci-read-rank',array_map(fn($i)=>'CI Read Rank '.$i,range(1,8)))['id'];
R::promotion($db,101,104,$v,2,'ci-read-promotion');
$a=(int)R::concession($db,101,101,'ci-concession-a')['id'];
$b=(int)R::concession($db,101,102,'ci-concession-b')['id'];
R::tip($db,101,101,101,$a,'ci-read-tip-a');
R::tip($db,101,102,102,$b,'ci-read-tip-b');
