<?php
declare(strict_types=1);
use think\facade\Route;
Route::get('api/v1/health', function () {
    return json(['data' => ['status' => 'ok', 'service' => 'value-ecommerce-api']]);
});
Route::miss(function () {
    return json(['code' => 'NOT_FOUND', 'message' => 'Route not found'], 404);
});
