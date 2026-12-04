<?php
declare(strict_types=1);
use app\VideoDraftService as V;
if(PHP_SAPI!=='cli'||getenv('VALUE_DB_NAME')!=='value_ecommerce_ci')exit(1);
require dirname(__DIR__).'/src/app/VideoDraftService.php';
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$hash=hash('sha256','CI synthetic video read fixture');
$a=(int)V::content($db,101,101,102,'merchant','ci-read-video-a')['id'];
$b=(int)V::content($db,101,102,104,'creator','ci-read-video-b')['id'];
$av=(int)V::version($db,101,101,$a,'ci-read-v1','CI Read Video A',$hash,[101])['id'];
V::version($db,101,101,$a,'ci-read-v2','CI Read Video A2',$hash,[]);
$bv=(int)V::version($db,101,102,$b,'ci-read-v1','CI Read Video B',$hash,[102])['id'];
V::review($db,101,101,$av,'ci-read-video-review-a');
V::review($db,101,102,$bv,'ci-read-video-review-b');
