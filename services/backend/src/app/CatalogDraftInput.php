<?php
declare(strict_types=1);

namespace app;

use InvalidArgumentException;
use stdClass;

/**
 * Draft input validation only. Does not authorize, persist, publish or mutate a live product.
 * Tenant/category/brand/SKU ownership and idempotency must also be checked in the write transaction.
 */
final class CatalogDraftInput
{
    public static function parse(string $json): array
    {
        if (strlen($json) > 65536) self::invalid('body');
        try {
            $body = json_decode($json, false, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            self::invalid('body');
        }
        if (!$body instanceof stdClass) self::invalid('body');
        self::fields($body, ['merchant_public_id','category_id','platform_category_id','brand_id','name','subtitle','summary','unit_name','skus','idempotency_key','product_id','draft_id','expected_version'], 'body');
        $product = $body->product_id ?? null;
        $version = $body->expected_version ?? null;
        $draft = $body->draft_id ?? null;
        if (property_exists($body, 'draft_id') && $draft === null) self::invalid('draft_id');
        if (($draft === null) !== ($version === null)) self::invalid('expected_version');
        if (property_exists($body, 'product_id') && $product === null) self::invalid('product_id');
        if (property_exists($body, 'expected_version') && $version === null) self::invalid('expected_version');
        $skus = $body->skus ?? null;
        if (!is_array($skus) || count($skus) < 1 || count($skus) > 100) self::invalid('skus');
        $normalized = [];
        $codes = [];
        $ids = [];
        foreach ($skus as $sku) {
            if (!$sku instanceof stdClass) self::invalid('sku');
            self::fields($sku, ['id','sku_code','spec_label','price','list_price'], 'sku');
            $code = self::ascii($sku->sku_code ?? null, '/\A[A-Za-z0-9][A-Za-z0-9._-]{0,63}\z/D', 'sku_code');
            $key = strtoupper($code);
            if (isset($codes[$key])) self::invalid('sku_code');
            $codes[$key] = true;
            $id = $sku->id ?? null;
            if (property_exists($sku, 'id')) {
                if ($product === null || $id === null) self::invalid('sku.id');
                $id = self::id($id, 'sku.id');
                if (isset($ids[$id])) self::invalid('sku.id');
                $ids[$id] = true;
            }
            $normalized[] = [
                'id'=>$id, 'sku_code'=>$code,
                'spec_label'=>self::plain($sku->spec_label ?? null, 255, 'spec_label', true),
                'price'=>self::money($sku->price ?? null, 'price'),
                'list_price'=>isset($sku->list_price) ? self::money($sku->list_price, 'list_price') : null,
            ];
        }
        return [
            'merchant_public_id'=>self::ascii($body->merchant_public_id ?? null, '/\A[A-Za-z0-9_-]{1,36}\z/D', 'merchant_public_id'),
            'category_id'=>self::id($body->category_id ?? null, 'category_id'),
            'platform_category_id'=>self::id($body->platform_category_id ?? null, 'platform_category_id'),
            'brand_id'=>isset($body->brand_id) ? self::id($body->brand_id, 'brand_id') : null,
            'name'=>self::plain($body->name ?? null, 200, 'name'),
            'subtitle'=>self::plain($body->subtitle ?? null, 200, 'subtitle', true),
            'summary'=>self::plain($body->summary ?? null, 500, 'summary', true),
            'unit_name'=>self::plain($body->unit_name ?? null, 32, 'unit_name', true),
            'skus'=>$normalized,
            'idempotency_key'=>self::ascii($body->idempotency_key ?? null, '/\A[A-Za-z0-9_-]{16,64}\z/D', 'idempotency_key'),
            'product_id'=>$product === null ? null : self::id($product, 'product_id'),
            'draft_id'=>$draft === null ? null : self::id($draft, 'draft_id'),
            'expected_version'=>$version === null ? null : self::id($version, 'expected_version'),
        ];
    }

    private static function fields(stdClass $object, array $allowed, string $field): void
    {
        if (array_diff(array_keys(get_object_vars($object)), $allowed) !== []) self::invalid($field);
    }

    private static function ascii(mixed $value, string $pattern, string $field): string
    {
        if (!is_string($value) || preg_match($pattern, $value) !== 1) self::invalid($field);
        return $value;
    }

    private static function id(mixed $value, string $field): string
    {
        $value = self::ascii($value, '/\A[1-9][0-9]{0,19}\z/D', $field);
        if (strlen($value) === 20 && strcmp($value, '18446744073709551615') > 0) self::invalid($field);
        return $value;
    }

    private static function plain(mixed $value, int $limit, string $field, bool $optional=false): ?string
    {
        if ($value === null && $optional) return null;
        if (!is_string($value) || preg_match('/\A[^\p{C}<>]{1,'.$limit.'}\z/uD', $value) !== 1 ||
            preg_match('/\S/u', $value) !== 1 || trim($value) !== $value) self::invalid($field);
        return $value;
    }

    private static function money(mixed $value, string $field): string
    {
        // DECIMAL(14,2), never pass through binary floats or round client input.
        return self::ascii($value, '/\A(?:0|[1-9][0-9]{0,11})\.[0-9]{2}\z/D', $field);
    }

    private static function invalid(string $field): never
    {
        throw new InvalidArgumentException('INVALID_CATALOG_DRAFT:'.$field);
    }
}
