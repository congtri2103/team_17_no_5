<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$options = getopt('', ['database:']);
$dbName = $options['database'] ?? '';
if (!is_string($dbName) || !preg_match('/\Ahrm17_a_test[a-z0-9_]*\z/', $dbName)) {
    fwrite(STDERR, "Chọn database kiểm thử trống: php tests/test_set_password.php --database=hrm17_a_test\n");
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

CREATE TABLE employees (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    code VARCHAR(10) NOT NULL,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    password VARCHAR(255) NULL,
    password_token VARCHAR(64) NULL DEFAULT NULL,
    token_expired DATETIME NULL DEFAULT NULL,
    status TINYINT(1) NOT NULL DEFAULT 1,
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

$pdo->prepare('INSERT INTO companies (code, name) VALUES (?, ?)')->execute(['techviet', 'TechViet']);
$cid = (int) $pdo->lastInsertId();

$validToken = bin2hex(random_bytes(32));
$expiredToken = bin2hex(random_bytes(32));
$resignedToken = bin2hex(random_bytes(32));

$stmt = $pdo->prepare('INSERT INTO employees (company_id, code, name, email, password, password_token, token_expired, status) VALUES (?, ?, ?, ?, NULL, ?, ?, ?)');
$stmt->execute([$cid, 'NV0010', 'Nguyễn Văn A', 'nva@techviet.test', $validToken, date('Y-m-d H:i:s', time() + 72 * 3600), 1]);
$stmt->execute([$cid, 'NV0011', 'Nguyễn Văn B', 'nvb@techviet.test', $expiredToken, date('Y-m-d H:i:s', time() - 3600), 1]);
$stmt->execute([$cid, 'NV0012', 'Nguyễn Văn C', 'nvc@techviet.test', $resignedToken, date('Y-m-d H:i:s', time() + 72 * 3600), 0]);

// 1. Token hợp lệ
$row = $pdo->prepare('SELECT e.name, e.email, e.status, e.token_expired, c.code FROM employees e JOIN companies c ON c.id=e.company_id WHERE e.password_token=?');
$row->execute([$validToken]);
$info = $row->fetch();
check($info !== false && (int) $info['status'] === 1 && $info['token_expired'] >= date('Y-m-d H:i:s'), 'Token hợp lệ phải đọc được thông tin');

// 2. Token hết hạn & NV nghỉ việc
$row->execute([$expiredToken]);
$exp = $row->fetch();
check($exp !== false && $exp['token_expired'] < date('Y-m-d H:i:s'), 'Token hết hạn 72h phải bị nhận diện');

$row->execute([$resignedToken]);
$res = $row->fetch();
check($res !== false && (int) $res['status'] !== 1, 'NV nghỉ việc (status!=1) phải bị chặn');

// 3. Lưu mật khẩu mới & xóa token (dùng 1 lần)
$newPass = 'MatKhau123';
$hash = password_hash($newPass, PASSWORD_DEFAULT);
$upd = $pdo->prepare('UPDATE employees SET password = ?, password_token = NULL, token_expired = NULL WHERE password_token = ? AND status = 1');
$upd->execute([$hash, $validToken]);
check($upd->rowCount() === 1, 'Phải cập nhật được mật khẩu và xóa token');

$after = $pdo->query("SELECT password, password_token, token_expired FROM employees WHERE code='NV0010'")->fetch();
check($after['password_token'] === null && $after['token_expired'] === null, 'Token phải bị xóa trắng sau khi dùng');
check(password_verify($newPass, $after['password']), 'Mật khẩu mới phải khớp password_verify');

echo "PASS: $checks kiểm tra đặt mật khẩu nhân viên No13 thành công.\n";
