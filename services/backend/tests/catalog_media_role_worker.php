<?php
declare(strict_types=1);
use app\CatalogMediaRoleOperation as Operation;
foreach (['CatalogImageUpload','CatalogDraftInput','CatalogMediaRoleCandidate','CatalogMediaRoleOperation'] as $class) require dirname(__DIR__).'/src/app/'.$class.'.php';
if (PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci'||getenv('RUNNER_ENVIRONMENT')!=='github-hosted'||getenv('VALUE_CI_USE_V2')!=='1'||$argc!==8) exit(1);
[, $actor,$draft,$revision,$hash,$key,$ready,$session]=$argv;
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec('SET SESSION innodb_lock_wait_timeout=15');
file_put_contents($ready,'ready');
echo json_encode(Operation::execute($db,$actor,'101','101',$draft,$revision,$hash,$key,static fn(array $context): bool => true,$session),JSON_THROW_ON_ERROR);
