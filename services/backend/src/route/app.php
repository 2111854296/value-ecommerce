<?php
declare(strict_types=1);
use think\facade\Route;
Route::get('api/v1/health', function () {
    return json(['data' => ['status' => 'ok', 'service' => 'value-ecommerce-api']]);
});
require_once dirname(__DIR__) . '/app/AuthApi.php';
Route::post('api/v1/auth/login', function (\think\Request $request) { return \app\AuthApi::login($request); });
Route::post('api/v1/auth/logout', function (\think\Request $request) { return \app\AuthApi::logout($request); });
Route::get('api/v1/auth/me', function (\think\Request $request) { return \app\AuthApi::read($request,'me'); });
Route::get('api/v1/admin/users', function (\think\Request $request) { return \app\AuthApi::read($request,'admin-users'); });
Route::get('api/v1/admin/merchants', function (\think\Request $request) { return \app\AuthApi::read($request,'admin-merchants'); });
Route::get('api/v1/merchant/stores', function (\think\Request $request) { return \app\AuthApi::read($request,'merchant-stores'); });
Route::get('api/v1/merchant/products', function (\think\Request $request) { return \app\AuthApi::read($request,'merchant-products'); });
Route::get('api/v1/admin/orders', function (\think\Request $request) { return \app\AuthApi::read($request,'admin-orders'); });
Route::get('api/v1/merchant/orders', function (\think\Request $request) { return \app\AuthApi::read($request,'merchant-orders'); });
Route::get('api/v1/admin/orders/detail', function (\think\Request $request) { return \app\AuthApi::read($request,'admin-orders',true); });
Route::get('api/v1/merchant/orders/detail', function (\think\Request $request) { return \app\AuthApi::read($request,'merchant-orders',true); });
Route::get('api/v1/admin/inventory', function (\think\Request $request) { return \app\AuthApi::read($request,'admin-inventory'); });
Route::get('api/v1/merchant/inventory', function (\think\Request $request) { return \app\AuthApi::read($request,'merchant-inventory'); });
Route::get('api/v1/admin/contribution-accounts', function (\think\Request $request) { return \app\AuthApi::read($request,'admin-contribution-accounts'); });
Route::get('api/v1/admin/contribution-entries', function (\think\Request $request) { return \app\AuthApi::read($request,'admin-contribution-entries'); });
Route::get('api/v1/admin/voucher-accounts', function (\think\Request $request) { return \app\AuthApi::read($request,'admin-voucher-accounts'); });
Route::get('api/v1/admin/voucher-intents', function (\think\Request $request) { return \app\AuthApi::read($request,'admin-voucher-intents'); });
Route::get('api/v1/admin/voucher-batches', function (\think\Request $request) { return \app\AuthApi::read($request,'admin-voucher-batches'); });
Route::get('api/v1/merchant/contribution-accounts', function (\think\Request $request) { return \app\AuthApi::read($request,'merchant-contribution-accounts'); });
Route::get('api/v1/merchant/contribution-entries', function (\think\Request $request) { return \app\AuthApi::read($request,'merchant-contribution-entries'); });
Route::get('api/v1/merchant/voucher-accounts', function (\think\Request $request) { return \app\AuthApi::read($request,'merchant-voucher-accounts'); });
Route::get('api/v1/merchant/voucher-intents', function (\think\Request $request) { return \app\AuthApi::read($request,'merchant-voucher-intents'); });
Route::get('api/v1/admin/providers', function (\think\Request $request) { return \app\AuthApi::read($request,'admin-providers'); });
Route::get('api/v1/admin/regions', function (\think\Request $request) { return \app\AuthApi::read($request,'admin-regions'); });
Route::get('api/v1/admin/teams', function (\think\Request $request) { return \app\AuthApi::read($request,'admin-teams'); });
Route::get('api/v1/admin/rank-definitions', function (\think\Request $request) { return \app\AuthApi::read($request,'admin-rank-definitions'); });
Route::get('api/v1/admin/rank-reviews', function (\think\Request $request) { return \app\AuthApi::read($request,'admin-rank-reviews'); });
Route::get('api/v1/merchant/concession-drafts', function (\think\Request $request) { return \app\AuthApi::read($request,'merchant-concession-drafts'); });
Route::get('api/v1/merchant/tip-intents', function (\think\Request $request) { return \app\AuthApi::read($request,'merchant-tip-intents'); });
Route::miss(function () {
    return json(['code' => 'NOT_FOUND', 'message' => 'Route not found'], 404);
});
