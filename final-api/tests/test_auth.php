<?php
// Chỉ chạy qua CLI trên database kiểm thử trống có tiền tố hrm17_a_test.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

ob_start();

$options = getopt('', ['database:']);
$dbName = $options['database'] ?? '';
if (!is_string($dbName) || !preg_match('/\Ahrm17_a_test[a-z0-9_]*\z/', $dbName)) {
    fwrite(STDERR, "Chọn database kiểm thử trống: php tests/test_auth.php --database=hrm17_a_test\n");
    exit(1);
}

$host = getenv('HRM_TEST_HOST') ?: '127.0.0.1';
$port = (int) (getenv('HRM_TEST_PORT') ?: 3306);
$user = getenv('HRM_TEST_USER') ?: 'root';
$pass = getenv('HRM_TEST_PASSWORD') ?: '';

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $dbName),
    $user,
    $pass,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);

if ($pdo->query('SHOW TABLES')->fetch()) {
    fwrite(STDERR, "DB $dbName đã có bảng: dừng để bảo vệ dữ liệu.\n");
    exit(1);
}

$pdo->exec("
CREATE TABLE companies (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(20) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE admins (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    login_id VARCHAR(20) NOT NULL UNIQUE,
    password VARCHAR(64) NOT NULL,
    actived_flag TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    name VARCHAR(50) NOT NULL,
    avatar VARCHAR(250) NULL DEFAULT NULL,
    status TINYINT(1) NOT NULL DEFAULT 1,
    company_id INT UNSIGNED NOT NULL UNIQUE,
    FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE employees (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    department_id INT UNSIGNED NULL,
    code VARCHAR(10) NOT NULL,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    password VARCHAR(255) NULL,
    avatar VARCHAR(250) NULL DEFAULT NULL,
    status TINYINT(1) NOT NULL DEFAULT 1,
    FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");

$adminHash = password_hash('AdminDemo@123', PASSWORD_BCRYPT);
$hrHash = password_hash('HrDemo@123', PASSWORD_BCRYPT);
$empHash = password_hash('Demo@12345', PASSWORD_BCRYPT);

$stmtComp = $pdo->prepare('INSERT INTO companies (id, code, name) VALUES (?, ?, ?)');
$stmtComp->execute([10, 'techviet', 'TechViet']);
$stmtComp->execute([20, 'novasoft', 'NovaSoft']);

$stmtAdmin = $pdo->prepare('INSERT INTO admins (id, login_id, password, actived_flag) VALUES (?, ?, ?, ?)');
$stmtAdmin->execute([1, 'admin001', $adminHash, 1]);
$stmtAdmin->execute([2, 'admin002', $adminHash, 0]);

$stmtUser = $pdo->prepare('INSERT INTO users (id, email, password, name, avatar, status, company_id) VALUES (?, ?, ?, ?, ?, ?, ?)');
$stmtUser->execute([100, 'hr1@company1.demo', $hrHash, 'HR TechViet', '', 1, 10]);
$stmtUser->execute([200, 'hr2@company2.demo', $hrHash, 'HR NovaSoft', '', 2, 20]);

$stmtEmp = $pdo->prepare('INSERT INTO employees (id, company_id, department_id, code, name, email, password, avatar, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
$stmtEmp->execute([1001, 10, null, 'NV0002', 'Nhân viên TechViet 1', 'nv0002@techviet.example.com', $empHash, '', 1]);
$stmtEmp->execute([1002, 10, null, 'NV0003', 'Nhân viên TechViet (Nghỉ)', 'nv0003@techviet.example.com', $empHash, '', 2]);
$stmtEmp->execute([1003, 10, null, 'NV0004', 'Nhân viên TechViet (Chưa đặt MK)', 'nv0004@techviet.example.com', null, '', 1]);
$stmtEmp->execute([2001, 20, null, 'NV0002', 'Nhân viên NovaSoft (Công ty bị khóa)', 'nv0002@novasoft.example.com', $empHash, '', 1]);

$tmpSessionDir = sys_get_temp_dir() . '/hrm17_auth_test_' . bin2hex(random_bytes(4));
mkdir($tmpSessionDir, 0700, true);
ini_set('session.save_path', $tmpSessionDir);
ini_set('session.use_cookies', '0');

require_once __DIR__ . '/../app/common/api.php';
require_once __DIR__ . '/../app/common/auth.php';

$assertions = 0;
function assert_true(bool $cond, string $msg): void
{
    global $assertions;
    if (!$cond) {
        throw new RuntimeException($msg);
    }
    $assertions++;
}

function expect_api_error(callable $fn, int $expectedStatus, string $label): void
{
    global $assertions;
    try {
        $fn();
    } catch (ApiException $e) {
        if ($e->status !== $expectedStatus) {
            throw new RuntimeException("$label: kỳ vọng HTTP $expectedStatus, thực tế {$e->status} ({$e->getMessage()})");
        }
        $assertions++;
        return;
    }
    throw new RuntimeException("$label: kỳ vọng ném ApiException($expectedStatus) nhưng không có lỗi.");
}

try {
    // 1. Kiểm tra hàm đối chiếu mật khẩu bcrypt
    assert_true(auth_verify_password('AdminDemo@123', $adminHash), 'Mật khẩu Admin bcrypt phải khớp');
    assert_true(!auth_verify_password('SaiMatKhau', $adminHash), 'Mật khẩu sai phải trả false');

    // 2. Chưa đăng nhập -> phải trả 401
    $_SERVER['REQUEST_METHOD'] = 'GET';
    expect_api_error(fn() => require_auth(null, false, $pdo), 401, 'Chưa đăng nhập');

    // 3. Đăng nhập Admin -> kiểm tra GET và chặn sai vai trò HR
    $token = auth_login_session(['role' => 'admin', 'id' => 1]);
    assert_true(strlen($token) === 64, 'CSRF token phải dài 64 ký tự hex');
    $admin = require_admin(false, $pdo);
    assert_true($admin['login_id'] === 'admin001' && $admin['company_id'] === null, 'Thông tin Admin không khớp');
    expect_api_error(fn() => require_hr(false, $pdo), 403, 'Admin không được vào quyền HR');

    // 4. Đăng nhập HR TechViet (company_id = 10) -> kiểm tra CSRF với POST
    $hrToken = auth_login_session(['role' => 'hr', 'id' => 100, 'company_id' => 10]);
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $hr = require_hr(false, $pdo);
    assert_true($hr['company_id'] === 10 && $hr['user_id'] === 100, 'HR phải lấy company_id=10 từ session');

    $_SERVER['REQUEST_METHOD'] = 'POST';
    unset($_SERVER['HTTP_X_CSRF_TOKEN']);
    expect_api_error(fn() => require_hr(true, $pdo), 403, 'POST thiếu X-CSRF-Token phải bị chặn');

    $_SERVER['HTTP_X_CSRF_TOKEN'] = 'sai-token';
    expect_api_error(fn() => require_hr(true, $pdo), 403, 'POST sai X-CSRF-Token phải bị chặn');

    $_SERVER['HTTP_X_CSRF_TOKEN'] = $hrToken;
    $hrPost = require_hr(true, $pdo);
    assert_true($hrPost['company_id'] === 10, 'POST đúng CSRF token phải hợp lệ');

    foreach (['PUT', 'DELETE'] as $writeMethod) {
        $_SERVER['REQUEST_METHOD'] = $writeMethod;
        unset($_SERVER['HTTP_X_CSRF_TOKEN']);
        expect_api_error(fn() => require_hr(true, $pdo), 403, "$writeMethod thiếu X-CSRF-Token phải bị chặn");
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $hrToken;
        $hrWrite = require_hr(true, $pdo);
        assert_true($hrWrite['company_id'] === 10, "$writeMethod đúng CSRF token phải hợp lệ");
    }

    // 4b. HR bị khóa trực tiếp (status = 2) -> bị chặn 403 và hủy session
    $_SERVER['REQUEST_METHOD'] = 'GET';
    auth_login_session(['role' => 'hr', 'id' => 200, 'company_id' => 20]);
    expect_api_error(fn() => require_hr(false, $pdo), 403, 'HR bị khóa phải bị chặn trực tiếp');
    expect_api_error(fn() => require_auth(null, false, $pdo), 401, 'Session HR bị khóa phải bị hủy');

    // 4c. Admin bị vô hiệu hóa (actived_flag = 0) -> bị chặn 403 và hủy session
    auth_login_session(['role' => 'admin', 'id' => 2]);
    expect_api_error(fn() => require_admin(false, $pdo), 403, 'Admin actived_flag=0 phải bị chặn');

    // 4d. Session có company_id không khớp với user/employee -> bị chặn 403
    auth_login_session(['role' => 'hr', 'id' => 100, 'company_id' => 20]);
    expect_api_error(fn() => require_hr(false, $pdo), 403, 'HR sai company_id phải bị chặn');
    auth_login_session(['role' => 'employee', 'id' => 1001, 'company_id' => 20]);
    expect_api_error(fn() => require_employee(false, $pdo), 403, 'NV sai company_id phải bị chặn');

    // 4e. Role lạ trong session -> bị chặn 403
    auth_login_session(['role' => 'hr', 'id' => 100, 'company_id' => 10]);
    $_SESSION['user'] = ['role' => 'guest', 'id' => 100, 'company_id' => 10];
    expect_api_error(fn() => require_auth(null, false, $pdo), 403, 'Role lạ phải bị chặn');

    // 5. Đăng nhập Nhân viên TechViet (đang làm việc)
    $_SERVER['REQUEST_METHOD'] = 'GET';
    auth_login_session(['role' => 'employee', 'id' => 1001, 'company_id' => 10]);
    $emp = require_employee(false, $pdo);
    assert_true($emp['employee_id'] === 1001 && $emp['company_id'] === 10, 'NV phải lấy đúng employee_id & company_id');
    expect_api_error(fn() => require_hr(false, $pdo), 403, 'Nhân viên không được vào quyền HR');

    // 6. Nhân viên đã nghỉ việc (status = 2) -> bị chặn 403 và hủy session
    auth_login_session(['role' => 'employee', 'id' => 1002, 'company_id' => 10]);
    expect_api_error(fn() => require_employee(false, $pdo), 403, 'NV đã nghỉ việc phải bị chặn');
    expect_api_error(fn() => require_auth(null, false, $pdo), 401, 'Session của NV bị chặn phải bị hủy');

    // 7. Nhân viên chưa đặt mật khẩu (password IS NULL) -> bị chặn 403
    auth_login_session(['role' => 'employee', 'id' => 1003, 'company_id' => 10]);
    expect_api_error(fn() => require_employee(false, $pdo), 403, 'NV chưa đặt mật khẩu phải bị chặn');

    // 8. HR NovaSoft bị khóa (status = 2) -> Nhân viên NovaSoft cũng bị chặn 403
    auth_login_session(['role' => 'employee', 'id' => 2001, 'company_id' => 20]);
    expect_api_error(fn() => require_employee(false, $pdo), 403, 'Khóa HR phải khóa luôn nhân viên của công ty đó');

    // 9. Đăng xuất -> session bị xóa sạch
    auth_login_session(['role' => 'admin', 'id' => 1]);
    auth_logout_session();
    expect_api_error(fn() => require_auth(null, false, $pdo), 401, 'Sau khi đăng xuất phải trả 401');

    echo "PASS: $assertions kiểm tra auth.php thành công.\n";
} finally {
    foreach (glob($tmpSessionDir . '/*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($tmpSessionDir);
}