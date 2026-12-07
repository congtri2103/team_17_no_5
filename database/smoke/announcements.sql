-- Chỉ để thử Vue -> API announcement gốc của thầy -> DB, độc lập SQL nhân sự A/B.
-- Chạy một lần trong DB phát triển trống. Không phải dữ liệu nhân sự giả trên UI.
CREATE TABLE announcements (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    content TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO announcements (title, content) VALUES
('Kết nối dự án nhóm 17', 'Dữ liệu này được đọc từ MySQL qua API PHP mẫu của giảng viên.');
