<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/auth.php'; // Hợp đồng quyền của A (PR #20).
require_once __DIR__ . '/../common/define.php';
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../model/employee.php';

class EmployeeController
{
    public function __construct(private EmployeeModel $model) {}

    public function index(array $query, array $auth): never
    {
        // company_id chỉ lấy từ session; tham số lạ (kể cả company_id) bị từ chối thay vì bị bỏ qua âm thầm.
        foreach (array_keys($query) as $key) {
            if (!in_array($key, ['q', 'page', 'per_page', 'department_id', 'job_title', 'skills', 'status', 'resource'], true)) {
                throw new ApiException(422, 'Invalid input.', [(string) $key => 'Unsupported parameter.']);
            }
        }
        if (($query['resource'] ?? null) === 'filters') {
            json_response(true, 'Filters loaded.', $this->model->filterOptions($auth['company_id']) + [
                'job_titles' => array_map(static fn(int $id, string $name): array => ['id' => $id, 'name' => $name], array_keys(JOB_TITLES), JOB_TITLES),
                'statuses' => array_map(static fn(int $id, string $name): array => ['id' => $id, 'name' => $name], array_keys(EMPLOYEE_STATUSES), EMPLOYEE_STATUSES),
            ]);
        }
        if (array_key_exists('resource', $query)) {
            throw new ApiException(422, 'Invalid input.', ['resource' => 'Unsupported value.']);
        }
        $keyword = search_keyword($query);
        $pagination = pagination_params($query + ['per_page' => 10]);
        if (!in_array($pagination['per_page'], [10, 20], true)) {
            throw new ApiException(422, 'Invalid input.', ['per_page' => 'Chọn 10 hoặc 20 dòng mỗi trang.']);
        }
        json_response(true, 'Employees loaded.', $this->model->search($auth['company_id'], $keyword, $pagination, $this->filters($query)));
    }

    /** Đọc và kiểm tra bộ lọc No8. Phòng ban của công ty khác không khớp dòng nào (coi như không tồn tại). */
    private function filters(array $query): array
    {
        $filters = ['department_id' => null, 'job_title' => null, 'skills' => [], 'statuses' => [1]];
        if (($query['department_id'] ?? '') !== '') {
            $filters['department_id'] = positive_integer($query['department_id'], 'department_id');
        }
        if (($query['job_title'] ?? '') !== '') {
            $title = positive_integer($query['job_title'], 'job_title');
            if (!isset(JOB_TITLES[$title])) {
                throw new ApiException(422, 'Invalid input.', ['job_title' => 'Chức danh không hợp lệ.']);
            }
            $filters['job_title'] = $title;
        }
        if (array_key_exists('skills', $query)) {
            $codes = $this->list($query['skills'], 'skills', 20);
            foreach ($codes as $code) {
                if (!preg_match('/\A[A-Za-z0-9_]{1,20}\z/', $code)) {
                    throw new ApiException(422, 'Invalid input.', ['skills' => 'Kỹ năng không hợp lệ.']);
                }
            }
            if (count($this->model->existingSkillCodes($codes)) !== count($codes)) {
                throw new ApiException(422, 'Invalid input.', ['skills' => 'Kỹ năng không hợp lệ.']);
            }
            $filters['skills'] = $codes;
        }
        // Mặc định chọn "Đang làm"; status= (rỗng) nghĩa là không chọn ô nào = không lọc trạng thái.
        if (array_key_exists('status', $query)) {
            $statuses = [];
            foreach ($this->list($query['status'], 'status', 2) as $value) {
                if (!preg_match('/\A[12]\z/', $value)) {
                    throw new ApiException(422, 'Invalid input.', ['status' => 'Trạng thái không hợp lệ.']);
                }
                $statuses[] = (int) $value;
            }
            $filters['statuses'] = $statuses;
        }
        return $filters;
    }

    /** Danh sách giá trị cách nhau dấu phẩy, bỏ trùng, tối đa $max phần tử. */
    private function list(mixed $value, string $field, int $max): array
    {
        if (!is_string($value)) {
            throw new ApiException(422, 'Invalid input.', [$field => 'Giá trị không hợp lệ.']);
        }
        $items = $value === '' ? [] : array_values(array_unique(explode(',', $value)));
        if (count($items) > $max) {
            throw new ApiException(422, 'Invalid input.', [$field => 'Chọn quá nhiều giá trị.']);
        }
        return $items;
    }

    public function destroy(array $input, array $auth): never
    {
        $id = $input['id'] ?? null;
        if (!(is_int($id) && $id > 0) && !(is_string($id) && preg_match('/\A[1-9][0-9]{0,9}\z/', $id))) {
            throw new ApiException(404, 'Nhân viên không tồn tại.');
        }
        $result = $this->model->delete($auth['company_id'], (int) $id);
        if ($result === 'missing') {
            throw new ApiException(404, 'Nhân viên không tồn tại.');
        }
        if ($result === 'blocked') {
            throw new ApiException(409, 'Nhân viên đã có dữ liệu chấm công / nghỉ phép, không thể xóa. Hãy chuyển trạng thái Đã nghỉ việc.');
        }
        json_response(true, 'Đã xóa nhân viên.', ['id' => (int) $id]);
    }
}

// PDO có thể được truyền từ kiểm thử; endpoint thật dùng db() nguyên bản của thầy.
function employee_api(?PDO $pdo = null): never
{
    api_init();
    $method = require_method(['GET', 'DELETE']);
    $pdo ??= db();
    $auth = require_hr(true, $pdo); // Đọc lại trạng thái HR/công ty ở mỗi request.
    $controller = new EmployeeController(new EmployeeModel($pdo));
    if ($method === 'DELETE') {
        if ($_GET !== []) {
            throw new ApiException(400, 'Xóa nhân viên không nhận tham số trên URL.');
        }
        $controller->destroy(read_json_body(), $auth);
    }
    $controller->index($_GET, $auth);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    employee_api();
}
