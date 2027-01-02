<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/../common/define.php';
require_once __DIR__ . '/../common/upload.php';
require_once __DIR__ . '/../common/mail.php';
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../model/employee_form.php';

const EMPLOYEE_GENDERS = [1 => 'Nam', 2 => 'Nữ', 3 => 'Khác'];
const EMPLOYEE_INVITE_HOURS = 72;
const EMPLOYEE_INVITE_SUBJECT = '[Quản lý nhân sự (HRM)] Mời bạn đặt mật khẩu tài khoản nhân viên';

/** Chuỗi ngày YYYY-MM-DD hợp lệ → DateTimeImmutable, ngược lại null. */
function employee_date(mixed $value): ?DateTimeImmutable
{
    if (!is_string($value) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        return null;
    }
    return new DateTimeImmutable($value);
}

/** Số trong danh mục (chuỗi số nguyên hoặc int); không hợp lệ trả null. */
function employee_catalog_value(mixed $value, array $catalog): ?int
{
    if (is_int($value) || (is_string($value) && preg_match('/\A[0-9]{1,3}\z/', $value))) {
        $number = (int) $value;
        return isset($catalog[$number]) ? $number : null;
    }
    return null;
}

/** Phép năm: 0–30, bước 0,5, chấp nhận dấu , hoặc . làm dấu thập phân. */
function employee_leave_days(mixed $value): ?float
{
    if (is_int($value) || is_float($value)) {
        $text = (string) $value;
    } elseif (is_string($value)) {
        $text = str_replace(',', '.', trim($value));
    } else {
        return null;
    }
    if (!preg_match('/\A\d{1,2}(\.\d{1,2})?\z/', $text)) {
        return null;
    }
    $number = (float) $text;
    return ($number >= 0 && $number <= 30 && fmod($number * 2, 1.0) === 0.0) ? $number : null;
}

/**
 * Kiểm tra form thêm/sửa nhân viên theo No9/No10. company_id, password*, token không bao giờ đọc từ client.
 * @return array{values: array, errors: array} ($errors rỗng = hợp lệ)
 */
function validate_employee_form(array $input, EmployeeFormModel $model, int $companyId, ?int $exceptId, bool $isUpdate): array
{
    $errors = [];
    $v = [];
    $text = static fn(string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';

    // Mã nhân viên: thêm mới được để trống (tự sinh), sửa thì bắt buộc.
    $code = $text('code');
    if ($code === '') {
        if ($isUpdate) {
            $errors['code'] = 'Hãy nhập mã nhân viên.';
        }
    } elseif (mb_strlen($code, 'UTF-8') > 10) {
        $errors['code'] = 'Không nhập quá 10 ký tự.';
    } elseif (!preg_match('/\A[A-Z0-9]+\z/', $code)) {
        $errors['code'] = 'Mã chỉ gồm chữ in hoa và số.';
    } elseif ($model->codeTaken($companyId, $code, $exceptId)) {
        $errors['code'] = 'Mã nhân viên đã tồn tại.';
    }
    $v['code'] = $code;

    $name = $text('name');
    if ($name === '' || !mb_check_encoding($name, 'UTF-8')) {
        $errors['name'] = 'Hãy nhập họ và tên.';
    } elseif (mb_strlen($name, 'UTF-8') > 100) {
        $errors['name'] = 'Không nhập quá 100 ký tự.';
    }
    $v['name'] = $name;

    $email = $text('email');
    if ($email === '') {
        $errors['email'] = 'Hãy nhập email.';
    } elseif (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Email không đúng định dạng.';
    } elseif ($model->emailTaken($companyId, $email, $exceptId)) {
        $errors['email'] = 'Email đã được dùng cho nhân viên khác.';
    }
    $v['email'] = $email;

    $phone = $text('phone');
    if ($phone !== '' && !preg_match('/\A0[0-9]{9,10}\z/', $phone)) {
        $errors['phone'] = 'Số điện thoại không hợp lệ.';
    }
    $v['phone'] = $phone === '' ? null : $phone;

    $today = new DateTimeImmutable('today');
    $birthdayText = $text('birthday');
    $v['birthday'] = null;
    if ($birthdayText !== '') {
        $birthday = employee_date($birthdayText);
        $age = $birthday !== null && $birthday <= $today ? $birthday->diff($today)->y : -1;
        if ($age < 16 || $age > 70) {
            $errors['birthday'] = 'Ngày sinh không hợp lệ (tuổi từ 16 đến 70).';
        } else {
            $v['birthday'] = $birthdayText;
        }
    }

    $gender = employee_catalog_value($input['gender'] ?? null, EMPLOYEE_GENDERS);
    if ($gender === null) {
        $errors['gender'] = 'Hãy chọn giới tính.';
    }
    $v['gender'] = $gender;

    $departmentRaw = $input['department_id'] ?? null;
    $departmentId = (is_string($departmentRaw) && preg_match('/\A[1-9][0-9]{0,9}\z/', $departmentRaw)) || (is_int($departmentRaw) && $departmentRaw > 0)
        ? (int) $departmentRaw : null;
    if (($input['department_id'] ?? '') === '' || !isset($input['department_id'])) {
        $errors['department_id'] = 'Hãy chọn phòng ban.';
    } elseif ($departmentId === null || !$model->departmentExists($companyId, $departmentId)) {
        $errors['department_id'] = 'Phòng ban không hợp lệ.';
    }
    $v['department_id'] = $departmentId;

    foreach (['job_title' => [JOB_TITLES, 'Hãy chọn chức danh.'], 'level' => [LEVELS, 'Hãy chọn cấp bậc.'], 'contract_type' => [CONTRACT_TYPES, 'Hãy chọn loại hợp đồng.']] as $field => [$catalog, $message]) {
        $value = employee_catalog_value($input[$field] ?? null, $catalog);
        if ($value === null) {
            $errors[$field] = $message;
        }
        $v[$field] = $value;
    }

    // Kỹ năng: danh sách mã cách nhau dấu phẩy, mỗi mã phải có trong bảng skills.
    $skills = [];
    $skillsRaw = $input['skills'] ?? '';
    if (!is_string($skillsRaw)) {
        $errors['skills'] = 'Kỹ năng không hợp lệ.';
    } elseif (trim($skillsRaw) !== '') {
        $skills = array_values(array_unique(array_map('trim', explode(',', $skillsRaw))));
        foreach ($skills as $skill) {
            if (!preg_match('/\A[A-Za-z0-9_]{1,20}\z/', $skill)) {
                $errors['skills'] = 'Kỹ năng không hợp lệ.';
            }
        }
        if (count($skills) > 20 || (!isset($errors['skills']) && !$model->skillsExist($skills))) {
            $errors['skills'] = 'Kỹ năng không hợp lệ.';
        }
    }
    $v['skills'] = $skills;

    $joinText = $text('join_date');
    $join = employee_date($joinText);
    if ($joinText === '') {
        $errors['join_date'] = 'Hãy nhập ngày vào làm.';
    } elseif ($join === null || $join < new DateTimeImmutable('1970-01-01') || $join > $today->modify('+60 days')) {
        $errors['join_date'] = 'Ngày vào làm không hợp lệ.';
        $join = null;
    }
    $v['join_date'] = $join?->format('Y-m-d');

    $leaveRaw = $input['leave_days_per_year'] ?? '';
    if ($leaveRaw === '' || $leaveRaw === null) {
        $errors['leave_days_per_year'] = 'Hãy nhập số ngày phép.';
        $v['leave_days_per_year'] = null;
    } else {
        $leave = employee_leave_days($leaveRaw);
        if ($leave === null) {
            $errors['leave_days_per_year'] = 'Số ngày phép từ 0 đến 30, bước 0,5.';
        }
        $v['leave_days_per_year'] = $leave;
    }

    // Trạng thái và ngày nghỉ việc chỉ có ở màn Sửa. Thêm mới luôn là Đang làm.
    $v['status'] = 1;
    $v['resign_date'] = null;
    $resign = null;
    if ($isUpdate) {
        $status = employee_catalog_value($input['status'] ?? null, EMPLOYEE_STATUSES);
        if ($status === null) {
            $errors['status'] = 'Hãy chọn trạng thái.';
        }
        $v['status'] = $status;
        if ($status === 2) {
            $resignText = $text('resign_date');
            if ($resignText === '') {
                $errors['resign_date'] = 'Hãy nhập ngày nghỉ việc.';
            } elseif (($resign = employee_date($resignText)) === null) {
                $errors['resign_date'] = 'Ngày nghỉ việc không hợp lệ.';
            } else {
                $v['resign_date'] = $resignText;
            }
        }
    }

    // 1.2: chỉ kiểm tra liên quan nhiều trường khi các trường trên đã hợp lệ.
    if ($errors === [] && $isUpdate && $v['status'] === 2 && $resign !== null && $join !== null && $resign < $join) {
        $errors['general'] = 'Ngày nghỉ việc không hợp lệ.';
    }

    return ['values' => $v, 'errors' => $errors];
}

/** Gộp lỗi ảnh (nếu có) vào lỗi các ô; ảnh được kiểm tra bằng upload.php dùng chung. */
function employee_validate_avatar(array $errors): array
{
    try {
        upload_validate('employee_avatar', $_FILES['avatar'] ?? null);
    } catch (ApiException $exception) {
        if ($exception->status === 422 && isset($exception->errors['avatar'])) {
            $errors['avatar'] = $exception->errors['avatar'];
        } else {
            throw $exception;
        }
    }
    return $errors;
}

/** Gửi email mời/đặt lại mật khẩu (sau khi đã COMMIT token). Không bao giờ chứa mật khẩu. */
function employee_send_invite(array $company, string $name, string $email, string $token): bool
{
    $link = hrm_frontend_url('#/set-password', ['token' => $token]);
    $e = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $html = '<p>Xin chào ' . $e($name) . ',</p>'
        . '<p>Công ty <strong>' . $e($company['name']) . '</strong> mời bạn đặt mật khẩu cho tài khoản nhân viên trên hệ thống HRM.</p>'
        . '<ul><li>Mã công ty: <strong>' . $e($company['code']) . '</strong></li>'
        . '<li>Email đăng nhập: <strong>' . $e($email) . '</strong></li></ul>'
        . '<p><a href="' . $e($link) . '">Đặt mật khẩu</a><br>Nếu nút không mở được, hãy dán liên kết này vào trình duyệt: ' . $e($link) . '</p>'
        . '<p>Liên kết có hiệu lực ' . EMPLOYEE_INVITE_HOURS . ' giờ và chỉ dùng được một lần.</p>';
    $result = hrm_send_mail($email, $name, EMPLOYEE_INVITE_SUBJECT, $html);
    if (!$result['ok']) {
        error_log('[HRM employee invite] ' . ($result['error'] ?? 'lỗi gửi mail') . ' (nhân viên ' . $email . ')');
    }
    return $result['ok'];
}

class EmployeeFormController
{
    public function __construct(private EmployeeFormModel $model) {}

    public function show(array $query, array $auth): never
    {
        $companyId = $auth['company_id'];
        foreach (array_keys($query) as $key) {
            if (!in_array($key, ['id', 'resource'], true) || count($query) > 1) {
                throw new ApiException(422, 'Invalid input.', [(string) $key => 'Unsupported parameter.']);
            }
        }
        if (($query['resource'] ?? null) === 'options') {
            $company = $this->model->company($companyId) ?? throw new ApiException(404, 'Công ty không tồn tại.');
            $labels = static fn(array $catalog): array => array_map(
                static fn(int $id, string $label): array => ['id' => $id, 'name' => $label], array_keys($catalog), $catalog
            );
            json_response(true, 'Options loaded.', [
                'company' => ['code' => $company['code'], 'name' => $company['name']],
                'default_leave_days' => $company['annual_leave_days'],
                'departments' => $this->model->departments($companyId),
                'skills' => $this->model->skills(),
                'genders' => $labels(EMPLOYEE_GENDERS),
                'job_titles' => $labels(JOB_TITLES),
                'levels' => $labels(LEVELS),
                'contract_types' => $labels(CONTRACT_TYPES),
                'statuses' => $labels(EMPLOYEE_STATUSES),
            ]);
        }
        if (isset($query['resource'])) {
            throw new ApiException(422, 'Invalid input.', ['resource' => 'Unsupported value.']);
        }
        $id = $query['id'] ?? null;
        $employee = is_string($id) && preg_match('/\A[1-9][0-9]{0,9}\z/', $id) ? $this->model->find($companyId, (int) $id) : null;
        if ($employee === null) {
            throw new ApiException(404, 'Nhân viên không tồn tại.');
        }
        $employee['avatar_url'] = upload_avatar_url('employee_avatar', $employee['avatar']);
        unset($employee['avatar']);
        json_response(true, 'Employee loaded.', $employee);
    }

    public function submit(array $input, array $auth): never
    {
        $companyId = $auth['company_id'];
        $operation = $input['operation'] ?? null;
        if ($operation === 'resend') {
            $this->resend($input, $auth);
        }
        if (!in_array($operation, ['create', 'update'], true)) {
            throw new ApiException(422, 'Invalid input.', ['operation' => 'Unsupported value.']);
        }
        $action = $input['action'] ?? null;
        if (!in_array($action, ['confirm', 'save'], true)) {
            throw new ApiException(422, 'Invalid input.', ['action' => 'Unsupported value.']);
        }
        $isUpdate = $operation === 'update';

        $current = null;
        if ($isUpdate) {
            $id = $input['id'] ?? null;
            $current = is_string($id) && preg_match('/\A[1-9][0-9]{0,9}\z/', $id) ? $this->model->find($companyId, (int) $id) : null;
            if ($current === null) {
                throw new ApiException(404, 'Nhân viên không tồn tại.');
            }
        }

        $checked = validate_employee_form($input, $this->model, $companyId, $current['id'] ?? null, $isUpdate);
        $errors = employee_validate_avatar($checked['errors']);
        if ($errors !== []) {
            throw new ApiException(422, 'Vui lòng kiểm tra lại thông tin nhân viên.', $errors);
        }
        $values = $checked['values'];

        if ($action === 'confirm') {
            $file = $_FILES['avatar'] ?? null;
            json_response(true, 'Thông tin hợp lệ.', [
                'values' => $values,
                'avatar_selected' => is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE,
            ]);
        }
        $isUpdate ? $this->saveUpdate($values, $current, $auth) : $this->saveCreate($values, $auth);
    }

    private function saveCreate(array $values, array $auth): never
    {
        $companyId = $auth['company_id'];
        $company = $this->model->company($companyId) ?? throw new ApiException(404, 'Công ty không tồn tại.');
        $token = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', time() + EMPLOYEE_INVITE_HOURS * 3600);
        try {
            $created = upload_with_avatar('employee_avatar', $_FILES['avatar'] ?? null, null, function (?string $avatar) use ($companyId, $values, $token, $expires): array {
                return $this->model->create($companyId, $values, $token, $expires, $avatar ?? '');
            });
        } catch (EmployeeConflict $conflict) {
            throw new ApiException(422, 'Vui lòng kiểm tra lại thông tin nhân viên.', [
                $conflict->field => $conflict->field === 'email' ? 'Email đã được dùng cho nhân viên khác.' : 'Mã nhân viên đã tồn tại.',
            ]);
        }
        // Gửi mail sau khi đã commit: lỗi mail không làm mất nhân viên vừa tạo.
        $mailSent = employee_send_invite($company, $values['name'], $values['email'], $token);
        $message = $mailSent
            ? 'Bạn đã đăng ký thành công nhân viên. Đã gửi email mời đặt mật khẩu tới ' . $values['email'] . '.'
            : 'Đã tạo nhân viên nhưng chưa gửi được email mời. Hãy bấm Gửi lại email ở màn hình Sửa.';
        json_response(true, $message, ['id' => $created['id'], 'code' => $created['code'], 'mail_sent' => $mailSent], 201);
    }

    private function saveUpdate(array $values, array $current, array $auth): never
    {
        $companyId = $auth['company_id'];
        // Model tự đọc lại email dưới khóa và xóa token nếu đổi email (link gửi tới địa chỉ cũ mất hiệu lực).
        try {
            $updated = upload_with_avatar('employee_avatar', $_FILES['avatar'] ?? null, $current['avatar'], function (?string $avatar) use ($companyId, $current, $values): ?array {
                return $this->model->update($companyId, $current['id'], $values, $avatar);
            });
        } catch (EmployeeConflict $conflict) {
            throw new ApiException(422, 'Vui lòng kiểm tra lại thông tin nhân viên.', [
                $conflict->field => $conflict->field === 'email' ? 'Email đã được dùng cho nhân viên khác.' : 'Mã nhân viên đã tồn tại.',
            ]);
        }
        if ($updated === null) {
            throw new ApiException(404, 'Nhân viên không tồn tại.');
        }
        json_response(true, 'Bạn đã cập nhật thành công nhân viên.', [
            'id' => $updated['id'],
            'invite_invalidated' => $updated['invite_invalidated'],
        ]);
    }

    private function resend(array $input, array $auth): never
    {
        $companyId = $auth['company_id'];
        $id = $input['id'] ?? null;
        $employee = is_string($id) && preg_match('/\A[1-9][0-9]{0,9}\z/', $id) ? $this->model->find($companyId, (int) $id) : null;
        if ($employee === null) {
            throw new ApiException(404, 'Nhân viên không tồn tại.');
        }
        if ($employee['status'] !== 1) {
            throw new ApiException(409, 'Chỉ gửi email cho nhân viên đang làm.');
        }
        $company = $this->model->company($companyId) ?? throw new ApiException(404, 'Công ty không tồn tại.');
        $token = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', time() + EMPLOYEE_INVITE_HOURS * 3600);
        // Token chỉ được ghi khi email trong DB vẫn là địa chỉ sắp gửi; nếu vừa bị đổi thì không gửi mail nào.
        if (!$this->model->rotateToken($companyId, $employee['id'], $employee['email'], $token, $expires)) {
            throw new ApiException(409, 'Thông tin nhân viên vừa thay đổi (email hoặc trạng thái). Hãy tải lại rồi gửi lại.');
        }
        if (!employee_send_invite($company, $employee['name'], $employee['email'], $token)) {
            throw new ApiException(502, 'Chưa gửi được email tới ' . $employee['email'] . '. Hãy thử lại sau.');
        }
        json_response(true, 'Đã gửi email tới ' . $employee['email'] . '.', ['id' => $employee['id'], 'has_password' => $employee['has_password']]);
    }
}

// PDO có thể được truyền từ kiểm thử; endpoint thật dùng db() nguyên bản của thầy.
function employee_form_api(?PDO $pdo = null): never
{
    api_init();
    $method = require_method(['GET', 'POST']);
    $pdo ??= db();
    $auth = require_hr(true, $pdo); // Đọc lại trạng thái HR/công ty ở mỗi request.
    $controller = new EmployeeFormController(new EmployeeFormModel($pdo));
    if ($method === 'GET') {
        $controller->show($_GET, $auth);
    }
    if ($_GET !== []) {
        throw new ApiException(400, 'Ghi nhân viên không nhận tham số trên URL.');
    }
    upload_guard_post_size();
    // multipart/form-data (có thể kèm ảnh) hoặc application/x-www-form-urlencoded; PHP điền $_POST và $_FILES.
    $contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if (!in_array($contentType, ['multipart/form-data', 'application/x-www-form-urlencoded'], true)) {
        throw new ApiException(415, 'Gửi biểu mẫu dạng multipart/form-data.');
    }
    $controller->submit($_POST, $auth);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    employee_form_api();
}
