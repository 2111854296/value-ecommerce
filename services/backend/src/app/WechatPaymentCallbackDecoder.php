<?php
declare(strict_types=1);
namespace app;

use DomainException;

/** Authenticated offline decoding only. Never treats a decoded notification as a payment decision. */
final class WechatPaymentCallbackDecoder
{
    public static function decode(string $serial,string $timestamp,string $nonce,string $body,string $signature,array $trustedKeys,int $now,int $maxSkew,string $apiV3Key):array
    {
        if (!WechatPaymentCallbackVerifier::verify($serial,$timestamp,$nonce,$body,$signature,$trustedKeys,$now,$maxSkew))
            throw new DomainException('INVALID_CALLBACK_SIGNATURE');
        if (strlen($apiV3Key)!==32) throw new DomainException('INVALID_CALLBACK_KEY');
        try {
            $envelope=json_decode($body,false,32,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);
            if (!is_object($envelope)||!isset($envelope->resource)||!is_object($envelope->resource))
                throw new DomainException('INVALID_CALLBACK_RESOURCE');
            $r=$envelope->resource;
            if (($r->algorithm??null)!=='AEAD_AES_256_GCM'||!is_string($r->nonce??null)||strlen($r->nonce)!==12
                ||!is_string($r->associated_data??null)||!is_string($r->ciphertext??null))
                throw new DomainException('INVALID_CALLBACK_RESOURCE');
            $bytes=base64_decode($r->ciphertext,true);
            if ($bytes===false||strlen($bytes)<=16||base64_encode($bytes)!==$r->ciphertext)
                throw new DomainException('INVALID_CALLBACK_RESOURCE');
            $plaintext=openssl_decrypt(substr($bytes,0,-16),'aes-256-gcm',$apiV3Key,OPENSSL_RAW_DATA,$r->nonce,substr($bytes,-16),$r->associated_data);
            if ($plaintext===false) throw new DomainException('CALLBACK_DECRYPTION_FAILED');
            $payload=json_decode($plaintext,false,32,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);
            if (!is_object($payload)) throw new DomainException('INVALID_CALLBACK_RESOURCE');
            return ['envelope'=>$envelope,'resource'=>$payload,'evidence_sha256'=>hash('sha256',$body)];
        } catch (\JsonException $e) {
            throw new DomainException('INVALID_CALLBACK_RESOURCE');
        }
    }
}
