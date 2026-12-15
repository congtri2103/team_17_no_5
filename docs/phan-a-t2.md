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

---

## Phần bổ sung: Kiểm tra đăng nhập & phân quyền phía server (Issue #6)

Phụ trách: `phamducmanh-k69`. Review: `Hiencaothanhha`. Liên quan Issue #6.

### Phạm vi

- Cung cấp `final-api/app/common/auth.php` để B và C kiểm tra phiên đăng nhập, phân quyền phía server và xác thực `X-CSRF-Token` trên các request ghi (`POST`, `PUT`, `DELETE`).
- Chưa bao gồm endpoint đăng nhập/đăng xuất/đăng ký/quên mật khẩu (`No1`, `No3`, `No4`, `No13`) và gửi mail (`mail.php`).

### Cách B và C gọi trong Controller

```php
require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/auth.php';

api_init(); // Luôn gọi api_init() trước require_* để xử lý CORS, JSON và ApiException

// 1. Endpoint chỉ dành cho HR đang hoạt động (tự kiểm tra X-CSRF-Token nếu là POST/PUT/DELETE; GET/HEAD/OPTIONS không kiểm tra CSRF):
$auth      = require_hr();
$companyId = $auth['company_id']; // Luôn lấy từ session, không nhận từ $_GET hay JSON body
$userId    = $auth['user_id'];

// Ví dụ truy vấn có scope theo company_id (bắt buộc với mọi thao tác theo ID):
$stmt = db()->prepare('SELECT id, name FROM departments WHERE id = :id AND company_id = :company_id');
$stmt->execute(['id' => $deptId, 'company_id' => $companyId]);

// 2. Endpoint chỉ dành cho Nhân viên đang làm việc (và HR công ty không bị khóa):
$auth       = require_employee();
$companyId  = $auth['company_id'];
$employeeId = $auth['employee_id'];

// 3. Endpoint dùng chung cho cả HR và Nhân viên trong cùng công ty:
$auth = require_company_member();

// 4. Endpoint chỉ dành cho Admin hệ thống:
$auth = require_admin();

```

### Quy ước dữ liệu trả về từ `require_auth()` và Session

- Hàm `auth_login_session(array $authData)` khởi tạo lại session ID (`session_regenerate_id(true)`), lưu vào khóa session tách riêng theo vai trò (`$_SESSION['admin']`, `$_SESSION['user']` cho HR, `$_SESSION['employee']` cho nhân viên) và sinh `$_SESSION['csrf_token']` (64 ký tự hex).
- Mỗi lần gọi `require_auth()`, hệ thống truy vấn lại trạng thái tài khoản mới nhất từ DB (`admins`, `users`, `employees`):
  - **Admin (`role = 'admin'`):** trả về `id`, `admin_id`, `login_id`, `name`, `company_id = null`, `employee_id = null`, `csrf_token`.
  - **HR (`role = 'hr'`):** trả về `id`, `user_id`, `email`, `name`, `avatar`, `company_id`, `company_code`, `company_name`, `employee_id = null`, `csrf_token`.
  - **Nhân viên (`role = 'employee'`):** trả về `id`, `employee_id`, `code`, `email`, `name`, `avatar`, `department_id`, `company_id`, `company_code`, `company_name`, `csrf_token`.
- **Quy tắc chặn truy cập:**
  - Chưa đăng nhập: ném `ApiException(401, ...)`.
  - Sai vai trò hoặc thiếu/sai `X-CSRF-Token` ở request ghi: ném `ApiException(403, ...)`.
  - HR bị khóa (`users.status != 1`), nhân viên nghỉ việc (`employees.status != 1`) hoặc chưa đặt mật khẩu (`employees.password IS NULL`): tự động hủy session và ném `ApiException(403, ...)` (khóa HR đồng nghĩa khóa toàn bộ nhân viên công ty đó).

### Tích hợp với `final-frontend/src/services/api.js`

- Khi endpoint đăng nhập hoặc kiểm tra phiên trả về `data.csrf_token`, frontend gọi `setCsrfToken(data.csrf_token)`.
- Khi đăng xuất hoặc nhận lỗi `401`/`403`, gọi `setCsrfToken(null)` (đã được xử lý tự động trong `api.js` khi gặp `401`/`403`).

### Endpoint `final-api/app/controller/auth.php` (Issue #14)

- **`GET /app/controller/auth.php`**: Kiểm tra session hiện tại qua `require_auth(null, false)` và trả về thông tin user kèm `csrf_token`.
  - Thành công (`200`): `{ "success": true, "code": 200, "message": "Phiên đăng nhập hợp lệ.", "data": { "role": "hr", "id": 1, "company_id": 1, "csrf_token": "..." }, "errors": {} }`
  - Chưa đăng nhập (`401`): `{ "success": false, "code": 401, "message": "...", "data": null, "errors": {} }`
- **`POST /app/controller/auth.php?action=login`** (hoặc `POST /app/controller/auth.php`):
  - Tham số JSON: `{ "company_code": "(tùy chọn)", "username": "...", "password": "..." }`.
  - Thiếu `username` hoặc `password`: trả `422` kèm `errors` theo từng trường (`errors.username`, `errors.password`).
  - Có `company_code`: chỉ tìm nhân viên trong `employees` thuộc công ty có `code` đó (`employees.status = 1`, `password IS NOT NULL`, `users.status = 1`). Sai trả `401`.
  - Không có `company_code`: tìm `users` (HR) theo `email` trước, nếu không thấy mới tìm `admins` theo `login_id`. Tài khoản chưa kích hoạt/bị khóa trả `403`, sai mật khẩu trả `401`.
  - Thành công (`200`): đổi Session ID (`auth_login_session`), cập nhật `last_login` cho `users`/`employees`, trả về thông tin user và `csrf_token`.
- **`POST /app/controller/auth.php?action=logout`**:
  - Yêu cầu header `X-CSRF-Token`. Thành công (`200`): hủy session và trả `data: null`. Nếu lỗi mạng hoặc `403`, frontend giữ nguyên trang chủ, đồng bộ lại CSRF qua `GET` nếu cần và báo `"Đăng xuất chưa thành công, thử lại"`.

### Kết quả kiểm thử Issue #14

| Hạng mục kiểm tra | Môi trường | Kết quả |
|---|---|---|
| `php -l final-api/app/controller/auth.php` | PHP `8.2.12` | Đạt (không lỗi cú pháp) |
| `npm test` (`api.test.js` + `auth-flow.test.js`) | Node `v26.14.0` | Đạt (11/11 test) |
| `npm run build` (Vite) | Vite `8.4.1` | Đạt |
| `php tests/test_auth.php --database=hrm17_a_test` | PHP `8.2.12`, MySQL `8.0.43` | Cần cấu hình `HRM_TEST_PASSWORD` theo máy local |

### Chạy kiểm thử `auth.php`

Tạo một database trống có tiền tố `hrm17_a_test` rồi chạy CLI từ thư mục `final-api`:

```bash
mysql -u root -p -e "CREATE DATABASE hrm17_a_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
cd final-api
php tests/test_auth.php --database=hrm17_a_test
```

Nếu cấu hình MySQL khác mặc định (`127.0.0.1:3306`, `root`, mật khẩu rỗng), thiết lập biến môi trường `HRM_TEST_HOST`, `HRM_TEST_PORT`, `HRM_TEST_USER`, `HRM_TEST_PASSWORD` trước khi chạy.

### Tích hợp `AppHeader` & Khung trang chủ 3 vai trò (Issue #15)

- `auth.php` (`GET` và `POST ?action=login`) trả thêm `login_at` (định dạng `Y-m-d H:i` theo `Asia/Ho_Chi_Minh`, lưu trong session) và `avatar_url` (`null` ở T2) đúng hợp đồng `docs/phan-b-header.md`.
- `App.vue` tích hợp `AppHeader.vue` qua `toHeaderUser(currentUser)`, điều hướng hash `#/admin`, `#/hr`, `#/employee`, chặn sai vai trò (`403`), xử lý đang tải / mất kết nối / hết phiên (`401`) và giữ nguyên `handleLogout` an toàn.
- Kiểm thử `npm test` (`22/22` test đạt, gồm `role-shell.test.js`) và `npm run build` (Vite `8.4.1`) đạt trên Node `v26.14.0`.

### Kiểm thử tay trên trình duyệt (Issue #15)

1. **Truy cập sai vai trò (`403`)**: Đăng nhập bằng tài khoản Nhân viên (`nv0002@techviet.example.com`), đổi URL thành `#/hr` hoặc `#/admin` → hiện thông báo `Không có quyền truy cập (403)` và nút `Về trang chủ của tôi`.
2. **Hash lạ (`404`)**: Đã đăng nhập, đổi URL thành `#/abc` → hiện `Không tìm thấy trang (404)` và nút quay về trang chủ đúng vai trò.
3. **Hết phiên (`401`)**: Xóa cookie `PHPSESSID` trong DevTools rồi tải lại trang → tự động quay về form đăng nhập kèm thông báo hết phiên.
4. **Đăng xuất lỗi mạng**: Bật Offline trong DevTools rồi bấm `Đăng xuất` ở `AppHeader` → giữ nguyên trang hiện tại và hiện `"Đăng xuất chưa thành công, thử lại"`.
5. **Luồng HR xem công mẫu**: Đăng nhập `hr1@company1.demo` → bấm `Xem bảng công mẫu` (`#/hr/attendances`) → kiểm tra dữ liệu công và bấm `← Về trang chủ HR` hoặc `Đăng xuất`.
