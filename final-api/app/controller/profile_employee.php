<?php
declare(strict_types=1);

// No17 — Hồ sơ của tôi (nhân viên). Được profile.php gọi sau khi require_employee() đã đọc lại DB.
// Chỉ đọc dữ liệu của chính nhân viên trong session: luôn kèm `id = :eid AND company_id = :cid`.

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/define.php';
require_once __DIR__ . '/../common/upload.php';

/** @return array<string, mixed> */
function profile_employee_show(PDO $pdo, array $auth): array
{
    $stmt = $pdo->prepare(
        'SELECT e.code, e.name, e.email, e.phone, e.avatar, e.job_title, e.level, e.contract_type, e.join_date,
                d.name AS department, c.name AS company_name, c.code AS company_code
         FROM employees e
         INNER JOIN companies c ON c.id = e.company_id
         LEFT JOIN departments d ON d.id = e.department_id AND d.company_id = e.company_id
         WHERE e.id = :eid AND e.company_id = :cid'
    );
    $stmt->execute(['eid' => (int) $auth['employee_id'], 'cid' => (int) $auth['company_id']]);
    $row = $stmt->fetch();
    if (!$row) {
        throw new ApiException(404, 'Không tìm thấy hồ sơ.');
    }
    $skills = $pdo->prepare(
        'SELECT s.name FROM employee_skills es INNER JOIN skills s ON s.code = es.skill_code
         WHERE es.employee_id = :eid ORDER BY s.sort_order, s.code'
    );
    $skills->execute(['eid' => (int) $auth['employee_id']]);

    return [
        'company_name' => $row['company_name'],
        'company_code' => $row['company_code'],
        'code' => $row['code'],
        'name' => $row['name'],
        'email' => $row['email'],
        'department' => $row['department'],
        'job_title' => catalog_label(JOB_TITLES, (int) $row['job_title']),
        'level' => catalog_label(LEVELS, (int) $row['level']),
        'skills' => implode(', ', $skills->fetchAll(PDO::FETCH_COLUMN)),
        'contract_type' => catalog_label(CONTRACT_TYPES, (int) $row['contract_type']),
        'join_date' => $row['join_date'],
        'phone' => $row['phone'] ?? '',
        'avatar_url' => upload_avatar_url('employee_avatar', $row['avatar']),
    ];
}

/** Cập nhật đúng hai cột phone và avatar; mọi trường khác trong form bị bỏ qua. */
function profile_employee_update(PDO $pdo, array $auth, array $post, mixed $file): array
{
    $phone = trim((string) ($post['phone'] ?? ''));
    $errors = [];
    if ($phone !== '' && !preg_match('/\A0[0-9]{9,10}\z/', $phone)) {
        $errors['phone'] = 'Số điện thoại không hợp lệ.';
    }
    // Kiểm ảnh trước khi ghi bất cứ thứ gì; ảnh sai/quá lớn -> lỗi đúng trường avatar.
    try {
        upload_validate('employee_avatar', $file, 'avatar');
    } catch (ApiException $exception) {
        if ($exception->status !== 422) {
            throw $exception;
        }
        $errors += $exception->errors ?: ['avatar' => $exception->getMessage()];
    }
    if ($errors !== []) {
        throw new ApiException(422, 'Vui lòng kiểm tra lại thông tin.', $errors);
    }

    $eid = (int) $auth['employee_id'];
    $cid = (int) $auth['company_id'];
    $current = $pdo->prepare('SELECT avatar FROM employees WHERE id = :eid AND company_id = :cid');
    $current->execute(['eid' => $eid, 'cid' => $cid]);
    $row = $current->fetch();
    if (!$row) {
        throw new ApiException(404, 'Không tìm thấy hồ sơ.');
    }

    // Không chọn ảnh mới: giữ ảnh cũ. Có ảnh mới: lưu tệp, ghi DB, rồi mới xóa ảnh cũ (upload_with_avatar).
    $avatar = upload_with_avatar('employee_avatar', $file, $row['avatar'], function (?string $newName) use ($pdo, $eid, $cid, $phone, $row): string {
        $final = $newName ?? $row['avatar'];
        $update = $pdo->prepare('UPDATE employees SET phone = :phone, avatar = :avatar WHERE id = :eid AND company_id = :cid');
        $update->execute(['phone' => $phone === '' ? null : $phone, 'avatar' => $final, 'eid' => $eid, 'cid' => $cid]);
        return (string) ($final ?? '');
    });

    return ['phone' => $phone, 'avatar_url' => upload_avatar_url('employee_avatar', $avatar === '' ? null : $avatar)];
}

function profile_employee_change_password(PDO $pdo, array $auth, array $body): void
{
    $current = (string) ($body['current'] ?? '');
    $new = (string) ($body['password'] ?? '');
    $confirm = (string) ($body['confirm'] ?? '');

    $stmt = $pdo->prepare('SELECT password FROM employees WHERE id = :eid AND company_id = :cid');
    $stmt->execute(['eid' => (int) $auth['employee_id'], 'cid' => (int) $auth['company_id']]);
    $hash = $stmt->fetchColumn();
    if (!is_string($hash) || $hash === '') {
        throw new ApiException(403, 'Tài khoản chưa có mật khẩu.');
    }

    $errors = [];
    if ($current === '') {
        $errors['current'] = 'Hãy nhập mật khẩu hiện tại.';
    } elseif (!password_verify($current, $hash)) {
        $errors['current'] = 'Mật khẩu hiện tại không đúng.';
    }
    if ($new === '') {
        $errors['password'] = 'Hãy nhập mật khẩu mới.';
    } elseif (strlen($new) < 8 || strlen($new) > 32 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/[0-9]/', $new)) {
        $errors['password'] = 'Mật khẩu từ 8 đến 32 ký tự, có cả chữ và số.';
    } elseif ($current !== '' && hash_equals($current, $new)) {
        $errors['password'] = 'Mật khẩu mới phải khác mật khẩu hiện tại.';
    }
    if ($confirm !== $new) {
        $errors['confirm'] = 'Mật khẩu nhập lại không khớp.';
    }
    if ($errors !== []) {
        throw new ApiException(422, reset($errors), $errors);
    }

    // Điều kiện password = hash cũ: hai yêu cầu đồng thời không ghi đè nhau.
    $update = $pdo->prepare(
        'UPDATE employees SET password = :new, password_token = NULL, token_expired = NULL
         WHERE id = :eid AND company_id = :cid AND password = :old'
    );
    $update->execute([
        'new' => password_hash($new, PASSWORD_DEFAULT),
        'eid' => (int) $auth['employee_id'],
        'cid' => (int) $auth['company_id'],
        'old' => $hash,
    ]);
    if ($update->rowCount() !== 1) {
        throw new ApiException(409, 'Mật khẩu vừa được thay đổi ở nơi khác. Hãy thử lại.');
    }
    session_regenerate_id(true); // Đổi ID phiên, giữ nguyên dữ liệu phiên và CSRF.
}
