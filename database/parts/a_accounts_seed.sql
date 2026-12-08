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
