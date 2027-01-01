<?php
// Router chỉ dùng cho test_register_activate.php (ca 4): php -S ... register_avatar_router.php.
// Gọi đúng register_handle_avatar() của register.php qua multipart thật để is_uploaded_file() đúng như khi chạy thật.
// Không nằm trong luồng chạy thật; từ chối nếu không do test khởi chạy.
declare(strict_types=1);

$root = getenv('HRM_TEST_UPLOAD_ROOT') ?: '';
if (PHP_SAPI !== 'cli-server' || $root === '') {
    http_response_code(404);
    exit;
}
define('HRM_UPLOAD_ROOT', $root);

require_once __DIR__ . '/../app/controller/register.php';

if (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) !== '/register-avatar') {
    http_response_code(404);
    exit;
}
api_init();
require_method(['POST']);
$stored = register_handle_avatar();
json_response(true, 'OK', [
    'stored' => $stored,
    'exists' => $stored !== null && is_file(register_avatar_dir() . '/' . $stored),
]);
