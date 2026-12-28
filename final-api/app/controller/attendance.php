<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/auth.php'; // Hợp đồng của A, PR #20.
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../model/attendance.php';

require_once __DIR__.'/../model/work_calendar.php';

class AttendanceController
{
    public function __construct(private AttendanceModel $model) {}

    public function index(array $query, array $auth): never
    {
        // Không nhận company_id/employee_id từ URL; chưa có bộ lọc nghiệp vụ T4.
        foreach (array_keys($query) as $key) {
            if (!in_array($key, ['month','page','per_page'], true)) {
                throw new ApiException(422, 'Invalid input.', [$key=>'Unsupported parameter.']);
            }
        }
        $month = $query['month'] ?? date('Y-m');
        if (!is_string($month) || !preg_match('/\A[1-9][0-9]{3}-(0[1-9]|1[0-2])\z/', $month)) {
            throw new ApiException(422, 'Hãy chọn tháng hợp lệ.', ['month'=>'Dùng định dạng YYYY-MM.']);
        }
        if ($month > date('Y-m')) {
            throw new ApiException(422, 'Không chọn tháng trong tương lai.', ['month'=>'Không chọn tháng trong tương lai.']);
        }
        $pagination = pagination_params($query + ['per_page'=>20]);
        $data = $this->model->search($auth['company_id'], $month, $pagination);
        $data['month'] = $month;
        $data['company'] = ['id'=>$auth['company_id'], 'name'=>$auth['company_name']];
        json_response(true, 'Attendance loaded.', $data);
    }
}

// PDO có thể được truyền từ kiểm thử HTTP; endpoint thật dùng db() nguyên bản của thầy.
function attendance_api(?PDO $pdo = null): never
{
    api_init();
    $method = require_method(['GET','POST']);
    $pdo ??= db();
    if (($_GET['view'] ?? '') === 'mine') {
        $auth = require_employee(true, $pdo);
        $model = new WorkCalendar($pdo, $auth['company_id']);
        $month = $_GET['month'] ?? date('Y-m');
        if (array_diff(array_keys($_GET), ['view','month']) || !is_string($month)
            || !preg_match('/^[1-9]\d{3}-(0[1-9]|1[0-2])$/D', $month) || $month > date('Y-m')) {
            throw new ApiException(422, 'Tháng hoặc tham số không hợp lệ.');
        }
        if ($method === 'POST') {
            $body = read_json_body();
            if (array_diff(array_keys($body), ['action','replace']) || !in_array($body['action'] ?? '', ['check_in','check_out'], true)) {
                throw new ApiException(422, 'Thao tác chấm công không hợp lệ.');
            }
            $model->punch($auth['employee_id'], $body['action'], ($body['replace'] ?? false) === true, $_SERVER['REMOTE_ADDR']);
        }
        json_response(true, 'Chấm công', $model->mine($auth['employee_id'], $month));
    }
    require_method(['GET']);
    $auth = require_hr(true, $pdo); // Đọc lại trạng thái HR/công ty ở mỗi request.
    (new AttendanceController(new AttendanceModel($pdo)))->index($_GET, $auth);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    attendance_api();
}
