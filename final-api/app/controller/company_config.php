<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/auth.php'; // Hợp đồng quyền của A (PR #20).
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../model/company_config.php';

/** Đổi chuỗi giờ "H:i" (hoặc "H:i:00") sang phút trong ngày; null nếu không đúng định dạng. */
function config_time_minutes(mixed $value): ?int
{
    if (!is_string($value) || !preg_match('/\A([01][0-9]|2[0-3]):([0-5][0-9])(?::00)?\z/', trim($value), $m)) {
        return null;
    }
    return (int) $m[1] * 60 + (int) $m[2];
}

function config_minutes_text(int $minutes): string
{
    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
}

/**
 * Kiểm tra cấu hình công ty theo bảng No6 (mục 1.1 và 1.2). company_id, id và mã công ty gửi lên bị bỏ qua:
 * công ty luôn là công ty của HR trong session, mã công ty chỉ đọc.
 */
function validate_company_config(array $input): array
{
    $errors = [];
    $values = [];

    $name = $input['name'] ?? '';
    if (!is_string($name) || !mb_check_encoding($name, 'UTF-8') || trim($name) === '') {
        $errors['name'] = 'Hãy nhập tên công ty.';
    } elseif (mb_strlen(trim($name), 'UTF-8') > 100) {
        $errors['name'] = 'Không nhập quá 100 ký tự.';
    } else {
        $values['name'] = trim($name);
    }

    $isBlank = static fn (mixed $v): bool => $v === null || (is_string($v) && trim($v) === '');

    $start = null;
    $end = null;
    if ($isBlank($input['work_start'] ?? null)) {
        $errors['work_start'] = 'Hãy nhập giờ bắt đầu.';
    } elseif (($start = config_time_minutes($input['work_start'])) === null) {
        $errors['work_start'] = 'Giờ không hợp lệ.';
    }
    if ($isBlank($input['work_end'] ?? null)) {
        $errors['work_end'] = 'Hãy nhập giờ kết thúc.';
    } elseif (($end = config_time_minutes($input['work_end'])) === null) {
        $errors['work_end'] = 'Giờ không hợp lệ.';
    } elseif ($start !== null && $end <= $start) {
        $errors['work_end'] = 'Giờ kết thúc phải sau giờ bắt đầu.';
    }

    // Nghỉ trưa: bỏ trống cả hai = không nghỉ trưa; có "từ" thì bắt buộc có "đến".
    $breakStart = null;
    $breakEnd = null;
    $hasBreakStart = !$isBlank($input['break_start'] ?? null);
    $hasBreakEnd = !$isBlank($input['break_end'] ?? null);
    if ($hasBreakStart) {
        if (($breakStart = config_time_minutes($input['break_start'])) === null) {
            $errors['break_start'] = 'Giờ không hợp lệ.';
        } elseif ($start !== null && $end !== null && $end > $start && ($breakStart < $start || $breakStart >= $end)) {
            $errors['break_start'] = 'Giờ nghỉ trưa phải nằm trong giờ làm.';
        }
        if (!$hasBreakEnd) {
            $errors['break_end'] = 'Hãy nhập giờ kết thúc nghỉ trưa.';
        }
    } elseif ($hasBreakEnd) {
        $errors['break_start'] = 'Hãy nhập giờ bắt đầu nghỉ trưa.';
    }
    if ($hasBreakEnd) {
        if (($breakEnd = config_time_minutes($input['break_end'])) === null) {
            $errors['break_end'] = 'Giờ nghỉ trưa không hợp lệ.';
        } elseif ($breakStart !== null && $breakEnd <= $breakStart) {
            $errors['break_end'] = 'Giờ nghỉ trưa không hợp lệ.';
        } elseif ($end !== null && $start !== null && $end > $start && $breakEnd > $end) {
            $errors['break_end'] = 'Giờ nghỉ trưa không hợp lệ.';
        }
    }

    $late = $input['late_grace_minutes'] ?? null;
    if ($isBlank($late)) {
        $errors['late_grace_minutes'] = 'Hãy nhập số phút.';
    } elseif (!(is_int($late) || (is_string($late) && preg_match('/\A[0-9]{1,3}\z/', trim($late))))
        || (int) $late < 0 || (int) $late > 60) {
        $errors['late_grace_minutes'] = 'Số phút phải từ 0 đến 60.';
    } else {
        $values['late_grace_minutes'] = (int) $late;
    }

    $days = $input['work_days'] ?? null;
    if (is_string($days) && trim($days) !== '') {
        $days = explode(',', $days);
    }
    if ($days === null || $days === [] || $days === '') {
        $errors['work_days'] = 'Hãy chọn ít nhất 1 ngày làm việc.';
    } elseif (!is_array($days)) {
        $errors['work_days'] = 'Ngày làm việc không hợp lệ.';
    } else {
        $clean = [];
        foreach ($days as $day) {
            $valid = is_int($day) || (is_string($day) && preg_match('/\A[1-7]\z/', trim($day)));
            if (!$valid || (int) $day < 1 || (int) $day > 7) {
                $clean = null;
                break;
            }
            $clean[(int) $day] = (int) $day;
        }
        if ($clean === null) {
            $errors['work_days'] = 'Ngày làm việc không hợp lệ.';
        } else {
            ksort($clean);
            $values['work_days'] = array_values($clean);
        }
    }

    $leave = $input['annual_leave_days'] ?? null;
    if ($isBlank($leave)) {
        $errors['annual_leave_days'] = 'Hãy nhập số ngày phép.';
    } else {
        $number = null;
        if (is_int($leave) || is_float($leave)) {
            $number = (float) $leave;
        } elseif (is_string($leave) && preg_match('/\A[0-9]{1,2}(?:[.,][0-9])?\z/', trim($leave))) {
            $number = (float) str_replace(',', '.', trim($leave));
        }
        if ($number === null || !is_finite($number) || $number < 0 || $number > 30
            || abs($number * 2 - round($number * 2)) > 1e-9) {
            $errors['annual_leave_days'] = 'Số ngày phép từ 0 đến 30, bước 0,5.';
        } else {
            $values['annual_leave_days'] = $number;
        }
    }

    // 1.2: chỉ kiểm tra liên trường khi các trường riêng lẻ đã hợp lệ.
    if ($errors === []) {
        $okHours = $end > $start;
        $okBreak = ($breakStart === null && $breakEnd === null)
            || ($breakStart !== null && $breakEnd !== null && $start <= $breakStart && $breakStart < $breakEnd && $breakEnd <= $end);
        if (!$okHours || !$okBreak) {
            $errors['general'] = 'Khung giờ làm việc không hợp lệ.';
        }
    }
    if ($errors !== []) {
        throw new ApiException(422, 'Vui lòng kiểm tra lại cấu hình công ty.', $errors);
    }

    $values['work_start'] = config_minutes_text($start);
    $values['work_end'] = config_minutes_text($end);
    $values['break_start'] = $breakStart === null ? null : config_minutes_text($breakStart);
    $values['break_end'] = $breakEnd === null ? null : config_minutes_text($breakEnd);
    return $values;
}

class CompanyConfigController
{
    public function __construct(private CompanyConfigModel $model) {}

    public function show(array $query, array $auth): never
    {
        // Không có ID/tham số trên URL: luôn là công ty của HR đang đăng nhập.
        foreach (array_keys($query) as $key) {
            throw new ApiException(422, 'Invalid input.', [(string) $key => 'Unsupported parameter.']);
        }
        $config = $this->model->find($auth['company_id']);
        if ($config === null) {
            throw new ApiException(404, 'Không tìm thấy công ty.');
        }
        json_response(true, 'Company config loaded.', $config);
    }

    public function submit(array $input, array $auth): never
    {
        $action = $input['action'] ?? '';
        if ($action !== 'confirm' && $action !== 'save') {
            throw new ApiException(422, 'Invalid input.', ['action' => 'Dùng action = confirm hoặc save.']);
        }
        $current = $this->model->find($auth['company_id']);
        if ($current === null) {
            throw new ApiException(404, 'Không tìm thấy công ty.');
        }
        $values = validate_company_config($input);
        if ($action === 'confirm') {
            // Bước XÁC NHẬN: chỉ kiểm tra, không ghi DB. Mã công ty luôn lấy từ DB.
            json_response(true, 'Cấu hình hợp lệ.', ['code' => $current['code']] + $values);
        }
        $saved = $this->model->update($auth['company_id'], $values);
        json_response(true, 'Bạn đã cập nhật thành công cấu hình công ty.', $saved);
    }
}

// PDO có thể được truyền từ kiểm thử; endpoint thật dùng db() nguyên bản của thầy.
function company_config_api(?PDO $pdo = null): never
{
    api_init();
    $method = require_method(['GET', 'POST']);
    $pdo ??= db();
    $auth = require_hr(true, $pdo); // Đọc lại trạng thái HR/công ty ở mỗi request.
    $controller = new CompanyConfigController(new CompanyConfigModel($pdo));
    if ($method === 'GET') {
        $controller->show($_GET, $auth);
    }
    if ($_GET !== []) {
        throw new ApiException(400, 'Cập nhật cấu hình không nhận tham số trên URL.');
    }
    $controller->submit(read_json_body(), $auth);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    company_config_api();
}
