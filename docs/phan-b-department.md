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

Cùng mã ở hai công ty được phép. Trùng mã do hai request gần như đồng thời được DB chặn bằng `UNIQUE (company_id, code)` (MySQL 1062) và vẫn trả lỗi theo trường `code`. Test mô phỏng tranh chấp này bằng hai kết nối DB riêng (`php -S` xử lý từng request một nên không chạy song song thật).

## Màn hình Vue

`final-frontend/src/views/DepartmentView.vue`, mở bằng `http://127.0.0.1:5173/#/hr/departments` sau khi HR đăng nhập (hoặc bấm "Mở màn Phòng ban" ở trang chủ HR). `App.vue` chỉ hiển thị màn này cho vai trò HR đã đăng nhập: chưa đăng nhập thì hiện form đăng nhập, Admin/nhân viên không thấy màn. Khi API trả 401/403 (hết phiên, HR bị khóa) màn phát sự kiện `session-lost` để `App.vue` đưa về form đăng nhập kèm thông báo. Có ô từ khóa, chọn 10/20 dòng, phân trang, "Số phòng ban tìm thấy", STT nối tiếp qua trang, trưởng phòng rỗng hiển thị "—". Form thêm hiển thị ngay trên trang (đặc tả ghi popup là nâng cao nên chưa làm), lỗi dưới từng ô, lưu xong đọc lại danh sách từ DB. Có trạng thái đang tải, rỗng, lỗi và nút Thử lại. Không có dữ liệu phòng ban viết cứng.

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

`test_department.php` dùng schema và seed thật, tự bật `php -S` với `tests/department_router.php` (router chỉ dùng cho test, từ chối nếu không có `HRM_TEST_DB`) và dọn dữ liệu tạm khi xong. Cần PHP có extension curl. Phủ: lọc theo công ty, sắp xếp, tìm kiếm và ký tự `%` `_`, phân trang, danh sách trưởng phòng, mọi điều kiện validate (kể cả kiểu dữ liệu sai và độ dài đa byte), trưởng phòng khác công ty/đã nghỉ việc, `company_id` và `id` giả từ client, cùng mã ở hai công ty, công ty chưa có nhân viên, gửi dồn và tranh chấp hai kết nối cùng mã, phân quyền (chưa đăng nhập, admin, nhân viên, session sai công ty, HR bị khóa), CSRF, Origin lạ, method và định dạng sai.

Kết quả trên máy B (PHP 8.2.12, MariaDB 10.4.32, Node 26.14.0, Vue 3.5.47): `test_department.php` 131 kiểm tra đạt; `npm test` 24/24; `npm run build` đạt. Thử trong Edge (DevTools Protocol) với HR hai công ty: danh sách, tìm kiếm, trạng thái rỗng, lỗi từng ô, thêm hợp lệ có trưởng phòng, phân trang (STT nối tiếp), cùng mã `HR` ở công ty 2, Admin/nhân viên bị chặn, chưa đăng nhập và PHP tắt hiện lỗi rõ ràng. Sau khi #24 vào `main`, luồng được thử lại với đăng nhập thật từ form (xem phần Tích hợp với đăng nhập bên dưới).

Chưa kiểm chứng trên PHP 8.6.x và MySQL 8 / MariaDB 10.6+ theo yêu cầu của thầy.

## Tích hợp với đăng nhập (#24) và khung trang chủ (#28)

Màn Phòng ban nằm trong khung của A (`AppHeader`, `roleShell.js`): đường dẫn `#/hr/departments` thuộc nhóm `#/hr/*` nên chỉ HR vào được; Admin/Nhân viên mở thì thấy màn "Không có quyền truy cập (403)" của khung. Trang chủ HR có nút "Phòng ban"; trong màn có thanh "Về trang chủ HR / Phòng ban / Bảng công"; đăng xuất dùng menu header. Thử bằng đăng nhập thật từ form (Edge headless, CSRF và cookie thật):

- Chưa đăng nhập mở `#/hr/departments`: hiện form đăng nhập, không lộ dữ liệu (đăng nhập xong vào trang chủ vai trò, theo luồng của A).
- HR công ty 1 thêm phòng ban với CSRF thật, tải lại trang vẫn giữ phiên và màn; HR công ty 2 chỉ thấy phòng ban công ty 2.
- HR bị khóa giữa chừng (đổi `users.status` trong DB rồi bấm Tìm kiếm): API trả 403, màn tự về form đăng nhập kèm thông báo "Phiên làm việc đã kết thúc hoặc tài khoản đã bị khóa…".
- Nhân viên/Admin mở `#/hr/departments` thấy màn 403 của khung và không tải dữ liệu; gọi thẳng API đều 403.


## Sửa phòng ban (Issue #35, B3)

Theo đặc tả No7, sửa dùng chung popup với thêm mới (không có màn riêng, không có bước xác nhận).

| Việc | Gọi | Kết quả |
|---|---|---|
| Điền sẵn form | `GET department.php?id=N` | 200 bản ghi; ID sai định dạng hoặc thuộc công ty khác → 404 "Phòng ban không tồn tại." |
| Lưu | `PUT department.php` JSON `{id, code, name, manager_id, description}` | 200 "Đã lưu phòng ban {tên}."; lỗi từng ô → 422 |

- `company_id` luôn lấy từ phiên; `company_id` trong body bị bỏ qua. `UPDATE ... WHERE id = :id AND company_id = :cid`.
- Mã không được trùng phòng ban **khác** cùng công ty (giữ nguyên mã của chính nó vẫn hợp lệ); cùng mã ở công ty khác được phép. UNIQUE `(company_id, code)` là chốt cuối khi hai người sửa đồng thời.
- Trưởng phòng nếu chọn phải là nhân viên đang làm (`status = 1`) của công ty HR. Nếu trưởng phòng hiện tại đã nghỉ việc, HR phải chọn người khác hoặc bỏ trống trước khi lưu.
- Admin/nhân viên → 403, chưa đăng nhập → 401, thiếu CSRF → 403, PUT kèm tham số URL → 400.
- Sau khi lưu, danh sách tải lại từ DB và giữ từ khóa/trang đang xem. Tìm kiếm, phân trang, thêm mới T2 giữ nguyên.

Kiểm thử: `php tests/test_department.php --database=hrm17_b_test` (218 kiểm tra, gồm mục 14 cho Sửa) và `node --test tests/*.test.js`. Chạy trên PHP 8.2.12 / MariaDB 10.4.32; chưa chạy trên PHP 8.6.x / MariaDB 10.6+ / MySQL 8.

## T5 — Popup thêm/sửa phòng ban (Issue #77, nâng cao)

Giao diện dùng lại popup `<dialog>` của #65 (`DepartmentView.vue`) với API #60 (`POST` thêm, `PUT` sửa, `GET ?id=` đọc lại, `GET ?resource=managers` danh sách trưởng phòng). Không cần đổi mã nguồn: phần nghiệm thu được xác minh bằng E2E trên trình duyệt thật.

**E2E Edge headless 24/24** (`VITE_EXTENDED_API` mặc định, DB import `schema.sql` + `seed.sql`, HR công ty 1 `hr1@company1.demo`, HR công ty 2 `hr2@company2.demo`):
- Thêm mới mở popup ngay trên danh sách (hash không đổi), form trống; danh sách trưởng phòng chỉ có NV công ty mình (101–118 / 201–218).
- Hủy và phím Esc: đóng popup, số dòng `departments` không đổi; mở lại thì form trống (không giữ dữ liệu gõ dở).
- Thêm hợp lệ: đóng popup, thông báo "Đã lưu phòng ban …", danh sách đọc lại từ DB, DB có đúng `company_id`, `manager_id`.
- Lỗi nhập: trùng mã → lỗi dưới ô mã, popup còn mở, giữ nguyên tên/mô tả đã gõ; thiếu mã → "Hãy nhập mã phòng ban."; trưởng phòng là NV công ty khác (giả mạo giá trị ô chọn) → "Trưởng phòng không hợp lệ.", không tạo bản ghi.
- Sửa: mở popup điền sẵn dữ liệu đọc từ DB (mã, tên, trưởng phòng, mô tả); Esc khi đang sửa không ghi; mở lại hiện dữ liệu DB chứ không phải dữ liệu gõ dở; lưu xong danh sách cập nhật, **giữ từ khóa tìm kiếm**; sửa sang mã phòng khác cùng công ty → lỗi, popup còn mở, DB không đổi.
- Hai công ty: HR2 không thấy phòng ban của công ty 1; mã `QA1` được dùng ở cả hai công ty (mã duy nhất theo công ty); sửa ở công ty 2 không đổi công ty 1; HR2 gửi `PUT` với ID phòng ban công ty 1 → 404 và dữ liệu nguyên vẹn.
- Không có lỗi JavaScript trên trang.

API: `php tests/test_department.php` 218 PASS (gồm trưởng phòng ngoài công ty, công ty chưa có NV, sửa sang mã trùng, PUT ID công ty khác).

Giới hạn: PHP 8.2.12 / MariaDB 10.4.32, Node 26.14.0, Edge headless; chưa chạy PHP 8.6/MySQL 8. Gói `@fontsource`, `@lucide/vue`, `exceljs` được giả lập cục bộ vì máy không có npm (không commit). Kịch bản E2E chạy tay bằng CDP, chưa đưa vào `npm test`.
