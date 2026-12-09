# Nhóm 17 — Đề No5: Quản lý nhân sự (HRM)

[GitHub](https://github.com/congtri2103/team_17_no_5) · Nhánh chính `main` · Nhánh phần chung C `feature/c-common-t2`.

| Thành viên | Phần phụ trách | Người review |
|---|---|---|
| phamducmanh-k69 | A — Tài khoản và phân quyền | Hiencaothanhha (B) |
| Hiencaothanhha | B — Tổ chức và hồ sơ nhân sự | congtri2103 (C) |
| congtri2103 | C — Chấm công và nghỉ phép | phamducmanh-k69 (A) |

## Phạm vi bản chuẩn bị của C

- [#3](https://github.com/congtri2103/team_17_no_5/issues/3): schema công và seed lấy nhân viên/cấu hình công ty từ DB.
- [#4](https://github.com/congtri2103/team_17_no_5/issues/4): công cụ tập hợp SQL; chờ SQL thật A/B để ghép bản tổng.
- [#5](https://github.com/congtri2103/team_17_no_5/issues/5): Vue chạy được, hướng dẫn môi trường và luồng Vue → PHP mẫu → MySQL.
- [#7](https://github.com/congtri2103/team_17_no_5/issues/7): lớp gọi API với cookie, JSON/FormData, lỗi validation và chỗ nối CSRF của A.

Giữ nguyên 5 file PHP bộ khung của thầy. Chưa triển khai API đăng nhập/quyền của A, header/upload của B, màn xem công No11 hoặc nghiệp vụ T4/T5. Bản cũ `feature/shared-foundation` local là nháp rộng hơn phạm vi, không được ghép nguyên vào phần C này.

## Chạy thử kết nối trước khi A/B bàn giao SQL

Yêu cầu trong `assigne_list.md`: **PHP 8.6.x (8.6.0), Vue 3.5.x (3.5.47), Node 26.x LTS (26.14.0)**. Vue đã khóa `3.5.47`. Cần MySQL 8+ hoặc MariaDB 10.6+, PHP `pdo_mysql` và `mbstring`. Phiên bản thực sự đã kiểm thử ghi trong [hướng dẫn phần C](docs/phan-c-t2.md); chưa thay yêu cầu của thầy.

```sh
git clone https://github.com/congtri2103/team_17_no_5.git
cd team_17_no_5
# Trước khi PR phần C được merge:
git switch feature/c-common-t2
```

### 1. MySQL và API mẫu

Dùng DB phát triển riêng. Nếu `final_course` chưa tồn tại:

```sh
mysql -u root -p -e "CREATE DATABASE final_course CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p final_course < database/smoke/announcements.sql
```

`announcements.sql` chỉ tạo bảng/dữ liệu cho API mẫu của giảng viên. Không nhập lại nếu bảng đã có, không xóa DB cũ. File `database/schema.sql` và `seed.sql` hiện chưa có SQL tổng vì đang chờ A/B.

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

Xem [docs/phan-c-t2.md](docs/phan-c-t2.md) để biết hợp đồng SQL với A/B, lệnh tập hợp SQL, cách gọi `apiRequest`, kiểm thử và các việc chờ bàn giao. SQL tổ chức/nhân sự của B và ID đã chốt: [docs/phan-b-t2.md](docs/phan-b-t2.md). Header Vue dùng chung (props, sự kiện, dữ liệu cần từ A): [docs/phan-b-header.md](docs/phan-b-header.md).

```text
team_17_no_5/
├── database/
│   ├── parts/b_organization.sql
│   ├── parts/b_organization_seed.sql
│   ├── parts/c_attendances.sql
│   ├── parts/c_attendances_seed.sql
│   ├── smoke/announcements.sql
│   ├── assemble.php
│   ├── sql_guard.php
│   ├── tests/assemble.php
│   ├── schema.sql                 # Chờ ghép SQL A/B/C
│   └── seed.sql                   # Chờ ghép dữ liệu A/B/C
├── final-api/                     # Bộ khung của thầy giữ nguyên
│   └── tests/                     # Fixture C chỉ để kiểm thử, không thay SQL A/B
├── final-frontend/
│   ├── src/services/api.js
│   ├── src/components/AppHeader.vue   # Header dùng chung (Issue #8)
│   ├── src/App.vue                # Chỉ màn kiểm tra kết nối
│   ├── tests/
│   ├── package.json
│   └── package-lock.json
└── docs/
```

## Kiểm tra

Từ thư mục gốc repo, kiểm tra công cụ ghép SQL (không cần MySQL):

```sh
php database/tests/assemble.php
```

Từ `final-frontend`:

```sh
npm test
npm run build
# Cần API PHP/DB phát triển đang chạy, đã nhập announcements.sql:
npm run test:php
```

Test HTTP chỉ tạo/sửa/xóa bản ghi announcement của chính test. Không chạy lên DB thật.

Kiểm thử SQL C dùng DB trống tên bắt đầu `hrm17_c_test`; xem hướng dẫn riêng. Chưa đóng Issues chỉ vì có code: còn review của Mạnh, SQL A/B thật và xác nhận chạy trên máy cả ba.

## Tài liệu gốc

- [Phân công và checkpoint của thầy](docs/de-bai/assigne_list.md).
- [Đặc tả HRM](docs/de-bai/No5_quan_ly_nhan_su_hrm.md).
- [HTML tham khảo giao diện](docs/de-bai/No5_quan_ly_nhan_su_hrm.html).
- [Bảng phân công nhóm](docs/phan-cong.md).

T2 chỉ hoàn thành các phần ghi T2; T4/T5 triển khai sau theo bảng thầy. Mọi PR phần C do Mạnh/A review, chưa tự merge vào `main`.
