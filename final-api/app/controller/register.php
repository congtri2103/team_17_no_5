<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/mail.php';

function register_hr(?PDO $pdo = null, ?callable $mailer = null): never
{
    api_init();
    require_method(['POST']);
    $pdo ??= db();
    $mailer ??= 'hrm_send_mail';

    $body = read_json_body();
    $companyName = trim((string) ($body['company_name'] ?? ''));
    $companyCode = strtolower(trim((string) ($body['company_code'] ?? '')));
    $name = trim((string) ($body['name'] ?? ''));
    $email = strtolower(trim((string) ($body['email'] ?? '')));
    $password = (string) ($body['password'] ?? '');
    $avatar = isset($body['avatar']) && is_string($body['avatar']) ? trim($body['avatar']) : null;
    if ($avatar === '') {
        $avatar = null;
    }

    $errors = [];
    if ($companyName === '' || mb_strlen($companyName) > 100) {
        $errors['company_name'] = 'Tên công ty phải từ 1 đến 100 ký tự.';
    }
    if (!preg_match('/^[a-z0-9-]{3,20}$/', $companyCode)) {
        $errors['company_code'] = 'Mã công ty gồm 3–20 ký tự chữ thường, số hoặc dấu gạch ngang.';
    }
    if ($name === '' || mb_strlen($name) > 50) {
        $errors['name'] = 'Họ tên HR phải từ 1 đến 50 ký tự.';
    }
    if ($email === '' || mb_strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Email không hợp lệ.';
    }
    if (strlen($password) < 8 || strlen($password) > 100) {
        $errors['password'] = 'Mật khẩu phải từ 8 đến 100 ký tự.';
    }
    if ($avatar !== null && mb_strlen($avatar) > 250) {
        $errors['avatar'] = 'Tên tệp ảnh đại diện tối đa 250 ký tự.';
    }
    if ($errors !== []) {
        throw new ApiException(422, 'Thông tin đăng ký chưa hợp lệ.', $errors);
    }

    $now = date('Y-m-d H:i:s');

    $pdo->beginTransaction();
    try {
        // Dọn tài khoản HR chưa kích hoạt quá hạn 24h nếu trùng email hoặc mã công ty.
        $staleStmt = $pdo->prepare(
            'SELECT u.id AS user_id, u.company_id
             FROM users u
             INNER JOIN companies c ON c.id = u.company_id
             WHERE u.status = 0 AND u.token_expired IS NOT NULL AND u.token_expired < :now
               AND (u.email = :email OR c.code = :code)'
        );
        $staleStmt->execute(['now' => $now, 'email' => $email, 'code' => $companyCode]);
        foreach ($staleStmt->fetchAll() as $stale) {
            $pdo->prepare('DELETE FROM users WHERE id = :id AND status = 0')->execute(['id' => (int) $stale['user_id']]);
            $pdo->prepare('DELETE FROM companies WHERE id = :id')->execute(['id' => (int) $stale['company_id']]);
        }

        $dupCode = $pdo->prepare('SELECT id FROM companies WHERE code = :code LIMIT 1');
        $dupCode->execute(['code' => $companyCode]);
        if ($dupCode->fetch()) {
            $pdo->rollBack();
            throw new ApiException(422, 'Mã công ty đã tồn tại.', ['company_code' => 'Mã công ty đã tồn tại.']);
        }

        $dupEmail = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $dupEmail->execute(['email' => $email]);
        if ($dupEmail->fetch()) {
            $pdo->rollBack();
            throw new ApiException(422, 'Email đã được đăng ký.', ['email' => 'Email đã được đăng ký.']);
        }

        $pdo->prepare('INSERT INTO companies (code, name) VALUES (:code, :name)')
            ->execute(['code' => $companyCode, 'name' => $companyName]);
        $companyId = (int) $pdo->lastInsertId();

        $token = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', time() + 86400);
        $hash = password_hash($password, PASSWORD_BCRYPT);

        $pdo->prepare(
            'INSERT INTO users (email, password, name, avatar, status, activation_token, token_expired, company_id)
             VALUES (:email, :password, :name, :avatar, 0, :token, :expired, :company_id)'
        )->execute([
            'email' => $email,
            'password' => $hash,
            'name' => $name,
            'avatar' => $avatar,
            'token' => $token,
            'expired' => $expiresAt,
            'company_id' => $companyId,
        ]);
        $userId = (int) $pdo->lastInsertId();
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $link = hrm_frontend_url('#/activate', ['token' => $token]);
    $html = '<p>Xin chào ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',</p>'
        . '<p>Vui lòng bấm liên kết dưới đây để kích hoạt tài khoản HR cho công ty <strong>'
        . htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8') . '</strong> (hiệu lực 24 giờ):</p>'
        . '<p><a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">'
        . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '</a></p>';

    $mailResult = $mailer($email, $name, '[HRM Nhóm 17] Kích hoạt tài khoản HR', $html);
    if (empty($mailResult['ok'])) {
        // Gửi mail lỗi -> dọn sạch dữ liệu công ty & HR vừa tạo.
        $pdo->prepare('DELETE FROM users WHERE id = :id AND status = 0')->execute(['id' => $userId]);
        $pdo->prepare('DELETE FROM companies WHERE id = :id')->execute(['id' => $companyId]);
        throw new ApiException(500, 'Không gửi được email kích hoạt. Vui lòng kiểm tra cấu hình SMTP và thử lại.');
    }

    json_response(
        true,
        'Đăng ký thành công. Vui lòng kiểm tra email để kích hoạt tài khoản trong 24 giờ.',
        ['email' => $email, 'company_code' => $companyCode],
        201
    );
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    register_hr();
}
