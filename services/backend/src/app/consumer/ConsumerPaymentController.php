<?php
declare(strict_types=1);

namespace app\consumer;

use think\Request;
use think\Response;

/** Payment is unavailable until A provides an approved payment contract. */
final class ConsumerPaymentController
{
    private static function unavailable(): Response
    {
        return json(['code' => 'CAPABILITY_DISABLED', 'message' => 'CAPABILITY_DISABLED'], 503)
            ->header(['Cache-Control' => 'no-store']);
    }

    public static function preview(Request $request): Response
    {
        return self::unavailable();
    }

    public static function selectMethod(Request $request): Response
    {
        return self::unavailable();
    }

    public static function result(Request $request): Response
    {
        return self::unavailable();
    }

    public static function attempt(Request $request): Response
    {
        return self::unavailable();
    }
}
