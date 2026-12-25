<?php
declare(strict_types=1);

// Model chỉ truy vấn DB: không đọc $_GET/$_POST, không xuất JSON.
// Luôn thao tác trên đúng một dòng companies có id = company_id lấy từ session HR (không nhận id từ client).
class CompanyConfigModel
{
    public function __construct(private PDO $db) {}

    /** Cấu hình hiện tại của công ty; null nếu công ty không tồn tại. */
    public function find(int $companyId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, code, name, work_start, work_end, break_start, break_end,
                    late_grace_minutes, work_days, annual_leave_days
               FROM companies WHERE id = :cid'
        );
        $statement->execute(['cid' => $companyId]);
        $row = $statement->fetch();
        return $row === false ? null : self::present($row);
    }

    /**
     * Cập nhật đúng các cột cấu hình của công ty (không đụng code). Không chạm employees/attendances:
     * phép năm của nhân viên hiện có và số phút công đã lưu giữ nguyên, thay đổi chỉ áp dụng từ lúc lưu.
     */
    public function update(int $companyId, array $values): ?array
    {
        $statement = $this->db->prepare(
            'UPDATE companies
                SET name = :name, work_start = :work_start, work_end = :work_end,
                    break_start = :break_start, break_end = :break_end,
                    late_grace_minutes = :late, work_days = :work_days, annual_leave_days = :leave
              WHERE id = :cid'
        );
        $statement->execute([
            'name' => $values['name'],
            'work_start' => $values['work_start'] . ':00',
            'work_end' => $values['work_end'] . ':00',
            'break_start' => $values['break_start'] === null ? null : $values['break_start'] . ':00',
            'break_end' => $values['break_end'] === null ? null : $values['break_end'] . ':00',
            'late' => $values['late_grace_minutes'],
            'work_days' => implode(',', $values['work_days']),
            'leave' => number_format($values['annual_leave_days'], 1, '.', ''),
            'cid' => $companyId,
        ]);
        return $this->find($companyId);
    }

    /** Chuẩn hóa một dòng DB sang dạng trả về cho client (giờ H:i, ngày làm việc là mảng số ISO). */
    private static function present(array $row): array
    {
        $time = static fn (?string $value): ?string => $value === null ? null : substr($value, 0, 5);
        return [
            'code' => $row['code'],
            'name' => $row['name'],
            'work_start' => $time($row['work_start']),
            'work_end' => $time($row['work_end']),
            'break_start' => $time($row['break_start']),
            'break_end' => $time($row['break_end']),
            'late_grace_minutes' => (int) $row['late_grace_minutes'],
            'work_days' => array_map('intval', explode(',', (string) $row['work_days'])),
            'annual_leave_days' => (float) $row['annual_leave_days'],
        ];
    }
}
