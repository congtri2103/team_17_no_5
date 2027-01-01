<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$options = getopt('', ['database:']);
$dbName = $options['database'] ?? '';
if (!is_string($dbName) || !preg_match('/\Ahrm17_a_test[a-z0-9_]*\z/', $dbName)) {
    fwrite(STDERR, "Chọn database kiểm thử trống: php tests/test_hr_profile.php --database=hrm17_a_test_67\n");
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

if ($pdo->query("SHOW TABLES")->fetchAll() !== []) {
    fwrite(STDERR, "DB $dbName đã có bảng: dừng để bảo vệ dữ liệu.\n");
    exit(1);
}

$pdo->exec("
CREATE TABLE companies (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(20) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    name VARCHAR(50) NOT NULL,
    avatar VARCHAR(255) NULL,
    status TINYINT UNSIGNED NOT NULL DEFAULT 1,
    company_id INT UNSIGNED NOT NULL,
    created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");

if (!defined('HRM_UPLOAD_ROOT')) {
    define('HRM_UPLOAD_ROOT', sys_get_temp_dir() . '/hrm_hr_profile_' . uniqid());
}
@mkdir(HRM_UPLOAD_ROOT . '/avatar', 0777, true);

require_once __DIR__ . '/../app/common/api.php';
require_once __DIR__ . '/../app/common/auth.php';
require_once __DIR__ . '/../app/controller/profile_hr.php';

$checks = 0;
function check(bool $cond, string $msg): void
{
    global $checks;
    if (!$cond) {
        throw new RuntimeException($msg);
    }
    $checks++;
}

$oldHash = password_hash('OldPass123', PASSWORD_DEFAULT);
$pdo->exec("INSERT INTO companies (id, code, name) VALUES (1, 'novasoft', 'NovaSoft')");
$pdo->prepare("INSERT INTO users (id, email, password, name, avatar, status, company_id) VALUES (10, 'hr@novasoft.test', ?, 'HR Nova', 'old_hr.png', 1, 1)")
    ->execute([$oldHash]);
file_put_contents(HRM_UPLOAD_ROOT . '/avatar/old_hr.png', 'oldimg');

// 1. Chặn truy cập trái phép khi chưa đăng nhập (401/403)
$_SESSION = [];
$unauthBlocked = false;
try {
    require_auth(['hr'], false, $pdo);
} catch (ApiException $e) {
    $unauthBlocked = in_array($e->status, [401, 403], true);
}
check($unauthBlocked, 'Chưa đăng nhập phải bị chặn 401/403');

$auth = ['id' => 10, 'company_id' => 1, 'role' => 'hr'];
$_SESSION['user'] = ['id' => 10, 'company_id' => 1, 'role' => 'hr', 'name' => 'HR Nova', 'avatar' => 'old_hr.png'];

// 2. Lấy thông tin hồ sơ HR (GET)
$info = profile_hr_show($pdo, $auth);
check($info['email'] === 'hr@novasoft.test' && $info['name'] === 'HR Nova' && $info['company_code'] === 'novasoft', 'GET hồ sơ HR phải trả về đúng thông tin');

// 3. Validate tên rỗng và tên > 50 ký tự (422)
$emptyName = false;
try {
    profile_hr_update($pdo, $auth, ['name' => '   '], null);
} catch (ApiException $e) {
    $emptyName = ($e->status === 422);
}
check($emptyName, 'Tên hiển thị rỗng phải trả 422');

$longName = false;
try {
    profile_hr_update($pdo, $auth, ['name' => str_repeat('a', 51)], null);
} catch (ApiException $e) {
    $longName = ($e->status === 422);
}
check($longName, 'Tên hiển thị > 50 ký tự phải trả 422');

// 4. Cập nhật tên thành công, giữ nguyên email và giữ ảnh cũ khi không gửi file
$upd = profile_hr_update($pdo, $auth, ['name' => 'HR Nova Updated', 'email' => 'hacker@evil.test'], null);
$afterUpd = profile_hr_show($pdo, $auth);
check($upd['name'] === 'HR Nova Updated' && $afterUpd['email'] === 'hr@novasoft.test' && $afterUpd['avatar'] === 'old_hr.png', 'Cập nhật tên phải giữ nguyên email chỉ đọc và ảnh cũ');

// 5. Upload avatar: chặn .php giả mạo .png (422) và > 2MB (422)
$fakePng = sys_get_temp_dir() . '/fake_hr_' . uniqid() . '.png';
file_put_contents($fakePng, "<?php echo 1; ?>");
$fakeRejected = false;
try {
    profile_hr_update($pdo, $auth, ['name' => 'HR Nova Updated'], [
        'name' => 'shell.png', 'type' => 'image/png', 'tmp_name' => $fakePng, 'error' => UPLOAD_ERR_OK, 'size' => filesize($fakePng),
    ]);
} catch (ApiException $e) {
    $fakeRejected = ($e->status === 422);
}
check($fakeRejected, 'Ảnh giả mạo .php phải bị chặn 422');
@unlink($fakePng);

$bigPng = sys_get_temp_dir() . '/big_hr_' . uniqid() . '.png';
file_put_contents($bigPng, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
$bigRejected = false;
try {
    profile_hr_update($pdo, $auth, ['name' => 'HR Nova Updated'], [
        'name' => 'big.png', 'type' => 'image/png', 'tmp_name' => $bigPng, 'error' => UPLOAD_ERR_OK, 'size' => (2 * 1024 * 1024) + 1,
    ]);
} catch (ApiException $e) {
    $bigRejected = ($e->status === 422);
}
check($bigRejected, 'Ảnh > 2MB phải bị chặn 422');
@unlink($bigPng);

// 6. Đổi mật khẩu: sai mật khẩu cũ, trùng mật khẩu cũ, sai định dạng, nhập lại không khớp -> 422
$pwCases = [
    ['WrongOld1', 'NewPass123', 'NewPass123', 'Sai mật khẩu cũ'],
    ['OldPass123', 'OldPass123', 'OldPass123', 'Mật khẩu mới trùng mật khẩu cũ'],
    ['OldPass123', 'short1', 'short1', 'Mật khẩu < 8 ký tự'],
    ['OldPass123', str_repeat('a1', 17), str_repeat('a1', 17), 'Mật khẩu > 32 ký tự'],
    ['OldPass123', 'NoDigitsHere', 'NoDigitsHere', 'Mật khẩu thiếu chữ số'],
    ['OldPass123', 'NewPass123', 'Mismatch123', 'Nhập lại không khớp'],
];
foreach ($pwCases as [$cur, $pw, $cfm, $label]) {
    $rejected = false;
    try {
        profile_hr_change_password($pdo, $auth, ['current' => $cur, 'password' => $pw, 'confirm' => $cfm]);
    } catch (ApiException $e) {
        $rejected = ($e->status === 422);
    }
    check($rejected, "$label phải trả 422");
}

// 7. Đổi mật khẩu thành công và xác thực lại bằng mật khẩu mới
profile_hr_change_password($pdo, $auth, ['current' => 'OldPass123', 'password' => 'NewPass123', 'confirm' => 'NewPass123']);
$newHash = (string) $pdo->query('SELECT password FROM users WHERE id = 10')->fetchColumn();
check(password_verify('NewPass123', $newHash), 'Mật khẩu mới phải đăng nhập lại được');

@unlink(HRM_UPLOAD_ROOT . '/avatar/old_hr.png');
@rmdir(HRM_UPLOAD_ROOT . '/avatar');
@rmdir(HRM_UPLOAD_ROOT);

echo "PASS: $checks kiểm tra hồ sơ HR và đổi mật khẩu No5 thành công.\n";
