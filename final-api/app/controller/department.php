<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/auth.php'; // Hợp đồng quyền của A (PR #20).
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../model/department.php';

/**
 * Kiểm tra dữ liệu thêm phòng ban theo bảng No7. Không nhận company_id từ client:
 * mọi trường lạ trong JSON (kể cả company_id, id) bị bỏ qua.
 */
function validate_department(array $input, int $companyId, DepartmentModel $model, ?int $exceptId = null): array
{
    $errors = [];
    $values = [];

    $code = $input['code'] ?? '';
    if (!is_string($code)) {
        $errors['code'] = 'Mã chỉ gồm chữ in hoa và số.';
    } else {
        $code = trim($code);
        if ($code === '') {
            $errors['code'] = 'Hãy nhập mã phòng ban.';
        } elseif (mb_strlen($code, 'UTF-8') > 10) {
            $errors['code'] = 'Không nhập quá 10 ký tự.';
        } elseif (!preg_match('/\A[A-Z0-9]+\z/', $code)) {
            $errors['code'] = 'Mã chỉ gồm chữ in hoa và số.';
        } elseif ($model->codeExists($companyId, $code, $exceptId)) {
            $errors['code'] = 'Mã phòng ban đã tồn tại.';
        }
        $values['code'] = $code;
    }

    $name = $input['name'] ?? '';
    if (!is_string($name) || !mb_check_encoding($name, 'UTF-8')) {
        $errors['name'] = 'Hãy nhập tên phòng ban.';
    } else {
        $name = trim($name);
        if ($name === '') {
            $errors['name'] = 'Hãy nhập tên phòng ban.';
        } elseif (mb_strlen($name, 'UTF-8') > 100) {
            $errors['name'] = 'Không nhập quá 100 ký tự.';
        }
        $values['name'] = $name;
    }

    $description = $input['description'] ?? null;
    if ($description === null) {
        $values['description'] = null;
    } elseif (!is_string($description) || !mb_check_encoding($description, 'UTF-8')) {
        $errors['description'] = 'Mô tả không hợp lệ.';
    } else {
        $description = trim($description);
        if (mb_strlen($description, 'UTF-8') > 500) {
            $errors['description'] = 'Không nhập quá 500 ký tự.';
        }
        $values['description'] = $description === '' ? null : $description;
    }

    // Trưởng phòng không bắt buộc; nếu có phải là nhân viên đang làm của cùng công ty.
    $manager = $input['manager_id'] ?? null;
    $values['manager_id'] = null;
    if ($manager !== null && $manager !== '') {
        $managerId = (is_int($manager) || (is_string($manager) && preg_match('/\A[1-9][0-9]{0,9}\z/', $manager)))
            ? (int) $manager : 0;
        if ($managerId < 1 || !$model->isActiveEmployee($companyId, $managerId)) {
            $errors['manager_id'] = 'Trưởng phòng không hợp lệ.';
        } else {
            $values['manager_id'] = $managerId;
        }
    }

    if ($errors !== []) {
        throw new ApiException(422, 'Vui lòng kiểm tra lại thông tin phòng ban.', $errors);
    }
    return $values;
}

/** ID dương dạng số nguyên (int hoặc chuỗi số); giá trị khác trả null. */
function department_id(mixed $value): ?int
{
    if (is_int($value) && $value > 0) {
        return $value;
    }
    if (is_string($value) && preg_match('/\A[1-9][0-9]{0,9}\z/', $value)) {
        return (int) $value;
    }
    return null;
}

class DepartmentController
{
    public function __construct(private DepartmentModel $model) {}

    public function index(array $query, array $auth): never
    {
        // company_id chỉ lấy từ session; không chấp nhận tham số lạ trên URL.
        foreach (array_keys($query) as $key) {
            if (!in_array($key, ['q', 'page', 'per_page', 'resource', 'id'], true)) {
                throw new ApiException(422, 'Invalid input.', [(string) $key => 'Unsupported parameter.']);
            }
        }
        if (array_key_exists('id', $query)) {
            // Lấy một phòng ban để điền sẵn form Sửa; ID công ty khác hoặc sai định dạng = không tồn tại.
            if (array_diff(array_keys($query), ['id']) !== []) {
                throw new ApiException(422, 'Invalid input.', ['id' => 'Không kết hợp id với tham số khác.']);
            }
            $id = department_id($query['id']);
            $found = $id === null ? null : $this->model->find($auth['company_id'], $id);
            if ($found === null) {
                throw new ApiException(404, 'Phòng ban không tồn tại.');
            }
            json_response(true, 'Department loaded.', $found);
        }
        $resource = $query['resource'] ?? 'list';
        if ($resource === 'managers') {
            json_response(true, 'Managers loaded.', ['items' => $this->model->managers($auth['company_id'])]);
        }
        if ($resource !== 'list') {
            throw new ApiException(422, 'Invalid input.', ['resource' => 'Unsupported value.']);
        }

        $keyword = search_keyword($query);
        $pagination = pagination_params($query + ['per_page' => 10]);
        if (!in_array($pagination['per_page'], [10, 20], true)) {
            throw new ApiException(422, 'Invalid input.', ['per_page' => 'Chọn 10 hoặc 20 dòng mỗi trang.']);
        }
        json_response(true, 'Departments loaded.', $this->model->search($auth['company_id'], $keyword, $pagination));
    }

    public function store(array $input, array $auth): never
    {
        $companyId = $auth['company_id'];
        $data = validate_department($input, $companyId, $this->model);
        $created = $this->model->create($companyId, $data);
        if ($created === null) {
            // Hai request thêm cùng mã gần như đồng thời: DB UNIQUE là chốt cuối.
            throw new ApiException(422, 'Vui lòng kiểm tra lại thông tin phòng ban.', ['code' => 'Mã phòng ban đã tồn tại.']);
        }
        json_response(true, 'Đã lưu phòng ban ' . $created['name'] . '.', $created, 201);
    }

    public function update(array $input, array $auth): never
    {
        $companyId = $auth['company_id'];
        $id = department_id($input['id'] ?? null);
        if ($id === null || $this->model->find($companyId, $id) === null) {
            throw new ApiException(404, 'Phòng ban không tồn tại.');
        }
        $data = validate_department($input, $companyId, $this->model, $id);
        $updated = $this->model->update($companyId, $id, $data);
        if ($updated === false) {
            throw new ApiException(422, 'Vui lòng kiểm tra lại thông tin phòng ban.', ['code' => 'Mã phòng ban đã tồn tại.']);
        }
        if ($updated === null) {
            throw new ApiException(404, 'Phòng ban không tồn tại.');
        }
        json_response(true, 'Đã lưu phòng ban ' . $updated['name'] . '.', $updated);
    }
}

// PDO có thể được truyền từ kiểm thử; endpoint thật dùng db() nguyên bản của thầy.
function department_api(?PDO $pdo = null): never
{
    api_init();
    $method = require_method(['GET', 'POST', 'PUT']);
    $pdo ??= db();
    $auth = require_hr(true, $pdo); // Đọc lại trạng thái HR/công ty ở mỗi request.
    $controller = new DepartmentController(new DepartmentModel($pdo));
    if ($method === 'GET') {
        $controller->index($_GET, $auth);
    }
    if ($_GET !== []) {
        throw new ApiException(400, 'Ghi phòng ban không nhận tham số trên URL.');
    }
    if ($method === 'PUT') {
        $controller->update(read_json_body(), $auth);
    }
    $controller->store(read_json_body(), $auth);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    department_api();
}
