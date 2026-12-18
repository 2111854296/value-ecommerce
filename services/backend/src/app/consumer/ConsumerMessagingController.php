<?php
declare(strict_types=1);
namespace app\consumer;

use app\AppMessagingService;
use app\AppMessagingWrite;
use think\Request;
use think\Response;

final class ConsumerMessagingController
{
    private static function error(string $code,int $status): Response
    {
        return json(['code'=>$code,'message'=>$code],$status)->header(['Cache-Control'=>'no-store']);
    }
    private static function number(mixed $v,int $max): int
    {
        if ((!is_string($v)&&!is_int($v))||!preg_match('/^[1-9][0-9]{0,4}$/D',(string)$v)||(int)$v>$max) {
            throw new \InvalidArgumentException('INVALID_REQUEST');
        }
        return (int)$v;
    }
    private static function key(mixed $v): string
    {
        if (!is_string($v)||!preg_match('/^[A-Za-z0-9_-]{1,36}$/D',$v)) throw new \InvalidArgumentException('INVALID_REQUEST');
        return $v;
    }
    private static function utc(array $value): array
    {
        foreach ($value as $k=>$v) {
            if (is_array($v)) $value[$k]=self::utc($v);
            elseif (is_string($v)&&in_array($k,['created_at','joined_at','published_at','received_at','read_at'],true)) {
                $value[$k]=str_replace(' ','T',$v).'Z';
            }
        }
        return $value;
    }
    /** Caller owns the transaction; same active-actor lock as the A read service. */
    private static function readAll(\PDO $db,string $actor,?string $conversation): array
    {
        $lock=$db->prepare('SELECT id FROM users WHERE id=? AND status=1 FOR UPDATE');
        $lock->execute([$actor]);
        if ($lock->fetchColumn()===false) throw new \DomainException('FORBIDDEN');
        if ($conversation===null) {
            $q=$db->prepare('UPDATE app_notification_inbox SET read_at=UTC_TIMESTAMP() WHERE user_id=? AND read_at IS NULL');
            $q->execute([$actor]);
            return ['updated'=>(string)$q->rowCount()];
        }
        $q=$db->prepare('SELECT CAST(c.id AS CHAR) AS id,p.joined_at FROM app_private_conversations c JOIN app_private_members p ON p.conversation_id=c.id WHERE c.public_id=? AND p.user_id=? FOR UPDATE');
        $q->execute([$conversation,$actor]);
        $member=$q->fetch(\PDO::FETCH_ASSOC);
        if (!$member) throw new \DomainException('NOT_FOUND');
        $q=$db->prepare('INSERT INTO app_private_message_receipts(conversation_id,message_id,user_id,read_at) SELECT m.conversation_id,m.id,?,UTC_TIMESTAMP() FROM app_private_messages m LEFT JOIN app_private_message_receipts r ON r.conversation_id=m.conversation_id AND r.message_id=m.id AND r.user_id=? WHERE m.conversation_id=? AND m.created_at>=? AND m.sender_user_id<>? AND r.message_id IS NULL');
        $q->execute([$actor,$actor,$member['id'],$member['joined_at'],$actor]);
        return ['updated'=>(string)$q->rowCount()];
    }

    /**
     * Member-only send into an existing two-party conversation via AppMessagingWrite.
     * Default off CONSUMER_CHAT_SEND_ENABLED. Does not create conversations or publish notices.
     * Trusted policy is exact action=send + conversation public_id target; membership/activity still enforced by Write::send.
     */
    public static function send(Request $request): Response
    {
        if (getenv('CONSUMER_CHAT_SEND_ENABLED') !== '1') {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $conversation = $request->route('id');
        if (!is_string($conversation) || !preg_match('/^[A-Za-z0-9_-]{1,36}$/D', $conversation)) {
            return self::error('NOT_FOUND', 404);
        }
        $db = $ctx['db'];
        $actor = (string) $ctx['session']['user_id'];
        try {
            $type = strtolower(trim(explode(';', (string) $request->header('content-type', ''))[0]));
            $raw = $request->getContent();
            if ($request->get(false) !== [] || $type !== 'application/json' || strlen($raw) > 8192) {
                throw new \InvalidArgumentException('INVALID_REQUEST');
            }
            $body = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
            if (!is_array($body) || array_is_list($body)
                || array_diff(array_keys($body), ['idempotency_key', 'body_text']) !== []
                || array_diff(['idempotency_key', 'body_text'], array_keys($body)) !== []) {
                throw new \InvalidArgumentException('INVALID_REQUEST');
            }
            if (!is_string($body['idempotency_key']) || !preg_match('/^[A-Za-z0-9_-]{1,80}$/D', $body['idempotency_key'])) {
                throw new \InvalidArgumentException('INVALID_REQUEST');
            }
            if (!is_string($body['body_text'])) {
                throw new \InvalidArgumentException('INVALID_REQUEST');
            }
            $db->exec("SET time_zone='+00:00'");
            $db->beginTransaction();
            if (!ConsumerAuthService::recheckConsumerSession($db, $request, $actor)) {
                $db->rollBack();
                return self::error('UNAUTHENTICATED', 401);
            }
            $policy = static function (string $action, string $policyActor, array $targets) use ($actor, $conversation): bool {
                return $action === 'send'
                    && $policyActor === $actor
                    && $targets === [$conversation];
            };
            $row = AppMessagingWrite::send($db, $actor, $conversation, $body['idempotency_key'], $body['body_text'], $policy);
            $db->commit();
            return json(['data' => self::utc($row)])->header(['Cache-Control' => 'no-store']);
        } catch (\JsonException) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('INVALID_REQUEST', 422);
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $code = ($e instanceof \DomainException || $e instanceof \InvalidArgumentException) ? $e->getMessage() : 'SERVICE_UNAVAILABLE';
            $status = match ($code) {
                'INVALID_REQUEST' => 422,
                'NOT_FOUND' => 404,
                'FORBIDDEN' => 403,
                'IDEMPOTENCY_CONFLICT' => 409,
                'CAPABILITY_DISABLED' => 503,
                default => 503,
            };
            if ($status === 503 && $code !== 'CAPABILITY_DISABLED') {
                $code = 'SERVICE_UNAVAILABLE';
            }
            return self::error($code, $status);
        }
    }

    public static function handle(Request $request,string $action): Response
    {
        $ctx=ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) return $ctx;
        $db=$ctx['db']; $actor=(string)$ctx['session']['user_id'];
        try {
            if ($action==='disabled') throw new \DomainException('CAPABILITY_DISABLED');
            $p=$request->get(false);
            $allowed=match($action) {
                'inbox'=>['page','page_size','unread_only'],
                'conversations'=>['page','page_size'],
                'history'=>['before','page_size'],
                default=>[],
            };
            if (array_diff(array_keys($p),$allowed)!==[]||trim((string)$request->getContent())!=='') throw new \InvalidArgumentException('INVALID_REQUEST');
            $page=self::number($p['page']??'1',10000);
            $size=self::number($p['page_size']??'20',100);
            $only=$p['unread_only']??'0';
            if (!in_array($only,['0','1'],true)) throw new \InvalidArgumentException('INVALID_REQUEST');
            $db->exec("SET time_zone='+00:00'");
            $db->beginTransaction();
            $data=match($action) {
                'inbox'=>AppMessagingService::inbox($db,$actor,$page,$size,$only==='1'),
                'notice'=>AppMessagingService::notification($db,$actor,self::key($request->route('id'))),
                'read_notice'=>AppMessagingService::readNotification($db,$actor,self::key($request->route('id'))),
                'conversations'=>AppMessagingService::conversations($db,$actor,$page,$size),
                'history'=>AppMessagingService::history($db,$actor,self::key($request->route('id')),isset($p['before'])?self::key($p['before']):null,$size),
                'read_message'=>AppMessagingService::readMessage($db,$actor,self::key($request->route('id')),self::key($request->route('message_id'))),
                'unread'=>AppMessagingService::unread($db,$actor),
                'read_all_notices'=>self::readAll($db,$actor,null),
                'read_all_chat'=>self::readAll($db,$actor,self::key($request->route('id'))),
                default=>throw new \DomainException('CAPABILITY_DISABLED'),
            };
            $db->commit();
            return json(['data'=>self::utc($data)])->header(['Cache-Control'=>'no-store']);
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            $code=($e instanceof \DomainException||$e instanceof \InvalidArgumentException)?$e->getMessage():'SERVICE_UNAVAILABLE';
            $status=match($code) {'INVALID_REQUEST'=>422,'NOT_FOUND'=>404,'FORBIDDEN'=>403,'CAPABILITY_DISABLED'=>503,default=>503};
            if ($status===503&&$code!=='CAPABILITY_DISABLED') $code='SERVICE_UNAVAILABLE';
            return self::error($code,$status);
        }
    }
}
