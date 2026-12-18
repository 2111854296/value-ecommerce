<?php
declare(strict_types=1);
namespace app;

use DomainException;

/** Offline WeChat refund notification matching. No funds movement or HTTP.
 * Expected identity must come from trusted server binding, never request fields.
 */
final class WechatRefundCallbackMatcher
{
    public static function match(string $serial,string $timestamp,string $nonce,string $body,string $signature,array $trustedKeys,int $now,int $maxSkew,string $apiV3Key,array $expected):array
    {
        $d=WechatPaymentCallbackDecoder::decode($serial,$timestamp,$nonce,$body,$signature,$trustedKeys,$now,$maxSkew,$apiV3Key);
        foreach(['appid','mchid','out_refund_no','transaction_id','requested_amount','currency_code'] as $field) {
            if(!is_string($expected[$field]??null)||$expected[$field]==='')
                throw new DomainException('INVALID_REFUND_CALLBACK_BINDING');
        }
        if (($expected['payment_channel']??null)!=='wechat'||($expected['state']??null)!=='dispatch_pending'
            ||!preg_match('/^[0-9]{1,32}$/D',$expected['mchid'])
            ||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$expected['appid'])
            ||!preg_match('/^[A-Za-z0-9_*-]{6,64}$/D',$expected['out_refund_no'])
            ||!preg_match('/^[0-9]{1,64}$/D',$expected['transaction_id'])
            ||!preg_match('/^([0-9]{1,12})\.([0-9]{2})$/D',$expected['requested_amount'],$m)
            ||$expected['currency_code']!=='CNY')
            throw new DomainException('INVALID_REFUND_CALLBACK_BINDING');
        $total=(int)$m[1]*100+(int)$m[2];
        if ($total<1) throw new DomainException('INVALID_REFUND_CALLBACK_BINDING');
        $e=$d['envelope'];$p=$d['resource'];
        if (($e->event_type??null)!=='REFUND.SUCCESS'||($e->resource_type??null)!=='encrypt-resource'
            ||($e->resource->original_type??null)!=='refund'||($p->refund_status??null)!=='SUCCESS'
            ||!is_string($e->id??null)||!preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$e->id)
            ||!is_string($p->refund_id??null)||!preg_match('/^[0-9]{1,64}$/D',$p->refund_id)
            ||isset($p->sp_mchid)||isset($p->sub_mchid)||isset($p->sp_appid)||isset($p->sub_appid))
            throw new DomainException('UNSUPPORTED_REFUND_CALLBACK_EVENT');
        foreach(['appid','mchid','out_refund_no','transaction_id'] as $field) {
            if (($p->$field??null)!==$expected[$field]) throw new DomainException('REFUND_CALLBACK_IDENTITY_MISMATCH');
        }
        if (!is_object($p->amount??null)||($p->amount->refund??null)!==$total||($p->amount->total??null)!==$total||($p->amount->currency??null)!==$expected['currency_code'])
            throw new DomainException('REFUND_CALLBACK_AMOUNT_MISMATCH');
        return [
            'event_id'=>$e->id,
            'provider_refund_id'=>$p->refund_id,
            'out_refund_no'=>$p->out_refund_no,
            'transaction_id'=>$p->transaction_id,
            'amount_minor'=>$total,
            'currency_code'=>$expected['currency_code'],
            'evidence_sha256'=>$d['evidence_sha256'],
        ];
    }

    /** Offline query-body check against the same binding. No transport. */
    public static function matchQuery(object $payload,array $expected):array
    {
        foreach(['appid','mchid','out_refund_no','transaction_id','requested_amount','currency_code'] as $field) {
            if(!is_string($expected[$field]??null)||$expected[$field]==='')
                throw new DomainException('INVALID_REFUND_CALLBACK_BINDING');
        }
        if (($expected['payment_channel']??null)!=='wechat'||($expected['state']??null)!=='dispatch_pending'
            ||!preg_match('/^([0-9]{1,12})\.([0-9]{2})$/D',$expected['requested_amount'],$m)
            ||$expected['currency_code']!=='CNY')
            throw new DomainException('INVALID_REFUND_CALLBACK_BINDING');
        $total=(int)$m[1]*100+(int)$m[2];
        if ($total<1||($payload->status??null)!=='SUCCESS'
            ||!is_string($payload->refund_id??null)||!preg_match('/^[0-9]{1,64}$/D',$payload->refund_id))
            throw new DomainException('UNSUPPORTED_REFUND_QUERY');
        foreach(['appid','mchid','out_refund_no','transaction_id'] as $field) {
            if (($payload->$field??null)!==$expected[$field]) throw new DomainException('REFUND_QUERY_IDENTITY_MISMATCH');
        }
        if (!is_object($payload->amount??null)||($payload->amount->refund??null)!==$total||($payload->amount->total??null)!==$total||($payload->amount->currency??null)!==$expected['currency_code'])
            throw new DomainException('REFUND_QUERY_AMOUNT_MISMATCH');
        return [
            'provider_refund_id'=>$payload->refund_id,
            'out_refund_no'=>$payload->out_refund_no,
            'transaction_id'=>$payload->transaction_id,
            'amount_minor'=>$total,
            'currency_code'=>$expected['currency_code'],
        ];
    }
}
