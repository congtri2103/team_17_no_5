<?php
declare(strict_types=1);

// Model chỉ truy vấn DB: không đọc $_GET/$_POST, không xuất JSON.
// Mọi câu truy vấn đều có company_id do controller lấy từ session HR.
class DepartmentModel
{
    public function __construct(private PDO $db) {}

    /**
     * Danh sách phòng ban của một công ty, ID giảm dần.
     * Số nhân viên chỉ đếm người đang làm (status = 1); trưởng phòng join theo cả company_id.
     */
    public function search(int $companyId, string $keyword, array $pagination): array
    {
        // Cột code dùng _bin (phân biệt hoa thường) nên ép collation khi tìm kiếm để gõ "dev" vẫn ra DEV.
        // Escape ký tự đại diện của LIKE để % và _ trong từ khóa là ký tự thường.
        $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $keyword) . '%';
        $where = " WHERE d.company_id = :cid AND (d.code COLLATE utf8mb4_unicode_ci LIKE :code ESCAPE '!' OR d.name LIKE :name ESCAPE '!')";
        $params = ['cid' => $companyId, 'code' => $pattern, 'name' => $pattern];

        $count = $this->db->prepare('SELECT COUNT(*) FROM departments d' . $where);
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $statement = $this->db->prepare(
            'SELECT d.id, d.code, d.name, d.description, d.manager_id, m.name AS manager_name,
                    (SELECT COUNT(*) FROM employees e
                      WHERE e.company_id = d.company_id AND e.department_id = d.id AND e.status = 1
                    ) AS employee_count
             FROM departments d
             LEFT JOIN employees m ON m.company_id = d.company_id AND m.id = d.manager_id'
            . $where . ' ORDER BY d.id DESC LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $name => $value) {
            $statement->bindValue(':' . $name, $value, $name === 'cid' ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->bindValue(':limit', $pagination['per_page'], PDO::PARAM_INT);
        $statement->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
        $statement->execute();

        return [
            'items' => array_map([$this, 'normalize'], $statement->fetchAll()),
            'pagination' => [
                'page' => $pagination['page'],
                'per_page' => $pagination['per_page'],
                'total' => $total,
                'total_pages' => max(1, (int) ceil($total / $pagination['per_page'])),
            ],
        ];
    }

    public function find(int $companyId, int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT d.id, d.code, d.name, d.description, d.manager_id, m.name AS manager_name,
                    (SELECT COUNT(*) FROM employees e
                      WHERE e.company_id = d.company_id AND e.department_id = d.id AND e.status = 1
                    ) AS employee_count
             FROM departments d
             LEFT JOIN employees m ON m.company_id = d.company_id AND m.id = d.manager_id
             WHERE d.company_id = :cid AND d.id = :id'
        );
        $statement->execute(['cid' => $companyId, 'id' => $id]);
        $row = $statement->fetch();
        return $row === false ? null : $this->normalize($row);
    }

    /** Nhân viên đang làm của công ty, để chọn trưởng phòng (hiển thị "mã – tên"). */
    public function managers(int $companyId): array
    {
        $statement = $this->db->prepare(
            'SELECT id, code, name FROM employees
             WHERE company_id = :cid AND status = 1 ORDER BY code, id'
        );
        $statement->execute(['cid' => $companyId]);
        return array_map(
            static fn(array $row): array => ['id' => (int) $row['id'], 'code' => $row['code'], 'name' => $row['name']],
            $statement->fetchAll()
        );
    }

    public function isActiveEmployee(int $companyId, int $employeeId): bool
    {
        $statement = $this->db->prepare(
            'SELECT 1 FROM employees WHERE company_id = :cid AND id = :id AND status = 1'
        );
        $statement->execute(['cid' => $companyId, 'id' => $employeeId]);
        return $statement->fetchColumn() !== false;
    }

    /** Mã khác nhau theo chữ hoa/thường vì cột code dùng collation _bin; mã hợp lệ chỉ có chữ in hoa. */
    public function codeExists(int $companyId, string $code, ?int $exceptId = null): bool
    {
        $statement = $this->db->prepare(
            'SELECT 1 FROM departments WHERE company_id = :cid AND code = :code AND (:except IS NULL OR id <> :except2)'
        );
        $statement->execute(['cid' => $companyId, 'code' => $code, 'except' => $exceptId, 'except2' => $exceptId]);
        return $statement->fetchColumn() !== false;
    }

    /**
     * INSERT với company_id từ session. Lỗi trùng mã do hai request cùng lúc (MySQL 1062)
     * được chuyển thành null để controller trả lỗi theo trường.
     */
    public function create(int $companyId, array $data): ?array
    {
        $statement = $this->db->prepare(
            'INSERT INTO departments (company_id, code, name, manager_id, description)
             VALUES (:cid, :code, :name, :manager_id, :description)'
        );
        try {
            $statement->execute([
                'cid' => $companyId,
                'code' => $data['code'],
                'name' => $data['name'],
                'manager_id' => $data['manager_id'],
                'description' => $data['description'],
            ]);
        } catch (PDOException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                return null;
            }
            throw $exception;
        }
        return $this->find($companyId, (int) $this->db->lastInsertId());
    }

    /**
     * UPDATE luôn kèm company_id. Trả về bản ghi mới, null nếu ID không thuộc công ty (coi như không tồn tại),
     * false nếu trùng mã do tranh chấp (MySQL 1062).
     */
    public function update(int $companyId, int $id, array $data): array|null|false
    {
        $statement = $this->db->prepare(
            'UPDATE departments SET code = :code, name = :name, manager_id = :manager_id, description = :description
             WHERE id = :id AND company_id = :cid'
        );
        try {
            $statement->execute([
                'code' => $data['code'],
                'name' => $data['name'],
                'manager_id' => $data['manager_id'],
                'description' => $data['description'],
                'id' => $id,
                'cid' => $companyId,
            ]);
        } catch (PDOException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                return false;
            }
            throw $exception;
        }
        return $this->find($companyId, $id);
    }

    private function normalize(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['manager_id'] = $row['manager_id'] !== null ? (int) $row['manager_id'] : null;
        $row['employee_count'] = (int) $row['employee_count'];
        return $row;
    }
}
