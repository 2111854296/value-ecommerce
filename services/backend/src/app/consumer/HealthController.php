<?php
declare(strict_types=1);

namespace app\consumer;

use think\Response;
use think\Request;

final class HealthController
{
    public static function show(Request $request): Response
    {
        if ($request->get(false) !== []) {
            return json([
                'code' => 'VALIDATION_ERROR',
                'message' => 'VALIDATION_ERROR',
            ], 422)->header(['Cache-Control' => 'no-store']);
        }

        return json([
            'data' => [
                'status' => 'ok',
                'service' => 'consumer-api',
            ],
        ])->header(['Cache-Control' => 'no-store']);
    }
}
