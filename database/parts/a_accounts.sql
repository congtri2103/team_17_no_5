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
