<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/profile_hr.php';

function profile_api(?PDO $pdo = null): never
{
    api_init();
    $method = require_method(['GET', 'POST']);
    $pdo ??= db();
    $auth = require_auth(['hr', 'employee'], true, $pdo);

    $contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    $isPassword = $method === 'POST' && $contentType === 'application/json';

    if ($auth['role'] === 'hr') {
        profile_hr_handle($pdo, $auth, $method, $isPassword);
    }

    throw new ApiException(501, 'Hồ sơ nhân viên chưa được triển khai (Issue #68).');
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    profile_api();
}
