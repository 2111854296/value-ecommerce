<?php
declare(strict_types=1);
namespace app;

use DomainException;

/** Offline API v3 signing primitive. No transport, configuration lookup or payment transition. */
final class WechatPaymentRequestSigner
{
    public static function sign(string $method,string $target,string $body,int $timestamp,string $nonce,string $merchant,string $serial,\OpenSSLAsymmetricKey $key):string
    {
        if (!in_array($method,['GET','POST'],true)
            ||!preg_match('~^/v3/[A-Za-z0-9._\~%/?&=+,:@!$()*;-]+$~D',$target)
            ||$timestamp<1||!preg_match('/^[A-Za-z0-9]{1,32}$/D',$nonce)
            ||!preg_match('/^[0-9]{1,32}$/D',$merchant)||!preg_match('/^[A-Fa-f0-9]{1,128}$/D',$serial)
            ||($method==='GET'&&$body!==''))
            throw new DomainException('INVALID_SIGNING_INPUT');
        $details=openssl_pkey_get_details($key);
        if (!$details||$details['type']!==OPENSSL_KEYTYPE_RSA||$details['bits']!==2048)
            throw new DomainException('INVALID_SIGNING_KEY');
        $message=$method."\n".$target."\n".$timestamp."\n".$nonce."\n".$body."\n";
        if (!openssl_sign($message,$signature,$key,OPENSSL_ALGO_SHA256))
            throw new DomainException('SIGNING_FAILED');
        return 'WECHATPAY2-SHA256-RSA2048 mchid="'.$merchant.'",nonce_str="'.$nonce.'",timestamp="'.$timestamp.'",serial_no="'.$serial.'",signature="'.base64_encode($signature).'"';
    }
}
