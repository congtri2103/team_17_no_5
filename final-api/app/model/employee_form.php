<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/define.php';

/** Lỗi trùng khóa duy nhất khi ghi: field là ô cần báo lỗi (code hoặc email). */
final class EmployeeConflict extends RuntimeException
{
    public function __construct(public readonly string $field)
    {
        parent::__construct('Duplicate ' . $field);
    }
}

// Model chỉ truy vấn DB: không đọc $_GET/$_POST, không xuất JSON. Mọi câu đều có company_id từ session HR.
class EmployeeFormModel
{
    public function __construct(private PDO $db) {}

    /** Công ty của HR (tên, mã, phép năm mặc định theo cấu hình No6). */
    public function company(int $companyId): ?array
    {
        $statement = $this->db->prepare('SELECT id, code, name, annual_leave_days FROM companies WHERE id = :cid');
        $statement->execute(['cid' => $companyId]);
        $row = $statement->fetch();
        return $row === false ? null : [
            'id' => (int) $row['id'], 'code' => $row['code'], 'name' => $row['name'],
            'annual_leave_days' => (float) $row['annual_leave_days'],
        ];
    }

    public function departments(int $companyId): array
    {
        $statement = $this->db->prepare('SELECT id, code, name FROM departments WHERE company_id = :cid ORDER BY name, id');
        $statement->execute(['cid' => $companyId]);
        return array_map(
            static fn(array $row): array => ['id' => (int) $row['id'], 'code' => $row['code'], 'name' => $row['name']],
            $statement->fetchAll()
        );
    }

    public function skills(): array
    {
        return $this->db->query('SELECT code, name FROM skills ORDER BY sort_order, code')->fetchAll();
    }

    public function departmentExists(int $companyId, int $departmentId): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM departments WHERE company_id = :cid AND id = :id');
        $statement->execute(['cid' => $companyId, 'id' => $departmentId]);
        return $statement->fetchColumn() !== false;
    }

    /** @param string[] $codes */
    public function skillsExist(array $codes): bool
    {
        if ($codes === []) {
            return true;
        }
        $marks = implode(',', array_fill(0, count($codes), '?'));
        $statement = $this->db->prepare("SELECT COUNT(*) FROM skills WHERE code IN ($marks)");
        $statement->execute(array_values($codes));
        return (int) $statement->fetchColumn() === count($codes);
    }

    public function codeTaken(int $companyId, string $code, ?int $exceptId): bool
    {
        $statement = $this->db->prepare(
            'SELECT 1 FROM employees WHERE company_id = :cid AND code = :code AND (:except IS NULL OR id <> :except2)'
        );
        $statement->execute(['cid' => $companyId, 'code' => $code, 'except' => $exceptId, 'except2' => $exceptId]);
        return $statement->fetchColumn() !== false;
    }

    public function emailTaken(int $companyId, string $email, ?int $exceptId): bool
    {
        $statement = $this->db->prepare(
            'SELECT 1 FROM employees WHERE company_id = :cid AND email = :email AND (:except IS NULL OR id <> :except2)'
        );
        $statement->execute(['cid' => $companyId, 'email' => $email, 'except' => $exceptId, 'except2' => $exceptId]);
        return $statement->fetchColumn() !== false;
    }

    /** Một nhân viên của công ty để điền form Sửa; không trả mật khẩu/token. */
    public function find(int $companyId, int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, code, name, email, phone, birthday, gender, avatar, department_id, job_title, level,
                    contract_type, join_date, leave_days_per_year, status, resign_date, (password IS NOT NULL) AS has_password
             FROM employees WHERE id = :id AND company_id = :cid'
        );
        $statement->execute(['id' => $id, 'cid' => $companyId]);
        $row = $statement->fetch();
        if ($row === false) {
            return null;
        }
        $skills = $this->db->prepare(
            'SELECT es.skill_code FROM employee_skills es INNER JOIN skills s ON s.code = es.skill_code
             WHERE es.employee_id = :id ORDER BY s.sort_order, s.code'
        );
        $skills->execute(['id' => $id]);
        return [
            'id' => (int) $row['id'],
            'code' => $row['code'],
            'name' => $row['name'],
            'email' => $row['email'],
            'phone' => $row['phone'],
            'birthday' => $row['birthday'],
            'gender' => (int) $row['gender'],
            'avatar' => $row['avatar'],
            'department_id' => (int) $row['department_id'],
            'job_title' => (int) $row['job_title'],
            'level' => (int) $row['level'],
            'contract_type' => (int) $row['contract_type'],
            'skills' => $skills->fetchAll(PDO::FETCH_COLUMN),
            'join_date' => $row['join_date'],
            'leave_days_per_year' => (float) $row['leave_days_per_year'],
            'status' => (int) $row['status'],
            'resign_date' => $row['resign_date'],
            'has_password' => (bool) $row['has_password'],
        ];
    }

    /**
     * INSERT employees + employee_skills trong một transaction (kể cả sinh mã tự động).
     * Mã tự sinh = NV + 4 chữ số của số lớn nhất hiện có + 1; số lớn nhất được đọc khi đã khóa các dòng của
     * công ty (FOR UPDATE) và UNIQUE (company_id, code) là chốt cuối: đụng nhau thì thử lại với số mới.
     * Mã/email do HR nhập bị trùng khi tranh chấp → EmployeeConflict để controller báo lỗi theo ô.
     */
    public function create(int $companyId, array $data, string $token, string $expires, string $avatar): array
    {
        for ($attempt = 1;; $attempt++) {
            $this->db->beginTransaction();
            try {
                $autoCode = $data['code'] === '';
                $code = $autoCode ? $this->nextCode($companyId) : $data['code'];
                $insert = $this->db->prepare(
                    'INSERT INTO employees (company_id, department_id, code, name, email, password, password_token, token_expired,
                                            phone, birthday, gender, avatar, job_title, level, contract_type, join_date,
                                            leave_days_per_year, status, resign_date)
                     VALUES (:cid, :department_id, :code, :name, :email, NULL, :token, :expires,
                             :phone, :birthday, :gender, :avatar, :job_title, :level, :contract_type, :join_date,
                             :leave, 1, NULL)'
                );
                $insert->execute([
                    'cid' => $companyId, 'department_id' => $data['department_id'], 'code' => $code,
                    'name' => $data['name'], 'email' => $data['email'], 'token' => $token, 'expires' => $expires,
                    'phone' => $data['phone'], 'birthday' => $data['birthday'], 'gender' => $data['gender'],
                    'avatar' => $avatar, 'job_title' => $data['job_title'], 'level' => $data['level'],
                    'contract_type' => $data['contract_type'], 'join_date' => $data['join_date'],
                    'leave' => $this->leaveText($data['leave_days_per_year']),
                ]);
                $id = (int) $this->db->lastInsertId();
                $this->replaceSkills($id, $data['skills']);
                $this->db->commit();
                return ['id' => $id, 'code' => $code];
            } catch (PDOException $exception) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                if (($exception->errorInfo[1] ?? null) !== 1062) {
                    throw $exception;
                }
                $field = str_contains((string) ($exception->errorInfo[2] ?? ''), 'email') ? 'email' : 'code';
                if ($field === 'code' && $autoCode && $attempt < 5) {
                    continue; // hai request cùng sinh một mã: lấy số mới
                }
                throw new EmployeeConflict($field);
            }
        }
    }

    private function nextCode(int $companyId): string
    {
        $statement = $this->db->prepare(
            "SELECT COALESCE(MAX(CAST(SUBSTRING(code, 3) AS UNSIGNED)), 0) FROM employees
             WHERE company_id = :cid AND code REGEXP '^NV[0-9]+$' FOR UPDATE"
        );
        $statement->execute(['cid' => $companyId]);
        return sprintf('NV%04d', (int) $statement->fetchColumn() + 1);
    }

    /**
     * UPDATE nhân viên của công ty + thay kỹ năng trong một transaction. $avatar null = giữ ảnh cũ.
     * Email hiện tại được đọc lại dưới khóa FOR UPDATE ngay trong transaction; nếu khác email sắp lưu
     * thì xóa token (link mời/đặt lại đã gửi tới địa chỉ cũ mất hiệu lực). Kết quả có khóa
     * invite_invalidated phản ánh đúng việc này, không dựa vào bản đọc trước đó của controller.
     * Trả null nếu ID không thuộc công ty.
     */
    public function update(int $companyId, int $id, array $data, ?string $avatar): ?array
    {
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare('SELECT email FROM employees WHERE id = :id AND company_id = :cid FOR UPDATE');
            $lock->execute(['id' => $id, 'cid' => $companyId]);
            $lockedEmail = $lock->fetchColumn();
            if ($lockedEmail === false) {
                $this->db->rollBack();
                return null;
            }
            $clearToken = strcasecmp((string) $data['email'], (string) $lockedEmail) !== 0;
            $sql = 'UPDATE employees SET code = :code, name = :name, email = :email, phone = :phone, birthday = :birthday,
                           gender = :gender, department_id = :department_id, job_title = :job_title, level = :level,
                           contract_type = :contract_type, join_date = :join_date, leave_days_per_year = :leave,
                           status = :status, resign_date = :resign_date'
                . ($avatar !== null ? ', avatar = :avatar' : '')
                . ($clearToken ? ', password_token = NULL, token_expired = NULL' : '')
                . ' WHERE id = :id AND company_id = :cid';
            $params = [
                'code' => $data['code'], 'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'],
                'birthday' => $data['birthday'], 'gender' => $data['gender'], 'department_id' => $data['department_id'],
                'job_title' => $data['job_title'], 'level' => $data['level'], 'contract_type' => $data['contract_type'],
                'join_date' => $data['join_date'], 'leave' => $this->leaveText($data['leave_days_per_year']),
                'status' => $data['status'], 'resign_date' => $data['resign_date'], 'id' => $id, 'cid' => $companyId,
            ];
            if ($avatar !== null) {
                $params['avatar'] = $avatar;
            }
            $this->db->prepare($sql)->execute($params);
            $this->replaceSkills($id, $data['skills']);
            $this->db->commit();
        } catch (PDOException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if (($exception->errorInfo[1] ?? null) === 1062) {
                throw new EmployeeConflict(str_contains((string) ($exception->errorInfo[2] ?? ''), 'email') ? 'email' : 'code');
            }
            throw $exception;
        }
        $saved = $this->find($companyId, $id);
        if ($saved !== null) {
            $saved['invite_invalidated'] = $clearToken;
        }
        return $saved;
    }

    /**
     * Token mời/đặt lại mới (token cũ mất hiệu lực). Chỉ cho nhân viên đang làm của công ty và chỉ khi
     * email vẫn đúng là $email (địa chỉ controller sẽ gửi mail tới): nếu email vừa bị đổi thì trả false.
     */
    public function rotateToken(int $companyId, int $id, string $email, string $token, string $expires): bool
    {
        $statement = $this->db->prepare(
            'UPDATE employees SET password_token = :token, token_expired = :expires
             WHERE id = :id AND company_id = :cid AND status = 1 AND email = :email'
        );
        $statement->execute(['token' => $token, 'expires' => $expires, 'id' => $id, 'cid' => $companyId, 'email' => $email]);
        return $statement->rowCount() === 1;
    }

    /** Thay toàn bộ kỹ năng (Sửa: xóa cũ rồi thêm lại). Gọi trong transaction. */
    private function replaceSkills(int $employeeId, array $codes): void
    {
        $this->db->prepare('DELETE FROM employee_skills WHERE employee_id = :id')->execute(['id' => $employeeId]);
        $insert = $this->db->prepare('INSERT INTO employee_skills (employee_id, skill_code) VALUES (:id, :code)');
        foreach ($codes as $code) {
            $insert->execute(['id' => $employeeId, 'code' => $code]);
        }
    }

    private function leaveText(float $days): string
    {
        return number_format($days, 1, '.', '');
    }
}
