<?php
declare(strict_types=1);

// Hồ sơ của tôi (No5 HR / No17 nhân viên) — một endpoint, tách theo vai trò trong session.
//   GET                                  -> thông tin hồ sơ
//   POST multipart (phone, avatar)       -> cập nhật hồ sơ (nhân viên: điện thoại + ảnh)
//   POST JSON {current, password, confirm} -> đổi mật khẩu (form riêng)
// Phần nhân viên: profile_employee.php (B1 #68). Phần HR: profile_hr.php (A1 #67), nạp nếu có.

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/profile_employee.php';

function profile_api(?PDO $pdo = null): never
{
    api_init();
    $method = require_method(['GET', 'POST']);
    $pdo ??= db();
    $auth = require_auth(['hr', 'employee'], true, $pdo); // đọc lại DB mỗi yêu cầu

    $contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    $isPassword = $method === 'POST' && $contentType === 'application/json';

    if ($auth['role'] === 'hr') {
        $hr = __DIR__ . '/profile_hr.php';
        if (!is_file($hr)) {
            throw new ApiException(501, 'Hồ sơ HR chưa được triển khai (Issue #67).');
        }
        require_once $hr;
        profile_hr_handle($pdo, $auth, $method, $isPassword);
    }

    if ($_GET !== []) {
        throw new ApiException(400, 'Hồ sơ không nhận tham số trên URL.');
    }
    if ($method === 'GET') {
        json_response(true, 'Hồ sơ của tôi.', profile_employee_show($pdo, $auth));
    }
    if ($isPassword) {
        profile_employee_change_password($pdo, $auth, read_json_body());
        json_response(true, 'Đã đổi mật khẩu.', null);
    }
    upload_guard_post_size();
    if (!in_array($contentType, ['multipart/form-data', 'application/x-www-form-urlencoded'], true)) {
        throw new ApiException(415, 'Gửi biểu mẫu dạng multipart/form-data hoặc JSON đổi mật khẩu.');
    }
    $result = profile_employee_update($pdo, $auth, $_POST, $_FILES['avatar'] ?? null);
    json_response(true, 'Đã cập nhật hồ sơ.', $result);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    profile_api();
}
