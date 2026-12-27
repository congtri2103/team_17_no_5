<?php
declare(strict_types=1);
require_once __DIR__.'/work_calendar.php';

class LeaveModel extends CompanyWork
{
    public function options(int $id, string $year): array
    {
        return ['types'=>LEAVE_TYPES,'sessions'=>LEAVE_SESSIONS,'today'=>date('Y-m-d'),
            'work_days'=>array_map('intval',explode(',', $this->company()['work_days'])),
            'balance'=>$this->balance($this->employee($id),$year)];
    }

    public function submit(int $id, array $data, bool $save): array
    {
        return $this->transaction(function () use ($id, $data, $save) {
            // All submissions and decisions lock the employee before reading outstanding leave.
            $employee = $this->employee($id,true);
            $start = $data['start_date'];
            $end = $data['end_date'];
            $half = $data['half_day'];
            $days = leave_days($this->company(),$start,$end,$half);
            if (!$days) throw new ApiException(422,'Khoảng thời gian chọn không có ngày làm việc.');
            $overlap = $this->query('SELECT id FROM leave_requests WHERE company_id=? AND employee_id=?
                AND status IN (1,2) AND start_date<=? AND end_date>=?
                AND (half_day=0 OR ?=0 OR half_day=?)', [$id,$end,$start,$half,$half])->fetchColumn();
            if ($overlap) throw new ApiException(409,'Đã có đơn nghỉ khác trong khoảng thời gian này.');
            $balance = $this->balance($employee,substr($start,0,4));
            if ($data['leave_type'] === 1 && $days > $balance) {
                throw new ApiException(409,"Bạn chỉ còn $balance ngày phép năm.");
            }
            $data['days'] = $days;
            if (!$save) return $data;
            $this->query('INSERT INTO leave_requests(company_id,employee_id,leave_type,start_date,end_date,half_day,days,reason)
                VALUES(?,?,?,?,?,?,?,?)', [$id,$data['leave_type'],$start,$end,$half,$days,$data['reason']]);
            $data['id'] = (int)$this->db->lastInsertId();
            $data['recipient'] = $this->query('SELECT name,email FROM users WHERE company_id=? AND status=1')->fetch();
            return $data;
        });
    }
}
