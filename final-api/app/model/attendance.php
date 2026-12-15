<?php
declare(strict_types=1);

// T2: chỉ đọc công đã lưu, mọi truy vấn đều giới hạn công ty từ phiên HR.
class AttendanceModel
{
    public function __construct(private PDO $db) {}

    public function search(int $companyId, string $month, array $pagination): array
    {
        $first = $month . '-01';
        $last = (new DateTimeImmutable($first))->format('Y-m-t');
        $where = ' FROM attendances a
            INNER JOIN employees e ON e.id = a.employee_id AND e.company_id = a.company_id
            WHERE a.company_id = :company_id AND a.work_date BETWEEN :first_day AND :last_day';
        $params = ['company_id'=>$companyId, 'first_day'=>$first, 'last_day'=>$last];
        $count = $this->db->prepare('SELECT COUNT(*)' . $where);
        $count->execute($params);
        $total = (int)$count->fetchColumn();
        $statement = $this->db->prepare('SELECT a.id, a.employee_id, e.code AS employee_code,
            e.name AS employee_name, a.work_date, a.check_in, a.check_out,
            a.late_minutes, a.early_minutes, a.work_minutes' . $where . '
            ORDER BY a.work_date DESC, e.code ASC, a.id ASC LIMIT :limit OFFSET :offset');
        foreach ($params as $key=>$value) { $statement->bindValue(':'.$key, $value); }
        $statement->bindValue(':limit', $pagination['per_page'], PDO::PARAM_INT);
        $statement->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $statement->execute();
        $items = $statement->fetchAll();
        foreach ($items as &$row) {
            foreach (['id','employee_id','late_minutes','early_minutes','work_minutes'] as $field) {
                $row[$field] = (int)$row[$field];
            }
        }
        unset($row);
        return ['items'=>$items, 'pagination'=>[
            'page'=>$pagination['page'], 'per_page'=>$pagination['per_page'],
            'total'=>$total, 'total_pages'=>max(1, (int)ceil($total/$pagination['per_page'])),
        ]];
    }
}
