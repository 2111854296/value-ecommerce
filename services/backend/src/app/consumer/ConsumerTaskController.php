<?php
declare(strict_types=1);
namespace app\consumer;

use app\ConsumerTaskRead;
use think\Request;
use think\Response;

final class ConsumerTaskController
{
    private static function error(string $code,int $status):Response
    {
        return json(['code'=>$code,'message'=>$code],$status)->header(['Cache-Control'=>'no-store']);
    }
    public static function handle(Request $request,string $action):Response
    {
        if (getenv('CONSUMER_TASKS_ENABLED')!=='1') return self::error('CAPABILITY_DISABLED',503);
        $ctx=ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) return $ctx;
        try {
            $query=$request->get(false);
            if (!is_array($query)||trim((string)$request->getContent())!=='') return self::error('INVALID_REQUEST',422);
            if ($action==='detail') {
                if ($query!==[]) return self::error('INVALID_REQUEST',422);
                $query=['id'=>$request->route('id')];
            }
            $db=$ctx['db'];$db->beginTransaction();
            $data=ConsumerTaskRead::read($db,(string)$ctx['session']['user_id'],$action,$query);
            $db->commit();
            return json(['data'=>$data])->header(['Cache-Control'=>'no-store']);
        } catch (\InvalidArgumentException) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('INVALID_REQUEST',422);
        } catch (\DomainException $e) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return $e->getMessage()==='NOT_FOUND'?self::error('NOT_FOUND',404):self::error('FORBIDDEN',403);
        } catch (\Throwable) {
            if (isset($db)&&$db->inTransaction()) $db->rollBack();
            return self::error('SERVICE_UNAVAILABLE',503);
        }
    }

    /**
     * Buyer evidence submission only. Stores unverified evidence_hash; never awards contribution or marks complete.
     */
    public static function submit(Request $request): Response
    {
        if (getenv('CONSUMER_TASK_SUBMIT_ENABLED') !== '1') {
            return self::error('CAPABILITY_DISABLED', 503);
        }
        $ctx = ConsumerAuthService::consumerContext($request);
        if ($ctx instanceof Response) {
            return $ctx;
        }
        $taskId = $request->route('id');
        if (!is_string($taskId) || !preg_match('/^[1-9][0-9]{0,19}$/D', $taskId)) {
            return self::error('NOT_FOUND', 404);
        }
        try {
            $type = strtolower(trim(explode(';', (string) $request->header('content-type', ''))[0]));
            $raw = $request->getContent();
            if ($request->get(false) !== [] || $type !== 'application/json' || strlen($raw) > 8192) {
                throw new \InvalidArgumentException();
            }
            $body = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
            if (!is_array($body) || array_is_list($body)
                || array_diff(array_keys($body), ['idempotency_key', 'evidence_hash']) !== []
                || array_diff(['idempotency_key', 'evidence_hash'], array_keys($body)) !== []) {
                throw new \InvalidArgumentException();
            }
            if (!is_string($body['idempotency_key']) || !preg_match('/^[a-z0-9_-]{1,80}$/D', $body['idempotency_key'])) {
                throw new \InvalidArgumentException();
            }
            if (!is_string($body['evidence_hash']) || !preg_match('/^[a-f0-9]{64}$/D', $body['evidence_hash'])) {
                throw new \InvalidArgumentException();
            }

            $db = $ctx['db'];
            $buyer = (string) $ctx['session']['user_id'];
            $db->beginTransaction();
            if (!ConsumerAuthService::recheckConsumerSession($db, $request, $buyer)) {
                $db->rollBack();
                return self::error('UNAUTHENTICATED', 401);
            }
            $task = $db->prepare("SELECT id FROM task_definitions WHERE id=CAST(? AS UNSIGNED) AND BINARY state='published' FOR UPDATE");
            $task->execute([$taskId]);
            if ($task->fetchColumn() === false) {
                $db->rollBack();
                return self::error('NOT_FOUND', 404);
            }

            $existing = $db->prepare('SELECT CAST(id AS CHAR) AS id,CAST(task_id AS CHAR) AS task_id,state,created_at,evidence_hash,event_key FROM task_submissions WHERE task_id=CAST(? AS UNSIGNED) AND user_id=CAST(? AS UNSIGNED) AND event_key=? FOR UPDATE');
            $existing->execute([$taskId, $buyer, $body['idempotency_key']]);
            $prior = $existing->fetch(\PDO::FETCH_ASSOC);
            if ($prior !== false) {
                if ((string) $prior['evidence_hash'] !== $body['evidence_hash'] || (string) $prior['state'] !== 'unverified') {
                    throw new \DomainException('IDEMPOTENCY_CONFLICT');
                }
                $db->commit();
                return json(['data' => ['record' => [
                    'id' => (string) $prior['id'],
                    'task_id' => (string) $prior['task_id'],
                    'state' => $prior['state'],
                    'created_at' => $prior['created_at'],
                ]]])->header(['Cache-Control' => 'no-store']);
            }

            try {
                $insert = $db->prepare('INSERT INTO task_submissions(task_id,user_id,actor_user_id,event_key,evidence_hash,state) VALUES(?,?,?,?,?,"unverified")');
                $insert->execute([$taskId, $buyer, $buyer, $body['idempotency_key'], $body['evidence_hash']]);
            } catch (\PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    throw new \DomainException('IDEMPOTENCY_CONFLICT');
                }
                throw $e;
            }
            $id = (string) $db->lastInsertId();
            $q = $db->prepare('SELECT CAST(id AS CHAR) AS id,CAST(task_id AS CHAR) AS task_id,state,created_at FROM task_submissions WHERE id=CAST(? AS UNSIGNED) AND user_id=CAST(? AS UNSIGNED)');
            $q->execute([$id, $buyer]);
            $row = $q->fetch(\PDO::FETCH_ASSOC);
            if ($row === false) {
                throw new \RuntimeException('Missing task submission projection');
            }
            $db->commit();
            return json(['data' => ['record' => $row]])->header(['Cache-Control' => 'no-store']);
        } catch (\InvalidArgumentException|\JsonException) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('INVALID_REQUEST', 422);
        } catch (\DomainException $e) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return $e->getMessage() === 'IDEMPOTENCY_CONFLICT'
                ? self::error('IDEMPOTENCY_CONFLICT', 409)
                : self::error('SERVICE_UNAVAILABLE', 503);
        } catch (\Throwable) {
            if (isset($db) && $db instanceof \PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            return self::error('SERVICE_UNAVAILABLE', 503);
        }
    }
}
