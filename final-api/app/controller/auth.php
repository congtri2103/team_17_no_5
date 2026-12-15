<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/auth.php';

api_init();

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$action = (string) ($_GET['action'] ?? '');

if ($method === 'GET') {
    $auth = require_auth(null, false);
    json_response(true, 'Phiên đăng nhập hợp lệ.', $auth);
}

if ($method !== 'POST') {
    throw new ApiException(405, 'Phương thức không được hỗ trợ.');
}

if ($action === 'logout') {
    require_auth(null, true);
    auth_logout_session();
    json_response(true, 'Đăng xuất thành công.', null);
}

if ($action !== '' && $action !== 'login') {
    throw new ApiException(400, 'Hành động không hợp lệ.');
}

$body = read_json_body();
$companyCode = strtolower(trim((string) ($body['company_code'] ?? '')));
$username = trim((string) ($body['username'] ?? ''));
$password = (string) ($body['password'] ?? '');
$dummyHash = '$2y$10$abcdefghijklmnopqrstuvABCDEFGHIJKLMNOPQRSTUVWXYZ01234';

$errors = [];
if ($username === '') {
    $errors['username'] = 'Vui lòng nhập email hoặc tên đăng nhập.';
}
if ($password === '') {
    $errors['password'] = 'Vui lòng nhập mật khẩu.';
}
if ($errors !== []) {
    throw new ApiException(422, 'Vui lòng nhập đầy đủ thông tin đăng nhập.', $errors);
}

$pdo = db();

if ($companyCode !== '') {
    $stmt = $pdo->prepare(
        'SELECT e.id, e.company_id, e.password, e.status, u.status AS hr_status
         FROM companies c
         INNER JOIN employees e ON e.company_id = c.id
         INNER JOIN users u ON u.company_id = c.id
         WHERE c.code = :code AND e.email = :email
         LIMIT 1'
    );
    $stmt->execute([
        'code' => $companyCode,
        'email' => $username,
    ]);
    $row = $stmt->fetch();

    if (!$row
        || (int) $row['status'] !== 1
        || $row['password'] === null
        || (int) $row['hr_status'] !== 1
    ) {
        auth_verify_password($password, $dummyHash);
        throw new ApiException(401, 'Mã công ty, email hoặc mật khẩu không đúng.');
    }

    if (!auth_verify_password($password, (string) $row['password'])) {
        throw new ApiException(401, 'Mã công ty, email hoặc mật khẩu không đúng.');
    }

    $update = $pdo->prepare(
        'UPDATE employees SET last_login = :last_login WHERE id = :id AND company_id = :company_id'
    );
    $update->execute([
        'last_login' => date('Y-m-d H:i:s'),
        'id' => (int) $row['id'],
        'company_id' => (int) $row['company_id'],
    ]);

    auth_login_session([
        'role' => 'employee',
        'id' => (int) $row['id'],
        'company_id' => (int) $row['company_id'],
        'login_at' => date('Y-m-d H:i'),
    ]);

    $verified = require_employee(false, $pdo);
    json_response(true, 'Đăng nhập thành công.', $verified);
}

// Không nhập mã công ty: tìm trong bảng users (HR) trước.
$stmtUser = $pdo->prepare(
    'SELECT id, company_id, password, status FROM users WHERE email = :email LIMIT 1'
);
$stmtUser->execute(['email' => $username]);
$userRow = $stmtUser->fetch();

if ($userRow) {
    if (!auth_verify_password($password, (string) $userRow['password'])) {
        throw new ApiException(401, 'Tài khoản hoặc mật khẩu không đúng.');
    }
    $status = (int) $userRow['status'];
    if ($status === 0) {
        throw new ApiException(403, 'Tài khoản HR chưa được kích hoạt.');
    }
    if ($status !== 1) {
        throw new ApiException(403, 'Tài khoản HR đã bị khóa.');
    }

    $update = $pdo->prepare('UPDATE users SET last_login = :last_login WHERE id = :id');
    $update->execute([
        'last_login' => date('Y-m-d H:i:s'),
        'id' => (int) $userRow['id'],
    ]);

    auth_login_session([
        'role' => 'hr',
        'id' => (int) $userRow['id'],
        'company_id' => (int) $userRow['company_id'],
        'login_at' => date('Y-m-d H:i'),
    ]);

    $verified = require_hr(false, $pdo);
    json_response(true, 'Đăng nhập thành công.', $verified);
}

// Không có trong users: tìm trong bảng admins theo login_id.
$stmtAdmin = $pdo->prepare(
    'SELECT id, password, actived_flag FROM admins WHERE login_id = :login_id LIMIT 1'
);
$stmtAdmin->execute(['login_id' => $username]);
$adminRow = $stmtAdmin->fetch();

if (!$adminRow) {
    auth_verify_password($password, $dummyHash);
    throw new ApiException(401, 'Tài khoản hoặc mật khẩu không đúng.');
}
if (!auth_verify_password($password, (string) $adminRow['password'])) {
    throw new ApiException(401, 'Tài khoản hoặc mật khẩu không đúng.');
}
if ((int) $adminRow['actived_flag'] !== 1) {
    throw new ApiException(403, 'Tài khoản quản trị đã bị vô hiệu hóa.');
}

auth_login_session([
    'role' => 'admin',
    'id' => (int) $adminRow['id'],
    'login_at' => date('Y-m-d H:i'),
]);

$verified = require_admin(false, $pdo);
json_response(true, 'Đăng nhập thành công.', $verified);
