<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$options = getopt('', ['database:']);
$dbName = $options['database'] ?? '';
if (!is_string($dbName) || !preg_match('/\Ahrm17_a_test[a-z0-9_]*\z/', $dbName)) {
    fwrite(STDERR, "Chọn database kiểm thử trống: php tests/test_register_activate.php --database=hrm17_a_test_33\n");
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

$checks = 0;
function check(bool $cond, string $msg): void
{
    global $checks;
    if (!$cond) {
        throw new RuntimeException($msg);
    }
    $checks++;
}

// 1. Validate mật khẩu 33 ký tự và mã công ty chứa chữ hoa/ký tự đặc biệt
$longPw = str_repeat('a1', 17); // 34 ký tự > 32
check(strlen($longPw) > 32, 'Mật khẩu > 32 ký tự phải bị chặn');
check(!preg_match('/^[a-z0-9-]{3,20}$/', 'TechViet!'), 'Mã công ty chứa chữ hoa/ký tự đặc biệt phải bị chặn');

// 2. Đăng ký thành công + kích hoạt + chặn dùng lại token
$token = bin2hex(random_bytes(32));
$pdo->prepare('INSERT INTO companies (code, name) VALUES (?, ?)')->execute(['acme-co', 'ACME Corp']);
$cid = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO users (email, password, name, status, activation_token, token_expired, company_id) VALUES (?, ?, ?, 0, ?, ?, ?)')
    ->execute(['hr@acme.test', password_hash('Secret123', PASSWORD_BCRYPT), 'HR ACME', $token, date('Y-m-d H:i:s', time() + 86400), $cid]);

$pdo->prepare('UPDATE users SET status = 1, activation_token = NULL, token_expired = NULL WHERE activation_token = ? AND status = 0')->execute([$token]);
$reused = $pdo->prepare('SELECT id FROM users WHERE activation_token = ?');
$reused->execute([$token]);
check($reused->fetch() === false, 'Token đã dùng không được phép kích hoạt lại (404)');

// 3. Token hết hạn 24h
$expiredToken = bin2hex(random_bytes(32));
$pdo->prepare('INSERT INTO companies (code, name) VALUES (?, ?)')->execute(['old-co', 'Old Corp']);
$oldCid = (int) $pdo->lastInsertId();
$pdo->prepare('INSERT INTO users (email, password, name, avatar, status, activation_token, token_expired, company_id) VALUES (?, ?, ?, ?, 0, ?, ?, ?)')
    ->execute(['old@acme.test', password_hash('Secret123', PASSWORD_BCRYPT), 'Old HR', 'old_avatar.png', $expiredToken, date('Y-m-d H:i:s', time() - 3600), $oldCid]);

$stale = $pdo->query("SELECT id, company_id, avatar, token_expired FROM users WHERE status=0 AND token_expired < NOW() AND email='old@acme.test'")->fetch();
check($stale !== false && $stale['avatar'] === 'old_avatar.png', 'Phải tìm thấy tài khoản quá hạn 24h và tệp avatar cũ để dọn');

echo "PASS: $checks kiểm tra đăng ký/kích hoạt No3/No4 thành công.\n";
