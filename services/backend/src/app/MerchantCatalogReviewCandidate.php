<?php
declare(strict_types=1);
namespace app;
use PDO;
use DomainException;
use InvalidArgumentException;

final class MerchantCatalogReviewCandidate
{
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    private static function id(mixed $v): string
    {
        if (!is_string($v)||!preg_match('/\A[1-9][0-9]{0,19}\z/D',$v)||(strlen($v)===20&&strcmp($v,'18446744073709551615')>0)) throw new InvalidArgumentException('INVALID_REQUEST');
        return $v;
    }
    private static function result(array $r,bool $replay): array
    {
        return ['candidate_id'=>$r['candidate_id'],'draft_id'=>$r['draft_id'],'revision'=>$r['revision'],'state'=>'review_candidate','replayed'=>$replay,'publication_allowed'=>false];
    }
    public static function submit(PDO $db,string $merchant,string $actor,string $raw): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        if (strlen($raw)>4096) throw new InvalidArgumentException('INVALID_REQUEST');
        try {$v=json_decode($raw,true,8,JSON_THROW_ON_ERROR);} catch (\JsonException $e) {throw new InvalidArgumentException('INVALID_REQUEST');}
        if (!is_array($v)||count($v)!==3||array_diff(array_keys($v),['draft_id','revision','idempotency_key'])!==[]) throw new InvalidArgumentException('INVALID_REQUEST');
        $draft=self::id($v['draft_id']??null);$rev=self::id($v['revision']??null);$key=$v['idempotency_key']??null;
        if (!is_string($key)||!preg_match('/\A[A-Za-z0-9_-]{16,64}\z/D',$key)) throw new InvalidArgumentException('INVALID_REQUEST');
        if (self::q($db,'SELECT id FROM merchants WHERE id=? AND status=1 FOR UPDATE',[$merchant])->fetchColumn()===false) throw new DomainException('NOT_FOUND');
        $current=self::q($db,'SELECT CAST(revision AS CHAR) FROM merchant_catalog_drafts WHERE merchant_id=? AND id=? FOR UPDATE',[$merchant,$draft])->fetchColumn();
        if ($current===false) throw new DomainException('NOT_FOUND');
        $prior=self::q($db,'SELECT CAST(id AS CHAR) AS candidate_id,CAST(merchant_id AS CHAR) AS merchant_id,CAST(draft_id AS CHAR) AS draft_id,CAST(revision AS CHAR) AS revision FROM merchant_catalog_review_candidates WHERE actor_user_id=? AND request_key=? FOR UPDATE',[$actor,$key])->fetch();
        if ($prior) {
            if ($prior['merchant_id']!==$merchant||$prior['draft_id']!==$draft||$prior['revision']!==$rev) throw new DomainException('IDEMPOTENCY_CONFLICT');
            return self::result($prior,true);
        }
        if ($current!==$rev) throw new DomainException('VERSION_CONFLICT');
        if (self::q($db,'SELECT id FROM merchant_catalog_review_candidates WHERE merchant_id=? AND draft_id=? AND revision=? FOR UPDATE',[$merchant,$draft,$rev])->fetchColumn()!==false) throw new DomainException('REVIEW_CANDIDATE_EXISTS');
        $payload=self::q($db,'SELECT payload FROM merchant_catalog_draft_revisions WHERE merchant_id=? AND draft_id=? AND revision=? FOR UPDATE',[$merchant,$draft,$rev])->fetchColumn();
        if (!is_string($payload)) throw new \RuntimeException('Missing revision');
        $hash=hash('sha256',$payload);
        self::q($db,'INSERT INTO merchant_catalog_review_candidates(merchant_id,draft_id,revision,actor_user_id,request_key,payload_sha256) VALUES (?,?,?,?,?,?)',[$merchant,$draft,$rev,$actor,$key,$hash]);
        $id=$db->lastInsertId();
        self::q($db,"INSERT INTO merchant_audit_event_records(merchant_id,actor_user_id,event_key,resource_kind,resource_reference,action_code,outcome_code,detail_hash,correlation_key) VALUES (?,?,?,'merchant_catalog_review_candidate',?,'submit_candidate','success',?,?)",[$merchant,$actor,hash('sha256','merchant-catalog-review:'.$actor.':'.$key),$id,$hash,$key]);
        return self::result(['candidate_id'=>$id,'draft_id'=>$draft,'revision'=>$rev],false);
    }
    public static function read(PDO $db,array $query,?string $merchant,bool $detail): array
    {
        $allowed=$detail?['candidate_id']:['page','page_size'];
        if (array_diff(array_keys($query),$allowed)!==[]) throw new InvalidArgumentException('INVALID_REQUEST');
        $where=$merchant===null?' WHERE 1=1':' WHERE c.merchant_id=?';
        $args=$merchant===null?[]:[$merchant];
        $join=' FROM merchant_catalog_review_candidates c JOIN merchant_catalog_draft_revisions r ON r.merchant_id=c.merchant_id AND r.draft_id=c.draft_id AND r.revision=c.revision JOIN merchant_catalog_drafts d ON d.merchant_id=c.merchant_id AND d.id=c.draft_id JOIN merchants m ON m.id=c.merchant_id AND m.status=1';
        $select="SELECT CAST(c.id AS CHAR) AS candidate_id,CAST(c.draft_id AS CHAR) AS draft_id,CAST(c.revision AS CHAR) AS revision,CAST(d.revision AS CHAR) AS current_revision,m.public_id AS merchant_public_id,JSON_UNQUOTE(JSON_EXTRACT(r.payload,'$.name')) AS name,c.created_at";
        if ($detail) {
            $args[]=self::id($query['candidate_id']??null);
            $row=self::q($db,$select.',r.payload,c.payload_sha256'.$join.$where.' AND c.id=?',$args)->fetch();
            if (!$row) throw new DomainException('NOT_FOUND');
            if (!hash_equals($row['payload_sha256'],hash('sha256',$row['payload']))) throw new \RuntimeException('Review payload integrity');
            $row['payload']=json_decode($row['payload'],true,16,JSON_THROW_ON_ERROR);
            unset($row['payload_sha256']);
            return $row+['state'=>'review_candidate','is_current'=>$row['revision']===$row['current_revision'],'publication_allowed'=>false];
        }
        $page=self::id($query['page']??'1');$size=self::id($query['page_size']??'20');
        if (strlen($page)>5||(int)$page>10000||strlen($size)>3||(int)$size>100) throw new InvalidArgumentException('INVALID_REQUEST');
        $total=(int)self::q($db,'SELECT COUNT(*)'.$join.$where,$args)->fetchColumn();
        $limit=(int)$size;$offset=((int)$page-1)*$limit;
        $items=self::q($db,$select.$join.$where." ORDER BY c.id DESC LIMIT $limit OFFSET $offset",$args)->fetchAll();
        foreach ($items as &$row) $row+=['state'=>'review_candidate','is_current'=>$row['revision']===$row['current_revision'],'publication_allowed'=>false];
        unset($row);
        return ['items'=>$items,'total'=>$total,'page'=>(int)$page,'page_size'=>$limit];
    }
}
