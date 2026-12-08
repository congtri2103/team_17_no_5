-- Phần A / Issue #2: dữ liệu tài khoản mẫu cho môi trường phát triển.
-- Chạy sau seed B (companies) và trước seed C (attendances).
-- Không chứa transaction riêng; transaction do seed.sql tổng quản lý.

-- Kiểm tra đã có ít nhất 2 công ty mẫu từ B trước khi chèn HR.
CREATE TEMPORARY TABLE a_seed_ready (ready TINYINT NOT NULL CHECK (ready = 1));
INSERT INTO a_seed_ready
SELECT IF(COUNT(*) >= 2, 1, 0) FROM companies;

SET @a_company_1_id = (SELECT id FROM companies ORDER BY id ASC LIMIT 1);
SET @a_company_2_id = (SELECT id FROM companies ORDER BY id ASC LIMIT 1 OFFSET 1);

-- 1. Tài khoản Admin tạo sẵn (admins giữ cơ chế hash cũ của đề: MD5 32 ký tự hex).
-- Mật khẩu demo: AdminDemo@123 -> md5('AdminDemo@123') = f14eb185c03e98c8a8d55ef63b48a5c9
-- Lưu ý: nếu nhóm thống nhất đổi sang SHA-256 ở auth.php, thay bằng d399a447b310b1225d254c669ace6dc81e1d957d356bc489ed413dbbb0ab2720.
INSERT INTO admins (login_id, password, actived_flag)
VALUES ('admin001', 'f14eb185c03e98c8a8d55ef63b48a5c9', 1);

-- 2. Hai tài khoản HR hoạt động (status = 1) gắn 1-1 với hai công ty mẫu.
-- Lưu bằng password_hash(..., PASSWORD_BCRYPT) của PHP:
-- hr1@company1.demo -> HrDemo@123
-- hr2@company2.demo -> Hr2Demo@123
INSERT INTO users (email, password, name, status, company_id)
VALUES
    ('hr1@company1.demo', '$2y$10$roawS9Zbkkbeb3om6kJSC.M93WRIgjIqFfrkTvKcjt53UsFGVHdfm', 'HR Công ty 1', 1, @a_company_1_id),
    ('hr2@company2.demo', '$2y$10$5op.gDekAvdAqB2bqtjDPeMk3dvcpbPMXFERdjj4yxW2BwJHmIrNe', 'HR Công ty 2', 1, @a_company_2_id);

DROP TEMPORARY TABLE a_seed_ready;
