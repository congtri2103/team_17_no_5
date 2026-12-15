# C — HR xem công mẫu T2 (No11, Issue #18)

Phụ trách: congtri2103. Review: phamducmanh-k69. Căn cứ bảng No5 trong `docs/de-bai/assigne_list.md`: T2 xem dữ liệu công mẫu; lưới tháng/sửa công thuộc T4.

## Phạm vi

- `final-api/app/model/attendance.php`: truy vấn dữ liệu đã lưu, JOIN nhân viên và scope công ty trong cả COUNT và SELECT, phân trang ổn định.
- `final-api/app/controller/attendance.php`: GET dành riêng HR, dùng `require_hr()` của A, kiểm tra tháng/phân trang và trả JSON theo bộ khung thầy. Các request ghi trả 405.
- `final-frontend/src/views/AttendanceView.vue`: xem theo tháng, mặc định tháng hiện tại; bảng mã/tên NV, ngày, giờ vào/ra, phút muộn/sớm/làm việc. Có phân trang, nhãn thiếu giờ ra, tải/rỗng/lỗi và thử lại. Dữ liệu đọc qua `api.js`, không viết cứng bản ghi trên giao diện.
- `App.vue`: giữ form/trang chủ và các hàm phiên/đăng nhập/đăng xuất đã duyệt của A; HR mở `#/hr/attendances` bằng điều hướng, quay về đăng nhập khi API công trả 401/403. Admin/NV không mount màn công khi sửa hash.

Đây là bảng liệt kê bản ghi công, 20 bản ghi/trang. Chưa làm lưới nhân viên × ngày, phân trang theo nhân viên, bộ lọc phòng ban/từ khóa, tổng ngày công/nghỉ phép, sửa công, check-in/out, export CSV hay popup. Không viết lại 5 file PHP bộ khung, `auth.php` của A hoặc header của B.

## Phụ thuộc trước khi merge/nghiệm thu

1. **PR #20 của A đã merge:** nhánh C đã cập nhật auth chính thức từ `main`, dùng hợp đồng `require_hr(true, $pdo)`, không còn cần bản sao helper để thử.
2. **#14/#15 của A:** PR #24 đã được Hiền duyệt bản `05a9bba` và merge vào main `bd345ce`. Lần đồng bộ 15/12 giữ nguyên ba hàm restoreSession/handleLogin/handleLogout của A, thêm điều hướng HR và callback 401/403; đã kiểm tra luồng đăng nhập thật → bảng công. Màn C dùng cookie do A cấp, không có endpoint đăng nhập riêng.
3. **#8/PR #22 của B đã merge:** header chính thức có trên `main` và nhánh C; A gắn vào khung trang chủ, không nhúng trùng trong màn C.

`App.vue` đã gắn `AttendanceView` và xử lý `@auth-required` (401/403) để chuyển về luồng đăng nhập của A. Khi kiểm tra độc lập, component hiển thị lỗi quyền rõ ràng; mở URL bằng tài khoản Admin/NV hoặc chưa đăng nhập không lấy được dữ liệu.

## API

`GET /app/controller/attendance.php?month=2026-12&page=1&per_page=20`

- `month` tùy chọn, mặc định tháng hiện tại theo giờ server Asia/Ho_Chi_Minh; YYYY-MM hợp lệ, không sau tháng hiện tại.
- Dùng `pagination_params()` gốc: page dương, tối đa 1.000.000; per_page mặc định 20, tối đa 100.
- Không nhận `company_id`, `employee_id`, `id` hoặc tham số khác từ request (422). `company_id` chỉ lấy từ dữ liệu session đã được helper A kiểm chứng lại bằng DB.
- Chưa đăng nhập: 401; sai vai trò, sai công ty trong session hoặc HR bị khóa: 403; phiên HR bị khóa bị hủy nên request tiếp theo 401.
- HR1 chỉ nhận dữ liệu TechViet, HR2 chỉ nhận NovaSoft. JOIN nhân viên khớp cả `id` và `company_id`. Không trả email, mật khẩu hoặc nội dung sửa công.
- `data`: `{ month, company: { id, name }, items, pagination: { page, per_page, total, total_pages } }`.
- Mỗi item: `id`, `employee_id`, `employee_code`, `employee_name`, `work_date`, `check_in`, `check_out` (có thể null), `late_minutes`, `early_minutes`, `work_minutes`. ID/phút là số. Thời gian hiển thị theo chuỗi server, không đổi sang UTC.

## Kiểm thử HTTP có thể chạy lại

Dùng database **test mới/trống** có tiền tố `hrm17_c_attendance_test`; không dùng DB đang phát triển nghiệp vụ hoặc chứa dữ liệu cần giữ. Test khởi động PHP trên cổng loopback trống tự chọn, tạo router/cookie trong thư mục tạm, dọn tiến trình và router khi kết thúc. Router cấp session thử chỉ tồn tại ngoài repo, không phải endpoint đăng nhập sản phẩm.

Từ gốc repo, sau khi đã có helper auth của A:

```sh
mysql -u root -p -e "CREATE DATABASE hrm17_c_attendance_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p hrm17_c_attendance_test < database/schema.sql
mysql -u root -p hrm17_c_attendance_test < database/seed.sql
node final-api/tests/attendances-http.mjs --database=hrm17_c_attendance_test
```

Kết nối mặc định `127.0.0.1:3306`, root/password rỗng. Cấu hình local qua `HRM_TEST_HOST`, `HRM_TEST_PORT`, `HRM_TEST_USER`, `HRM_TEST_PASSWORD`, hoặc `HRM_TEST_SOCKET` nếu dùng socket. `HRM_TEST_PHP` cho phép chỉ định binary PHP. Không commit credential. Cần Node có fetch/getSetCookie (môi trường chạy thực tế Node 24.18.0); phiên bản thầy yêu cầu vẫn theo README.

Test chỉ đọc bản ghi công; tạm khóa/mở HR TechViet trong **DB test** để kiểm tra phiên bị thu hồi và khôi phục status=1 khi kết thúc. Không chạy trên dữ liệu nghiệp vụ thật. So sánh toàn bộ bản ghi API với DB ở hai tháng/hai công ty và xác nhận bảng công không đổi sau kiểm thử.

Auth đã được merge qua PR #20. Dùng file được Git theo dõi trên `main`/nhánh C đã cập nhật; không copy helper từ nhánh riêng của A hoặc chỉnh helper trong phần C.

## Kết quả ngày 09/12/2026

Đã chạy trong DB MariaDB **11.7.2** riêng, PHP **8.3.33**, Node **24.18.0**, Vue **3.5.47**. Helper auth lấy đúng commit **cc22ec534d268ee3eaa8abace08981e099a193aa** của PR #20, chỉ để kiểm tra tích hợp, không commit vào C.

- **10.474 kiểm tra HTTP đạt**, đối chiếu đủ **944 bản ghi công** tháng 11 và 12/2026, cả TechViet/NovaSoft; số dòng phụ thuộc ngày import seed.
- Chưa đăng nhập/Admin/NV/sai company trong session bị chặn; HR bị khóa 403 rồi 401; đổi tham số tenant/ID, tháng lỗi/tương lai và phân trang lỗi bị từ chối. Request ghi 405, CORS/OPTIONS đạt.
- 8 test API client đạt, `npm run build` đạt và thực sự biên dịch AttendanceView; PHP lint, Node syntax và diff sạch.
- Chrome headless với profile kiểm thử riêng: **38 kiểm tra giao diện đạt** tại CSS viewport 1100px và lặp lại **38 kiểm tra đạt** tại 500px. Kiểm tra dữ liệu thật, tháng, trang trước/sau, thiếu giờ ra, rỗng, 401/403, thử lại sau lỗi fetch và bảng cuộn trong khung. Lỗi kết nối ở bước UI được mô phỏng bằng fetch bị từ chối; các ca dữ liệu/quyền gọi PHP/DB thật.
- Đường dẫn `/#/hr/attendances` trong App đã thử bằng cookie HR qua router kiểm thử riêng. Chưa coi đây là luồng đăng nhập thật của A.

Chưa kiểm chứng: PHP 8.6/Node 26, MySQL 8/MariaDB 10.6 cho API mới, Firefox/Safari, trình đọc màn hình và đăng nhập thật qua màn A. Không suy ra kết quả môi trường khác từ test SQL trước đó.

## Cập nhật ngày 10/12/2026 — auth và header chính thức

- Đã đồng bộ `main` sau khi PR #20 và PR #22 merge (commit main `6bd1fe8`), giữ nguyên code auth/header do A/B phụ trách.
- Tạo DB test trống mới `hrm17_c_attendance_test_20261210`, import SQL tổng rồi chạy lại `attendances-http.mjs` bằng helper auth chính thức: **10.828 kiểm tra HTTP đạt**, đối chiếu **976 dòng công** tháng 11/12, gồm ngày công đến 09/12/2026. Khác số dòng ngày 09/12 là do seed tạo thêm ngày công theo ngày import.
- Môi trường: MariaDB 11.7.2, PHP 8.3.33, Node 24.18.0, Vue 3.5.47; đây chưa là xác nhận PHP 8.6/Node 26 theo yêu cầu thầy.
- Test chung sau khi có header: **17/17 đạt**, build Vite đạt; PHP lint, Node syntax và diff sạch. Các kết quả Chrome phía trên là lần chạy 09/12, không coi là đã thử đăng nhập qua PR #24.
- PR #24 vẫn chờ Hiền review. PR #23 giữ dạng draft, chưa merge hoặc tự đánh dấu đã tích hợp trang chủ/đăng nhập thật.

## Còn lại để hoàn thành #18

- [x] API đọc công và scope HR/công ty bằng helper A, thử được trên DB thật.
- [x] Màn xem dữ liệu thật, trạng thái tải/rỗng/lỗi, phân trang, đối chiếu phút công.
- [x] Thử quyền HR hai công ty, Admin/NV/chưa đăng nhập và khóa HR bằng session kiểm thử.
- [x] Hiền review lại PR #20 và helper A được merge; C đã test lại với helper chính thức.
- [x] Header PR #22 được review/merge và nhánh C đồng bộ main.
- [ ] A nối đăng nhập/trang chủ thật với màn C và chuyển về đăng nhập khi hết quyền.
- [ ] Mạnh review PR C, cả nhóm demo bằng đăng nhập thật trước khi merge/nghiệm thu.

## Kiểm thử endpoint đăng nhập thật ngày 11/12/2026

`final-api/tests/attendance-login-http.mjs` dùng **api.js thật** gọi endpoint PHP đăng nhập của A, sau đó gọi API công của C. Không có route cấp session giả. Script copy app vào webroot tạm, chỉ đổi giá trị cấu hình DB trong bản sao `db.php`, chạy PHP local rồi dọn toàn bộ bản sao/session/server khi xong. Bộ khung và auth trong repo giữ nguyên.

Sau khi endpoint No1 được merge, có thể chạy bằng DB test mới đã import SQL tổng:

```sh
HRM_TEST_HOST=127.0.0.1 HRM_TEST_PORT=3306 node final-api/tests/attendance-login-http.mjs --database=hrm17_c_attendance_test_login
```

Trước khi #24 merge, chỉ để kiểm thử kết nối trong bản làm việc riêng:

```sh
git show 3ff30c42f64a2b36da4c21d3e9298a9cc24d166e:final-api/app/controller/auth.php > /tmp/hrm17-auth-pr24.php
HRM_TEST_HOST=127.0.0.1 HRM_TEST_PORT=3306 node final-api/tests/attendance-login-http.mjs --database=hrm17_c_attendance_test_login --auth-controller=/tmp/hrm17-auth-pr24.php
```

Cần tạo DB có tiền tố `hrm17_c_attendance_test` và import `schema.sql`, `seed.sql` trước; các biến user/password/PHP tương tự bộ test công. Test này dùng **TCP**, không dùng `HRM_TEST_SOCKET`. Endpoint A cập nhật `last_login` nên chỉ dùng DB mẫu mới, không dùng DB cần giữ. Tên/mật khẩu demo lấy từ seed thật, không có endpoint đăng nhập mới của C.

Kết quả: **34 kiểm tra đạt** với API No1 ở commit `3ff30c4` (SHA256 file `8c6a7a6612690eec152cc3309830d5a72128dd5a7c102d9bf982a05f6693133b`). Phủ đăng nhập/khôi phục phiên HR hai công ty, xem công, token CSRF sai, lấy lại token, logout, chặn lại sau logout, Admin/NV không xem được công HR và sai mật khẩu. Xác nhận riêng phần client/endpoint; không giải quyết hoặc thay review lỗi đăng xuất UI của A.

Cùng ngày, bộ test công với auth chính thức đạt **11.180 kiểm tra**, **1.008 dòng công**; frontend **17/17** và build đạt. Môi trường PHP 8.3.33, MariaDB 11.7.2, Node 24.18.0, Vue 3.5.47. Source A chỉ nằm trong bản sao test đã dọn, không nằm trong commit C. [Hồ sơ/checklist T2](checkpoint-t2.md) ghi phần đã bàn giao và phần cả nhóm còn chờ.

PR #23 chuyển Ready for review để Mạnh review code C độc lập trong lúc A sửa #24. Giữ #18 mở: chưa merge/nghiệm thu trước khi A được duyệt, nối đường đi từ trang chủ HR và chạy demo thật. Không tự duyệt phần C thay Mạnh hoặc bỏ yêu cầu review A của Hiền.


## Đồng bộ main sau PR #24 — 15/12/2026

- Giải quyết xung đột duy nhất ở `App.vue`, giữ nguyên logic A đã được Hiền duyệt; không thay 5 file PHP bộ khung, helper auth, endpoint A hoặc SQL.
- HR có điều hướng Trang chủ/Bảng công và đăng xuất ngay khi đang xem công. Admin/NV sửa hash vẫn ở khung trang chủ của vai trò mình; API tiếp tục chặn phía server.
- Bản ghép đạt **12.060 kiểm tra API công / 1.088 dòng công**, **34 kiểm tra qua endpoint đăng nhập thật**, **56 kiểm tra App thật bằng Chrome**, **20 kiểm thử frontend**, build, PHP lint và **34 kiểm tra SQL guard/CLI**.
- Ca Chrome dùng lại fixture PR #26, điều chỉnh theo nút đăng xuất hiện tại và thêm lỗi mạng/sai CSRF trên App thật: giữ phiên/bảng công, hiển thị lỗi, lấy lại token và thử lại thành công. Chỉ ca callback 403 giao diện và lỗi mạng được mô phỏng; vai trò/tenant, login/logout và 401 dùng PHP/DB thật.
- Bộ kiểm thử giao diện nằm ở `final-frontend/tests/attendance-app.html` và `attendance-browser.mjs`. Chạy lại với DB test mới đã import SQL bằng lệnh dưới. Profile/server/webroot test được dọn tự động; không dùng dữ liệu phát triển.

```sh
HRM_TEST_PORT=33317 node final-api/tests/attendance-login-http.mjs \
  --database=hrm17_c_attendance_test_merge23 \
  --browser="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" \
  --artifacts-dir=/private/tmp/hrm17-pr23-merge-ui
```

Môi trường lần này: PHP 8.3.33, MariaDB 11.7.2, Node 24.18.0, Vue 3.5.47; chưa chứng minh các phiên bản yêu cầu khác của thầy. PR #26 vẫn là bản nháp ghép header, phải đồng bộ main mới trước khi dùng; không dùng lại handleLogout cũ trong bản nháp đó. Kết quả này không thay nghiệm thu T2 toàn nhóm hoặc xác nhận phần B/môi trường.
