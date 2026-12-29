-- Chỉ import trên database phát triển trống sau schema.sql.
SET NAMES utf8mb4;
SET time_zone = '+07:00';
START TRANSACTION;

-- ===== b-seed =====
-- Phần B / Issue #1: dữ liệu mẫu tổ chức (giả lập). Không DDL, không transaction.
-- Import sau schema.sql, trên DB phát triển trống. ID cố định để A/C liên kết:
--   companies 1 (techviet), 2 (novasoft); departments 11-14, 21-24;
--   employees 101-118 (công ty 1), 201-218 (công ty 2).
-- Mật khẩu demo của mọi nhân viên đã đặt mật khẩu: Demo@12345 (chỉ để dev, đổi khi triển khai).
-- NV0017 và NV0018 mỗi công ty: chưa đặt mật khẩu / đã nghỉ việc (để thử các nhánh khác nhau).

INSERT INTO skills (code, name, sort_order) VALUES
    ('PHP', 'PHP', 1),
    ('JAVA', 'Java', 2),
    ('JS', 'JavaScript', 3),
    ('PY', 'Python', 4),
    ('NET', '.NET', 5),
    ('FE', 'React / Vue', 6),
    ('MOBILE', 'Mobile', 7),
    ('SQL', 'SQL', 8),
    ('AWS', 'AWS', 9),
    ('JP', 'Tiếng Nhật', 10),
    ('EN', 'Tiếng Anh', 11);

INSERT INTO companies (id, code, name, work_start, work_end, break_start, break_end, late_grace_minutes, work_days, annual_leave_days) VALUES
    (1, 'techviet', 'Công ty TNHH Công nghệ TechViet', '08:30:00', '17:30:00', '12:00:00', '13:00:00', 5, '1,2,3,4,5', 12.0),
    (2, 'novasoft', 'Công ty Cổ phần NovaSoft', '09:00:00', '18:00:00', NULL, NULL, 10, '1,2,3,4,5,6', 14.0);

INSERT INTO departments (id, company_id, code, name, description) VALUES
    (11, 1, 'DEV', 'Phòng Phát triển', 'Dữ liệu mẫu: Phòng Phát triển'),
    (12, 1, 'QA', 'Phòng Kiểm thử', 'Dữ liệu mẫu: Phòng Kiểm thử'),
    (13, 1, 'BA', 'Phòng Phân tích nghiệp vụ', 'Dữ liệu mẫu: Phòng Phân tích nghiệp vụ'),
    (14, 1, 'PMO', 'Phòng Quản lý dự án', 'Dữ liệu mẫu: Phòng Quản lý dự án'),
    (21, 2, 'DEV', 'Phòng Phát triển', 'Dữ liệu mẫu: Phòng Phát triển'),
    (22, 2, 'QA', 'Phòng Kiểm thử', 'Dữ liệu mẫu: Phòng Kiểm thử'),
    (23, 2, 'DSG', 'Phòng Thiết kế', 'Dữ liệu mẫu: Phòng Thiết kế'),
    (24, 2, 'OPS', 'Phòng Vận hành', 'Dữ liệu mẫu: Phòng Vận hành');

INSERT INTO employees (id, company_id, department_id, code, name, email, password, password_token, token_expired, phone, birthday, gender, job_title, level, contract_type, join_date, leave_days_per_year, status, resign_date) VALUES
    (101, 1, 11, 'NV0001', 'Phạm Thị Minh', 'minh.pham@example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0901000137', '1988-02-08', 2, 1, 6, 2, '2021-03-01', 12.0, 1, NULL),
    (102, 1, 11, 'NV0002', 'Hoàng Thị Hải', 'nv0002@techviet.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0901000274', '1991-03-15', 2, 1, 4, 2, '2022-02-14', 12.0, 1, NULL),
    (103, 1, 11, 'NV0003', 'Vũ Thị Cường', 'nv0003@techviet.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0901000411', '1994-04-22', 2, 1, 3, 2, '2022-09-05', 12.0, 1, NULL),
    (104, 1, 11, 'NV0004', 'Nguyễn Văn An', 'nv0004@techviet.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0901000548', '1997-05-02', 1, 1, 5, 2, '2021-07-12', 12.0, 1, NULL),
    (105, 1, 11, 'NV0005', 'Trần Văn Hoa', 'nv0005@techviet.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0901000685', '1985-06-09', 1, 6, 4, 2, '2022-05-23', 12.0, 1, NULL),
    (106, 1, 11, 'NV0006', 'Lê Văn Dung', 'nv0006@techviet.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0901000822', '1988-07-16', 1, 1, 2, 1, '2025-09-15', 12.0, 1, NULL),
    (107, 1, 12, 'NV0007', 'Đặng Minh Lan', 'nv0007@techviet.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0901000959', '1991-08-23', 2, 2, 6, 2, '2021-04-19', 12.0, 1, NULL),
    (108, 1, 12, 'NV0008', 'Bùi Quang Huy', 'nv0008@techviet.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0901001096', '1994-09-03', 1, 2, 4, 2, '2022-11-07', 12.0, 1, NULL),
    (109, 1, 12, 'NV0009', 'Đỗ Thu Trang', 'nv0009@techviet.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0901001233', '1997-10-10', 2, 2, 3, 2, '2023-03-20', 12.0, 1, NULL),
    (110, 1, 13, 'NV0010', 'Ngô Thu Khoa', 'nv0010@techviet.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0901001370', '1985-11-17', 2, 3, 6, 2, '2020-08-03', 12.0, 1, NULL),
    (111, 1, 13, 'NV0011', 'Phan Đức Long', 'nv0011@techviet.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0901001507', '1988-12-24', 1, 3, 4, 2, '2022-01-10', 12.0, 1, NULL),
    (112, 1, 13, 'NV0012', 'Lý Thanh Mai', 'nv0012@techviet.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0901001644', '1991-01-04', 2, 3, 3, 3, '2024-06-17', 12.0, 1, NULL),
    (113, 1, 14, 'NV0013', 'Lê Đức Hoa', 'nv0013@techviet.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0901001781', '1994-02-11', 1, 4, 7, 2, '2019-10-01', 12.0, 1, NULL),
    (114, 1, 14, 'NV0014', 'Vương Gia Bảo', 'nv0014@techviet.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0901001918', '1997-03-18', 1, 4, 5, 2, '2021-12-06', 12.0, 1, NULL),
    (115, 1, 14, 'NV0015', 'Hồ Ngọc Anh', 'nv0015@techviet.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0901002055', '1985-04-25', 2, 7, 4, 2, '2023-08-28', 12.0, 1, NULL),
    (116, 1, 11, 'NV0016', 'Mai Quốc Việt', 'nv0016@techviet.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0901002192', '1988-05-05', 1, 1, 1, 1, '2025-10-06', 12.0, 1, NULL),
    (117, 1, 12, 'NV0017', 'Cao Thị Lệ', 'nv0017@techviet.example.com', NULL, '9cb61a093007d3c44a907576db632945bfe15f02e10aff30e02bca9bfee5c4e0', DATE_ADD(NOW(), INTERVAL 72 HOUR), '0901002329', '1991-06-12', 2, 2, 2, 1, '2025-11-03', 12.0, 1, NULL),
    (118, 1, 13, 'NV0018', 'Đinh Hữu Phước', 'nv0018@techviet.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0901002466', '1994-07-19', 1, 3, 3, 2, '2022-04-11', 12.0, 2, '2026-06-30'),
    (201, 2, 21, 'NV0001', 'Trương Hải Đăng', 'nv0001@novasoft.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0902000137', '1988-02-08', 1, 1, 6, 2, '2020-11-02', 14.0, 1, NULL),
    (202, 2, 21, 'NV0002', 'Lương Bích Ngọc', 'nv0002@novasoft.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0902000274', '1991-03-15', 2, 1, 4, 2, '2022-03-07', 14.0, 1, NULL),
    (203, 2, 21, 'NV0003', 'Nguyễn Tiến Dũng', 'nv0003@novasoft.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0902000411', '1994-04-22', 1, 1, 5, 2, '2021-05-24', 14.0, 1, NULL),
    (204, 2, 21, 'NV0004', 'Phạm Thị Minh', 'minh.pham@example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0902000548', '1997-05-02', 2, 1, 3, 2, '2023-01-16', 14.0, 1, NULL),
    (205, 2, 21, 'NV0005', 'Võ Anh Tuấn', 'nv0005@novasoft.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0902000685', '1985-06-09', 1, 6, 4, 2, '2022-08-29', 14.0, 1, NULL),
    (206, 2, 21, 'NV0006', 'Châu Mỹ Linh', 'nv0006@novasoft.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0902000822', '1988-07-16', 2, 1, 2, 1, '2025-08-18', 14.0, 1, NULL),
    (207, 2, 22, 'NV0007', 'Đoàn Khánh Vy', 'nv0007@novasoft.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0902000959', '1991-08-23', 2, 2, 6, 2, '2021-02-08', 14.0, 1, NULL),
    (208, 2, 22, 'NV0008', 'Tạ Minh Khôi', 'nv0008@novasoft.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0902001096', '1994-09-03', 1, 2, 4, 2, '2022-10-17', 14.0, 1, NULL),
    (209, 2, 22, 'NV0009', 'Kiều Thanh Hà', 'nv0009@novasoft.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0902001233', '1997-10-10', 2, 2, 3, 2, '2023-06-12', 14.0, 1, NULL),
    (210, 2, 23, 'NV0010', 'Lâm Gia Hân', 'nv0010@novasoft.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0902001370', '1985-11-17', 2, 5, 6, 2, '2021-09-13', 14.0, 1, NULL),
    (211, 2, 23, 'NV0011', 'Huỳnh Bảo Châu', 'nv0011@novasoft.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0902001507', '1988-12-24', 2, 5, 4, 2, '2022-12-05', 14.0, 1, NULL),
    (212, 2, 23, 'NV0012', 'Thái Minh Quân', 'nv0012@novasoft.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0902001644', '1991-01-04', 1, 5, 3, 3, '2024-02-19', 14.0, 1, NULL),
    (213, 2, 24, 'NV0013', 'Dương Văn Thắng', 'nv0013@novasoft.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0902001781', '1994-02-11', 1, 6, 6, 2, '2020-07-20', 14.0, 1, NULL),
    (214, 2, 24, 'NV0014', 'Quách Thị Hồng', 'nv0014@novasoft.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0902001918', '1997-03-18', 2, 6, 4, 2, '2022-06-27', 14.0, 1, NULL),
    (215, 2, 24, 'NV0015', 'Triệu Đình Nam', 'nv0015@novasoft.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0902002055', '1985-04-25', 1, 8, 4, 2, '2023-04-03', 14.0, 1, NULL),
    (216, 2, 21, 'NV0016', 'Ông Kim Ngân', 'nv0016@novasoft.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0902002192', '1988-05-05', 3, 1, 1, 1, '2025-10-20', 14.0, 1, NULL),
    (217, 2, 22, 'NV0017', 'Âu Thế Vinh', 'nv0017@novasoft.example.com', NULL, '083fee290412a976014278c8e6273ebfa78ac9cbd8091ace6ebca843a4bb1f0c', DATE_ADD(NOW(), INTERVAL 72 HOUR), '0902002329', '1991-06-12', 1, 2, 2, 1, '2025-11-17', 14.0, 1, NULL),
    (218, 2, 23, 'NV0018', 'Sầm Quỳnh Như', 'nv0018@novasoft.example.com', '$2y$10$/Xc3hsyXiO3UxuGVsNNcv.W1YymuxK4xOR32EjeArrZmoiybMoH8G', NULL, NULL, '0902002466', '1994-07-19', 2, 5, 3, 2, '2022-07-04', 14.0, 2, '2026-06-30');

INSERT INTO employee_skills (employee_id, skill_code) VALUES
    (101, 'PHP'),
    (101, 'SQL'),
    (101, 'EN'),
    (102, 'NET'),
    (102, 'JP'),
    (103, 'PY'),
    (103, 'AWS'),
    (104, 'JS'),
    (104, 'FE'),
    (104, 'EN'),
    (105, 'AWS'),
    (105, 'SQL'),
    (106, 'FE'),
    (106, 'JS'),
    (107, 'SQL'),
    (107, 'EN'),
    (108, 'JS'),
    (108, 'SQL'),
    (109, 'EN'),
    (110, 'SQL'),
    (110, 'EN'),
    (110, 'JP'),
    (111, 'SQL'),
    (112, 'EN'),
    (113, 'EN'),
    (114, 'EN'),
    (114, 'JP'),
    (116, 'PHP'),
    (117, 'SQL'),
    (118, 'SQL'),
    (201, 'JAVA'),
    (201, 'AWS'),
    (201, 'EN'),
    (202, 'JS'),
    (202, 'FE'),
    (203, 'JAVA'),
    (203, 'SQL'),
    (204, 'MOBILE'),
    (204, 'JS'),
    (205, 'AWS'),
    (205, 'PY'),
    (206, 'FE'),
    (207, 'SQL'),
    (207, 'EN'),
    (208, 'JS'),
    (209, 'EN'),
    (209, 'JP'),
    (210, 'FE'),
    (211, 'FE'),
    (211, 'EN'),
    (212, 'FE'),
    (213, 'AWS'),
    (213, 'PY'),
    (213, 'SQL'),
    (214, 'AWS'),
    (216, 'JS'),
    (217, 'SQL'),
    (218, 'FE');

-- Gán trưởng phòng sau khi đã có nhân viên (khóa ghép bảo đảm cùng công ty).
UPDATE departments SET manager_id = 101 WHERE id = 11;
UPDATE departments SET manager_id = 107 WHERE id = 12;
UPDATE departments SET manager_id = 110 WHERE id = 13;
UPDATE departments SET manager_id = 113 WHERE id = 14;
UPDATE departments SET manager_id = 201 WHERE id = 21;
UPDATE departments SET manager_id = 207 WHERE id = 22;
UPDATE departments SET manager_id = 210 WHERE id = 23;
UPDATE departments SET manager_id = 213 WHERE id = 24;

-- ===== a-seed =====
-- Phần A / Issue #2: dữ liệu tài khoản mẫu cho môi trường phát triển.
-- Chạy sau seed B (companies) và trước seed C (attendances).
-- Không chứa transaction riêng; transaction do seed.sql tổng quản lý.

-- Lấy ID hai công ty mẫu theo mã code đã chốt với B (techviet, novasoft).
SET @a_company_1_id = (SELECT id FROM companies WHERE code = 'techviet');
SET @a_company_2_id = (SELECT id FROM companies WHERE code = 'novasoft');

-- Dừng với lỗi CHECK nếu chưa có đủ hai công ty mẫu từ B.
CREATE TEMPORARY TABLE a_seed_ready (ready TINYINT NOT NULL CHECK (ready = 1));
INSERT INTO a_seed_ready
SELECT IF(@a_company_1_id IS NOT NULL AND @a_company_2_id IS NOT NULL, 1, 0);

-- 1. Tài khoản Admin tạo sẵn (dùng password_hash() bcrypt 60 ký tự, vừa VARCHAR(64)).
-- Mật khẩu demo: AdminDemo@123
INSERT INTO admins (login_id, password, actived_flag)
VALUES ('admin001', '$2y$10$WaoYwzON19.vKXb5IL9/xukRRDEQKb2rgazePBJcpVbtlqdm7OK9G', 1);

-- 2. Hai tài khoản HR hoạt động (status = 1) gắn 1-1 với hai công ty mẫu.
-- Lưu bằng password_hash(..., PASSWORD_BCRYPT) của PHP:
-- hr1@company1.demo -> HrDemo@123
-- hr2@company2.demo -> Hr2Demo@123
INSERT INTO users (email, password, name, status, company_id)
VALUES
    ('hr1@company1.demo', '$2y$10$roawS9Zbkkbeb3om6kJSC.M93WRIgjIqFfrkTvKcjt53UsFGVHdfm', 'HR Công ty 1', 1, @a_company_1_id),
    ('hr2@company2.demo', '$2y$10$5op.gDekAvdAqB2bqtjDPeMk3dvcpbPMXFERdjj4yxW2BwJHmIrNe', 'HR Công ty 2', 1, @a_company_2_id);

DROP TEMPORARY TABLE a_seed_ready;

-- ===== c-seed =====
-- Phần C / Issue #3: chỉ dùng trong DB phát triển, sau seed A/B.
-- Không giả định ID/mã công ty/nhân viên. Lấy khóa từ bảng companies/employees.
-- File thành phần: transaction được bao ở seed.sql do assemble.php tạo.
SET time_zone = '+07:00';
SET @c_today = CURDATE();
SET @c_first_day = DATE_SUB(DATE_SUB(@c_today, INTERVAL DAYOFMONTH(@c_today) - 1 DAY), INTERVAL 1 MONTH);

-- Báo lỗi CHECK nếu chưa có NV hoạt động/đã đặt mật khẩu của ít nhất hai công ty.
CREATE TEMPORARY TABLE c_seed_ready (ready TINYINT NOT NULL CHECK (ready = 1));
INSERT INTO c_seed_ready
SELECT IF(COUNT(DISTINCT company_id) >= 2, 1, 0) FROM employees
WHERE status = 1 AND password IS NOT NULL AND join_date < @c_today;

CREATE TEMPORARY TABLE c_seed_offsets (n INT NOT NULL PRIMARY KEY);
INSERT INTO c_seed_offsets VALUES
(0),(1),(2),(3),(4),(5),(6),(7),(8),(9),
(10),(11),(12),(13),(14),(15),(16),(17),(18),(19),
(20),(21),(22),(23),(24),(25),(26),(27),(28),(29),
(30),(31),(32),(33),(34),(35),(36),(37),(38),(39),
(40),(41),(42),(43),(44),(45),(46),(47),(48),(49),
(50),(51),(52),(53),(54),(55),(56),(57),(58),(59),(60),(61);

INSERT INTO attendances
    (company_id, employee_id, work_date, check_in, check_out, check_in_ip, check_out_ip,
     late_minutes, early_minutes, work_minutes)
SELECT company_id, employee_id, day, entered, exited, '127.0.0.1',
    IF(exited IS NULL, NULL, '127.0.0.1'),
    IF(entered > DATE_ADD(scheduled_start, INTERVAL late_grace_minutes MINUTE),
        GREATEST(0, TIMESTAMPDIFF(MINUTE, scheduled_start, entered)), 0),
    IF(exited IS NULL, 0, GREATEST(0, TIMESTAMPDIFF(MINUTE, exited, scheduled_end))),
    IF(exited IS NULL, 0, GREATEST(0,
        TIMESTAMPDIFF(MINUTE, entered, exited) -
        IF(break_start_at IS NULL OR break_end_at IS NULL, 0,
            GREATEST(0, TIMESTAMPDIFF(MINUTE,
                GREATEST(entered, break_start_at), LEAST(exited, break_end_at))))))
FROM (
    SELECT e.company_id, e.id AS employee_id, d.day, c.late_grace_minutes,
        TIMESTAMP(d.day, c.work_start) AS scheduled_start,
        TIMESTAMP(d.day, c.work_end) AS scheduled_end,
        TIMESTAMP(d.day, c.break_start) AS break_start_at,
        TIMESTAMP(d.day, c.break_end) AS break_end_at,
        DATE_ADD(TIMESTAMP(d.day, c.work_start),
            INTERVAL IF(MOD(e.id + d.n, 7) = 0
                AND TIMESTAMPDIFF(MINUTE, TIMESTAMP(d.day, c.work_start), TIMESTAMP(d.day, c.work_end)) > c.late_grace_minutes + 27,
                c.late_grace_minutes + 7, 0) MINUTE) AS entered,
        CASE WHEN MOD(e.id + d.n, 23) = 0 THEN NULL
            ELSE DATE_SUB(TIMESTAMP(d.day, c.work_end),
                INTERVAL IF(MOD(e.id + d.n, 11) = 0
                    AND TIMESTAMPDIFF(MINUTE, TIMESTAMP(d.day, c.work_start), TIMESTAMP(d.day, c.work_end)) > 20,
                    20, 0) MINUTE) END AS exited
    FROM employees e JOIN companies c ON c.id = e.company_id
    CROSS JOIN (SELECT n, DATE_ADD(@c_first_day, INTERVAL n DAY) AS day FROM c_seed_offsets) d
    WHERE e.status = 1 AND e.password IS NOT NULL
        AND d.day >= e.join_date AND d.day < @c_today
        AND FIND_IN_SET(WEEKDAY(d.day) + 1, c.work_days) > 0
) sample;

DROP TEMPORARY TABLE c_seed_offsets;
DROP TEMPORARY TABLE c_seed_ready;
-- Không UPDATE/DELETE bản ghi có sẵn. Import lần hai sẽ lỗi khóa trùng, không ghi đè công.

-- ===== leave-seed =====
-- Thứ Hai tuần trước và tuần sau đều là ngày làm việc của hai công ty mẫu.
SET @monday = DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY);
INSERT INTO leave_requests (company_id, employee_id, leave_type, start_date, end_date,
    half_day, days, reason, status, approved_by, approved_at, reject_reason)
SELECT e.company_id, e.id, s.kind, s.day_off, s.day_off,
    s.half, IF(s.half = 0, 1, 0.5), s.reason, s.state,
    IF(s.state IN (2,3), u.id, NULL), IF(s.state IN (2,3), NOW(), NULL),
    IF(s.state = 3, 'Cần bàn giao trước khi nghỉ', NULL)
FROM employees e JOIN users u ON u.company_id = e.company_id
JOIN (
    SELECT 'NV0001' code, 1 kind, @monday + INTERVAL 7 DAY day_off, 0 half, 'Về quê' reason, 1 state
    UNION ALL SELECT 'NV0002', 2, @monday - INTERVAL 7 DAY, 1, 'Khám bệnh', 2
    UNION ALL SELECT 'NV0003', 3, @monday - INTERVAL 7 DAY, 0, 'Việc gia đình', 2
    UNION ALL SELECT 'NV0004', 4, @monday + INTERVAL 7 DAY, 2, 'Việc riêng', 3
    UNION ALL SELECT 'NV0005', 1, @monday + INTERVAL 7 DAY, 0, 'Đổi lịch đi lại', 4
) s ON s.code = e.code;

COMMIT;
