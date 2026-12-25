<?php
// Router chỉ dùng cho test_upload.php: php -S ... upload_router.php.
// Mô phỏng đúng cách A/B gọi upload.php trong một endpoint multipart (bảng tạm upload_demo).
// Không nằm trong luồng chạy thật; từ chối nếu không do test khởi chạy.
declare(strict_types=1);

$dbName = getenv('HRM_TEST_DB') ?: '';
$root = getenv('HRM_TEST_UPLOAD_ROOT') ?: '';
if (PHP_SAPI !== 'cli-server' || !preg_match('/\Ahrm17_b_upload_test[a-z0-9_]*\z/', $dbName) || $root === '') {
    http_response_code(404);
    exit;
}
define('HRM_UPLOAD_ROOT', $root);

require_once __DIR__ . '/../app/common/api.php';
require_once __DIR__ . '/../app/common/upload.php';

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        getenv('HRM_TEST_HOST') ?: '127.0.0.1', (int) (getenv('HRM_TEST_PORT') ?: 3306), $dbName),
    getenv('HRM_TEST_USER') ?: 'root',
    getenv('HRM_TEST_PASSWORD') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path !== '/avatar-demo') {
    http_response_code(404);
    echo 'not found';
    exit;
}

api_init();
require_method(['POST']);
upload_guard_post_size();
$profile = (string) ($_GET['profile'] ?? 'employee_avatar');
$id = (int) ($_POST['id'] ?? 0);
$fail = ($_POST['fail'] ?? '') === '1';

$current = null;
if ($id > 0) {
    $statement = $pdo->prepare('SELECT avatar FROM upload_demo WHERE id = :id');
    $statement->execute(['id' => $id]);
    $current = $statement->fetchColumn();
    if ($current === false) {
        throw new ApiException(404, 'Not found.');
    }
}

$saved = upload_with_avatar($profile, $_FILES['avatar'] ?? null, $current, function (?string $newName) use ($pdo, $id, $fail) {
    $pdo->beginTransaction();
    try {
        if ($id > 0) {
            if ($newName !== null) {
                $pdo->prepare('UPDATE upload_demo SET avatar = :a WHERE id = :id')->execute(['a' => $newName, 'id' => $id]);
            }
            $rowId = $id;
        } else {
            $pdo->prepare('INSERT INTO upload_demo (avatar) VALUES (:a)')->execute(['a' => $newName ?? '']);
            $rowId = (int) $pdo->lastInsertId();
        }
        if ($fail) {
            throw new RuntimeException('DB lỗi giả lập');
        }
        $pdo->commit();
        return $rowId;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
});
$statement = $pdo->prepare('SELECT avatar FROM upload_demo WHERE id = :id');
$statement->execute(['id' => $saved]);
$avatar = (string) $statement->fetchColumn();
json_response(true, 'Saved.', ['id' => $saved, 'avatar' => $avatar, 'avatar_url' => upload_avatar_url($profile, $avatar)]);
