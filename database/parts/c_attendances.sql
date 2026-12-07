-- Phần C / Issue #3: cấu trúc công mẫu T2, theo bảng attendances trong đặc tả.
-- Chạy sau schema A/B. Yêu cầu employees và users có UNIQUE(company_id, id).
-- Giữ các cột theo đặc tả; chưa triển khai API check-in/out hoặc sửa công.
CREATE TABLE attendances (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    employee_id INT UNSIGNED NOT NULL,
    work_date DATE NOT NULL,
    check_in DATETIME NOT NULL,
    check_out DATETIME NULL,
    check_in_ip VARCHAR(45) NULL,
    check_out_ip VARCHAR(45) NULL,
    late_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    early_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    work_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    edited_by INT UNSIGNED NULL,
    edited_reason VARCHAR(255) NULL,
    updated DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_attendances_employee_day (employee_id, work_date),
    KEY idx_attendances_company_date (company_id, work_date),
    CONSTRAINT fk_attendances_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_attendances_employee FOREIGN KEY (company_id, employee_id)
        REFERENCES employees(company_id, id),
    CONSTRAINT fk_attendances_editor FOREIGN KEY (company_id, edited_by)
        REFERENCES users(company_id, id),
    CHECK (DATE(check_in) = work_date),
    CHECK (check_out IS NULL OR (check_out >= check_in AND DATE(check_out) = work_date)),
    CHECK (edited_by IS NULL OR (edited_reason IS NOT NULL AND CHAR_LENGTH(TRIM(edited_reason)) > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
