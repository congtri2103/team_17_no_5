-- Phần B / Issue #1: công ty, kỹ năng, phòng ban, nhân viên theo đặc tả No5.
-- Chạy đầu tiên trong SQL tổng (B -> A -> C). Không chứa dữ liệu mẫu.
-- ID và khóa ngoại là INT UNSIGNED. Mọi bảng nghiệp vụ có company_id (tenant).
-- Khóa ngoại ghép (company_id, ...) để DB tự chặn liên kết khác công ty.
-- Mã công ty / phòng ban / nhân viên dùng collation _bin: phân biệt hoa thường,
-- khớp quy ước "chữ thường" (công ty) và "chữ in hoa" (phòng ban, nhân viên).

CREATE TABLE companies (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    name VARCHAR(100) NOT NULL,
    work_start TIME NOT NULL DEFAULT '08:30:00',
    work_end TIME NOT NULL DEFAULT '17:30:00',
    break_start TIME NULL DEFAULT '12:00:00',
    break_end TIME NULL DEFAULT '13:00:00',
    late_grace_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 5,
    work_days VARCHAR(20) NOT NULL DEFAULT '1,2,3,4,5',
    annual_leave_days DECIMAL(3,1) NOT NULL DEFAULT 12.0,
    updated DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_companies_code (code),
    CONSTRAINT chk_companies_code CHECK (code REGEXP '^[a-z0-9-]{3,20}$'),
    CONSTRAINT chk_companies_work_hours CHECK (work_start < work_end),
    CONSTRAINT chk_companies_break CHECK (
        (break_start IS NULL AND break_end IS NULL)
        OR (break_start IS NOT NULL AND break_end IS NOT NULL
            AND work_start <= break_start AND break_start < break_end AND break_end <= work_end)
    ),
    CONSTRAINT chk_companies_work_days CHECK (work_days REGEXP '^[1-7](,[1-7])*$'),
    CONSTRAINT chk_companies_leave CHECK (annual_leave_days >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE skills (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    name VARCHAR(50) NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_skills_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE departments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    code VARCHAR(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    name VARCHAR(100) NOT NULL,
    manager_id INT UNSIGNED NULL,
    description VARCHAR(500) NULL,
    updated DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_departments_company_code (company_id, code),
    -- Đích của khóa ngoại ghép từ employees.
    UNIQUE KEY uq_departments_company_id (company_id, id),
    CONSTRAINT fk_departments_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT chk_departments_code CHECK (code REGEXP '^[A-Z0-9]{1,10}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE employees (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    department_id INT UNSIGNED NOT NULL,
    code VARCHAR(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    password VARCHAR(255) NULL,
    password_token VARCHAR(64) NULL,
    token_expired DATETIME NULL,
    phone VARCHAR(11) NULL,
    birthday DATE NULL,
    gender TINYINT UNSIGNED NOT NULL,
    avatar VARCHAR(250) NULL,
    job_title TINYINT UNSIGNED NOT NULL,
    level TINYINT UNSIGNED NOT NULL,
    contract_type TINYINT UNSIGNED NOT NULL,
    join_date DATE NOT NULL,
    leave_days_per_year DECIMAL(3,1) NOT NULL DEFAULT 12.0,
    status TINYINT UNSIGNED NOT NULL DEFAULT 1,
    resign_date DATE NULL,
    last_login DATETIME NULL,
    updated DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_employees_company_code (company_id, code),
    UNIQUE KEY uq_employees_company_email (company_id, email),
    -- C và các bảng công/nghỉ phép tham chiếu khóa ghép này.
    UNIQUE KEY uq_employees_company_id (company_id, id),
    KEY idx_employees_department (company_id, department_id),
    CONSTRAINT fk_employees_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT fk_employees_department FOREIGN KEY (company_id, department_id)
        REFERENCES departments(company_id, id),
    CONSTRAINT chk_employees_code CHECK (code REGEXP '^[A-Z0-9]{1,10}$'),
    CONSTRAINT chk_employees_gender CHECK (gender BETWEEN 1 AND 3),
    CONSTRAINT chk_employees_job_title CHECK (job_title BETWEEN 1 AND 9),
    CONSTRAINT chk_employees_level CHECK (level BETWEEN 1 AND 7),
    CONSTRAINT chk_employees_contract CHECK (contract_type BETWEEN 1 AND 4),
    CONSTRAINT chk_employees_status CHECK (status IN (1, 2)),
    CONSTRAINT chk_employees_leave CHECK (leave_days_per_year >= 0),
    CONSTRAINT chk_employees_resign CHECK (
        (status = 1 AND resign_date IS NULL) OR (status = 2 AND resign_date IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE employee_skills (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    employee_id INT UNSIGNED NOT NULL,
    skill_code VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    UNIQUE KEY uq_employee_skills (employee_id, skill_code),
    CONSTRAINT fk_employee_skills_employee FOREIGN KEY (employee_id)
        REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT fk_employee_skills_skill FOREIGN KEY (skill_code) REFERENCES skills(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Giải quyết vòng tham chiếu departments <-> employees ngay trong phần B.
-- Trưởng phòng phải là nhân viên cùng công ty. Khi xóa nhân viên là trưởng phòng,
-- PHP đặt manager_id = NULL trước (SET NULL trên khóa ghép sẽ xóa cả company_id).
ALTER TABLE departments
    ADD CONSTRAINT fk_departments_manager FOREIGN KEY (company_id, manager_id)
        REFERENCES employees(company_id, id);
