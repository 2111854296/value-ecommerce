<?php
declare(strict_types=1);

namespace app\consumer;

use think\Request;
use think\Response;

final class ConsumerAuthController
{
    public static function register(Request $request): Response
    {
        return ConsumerAuthService::register($request);
    }

    public static function login(Request $request): Response
    {
        return ConsumerAuthService::login($request);
    }

    public static function me(Request $request): Response
    {
        return ConsumerAuthService::me($request);
    }

    public static function logout(Request $request): Response
    {
        return ConsumerAuthService::logout($request);
    }
}
