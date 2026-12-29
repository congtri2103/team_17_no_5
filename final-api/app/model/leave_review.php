<?php
declare(strict_types=1);
require_once __DIR__.'/leave.php';

class LeaveReview extends LeaveModel
{
    public function listing(array $filters, array $page): array
    {
        $from = ' FROM leave_requests l JOIN employees e ON e.company_id=l.company_id AND e.id=l.employee_id
            LEFT JOIN departments d ON d.company_id=e.company_id AND d.id=e.department_id WHERE l.company_id=?';
        $params = [];
        foreach (['department'=>'e.department_id=?','type'=>'l.leave_type=?','from'=>'l.end_date>=?','to'=>'l.start_date<=?'] as $key=>$condition) {
            if ($filters[$key] !== '') {
                $from .= " AND $condition";
                $params[] = $filters[$key];
            }
        }
        if ($filters['q'] !== '') {
            $from .= ' AND (LOCATE(?,e.code)>0 OR LOCATE(?,e.name)>0)';
            array_push($params,$filters['q'],$filters['q']);
        }
        if ($filters['status']) {
            $from .= ' AND l.status IN ('.implode(',',array_fill(0,count($filters['status']),'?')).')';
            array_push($params,...$filters['status']);
        }
        $total = $this->query('SELECT COUNT(*)'.$from,$params)->fetchColumn();
        $sql = 'SELECT l.*,e.code,e.name,d.name department,
            CASE WHEN l.leave_type=1 THEN e.leave_days_per_year - (
                SELECT COALESCE(SUM(x.days),0) FROM leave_requests x WHERE x.company_id=l.company_id
                AND x.employee_id=l.employee_id AND x.status IN (1,2) AND x.leave_type=1
                AND YEAR(x.start_date)=YEAR(l.start_date) AND x.id<>l.id
            ) END AS balance'.$from.' ORDER BY l.created,l.id LIMIT '.$page['per_page'].' OFFSET '.$page['offset'];
        return ['rows'=>$this->query($sql,$params)->fetchAll(),'types'=>LEAVE_TYPES,'statuses'=>LEAVE_STATUSES,
            'sessions'=>LEAVE_SESSIONS,'page'=>$page['page'],'pages'=>max(1,ceil($total/$page['per_page'])),
            'departments'=>$this->query('SELECT id,name FROM departments WHERE company_id=? ORDER BY name')->fetchAll()];
    }

    public function decide(int $hr, int $id, bool $approve, ?string $reason): array
    {
        $employeeId = $this->query('SELECT employee_id FROM leave_requests WHERE company_id=? AND id=?',[$id])->fetchColumn();
        if (!$employeeId) throw new ApiException(404,'Không tìm thấy đơn.');
        return $this->transaction(function () use ($employeeId,$hr,$id,$approve,$reason) {
            $employee = $this->employee((int)$employeeId,true);
            $row = $this->query('SELECT * FROM leave_requests WHERE company_id=? AND id=? AND employee_id=? FOR UPDATE',
                [$id,$employeeId])->fetch();
            if (!$row || $row['status'] != 1) throw new ApiException(409,'Đơn không còn chờ duyệt.');
            if ($approve && $row['leave_type'] == 1 &&
                $this->balance($employee,substr($row['start_date'],0,4),$id) < $row['days']) {
                throw new ApiException(409,'Nhân viên không đủ ngày phép năm.');
            }
            $stmt = $this->db->prepare('UPDATE leave_requests SET status=?,approved_by=?,approved_at=?,reject_reason=?
                WHERE company_id=? AND id=? AND status=1');
            $stmt->execute([$approve ? 2 : 3,$hr,date('Y-m-d H:i:s'),$reason,$this->cid,$id]);
            if ($stmt->rowCount() !== 1) throw new ApiException(409,'Đơn đã được xử lý.');
            return $row + ['recipient'=>$employee];
        });
    }
}
