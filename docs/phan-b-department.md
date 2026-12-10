# Phần B — No7 Danh sách và thêm phòng ban (Issue #16)

Phụ trách: Hiencaothanhha. Review: congtri2103. Phạm vi T2: HR xem danh sách và thêm phòng ban của công ty mình. Sửa/xóa phòng ban và popup để T4/T5.

## Endpoint `final-api/app/controller/department.php`

Chỉ HR đang hoạt động (`require_hr()` của A, đọc lại DB mỗi request). Admin, nhân viên bị 403; chưa đăng nhập 401. `company_id` luôn lấy từ session, không nhận từ URL hay body (trường lạ như `company_id`, `id` bị bỏ qua; tham số lạ trên URL của GET bị 422, của POST bị 400). Method khác GET/POST trả 405.

| Yêu cầu | Tham số | Kết quả |
|---|---|---|
| `GET /app/controller/department.php` | `q` (mã hoặc tên, LIKE, không phân biệt hoa thường), `page`, `per_page` (chỉ 10 hoặc 20, mặc định 10) | `data.items[]` gồm `id, code, name, description, manager_id, manager_name, employee_count` (chỉ đếm NV `status = 1`), `data.pagination {page, per_page, total, total_pages}`. Sắp xếp ID giảm dần. |
| `GET ...?resource=managers` | — | `data.items[] {id, code, name}`: nhân viên đang làm của công ty, để chọn trưởng phòng. Không trả email hay mật khẩu. |
| `POST` (JSON, header `X-CSRF-Token`) | `code, name, manager_id?, description?` | 201, `data` là phòng ban vừa tạo, `message` = "Đã lưu phòng ban {tên}." |

Kiểm tra dữ liệu (lỗi 422, `errors` theo từng trường, thông báo theo đặc tả No7):

| Trường | Điều kiện | Thông báo |
|---|---|---|
| `code` | bắt buộc; tối đa 10 ký tự; chỉ `A-Z0-9` (không tự đổi chữ thường); không trùng trong công ty | Hãy nhập mã phòng ban. / Không nhập quá 10 ký tự. / Mã chỉ gồm chữ in hoa và số. / Mã phòng ban đã tồn tại. |
| `name` | bắt buộc; tối đa 100 ký tự | Hãy nhập tên phòng ban. / Không nhập quá 100 ký tự. |
| `manager_id` | không bắt buộc (`null` hoặc rỗng = chưa chọn); nếu có phải là nhân viên `status = 1` cùng công ty | Trưởng phòng không hợp lệ. |
| `description` | không bắt buộc; tối đa 500 ký tự; rỗng lưu `NULL` | Không nhập quá 500 ký tự. |

Cùng mã ở hai công ty được phép. Trùng mã do hai request đồng thời được DB chặn bằng `UNIQUE (company_id, code)` (MySQL 1062) và vẫn trả lỗi theo trường `code`.

## Màn hình Vue

`final-frontend/src/views/DepartmentView.vue`, mở bằng `http://127.0.0.1:5173/#/departments` (điểm mở trong `App.vue`; A gắn vào khung trang chủ HR ở Issue #15). Có ô từ khóa, chọn 10/20 dòng, phân trang, "Số phòng ban tìm thấy", STT nối tiếp qua trang, trưởng phòng rỗng hiển thị "—". Form thêm hiển thị ngay trên trang (đặc tả ghi popup là nâng cao nên chưa làm), lỗi dưới từng ô, lưu xong đọc lại danh sách từ DB. Có trạng thái đang tải, rỗng, lỗi và nút Thử lại. Không có dữ liệu phòng ban viết cứng.

## Kiểm thử

Từ thư mục gốc, DB mới tên bắt đầu `hrm17_b_test`, import SQL tổng rồi chạy:

```sh
mysql -u root -e "CREATE DATABASE hrm17_b_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root hrm17_b_test < database/schema.sql
mysql -u root hrm17_b_test < database/seed.sql
cd final-api
php tests/test_department.php --database=hrm17_b_test
cd ../final-frontend
npm test
```

`test_department.php` dùng schema và seed thật, tự bật `php -S` với `tests/department_router.php` (router chỉ dùng cho test, từ chối nếu không có `HRM_TEST_DB`) và dọn dữ liệu tạm khi xong. Cần PHP có extension curl. Phủ: lọc theo công ty, sắp xếp, tìm kiếm và ký tự `%` `_`, phân trang, danh sách trưởng phòng, mọi điều kiện validate (kể cả kiểu dữ liệu sai và độ dài đa byte), trưởng phòng khác công ty/đã nghỉ việc, `company_id` và `id` giả từ client, cùng mã ở hai công ty, công ty chưa có nhân viên, thêm đồng thời cùng mã, phân quyền (chưa đăng nhập, admin, nhân viên, session sai công ty, HR bị khóa), CSRF, Origin lạ, method và định dạng sai.

Kết quả trên máy B (PHP 8.2.12, MariaDB 10.4.32, Node 26.14.0, Vue 3.5.47): `test_department.php` 131 kiểm tra đạt; `npm test` 24/24; `npm run build` đạt. Thử trong Edge (DevTools Protocol) với HR hai công ty: danh sách, tìm kiếm, trạng thái rỗng, lỗi từng ô, thêm hợp lệ có trưởng phòng, phân trang (STT nối tiếp), cùng mã `HR` ở công ty 2, Admin/nhân viên bị chặn, chưa đăng nhập và PHP tắt hiện lỗi rõ ràng. Lúc thử trình duyệt, #24 (đăng nhập thật) chưa merge nên phiên HR được tạo bằng một endpoint tạm nằm ngoài repo; cần thử lại luồng đăng nhập thật sau khi #24 vào `main`.

Chưa kiểm chứng trên PHP 8.6.x và MySQL 8 / MariaDB 10.6+ theo yêu cầu của thầy.
