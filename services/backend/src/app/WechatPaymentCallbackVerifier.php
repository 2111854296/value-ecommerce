<?php
declare(strict_types=1);
namespace app;

/** Offline notification signature check. Trusted public keys must be provisioned out of band.
 * A valid signature alone does not establish payment, freshness of the business event or uniqueness.
 */
final class WechatPaymentCallbackVerifier
{
    public static function verify(string $serial,string $timestamp,string $nonce,string $body,string $signature,array $trustedKeys,int $now,int $maxSkew):bool
    {
        if ($now<1||$maxSkew<1||$maxSkew>300
            ||!preg_match('/^(?:PUB_KEY_ID_[0-9]{1,64}|[A-Fa-f0-9]{1,128})$/D',$serial)
            ||!preg_match('/^[1-9][0-9]{0,10}$/D',$timestamp)
            ||abs($now-(int)$timestamp)>$maxSkew
            ||!preg_match('/^[A-Za-z0-9]{1,128}$/D',$nonce)
            ||$body===''||strlen($body)>1048576||strlen($signature)!==344)
            return false;
        $bytes=base64_decode($signature,true);
        if ($bytes===false||strlen($bytes)!==256||base64_encode($bytes)!==$signature) return false;
        $key=$trustedKeys[$serial]??null;
        if (!$key instanceof \OpenSSLAsymmetricKey) return false;
        $details=openssl_pkey_get_details($key);
        if (!$details||$details['type']!==OPENSSL_KEYTYPE_RSA||$details['bits']!==2048) return false;
        return openssl_verify($timestamp."\n".$nonce."\n".$body."\n",$bytes,$key,OPENSSL_ALGO_SHA256)===1;
    }
}
