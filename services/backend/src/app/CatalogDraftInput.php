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
        self::fields($body, ['merchant_public_id','category_id','platform_category_id','brand_id','name','subtitle','summary','unit_name','skus','idempotency_key','product_id','draft_id','expected_version','attributes','specifications','media'], 'body');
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
        $result = [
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
        // Preserve legacy normalized bytes and idempotency hashes when the extension is absent.
        if (property_exists($body,'attributes')) $result['attributes']=self::attributes($body->attributes);
        if (property_exists($body,'specifications')) $result['specifications']=self::specifications($body->specifications,$normalized);
        if (property_exists($body,'media')) $result['media']=self::media($body->media,$normalized);
        return $result;
    }

    public static function attributes(mixed $value): array
    {
        if (!$value instanceof stdClass) self::invalid('attributes');
        self::fields($value,['spu_code','barcode','search_keywords','manufacturer_name','origin_country_code','warranty_summary','parameters'],'attributes');
        $out=[];
        foreach (['spu_code'=>64,'barcode'=>64,'search_keywords'=>500,'manufacturer_name'=>160,'warranty_summary'=>500] as $key=>$limit) {
            $out[$key]=self::plain($value->$key??null,$limit,'attributes.'.$key,true);
        }
        $out['origin_country_code']=isset($value->origin_country_code)?self::ascii($value->origin_country_code,'/\A[A-Z]{2}\z/D','attributes.origin_country_code'):null;
        $parameters=property_exists($value,'parameters')?$value->parameters:[];
        if (!is_array($parameters)||count($parameters)>50) self::invalid('attributes.parameters');
        $out['parameters']=[];
        $names=[];
        foreach ($parameters as $p) {
            if (!$p instanceof stdClass) self::invalid('attributes.parameter');
            self::fields($p,['parameter_name','parameter_value'],'attributes.parameter');
            $name=self::plain($p->parameter_name??null,120,'attributes.parameter_name');
            $v=self::plain($p->parameter_value??null,500,'attributes.parameter_value');
            // Exact Unicode and ASCII case-insensitive duplicates are rejected.
            // Final database collation uniqueness must also be validated before publication.
            $key=strtolower($name);
            if (isset($names[$key])) self::invalid('attributes.parameter_name');
            $names[$key]=true;
            $out['parameters'][]=['parameter_name'=>$name,'parameter_value'=>$v];
        }
        return $out;
    }

    /**
     * Draft-local names, never client-supplied database option/value IDs.
     * Each SKU gets one row and exactly one value from each declared option.
     * A partial Cartesian matrix is allowed in a draft; publication is separate.
     */
    public static function specifications(mixed $value,array $skus): array
    {
        if (!$value instanceof stdClass) self::invalid('specifications');
        self::fields($value,['options','sku_details'],'specifications');
        $options=$value->options??null;
        $details=$value->sku_details??null;
        if (!is_array($options)||count($options)>8) self::invalid('specifications.options');
        if (!is_array($details)||count($details)!==count($skus)||count($details)>100) self::invalid('specifications.sku_details');
        $normalizedOptions=[];$allowed=[];$optionNames=[];
        foreach ($options as $option) {
            if (!$option instanceof stdClass) self::invalid('specifications.option');
            self::fields($option,['option_name','values'],'specifications.option');
            $name=self::plain($option->option_name??null,100,'specifications.option_name');
            $key='n:'.strtolower($name);
            if (isset($optionNames[$key])) self::invalid('specifications.option_name');
            $optionNames[$key]=true;
            $values=$option->values??null;
            if (!is_array($values)||count($values)<1||count($values)>50) self::invalid('specifications.values');
            $seen=[];$labels=[];
            foreach ($values as $label) {
                $label=self::plain($label,120,'specifications.value_label');
                $k='v:'.strtolower($label);
                if (isset($seen[$k])) self::invalid('specifications.value_label');
                $seen[$k]=true;$labels[]=$label;
            }
            $allowed['n:'.$name]=$labels;
            $normalizedOptions[]=['option_name'=>$name,'values'=>$labels];
        }
        $expected=[];
        foreach ($skus as $sku) {
            if (!isset($sku['sku_code'])||!is_string($sku['sku_code'])) self::invalid('specifications.sku_code');
            $expected['s:'.$sku['sku_code']]=true;
        }
        $rows=[];$combinations=[];
        foreach ($details as $detail) {
            if (!$detail instanceof stdClass) self::invalid('specifications.sku_detail');
            self::fields($detail,['sku_code','barcode','weight_grams','length_mm','width_mm','height_mm','selections'],'specifications.sku_detail');
            $code=self::ascii($detail->sku_code??null,'/\A[A-Za-z0-9][A-Za-z0-9._-]{0,63}\z/D','specifications.sku_code');
            $key='s:'.$code;
            if (!isset($expected[$key])||isset($rows[$key])) self::invalid('specifications.sku_code');
            $selections=$detail->selections??null;
            if (!is_array($selections)||count($selections)!==count($normalizedOptions)) self::invalid('specifications.selections');
            $chosen=[];
            foreach ($selections as $selection) {
                if (!$selection instanceof stdClass) self::invalid('specifications.selection');
                self::fields($selection,['option_name','value_label'],'specifications.selection');
                $name=self::plain($selection->option_name??null,100,'specifications.option_name');
                $label=self::plain($selection->value_label??null,120,'specifications.value_label');
                $k='n:'.$name;
                if (!isset($allowed[$k])||isset($chosen[$k])||!in_array($label,$allowed[$k],true)) self::invalid('specifications.selection');
                $chosen[$k]=$label;
            }
            $ordered=[];$combination=[];
            foreach ($normalizedOptions as $option) {
                $name=$option['option_name'];$k='n:'.$name;
                if (!isset($chosen[$k])) self::invalid('specifications.selection');
                $ordered[]=['option_name'=>$name,'value_label'=>$chosen[$k]];
                $combination[]=$chosen[$k];
            }
            if ($normalizedOptions!==[]) {
                $signature=json_encode($combination,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
                if (isset($combinations[$signature])) self::invalid('specifications.duplicate_combination');
                $combinations[$signature]=true;
            }
            $row=['sku_code'=>$code,'barcode'=>self::plain($detail->barcode??null,64,'specifications.barcode',true)];
            foreach (['weight_grams','length_mm','width_mm','height_mm'] as $field) {
                $v=$detail->$field??null;
                if ($v!==null) {
                    $v=self::ascii($v,'/\A(?:0|[1-9][0-9]{0,9})\z/D','specifications.'.$field);
                    if (strlen($v)===10&&strcmp($v,'4294967295')>0) self::invalid('specifications.'.$field);
                }
                $row[$field]=$v;
            }
            $row['selections']=$ordered;$rows[$key]=$row;
        }
        $orderedRows=[];
        foreach ($skus as $sku) $orderedRows[]=$rows['s:'.$sku['sku_code']];
        return ['options'=>$normalizedOptions,'sku_details'=>$orderedRows];
    }

    // Phase 03A: existing allowlisted catalog image references only.
    // No URL, upload, filesystem access, file deletion or publication.
    private static function imageKey(mixed $value): string
    {
        return self::ascii($value,'/\A(?:demo-products\/[a-z0-9-]{1,80}\.jpg|catalog-images\/[0-9a-f]{32}\.(?:jpg|png))\z/D','media.object_key');
    }

    public static function media(mixed $value,array $skus): array
    {
        if (!$value instanceof stdClass) self::invalid('media');
        self::fields($value,['cover_key','gallery','detail','sku_images'],'media');
        // Explicit full replacement: omitting any member is not clearing it.
        foreach (['cover_key','gallery','detail','sku_images'] as $field) {
            if (!property_exists($value,$field)) self::invalid('media.'.$field);
        }
        $out=['cover_key'=>$value->cover_key===null?null:self::imageKey($value->cover_key)];
        foreach (['gallery'=>20,'detail'=>50] as $kind=>$limit) {
            $items=$value->$kind;
            if (!is_array($items)||count($items)>$limit) self::invalid('media.'.$kind);
            $seen=[];$out[$kind]=[];
            foreach ($items as $item) {
                if (!$item instanceof stdClass) self::invalid('media.'.$kind);
                self::fields($item,['object_key','alt_text'],'media.'.$kind);
                $key=self::imageKey($item->object_key??null);
                if (isset($seen[$key])) self::invalid('media.duplicate_image');
                $seen[$key]=true;
                $out[$kind][]=['object_key'=>$key,'alt_text'=>self::plain($item->alt_text??null,255,'media.alt_text',true)];
            }
        }
        if (!is_array($value->sku_images)||count($value->sku_images)>count($skus)||count($value->sku_images)>100) self::invalid('media.sku_images');
        $expected=[];$rows=[];
        foreach ($skus as $sku) $expected['s:'.$sku['sku_code']]=true;
        foreach ($value->sku_images as $row) {
            if (!$row instanceof stdClass) self::invalid('media.sku_image');
            self::fields($row,['sku_code','object_key'],'media.sku_image');
            $code=self::ascii($row->sku_code??null,'/\A[A-Za-z0-9][A-Za-z0-9._-]{0,63}\z/D','media.sku_code');
            $k='s:'.$code;
            if (!isset($expected[$k])||isset($rows[$k])) self::invalid('media.sku_code');
            $rows[$k]=['sku_code'=>$code,'object_key'=>self::imageKey($row->object_key??null)];
        }
        $out['sku_images']=[];
        foreach ($skus as $sku) if (isset($rows['s:'.$sku['sku_code']])) $out['sku_images'][]=$rows['s:'.$sku['sku_code']];
        return $out;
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
