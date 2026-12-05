<?php
// Authorized test preview only. Never print password, hashes, tokens or database errors.
declare(strict_types=1);
$stage = 'input';
$temp = null;
$pdo = null;
$committed = false;
try {
    // Explicit one-time initialization of the isolated synthetic preview account.
    $internalDefault = ($argv[1] ?? '') === '--internal-preview-default';
    $password = $internalDefault ? null : getenv('VALUE_ADMIN_RESET_PASSWORD');
    if (!$internalDefault && (!is_string($password) || !preg_match('/^[!-~]{16,64}$/D', $password)
        || !preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password)
        || !preg_match('/[0-9]/', $password))) {
        throw new RuntimeException('Set a strong password through the approved secret.');
    }
    $stage = 'scope';
    if (getenv('VALUE_DB_HOST') !== '127.0.0.1' ||
        getenv('VALUE_DB_PORT') !== '18766' ||
        getenv('VALUE_DB_NAME') !== 'value_ecommerce_preview' ||
        getenv('VALUE_DB_USER') !== 'preview_app') {
        throw new RuntimeException('Unexpected DB.');
    }
    $base = getenv('HOME').'/.local/share/value-ecommerce-admin-preview';
    $private = $base.'/private';
    $file = $private.'/admin-password';
    if (is_link($base) || is_link($private) || is_link($file) ||
        !is_file($base.'/.value-ecommerce-managed') || !is_file($file) ||
        (fileperms($file) & 0777) !== 0600 || (fileperms($private) & 0077) !== 0) {
        throw new RuntimeException('Unexpected credential file.');
    }
    $stage = 'connect';
    $pdo = new PDO('mysql:host=127.0.0.1;port=18766;dbname=value_ecommerce_preview;charset=utf8mb4',
        'preview_app', (string)getenv('VALUE_DB_PASSWORD'), [
          PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
          PDO::ATTR_EMULATE_PREPARES => false,
          PDO::ATTR_TIMEOUT => 5,
        ]);
    $stage = 'scope-check';
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'value_ecommerce_preview') {
        throw new RuntimeException('Unexpected DB.');
    }
    $pdo->beginTransaction();
    $q = $pdo->prepare("SELECT c.user_id, c.login_name, c.password_hash FROM auth_credentials c JOIN users u ON u.id=c.user_id
      WHERE c.user_id=1 AND BINARY c.login_name='admin' AND BINARY u.public_id='preview-admin' AND u.status=1
      AND EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=c.user_id AND r.code='platform-admin' AND r.scope='platform') FOR UPDATE");
    $q->execute();
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row || $q->fetch(PDO::FETCH_ASSOC)) throw new RuntimeException('Unexpected account.');
    if ($internalDefault) $password = $row['login_name'];
    $stage = 'stage-file';
    $temp = tempnam($private, '.admin-password-reset-');
    if ($temp === false || dirname($temp) !== $private || !chmod($temp, 0600)
        || file_put_contents($temp, $password."\n", LOCK_EX) !== strlen($password)+1) {
        throw new RuntimeException('Cannot stage credential file.');
    }
    $stage = 'update';
    $hash = password_hash($password, PASSWORD_BCRYPT);
    if (!is_string($hash) || !password_verify($password, $hash)) throw new RuntimeException('Hash failed.');
    $q = $pdo->prepare("UPDATE auth_credentials SET password_hash=?, failed_attempts=0, locked_until=NULL WHERE user_id=1 AND BINARY login_name='admin'");
    $q->execute([$hash]);
    if ($q->rowCount() !== 1) throw new RuntimeException('Unexpected credential update.');
    $q = $pdo->prepare('UPDATE auth_sessions SET revoked_at=UTC_TIMESTAMP() WHERE user_id=1 AND revoked_at IS NULL');
    $q->execute();
    $q = $pdo->prepare('SELECT COUNT(*) FROM auth_sessions WHERE user_id=1 AND revoked_at IS NULL');
    $q->execute();
    if ((int)$q->fetchColumn() !== 0) throw new RuntimeException('Unexpected active session.');
    $stage = 'commit';
    $pdo->commit();
    $committed = true;
    $stage = 'sync-file';
    if (!rename($temp,$file)) throw new RuntimeException('Credential sync failed.');
    $temp = null;
    clearstatcache(true,$file);
    if ((fileperms($file)&0777)!==0600 || !hash_equals($password."\n",(string)file_get_contents($file))) {
        throw new RuntimeException('Credential sync verification failed.');
    }
    echo "Test admin password updated; historical sessions revoked; private credential file synchronized.\n";
} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    if (is_string($temp) && is_file($temp)) @unlink($temp);
    fwrite(STDERR, 'Reset stopped at '.$stage.'; database_commit='.($committed?'yes':'not-confirmed').". No credential values logged.\n");
    exit(1);
}
