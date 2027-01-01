<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/define.php';
require_once __DIR__ . '/../common/upload.php';

// Model chỉ truy vấn DB: không đọc $_GET/$_POST, không xuất JSON.
// Mọi câu truy vấn đều có company_id do controller lấy từ session HR.
// Chỉ chọn cột an toàn: không có password, password_token, token_expired, last_login, email, phone.
class EmployeeModel
{
    public function __construct(private PDO $db) {}

    /** Danh sách nhân viên của một công ty, ID giảm dần, kèm phòng ban và kỹ năng. */
    public function search(int $companyId, string $keyword, array $pagination, array $filters = []): array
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

        // Bộ lọc No8: bỏ trống thì không lọc. Mọi giá trị đi qua tham số ràng buộc, không nối chuỗi từ client.
        if (($filters['department_id'] ?? null) !== null) {
            $where .= ' AND e.department_id = :department_id';
            $params['department_id'] = (int) $filters['department_id'];
        }
        if (($filters['job_title'] ?? null) !== null) {
            $where .= ' AND e.job_title = :job_title';
            $params['job_title'] = (int) $filters['job_title'];
        }
        if (($filters['statuses'] ?? []) !== []) {
            $marks = [];
            foreach (array_values($filters['statuses']) as $i => $status) {
                $marks[] = ':status' . $i;
                $params['status' . $i] = (int) $status;
            }
            $where .= ' AND e.status IN (' . implode(',', $marks) . ')';
        }
        if (($filters['skills'] ?? []) !== []) {
            // Ít nhất một kỹ năng được chọn (EXISTS ... IN), cột skill_code là _bin nên so khớp đúng mã.
            $marks = [];
            foreach (array_values($filters['skills']) as $i => $code) {
                $marks[] = ':skill' . $i;
                $params['skill' . $i] = (string) $code;
            }
            $where .= ' AND EXISTS (SELECT 1 FROM employee_skills fs WHERE fs.employee_id = e.id AND fs.skill_code IN (' . implode(',', $marks) . '))';
        }

        $count = $this->db->prepare('SELECT COUNT(*) FROM employees e' . $where);
        $count->bindValue(':cid', $companyId, PDO::PARAM_INT);
        foreach ($params as $name => $value) {
            $count->bindValue(':' . $name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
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
            $statement->bindValue(':' . $name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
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

    /** Danh mục cho bộ lọc: phòng ban của công ty và kỹ năng (bảng dùng chung). */
    public function filterOptions(int $companyId): array
    {
        $departments = $this->db->prepare('SELECT id, code, name FROM departments WHERE company_id = :cid ORDER BY name, id');
        $departments->execute(['cid' => $companyId]);
        $skills = $this->db->query('SELECT code, name FROM skills ORDER BY sort_order, code');
        return [
            'departments' => array_map(
                static fn(array $row): array => ['id' => (int) $row['id'], 'code' => $row['code'], 'name' => $row['name']],
                $departments->fetchAll()
            ),
            'skills' => $skills->fetchAll(),
        ];
    }

    /** Mã kỹ năng có trong bảng skills (để từ chối mã lạ ở bộ lọc). */
    public function existingSkillCodes(array $codes): array
    {
        if ($codes === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($codes), '?'));
        $statement = $this->db->prepare("SELECT code FROM skills WHERE code IN ($marks)");
        $statement->execute(array_values($codes));
        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Xóa nhân viên của công ty trong một transaction. Trả về:
     *  - 'deleted'  đã xóa (trưởng phòng được gỡ liên kết trước);
     *  - 'missing'  ID không thuộc công ty (coi như không tồn tại);
     *  - 'blocked'  đã có chấm công hoặc đơn nghỉ phép.
     * Khóa dòng nhân viên (FOR UPDATE) nên chấm công/đơn nghỉ mới của chính người đó phải chờ;
     * khóa ngoại là chốt cuối nếu vẫn có dữ liệu chen vào.
     */
    public function delete(int $companyId, int $id): string
    {
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare('SELECT id,avatar FROM employees WHERE id = :id AND company_id = :cid FOR UPDATE');
            $lock->execute(['id' => $id, 'cid' => $companyId]);
            $employee = $lock->fetch();
            if (!$employee) {
                $this->db->rollBack();
                return 'missing';
            }
            $used = $this->db->prepare(
                'SELECT (SELECT COUNT(*) FROM attendances WHERE company_id = :c1 AND employee_id = :e1)
                      + (SELECT COUNT(*) FROM leave_requests WHERE company_id = :c2 AND employee_id = :e2)'
            );
            $used->execute(['c1' => $companyId, 'e1' => $id, 'c2' => $companyId, 'e2' => $id]);
            if ((int) $used->fetchColumn() > 0) {
                $this->db->rollBack();
                return 'blocked';
            }
            // Khóa ngoại departments(company_id, manager_id) -> employees: gỡ trưởng phòng trước khi xóa.
            $this->db->prepare('UPDATE departments SET manager_id = NULL WHERE company_id = :cid AND manager_id = :id')
                ->execute(['cid' => $companyId, 'id' => $id]);
            $this->db->prepare('DELETE FROM employee_skills WHERE employee_id = :id')->execute(['id' => $id]);
            $this->db->prepare('DELETE FROM employees WHERE id = :id AND company_id = :cid')
                ->execute(['id' => $id, 'cid' => $companyId]);
            $this->db->commit();
            upload_delete('employee_avatar', $employee['avatar']);
            return 'deleted';
        } catch (PDOException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            // 1451/1452: khóa ngoại chặn vì chấm công/nghỉ phép vừa được tạo.
            if (($exception->errorInfo[1] ?? null) === 1451) {
                return 'blocked';
            }
            throw $exception;
        }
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
