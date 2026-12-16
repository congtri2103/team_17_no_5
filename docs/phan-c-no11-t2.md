# C — HR xem công mẫu T2 (No11, Issue #18)

**Cập nhật 16/12:** #23/#24/#25/#26/#27/#28 đã merge; main `f30990a` đã kiểm chứng bằng PHP 8.6.0/Node 26.14.0 LTS/Vue 3.5.47/MariaDB 11.7.2. Kết quả mới: 12.414 API công, 34 No1, 35 frontend/build và 80 ca demo App đủ T2 đạt. Mạnh/Hiền đã có xác nhận môi trường/import/demo, Mạnh đã demo lại sau nâng PHP; xem [biên bản chốt T2](chot-t2.md). [Kết quả chung](ket-qua-kiem-thu-t2.md), [hồ sơ hiện tại](checkpoint-t2.md). Các kết quả ngày 15/12 bên dưới là lịch sử.

Phụ trách: `congtri2103`. Review: `phamducmanh-k69`. Căn cứ No11 trong [assigne_list.md](de-bai/assigne_list.md): T2 xem dữ liệu công mẫu; lưới tháng/sửa công thuộc T4.

## Trạng thái bàn giao ngày 15/12/2026

PR #23 đã merge vào main `94031499ac819df6ed1db31c3118a4b7bf63dafc`; Mạnh đã Approve code C tại `5e686c3`. No1 đã được Hiền duyệt và merge qua #24. Chức năng C và đường đăng nhập → bảng công T2 đã bàn giao.

PR #26 đồng bộ main, sửa DOM component C, cập nhật test và chốt hồ sơ; không ghép lại header/handler cũ. Header/khung mới của A ở #28 đã merge. Phần B, môi trường từng máy và demo main đầy đủ còn theo #4/#5/#19; xem [hồ sơ T2](checkpoint-t2.md).

## Phạm vi mã nguồn

- `app/model/attendance.php`: truy vấn công JOIN nhân viên và scope công ty trong cả COUNT/SELECT/JOIN, phân trang ổn định.
- `app/controller/attendance.php`: GET chỉ HR, dùng `require_hr(true, $pdo)` chính thức của A, validate tháng/trang, JSON theo khung thầy. Request ghi trả 405.
- `AttendanceView.vue`: bảng bản ghi công theo tháng, mặc định tháng hiện tại; 20 dòng/trang. Ngày/giờ/phút lấy từ DB; có nhãn thiếu giờ ra và trạng thái tải/rỗng/lỗi/thử lại.
- `App.vue`: giữ các hàm restoreSession/handleLogin/handleLogout đã duyệt của A; HR mở `#/hr/attendances`, 401/403 về đăng nhập. Admin/NV sửa hash không mount màn công; server kiểm tra quyền độc lập.

Không sửa 5 file PHP bộ khung của thầy, helper auth hoặc endpoint A; không triển khai header thay A/B. Chưa làm lưới nhân viên × ngày, phân trang theo nhân viên, lọc phòng ban/từ khóa, tổng ngày công/nghỉ phép, check-in/out, sửa công, CSV hoặc popup T4/T5.

## Hợp đồng API

`GET /app/controller/attendance.php?month=2026-12&page=1&per_page=20`

- `month` tùy chọn, mặc định tháng hiện tại theo giờ server Asia/Ho_Chi_Minh; YYYY-MM hợp lệ, không sau tháng hiện tại.
- Dùng `pagination_params()` gốc: page dương, tối đa 1.000.000; per_page mặc định 20, tối đa 100.
- Không nhận company_id/employee_id/id hoặc tham số ngoài hợp đồng từ request (422). Công ty chỉ lấy từ session đã được auth kiểm chứng lại bằng DB.
- Chưa đăng nhập 401; sai vai trò/công ty trong session hoặc HR bị khóa 403. Phiên HR bị khóa bị hủy nên request sau 401.
- HR1 chỉ nhận TechViet, HR2 chỉ nhận NovaSoft; JOIN nhân viên khớp cả id và company_id. Không trả email/mật khẩu hoặc dữ liệu chỉnh sửa công.
- `data`: `{ month, company: { id, name }, items, pagination: { page, per_page, total, total_pages } }`.
- Item: `id, employee_id, employee_code, employee_name, work_date, check_in, check_out, late_minutes, early_minutes, work_minutes`. ID/phút là số, check_out có thể null. Ngày/giờ hiển thị theo chuỗi server, không đổi UTC.

## Chạy kiểm thử

Dùng DB **test mới/trống**, không dùng dữ liệu cần giữ. Từ gốc repo:

```sh
mysql -u root -p -e "CREATE DATABASE hrm17_c_attendance_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p hrm17_c_attendance_test < database/schema.sql
mysql -u root -p hrm17_c_attendance_test < database/seed.sql
cd final-frontend
npm ci
npm test
npm run build
cd ..
php database/tests/assemble.php
node final-api/tests/attendances-http.mjs --database=hrm17_c_attendance_test
node final-api/tests/attendance-login-http.mjs --database=hrm17_c_attendance_test
# Tùy chọn Chrome/Edge riêng; cổng 5173 cần trống:
node final-api/tests/attendance-login-http.mjs --database=hrm17_c_attendance_test \
  --browser="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" \
  --artifacts-dir=/private/tmp/hrm17-c-ui
```

DB mặc định 127.0.0.1:3306, root/password rỗng. Nếu khác, đặt `HRM_TEST_HOST`, `HRM_TEST_PORT`, `HRM_TEST_USER`, `HRM_TEST_PASSWORD`; PHP bằng `HRM_TEST_PHP`. Không commit cấu hình/mật khẩu thật. Bộ HTTP quyền cũng hỗ trợ `HRM_TEST_SOCKET`; bộ No1 dùng host/port để thay giá trị cấu hình trong bản sao webroot tạm.

`attendances-http.mjs` dùng router/session thử riêng để kiểm tra quyền và đối chiếu SQL từng dòng; tạm khóa/mở HR trong DB test và khôi phục khi xong. `attendance-login-http.mjs` dùng endpoint No1 chính thức đã có trong repo và api.js thật, không cấp phiên giả. Bộ UI nhập tài khoản vào form No1 thật. Server/session/profile/bản sao webroot được dọn; db.php gốc giữ nguyên.

## Kiểm chứng trên source main đối chiếu

Ngày 15/12/2026, SQL tổng mới: 2 công ty, 36 NV, **1.088 dòng công**. Số dòng phụ thuộc ngày import, không dùng số cố định này làm yêu cầu dữ liệu về sau.

| Kiểm tra | Kết quả |
|---|---|
| API công / đối chiếu SQL thật | 12.060 kiểm tra đạt |
| api.js → No1 PHP thật → công C | 34 kiểm tra đạt |
| UI bổ sung trên App thật | 67 kiểm tra đạt |
| Frontend/build nhánh C sau đồng bộ #28 | 22/22 và build đạt |
| SQL guard/CLI | 34 kiểm tra đạt |

Ca UI bổ sung: HR1/HR2, mở công từ trang chủ, tháng trước, phân trang, thiếu giờ ra, tháng rỗng, lỗi tải/Thử lại, khôi phục phiên bằng remount sau xóa token client, logout đúng/sai CSRF/lỗi mạng, hết phiên thật, khóa HR trực tiếp trong DB khiến UI về đăng nhập sau 403 và request kế tiếp 401; Admin/NV bị chặn. Chỉ lỗi mạng được mô phỏng trong lần bổ sung này; không giả response 403 cho ca khóa HR.

Fixture UI trong repo có 65 kiểm tra (ca mapping 403 mô phỏng), còn fixture kiểm tra bổ sung và ảnh/DOM lưu ngoài repo ở `/private/tmp/hrm17-c-t2-main28-lock-ui-20261215`. Không coi artifact local là file đã nộp lên GitHub. Có thể demo lại ca khóa HR bằng DB test theo luồng bên dưới. Không tuyên bố đã thử mọi chế độ reload của trình duyệt.

Môi trường: PHP 8.3.33/MariaDB 11.7.2/Node 24.18.0/Vue 3.5.47. Chưa xác nhận PHP 8.6/Node 26 theo thầy, MySQL 8/MariaDB 10.6 và các trình duyệt khác. Bằng chứng cũ trước khi ghép No1 nằm trong lịch sử PR #23; không dùng kết quả router cấp phiên thử để thay demo đăng nhập thật.

## Luồng demo phần C

1. Chạy PHP/Vue theo README trên DB mẫu riêng. Đăng nhập HR1, để trống Mã công ty; vào **Bảng công**, đối chiếu mã/tên/ngày/giờ/phút với DB TechViet.
2. Chọn tháng hiện tại/tháng trước, đổi trang tới dòng thiếu giờ ra; chọn tháng trước khi có dữ liệu để thấy trạng thái rỗng.
3. Ngắt API khi xem công: hiện lỗi và không giữ bảng cũ; bật lại, bấm Thử lại để đọc DB. Lỗi logout phải giữ phiên/khung cũ và báo thử lại.
4. Đăng xuất, đăng nhập HR2: chỉ thấy NovaSoft. Admin/NV không có menu công HR; gọi thẳng endpoint vẫn 403. Sửa tenant/ID trong request bị 422.
5. Trên **DB test**, khóa HR đang xem công, bấm Xem: 403 và về form đăng nhập; gọi lại endpoint 401. Mở khóa lại dữ liệu test khi kết thúc. Không chạy ca khóa trên tài khoản/dữ liệu đang sử dụng thực tế.

Không tự ghi rằng Mạnh/Hiền đã demo trên máy riêng. Các xác nhận này tiếp tục trong #5/#19.
