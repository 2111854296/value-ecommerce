<?php
declare(strict_types=1);
use app\ReconciliationDraftService as R;
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci')exit(1);
require dirname(__DIR__).'/src/app/ReconciliationDraftService.php';
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$hash=hash('sha256','CI synthetic unverified reconciliation');
R::record($db,101,101,101,'ci-recon-read-a','25.00',$hash);
R::record($db,101,101,101,'ci-recon-read-zero','0.00',$hash);
R::record($db,101,102,102,'ci-recon-read-b','31.49',$hash);
