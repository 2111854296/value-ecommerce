<?php
declare(strict_types=1);
use app\RiskReviewService as R;
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci')exit(1);
require dirname(__DIR__).'/src/app/RiskReviewService.php';
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME'),getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$hash=hash('sha256','CI synthetic risk read fixture');
$a=(int)R::open($db,101,101,101,'ci-risk-read-a','manual_check',$hash)['id'];
R::move($db,101,101,$a,'ci-risk-start',0,'in_review','manual_triage');
R::move($db,101,101,$a,'ci-risk-close',1,'closed','record_complete');
R::open($db,101,102,102,'ci-risk-read-b','reported_issue',$hash);
