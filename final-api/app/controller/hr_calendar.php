<?php
declare(strict_types=1);
require_once __DIR__.'/../common/auth.php';
require_once __DIR__.'/../model/hr_calendar.php';
require_once __DIR__.'/common.php';

api_init();
$method = require_method(['GET','POST']);
$db = db();
$auth = require_hr(true,$db);
$model = new HrCalendar($db,$auth['company_id']);
if ($method === 'GET') {
    $month = $_GET['month'] ?? date('Y-m');
    if (!is_string($month) || !preg_match('/^[1-9]\d{3}-(0[1-9]|1[0-2])$/D',$month) || $month > date('Y-m')
        || array_diff(array_keys($_GET),['month','page','q','department','format'])) {
        throw new ApiException(422,'Tháng hoặc tham số không hợp lệ.');
    }
    $dep = !empty($_GET['department']) ? positive_integer($_GET['department'],'department') : null;
    $keyword = search_keyword($_GET);
    $page = pagination_params($_GET+['per_page'=>20]);
    if (isset($_GET['format'])) {
        if ($_GET['format'] !== 'csv') throw new ApiException(422,'Định dạng không hợp lệ.');
        require_once __DIR__.'/../common/attendance_csv.php';
        download_attendance_csv($model, $month, $keyword, $dep);
    }
    json_response(true,'Bảng công',$model->grid($month,$page,$keyword,$dep));
}
$b = read_json_body();
$id = positive_integer($b['employee_id'] ?? null,'employee_id');
$reason = is_string($b['reason'] ?? null) ? trim($b['reason']) : '';
if ($reason === '' || mb_strlen($reason)>255) throw new ApiException(422,'Hãy nhập lý do sửa công (tối đa 255 ký tự).');
foreach (['date','check_in','check_out'] as $key) {
    if (!is_string($b[$key] ?? null)) throw new ApiException(422,'Ngày giờ không hợp lệ.');
}
try {
    work_date($b['date']);
    $in = work_seconds($b['check_in']);
    if ($b['check_out'] !== '' && work_seconds($b['check_out']) <= $in) throw new ApiException(422,'Giờ ra phải sau giờ vào.');
    $model->edit($auth['id'],$id,$b['date'],$b['check_in'],$b['check_out'] ?: null,$reason);
} catch (InvalidArgumentException $e) {
    throw new ApiException(422,$e->getMessage());
}
json_response(true,'Đã cập nhật công.');
