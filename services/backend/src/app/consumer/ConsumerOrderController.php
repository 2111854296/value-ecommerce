<?php
declare(strict_types=1);

namespace app\consumer;

use think\Request;
use think\Response;

final class ConsumerOrderController
{
    public static function listing(Request $request): Response
    {
        return ConsumerOrderService::listing($request);
    }

    public static function detail(Request $request): Response
    {
        return ConsumerOrderService::detail($request);
    }
}
