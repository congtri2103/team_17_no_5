<?php
// Router chỉ dùng cho test_employee_form.php: php -S ... employee_form_router.php.
// Gắn PDO của DB test vào endpoint employee_form.php và cho test tự tạo session.
// Không nằm trong luồng chạy thật; từ chối nếu không do test khởi chạy.
declare(strict_types=1);

$dbName = getenv('HRM_TEST_DB') ?: '';
if (PHP_SAPI !== 'cli-server' || !preg_match('/\Ahrm17_b_test[a-z0-9_]*\z/', $dbName)) {
    http_response_code(404);
    exit;
}

// Ảnh tải lên trong test nằm ở thư mục tạm do test_employee_form.php cấp, không đụng final-api/avatar.
if ((string) getenv('HRM_TEST_UPLOAD_ROOT') !== '') {
    define('HRM_UPLOAD_ROOT', (string) getenv('HRM_TEST_UPLOAD_ROOT'));
}
require_once __DIR__ . '/../app/common/api.php';
require_once __DIR__ . '/../app/common/auth.php';
require_once __DIR__ . '/../app/controller/employee_form.php';

$pdo = new PDO(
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
if ($path === '/app/controller/employee_form.php') {
    employee_form_api($pdo);
}
http_response_code(404);
echo 'not found';
