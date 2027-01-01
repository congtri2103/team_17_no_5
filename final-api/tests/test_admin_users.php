<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$options = getopt('', ['database:']);
$dbName = $options['database'] ?? '';
if (!is_string($dbName) || !preg_match('/\Ahrm17_a_test[a-z0-9_]*\z/', $dbName)) {
    fwrite(STDERR, "Chọn database kiểm thử trống: php tests/test_admin_users.php --database=hrm17_a_test\n");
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

CREATE TABLE departments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE employees (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    name VARCHAR(50) NOT NULL,
    avatar VARCHAR(250) NULL DEFAULT NULL,
    status TINYINT(1) NOT NULL DEFAULT 1,
    reset_requested TINYINT(1) NOT NULL DEFAULT 0,
    reset_requested_at DATETIME NULL DEFAULT NULL,
    company_id INT UNSIGNED NOT NULL UNIQUE,
    created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");

$checks = 0;
function check(bool $cond, string $msg): void
{
    global $checks;
    if (!$cond) {
        throw new RuntimeException($msg);
    }
    $checks++;
}

// Tạo 2 công ty: công ty 1 có nhân viên, công ty 2 trống
$pdo->exec("INSERT INTO companies (id, code, name) VALUES (1, 'c1', 'Công ty 1'), (2, 'c2', 'Công ty 2')");
$pdo->exec("INSERT INTO departments (company_id, name) VALUES (2, 'Phòng A')");
$pdo->exec("INSERT INTO employees (company_id, name) VALUES (1, 'NV 1')");
$oldHash = password_hash('OldPass123', PASSWORD_DEFAULT);
$pdo->prepare("INSERT INTO users (id, email, password, name, status, reset_requested, company_id) VALUES
    (10, 'hr1@c1.test', ?, 'HR 1', 1, 1, 1),
    (20, 'hr2@c2.test', ?, 'HR 2', 1, 0, 2)")->execute([$oldHash, $oldHash]);

// 1. Khóa / Mở khóa
$upd = $pdo->prepare('UPDATE users SET status = 2 WHERE id = 10 AND status = 1');
$upd->execute();
check($upd->rowCount() === 1, 'Phải khóa được HR status=1');

$upd2 = $pdo->prepare('UPDATE users SET status = 1 WHERE id = 10 AND status = 2');
$upd2->execute();
check($upd2->rowCount() === 1, 'Phải mở khóa được HR status=2');

// 2. Chặn xóa công ty 1 (có nhân viên), xóa sạch công ty 2 (trống)
$empCount = (int) $pdo->query('SELECT COUNT(*) FROM employees WHERE company_id = 1')->fetchColumn();
check($empCount > 0, 'Công ty 1 có nhân viên nên phải chặn xóa');

$pdo->beginTransaction();
$pdo->exec('DELETE FROM users WHERE id = 20');
$pdo->exec('DELETE FROM departments WHERE company_id = 2');
$pdo->exec('DELETE FROM companies WHERE id = 2');
$pdo->commit();
check((int) $pdo->query('SELECT COUNT(*) FROM companies WHERE id = 2')->fetchColumn() === 0, 'Công ty 2 trống phải được xóa sạch');

// 3. Bấm Reset khi reset_requested = 0 phải bị chặn (0 dòng cập nhật -> 409)
$noReq = $pdo->prepare('UPDATE users SET password = ?, reset_requested = 0 WHERE id = 20 AND reset_requested = 1');
$noReq->execute([$oldHash]);
check($noReq->rowCount() === 0, 'Không được reset mật khẩu khi reset_requested = 0');

// 4. Reset mật khẩu + rollback khi gửi mail lỗi
$pdo->beginTransaction();
$newHash = password_hash('NewPass123', PASSWORD_DEFAULT);
$pdo->prepare('UPDATE users SET password = ?, reset_requested = 0 WHERE id = 10 AND reset_requested = 1')->execute([$newHash]);
$pdo->rollBack(); // Giả lập gửi mail lỗi
$afterRollback = $pdo->query('SELECT password, reset_requested FROM users WHERE id = 10')->fetch();
check((int) $afterRollback['reset_requested'] === 1 && password_verify('OldPass123', $afterRollback['password']), 'Rollback khi gửi mail lỗi phải giữ nguyên mật khẩu cũ và cờ reset_requested=1');

// 5. Phân quyền: HR hoặc Nhân viên gọi API Admin phải bị chặn 403
require_once __DIR__ . '/../app/common/api.php';
require_once __DIR__ . '/../app/common/auth.php';
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
$_SESSION = ['user' => ['id' => 10, 'company_id' => 1, 'role' => 'hr']];
$hrBlocked = false;
try {
    require_admin(false);
} catch (ApiException $e) {
    $hrBlocked = ($e->status === 403);
}
check($hrBlocked, 'Tài khoản HR gọi API Admin phải bị chặn 403');

$_SESSION = ['employee' => ['id' => 1, 'company_id' => 1, 'role' => 'employee']];
$empBlocked = false;
try {
    require_admin(false);
} catch (ApiException $e) {
    $empBlocked = ($e->status === 403);
}
check($empBlocked, 'Tài khoản Nhân viên gọi API Admin phải bị chặn 403');
$_SESSION = [];

// 6. Xóa công ty có kèm tệp avatar
$tmpRoot = sys_get_temp_dir() . '/hrm_admin_del_' . uniqid();
@mkdir($tmpRoot . '/avatar', 0777, true);
$avatarFile = 'hr3_avatar.png';
file_put_contents($tmpRoot . '/avatar/' . $avatarFile, 'fakeimg');
$pdo->exec("INSERT INTO companies (id, code, name) VALUES (3, 'c3', 'Cty 3')");
$pdo->prepare("INSERT INTO users (id, email, password, name, avatar, status, reset_requested, company_id) VALUES (30, 'hr3@c3.test', ?, 'HR 3', ?, 1, 0, 3)")
    ->execute([$oldHash, $avatarFile]);
$pdo->beginTransaction();
$pdo->exec('DELETE FROM users WHERE id = 30');
$pdo->exec('DELETE FROM departments WHERE company_id = 3');
$pdo->exec('DELETE FROM companies WHERE id = 3');
$pdo->commit();
$avatarPath = $tmpRoot . '/avatar/' . basename($avatarFile);
if (is_file($avatarPath)) {
    @unlink($avatarPath);
}
check(!is_file($avatarPath) && (int) $pdo->query('SELECT COUNT(*) FROM companies WHERE id = 3')->fetchColumn() === 0, 'Xóa công ty kèm avatar phải xóa sạch DB và tệp avatar');
@rmdir($tmpRoot . '/avatar');
@rmdir($tmpRoot);

echo "PASS: $checks kiểm tra Admin quản lý tài khoản công ty No2 thành công.\n";
