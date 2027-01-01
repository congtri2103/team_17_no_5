<?php
declare(strict_types=1);
require_once __DIR__.'/../common/auth.php';
require_once __DIR__.'/../common/mail.php';
require_once __DIR__.'/common.php';
require_once __DIR__.'/../model/leave.php';

function leave_input(array $body): array
{
    if (array_diff(array_keys($body), ['action','leave_type','half_day','start_date','end_date','reason'])) {
        throw new ApiException(422,'Tham số không hợp lệ.');
    }
    $errors = [];
    foreach (['start_date'=>'từ ngày','end_date'=>'đến ngày'] as $key=>$label) {
        try {
            work_date(is_string($body[$key] ?? null) ? $body[$key] : '');
        } catch (InvalidArgumentException) {
            $errors[$key] = "Hãy chọn $label.";
        }
    }
    if (!$errors) {
        $start = $body['start_date'];
        $end = $body['end_date'];
        if ($start < date('Y-m-d',strtotime('-7 days'))) $errors['start_date'] = 'Chỉ được xin nghỉ bù tối đa 7 ngày trước hôm nay.';
        if ($end < $start) $errors['end_date'] = 'Đến ngày phải sau hoặc bằng Từ ngày.';
        elseif (substr($start,0,4) !== substr($end,0,4)) $errors['end_date'] = 'Đơn nghỉ không được kéo sang năm sau, hãy tách 2 đơn.';
        if (!empty($body['half_day']) && $start !== $end) $errors['half_day'] = 'Nghỉ nửa ngày chỉ áp dụng cho đơn 1 ngày.';
    }
    if (!in_array($body['leave_type'] ?? null,array_keys(LEAVE_TYPES),true)) $errors['leave_type'] = 'Hãy chọn loại nghỉ.';
    if (!in_array($body['half_day'] ?? null,array_keys(LEAVE_SESSIONS),true)) $errors['half_day'] = 'Hãy chọn buổi nghỉ.';
    $reason = is_string($body['reason'] ?? null) ? trim($body['reason']) : '';
    if ($reason === '' || mb_strlen($reason)>500) $errors['reason'] = 'Hãy nhập lý do từ 1 đến 500 ký tự.';
    if ($errors) throw new ApiException(422,reset($errors),$errors);
    unset($body['action']);
    $body['reason'] = $reason;
    return $body;
}

// Send only after commit. A delivery failure must never prompt a second submission.
function leave_notify(array $data, string $subject, string $detail, string $route): bool
{
    try {
        $to = $data['recipient'];
        if (!$to) return false;
        $summary = implode(' · ', [LEAVE_TYPES[$data['leave_type']],$data['start_date'].' – '.$data['end_date'],
            LEAVE_SESSIONS[$data['half_day']],$data['days'].' ngày',$data['reason'],$detail]);
        $html = '<p>'.htmlspecialchars($summary).'</p><a href="'.htmlspecialchars(hrm_frontend_url($route)).'">Mở HRM</a>';
        return hrm_send_mail($to['email'],$to['name'],$subject,$html)['ok'];
    } catch (Throwable) {
        return false;
    }
}

api_init();
$method = require_method(['GET','POST']);
$pdo = db();
if ($method === 'GET' && ($_GET['view'] ?? null) === 'history') {
    $auth = require_employee(true, $pdo);
    $year = $_GET['year'] ?? date('Y');
    if (array_diff(array_keys($_GET), ['view', 'year']) || !is_string($year)
        || !preg_match('/^[1-9]\d{3}$/D', $year)) {
        throw new ApiException(422, 'Tham số lịch sử nghỉ phép không hợp lệ.');
    }
    $model = new LeaveModel($pdo, $auth['company_id']);
    json_response(true, 'Đơn của tôi', $model->history($auth['employee_id'], (int)$year));
}
$auth = require_company_member(true,$pdo);
if ($auth['role'] === 'hr') {
    require_once __DIR__.'/leave_review.php';
    leave_review($pdo,$auth,$method);
}
$model = new LeaveModel($pdo,$auth['company_id']);
$id = $auth['employee_id'];
if ($method === 'GET') {
    $year = $_GET['year'] ?? date('Y');
    if (array_diff(array_keys($_GET),['year']) || !is_string($year) || !preg_match('/^[1-9]\d{3}$/D',$year)) {
        throw new ApiException(422,'Năm không hợp lệ.');
    }
    json_response(true,'Thông tin nghỉ phép',$model->options($id,$year));
}
$body = read_json_body();
if (($body['action'] ?? null) === 'cancel') {
    $expected = $body['expected_status'] ?? null;
    if ($_GET || array_diff(array_keys($body), ['action', 'id', 'expected_status'])
        || ($expected !== null && !in_array($expected, [1, 2], true))) {
        throw new ApiException(422, 'Tham số hủy đơn không hợp lệ.');
    }
    $requestId = positive_integer($body['id'] ?? null, 'id');
    $row = $model->cancel($id, $requestId, $expected);
    $sent = null;
    if ((int)$row['status'] === 2) {
        $sent = leave_notify($row, 'Nhân viên đã hủy đơn nghỉ đã duyệt',
            $auth['code'].' – '.$auth['name'].' đã hủy đơn #'.$requestId, 'hr/leave');
    }
    json_response(true, 'Đã hủy đơn nghỉ.', ['id'=>$requestId, 'status'=>4, 'mail_sent'=>$sent]);
}
if (in_array($body['action'] ?? null,['approve','reject'],true)) throw new ApiException(403,'Chỉ HR được xử lý đơn.');
if ($_GET || !in_array($body['action'] ?? null,['confirm','create'],true)) throw new ApiException(422,'Thao tác không hợp lệ.');
$save = $body['action'] === 'create';
$data = $model->submit($id,leave_input($body),$save);
if (!$save) json_response(true,'Xác nhận đơn',$data);
$sent = leave_notify($data,'Đơn nghỉ mới',$auth['code'].' – '.$auth['name'],'hr/leave');
json_response(true,'Bạn đã đăng ký thành công đơn nghỉ.',['id'=>$data['id'],'mail_sent'=>$sent]);
