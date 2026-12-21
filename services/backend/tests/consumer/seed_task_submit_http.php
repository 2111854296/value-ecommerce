<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || getenv('VALUE_DB_NAME')!=='consumer_api_ci' || getenv('RUNNER_ENVIRONMENT')!=='github-hosted') exit(1);
$db=new PDO('mysql:host='.getenv('VALUE_DB_HOST').';port='.getenv('VALUE_DB_PORT').';dbname='.getenv('VALUE_DB_NAME').';charset=utf8mb4',
    getenv('VALUE_DB_USER'),getenv('VALUE_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->beginTransaction();
try {
    $q=$db->prepare('SELECT user_id FROM auth_credentials WHERE login_name=?');
    $q->execute(['ci-consumer-a']);$a=$q->fetchColumn();
    if (!$a) throw new RuntimeException('Missing fixture user');
    $db->prepare("INSERT INTO task_definitions(task_key,actor_user_id,kind,title,state) VALUES(?,?,?,?,?)")
        ->execute(['ci-task-submit-published',(int)$a,'checkin','CI Submit Task','published']);
    $published=(string)$db->lastInsertId();
    $db->prepare("INSERT INTO task_definitions(task_key,actor_user_id,kind,title,state) VALUES(?,?,?,?,?)")
        ->execute(['ci-task-submit-draft',(int)$a,'checkin','CI Draft Task','draft']);
    $draft=(string)$db->lastInsertId();
    $db->commit();
    echo json_encode(['published_task_id'=>$published,'draft_task_id'=>$draft], JSON_THROW_ON_ERROR), "\n";
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    throw $e;
}
