-- SQL tổng: B (tổ chức) -> A (tài khoản) -> C (công và nghỉ phép). Review vòng tham chiếu A/B trước khi import.
SET NAMES utf8mb4;

-- ===== b-schema =====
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

-- ===== a-schema =====
-- Phần A / Issue #2: cấu trúc bảng tài khoản theo đặc tả HRM.
-- Chạy sau schema B (companies, employees) và trước schema C (attendances).
-- Giữ kiểu INT UNSIGNED và UNIQUE(company_id, id) theo hợp đồng khóa ghép với C.

CREATE TABLE admins (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    login_id VARCHAR(20) NOT NULL,
    password VARCHAR(64) NOT NULL,
    actived_flag TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0: Chua kich hoat; 1: Da kich hoat',
    reset_password_token VARCHAR(100) NULL DEFAULT NULL,
    updated DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_admins_login_id (login_id),
    CONSTRAINT chk_admins_actived_flag CHECK (actived_flag IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(100) NOT NULL,
    password VARCHAR(255) NOT NULL COMMENT 'Luu bang password_hash()',
    name VARCHAR(50) NOT NULL,
    avatar VARCHAR(250) NULL DEFAULT NULL,
    status TINYINT(1) NOT NULL DEFAULT 0 COMMENT '0: Chua kich hoat; 1: Hoat dong; 2: Bi khoa',
    activation_token VARCHAR(64) NULL DEFAULT NULL,
    token_expired DATETIME NULL DEFAULT NULL,
    last_login DATETIME NULL DEFAULT NULL,
    reset_requested TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1: Dang yeu cau cap lai mat khau',
    reset_requested_at DATETIME NULL DEFAULT NULL,
    company_id INT UNSIGNED NOT NULL,
    updated DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email),
    UNIQUE KEY uq_users_company (company_id),
    UNIQUE KEY uq_users_company_id (company_id, id),
    CONSTRAINT fk_users_company FOREIGN KEY (company_id) REFERENCES companies(id),
    CONSTRAINT chk_users_status CHECK (status IN (0, 1, 2)),
    CONSTRAINT chk_users_reset_requested CHECK (reset_requested IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== c-schema =====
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

-- ===== leave-schema =====
CREATE TABLE leave_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    employee_id INT UNSIGNED NOT NULL,
    leave_type TINYINT NOT NULL CHECK (leave_type BETWEEN 1 AND 4),
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    half_day TINYINT NOT NULL DEFAULT 0 CHECK (half_day BETWEEN 0 AND 2),
    days DECIMAL(4,1) NOT NULL CHECK (days > 0),
    reason VARCHAR(500) NOT NULL CHECK (CHAR_LENGTH(TRIM(reason)) > 0),
    status TINYINT NOT NULL DEFAULT 1 CHECK (status BETWEEN 1 AND 4),
    approved_by INT UNSIGNED NULL,
    approved_at DATETIME NULL,
    reject_reason VARCHAR(255) NULL,
    updated DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_leave_calendar (company_id, employee_id, start_date, end_date),
    KEY ix_leave_queue (company_id, status, created),
    FOREIGN KEY (company_id) REFERENCES companies(id),
    FOREIGN KEY (company_id, employee_id) REFERENCES employees(company_id, id),
    FOREIGN KEY (company_id, approved_by) REFERENCES users(company_id, id),
    CHECK (start_date <= end_date AND YEAR(start_date) = YEAR(end_date)),
    CHECK ((half_day = 0 AND days = FLOOR(days)) OR (half_day <> 0 AND start_date = end_date AND days = 0.5)),
    CHECK ((status IN (2,3) AND approved_by IS NOT NULL AND approved_at IS NOT NULL)
        OR (status IN (1,4) AND approved_by IS NULL AND approved_at IS NULL)),
    CHECK (status <> 3 OR (reject_reason IS NOT NULL AND CHAR_LENGTH(TRIM(reject_reason)) > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
