<?php
declare(strict_types=1);

namespace app\consumer;

use think\Response;

final class HealthController
{
    public static function show(): Response
    {
        return json([
            'data' => [
                'status' => 'ok',
                'service' => 'consumer-api',
            ],
        ])->header(['Cache-Control' => 'no-store']);
    }
}
