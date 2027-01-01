<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';

function set_password_api(?PDO $pdo = null): never
{
    api_init();
    $method = require_method(['GET', 'POST']);
    $pdo ??= db();

    if ($method === 'GET') {
        $token = trim((string) ($_GET['token'] ?? ''));
        if (!preg_match('/^[a-f0-9]{64}$/i', $token)) {
            throw new ApiException(400, 'Liên kết đặt mật khẩu không hợp lệ.');
        }

        $stmt = $pdo->prepare(
            'SELECT e.name, e.email, e.status, e.token_expired,
                    c.code AS company_code, c.name AS company_name
             FROM employees e
             INNER JOIN companies c ON c.id = e.company_id
             WHERE e.password_token = :token
             LIMIT 1'
        );
        $stmt->execute(['token' => $token]);
        $row = $stmt->fetch();

        if (!$row) {
            throw new ApiException(404, 'Liên kết không hợp lệ hoặc đã được sử dụng.');
        }
        if ((int) $row['status'] !== 1) {
            throw new ApiException(403, 'Tài khoản nhân viên đã ngừng hoạt động.');
        }
        if ($row['token_expired'] === null || $row['token_expired'] < date('Y-m-d H:i:s')) {
            throw new ApiException(410, 'Liên kết đã hết hạn (quá 72 giờ). Vui lòng liên hệ HR để gửi lại email.');
        }

        json_response(true, 'Liên kết hợp lệ.', [
            'company_name' => $row['company_name'],
            'company_code' => $row['company_code'],
            'name' => $row['name'],
            'email' => $row['email'],
        ]);
    }

    $body = read_json_body();
    $token = trim((string) ($body['token'] ?? ''));
    $password = (string) ($body['password'] ?? '');
    $confirmPassword = (string) ($body['confirm_password'] ?? '');

    if (!preg_match('/^[a-f0-9]{64}$/i', $token)) {
        throw new ApiException(400, 'Liên kết đặt mật khẩu không hợp lệ.');
    }

    $errors = [];
    if (strlen($password) < 8 || strlen($password) > 32 || !preg_match('/[a-zA-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $errors['password'] = 'Mật khẩu phải dài 8–32 ký tự, gồm ít nhất 1 chữ cái và 1 chữ số.';
    }
    if ($confirmPassword !== $password) {
        $errors['confirm_password'] = 'Mật khẩu xác nhận không khớp.';
    }
    if ($errors !== []) {
        throw new ApiException(422, 'Mật khẩu chưa hợp lệ.', $errors);
    }

    $now = date('Y-m-d H:i:s');
    $hash = password_hash($password, PASSWORD_DEFAULT);

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'SELECT id, company_id, status, token_expired
             FROM employees
             WHERE password_token = :token
             FOR UPDATE'
        );
        $stmt->execute(['token' => $token]);
        $row = $stmt->fetch();

        if (!$row) {
            $pdo->rollBack();
            throw new ApiException(404, 'Liên kết không hợp lệ hoặc đã được sử dụng.');
        }
        if ((int) $row['status'] !== 1) {
            $pdo->rollBack();
            throw new ApiException(403, 'Tài khoản nhân viên đã ngừng hoạt động.');
        }
        if ($row['token_expired'] === null || $row['token_expired'] < $now) {
            $pdo->rollBack();
            throw new ApiException(410, 'Liên kết đã hết hạn (quá 72 giờ). Vui lòng liên hệ HR để gửi lại email.');
        }

        $update = $pdo->prepare(
            'UPDATE employees
             SET password = :password, password_token = NULL, token_expired = NULL
             WHERE id = :id AND company_id = :company_id AND password_token = :token AND status = 1'
        );
        $update->execute([
            'password' => $hash,
            'id' => (int) $row['id'],
            'company_id' => (int) $row['company_id'],
            'token' => $token,
        ]);

        if ($update->rowCount() !== 1) {
            $pdo->rollBack();
            throw new ApiException(409, 'Liên kết đã được sử dụng hoặc đã thay đổi.');
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    json_response(true, 'Đặt mật khẩu thành công. Bạn có thể đăng nhập bằng Mã công ty, Email và mật khẩu vừa đặt.', null);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    set_password_api();
}
