<?php
declare(strict_types=1);
require_once __DIR__.'/../model/leave_review.php';

function leave_review(PDO $pdo, array $auth, string $method): never
{
    $model = new LeaveReview($pdo,$auth['company_id']);
    if ($method === 'GET') {
        $f = $_GET + ['from'=>'','to'=>'','type'=>'','department'=>'','status'=>'1','per_page'=>'10'];
        if (array_diff(array_keys($f),['from','to','q','type','department','status','page','per_page'])
            || array_filter($f, 'is_array') || !in_array($f['per_page'],['10','20'],true)
            || !preg_match('/^([1-4](,[1-4])*)?$/D',$f['status']) || !preg_match('/^[1-4]?$/D',$f['type'])) {
            throw new ApiException(422,'Bộ lọc không hợp lệ.');
        }
        try {
            foreach (['from','to'] as $key) if ($f[$key] !== '') work_date($f[$key]);
        } catch (InvalidArgumentException) {
            throw new ApiException(422,'Ngày không hợp lệ.');
        }
        if ($f['to'] && $f['from'] > $f['to']) throw new ApiException(422,'Từ ngày phải trước hoặc bằng Đến ngày.');
        if ($f['department'] !== '') positive_integer($f['department'],'department');
        $f['status'] = $f['status'] === '' ? [] : explode(',',$f['status']);
        $f['q'] = search_keyword($f);
        json_response(true,'Danh sách nghỉ phép',$model->listing($f,pagination_params($f)));
    }
    $b = read_json_body();
    if ($_GET || !in_array($b['action'] ?? null,['approve','reject'],true)) throw new ApiException(422,'Thao tác không hợp lệ.');
    $id = positive_integer($b['id'] ?? null,'id');
    $approve = $b['action'] === 'approve';
    $reason = !$approve && is_string($b['reject_reason'] ?? null) ? trim($b['reject_reason']) : null;
    if (!$approve && ($reason === null || $reason === '' || mb_strlen($reason)>255)) throw new ApiException(422,'Hãy nhập lý do từ chối (tối đa 255 ký tự).');
    $row = $model->decide($auth['id'],$id,$approve,$reason);
    $subject = $approve ? 'Đơn nghỉ đã được duyệt' : 'Đơn nghỉ bị từ chối';
    $sent = leave_notify($row,$subject,$subject.($approve ? '' : ' · '.$reason),'employee/attendance');
    json_response(true,$subject,['mail_sent'=>$sent]);
}
