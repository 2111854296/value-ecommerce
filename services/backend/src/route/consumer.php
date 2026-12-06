<?php
declare(strict_types=1);

use think\facade\Route;

require_once dirname(__DIR__) . '/app/consumer/HealthController.php';

Route::get('api/app/v1/health', static function (\think\Request $request) {
    return \app\consumer\HealthController::show($request);
});
