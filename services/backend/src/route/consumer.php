<?php
declare(strict_types=1);

use think\facade\Route;

require_once dirname(__DIR__) . '/app/consumer/HealthController.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerSessionPolicy.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerAuthRateLimiter.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerAuthService.php';
require_once dirname(__DIR__) . '/app/consumer/ConsumerAuthController.php';

Route::get('api/app/v1/health', static function (\think\Request $request) {
    return \app\consumer\HealthController::show($request);
});
Route::post('api/app/v1/auth/register', static fn (\think\Request $request) => \app\consumer\ConsumerAuthController::register($request));
Route::post('api/app/v1/auth/login', static fn (\think\Request $request) => \app\consumer\ConsumerAuthController::login($request));
Route::get('api/app/v1/auth/me', static fn (\think\Request $request) => \app\consumer\ConsumerAuthController::me($request));
Route::post('api/app/v1/auth/logout', static fn (\think\Request $request) => \app\consumer\ConsumerAuthController::logout($request));
