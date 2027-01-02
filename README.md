# HRM 17 · Quản lý nhân sự đa công ty

[![Vue T5 · 68/68 kiểm thử đạt](https://img.shields.io/badge/Vue%20T5-68%2F68-2ea44f?logo=vuedotjs&logoColor=white)](docs/checkpoint-t5.md)
[![Chrome T5 · 79/79 kiểm tra đạt](https://img.shields.io/badge/Chrome%20T5-79%2F79-2ea44f?logo=googlechrome&logoColor=white)](docs/checkpoint-t5.md)
[![Milestone T5](https://img.shields.io/badge/milestone-T5-e97635)](https://github.com/congtri2103/team_17_no_5/milestone/3)

![PHP 8.6](https://img.shields.io/badge/PHP-8.6-15566b?logo=php&logoColor=white)
![Vue 3.5](https://img.shields.io/badge/Vue-3.5-15566b?logo=vuedotjs&logoColor=white)
![Vite 8.4](https://img.shields.io/badge/Vite-8.4-15566b?logo=vite&logoColor=white)
![Node.js 26](https://img.shields.io/badge/Node.js-26-15566b?logo=nodedotjs&logoColor=white)
![MySQL 8+](https://img.shields.io/badge/MySQL-8%2B-15566b?logo=mysql&logoColor=white)
![MariaDB 10.6+](https://img.shields.io/badge/MariaDB-10.6%2B-15566b?logo=mariadb&logoColor=white)

**HRM 17** giúp mỗi công ty quản lý hồ sơ nhân viên, chấm công và nghỉ phép trên cùng một hệ thống. Nhân viên có thể ghi giờ vào ra, gửi đơn và theo dõi số ngày phép còn lại. HR duyệt đơn, điều chỉnh giờ công và xuất bảng công tháng sang CSV hoặc Excel.

[Cài đặt và chạy](docs/checkpoint-t5.md#cài-và-chạy-bản-thử) · [Tài khoản demo và kết quả T5](docs/checkpoint-t5.md) · [Kiểm thử tích hợp](docs/review-t5-b.md) · [Đặc tả HRM](docs/de-bai/No5_quan_ly_nhan_su_hrm.md)

## Nhóm 17 · Đề No5

[Hồ sơ và checklist T2](docs/checkpoint-t2.md): A/B/C đã merge đủ No1/No7/No8/No11, demo tự động trên main đạt. [Luồng demo](docs/demo-t2.md) · [Kết quả kiểm thử](docs/ket-qua-kiem-thu-t2.md) · [Xác nhận môi trường từng máy](docs/xac-nhan-moi-truong-t2.md).

[Bàn giao tích hợp C T2](docs/phan-c-integration-t2.md): No1 #24 và công mẫu #23 đã merge. Khung/header #28 của A đã merge; PR #26 đã merge phần tích hợp C; #25/#27 đã merge Phòng ban/Nhân viên.

| Thành viên | Phần phụ trách | Người review |
|---|---|---|
| Phạm Đức Mạnh | A — Tài khoản và phân quyền | Hiencaothanhha (B) |
| Cao Ngọc Thanh Hiền | B — Tổ chức và hồ sơ nhân sự | congtri2103 (C) |
| Nguyễn Công Trí | C — Chấm công và nghỉ phép | phamducmanh-k69 (A) |

Ngày 16/12, **hồ sơ T2 đã chốt**: main bàn giao `71ecb46`, cả ba đã có xác nhận môi trường/import/demo. Trí dùng PHP 8.6.0/Node 26.14.0 LTS/Vue 3.5.47/MariaDB 11.7.2; Mạnh dùng MySQL 8.0.43, Hiền dùng MariaDB 11.4.5 cùng PHP 8.6.0. [Biên bản và lưu ý kiểm thử](docs/chot-t2.md) giữ nguồn của từng máy và các hạn chế còn tồn tại.

## Phần C trong hai tuần đầu

- [#3](https://github.com/congtri2103/team_17_no_5/issues/3): schema công và seed lấy nhân viên/cấu hình công ty từ DB.
- [#4](https://github.com/congtri2103/team_17_no_5/issues/4): SQL thật A/B/C đã review/merge qua #21, có kiểm tra import và tài khoản mẫu; cả ba đã xác nhận tại #4/#5/#19.
- [#5](https://github.com/congtri2103/team_17_no_5/issues/5): Vue chạy được, hướng dẫn môi trường và luồng Vue → PHP mẫu → MySQL.
- [#7](https://github.com/congtri2103/team_17_no_5/issues/7): API client đã review/merge qua #11; cookie/CSRF đã kiểm tra qua No1 thật của A.

No11 HR xem công mẫu đã merge qua [PR #23](https://github.com/congtri2103/team_17_no_5/pull/23), dùng đăng nhập/phân quyền chính thức của A. Giữ nguyên 5 file PHP bộ khung của thầy. Header/khung ba vai trò #28 của A và phần B #25/#27 đã merge; phần C không làm thêm check-in/out, sửa công, nghỉ phép hoặc nghiệp vụ T4/T5. Nhánh cũ `feature/shared-foundation` là bản nháp rộng hơn phạm vi, không ghép nguyên vào T2.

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

Xem [hướng dẫn SQL chung T2](docs/sql-chung-t2.md) để biết tài khoản demo, ID, tháng công, cách ghép lại SQL và xác nhận trên từng máy. Tài khoản mẫu để đăng nhập No1 của A và demo C có trong [hồ sơ T2](docs/checkpoint-t2.md#tài-khoản-demo).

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

Mở **http://127.0.0.1:5173**, đăng nhập HR TechViet bằng `hr1@company1.demo` / `HrDemo@123`, để trống Mã công ty. Chọn **Bảng công** để đọc dữ liệu thật qua Vue → PHP → DB. HR NovaSoft dùng `hr2@company2.demo` / `Hr2Demo@123`; chỉ thấy công ty mình. Nút kiểm tra kết nối của bản khung cũ đã được thay bằng form No1.

Backend mặc định `http://127.0.0.1:8000`. Nếu cần đổi, copy `final-frontend/.env.example` thành `.env.local` rồi sửa `VITE_API_BASE_URL`, khởi động lại Vite. Dùng cùng hostname cho PHP/Vue để cookie phiên hoạt động. CORS gốc cho cổng Vue 5173, Vite dùng strictPort để không tự chuyển cổng.

## SQL phần C và tích hợp API

Màn HR xem công mẫu T2 (Issue #18): [bàn giao No11](docs/phan-c-no11-t2.md), đường dẫn `/#/hr/attendances`. Auth và No1 đã có trên main qua #20/#24; #23 đã ghép đường đi và callback hết phiên. Khung/header của A đã merge qua #28; bản đồng bộ component/test C theo #26. API chỉ đọc công mẫu T2.

Xem [docs/phan-c-t2.md](docs/phan-c-t2.md) để biết hợp đồng SQL với A/B, cách gọi `apiRequest`, kiểm thử và các việc chờ bàn giao. Chi tiết SQL của từng phần: [A](docs/phan-a-t2.md), [B](docs/phan-b-t2.md), [bản tổng A/B/C](docs/sql-chung-t2.md). Header Vue dùng chung: [docs/phan-b-header.md](docs/phan-b-header.md). Danh sách nhân viên cơ bản (No8): [docs/phan-b-employee.md](docs/phan-b-employee.md). Upload avatar dùng chung (Issue #10): [docs/phan-b-upload.md](docs/phan-b-upload.md). Danh sách và thêm phòng ban (No7): [docs/phan-b-department.md](docs/phan-b-department.md). Cấu hình công ty (No6): [docs/phan-b-company-config.md](docs/phan-b-company-config.md). Thêm/sửa nhân viên và gửi email mời (No9/No10): [docs/phan-b-employee-form.md](docs/phan-b-employee-form.md).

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
│   ├── src/App.vue                # Form No1 + trang chủ + đường vào công T2, màn Phòng ban và Nhân viên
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

Kiểm thử riêng SQL C dùng fixture trong DB trống tên bắt đầu `hrm17_c_test`; kiểm tra bản tổng thật dùng DB mới tên bắt đầu `hrm17_integrated_test`. Xem hướng dẫn tương ứng. Review/merge và bằng chứng phần C xem [checklist T2](docs/checkpoint-t2.md). Xác nhận môi trường/demo của cả ba và việc chốt #4/#5/#19 được tổng hợp tại [biên bản T2](docs/chot-t2.md).

## Tài liệu gốc

- [Phân công và checkpoint của thầy](docs/de-bai/assigne_list.md).
- [Đặc tả HRM](docs/de-bai/No5_quan_ly_nhan_su_hrm.md).
- [HTML tham khảo giao diện](docs/de-bai/No5_quan_ly_nhan_su_hrm.html).
- [Bảng phân công nhóm](docs/phan-cong.md).

T2 chỉ hoàn thành các phần ghi T2; T4/T5 triển khai sau theo bảng thầy. Review theo A review C, B review A, C review B; các chức năng đã merge và xác nhận từng máy còn thiếu được ghi rõ trong checklist T2.

