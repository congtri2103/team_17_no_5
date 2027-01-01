<?php
// Router chỉ dùng cho test_profile.php: php -S ... profile_router.php.
// Gắn PDO của DB test vào endpoint profile.php và cho test tự tạo session.
// Không nằm trong luồng chạy thật; từ chối nếu không do test khởi chạy.
declare(strict_types=1);

$dbName = getenv('HRM_TEST_DB') ?: '';
if (PHP_SAPI !== 'cli-server' || !preg_match('/\Ahrm17_b_test[a-z0-9_]*\z/', $dbName)) {
    http_response_code(404);
    exit;
}

// Ảnh tải lên trong test nằm ở thư mục tạm do test_profile.php cấp, không đụng final-api/avatar.
if ((string) getenv('HRM_TEST_UPLOAD_ROOT') !== '') {
    define('HRM_UPLOAD_ROOT', (string) getenv('HRM_TEST_UPLOAD_ROOT'));
}
require_once __DIR__ . '/../app/common/api.php';
require_once __DIR__ . '/../app/common/auth.php';
require_once __DIR__ . '/../app/controller/profile.php';

/** PDO ghi lại câu lệnh SQL đã chuẩn bị vào tệp của test (HRM_TEST_SQL_LOG); không đổi cấu hình máy chủ DB. */
final class RecordingPdo extends PDO
{
    public static string $file = '';
    private static function log(string $line): void { if (self::$file !== '') { file_put_contents(self::$file, $line . "\n", FILE_APPEND); } }
    public function prepare(string $query, array $options = []): PDOStatement|false { self::log('PREPARE ' . preg_replace('/\s+/', ' ', trim($query))); return parent::prepare($query, $options); }
    public function exec(string $statement): int|false { self::log('EXEC ' . preg_replace('/\s+/', ' ', trim($statement))); return parent::exec($statement); }
    public function beginTransaction(): bool { self::log('BEGIN'); return parent::beginTransaction(); }
    public function commit(): bool { self::log('COMMIT'); return parent::commit(); }
    public function rollBack(): bool { self::log('ROLLBACK'); return parent::rollBack(); }
}
RecordingPdo::$file = (string) getenv('HRM_TEST_SQL_LOG');

$pdo = new RecordingPdo(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        getenv('HRM_TEST_HOST') ?: '127.0.0.1', (int) (getenv('HRM_TEST_PORT') ?: 3306), $dbName),
    getenv('HRM_TEST_USER') ?: 'root',
    getenv('HRM_TEST_PASSWORD') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path === '/__login') {
    // Đăng nhập giả cho test: role, id, company_id lấy từ query. Trả CSRF token.
    api_init();
    $token = auth_login_session([
        'role' => (string) ($_GET['role'] ?? ''),
        'id' => (int) ($_GET['id'] ?? 0),
        'company_id' => (int) ($_GET['company_id'] ?? 0),
    ]);
    json_response(true, 'ok', ['csrf_token' => $token]);
}
if ($path === '/app/controller/profile.php') {
    profile_api($pdo);
}
http_response_code(404);
echo 'not found';
