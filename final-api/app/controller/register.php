<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/mail.php';

if (is_file(__DIR__ . '/../common/upload.php')) {
    require_once __DIR__ . '/../common/upload.php';
}

function register_avatar_dir(): string
{
    if (function_exists('upload_directory')) {
        return upload_directory('hr_avatar');
    }
    $root = defined('HRM_UPLOAD_ROOT') ? rtrim((string) HRM_UPLOAD_ROOT, '/\\') : dirname(__DIR__, 2) . '/web';
    return $root . '/avatar';
}

function register_delete_avatar(?string $filename): void
{
    if (!$filename) {
        return;
    }
    if (function_exists('upload_delete')) {
        upload_delete('hr_avatar', $filename);
        return;
    }
    $path = register_avatar_dir() . '/' . basename($filename);
    if (is_file($path)) {
        @unlink($path);
    }
}

function register_handle_avatar(): ?string
{
    $file = $_FILES['avatar'] ?? null;
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (function_exists('upload_validate') && function_exists('upload_store')) {
        $validated = upload_validate('hr_avatar', $file, 'avatar');
        return $validated !== null ? upload_store($validated) : null;
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new ApiException(422, 'Tải ảnh đại diện thất bại.', ['avatar' => 'Tải ảnh đại diện thất bại.']);
    }
    if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
        throw new ApiException(422, 'Dung lượng ảnh tối đa 2MB.', ['avatar' => 'Dung lượng ảnh tối đa 2MB.']);
    }
    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif'], true)) {
        throw new ApiException(422, 'Chỉ chấp nhận ảnh jpg, jpeg, png, gif.', ['avatar' => 'Chỉ chấp nhận ảnh jpg, jpeg, png, gif.']);
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    $mime = $tmp !== '' && is_file($tmp) ? (new finfo(FILEINFO_MIME_TYPE))->file($tmp) : '';
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif'], true)) {
        throw new ApiException(422, 'Tệp tải lên không phải ảnh hợp lệ.', ['avatar' => 'Tệp tải lên không phải ảnh hợp lệ.']);
    }

    $dir = register_avatar_dir();
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $newName = uniqid('hr_', true) . '.' . $ext;
    if (!move_uploaded_file($tmp, $dir . '/' . $newName)) {
        throw new ApiException(500, 'Không lưu được ảnh đại diện.');
    }
    return $newName;
}

function register_hr(?PDO $pdo = null, ?callable $mailer = null): never
{
    api_init();
    require_method(['POST']);
    $pdo ??= db();
    $mailer ??= 'hrm_send_mail';

    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    $body = str_contains($contentType, 'application/json') ? read_json_body() : $_POST;

    $companyName = trim((string) ($body['company_name'] ?? ''));
    $companyCode = trim((string) ($body['company_code'] ?? ''));
    $name = trim((string) ($body['name'] ?? ''));
    $email = strtolower(trim((string) ($body['email'] ?? '')));
    $password = (string) ($body['password'] ?? '');
    $confirmPassword = (string) ($body['confirm_password'] ?? '');

    $errors = [];
    if ($companyName === '') {
        $errors['company_name'] = 'Hãy nhập tên công ty.';
    } elseif (mb_strlen($companyName) > 100) {
        $errors['company_name'] = 'Không nhập quá 100 ký tự.';
    }

    if ($companyCode === '') {
        $errors['company_code'] = 'Hãy nhập mã công ty.';
    } elseif (!preg_match('/^[a-z0-9-]{3,20}$/', $companyCode)) {
        $errors['company_code'] = 'Mã công ty gồm 3–20 ký tự chữ thường, số hoặc dấu gạch ngang.';
    }

    if ($name === '') {
        $errors['name'] = 'Hãy nhập tên hiển thị.';
    } elseif (mb_strlen($name) > 50) {
        $errors['name'] = 'Không nhập quá 50 ký tự.';
    }

    if ($email === '') {
        $errors['email'] = 'Hãy nhập email.';
    } elseif (mb_strlen($email) > 100) {
        $errors['email'] = 'Không nhập quá 100 ký tự.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Email không đúng định dạng.';
    }

    if ($password === '') {
        $errors['password'] = 'Hãy nhập mật khẩu.';
    } elseif (strlen($password) < 8 || strlen($password) > 32) {
        $errors['password'] = 'Mật khẩu từ 8 đến 32 ký tự.';
    } elseif (!preg_match('/[a-zA-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $errors['password'] = 'Mật khẩu phải có cả chữ và số.';
    }

    if ($confirmPassword === '') {
        $errors['confirm_password'] = 'Hãy nhập lại mật khẩu.';
    } elseif ($confirmPassword !== $password) {
        $errors['confirm_password'] = 'Mật khẩu nhập lại không khớp.';
    }

    if ($errors !== []) {
        throw new ApiException(422, reset($errors), $errors);
    }

    $avatar = register_handle_avatar();
    $now = date('Y-m-d H:i:s');

    $pdo->beginTransaction();
    try {
        // Dọn tài khoản HR chưa kích hoạt quá hạn 24h nếu trùng email hoặc mã công ty.
        $staleStmt = $pdo->prepare(
            'SELECT u.id AS user_id, u.company_id, u.avatar
             FROM users u
             INNER JOIN companies c ON c.id = u.company_id
             WHERE u.status = 0 AND u.token_expired IS NOT NULL AND u.token_expired < :now
               AND (u.email = :email OR c.code = :code)'
        );
        $staleStmt->execute(['now' => $now, 'email' => $email, 'code' => $companyCode]);
        foreach ($staleStmt->fetchAll() as $stale) {
            $pdo->prepare('DELETE FROM users WHERE id = :id AND status = 0')->execute(['id' => (int) $stale['user_id']]);
            $pdo->prepare('DELETE FROM companies WHERE id = :id')->execute(['id' => (int) $stale['company_id']]);
            register_delete_avatar($stale['avatar'] ?? null);
        }

        $dupCode = $pdo->prepare('SELECT id FROM companies WHERE code = :code LIMIT 1');
        $dupCode->execute(['code' => $companyCode]);
        if ($dupCode->fetch()) {
            $pdo->rollBack();
            register_delete_avatar($avatar);
            throw new ApiException(422, 'Mã công ty đã tồn tại.', ['company_code' => 'Mã công ty đã tồn tại.']);
        }

        $dupEmail = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $dupEmail->execute(['email' => $email]);
        if ($dupEmail->fetch()) {
            $pdo->rollBack();
            register_delete_avatar($avatar);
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
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        register_delete_avatar($avatar);
        if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
            throw new ApiException(422, 'Mã công ty hoặc email đã tồn tại.');
        }
        throw $e;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        register_delete_avatar($avatar);
        throw $e;
    }

    $link = hrm_frontend_url('#/activate', ['token' => $token]);
    $html = '<p>Xin chào ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',</p>'
        . '<p>Bạn đã đăng ký tài khoản HR cho công ty <strong>'
        . htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8') . '</strong>. '
        . 'Vui lòng bấm liên kết sau để kích hoạt tài khoản (có hiệu lực trong 24 giờ):</p>'
        . '<p><a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">'
        . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '</a></p>'
        . '<p>Nếu bạn không đăng ký, hãy bỏ qua email này.</p>';

    $mailResult = $mailer($email, $name, '[Quản lý nhân sự (HRM)] Kích hoạt tài khoản', $html);
    if (empty($mailResult['ok'])) {
        error_log('[Register HR] Gửi mail kích hoạt thất bại cho user #' . $userId);
        $pdo->prepare('DELETE FROM users WHERE id = :id AND status = 0')->execute(['id' => $userId]);
        $pdo->prepare('DELETE FROM companies WHERE id = :id')->execute(['id' => $companyId]);
        register_delete_avatar($avatar);
        throw new ApiException(500, 'Không gửi được email kích hoạt, vui lòng thử lại sau.');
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
