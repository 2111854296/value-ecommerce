<?php
declare(strict_types=1);
// Local PHP development server only, not a production route or deployment.
$_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__) . '/src/public/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
require $_SERVER['SCRIPT_FILENAME'];
