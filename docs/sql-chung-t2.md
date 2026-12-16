# SQL chung T2 — nhóm 17, đề No5

**Cập nhật 16/12/2026:** SQL chung đã được Mạnh review/merge qua #21. Bản main `f30990a` đã kiểm tra lại bằng PHP 8.6.0/Node 26.14.0 LTS/MariaDB 11.7.2 trên máy Trí: 4.539 kiểm tra SQL tổng, 1.120 dòng công đạt. Mạnh/Hiền đã bổ sung xác nhận môi trường đạt, import và demo ở #5/#19; xem [biên bản](chot-t2.md). [Hồ sơ hiện tại](checkpoint-t2.md), [báo cáo kiểm thử](ket-qua-kiem-thu-t2.md). Các kết quả cũ dưới đây là lịch sử.


Trí (C) tập hợp SQL; Mạnh (A) review. Liên quan #1–#5. Bản này chỉ chuẩn bị database dùng chung và cách kiểm tra T2, chưa triển khai thao tác nghiệp vụ T4/T5.

## Nguồn và thứ tự

Hai file `database/schema.sql`, `database/seed.sql` được sinh bằng `database/assemble.php` từ SQL thật đã bàn giao:

1. B: `parts/b_organization.sql`, `parts/b_organization_seed.sql` (PR #13).
2. A: `parts/a_accounts.sql`, `parts/a_accounts_seed.sql` (PR #12).
3. C: `parts/c_attendances.sql`, `parts/c_attendances_seed.sql` (PR #11).

Đường dẫn thành phần tính từ `database/`. Không dùng fixture trong `final-api/tests/fixtures`. Schema giải quyết vòng phòng ban/trưởng phòng trong phần B trước khi tạo A/C. Seed tổng bao một transaction, nhập B → A → C, dùng múi giờ `+07:00`.

## Import lần đầu

Từ thư mục gốc repo, dùng **database phát triển mới/trống**. Nếu `final_course` đã có dữ liệu, chọn tên khác và đổi giá trị cấu hình DB trên máy mình. Không chạy lại schema hoặc seed lên DB đang dùng; không xóa DB cũ để thử.

```sh
mysql -u root -p -e "CREATE DATABASE final_course CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p final_course < database/schema.sql
mysql -u root -p final_course < database/seed.sql
# Thêm API mẫu để bấm nút kiểm tra kết nối trong Vue hiện tại:
mysql -u root -p final_course < database/smoke/announcements.sql
```

Nếu lệnh nào báo lỗi, dừng và gửi lỗi vào PR/issue; không dùng `--force` để bỏ qua. `schema.sql` chứa DDL, không đảm bảo rollback khi import lỗi; chọn DB trống khác sau khi sửa, không tiếp tục nhập chồng.

Giữ logic bộ khung thầy. Chỉ chỉnh các giá trị host/port/database/user/password trong `final-api/app/common/db.php` trên máy mình nếu cần; không commit credential thật. Cách chạy PHP/Vue và kiểm tra luồng Vue → PHP → DB: [README](../README.md#chạy-dự-án-trên-máy-từng-thành-viên).

## Dữ liệu mẫu

| Bảng | Số dòng sau import |
|---|---:|
| companies | 2 |
| departments | 8 |
| employees | 36 |
| skills | 11 |
| employee_skills | 58 |
| admins | 1 |
| users (HR) | 2 |
| attendances | Phụ thuộc ngày import và lịch công ty |

- Công ty: `techviet` ID 1; `novasoft` ID 2. HR được tra theo code công ty, không dựa thứ tự insert.
- Phòng ban: 11–14 và 21–24; nhân viên: 101–118 và 201–218. Chi tiết trong [bàn giao B](phan-b-t2.md).
- Có 16 NV đang làm/đã đặt mật khẩu mỗi công ty; NV0017 chưa đặt mật khẩu, NV0018 đã nghỉ. Công mẫu chỉ lấy NV đang làm và có mật khẩu.
- Công từ đầu tháng trước đến hết hôm qua, theo ngày chạy seed ở `+07:00`, không trước ngày vào làm. TechViet làm T2–T6, nghỉ trưa 12–13h; NovaSoft làm T2–T7, không nghỉ trưa. Có đúng giờ, muộn, sớm và thiếu giờ ra.
- Ngày kiểm tra 09/12/2026: công từ 01/11 đến 08/12/2026. Khi import ngày khác, số dòng và khoảng ngày thay đổi.

## Tài khoản demo

Chỉ dùng trên môi trường phát triển. Đây là tài khoản có trong seed; kiểm tra hash không đồng nghĩa luồng đăng nhập Vue/PHP của A đã hoàn thành.

| Vai trò | Tên đăng nhập/email | Mã công ty nếu là NV | Mật khẩu |
|---|---|---|---|
| Admin | `admin001` | — | `AdminDemo@123` |
| HR TechViet | `hr1@company1.demo` | — | `HrDemo@123` |
| HR NovaSoft | `hr2@company2.demo` | — | `Hr2Demo@123` |
| NV TechViet | `nv0002@techviet.example.com` | `techviet` | `Demo@12345` |
| NV NovaSoft | `nv0002@novasoft.example.com` | `novasoft` | `Demo@12345` |

Không dùng NV0017/NV0018 làm tài khoản đăng nhập thành công. Mạnh chịu trách nhiệm nối đăng nhập/đăng xuất và quyền server theo các issue T2 của A; Hiền review phần A.

## Kiểm tra bản tổng thật

Tạo DB **test riêng mới**, import hai file tổng, rồi chạy kiểm tra ngay trong cùng ngày. Script chỉ chấp nhận tiền tố tên DB `hrm17_integrated_test`, không tạo schema, không xóa DB và không dùng fixture. Dữ liệu phải giữ nguyên seed mới để đối chiếu số lượng và lịch.

```sh
mysql -u root -p -e "CREATE DATABASE hrm17_integrated_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p hrm17_integrated_test < database/schema.sql
mysql -u root -p hrm17_integrated_test < database/seed.sql
php database/tests/integrated.php --database=hrm17_integrated_test
```

Script mặc định `127.0.0.1:3306`, root/password rỗng. Nếu máy khác, cấu hình `HRM_TEST_HOST`, `HRM_TEST_PORT`, `HRM_TEST_USER`, `HRM_TEST_PASSWORD` trong môi trường local trước khi chạy; có thể dùng `HRM_TEST_SOCKET` thay host/port. Mật khẩu phải khớp DB test, không commit vào repo. Các phép thử UPDATE/INSERT kiểm tra ràng buộc đều rollback, không giữ thay đổi.

Kiểm tra gồm số dòng, hash mật khẩu thật của A/B bằng `password_verify()`, HR đúng công ty, phòng ban/trưởng phòng, từng ngày công và phút công tính độc lập theo lịch/nghỉ trưa. Có thử từ chối công sai công ty, HR sửa khác công ty, thiếu lý do, giờ ra qua ngày và trùng ngày công. Đây là kiểm tra DB, chưa thay kiểm tra phân quyền qua API thật.

Kết quả chạy ngày 09/12/2026 trên MariaDB **11.7.2**, PHP **8.3.33** qua socket riêng:

- Import schema và seed trên DB trống đạt; đủ 8 bảng HRM trong bản tổng.
- **3.835 kiểm tra đạt**, **944 dòng công**: TechViet 432, NovaSoft 512; 140 dòng muộn, 82 sớm, 42 thiếu giờ ra, 694 đúng giờ. Muộn/sớm có thể chồng nhau.
- Import seed lần hai báo trùng khóa, dữ liệu cả 8 bảng giữ nguyên; không ghi đè.
- Thêm `smoke/announcements.sql` cùng DB thành công để dùng API mẫu.
- Ghép lại vào thư mục trống cho kết quả trùng byte hai file tổng; 34 test công cụ ghép SQL đạt.
- 5 file PHP bộ khung thầy và 6 file SQL thành phần không đổi trong lần ghép này.

Yêu cầu phiên bản của thầy vẫn là PHP **8.6.x (8.6.0)**, Vue **3.5.x (3.5.47)**, Node **26.x LTS (26.14.0)** theo `assigne_list.md`. Kết quả MariaDB/PHP trên chỉ xác nhận môi trường đã chạy; chưa kiểm chứng bản tổng thật này trên MySQL 8, MariaDB 10.6 hay PHP 8.6 và chưa xác nhận thay máy Mạnh/Hiền. Vue/PHP/DB có kiểm thử riêng ở [bàn giao C](phan-c-t2.md), cần mỗi người tự chạy theo README.

## Ghép lại khi sửa file thành phần

Không chỉnh tay bản tổng. Sau khi chủ phần sửa SQL và nhóm review, xuất vào thư mục trống mới rồi xem diff trước khi thay hai file tổng:

```sh
mkdir sql-output
php database/assemble.php --b-schema=database/parts/b_organization.sql --a-schema=database/parts/a_accounts.sql --b-seed=database/parts/b_organization_seed.sql --a-seed=database/parts/a_accounts_seed.sql --out-dir=sql-output
git diff --no-index database/schema.sql sql-output/schema.sql
git diff --no-index database/seed.sql sql-output/seed.sql
```

`git diff --no-index` trả mã 1 khi có khác biệt. Sau khi đã xem diff và đồng ý cập nhật, copy `sql-output/schema.sql`, `sql-output/seed.sql` vào `database/`, bỏ thư mục đầu ra tạm khỏi commit và chạy lại import trên DB test mới. Công cụ từ chối ghi đè file tổng đã có SQL.

## Cả ba xác nhận trước khi đóng #4/#5

- [x] Mạnh: đã xác nhận import #4, môi trường đạt #5 và demo lại PHP 8.6 #19; [nguồn tổng hợp](chot-t2.md).
- [x] Hiền: đã xác nhận import/test phần B và demo trên PHP 8.6/MariaDB 11.4.5 trong #5; [nguồn tổng hợp](chot-t2.md).
- [x] Trí: kiểm tra SQL tổng thật và công mẫu trên MariaDB/PHP riêng như kết quả trên.
- [x] Trí: PHP 8.6.0/Node 26.14.0 LTS/Vue 3.5.47/MariaDB 11.7.2, 80 ca App trên main đạt; báo cáo ngày 16/12.
- [x] Mạnh review PR ghép SQL của C; bản tổng đã merge qua #21.

Mẫu xác nhận trong issue: **Tên — PHP/Node/Vue/MySQL hoặc MariaDB phiên bản… — import SQL: đạt/lỗi… — kiểm tra phần mình… — Vue → PHP → DB: đạt/lỗi…**. Chưa tick thay người khác và chưa đóng issue chỉ vì đã có code.
