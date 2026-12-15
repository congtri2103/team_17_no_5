# Nhóm 17 — Đề No5: Quản lý nhân sự (HRM)

[GitHub](https://github.com/congtri2103/team_17_no_5) · Nhánh chính `main`.

[Hồ sơ và checklist T2](docs/checkpoint-t2.md): phần C đã chuẩn bị, bằng chứng kiểm thử, tài khoản/demo và các mục còn chờ A/B, review và môi trường.

| Thành viên | Phần phụ trách | Người review |
|---|---|---|
| Phạm Đức Mạnh | A — Tài khoản và phân quyền | Hiencaothanhha (B) |
| Cao Ngọc Thanh Hiền | B — Tổ chức và hồ sơ nhân sự | congtri2103 (C) |
| Nguyễn Công Trí | C — Chấm công và nghỉ phép | phamducmanh-k69 (A) |

## Phạm vi bản chuẩn bị của C

- [#3](https://github.com/congtri2103/team_17_no_5/issues/3): schema công và seed lấy nhân viên/cấu hình công ty từ DB.
- [#4](https://github.com/congtri2103/team_17_no_5/issues/4): đã ghép SQL thật A/B/C, có kiểm tra import và tài khoản mẫu; chờ review và xác nhận từng máy.
- [#5](https://github.com/congtri2103/team_17_no_5/issues/5): Vue chạy được, hướng dẫn môi trường và luồng Vue → PHP mẫu → MySQL.
- [#7](https://github.com/congtri2103/team_17_no_5/issues/7): lớp gọi API với cookie, JSON/FormData, lỗi validation và chỗ nối CSRF của A.

Giữ nguyên 5 file PHP bộ khung của thầy. Chưa triển khai API đăng nhập/quyền của A, header/upload của B, màn xem công No11 hoặc nghiệp vụ T4/T5. Bản cũ `feature/shared-foundation` local là nháp rộng hơn phạm vi, không được ghép nguyên vào phần C này.

## Chạy dự án trên máy từng thành viên

Yêu cầu trong `assigne_list.md`: **PHP 8.6.x (8.6.0), Vue 3.5.x (3.5.47), Node 26.x LTS (26.14.0)**. Vue đã khóa `3.5.47`. Cần MySQL 8+ hoặc MariaDB 10.6+, PHP `pdo_mysql` và `mbstring`. Phiên bản thực sự đã kiểm thử ghi trong [hướng dẫn phần C](docs/phan-c-t2.md); chưa thay yêu cầu của thầy.

```sh
git clone https://github.com/congtri2103/team_17_no_5.git
cd team_17_no_5
git switch main
```

### 1. MySQL và API mẫu

Dùng DB phát triển riêng. Nếu `final_course` chưa tồn tại:

```sh
mysql -u root -p -e "CREATE DATABASE final_course CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p final_course < database/schema.sql
mysql -u root -p final_course < database/seed.sql
mysql -u root -p final_course < database/smoke/announcements.sql
```

`schema.sql` và `seed.sql` là bản tổng thật B → A → C. Chỉ chạy chuỗi lệnh trên khi tạo DB phát triển mới/trống; nếu đã có DB, chọn tên mới và chỉnh cấu hình local tương ứng. Không import lại hoặc xóa DB cũ. `announcements.sql` thêm bảng cho API mẫu của giảng viên, độc lập dữ liệu HRM.

Xem [hướng dẫn SQL chung T2](docs/sql-chung-t2.md) để biết tài khoản demo, ID, tháng công, cách ghép lại SQL và xác nhận trên từng máy. Mật khẩu mẫu có trong DB; màn đăng nhập còn do A thực hiện theo T2.

Cấu hình MySQL mẫu của thầy trong `final-api/app/common/db.php`: `127.0.0.1:3306`, DB `final_course`, user `root`, password rỗng. Nếu máy khác, chỉ điều chỉnh giá trị cấu hình trên máy mình, giữ nguyên logic bộ khung và không commit credential thật.

```sh
cd final-api
php -S 127.0.0.1:8000
```

Giữ terminal PHP mở. Đây là môi trường phát triển local; API `announcement` mẫu chưa có phân quyền HRM, không sử dụng để chứa dữ liệu nhân sự.

### 2. Vue ở terminal thứ hai

Từ thư mục gốc repo:

```sh
cd final-frontend
npm ci
npm run dev
```

Mở **http://127.0.0.1:5173**, bấm **Kiểm tra PHP và database**. Thông báo hiển thị phải được đọc từ DB qua PHP, không có bản ghi nghiệp vụ viết cứng trong Vue.

Backend mặc định `http://127.0.0.1:8000`. Nếu cần đổi, copy `final-frontend/.env.example` thành `.env.local` rồi sửa `VITE_API_BASE_URL`, khởi động lại Vite. Dùng cùng hostname cho PHP/Vue để cookie hoạt động khi A nối đăng nhập. CORS gốc cho cổng Vue 5173, Vite dùng strictPort để không tự chuyển cổng.

## SQL phần C và tích hợp API

Màn HR xem công mẫu T2 (Issue #18): [bàn giao No11](docs/phan-c-no11-t2.md), đường dẫn `/#/hr/attendances`. Auth và header đã có trên main; phần đăng nhập/trang chủ #14/#15 còn chờ review/tích hợp. API đọc dữ liệu thật trong phạm vi T2.

Xem [docs/phan-c-t2.md](docs/phan-c-t2.md) để biết hợp đồng SQL với A/B, cách gọi `apiRequest`, kiểm thử và các việc chờ bàn giao. Chi tiết SQL của từng phần: [A](docs/phan-a-t2.md), [B](docs/phan-b-t2.md), [bản tổng A/B/C](docs/sql-chung-t2.md). Header Vue dùng chung: [docs/phan-b-header.md](docs/phan-b-header.md). Danh sách nhân viên cơ bản (No8): [docs/phan-b-employee.md](docs/phan-b-employee.md). Danh sách và thêm phòng ban (No7): [docs/phan-b-department.md](docs/phan-b-department.md).

```text
team_17_no_5/
├── database/
│   ├── parts/b_organization.sql
│   ├── parts/b_organization_seed.sql
│   ├── parts/a_accounts.sql
│   ├── parts/a_accounts_seed.sql
│   ├── parts/c_attendances.sql
│   ├── parts/c_attendances_seed.sql
│   ├── smoke/announcements.sql
│   ├── assemble.php
│   ├── sql_guard.php
│   ├── tests/assemble.php
│   ├── tests/integrated.php        # Kiểm tra SQL tổng đã import
│   ├── schema.sql                 # Schema tổng B → A → C
│   └── seed.sql                   # Dữ liệu mẫu tổng B → A → C
├── final-api/                     # Bộ khung của thầy giữ nguyên
│   ├── app/common/define.php      # Danh mục mã cố định (chức danh, cấp bậc, hợp đồng, trạng thái)
│   ├── app/controller/department.php, app/model/department.php   # API phòng ban (Issue #16)
│   ├── app/controller/employee.php, app/model/employee.php       # API danh sách nhân viên (Issue #17)
│   └── tests/                     # Fixture C chỉ để kiểm thử; test_department.php, test_employee.php chạy trên SQL tổng
├── final-frontend/
│   ├── src/services/api.js
│   ├── src/components/AppHeader.vue   # Header dùng chung (Issue #8)
│   ├── src/views/DepartmentView.vue   # Màn Phòng ban, mở bằng #/hr/departments (Issue #16)
│   ├── src/views/EmployeeView.vue     # Màn Nhân viên, mở bằng #/hr/employees (Issue #17)
│   ├── src/App.vue                # Khung đăng nhập 3 vai trò (A) + màn HR: Phòng ban, Nhân viên, Bảng công
│   ├── tests/
│   ├── package.json
│   └── package-lock.json
└── docs/
```

## Kiểm tra

Từ thư mục gốc repo, kiểm tra công cụ ghép SQL (không cần MySQL):

```sh
php database/tests/assemble.php
# Sau khi import schema/seed vào DB test mới, xem hướng dẫn SQL chung:
php database/tests/integrated.php --database=hrm17_integrated_test
```

Từ `final-frontend`:

```sh
npm test
npm run build
# Cần API PHP/DB phát triển đang chạy, đã nhập announcements.sql:
npm run test:php
```

Test HTTP chỉ tạo/sửa/xóa bản ghi announcement của chính test. Không chạy lên DB thật.

Kiểm thử riêng SQL C dùng fixture trong DB trống tên bắt đầu `hrm17_c_test`; kiểm tra bản tổng thật dùng DB mới tên bắt đầu `hrm17_integrated_test`. Xem hướng dẫn tương ứng. Chưa đóng Issues chỉ vì có code: còn review của Mạnh và xác nhận chạy trên máy cả ba.

## Tài liệu gốc

- [Phân công và checkpoint của thầy](docs/de-bai/assigne_list.md).
- [Đặc tả HRM](docs/de-bai/No5_quan_ly_nhan_su_hrm.md).
- [HTML tham khảo giao diện](docs/de-bai/No5_quan_ly_nhan_su_hrm.html).
- [Bảng phân công nhóm](docs/phan-cong.md).

T2 chỉ hoàn thành các phần ghi T2; T4/T5 triển khai sau theo bảng thầy. Mọi PR phần C do Mạnh/A review, chưa tự merge vào `main`.
