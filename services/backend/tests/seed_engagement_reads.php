<?php
declare(strict_types=1);
use app\EngagementDraftService as E;
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci')exit(1);
require dirname(__DIR__).'/src/app/EngagementDraftService.php';
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$hash=hash('sha256','CI synthetic read fixture');
$t=(int)E::task($db,101,'ci-read-task','checkin','CI Task Read')['id'];
E::submission($db,101,104,$t,'ci-read-submission',$hash);
$p=(int)E::placement($db,101,'ci-read-placement','CI Placement Read')['id'];
$a=(int)E::content($db,101,101,$p,'ci-read-ad-a','CI Ad A',$hash)['id'];
$b=(int)E::content($db,101,102,$p,'ci-read-ad-b','CI Ad B',$hash)['id'];
E::review($db,101,101,$a,'ci-read-ad-review-a');
E::report($db,101,101,$a,104,'ci-read-view-a',$hash);
E::report($db,101,102,$b,104,'ci-read-view-b',$hash);
