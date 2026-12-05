<?php
declare(strict_types=1);
namespace app;

use PDO;
use DomainException;
use InvalidArgumentException;

final class CatalogImageUpload
{
    public const MAX_BYTES=2097152;
    private const MAX_SIDE=2048;
    private const MAX_PIXELS=4194304;
    private const MAX_ASSETS=100;
    private const MAX_TENANT_BYTES=104857600;

    private static function invalid(): never { throw new InvalidArgumentException('INVALID_IMAGE'); }

    /** Decode and re-encode a bounded still image; never persist the original. */
    public static function normalize(string $bytes,string $mime): array
    {
        if (strlen($bytes)<1||strlen($bytes)>self::MAX_BYTES) self::invalid();
        if (!in_array($mime,['image/jpeg','image/png'],true)) self::invalid();
        if (!extension_loaded('gd')||!extension_loaded('fileinfo')) throw new \RuntimeException('Image decoder unavailable');
        $info=@getimagesizefromstring($bytes);
        $detected=(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (!$info||$detected!==$mime||($info['mime']??null)!==$mime) self::invalid();
        [$w,$h]=$info;
        if ($w<1||$h<1||$w>self::MAX_SIDE||$h>self::MAX_SIDE||$w*$h>self::MAX_PIXELS) self::invalid();
        try {$im=@imagecreatefromstring($bytes);} catch (\Throwable $e) {self::invalid();}
        if (!$im||imagesx($im)!==$w||imagesy($im)!==$h) self::invalid();
        ob_start();
        try {
            if ($mime==='image/png') {
                imagealphablending($im,false); imagesavealpha($im,true);
                $ok=imagepng($im,null,6);
            } else $ok=imagejpeg($im,null,85);
            $encoded=ob_get_contents();
        } finally {
            ob_end_clean(); imagedestroy($im);
        }
        if (!$ok||!is_string($encoded)||strlen($encoded)<1||strlen($encoded)>self::MAX_BYTES) self::invalid();
        return ['mime_type'=>$mime,'width_px'=>$w,'height_px'=>$h,'byte_size'=>strlen($encoded),'content_sha256'=>hash('sha256',$encoded),'bytes'=>$encoded];
    }

    private static function root(): string
    {
        $configured=getenv('VALUE_CATALOG_IMAGE_ROOT');
        if (!$configured||$configured[0]!=='/'||is_link($configured)) throw new \RuntimeException('Private image root unavailable');
        $root=realpath($configured);
        $public=realpath(dirname(__DIR__).'/public');
        if ($root===false||$root==='/'||$public===false||!is_dir($root)||!is_writable($root)||($root===$public||str_starts_with($root,$public.'/'))||($public===$root||str_starts_with($public,$root.'/'))||((fileperms($root)&0077)!==0)) throw new \RuntimeException('Unsafe image root');
        // The configured directory is the private catalog-images namespace.
        return $root;
    }

    private static function path(string $root,string $key): string
    {
        if (!preg_match('/\Acatalog-images\/[0-9a-f]{32}\.(?:jpg|png)\z/D',$key)) throw new \RuntimeException('Invalid stored key');
        return $root.'/'.substr($key,strlen('catalog-images/'));
    }

    private static function verify(string $root,array $row): void
    {
        $path=self::path($root,$row['object_key']);
        clearstatcache(true,$path);
        if (is_link($path)||!is_file($path)||filesize($path)!==(int)$row['byte_size']||hash_file('sha256',$path)!==$row['content_sha256']) throw new \RuntimeException('Image file unavailable or corrupt');
    }

    /**
     * Bounded read, verified against the registry before use or delivery.
     * Never resolve a client-supplied absolute path or remote URL.
     */
    public static function checkedBytes(array $row): string
    {
        $mime=$row['mime_type'];
        $size=(int)$row['byte_size'];
        $key=$row['object_key'];
        if ($size<1||$size>self::MAX_BYTES||!in_array($mime,['image/jpeg','image/png'],true)
            ||!str_ends_with($key,$mime==='image/png'?'.png':'.jpg')) throw new \RuntimeException('Invalid stored image metadata');
        $path=self::path(self::root(),$key);
        clearstatcache(true,$path);
        if (is_link($path)||!is_file($path)) throw new \RuntimeException('Image unavailable');
        $bytes=@file_get_contents($path,false,null,0,self::MAX_BYTES+1);
        if ($bytes===false||strlen($bytes)!==$size||!hash_equals($row['content_sha256'],hash('sha256',$bytes))) throw new \RuntimeException('Image unavailable or corrupt');
        return $bytes;
    }

    public static function registered(PDO $db,string $merchant,string $key,bool $lock=false): array
    {
        if (!preg_match('/\Acatalog-images\/[0-9a-f]{32}\.(?:jpg|png)\z/D',$key)) self::invalid();
        $row=self::q($db,'SELECT object_key,mime_type,width_px,height_px,byte_size,content_sha256 FROM catalog_image_assets WHERE merchant_id=? AND object_key=?'.($lock?' FOR UPDATE':''),[$merchant,$key])->fetch();
        if (!$row) throw new DomainException('NOT_FOUND');
        return $row;
    }

    public static function read(PDO $db,array $query,bool $content): array
    {
        $allowed=$content?['merchant_public_id','object_key']:['merchant_public_id'];
        if (array_diff(array_keys($query),$allowed)!==[]||!isset($query['merchant_public_id'])||!is_string($query['merchant_public_id'])||!preg_match('/\A[A-Za-z0-9_-]{1,36}\z/D',$query['merchant_public_id'])) self::invalid();
        self::q($db,'SELECT id FROM catalog_image_assets LIMIT 0');
        $merchant=self::q($db,'SELECT CAST(id AS CHAR) FROM merchants WHERE public_id=? AND status=1',[$query['merchant_public_id']])->fetchColumn();
        if ($merchant===false) throw new DomainException('NOT_FOUND');
        if ($content) {
            if (!isset($query['object_key'])||!is_string($query['object_key'])) self::invalid();
            $row=self::registered($db,$merchant,$query['object_key']);
            return ['mime_type'=>$row['mime_type'],'bytes'=>self::checkedBytes($row)];
        }
        // Metadata only. File availability is established on authorized content read.
        $items=self::q($db,'SELECT object_key,mime_type,width_px,height_px,byte_size,content_sha256 FROM catalog_image_assets WHERE merchant_id=? ORDER BY id DESC LIMIT 101',[$merchant])->fetchAll();
        $truncated=count($items)>100;
        $items=array_slice($items,0,100);
        foreach ($items as &$row) foreach (['width_px','height_px','byte_size'] as $field) $row[$field]=(int)$row[$field];
        unset($row);
        return ['items'=>$items,'truncated'=>$truncated];
    }

    private static function write(string $path,string $bytes): void
    {
        // Exclusive creation; no original filename, path from user or overwrite.
        $f=@fopen($path,'xb');
        if (!$f) throw new \RuntimeException('Image create failed');
        $ok=false;
        try {
            if (!chmod($path,0600)) throw new \RuntimeException('Image permission failed');
            $length=strlen($bytes);$offset=0;
            while ($offset<$length) {
                $n=fwrite($f,substr($bytes,$offset));
                if ($n===false||$n===0) throw new \RuntimeException('Image write failed');
                $offset+=$n;
            }
            if (!fflush($f)||!fsync($f)) throw new \RuntimeException('Image sync failed');
            $ok=true;
        } finally {
            fclose($f);
            if (!$ok) @unlink($path);
        }
    }

    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $stmt=$db->prepare($sql);$stmt->execute($args);return $stmt;
    }

    public static function store(PDO $db,string $actor,array $query,string $mime,string $bytes): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        if (array_keys($query)!==['merchant_public_id']||!is_string($query['merchant_public_id'])||!preg_match('/\A[A-Za-z0-9_-]{1,36}\z/D',$query['merchant_public_id'])) self::invalid();
        self::q($db,'SELECT id FROM catalog_image_assets LIMIT 0');
        $root=self::root();
        $merchant=self::q($db,'SELECT CAST(id AS CHAR) FROM merchants WHERE public_id=? AND status=1 FOR UPDATE',[$query['merchant_public_id']])->fetchColumn();
        if ($merchant===false) throw new DomainException('NOT_FOUND');
        $image=self::normalize($bytes,$mime);
        $hash=$image['content_sha256'];
        $prior=self::q($db,'SELECT object_key,mime_type,width_px,height_px,byte_size,content_sha256 FROM catalog_image_assets WHERE merchant_id=? AND content_sha256=? FOR UPDATE',[$merchant,$hash])->fetch();
        if ($prior) {
            self::verify($root,$prior);
            foreach (['width_px','height_px','byte_size'] as $field) $prior[$field]=(int)$prior[$field];
            return $prior+['replayed'=>true];
        }
        // Merchant lock serializes tenant quota and dedup; no cross-tenant reuse.
        $usage=self::q($db,'SELECT COUNT(*) AS n,COALESCE(SUM(byte_size),0) AS bytes FROM catalog_image_assets WHERE merchant_id=?',[$merchant])->fetch();
        if ((int)$usage['n']>=self::MAX_ASSETS||(int)$usage['bytes']+$image['byte_size']>self::MAX_TENANT_BYTES) throw new DomainException('MEDIA_QUOTA_EXCEEDED');
        $key='catalog-images/'.bin2hex(random_bytes(16)).($mime==='image/png'?'.png':'.jpg');
        $path=self::path($root,$key);
        self::write($path,$image['bytes']);
        $row=['object_key'=>$key,'mime_type'=>$mime,'width_px'=>$image['width_px'],'height_px'=>$image['height_px'],'byte_size'=>$image['byte_size'],'content_sha256'=>$hash];
        try {
            self::verify($root,$row);
            self::q($db,'INSERT INTO catalog_image_assets(merchant_id,object_key,content_sha256,mime_type,width_px,height_px,byte_size,created_by) VALUES (?,?,?,?,?,?,?,?)',[$merchant,$key,$hash,$mime,$image['width_px'],$image['height_px'],$image['byte_size'],$actor]);
            self::q($db,"INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash,correlation_key) VALUES (?,?,'catalog_image_asset',?,'upload_image','success',?,?)",[$actor,hash('sha256','catalog-image:'.$key),$key,$hash,substr(hash('sha256',$key),0,32)]);
        } catch (\Throwable $e) {
            // This transaction has not been committed; the path was exclusively created here.
            @unlink($path);
            throw $e;
        }
        // If the outer DB commit outcome is uncertain, keep the file. A private
        // unreferenced orphan is safer than deleting a potentially committed asset.
        return $row+['replayed'=>false];
    }
}
