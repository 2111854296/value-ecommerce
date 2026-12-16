<?php
declare(strict_types=1);
namespace app;

use DomainException;

/** Internal direct-merchant candidate only. No payment transition or merchant configuration lookup.
 * Expected identity must originate in trusted server configuration and a persisted dispatch binding.
 */
final class WechatPaymentCallbackMatcher
{
    public static function match(string $serial,string $timestamp,string $nonce,string $body,string $signature,array $trustedKeys,int $now,int $maxSkew,string $apiV3Key,array $expected):array
    {
        $d=WechatPaymentCallbackDecoder::decode($serial,$timestamp,$nonce,$body,$signature,$trustedKeys,$now,$maxSkew,$apiV3Key);
        foreach(['appid','mchid','out_trade_no','requested_amount','currency_code'] as $field) {
            if(!is_string($expected[$field]??null)||$expected[$field]==='')
                throw new DomainException('INVALID_CALLBACK_BINDING');
        }
        if (($expected['payment_channel']??null)!=='wechat'||($expected['state']??null)!=='dispatch_pending'
            ||!preg_match('/^[0-9]{1,32}$/D',$expected['mchid'])
            ||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$expected['appid'])
            ||!preg_match('/^[A-Za-z0-9_*-]{6,32}$/D',$expected['out_trade_no'])
            ||!preg_match('/^([0-9]{1,12})\.([0-9]{2})$/D',$expected['requested_amount'],$m)
            ||$expected['currency_code']!=='CNY')
            throw new DomainException('INVALID_CALLBACK_BINDING');
        $total=(int)$m[1]*100+(int)$m[2];
        if ($total<1) throw new DomainException('INVALID_CALLBACK_BINDING');
        $e=$d['envelope'];$p=$d['resource'];
        if (($e->event_type??null)!=='TRANSACTION.SUCCESS'||($e->resource_type??null)!=='encrypt-resource'
            ||($e->resource->original_type??null)!=='transaction'||($p->trade_state??null)!=='SUCCESS'
            ||!is_string($e->id??null)||!preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$e->id)
            ||!is_string($p->transaction_id??null)||!preg_match('/^[0-9]{1,64}$/D',$p->transaction_id)
            ||isset($p->sp_mchid)||isset($p->sub_mchid)||isset($p->sp_appid)||isset($p->sub_appid))
            throw new DomainException('UNSUPPORTED_CALLBACK_EVENT');
        foreach(['appid','mchid','out_trade_no'] as $field) {
            if (($p->$field??null)!==$expected[$field]) throw new DomainException('CALLBACK_IDENTITY_MISMATCH');
        }
        if (!is_object($p->amount??null)||($p->amount->total??null)!==$total||($p->amount->currency??null)!==$expected['currency_code'])
            throw new DomainException('CALLBACK_AMOUNT_MISMATCH');
        return ['event_id'=>$e->id,'provider_reference'=>$p->transaction_id,'out_trade_no'=>$p->out_trade_no,'amount_minor'=>$total,'currency_code'=>$expected['currency_code'],'evidence_sha256'=>$d['evidence_sha256']];
    }
}
