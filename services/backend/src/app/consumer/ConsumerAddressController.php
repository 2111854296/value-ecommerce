<?php
declare(strict_types=1);

namespace app\consumer;

use think\Request;
use think\Response;

final class ConsumerAddressController
{
    public static function listing(Request $request): Response
    {
        return ConsumerAddressService::listing($request);
    }

    public static function create(Request $request): Response
    {
        return ConsumerAddressService::create($request);
    }

    public static function update(Request $request): Response
    {
        return ConsumerAddressService::update($request);
    }

    public static function makeDefault(Request $request): Response
    {
        return ConsumerAddressService::makeDefault($request);
    }

    public static function archive(Request $request): Response
    {
        return ConsumerAddressService::archive($request);
    }
}
