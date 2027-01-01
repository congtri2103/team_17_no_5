<?php
declare(strict_types=1);

function profile_hr_avatar_dir(): string
{
    if (function_exists('upload_directory')) {
        return upload_directory('hr_avatar');
    }
    $root = defined('HRM_UPLOAD_ROOT') ? rtrim((string) HRM_UPLOAD_ROOT, '/\\') : dirname(__DIR__, 2) . '/web';
    return $root . '/avatar';
}

function profile_hr_delete_avatar(?string $filename): void
{
    if (!$filename || str_contains($filename, '..') || preg_match('/^https?:\/\//i', $filename)) {
        return;
    }
    try {
        if (function_exists('upload_delete')) {
            upload_delete('hr_avatar', $filename);
            return;
        }
        $path = profile_hr_avatar_dir() . '/' . basename($filename);
        if (is_file($path)) {
            @unlink($path);
        }
    } catch (\Throwable $e) {
        error_log('profile_hr avatar delete failed: ' . $e->getMessage());
    }
}

function profile_hr_handle_avatar(?array $file): ?string
{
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
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > 2 * 1024 * 1024) {
        throw new ApiException(422, 'Ảnh đại diện tối đa 2MB.', ['avatar' => 'Ảnh đại diện tối đa 2MB.']);
    }
    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'gif'];
    if (!in_array($ext, $allowed, true)) {
        throw new ApiException(422, 'Ảnh đại diện chỉ hỗ trợ jpg, jpeg, png, gif.', ['avatar' => 'Ảnh đại diện chỉ hỗ trợ jpg, jpeg, png, gif.']);
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif'], true)) {
        throw new ApiException(422, 'Tệp tải lên không phải ảnh hợp lệ.', ['avatar' => 'Tệp tải lên không phải ảnh hợp lệ.']);
    }
    $dir = profile_hr_avatar_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        throw new ApiException(500, 'Không tạo được thư mục lưu ảnh.');
    }
    $filename = uniqid('hr_', true) . '.' . $ext;
    if (!@move_uploaded_file($tmp, $dir . '/' . $filename)) {
        throw new ApiException(500, 'Không lưu được ảnh đại diện.');
    }
    return $filename;
}

function profile_hr_show(PDO $pdo, array $auth): array
{
    $stmt = $pdo->prepare(
        'SELECT u.id, u.name, u.email, u.avatar, u.created, c.name AS company_name, c.code AS company_code
         FROM users u
         INNER JOIN companies c ON c.id = u.company_id
         WHERE u.id = :id AND u.company_id = :cid
         LIMIT 1'
    );
    $stmt->execute(['id' => $auth['id'], 'cid' => $auth['company_id']]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        throw new ApiException(404, 'Không tìm thấy hồ sơ HR.');
    }
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'email' => (string) $row['email'],
        'avatar' => $row['avatar'] !== null ? (string) $row['avatar'] : null,
        'avatar_url' => $row['avatar'] ? '/avatar/' . basename((string) $row['avatar']) : null,
        'company_name' => (string) $row['company_name'],
        'company_code' => (string) $row['company_code'],
        'created' => (string) $row['created'],
    ];
}

function profile_hr_update(PDO $pdo, array $auth, array $post, ?array $file): array
{
    $name = trim((string) ($post['name'] ?? ''));
    if ($name === '') {
        throw new ApiException(422, 'Hãy nhập tên hiển thị.', ['name' => 'Hãy nhập tên hiển thị.']);
    }
    if (mb_strlen($name, 'UTF-8') > 50) {
        throw new ApiException(422, 'Tên hiển thị tối đa 50 ký tự.', ['name' => 'Tên hiển thị tối đa 50 ký tự.']);
    }

    $stmt = $pdo->prepare('SELECT avatar FROM users WHERE id = :id AND company_id = :cid LIMIT 1');
    $stmt->execute(['id' => $auth['id'], 'cid' => $auth['company_id']]);
    $current = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$current) {
        throw new ApiException(404, 'Không tìm thấy tài khoản HR.');
    }
    $oldAvatar = $current['avatar'] !== null ? (string) $current['avatar'] : null;

    $newAvatar = profile_hr_handle_avatar($file);
    $finalAvatar = $newAvatar ?? $oldAvatar;

    $upd = $pdo->prepare('UPDATE users SET name = :name, avatar = :avatar WHERE id = :id AND company_id = :cid');
    $upd->execute([
        'name' => $name,
        'avatar' => $finalAvatar,
        'id' => $auth['id'],
        'cid' => $auth['company_id'],
    ]);

    if ($newAvatar !== null && $oldAvatar !== null && $oldAvatar !== $newAvatar) {
        profile_hr_delete_avatar($oldAvatar);
    }

    if (isset($_SESSION['user']) && is_array($_SESSION['user'])) {
        $_SESSION['user']['name'] = $name;
        $_SESSION['user']['avatar'] = $finalAvatar;
    }

    return [
        'name' => $name,
        'avatar' => $finalAvatar,
        'avatar_url' => $finalAvatar ? '/avatar/' . basename($finalAvatar) : null,
    ];
}

function profile_hr_change_password(PDO $pdo, array $auth, array $body): void
{
    $current = (string) ($body['current'] ?? $body['current_password'] ?? '');
    $password = (string) ($body['password'] ?? '');
    $confirm = (string) ($body['confirm'] ?? $body['confirm_password'] ?? '');

    $errors = [];
    if ($current === '') {
        $errors['current'] = 'Hãy nhập mật khẩu hiện tại.';
    }
    if ($password === '') {
        $errors['password'] = 'Hãy nhập mật khẩu mới.';
    } elseif (strlen($password) < 8 || strlen($password) > 32) {
        $errors['password'] = 'Mật khẩu mới từ 8 đến 32 ký tự.';
    } elseif (!preg_match('/[a-zA-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $errors['password'] = 'Mật khẩu mới phải có cả chữ và số.';
    }
    if ($confirm === '') {
        $errors['confirm'] = 'Hãy nhập lại mật khẩu mới.';
    } elseif ($password !== $confirm) {
        $errors['confirm'] = 'Mật khẩu nhập lại không khớp.';
    }
    if ($errors !== []) {
        throw new ApiException(422, reset($errors), $errors);
    }

    $stmt = $pdo->prepare('SELECT password FROM users WHERE id = :id AND company_id = :cid LIMIT 1');
    $stmt->execute(['id' => $auth['id'], 'cid' => $auth['company_id']]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || !password_verify($current, (string) $row['password'])) {
        throw new ApiException(422, 'Mật khẩu hiện tại không đúng.', ['current' => 'Mật khẩu hiện tại không đúng.']);
    }
    if (password_verify($password, (string) $row['password'])) {
        throw new ApiException(422, 'Mật khẩu mới phải khác mật khẩu hiện tại.', ['password' => 'Mật khẩu mới phải khác mật khẩu hiện tại.']);
    }

    $newHash = password_hash($password, PASSWORD_DEFAULT);
    $upd = $pdo->prepare('UPDATE users SET password = :pw WHERE id = :id AND company_id = :cid');
    $upd->execute(['pw' => $newHash, 'id' => $auth['id'], 'cid' => $auth['company_id']]);

    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_regenerate_id(true);
    }
}

function profile_hr_handle(PDO $pdo, array $auth, string $method, bool $isPassword): never
{
    if ($_GET !== []) {
        throw new ApiException(400, 'Hồ sơ không nhận tham số trên URL.');
    }
    if ($method === 'GET') {
        json_response(true, 'Hồ sơ của tôi.', profile_hr_show($pdo, $auth));
    }
    if ($isPassword) {
        profile_hr_change_password($pdo, $auth, read_json_body());
        json_response(true, 'Đã đổi mật khẩu.', null);
    }
    $contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if (!in_array($contentType, ['multipart/form-data', 'application/x-www-form-urlencoded'], true)) {
        throw new ApiException(415, 'Gửi biểu mẫu dạng multipart/form-data hoặc JSON đổi mật khẩu.');
    }
    $result = profile_hr_update($pdo, $auth, $_POST, $_FILES['avatar'] ?? null);
    json_response(true, 'Đã cập nhật hồ sơ.', $result);
}
