# Phần B — No8 Danh sách nhân viên cơ bản (Issue #17)

Phụ trách: Hiencaothanhha. Review: congtri2103. Phạm vi T2: HR xem danh sách nhân viên của công ty mình. Bộ lọc phòng ban, chức danh, kỹ năng, trạng thái, thêm, sửa, xóa, hồ sơ và email mời để T4/T5.

## Endpoint `final-api/app/controller/employee.php`

Chỉ HR đang hoạt động (`require_hr()` của A, đọc lại DB mỗi request): chưa đăng nhập 401; Admin, nhân viên, session sai công ty, HR bị khóa hoặc chưa kích hoạt 403. `company_id` luôn lấy từ session. Chỉ `GET` (method khác 405). Tham số lạ, kể cả `company_id`, `department_id`, `status`, bị 422.

`GET /app/controller/employee.php?q=&page=&per_page=`: `q` tìm gần đúng theo mã, tên, email hoặc số điện thoại (mã không phân biệt hoa thường; `%` và `_` là ký tự thường), `per_page` chỉ 10 hoặc 20 (mặc định 10). Sắp xếp ID giảm dần. Danh sách gồm cả nhân viên đang làm và đã nghỉ việc (bộ lọc trạng thái mặc định "Đang làm" của đặc tả để T4).

Mỗi dòng trong `data.items[]` có đúng các khóa:

`id, code, name, department_id, department_name, job_title, job_title_label, level, level_label, contract_type, contract_label, skills[], join_date, status, status_label`

`data.pagination` gồm `page, per_page, total, total_pages`. Không trả `password`, `password_token`, `token_expired`, `last_login`, email, số điện thoại, ngày sinh hay ảnh; câu truy vấn liệt kê cột rõ ràng, không dùng `SELECT *`.

## Danh mục mã (`final-api/app/common/define.php`)

Theo đặc tả, danh mục lưu bằng mã cố định trong code, DB chỉ lưu số. Nhãn tiếng Việt chỉ nằm ở file này; Vue hiển thị nhãn do API trả, không lặp lại bảng mã.

| Danh mục | Mã |
|---|---|
| Chức danh | 1 Developer, 2 Tester / QA, 3 BA, 4 PM, 5 Designer, 6 DevOps, 7 HR, 8 Kế toán, 9 Khác |
| Cấp bậc | 1 Intern, 2 Fresher, 3 Junior, 4 Middle, 5 Senior, 6 Lead, 7 Manager |
| Hợp đồng | 1 Thử việc, 2 Chính thức, 3 Part-time, 4 Freelance |
| Trạng thái | 1 Đang làm, 2 Đã nghỉ việc |

Mã không có trong danh mục hiển thị "—". Kỹ năng lấy từ bảng `skills` (theo `sort_order`), một truy vấn riêng cho cả trang để tránh N+1; `employee_skills` không có `company_id` nên chỉ dùng ID đã lọc theo công ty.

## Màn hình Vue

`final-frontend/src/views/EmployeeView.vue`, mở bằng `http://127.0.0.1:5173/#/hr/employees` sau khi HR đăng nhập (nút "Nhân viên" ở trang chủ HR hoặc thanh điều hướng trong màn HR). `App.vue` chỉ hiển thị màn này cho vai trò HR đã đăng nhập; khi API trả 401/403 (hết phiên, HR bị khóa) màn phát sự kiện `session-lost` để `App.vue` đưa về form đăng nhập kèm thông báo. Có ô từ khóa, chọn 10/20 dòng, phân trang, "Số nhân viên tìm thấy", STT nối tiếp qua trang; cột Mã, Họ và tên, Phòng ban, Chức danh, Cấp bậc, Kỹ năng, Hợp đồng, Ngày vào làm, Trạng thái; trạng thái đang tải, rỗng, lỗi có nút Thử lại. Bảng rộng hơn khung 860 px của trang nên cuộn ngang trong khung bảng. Chưa có cột Thao tác, link sang màn Sửa hay bộ lọc (T4).

## Kiểm thử

Từ thư mục gốc, DB mới tên bắt đầu `hrm17_b_test`, import SQL tổng rồi chạy:

```sh
mysql -u root -e "CREATE DATABASE hrm17_b_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root hrm17_b_test < database/schema.sql
mysql -u root hrm17_b_test < database/seed.sql
cd final-api
php tests/test_employee.php --database=hrm17_b_test
cd ../final-frontend
npm test
```

`test_employee.php` dùng schema và seed thật, tự bật `php -S` với `tests/employee_router.php` (router chỉ dùng cho test) và dọn dữ liệu tạm khi xong. Cần PHP có extension curl. Phủ: đối chiếu với SQL chung (mỗi công ty 18 nhân viên, 17 đang làm và 1 đã nghỉ việc, ID giảm dần, từng dòng khớp DB về mã, tên, phòng ban đúng công ty, ngày vào làm, nhãn danh mục, tổng số kỹ năng khớp `employee_skills`), NV0017 và NV0018, danh sách khóa trả về (không lộ cột nhạy cảm), email và mã trùng giữa hai công ty, tham số `company_id` giả, tìm kiếm, phân trang, method sai, Origin lạ, phân quyền (chưa đăng nhập, Admin, nhân viên, session sai công ty, HR bị khóa với session cũ, chưa kích hoạt), công ty chưa có nhân viên, nhân viên không có kỹ năng. Thử đảo logic (bỏ điều kiện công ty, thêm cột token, đổi nhãn, đổi thứ tự, cho phép `company_id`, bỏ kiểm tra vai trò HR) thì test báo lỗi.

Kết quả trên máy B (PHP 8.2.12, MariaDB 10.4.32, Node 26.14.0, Vue 3.5.47): `test_employee.php` 285 kiểm tra đạt; `npm test` 23/23; `npm run build` đạt. Thử trong Edge (DevTools Protocol) với HR hai công ty: 18 nhân viên mỗi công ty, 2 trang rồi 20 dòng/trang, STT nối tiếp, tìm kiếm, trạng thái rỗng, nhãn và kỹ năng khớp DB, Admin/nhân viên bị chặn, chưa đăng nhập và PHP tắt hiện lỗi rõ ràng. Sau khi #24 vào `main`, luồng được thử lại với đăng nhập thật từ form (xem phần bên dưới).

Chưa kiểm chứng trên PHP 8.6.x và MySQL 8 / MariaDB 10.6+ theo yêu cầu của thầy.

## Tích hợp với đăng nhập (#24), khung trang chủ (#28) và màn Phòng ban (#16)

Màn Nhân viên nằm trong khung của A (`AppHeader`, `roleShell.js`) cùng Phòng ban và Bảng công: đường dẫn `#/hr/employees` thuộc nhóm `#/hr/*` nên chỉ HR vào được; Admin/Nhân viên mở thì thấy màn "Không có quyền truy cập (403)". Thanh "Về trang chủ HR / Phòng ban / Nhân viên / Bảng công" nằm trong màn; đăng xuất dùng menu header. Thử bằng đăng nhập thật từ form (Edge headless, CSRF và cookie thật):

- Chưa đăng nhập mở `#/hr/employees`: hiện form đăng nhập, không lộ dữ liệu (đăng nhập xong vào trang chủ vai trò, theo luồng của A).
- HR công ty 1: 18 nhân viên, 10 dòng, NV0018 "Đã nghỉ việc" ở đầu danh sách; chuyển qua lại Phòng ban/Nhân viên/Bảng công cùng một phiên; tải lại trang giữ phiên và màn.
- HR bị khóa giữa chừng (đổi `users.status` trong DB rồi bấm Tìm kiếm): API trả 403, màn tự về form đăng nhập kèm thông báo.
- HR công ty 2 thấy 18 nhân viên công ty 2; Nhân viên/Admin mở `#/hr/employees` thấy màn 403 và gọi thẳng API bị 403.

PR này xây trên #25: khi #25 được merge, phần trùng sẽ biến mất khỏi diff của PR này.

## No8 đủ bộ lọc, nối sửa và xóa (Issue #41, B5)

### Bộ lọc `GET employee.php`
| Tham số | Ý nghĩa | Ghi chú |
|---|---|---|
| `q` | Từ khóa: mã, tên, email, số điện thoại | `LIKE`, `%`/`_` là ký tự thường |
| `department_id` | Phòng ban | Phòng ban công ty khác/không tồn tại → danh sách rỗng, không lộ dữ liệu |
| `job_title` | Chức danh 1–9 | Ngoài danh mục → 422 |
| `skills` | Mã kỹ năng cách nhau dấu phẩy | Ít nhất một kỹ năng (`EXISTS … IN`), mã lạ → 422, tối đa 20 |
| `status` | `1`, `2` hoặc `1,2` | **Không gửi = Đang làm**; gửi rỗng = không lọc trạng thái; giá trị khác → 422 |
| `resource=filters` | Danh mục cho bộ lọc | Phòng ban của công ty, kỹ năng, chức danh, trạng thái |

Hành vi T2 thay đổi duy nhất: danh sách mặc định không còn hiện NV đã nghỉ việc (đặc tả: mặc định chọn Đang làm); gửi `status=1,2` để lấy cả hai. Phân trang, STT, số đếm giữ nguyên và đếm theo bộ lọc.

### Xóa `DELETE employee.php` (JSON `{id}`)
- Một transaction: khóa dòng nhân viên `FOR UPDATE` (kèm `company_id` từ phiên) → có chấm công hoặc đơn nghỉ phép thì dừng → đặt `departments.manager_id = NULL` nếu đang là trưởng phòng → xóa `employee_skills` → xóa `employees`.
- ID không thuộc công ty/sai định dạng → 404; có chấm công/nghỉ phép → 409 "Nhân viên đã có dữ liệu chấm công / nghỉ phép, không thể xóa. Hãy chuyển trạng thái Đã nghỉ việc."; khóa ngoại 1451 do dữ liệu chen vào cũng trả 409.
- File avatar của nhân viên bị xóa chưa được dọn ở PR này (upload dùng chung nằm ở PR #48); sẽ nối khi hai PR cùng vào `main`.

### Vue
`EmployeeView.vue`: bộ lọc (từ khóa, phòng ban, chức danh, kỹ năng nhiều lựa chọn, trạng thái nhiều lựa chọn, nút Đặt lại), tên và nút **Sửa** dẫn tới `#/hr/employee-edit?id=N` (màn No10 do Issue #42), nút **Xóa** hiện hộp xác nhận trước khi gọi API. Đổi trang/số dòng giữ bộ lọc đã áp dụng.

Kiểm thử: `php tests/test_employee.php --database=hrm17_b_test` (379 kiểm tra: từng bộ lọc đối chiếu SQL, tổ hợp, tenant, xóa/chặn/trưởng phòng/401/403/CSRF), `node --test tests/*.test.js`, và duyệt thật bằng Edge headless (21 mục: lọc, tổ hợp, Đặt lại, hủy/xác nhận xóa, trưởng phòng, chặn xóa, HR bị khóa). PHP 8.2.12 / MariaDB 10.4.32; chưa chạy trên PHP 8.6.x / MySQL 8.
