<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/auth.php';

function forgot_password_api(?PDO $pdo = null): never
{
    api_init();
    require_method(['POST']);
    auth_start_session();
    $pdo ??= db();

    $nowTs = time();
    $attempts = $_SESSION['hr_forgot_password_attempts'] ?? [];
    if (!is_array($attempts)) {
        $attempts = [];
    }
    $attempts = array_values(array_filter(
        $attempts,
        static fn($ts): bool => is_int($ts) && ($nowTs - $ts) < 600
    ));

    if (count($attempts) >= 5) {
        $_SESSION['hr_forgot_password_attempts'] = $attempts;
        throw new ApiException(429, 'Bạn đã gửi quá nhiều yêu cầu trong 10 phút. Vui lòng thử lại sau ít phút.');
    }

    $body = read_json_body();
    $email = strtolower(trim((string) ($body['email'] ?? '')));

    if ($email === '' || mb_strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new ApiException(422, 'Email không hợp lệ.', ['email' => 'Vui lòng nhập đúng định dạng email.']);
    }

    $attempts[] = $nowTs;
    $_SESSION['hr_forgot_password_attempts'] = $attempts;

    $stmt = $pdo->prepare('SELECT id, status FROM users WHERE email = :email LIMIT 1');
    $stmt->execute(['email' => $email]);
    $row = $stmt->fetch();

    if ($row && (int) $row['status'] === 1) {
        $pdo->prepare(
            'UPDATE users SET reset_requested = 1, reset_requested_at = :now WHERE id = :id AND status = 1'
        )->execute([
            'now' => date('Y-m-d H:i:s', $nowTs),
            'id' => (int) $row['id'],
        ]);
    }

    json_response(
        true,
        'Nếu email hợp lệ và đang hoạt động, yêu cầu đặt lại mật khẩu đã được ghi nhận. Quản trị viên sẽ xử lý và gửi mật khẩu mới qua email của bạn.',
        null
    );
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    forgot_password_api();
}
