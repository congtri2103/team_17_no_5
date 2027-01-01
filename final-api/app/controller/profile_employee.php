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
    $validated = null;
    try {
        $validated = upload_validate('employee_avatar', $file, 'avatar');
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
    $phoneValue = $phone === '' ? null : $phone;

    // Không chọn ảnh mới: chỉ cập nhật cột phone, không đọc/ghi avatar nên không ghi đè ảnh do phiên khác vừa thay.
    if ($validated === null) {
        $update = $pdo->prepare('UPDATE employees SET phone = :phone WHERE id = :eid AND company_id = :cid');
        $update->execute(['phone' => $phoneValue, 'eid' => $eid, 'cid' => $cid]);
        if ($update->rowCount() === 0) {
            $exists = $pdo->prepare('SELECT 1 FROM employees WHERE id = :eid AND company_id = :cid');
            $exists->execute(['eid' => $eid, 'cid' => $cid]);
            if (!$exists->fetchColumn()) {
                throw new ApiException(404, 'Không tìm thấy hồ sơ.');
            }
        }
        $cur = $pdo->prepare('SELECT avatar FROM employees WHERE id = :eid AND company_id = :cid');
        $cur->execute(['eid' => $eid, 'cid' => $cid]);
        $avatar = $cur->fetchColumn();
        return ['phone' => $phone, 'avatar_url' => upload_avatar_url('employee_avatar', is_string($avatar) ? $avatar : null)];
    }

    // Có ảnh mới: lưu tệp, khóa dòng nhân viên, đọc ảnh đang dùng NGAY TRONG giao dịch, ghi, commit rồi mới xóa ảnh cũ đó.
    $newName = upload_store($validated);
    $old = null;
    try {
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT avatar FROM employees WHERE id = :eid AND company_id = :cid FOR UPDATE');
        $lock->execute(['eid' => $eid, 'cid' => $cid]);
        $row = $lock->fetch();
        if (!$row) {
            throw new ApiException(404, 'Không tìm thấy hồ sơ.');
        }
        $old = $row['avatar'];
        $update = $pdo->prepare('UPDATE employees SET phone = :phone, avatar = :avatar WHERE id = :eid AND company_id = :cid');
        $update->execute(['phone' => $phoneValue, 'avatar' => $newName, 'eid' => $eid, 'cid' => $cid]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        upload_delete('employee_avatar', $newName);
        throw $exception;
    }
    if (is_string($old) && $old !== '' && $old !== $newName) {
        upload_delete('employee_avatar', $old);
    }

    return ['phone' => $phone, 'avatar_url' => upload_avatar_url('employee_avatar', $newName)];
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
    } elseif (!mb_check_encoding($new, 'UTF-8') || mb_strlen($new, 'UTF-8') < 8 || mb_strlen($new, 'UTF-8') > 32
        || strlen($new) > 72 // bcrypt chỉ dùng 72 byte đầu: từ chối thay vì cắt ngầm
        || !preg_match('/\p{L}/u', $new) || !preg_match('/[0-9]/', $new)) {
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
