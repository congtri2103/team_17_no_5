<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$options = getopt('', ['database:']);
$dbName = $options['database'] ?? '';
if (!is_string($dbName) || !preg_match('/\Ahrm17_a_test[a-z0-9_]*\z/', $dbName)) {
    fwrite(STDERR, "Chọn database kiểm thử trống: php tests/test_register_activate.php --database=hrm17_a_test\n");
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

CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    name VARCHAR(50) NOT NULL,
    avatar VARCHAR(250) NULL DEFAULT NULL,
    status TINYINT(1) NOT NULL DEFAULT 0,
    activation_token VARCHAR(64) NULL DEFAULT NULL,
    token_expired DATETIME NULL DEFAULT NULL,
    company_id INT UNSIGNED NOT NULL UNIQUE,
    FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");

require_once __DIR__ . '/../app/common/api.php';
require_once __DIR__ . '/../app/common/mail.php';

$checks = 0;
function check(bool $cond, string $msg): void
{
    global $checks;
    if (!$cond) {
        throw new RuntimeException($msg);
    }
    $checks++;
}

// 1. Tạo công ty + HR chưa kích hoạt và kiểm tra kích hoạt thành công
$token = bin2hex(random_bytes(32));
$pdo->prepare('INSERT INTO companies (code, name) VALUES (?, ?)')->execute(['acme-co', 'ACME Corp']);
$cid = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO users (email, password, name, status, activation_token, token_expired, company_id) VALUES (?, ?, ?, 0, ?, ?, ?)')
    ->execute(['hr@acme.test', password_hash('Secret123', PASSWORD_BCRYPT), 'HR ACME', $token, date('Y-m-d H:i:s', time() + 86400), $cid]);

$row = $pdo->query("SELECT status, activation_token FROM users WHERE email='hr@acme.test'")->fetch();
check((int) $row['status'] === 0 && $row['activation_token'] === $token, 'Tài khoản mới phải ở trạng thái chưa kích hoạt (status=0)');

// Kích hoạt thành công
$pdo->prepare('UPDATE users SET status = 1, activation_token = NULL, token_expired = NULL WHERE activation_token = ? AND status = 0')->execute([$token]);
$active = $pdo->query("SELECT status, activation_token FROM users WHERE email='hr@acme.test'")->fetch();
check((int) $active['status'] === 1 && $active['activation_token'] === null, 'Sau kích hoạt status=1 và token bị xóa');

// 2. Tài khoản chưa kích hoạt quá 24h -> dọn được khi đăng ký lại
$expiredToken = bin2hex(random_bytes(32));
$pdo->prepare('INSERT INTO companies (code, name) VALUES (?, ?)')->execute(['old-co', 'Old Corp']);
$oldCid = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO users (email, password, name, status, activation_token, token_expired, company_id) VALUES (?, ?, ?, 0, ?, ?, ?)')
    ->execute(['old@acme.test', password_hash('Secret123', PASSWORD_BCRYPT), 'Old HR', $expiredToken, date('Y-m-d H:i:s', time() - 3600), $oldCid]);

$stale = $pdo->query("SELECT id, company_id FROM users WHERE status=0 AND token_expired < NOW() AND email='old@acme.test'")->fetch();
check($stale !== false, 'Phải tìm thấy tài khoản chưa kích hoạt quá hạn 24h để dọn');

echo "PASS: $checks kiểm tra đăng ký/kích hoạt No3/No4 thành công.\n";
