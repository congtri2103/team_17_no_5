<?php
declare(strict_types=1);
require_once __DIR__.'/work_calendar.php';

class HrCalendar extends WorkCalendar
{
    public function grid(string $month, array $page, string $q, ?int $department): array
    {
        $first = $month.'-01';
        $where = ' FROM employees WHERE company_id=? AND join_date<=? AND (resign_date IS NULL OR resign_date>=?)';
        $params = [work_date($first)->format('Y-m-t'),$first];
        if ($department) {
            $where .= ' AND department_id=?';
            $params[] = $department;
        }
        if ($q !== '') {
            $where .= ' AND (LOCATE(?,code)>0 OR LOCATE(?,name)>0)';
            array_push($params,$q,$q);
        }
        $count = $this->query('SELECT COUNT(*)'.$where,$params)->fetchColumn();
        $employees = $this->query('SELECT id,code,name,department_id,join_date,resign_date'.$where.
            ' ORDER BY department_id,code LIMIT 20 OFFSET '.$page['offset'],$params)->fetchAll();
        $now = new DateTimeImmutable();
        return ['month'=>$month,'today'=>$now->format('Y-m-d'),'page'=>$page['page'],'pages'=>max(1,ceil($count/20)),
            'departments'=>$this->query('SELECT id,name FROM departments WHERE company_id=? ORDER BY name')->fetchAll(),
            'rows'=>$this->calendar($employees,$this->company(),$month,$now)];
    }

    public function edit(int $hr, int $id, string $date, string $in, ?string $out, string $reason): void
    {
        $this->transaction(function () use ($hr,$id,$date,$in,$out,$reason) {
            $e = $this->employee($id,true);
            if ($date > date('Y-m-d') || $date < $e['join_date'] || ($e['resign_date'] && $date > $e['resign_date'])) {
                throw new ApiException(422,'Không thể sửa công ngày này.');
            }
            $m = work_minutes($this->company(),$in,$out);
            $values = ["$date $in",$out ? "$date $out" : null,$m['late_minutes'],$m['early_minutes'],$m['work_minutes'],$hr,$reason];
            $row = $this->query('SELECT id FROM attendances WHERE company_id=? AND employee_id=? AND work_date=? FOR UPDATE',[$id,$date])->fetchColumn();
            if ($row) {
                $this->db->prepare('UPDATE attendances SET check_in=?,check_out=?,late_minutes=?,early_minutes=?,
                    work_minutes=?,edited_by=?,edited_reason=? WHERE company_id=? AND id=?')->execute([...$values,$this->cid,$row]);
            } else {
                $this->query('INSERT INTO attendances(company_id,employee_id,work_date,check_in,check_out,
                    late_minutes,early_minutes,work_minutes,edited_by,edited_reason) VALUES(?,?,?,?,?,?,?,?,?,?)',[$id,$date,...$values]);
            }
        });
    }
}
