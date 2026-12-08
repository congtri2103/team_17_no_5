# Bàn giao phần B — SQL tổ chức và nhân sự (T2, Issue #1)

Phụ trách: Hiencaothanhha. Review: congtri2103. Chỉ là SQL; chưa có API, giao diện, email mời hay hồ sơ.

## File

| File | Nội dung |
|---|---|
| `database/parts/b_organization.sql` | Schema: `companies`, `skills`, `departments`, `employees`, `employee_skills` |
| `database/parts/b_organization_seed.sql` | Dữ liệu mẫu giả lập, chỉ `INSERT`/`UPDATE`, không DDL, không transaction |

Hai file này là đầu vào `--b-schema` và `--b-seed` của `php database/assemble.php`. `database/schema.sql` và `seed.sql` vẫn do người tập hợp ghép sau khi có SQL của A.

## Hợp đồng cho A và C

- ID và khóa ngoại là `INT UNSIGNED`.
- `employees` có `UNIQUE (company_id, id)`, `departments` có `UNIQUE (company_id, id)`. Bảng khác muốn liên kết cùng công ty dùng khóa ghép `(company_id, ...)`.
- `users.company_id` của A trỏ tới `companies(id)`. Phần A chạy sau phần B.
- Vòng tham chiếu `departments.manager_id` ↔ `employees` đã được giải quyết trong chính file schema B (ALTER ở cuối). Công cụ ghép không cần xử lý thêm.
- Mã công ty chữ thường, mã phòng ban/nhân viên chữ in hoa; cột `code` dùng collation `utf8mb4_bin` nên phân biệt hoa thường.
- Danh mục `job_title` (1–9), `level` (1–7), `contract_type` (1–4), `gender` (1–3), `status` (1–2) lưu bằng mã số; DB chỉ kiểm tra khoảng giá trị. Tên hiển thị nằm ở `define.php` phía PHP sau này.
- `employees.department_id` bắt buộc (đặc tả No9). `password` NULL nghĩa là chưa đặt mật khẩu.
- Xóa nhân viên là trưởng phòng: PHP đặt `departments.manager_id = NULL` trước (SET NULL trên khóa ghép sẽ xóa cả `company_id`).

## ID đã chốt

| Công ty | `code` | Phòng ban | Nhân viên | Giờ làm |
|---|---|---|---|---|
| 1 | `techviet` | 11 DEV, 12 QA, 13 BA, 14 PMO | 101–118 (`NV0001`–`NV0018`) | 08:30–17:30, nghỉ 12:00–13:00, muộn 5 phút, T2–T6, phép 12 ngày |
| 2 | `novasoft` | 21 DEV, 22 QA, 23 DSG, 24 OPS | 201–218 (`NV0001`–`NV0018`) | 09:00–18:00, không nghỉ trưa, muộn 10 phút, T2–T7, phép 14 ngày |

Trong mỗi công ty: `NV0017` chưa đặt mật khẩu (có token mời, hạn 72 giờ), `NV0018` đã nghỉ việc. Các nhân viên còn lại đang làm và có mật khẩu. Mã `DEV`, `NV0001`… và một email (`minh.pham@example.com`) cố ý trùng giữa hai công ty để chứng minh tính duy nhất theo từng công ty.

Mật khẩu demo của nhân viên đã đặt mật khẩu: `Demo@12345` (chỉ dùng phát triển). Seed lưu bản băm bcrypt, không lưu mật khẩu gốc. A cần ID công ty 1, 2 để viết seed `users`.

## Kiểm thử đã chạy

Môi trường: MariaDB 10.4.32 (XAMPP) trên DB tạm `hrm17_c_test_b`, đã xóa sau khi thử; PHP 8.2.12. Chưa chạy trên MySQL 8, MariaDB 10.6+ hay PHP/Node đúng phiên bản thầy.

- Ghép B thật + A giả (chỉ `users` với company 1, 2) + C bằng `assemble.php` ra thư mục tạm, import vào DB trống: schema và seed đạt, seed C sinh 944 dòng công.
- Dữ liệu sau import: 2 công ty, 8 phòng ban (đều có trưởng phòng), 36 nhân viên, 58 liên kết kỹ năng.
- 16 trường hợp vi phạm đều bị DB từ chối: trùng mã/email NV, trùng mã phòng ban, NV gắn phòng ban công ty khác, trưởng phòng công ty khác, mã công ty chữ hoa hoặc quá ngắn, `work_days` sai, giờ làm ngược, nghỉ trưa lệch/ngoài giờ làm, mã phòng ban chữ thường, nghỉ việc thiếu `resign_date`, kỹ năng không tồn tại hoặc trùng, `job_title` ngoài khoảng.
- Trường hợp hợp lệ: cùng mã phòng ban ở công ty khác, công ty không nghỉ trưa.
- `php database/tests/assemble.php`: 34 kiểm tra đạt.

Người review vẫn cần tự import trên máy mình.

## Chạy thử

Từ gốc repo, trên DB trống (thay `ten_db_test`):

```sh
mysql -u root -p ten_db_test < database/parts/b_organization.sql
mysql -u root -p ten_db_test < database/parts/b_organization_seed.sql
```

Chạy riêng như trên chỉ kiểm tra phần B. Bản đầy đủ B → A → C dùng `assemble.php` theo [phan-c-t2.md](phan-c-t2.md).
