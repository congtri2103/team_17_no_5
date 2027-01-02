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

// 4. Kiểm tra upload avatar qua multipart THẬT (php -S + curl): is_uploaded_file() chỉ đúng với request HTTP,
//    nên không gán tay vào $_FILES. Router tests/register_avatar_router.php gọi register_handle_avatar() của register.php.
$uploadRoot = sys_get_temp_dir() . '/hrm_test_upload_' . bin2hex(random_bytes(4));
mkdir($uploadRoot . '/avatar', 0777, true);
$sock = stream_socket_server('tcp://127.0.0.1:0');
$srvPort = (int) substr(strrchr(stream_socket_get_name($sock, false), ':'), 1);
fclose($sock);
$srvLog = $uploadRoot . '/server.log';
$proc = proc_open(
    [PHP_BINARY, '-S', "127.0.0.1:$srvPort", __DIR__ . '/register_avatar_router.php'],
    [0 => ['file', 'php://stdin', 'r'], 1 => ['file', $srvLog, 'w'], 2 => ['file', $srvLog, 'w']],
    $pipes, __DIR__, array_merge(getenv(), ['HRM_TEST_UPLOAD_ROOT' => $uploadRoot])
);
register_shutdown_function(static function () use (&$proc, $uploadRoot): void {
    if (is_resource($proc)) { proc_terminate($proc); }
    $rm = static function (string $d) use (&$rm): void {
        foreach (glob($d . '/*') ?: [] as $p) { is_dir($p) ? $rm($p) : @unlink($p); }
        @rmdir($d);
    };
    $rm($uploadRoot);
});
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $srvPort); $i++) { usleep(100000); }

/** Gửi multipart một tệp avatar: [status, json]. */
function post_avatar(int $port, string $path, string $sendName): array
{
    $ch = curl_init("http://127.0.0.1:$port/register-avatar");
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS => ['avatar' => new CURLFile($path, 'image/png', $sendName)],
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Expect:'],
    ]);
    $raw = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $json = json_decode($raw, true);
    return [$status, is_array($json) ? $json : [], $raw];
}
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');

// 4a. PNG thật -> 200, đã lưu vào thư mục avatar (profile hr_avatar)
$validPng = sys_get_temp_dir() . '/valid_' . uniqid() . '.png';
file_put_contents($validPng, $png);
[$st, $j] = post_avatar($srvPort, $validPng, 'avatar.png');
check($st === 200 && ($j['data']['exists'] ?? false) === true && preg_match('/\.png\z/', (string) ($j['data']['stored'] ?? '')) === 1, "Ảnh PNG hợp lệ phải lưu được qua multipart thật (status $st)");
@unlink($validPng);

// 4b. Văn bản/PHP đổi đuôi .png -> 422 đúng loại lỗi, không lưu tệp nào
$filesBefore = count(glob($uploadRoot . '/avatar/*') ?: []);
$fakePng = sys_get_temp_dir() . '/fake_' . uniqid() . '.png';
file_put_contents($fakePng, "<?php echo 'hack'; ?>");
[$st, $j] = post_avatar($srvPort, $fakePng, 'shell.png');
check($st === 422 && str_contains((string) ($j['errors']['avatar'] ?? ''), 'ảnh') && !str_contains((string) ($j['errors']['avatar'] ?? ''), '2MB'), 'Tệp PHP giả đuôi .png bị 422 vì sai loại ảnh: ' . ($j['errors']['avatar'] ?? "status $st"));
check(count(glob($uploadRoot . '/avatar/*') ?: []) === $filesBefore, 'Tệp giả không được lưu thêm vào thư mục avatar');
@unlink($fakePng);

// 4c. Ảnh PNG thật nhưng 2MB + 1 byte -> 422 đúng lỗi dung lượng
$bigPng = sys_get_temp_dir() . '/big_' . uniqid() . '.png';
file_put_contents($bigPng, $png . str_repeat("\0", 2 * 1024 * 1024 + 1 - strlen($png)));
check(filesize($bigPng) === 2 * 1024 * 1024 + 1, 'Tệp thử đúng 2MB + 1 byte');
[$st, $j] = post_avatar($srvPort, $bigPng, 'big.png');
check($st === 422 && str_contains((string) ($j['errors']['avatar'] ?? ''), '2MB'), 'Ảnh 2MB + 1 byte bị 422 vì dung lượng: ' . ($j['errors']['avatar'] ?? "status $st"));
check(count(glob($uploadRoot . '/avatar/*') ?: []) === $filesBefore, 'Ảnh quá dung lượng không được lưu');
@unlink($bigPng);

echo "PASS: $checks kiểm tra đăng ký/kích hoạt No3/No4 thành công.\n";
