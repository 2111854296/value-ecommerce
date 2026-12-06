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

    // Historical demo assets are an independent, explicitly configured namespace.
    // Never expose a public path or infer a file's availability from a DB key.
    public static function legacyContent(PDO $db,string $merchant,string $product,string $key): array
    {
        if (!preg_match('/\A[1-9][0-9]{0,19}\z/D',$product)||strlen($product)===20&&strcmp($product,'18446744073709551615')>0) self::invalid();
        if (!preg_match('/\Ademo-products\/[a-z0-9-]{1,80}\.jpg\z/D',$key)) self::invalid();
        $args=[$merchant,$product,$key];
        $found=self::q($db,'SELECT id FROM products WHERE merchant_id=? AND id=? AND BINARY cover_key=?',$args)->fetchColumn()!==false
            ||self::q($db,"SELECT id FROM product_media WHERE merchant_id=? AND product_id=? AND media_kind='image' AND BINARY object_key=? LIMIT 1",$args)->fetchColumn()!==false
            ||self::q($db,'SELECT id FROM product_skus WHERE merchant_id=? AND product_id=? AND BINARY image_key=? LIMIT 1',$args)->fetchColumn()!==false;
        if (!$found) throw new DomainException('NOT_FOUND');
        $configured=getenv('VALUE_CATALOG_LEGACY_IMAGE_ROOT');
        if (!$configured||$configured[0]!=='/'||is_link($configured)) throw new \RuntimeException('Legacy image root unavailable');
        $root=realpath($configured);$public=realpath(dirname(__DIR__).'/public');
        if ($root===false||$root==='/'||$public===false||!is_dir($root)||!is_readable($root)
            ||($root===$public||str_starts_with($root,$public.'/')||str_starts_with($public,$root.'/'))
            ||((fileperms($root)&0077)!==0)) throw new \RuntimeException('Unsafe legacy image root');
        $manifest=$root.'/SOURCES.json';
        if (is_link($manifest)||!is_file($manifest)) throw new \RuntimeException('Legacy manifest unavailable');
        $raw=@file_get_contents($manifest,false,null,0,65537);
        if ($raw===false||strlen($raw)>65536) throw new \RuntimeException('Invalid legacy manifest');
        $entries=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($entries)||!array_is_list($entries)) throw new \RuntimeException('Invalid legacy manifest');
        $matches=array_values(array_filter($entries,static fn($row)=>is_array($row)&&($row['object_key']??null)===$key));
        if (count($matches)!==1) throw new \RuntimeException('Legacy image not registered in manifest');
        $entry=$matches[0];$name=substr($key,strlen('demo-products/'));
        if (($entry['file']??null)!==$name||!is_int($entry['bytes']??null)||$entry['bytes']<1||$entry['bytes']>self::MAX_BYTES
            ||!is_string($entry['sha256']??null)||!preg_match('/\A[0-9a-f]{64}\z/D',$entry['sha256'])) throw new \RuntimeException('Invalid legacy metadata');
        $path=$root.'/'.$name;
        if (is_link($path)||!is_file($path)) throw new \RuntimeException('Legacy image unavailable');
        $bytes=@file_get_contents($path,false,null,0,self::MAX_BYTES+1);
        if ($bytes===false||strlen($bytes)!==$entry['bytes']||!hash_equals($entry['sha256'],hash('sha256',$bytes))) throw new \RuntimeException('Legacy image unavailable or corrupt');
        // Validate actual JPEG content, but serve the original verified bytes.
        $info=@getimagesizefromstring($bytes);
        if (!$info||($info['mime']??null)!=='image/jpeg'||$info[0]<1||$info[1]<1||$info[0]>self::MAX_SIDE||$info[1]>self::MAX_SIDE||$info[0]*$info[1]>self::MAX_PIXELS
            ||(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes)!=='image/jpeg') throw new \RuntimeException('Invalid legacy image');
        $im=@imagecreatefromstring($bytes);
        if (!$im) throw new \RuntimeException('Legacy image decode failed');
        imagedestroy($im);
        return ['mime_type'=>'image/jpeg','bytes'=>$bytes];
    }

    /**
     * Read only a current, explicitly selected formal product image association.
     * Caller supplies identifiers, never filesystem paths or merchant scope.
     */
    public static function readLinked(PDO $db,array $query): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        if (array_diff(array_keys($query),['record_id','kind','target_id'])!==[]) self::invalid();
        $validId=static fn($id)=>is_string($id)&&preg_match('/\A[1-9][0-9]{0,19}\z/D',$id)&&(strlen($id)<20||strcmp($id,'18446744073709551615')<=0);
        $id=$query['record_id']??null;
        $kind=$query['kind']??null;
        $target=$query['target_id']??null;
        if (!$validId($id)||!in_array($kind,['cover','sku','media'],true)) self::invalid();
        if ($kind==='cover'?array_key_exists('target_id',$query):!$validId($target)) self::invalid();
        self::q($db,'SELECT id FROM catalog_image_assets LIMIT 0');
        $product=self::q($db,'SELECT CAST(p.merchant_id AS CHAR) AS merchant_id,p.cover_key FROM products p JOIN merchants m ON m.id=p.merchant_id AND m.status=1 WHERE p.id=CAST(? AS UNSIGNED)',[$id])->fetch();
        if (!$product) throw new DomainException('NOT_FOUND');
        $owner=$product['merchant_id'];
        $key=match($kind){
            'cover'=>$product['cover_key'],
            'sku'=>self::q($db,'SELECT image_key FROM product_skus WHERE merchant_id=? AND product_id=? AND id=CAST(? AS UNSIGNED)',[$owner,$id,$target])->fetchColumn(),
            'media'=>self::q($db,"SELECT object_key FROM product_media WHERE merchant_id=? AND product_id=? AND id=CAST(? AS UNSIGNED) AND media_kind='image'",[$owner,$id,$target])->fetchColumn()
        };
        if (!is_string($key)||$key==='') throw new DomainException('NOT_FOUND');
        if (preg_match('/\Ademo-products\/[a-z0-9-]{1,80}\.jpg\z/D',$key)) return self::legacyContent($db,$owner,$id,$key);
        if (!preg_match('/\Acatalog-images\/[0-9a-f]{32}\.(?:jpg|png)\z/D',$key)) throw new DomainException('NOT_FOUND');
        $row=self::registered($db,$owner,$key);
        return ['mime_type'=>$row['mime_type'],'bytes'=>self::checkedBytes($row)];
    }

    public static function read(PDO $db,array $query,bool $content): array
    {
        $allowed=$content?['merchant_public_id','object_key','product_id']:['merchant_public_id'];
        if (array_diff(array_keys($query),$allowed)!==[]||!isset($query['merchant_public_id'])||!is_string($query['merchant_public_id'])||!preg_match('/\A[A-Za-z0-9_-]{1,36}\z/D',$query['merchant_public_id'])) self::invalid();
        self::q($db,'SELECT id FROM catalog_image_assets LIMIT 0');
        $merchant=self::q($db,'SELECT CAST(id AS CHAR) FROM merchants WHERE public_id=? AND status=1',[$query['merchant_public_id']])->fetchColumn();
        if ($merchant===false) throw new DomainException('NOT_FOUND');
        if ($content) {
            if (!isset($query['object_key'])||!is_string($query['object_key'])) self::invalid();
            if (str_starts_with($query['object_key'],'demo-products/')) {
                if (!isset($query['product_id'])||!is_string($query['product_id'])) self::invalid();
                return self::legacyContent($db,$merchant,$query['product_id'],$query['object_key']);
            }
            if (array_key_exists('product_id',$query)) self::invalid();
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

    public static function store(PDO $db,string $actor,array $query,string $mime,string $bytes,?string $merchantScope=null): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        if (array_keys($query)!==['merchant_public_id']||!is_string($query['merchant_public_id'])||!preg_match('/\A[A-Za-z0-9_-]{1,36}\z/D',$query['merchant_public_id'])) self::invalid();
        self::q($db,'SELECT id FROM catalog_image_assets LIMIT 0');
        $root=self::root();
        $merchant=self::q($db,'SELECT CAST(id AS CHAR) FROM merchants WHERE public_id=? AND status=1 FOR UPDATE',[$query['merchant_public_id']])->fetchColumn();
        if ($merchant===false||($merchantScope!==null&&(string)$merchant!==$merchantScope)) throw new DomainException('NOT_FOUND');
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
            if ($merchantScope===null) {
            self::q($db,"INSERT INTO platform_audit_event_records(actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash,correlation_key) VALUES (?,?,'catalog_image_asset',?,'upload_image','success',?,?)",[$actor,hash('sha256','catalog-image:'.$key),$key,$hash,substr(hash('sha256',$key),0,32)]);
            } else {
                self::q($db,"INSERT INTO merchant_audit_event_records(merchant_id,actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash,correlation_key) VALUES (?,?,?,'catalog_image_asset',?,'upload_image','success',?,?)",[$merchant,$actor,hash('sha256','merchant-catalog-image:'.$key),$key,$hash,substr(hash('sha256',$key),0,32)]);
            }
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
