<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/define.php';

// Model chỉ truy vấn DB: không đọc $_GET/$_POST, không xuất JSON.
// Mọi câu truy vấn đều có company_id do controller lấy từ session HR.
// Chỉ chọn cột an toàn: không có password, password_token, token_expired, last_login, email, phone.
class EmployeeModel
{
    public function __construct(private PDO $db) {}

    /** Danh sách nhân viên của một công ty, ID giảm dần, kèm phòng ban và kỹ năng. */
    public function search(int $companyId, string $keyword, array $pagination): array
    {
        // Escape ký tự đại diện của LIKE để % và _ trong từ khóa là ký tự thường.
        // Cột code dùng _bin nên ép collation để gõ "nv0001" vẫn ra NV0001.
        $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $keyword) . '%';
        $where = ' WHERE e.company_id = :cid AND ('
            . "e.code COLLATE utf8mb4_unicode_ci LIKE :code ESCAPE '!'"
            . " OR e.name LIKE :name ESCAPE '!'"
            . " OR e.email LIKE :email ESCAPE '!'"
            . " OR e.phone LIKE :phone ESCAPE '!')";
        $params = ['code' => $pattern, 'name' => $pattern, 'email' => $pattern, 'phone' => $pattern];

        $count = $this->db->prepare('SELECT COUNT(*) FROM employees e' . $where);
        $count->bindValue(':cid', $companyId, PDO::PARAM_INT);
        foreach ($params as $name => $value) {
            $count->bindValue(':' . $name, $value, PDO::PARAM_STR);
        }
        $count->execute();
        $total = (int) $count->fetchColumn();

        $statement = $this->db->prepare(
            'SELECT e.id, e.code, e.name, e.department_id, d.name AS department_name,
                    e.job_title, e.level, e.contract_type, e.join_date, e.status
             FROM employees e
             INNER JOIN departments d ON d.company_id = e.company_id AND d.id = e.department_id'
            . $where . ' ORDER BY e.id DESC LIMIT :limit OFFSET :offset'
        );
        $statement->bindValue(':cid', $companyId, PDO::PARAM_INT);
        foreach ($params as $name => $value) {
            $statement->bindValue(':' . $name, $value, PDO::PARAM_STR);
        }
        $statement->bindValue(':limit', $pagination['per_page'], PDO::PARAM_INT);
        $statement->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $statement->execute();
        $rows = $statement->fetchAll();

        $skills = $this->skillsOf(array_map(static fn(array $row): int => (int) $row['id'], $rows));

        return [
            'items' => array_map(fn(array $row): array => $this->normalize($row, $skills), $rows),
            'pagination' => [
                'page' => $pagination['page'],
                'per_page' => $pagination['per_page'],
                'total' => $total,
                'total_pages' => max(1, (int) ceil($total / $pagination['per_page'])),
            ],
        ];
    }

    /**
     * Kỹ năng của các nhân viên trong trang (một truy vấn, không N+1). employee_skills không có
     * company_id, nên chỉ dùng ID đã được lọc theo công ty ở truy vấn danh sách.
     * @param int[] $employeeIds
     * @return array<int, string[]> employee_id => danh sách tên kỹ năng theo sort_order
     */
    private function skillsOf(array $employeeIds): array
    {
        if ($employeeIds === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($employeeIds), '?'));
        $statement = $this->db->prepare(
            "SELECT es.employee_id, s.name
             FROM employee_skills es
             INNER JOIN skills s ON s.code = es.skill_code
             WHERE es.employee_id IN ($marks)
             ORDER BY es.employee_id, s.sort_order, s.code"
        );
        $statement->execute($employeeIds);
        $byEmployee = [];
        foreach ($statement->fetchAll() as $row) {
            $byEmployee[(int) $row['employee_id']][] = $row['name'];
        }
        return $byEmployee;
    }

    private function normalize(array $row, array $skills): array
    {
        $id = (int) $row['id'];
        $jobTitle = (int) $row['job_title'];
        $level = (int) $row['level'];
        $contract = (int) $row['contract_type'];
        $status = (int) $row['status'];
        return [
            'id' => $id,
            'code' => $row['code'],
            'name' => $row['name'],
            'department_id' => (int) $row['department_id'],
            'department_name' => $row['department_name'],
            'job_title' => $jobTitle,
            'job_title_label' => catalog_label(JOB_TITLES, $jobTitle),
            'level' => $level,
            'level_label' => catalog_label(LEVELS, $level),
            'contract_type' => $contract,
            'contract_label' => catalog_label(CONTRACT_TYPES, $contract),
            'skills' => $skills[$id] ?? [],
            'join_date' => $row['join_date'],
            'status' => $status,
            'status_label' => catalog_label(EMPLOYEE_STATUSES, $status),
        ];
    }
}
