<?php
declare(strict_types=1);
namespace app;
use PDO;
use InvalidArgumentException;
use DomainException;

final class AdminUserBusinessRead
{
    private static function q(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $s=$db->prepare($sql);$s->execute($args);return $s;
    }
    private static function number(mixed $v,int $max): int
    {
        if ((!is_string($v)&&!is_int($v))||!preg_match('/\A[1-9][0-9]{0,4}\z/D',(string)$v)||(int)$v>$max) throw new InvalidArgumentException('INVALID_REQUEST');
        return (int)$v;
    }
    public static function read(PDO $db,array $query): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Transaction required');
        if (array_diff(array_keys($query),['public_id','section','page','page_size'])!==[]) throw new InvalidArgumentException('INVALID_REQUEST');
        $id=$query['public_id']??null;
        $section=$query['section']??'overview';
        if (!is_string($id)||!preg_match('/\A[A-Za-z0-9_-]{1,36}\z/D',$id)||!is_string($section)||!in_array($section,['overview','orders','contribution_entries','voucher_intents','referral_requests','team_memberships'],true)) throw new InvalidArgumentException('INVALID_REQUEST');
        if ($section==='overview'&&(array_key_exists('page',$query)||array_key_exists('page_size',$query))) throw new InvalidArgumentException('INVALID_REQUEST');
        $page=self::number($query['page']??'1',10000);$size=self::number($query['page_size']??'20',100);
        $user=self::q($db,'SELECT CAST(id AS CHAR) FROM users WHERE public_id=?',[$id])->fetchColumn();
        if ($user===false) throw new DomainException('NOT_FOUND');
        // No financial account may be inferred from a merchant or ambiguous owner.
        $ca=" FROM contribution_accounts a WHERE a.user_id=? AND a.merchant_id IS NULL";
        $va=" FROM voucher_accounts a WHERE a.user_id=? AND a.merchant_id IS NULL";
        $sets=[
            'orders'=>["SELECT o.public_id,m.name AS merchant_name,s.name AS store_name,o.status,CAST(o.total_amount AS CHAR) AS total_amount,o.created_at"," FROM orders o JOIN merchants m ON m.id=o.merchant_id JOIN stores s ON s.merchant_id=o.merchant_id AND s.id=o.store_id WHERE o.buyer_id=?","o.id DESC"],
            'contribution_entries'=>["SELECT CAST(e.id AS CHAR) AS id,CAST(e.revision AS CHAR) AS revision,CAST(e.delta_units AS CHAR) AS delta_units,CAST(e.before_units AS CHAR) AS before_units,CAST(e.after_units AS CHAR) AS after_units,e.created_at"," FROM contribution_entries e JOIN contribution_accounts a ON a.id=e.account_id WHERE a.user_id=? AND a.merchant_id IS NULL","e.id DESC"],
            'voucher_intents'=>["SELECT CAST(v.id AS CHAR) AS id,v.event_kind,CAST(v.planned_units AS CHAR) AS planned_units,v.state,v.created_at"," FROM voucher_lifecycle_intents v JOIN voucher_accounts a ON a.id=v.account_id WHERE a.user_id=? AND a.merchant_id IS NULL","v.id DESC"],
            'referral_requests'=>["SELECT CAST(r.id AS CHAR) AS id,u.public_id AS referrer_public_id,r.source_channel,r.state,r.created_at"," FROM referral_binding_requests r JOIN users u ON u.id=r.referrer_user_id WHERE r.user_id=?","r.id DESC"],
            'team_memberships'=>["SELECT CAST(t.id AS CHAR) AS team_id,t.name AS team_name,u.public_id AS provider_public_id,sp.status AS provider_status"," FROM team_members tm JOIN teams t ON t.provider_id=tm.provider_id AND t.id=tm.team_id JOIN service_providers sp ON sp.id=tm.provider_id JOIN users u ON u.id=sp.user_id WHERE tm.user_id=?","tm.provider_id,tm.team_id"]
        ];
        if ($section==='overview') {
            $contribution=self::q($db,'SELECT CAST(a.id AS CHAR) AS account_id,CAST(a.balance_units AS CHAR) AS balance_units,CAST(a.revision AS CHAR) AS revision,a.created_at'.$ca,[$user])->fetch();
            $voucher=self::q($db,'SELECT CAST(a.id AS CHAR) AS account_id,CAST(a.balance_units AS CHAR) AS balance_units,a.created_at'.$va,[$user])->fetch();
            $counts=[];
            foreach($sets as $name=>$set) $counts[$name]=(string)self::q($db,'SELECT COUNT(*)'.$set[1],[$user])->fetchColumn();
            return ['public_id'=>$id,'contribution_account'=>$contribution?:null,'voucher_account'=>$voucher?:null,'record_counts'=>$counts];
        }
        [$select,$from,$order]=$sets[$section];
        $total=(int)self::q($db,'SELECT COUNT(*)'.$from,[$user])->fetchColumn();
        $items=self::q($db,$select.$from.' ORDER BY '.$order.' LIMIT '.$size.' OFFSET '.(($page-1)*$size),[$user])->fetchAll();
        return ['public_id'=>$id,'section'=>$section,'items'=>$items,'total'=>$total,'page'=>$page,'page_size'=>$size];
    }
}
