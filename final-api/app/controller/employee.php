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
        // company_id chỉ lấy từ session. Bộ lọc phòng ban/chức danh/kỹ năng/trạng thái là T4,
        // nên tham số lạ (kể cả company_id, department_id) bị từ chối thay vì bị bỏ qua âm thầm.
        foreach (array_keys($query) as $key) {
            if (!in_array($key, ['q', 'page', 'per_page'], true)) {
                throw new ApiException(422, 'Invalid input.', [(string) $key => 'Unsupported parameter.']);
            }
        }
        $keyword = search_keyword($query);
        $pagination = pagination_params($query + ['per_page' => 10]);
        if (!in_array($pagination['per_page'], [10, 20], true)) {
            throw new ApiException(422, 'Invalid input.', ['per_page' => 'Chọn 10 hoặc 20 dòng mỗi trang.']);
        }
        json_response(true, 'Employees loaded.', $this->model->search($auth['company_id'], $keyword, $pagination));
    }
}

// PDO có thể được truyền từ kiểm thử; endpoint thật dùng db() nguyên bản của thầy.
function employee_api(?PDO $pdo = null): never
{
    api_init();
    require_method(['GET']);
    $pdo ??= db();
    $auth = require_hr(true, $pdo); // Đọc lại trạng thái HR/công ty ở mỗi request.
    (new EmployeeController(new EmployeeModel($pdo)))->index($_GET, $auth);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    employee_api();
}
