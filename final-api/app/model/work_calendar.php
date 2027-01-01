<?php
declare(strict_types=1);
require_once __DIR__.'/../common/work_time.php';
require_once __DIR__.'/../common/define.php';

class CompanyWork
{
    public function __construct(protected PDO $db, protected int $cid) {}

    protected function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$this->cid, ...$params]);
        return $stmt;
    }

    protected function transaction(callable $operation): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $operation();
            $this->db->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    protected function company(): array
    {
        return $this->query('SELECT work_start,work_end,break_start,break_end,work_days,late_grace_minutes
            FROM companies WHERE id=?')->fetch();
    }

    protected function employee(int $id, bool $lock = false): array
    {
        return $this->query('SELECT id,code,name,email,join_date,resign_date,leave_days_per_year
            FROM employees WHERE company_id=? AND id=?'.($lock ? ' FOR UPDATE' : ''), [$id])->fetch()
            ?: throw new ApiException(404, 'Không tìm thấy nhân viên.');
    }

    protected function balance(array $employee, string $year, int $exclude = 0): float
    {
        $used = $this->query('SELECT COALESCE(SUM(days),0) FROM leave_requests
            WHERE company_id=? AND employee_id=? AND leave_type=1 AND status IN (1,2)
            AND start_date BETWEEN ? AND ? AND id<>?',
            [$employee['id'], "$year-01-01", "$year-12-31", $exclude])->fetchColumn();
        return $employee['leave_days_per_year'] - $used;
    }
}

class WorkCalendar extends CompanyWork
{
    public function punch(int $id, string $action, bool $replace, string $ip): void
    {
        $this->transaction(function () use ($id, $action, $replace, $ip) {
            $this->employee($id, true);
            $now = new DateTimeImmutable();
            $day = $now->format('Y-m-d');
            $stamp = $now->format('Y-m-d H:i:s');
            $time = $now->format('H:i:s');
            $row = $this->query('SELECT check_in,check_out FROM attendances
                WHERE company_id=? AND employee_id=? AND work_date=? FOR UPDATE', [$id,$day])->fetch();
            $company = $this->company();
            if ($action === 'check_in') {
                if ($row) throw new ApiException(409, 'Bạn đã check-in hôm nay lúc '.substr($row['check_in'],11,5).'.');
                $this->query('INSERT INTO attendances(company_id,employee_id,work_date,check_in,check_in_ip,late_minutes)
                    VALUES(?,?,?,?,?,?)', [$id,$day,$stamp,$ip,work_minutes($company,$time,null)['late_minutes']]);
                return;
            }
            if (!$row) throw new ApiException(409, 'Bạn chưa check-in hôm nay.');
            if ($row['check_out'] && !$replace) throw new ApiException(409, 'Hãy xác nhận cập nhật giờ ra.');
            if ($row['check_in'] > $stamp) throw new ApiException(409, 'Chưa đến giờ vào đã ghi.');
            $m = work_minutes($company, substr($row['check_in'],11), $time);
            $stmt = $this->db->prepare('UPDATE attendances SET check_out=?,check_out_ip=?,early_minutes=?,work_minutes=?
                WHERE company_id=? AND employee_id=? AND work_date=?');
            $stmt->execute([$stamp,$ip,$m['early_minutes'],$m['work_minutes'],$this->cid,$id,$day]);
        });
    }

    public function mine(int $id, string $month): array
    {
        $employee = $this->employee($id);
        $company = $this->company();
        $now = new DateTimeImmutable();
        $rows = $this->calendar([$employee], $company, $month, $now);
        $current = $month === $now->format('Y-m') ? $rows : $this->calendar([$employee], $company, $now->format('Y-m'), $now);
        return $rows[0] + ['today'=>$current[0]['days'][(int)$now->format('j')-1],
            'server_time'=>$now->format(DATE_ATOM), 'month'=>$month, 'company'=>$company,
            'balance'=>$this->balance($employee, substr($month,0,4))];
    }

    protected function calendar(array $employees, array $company, string $month, DateTimeImmutable $now): array
    {
        if (!$employees) return [];
        $first = work_date($month.'-01');
        $last = $first->format('Y-m-t');
        $ids = array_column($employees, 'id');
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $attendance = $leave = [];
        foreach ($this->query("SELECT * FROM attendances WHERE company_id=? AND employee_id IN ($marks)
            AND work_date BETWEEN ? AND ?", [...$ids,$month.'-01',$last]) as $a) {
            $attendance[$a['employee_id']][$a['work_date']] = $a;
        }
        foreach ($this->query("SELECT employee_id,start_date,end_date,half_day,leave_type FROM leave_requests
            WHERE company_id=? AND employee_id IN ($marks) AND status=2 AND start_date<=? AND end_date>=?",
            [...$ids,$last,$month.'-01']) as $l) {
            $leave[$l['employee_id']][] = $l;
        }
        $rows = [];
        foreach ($employees as $e) {
            $id = $e['id'];
            $total = array_fill_keys(['worked','late','minutes','early','paid','unpaid','absent'], 0);
            $days = [];
            for ($day=$first; $day->format('Y-m-d') <= $last; $day=$day->modify('+1 day')) {
                $date = $day->format('Y-m-d');
                $active = $date >= $e['join_date'] && (!$e['resign_date'] || $date <= $e['resign_date']);
                $a = $attendance[$id][$date] ?? null;
                $work = is_work_day($company, $day);
                $symbol = '';
                $notes = [];
                $paid = $unpaid = 0;
                if ($active && $day <= $now) {
                    foreach ($leave[$id] ?? [] as $l) {
                        if (!$work || $date < $l['start_date'] || $date > $l['end_date']) continue;
                        $n = $l['half_day'] ? 0.5 : 1;
                        if ($l['leave_type'] == 3) $unpaid += $n;
                        else $paid += $n;
                        $notes[] = LEAVE_TYPES[$l['leave_type']].' · '.LEAVE_SESSIONS[$l['half_day']];
                    }
                    $total['paid'] += $paid;
                    $total['unpaid'] += $unpaid;
                    $free = $paid + $unpaid;
                    $today = $date === $now->format('Y-m-d');
                    if ($a) {
                        if ($a['check_out']) $total['worked'] += max(0, 1-$free);
                        if ($a['late_minutes']) $total['late']++;
                        $total['minutes'] += $a['late_minutes'];
                        if ($a['early_minutes']) $total['early']++;
                        if ($a['edited_reason']) $notes[] = 'HR đã sửa: '.$a['edited_reason'];
                        $flags = ($a['late_minutes'] ? 'M' : '').($a['early_minutes'] ? 'S' : '');
                        $symbol = !$a['check_out'] ? ($today ? '•' : 'T') : ($flags ?: '✓');
                    } elseif ($work && !$free && (!$today || $now->format('H:i:s') > $company['work_end'])) {
                        $symbol = 'V';
                        $total['absent']++;
                    }
                    if ($free) $symbol = $paid && $unpaid ? '½P/KL' : ($unpaid ? 'KL' : ($paid == 0.5 ? '½P' : 'P'));
                }
                $days[] = ['date'=>$date,'weekday'=>$day->format('N'),'working'=>$work,'active'=>$active,
                    'symbol'=>$symbol,'note'=>implode(' · ', $notes),'attendance'=>$a,'leave'=>$paid+$unpaid];
            }
            $rows[] = ['id'=>$id,'code'=>$e['code'],'name'=>$e['name'],'department_id'=>$e['department_id'] ?? null,'days'=>$days,'total'=>$total];
        }
        return $rows;
    }
}
