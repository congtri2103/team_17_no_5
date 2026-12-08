# Bàn giao phần làm chung A — SQL tài khoản và tài khoản demo (T2)

Phụ trách: `phamducmanh-k69`. Review: `Hiencaothanhha`. Liên quan Issue `#2`.

## Tệp bàn giao

- `database/parts/a_accounts.sql`: tạo bảng `admins` và `users` theo đặc tả HRM, dùng `INT UNSIGNED`, ràng buộc `UNIQUE(company_id)` (1 HR / 1 công ty) và `UNIQUE(company_id, id)` để bảng `attendances` của C tham chiếu khóa ngoại ghép.
- `database/parts/a_accounts_seed.sql`: thêm sẵn 1 tài khoản `admins` và 2 tài khoản HR đang hoạt động (`status = 1`) lấy `company_id` từ bảng `companies` do B tạo.

## Danh sách tài khoản đăng nhập demo (chỉ dùng môi trường phát triển)

> Không dùng mật khẩu thật của thành viên. Không nhập lên môi trường production.

| Vai trò | Định danh đăng nhập | Mã công ty | Mật khẩu demo | Ghi chú |
|---|---|---|---|---|
| Admin | `admin001` | *(bỏ trống)* | `AdminDemo@123` | `admins.actived_flag = 1` |
| HR (Công ty 1) | `hr1@company1.demo` | *(bỏ trống)* | `HrDemo@123` | `users.status = 1`, gắn công ty đầu tiên |
| HR (Công ty 2) | `hr2@company2.demo` | *(bỏ trống)* | `Hr2Demo@123` | `users.status = 1`, gắn công ty thứ hai |
| Nhân viên (NV) | *(theo email trong seed B)* | *(theo `companies.code` của B)* | *(thống nhất cùng B)* | Dùng `password_hash()` của PHP |

### Hash mật khẩu cung cấp cho B (tạo tài khoản nhân viên mẫu)

Khi B chèn nhân viên đang làm (`employees.status = 1`) để thử đăng nhập bằng **mã công ty + email** và để seed công mẫu của C lấy dữ liệu, B có thể dùng một trong hai hash `password_hash(..., PASSWORD_BCRYPT)` hợp lệ sau:

- Mật khẩu `HrDemo@123`: `$2y$10$roawS9Zbkkbeb3om6kJSC.M93WRIgjIqFfrkTvKcjt53UsFGVHdfm`
- Mật khẩu `Hr2Demo@123`: `$2y$10$5op.gDekAvdAqB2bqtjDPeMk3dvcpbPMXFERdjj4yxW2BwJHmIrNe`

## Đối chiếu cơ chế mật khẩu

- **`users` (HR) và `employees` (NV)**: Lưu bằng `password_hash()` và xác thực bằng `password_verify()` theo đặc tả.
- **`admins`**: Đặc tả ghi giữ cơ chế cũ của đề với cột `password VARCHAR(64)`. Seed hiện tạm dùng `md5('AdminDemo@123')` (`f14eb185c03e98c8a8d55ef63b48a5c9`). Nhóm cần chốt thống nhất dùng `md5()` hay `hash('sha256', ...)` trước khi triển khai `auth.php` (không tự đoán).

## Ghép SQL kiểm tra cùng B và C

Sau khi B có `b_schema` và `b_seed`, chạy từ thư mục gốc repo để ghép thử ra thư mục tạm trước khi cập nhật `database/schema.sql` và `database/seed.sql`:

```sh
php database/assemble.php --b-schema=duong-dan-b-schema.sql --a-schema=database/parts/a_accounts.sql --b-seed=duong-dan-b-seed.sql --a-seed=database/parts/a_accounts_seed.sql --out-dir=thu-muc-tam
```
