<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';

function activate_hr(?PDO $pdo = null): never
{
    api_init();
    $method = require_method(['GET', 'POST']);
    $pdo ??= db();

    if ($method === 'GET') {
        $token = trim((string) ($_GET['token'] ?? ''));
    } else {
        $body = read_json_body();
        $token = trim((string) ($body['token'] ?? ''));
    }

    if (!preg_match('/^[a-f0-9]{64}$/i', $token)) {
        throw new ApiException(400, 'Link kích hoạt không hợp lệ.');
    }

    $stmt = $pdo->prepare(
        'SELECT id, status, token_expired FROM users WHERE activation_token = :token LIMIT 1'
    );
    $stmt->execute(['token' => $token]);
    $row = $stmt->fetch();

    if (!$row) {
        throw new ApiException(404, 'Link kích hoạt không hợp lệ hoặc đã được sử dụng.');
    }
    if ((int) $row['status'] !== 0) {
        throw new ApiException(409, 'Tài khoản đã được kích hoạt trước đó.');
    }
    if ($row['token_expired'] === null || $row['token_expired'] < date('Y-m-d H:i:s')) {
        throw new ApiException(410, 'Link kích hoạt đã hết hạn (quá 24 giờ). Vui lòng đăng ký lại.');
    }

    $update = $pdo->prepare(
        'UPDATE users SET status = 1, activation_token = NULL, token_expired = NULL WHERE id = :id AND status = 0'
    );
    $update->execute(['id' => (int) $row['id']]);

    json_response(true, 'Kích hoạt tài khoản thành công. Bạn có thể đăng nhập ngay bây giờ.', null);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    activate_hr();
}
