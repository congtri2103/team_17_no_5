<?php
declare(strict_types=1);

/**
 * Upload ảnh đại diện dùng chung (Issue #10, B1) cho HR (No3/No4/No15) và nhân viên (No9/No10/No17).
 *
 * Hợp đồng gọi (multipart/form-data, POST; PHP không điền $_FILES cho PUT):
 *   - trường file: "avatar" (một tệp duy nhất);
 *   - gọi upload_with_avatar($profile, $_FILES['avatar'] ?? null, $tenAnhHienTai, function (?string $tenMoi) {...});
 *   - callback tự làm toàn bộ việc ghi DB và COMMIT; $tenMoi = null nghĩa là "không chọn ảnh": INSERT lưu '',
 *     UPDATE không đụng cột avatar (giữ ảnh cũ);
 *   - lỗi ảnh: ApiException 422 với errors['avatar']; lỗi ghi tệp: ApiException 500 (không lộ đường dẫn).
 * Chi tiết và ví dụ: docs/phan-b-upload.md.
 */
require_once __DIR__ . '/api.php';

const UPLOAD_MAX_BYTES = 2097152; // 2MB theo đặc tả, kiểm tra trên kích thước thật của tệp.

/**
 * Hai nơi lưu theo đặc tả: avatar HR trong web/avatar, avatar nhân viên trong web/avatar/employee
 * ("web" của đề là thư mục final-api của nhóm). Tên miền mở rộng -> kiểu ảnh thật cho phép.
 */
function upload_profiles(): array
{
    return [
        'hr_avatar' => [
            'dir' => 'avatar',
            'types' => ['jpg' => IMAGETYPE_JPEG, 'jpeg' => IMAGETYPE_JPEG, 'png' => IMAGETYPE_PNG, 'gif' => IMAGETYPE_GIF],
            'type_message' => 'Avatar phải là ảnh jpg, jpeg, png hoặc gif.',
            'size_message' => 'Avatar không vượt quá 2MB.',
        ],
        'employee_avatar' => [
            'dir' => 'avatar/employee',
            'types' => ['jpg' => IMAGETYPE_JPEG, 'jpeg' => IMAGETYPE_JPEG, 'png' => IMAGETYPE_PNG],
            'type_message' => 'Ảnh phải là jpg, jpeg, png và không quá 2MB.',
            'size_message' => 'Ảnh phải là jpg, jpeg, png và không quá 2MB.',
        ],
    ];
}

function upload_profile(string $profile): array
{
    $profiles = upload_profiles();
    if (!isset($profiles[$profile])) {
        throw new InvalidArgumentException('Unknown upload profile.');
    }
    return $profiles[$profile];
}

/** Thư mục gốc chứa avatar/. Mặc định final-api; chỉ kiểm thử mới định nghĩa HRM_UPLOAD_ROOT. */
function upload_root(): string
{
    return defined('HRM_UPLOAD_ROOT') ? rtrim((string) HRM_UPLOAD_ROOT, '/\\') : dirname(__DIR__, 2);
}

function upload_directory(string $profile): string
{
    return upload_root() . '/' . upload_profile($profile)['dir'];
}

function upload_field_error(string $field, string $message): ApiException
{
    return new ApiException(422, 'Invalid input.', [$field => $message]);
}

function upload_ini_bytes(string $value): int
{
    $value = trim($value);
    $number = (int) $value;
    return match (strtolower(substr($value, -1))) {
        'g' => $number * 1073741824,
        'm' => $number * 1048576,
        'k' => $number * 1024,
        default => $number,
    };
}

/**
 * Gọi đầu endpoint nhận file: nếu thân request vượt post_max_size thì PHP bỏ trống cả $_POST lẫn $_FILES,
 * form sẽ trông như "chưa nhập gì". Báo lỗi rõ ràng thay vì xử lý như bỏ trống.
 */
function upload_guard_post_size(string $field = 'avatar'): void
{
    $limit = upload_ini_bytes((string) ini_get('post_max_size'));
    $length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($limit > 0 && $length > $limit) {
        throw new ApiException(413, 'Invalid input.', [$field => 'Dung lượng tải lên vượt quá giới hạn của máy chủ.']);
    }
}

/**
 * Kiểm tra một phần tử $_FILES. Trả null nếu không chọn tệp; trả mô tả tệp hợp lệ để lưu;
 * ném ApiException 422/500 nếu không hợp lệ. Không ghi gì lên đĩa.
 * Kiểm tra: lỗi tải lên, tệp do PHP nhận qua HTTP, kích thước thật <= 2MB, phần mở rộng,
 * kiểu ảnh thật qua nội dung (getimagesize, không cần extension fileinfo) và khớp với phần mở rộng.
 */
function upload_validate(string $profile, mixed $file, string $field = 'avatar'): ?array
{
    $rules = upload_profile($profile);
    if ($file === null) {
        return null;
    }
    if (!is_array($file) || !isset($file['error'], $file['tmp_name'], $file['name']) || is_array($file['tmp_name'])
        || is_array($file['error']) || is_array($file['name'])) {
        throw upload_field_error($field, 'Chỉ được tải lên một tệp ảnh.');
    }
    $error = (int) $file['error'];
    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw upload_field_error($field, $rules['size_message']);
    }
    if ($error === UPLOAD_ERR_NO_TMP_DIR || $error === UPLOAD_ERR_CANT_WRITE || $error === UPLOAD_ERR_EXTENSION) {
        error_log('Upload error code ' . $error);
        throw new ApiException(500, 'Không lưu được ảnh. Vui lòng thử lại.');
    }
    if ($error !== UPLOAD_ERR_OK) {
        throw upload_field_error($field, 'Tải ảnh lên chưa hoàn tất. Vui lòng chọn lại ảnh.');
    }

    $tmp = (string) $file['tmp_name'];
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw upload_field_error($field, $rules['type_message']);
    }
    $size = filesize($tmp);
    if ($size === false || $size < 1) {
        throw upload_field_error($field, $rules['type_message']);
    }
    if ($size > UPLOAD_MAX_BYTES) {
        throw upload_field_error($field, $rules['size_message']);
    }
    $extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if (!isset($rules['types'][$extension])) {
        throw upload_field_error($field, $rules['type_message']);
    }
    $info = @getimagesize($tmp);
    if ($info === false || ($info[2] ?? null) !== $rules['types'][$extension]) {
        throw upload_field_error($field, $rules['type_message']);
    }
    $saved = match ($info[2]) { IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', default => 'gif' };
    return [
        'profile' => $profile,
        'tmp' => $tmp,
        'extension' => $saved,
        'mime' => image_type_to_mime_type($info[2]),
        'size' => $size,
    ];
}

/** Tên tệp do hệ thống sinh (uniqid + hậu tố ngẫu nhiên + đuôi theo kiểu ảnh thật); không dùng tên người dùng gửi. */
function upload_new_name(string $extension): string
{
    return uniqid() . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
}

/** Tên có thể nằm trong DB và được phép xóa/hiển thị: chỉ ký tự an toàn, không đường dẫn, đuôi ảnh. */
function upload_valid_name(?string $name): bool
{
    return is_string($name) && preg_match('/\A[A-Za-z0-9][A-Za-z0-9_.-]{0,99}\.(?:jpg|jpeg|png|gif)\z/i', $name) === 1
        && !str_contains($name, '..');
}

/** Chuyển tệp đã kiểm tra vào thư mục của profile và trả về tên mới. Ném ApiException 500 khi không ghi được. */
function upload_store(array $validated): string
{
    $directory = upload_directory($validated['profile']);
    if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
        error_log('Upload: cannot create directory ' . $directory);
        throw new ApiException(500, 'Không lưu được ảnh. Vui lòng thử lại.');
    }
    for ($try = 0; $try < 5; $try++) {
        $name = upload_new_name($validated['extension']);
        $target = $directory . '/' . $name;
        if (!file_exists($target)) {
            if (@move_uploaded_file($validated['tmp'], $target)) {
                @chmod($target, 0644);
                return $name;
            }
            error_log('Upload: cannot write ' . $target);
            break;
        }
    }
    throw new ApiException(500, 'Không lưu được ảnh. Vui lòng thử lại.');
}

/**
 * Xóa một ảnh theo tên đã lưu trong DB. An toàn: bỏ qua tên rỗng/không hợp lệ (chống ../), chỉ xóa tệp thường
 * trong đúng thư mục của profile, không đi theo liên kết. Không ném lỗi; trả true nếu đã xóa.
 */
function upload_delete(string $profile, ?string $name): bool
{
    if (!upload_valid_name($name)) {
        return false;
    }
    $path = upload_directory($profile) . '/' . $name;
    if (!is_file($path) || is_link($path)) {
        return false;
    }
    return @unlink($path);
}

/** Đường dẫn tương đối so với gốc API (vd. /avatar/employee/abc.png) để ghép với URL backend; null nếu chưa có ảnh. */
function upload_avatar_url(string $profile, ?string $name): ?string
{
    return upload_valid_name($name) ? '/' . upload_profile($profile)['dir'] . '/' . $name : null;
}

/**
 * Luồng chuẩn cho đăng ký/thêm/sửa có ảnh:
 *   1. kiểm tra ảnh (lỗi: không ghi gì);  2. lưu tệp mới;  3. chạy $save($tenMoi) (callback ghi DB và COMMIT);
 *   4a. callback thành công: xóa ảnh cũ (nếu có ảnh mới thay thế);
 *   4b. callback ném lỗi: xóa tệp mới vừa lưu, giữ nguyên ảnh cũ, ném lại lỗi.
 * Ảnh cũ chỉ bị xóa sau khi DB đã lưu thành công. $currentName là tên ảnh đang dùng (đọc từ DB theo đúng công ty/quyền).
 */
function upload_with_avatar(string $profile, mixed $file, ?string $currentName, callable $save, string $field = 'avatar'): mixed
{
    $validated = upload_validate($profile, $file, $field);
    $newName = $validated === null ? null : upload_store($validated);
    try {
        $result = $save($newName);
    } catch (Throwable $exception) {
        if ($newName !== null) {
            upload_delete($profile, $newName);
        }
        throw $exception;
    }
    if ($newName !== null && $currentName !== null && $currentName !== '' && $currentName !== $newName) {
        upload_delete($profile, $currentName);
    }
    return $result;
}
