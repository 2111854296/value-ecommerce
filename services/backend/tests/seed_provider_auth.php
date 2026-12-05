<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci')exit(1);
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$action=$argv[1]??'seed';
if($action==='move-region-a'){$db->exec('UPDATE provider_regions SET provider_id=404 WHERE provider_id=401 AND region_id=401');exit;}
if($action==='restore-region-a'){$db->exec('UPDATE provider_regions SET provider_id=401 WHERE provider_id=404 AND region_id=401');exit;}
if($action==='add-region-pages'){
 $db->beginTransaction();
 $region=$db->prepare('INSERT INTO regions(id,code,name,level) VALUES (?,?,?,1)');
 $assign=$db->prepare('INSERT INTO provider_regions(provider_id,region_id) VALUES (401,?)');
 for($i=410;$i<=421;$i++){
  $region->execute([$i,'CI-PW-PAGE-'.$i,'CI-PW-Long-'.str_repeat('X',88).'-'.$i]);
  $assign->execute([$i]);
 }
 $db->commit();exit;
}
if($action==='disable-b'){$db->exec('UPDATE service_providers SET status=0 WHERE id=402');exit;}
if($action==='revoke-a'){$db->exec('UPDATE user_roles SET role_id=102 WHERE user_id=401 AND role_id=401');exit;}
if($action!=='seed')exit(1);
$db->exec("INSERT INTO users(id,public_id) VALUES (401,'ci-provider-a'),(402,'ci-provider-b'),(403,'ci-provider-disabled'),(404,'ci-provider-no-role'),(405,'ci-role-no-provider'),(406,'ci-provider-test-merchant')");
$db->exec("INSERT INTO roles(id,code,scope) VALUES (401,'provider-owner','provider')");
$db->exec("INSERT INTO user_roles(user_id,role_id) VALUES (401,401),(402,401),(403,401),(405,401)");
$db->exec("INSERT INTO service_providers(id,user_id,status) VALUES (401,401,1),(402,402,1),(403,403,0),(404,404,1)");
$db->exec("INSERT INTO regions(id,code,name,level) VALUES (401,'CI-PW-A','Provider Region A',1),(402,'CI-PW-B','Provider Region B',1),(403,'CI-PW-C','Provider Region C',1)");
// Region B is a child of A but assigned only to provider B.
$db->exec("UPDATE regions SET parent_id=401 WHERE id=402");
$db->exec("INSERT INTO provider_regions(provider_id,region_id) VALUES (401,401),(402,402),(403,403)");
$db->exec("INSERT INTO teams(id,provider_id,parent_id,name) VALUES (401,401,NULL,'Provider Team A'),(402,401,401,'Provider Team A Child'),(403,402,NULL,'Provider Team B'),(404,403,NULL,'Provider Team C')");
$db->exec("INSERT INTO team_members(provider_id,team_id,user_id) VALUES (401,401,401),(401,401,406),(401,402,401),(403,404,403)");
$db->exec("INSERT INTO merchant_members(merchant_id,user_id,role_id) VALUES (101,406,102)");
$st=$db->prepare('INSERT INTO auth_credentials(user_id,login_name,password_hash) VALUES (?,?,?)');
foreach([401=>'provider-a',402=>'provider-b',403=>'provider-disabled',404=>'provider-no-role',405=>'role-no-provider',406=>'provider-test-merchant'] as $id=>$name)$st->execute([$id,$name,password_hash(getenv('VALUE_CI_PASSWORD'),PASSWORD_BCRYPT,['cost'=>10])]);
