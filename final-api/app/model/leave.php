<?php
declare(strict_types=1);
require_once __DIR__.'/work_calendar.php';

class LeaveModel extends CompanyWork
{
    private static function canCancel(array $row, string $today): bool
    {
        return (int)$row['status'] === 1
            || ((int)$row['status'] === 2 && $row['start_date'] > $today);
    }

    public function cancel(int $employeeId, int $id, ?int $expectedStatus): array
    {
        return $this->transaction(function () use ($employeeId, $id, $expectedStatus) {
            // Use the same lock order as HR decisions and new leave requests.
            $this->employee($employeeId, true);
            $row = $this->query(
                'SELECT status, start_date, end_date, leave_type, half_day, days, reason
                 FROM leave_requests WHERE company_id=? AND employee_id=? AND id=? FOR UPDATE',
                [$employeeId, $id]
            )->fetch();
            if (!$row) throw new ApiException(404, 'Không tìm thấy đơn.');
            $status = (int)$row['status'];
            if ($expectedStatus !== null && $expectedStatus !== $status) {
                throw new ApiException(409, 'Trạng thái đơn đã thay đổi. Hãy kiểm tra lại trước khi hủy.');
            }
            if (!self::canCancel($row, date('Y-m-d'))) {
                throw new ApiException(409, 'Đơn này không còn đủ điều kiện hủy.');
            }
            // Balances and attendance are derived from the current status.
            $this->query(
                'UPDATE leave_requests SET status=4, approved_by=NULL, approved_at=NULL, reject_reason=NULL
                 WHERE company_id=? AND employee_id=? AND id=?',
                [$employeeId, $id]
            );
            if ($status === 2) {
                $row['recipient'] = $this->query('SELECT name,email FROM users WHERE company_id=? AND status=1')->fetch();
            }
            return $row;
        });
    }

    public function history(int $id, int $year): array
    {
        $employee = $this->employee($id);
        $current = (int)date('Y');
        $first = min($current, (int)substr($employee['join_date'], 0, 4));
        if ($year < $first || $year > $current) {
            throw new ApiException(422, 'Hãy chọn năm từ năm vào làm đến năm hiện tại.');
        }

        $rows = $this->query(
            'SELECT l.id, l.created, l.leave_type, l.start_date, l.end_date, l.half_day,
                    l.days, l.reason, l.status, l.reject_reason, l.approved_at, u.name AS reviewer
             FROM leave_requests l
             LEFT JOIN users u ON u.company_id=l.company_id AND u.id=l.approved_by
             WHERE l.company_id=? AND l.employee_id=? AND l.start_date BETWEEN ? AND ?
             ORDER BY l.created DESC, l.id DESC',
            [$id, "$year-01-01", "$year-12-31"]
        )->fetchAll();

        // Derive the cards from the same rows so a concurrent decision cannot split the two views.
        $annual = (float)$employee['leave_days_per_year'];
        $used = $pending = 0.0;
        $today = date('Y-m-d');
        foreach ($rows as $index => $row) {
            $rows[$index]['can_cancel'] = self::canCancel($row, $today);
            if ((int)$row['leave_type'] !== 1) continue;
            if ((int)$row['status'] === 2) $used += (float)$row['days'];
            if ((int)$row['status'] === 1) $pending += (float)$row['days'];
        }
        return [
            'year' => $year, 'years' => range($current, $first),
            'summary' => ['annual' => $annual, 'used' => $used, 'pending' => $pending,
                          'remaining' => $annual - $used - $pending],
            'rows' => $rows, 'types' => LEAVE_TYPES, 'statuses' => LEAVE_STATUSES,
            'sessions' => LEAVE_SESSIONS,
        ];
    }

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
