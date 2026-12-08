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
