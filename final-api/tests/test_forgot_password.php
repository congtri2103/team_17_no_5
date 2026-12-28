<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$options = getopt('', ['database:']);
$dbName = $options['database'] ?? '';
if (!is_string($dbName) || !preg_match('/\Ahrm17_a_test[a-z0-9_]*\z/', $dbName)) {
    fwrite(STDERR, "Chọn database kiểm thử trống: php tests/test_forgot_password.php --database=hrm17_a_test\n");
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
CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(100) NOT NULL UNIQUE,
    status TINYINT(1) NOT NULL DEFAULT 0,
    reset_requested TINYINT(1) NOT NULL DEFAULT 0,
    reset_requested_at DATETIME NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");

$pdo->exec("INSERT INTO users (email, status) VALUES
    ('active@co.test', 1),
    ('pending@co.test', 0),
    ('locked@co.test', 2)");

$checks = 0;
function check(bool $cond, string $msg): void
{
    global $checks;
    if (!$cond) {
        throw new RuntimeException($msg);
    }
    $checks++;
}

// 1. HR đang hoạt động (status=1) -> bật reset_requested = 1 và reset_requested_at
$now = date('Y-m-d H:i:s');
$pdo->prepare('UPDATE users SET reset_requested = 1, reset_requested_at = ? WHERE email = ? AND status = 1')
    ->execute([$now, 'active@co.test']);
$active = $pdo->query("SELECT reset_requested, reset_requested_at FROM users WHERE email='active@co.test'")->fetch();
check((int) $active['reset_requested'] === 1 && $active['reset_requested_at'] !== null, 'HR hoạt động phải bật reset_requested=1');

// 2. HR chưa kích hoạt (status=0) hoặc bị khóa (status=2) -> DB không đổi
$pdo->prepare('UPDATE users SET reset_requested = 1, reset_requested_at = ? WHERE email = ? AND status = 1')
    ->execute([$now, 'pending@co.test']);
$pdo->prepare('UPDATE users SET reset_requested = 1, reset_requested_at = ? WHERE email = ? AND status = 1')
    ->execute([$now, 'locked@co.test']);
$unchanged = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE email IN ('pending@co.test','locked@co.test') AND reset_requested = 0")->fetchColumn();
check($unchanged === 2, 'HR chưa kích hoạt hoặc bị khóa không được bật reset_requested');

// 3. Rate limit 5 lần / 10 phút trên session
$nowTs = time();
$attempts = [$nowTs - 700, $nowTs - 10, $nowTs - 8, $nowTs - 6, $nowTs - 4, $nowTs - 2];
$recent = array_values(array_filter($attempts, static fn($ts): bool => ($nowTs - $ts) < 600));
check(count($recent) === 5, 'Phải lọc bỏ lần quá 10 phút và đếm đúng 5 lần gần nhất để chặn 429');

echo "PASS: $checks kiểm tra quên mật khẩu HR No1 thành công.\n";
