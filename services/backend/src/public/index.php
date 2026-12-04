<?php
declare(strict_types=1);
require dirname(__DIR__) . '/vendor/autoload.php';
$app = new \think\App(dirname(__DIR__));
$http = $app->http;
$response = $http->run();
$response->send();
$http->end($response);
