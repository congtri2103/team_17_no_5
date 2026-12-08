# Bàn giao phần làm chung A — SQL tài khoản và tài khoản demo (T2)

Phụ trách: `phamducmanh-k69`. Review: `Hiencaothanhha`. Liên quan Issue `#2`.

## Tệp bàn giao

- `database/parts/a_accounts.sql`: tạo bảng `admins` và `users` theo đặc tả HRM, dùng `INT UNSIGNED`, ràng buộc `CHECK` cho các cờ (`actived_flag`, `status`, `reset_requested`), `UNIQUE(company_id)` (1 HR / 1 công ty) và `UNIQUE(company_id, id)` để bảng `attendances` của C tham chiếu khóa ngoại ghép.
- `database/parts/a_accounts_seed.sql`: thêm sẵn 1 tài khoản `admins` và 2 tài khoản HR đang hoạt động (`status = 1`) tra `company_id` theo mã công ty `techviet` và `novasoft` từ bảng `companies` do B tạo.

## Danh sách tài khoản đăng nhập demo (chỉ dùng môi trường phát triển)

> Không dùng mật khẩu thật của thành viên. Không nhập lên môi trường production.

| Vai trò | Định danh đăng nhập | Mã công ty | Mật khẩu demo | Ghi chú |
|---|---|---|---|---|
| Admin | `admin001` | *(bỏ trống)* | `AdminDemo@123` | `admins.actived_flag = 1` |
| HR (TechViet) | `hr1@company1.demo` | *(bỏ trống)* | `HrDemo@123` | `users.status = 1`, gắn `techviet` |
| HR (NovaSoft) | `hr2@company2.demo` | *(bỏ trống)* | `Hr2Demo@123` | `users.status = 1`, gắn `novasoft` |
| Nhân viên (TechViet) | `nv0002@techviet.example.com` | `techviet` | `Demo@12345` | Theo seed B (`employees.status = 1`) |
| Nhân viên (NovaSoft) | `nv0002@novasoft.example.com` | `novasoft` | `Demo@12345` | Theo seed B (`employees.status = 1`) |

## Đối chiếu cơ chế mật khẩu

- **`users` (HR) và `employees` (NV)**: Lưu bằng `password_hash()` và xác thực bằng `password_verify()` theo đặc tả.
- **`admins`**: Dùng `password_hash(..., PASSWORD_BCRYPT)` (chuỗi bcrypt 60 ký tự, vừa cột `VARCHAR(64)`) để thống nhất xác thực bằng `password_verify()` cho cả ba vai trò khi triển khai `auth.php` (an toàn hơn MD5). Nếu giảng viên yêu cầu giữ cơ chế cũ khác, nhóm sẽ điều chỉnh đồng bộ ở `auth.php`.

## Ghép SQL kiểm tra cùng B và C

Sau khi B có `b_organization.sql` và `b_organization_seed.sql` trên `main`, chạy từ thư mục gốc repo để ghép thử ra thư mục tạm trước khi cập nhật `database/schema.sql` và `database/seed.sql`:

```sh
php database/assemble.php --b-schema=database/parts/b_organization.sql --a-schema=database/parts/a_accounts.sql --b-seed=database/parts/b_organization_seed.sql --a-seed=database/parts/a_accounts_seed.sql --out-dir=thu-muc-tam
```

## Môi trường kiểm tra phía A

- **PHP**: `8.2.12` (XAMPP local; sẽ cập nhật lên PHP `8.6.x` theo yêu cầu sau).
- **MySQL**: `8.0.43`.
