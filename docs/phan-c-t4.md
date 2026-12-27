# Phần C tuần 3–4

## #31 — SQL và thời gian

Chạy `php database/tests/assemble.php` và `php final-api/tests/work-time.php`.
Ghép lại theo hướng dẫn SQL T2 với thư mục đầu ra trống. Import database/schema.sql rồi database/seed.sql vào DB test mới, sau đó chạy `php database/tests/integrated.php --database=hrm17_integrated_test` với biến HRM_TEST_* như T2. DB T2 đang dùng có thể thêm riêng database/parts/c_leave.sql một lần. Seed chỉ dùng trên DB demo mới.

Ngày làm việc là chuỗi ISO trong companies. Các hàm trong work_time.php nhận giờ H:i hoặc H:i:s cùng ngày, trả phút nguyên sau khi trừ giao nghỉ trưa. Quá ngưỡng muộn tính từ đầu ca. leave_days tính cả hai đầu mút. Mã loại, buổi và trạng thái trong define.php dùng chung cho Vue qua API. Khóa ghép công ty với nhân viên và HR ngăn tham chiếu chéo.

Ngày 27/12, PHP 8.6.0 và MariaDB 11.7.2 đạt 5695 kiểm tra import gồm 2 công ty, 36 NV, 1408 bản ghi công và đủ 4 trạng thái nghỉ mỗi công ty. Số kiểm tra thay đổi theo ngày import.

## #37 — Chấm công

Trang chủ NV và #/employee/attendance dùng GET attendance.php?view=mine với month tùy chọn. POST cùng đường dẫn nhận action check_in hoặc check_out, replace=true khi xác nhận cập nhật. Giờ và IP từ máy chủ. API GET của HR T2 vẫn giữ nguyên. Test c-t4.sh dùng 4 worker PHP, hai phiên NV thật cùng check-in cho một kết quả 200 và một 409. Test đổi ID, tháng tương lai, sai quyền, check-out thiếu giờ vào và xác nhận cập nhật đều đạt.

## #38 — Đăng ký nghỉ

#/employee/leave dùng GET leave.php?year=YYYY, POST confirm và create với leave_type, start_date, end_date, half_day, reason. PHP khóa dòng nhân viên và kiểm tra lại số dư, khoảng trùng trước khi lưu. Mail sau commit, lỗi trả mail_sent=false. Hai phiên tạo trùng nhận 200/409, hai buổi khác nhau được lưu, số dư trừ đúng một ngày. Đã kiểm tra trường hợp thiếu cấu hình SMTP.

## #43 — Bảng công

#/hr/attendances dùng GET hr_calendar.php với month, department, q, page. POST gửi employee_id, date, check_in, check_out (chuỗi trống nếu thiếu) và reason. Lưới và lịch sử dùng cùng WorkCalendar. Bản danh sách cũ ở #/hr/attendance-list. Đã thử sửa 08:40–17:00 với nghỉ trưa 60 phút, kết quả 440 phút, ký hiệu MS và ghi chú trên lịch sử NV. HR khác công ty bị chặn.

## #44 — Duyệt đơn

#/hr/leave dùng GET leave.php cho HR, mặc định status=1. Bộ lọc status là chuỗi mã ngăn cách bằng dấu phẩy, rỗng để lấy tất cả. POST approve hoặc reject gửi id và reject_reason khi từ chối. Số dư loại chính đơn đang xem. Hai phiên HR cùng duyệt chỉ một lần thành công. Đã kiểm tra lý do bắt buộc, trả lại phép khi từ chối, chặn sai công ty và đồng bộ ½P trên cả hai lịch. Nếu mail_sent=false, thông báo trực tiếp cho người nhận. Không duyệt hoặc gửi lại đơn để thử gửi thư.

## #30 — Kiểm thử tích hợp ngày 27/12/2026

Các nhánh kế tiếp nhau theo thứ tự issue-31 → issue-37 → issue-38 → issue-43 → issue-44 → issue-30. Mốc gốc origin/main dcc6549 có mail.php của #47. Các thay đổi route nằm ở App.vue và services/roleShell.js. Khi ghép #49 giữ cả màn danh sách T2, lưới tháng, cấu hình và duyệt nghỉ của HR.

### Chạy lại

- Dùng PHP 8.6 với pdo_mysql, mbstring, curl và Node 26.14.0. Trong final-frontend chạy npm test rồi npm run build.
- Kiểm tra SQL theo #31 trước khi chạy HTTP. Chuẩn bị một database MariaDB mới tên hrm17_integrated_test_ kèm hậu tố riêng cho **mỗi lần chạy**. Test HTTP thay đổi công, phép, trạng thái HR và nhân viên trong DB đó. Không dùng DB demo.
- Với image PHP CLI local có sẵn, truyền tên DB qua DB và thông tin kết nối test qua HRM_TEST_HOST, HRM_TEST_PORT, HRM_TEST_USER, HRM_TEST_PASSWORD. Chạy từ gốc dự án.

```sh
docker run --rm -e DB -e HRM_TEST_HOST -e HRM_TEST_PORT -e HRM_TEST_USER -e HRM_TEST_PASSWORD \
  -e SMTP_TEST=1 -v "$PWD/final-api:/api:ro" hrm17-t2-php:8.6.0 sh /api/tests/c-t4.sh
```

Bỏ -e SMTP_TEST=1 khi thử lỗi thiếu cấu hình thư. Cả hai chế độ chỉ dùng cấu hình tạm trong container. Test Chrome dùng attendance-login-http.mjs với tùy chọn trình duyệt như T2 trên DB mới. Đợt này chạy trực tiếp testAttendanceApp với PHP Docker trên bản sao tạm, đổi cổng Vite và CORS sang 5197 vì demo local chiếm 5173.

### Kết quả và việc còn lại

| Phạm vi | Kết quả local |
|---|---|
| Node 26.14.0 và Vue 3.5.47 | 36 test và build đạt |
| Chrome headless | 69 kiểm tra gồm đăng nhập, lưới, mở sửa công, danh sách duyệt, khối chấm công, lịch sử và form nghỉ |
| Hồi quy PHP | 27 test auth đạt, còn cảnh báo cookie CLI khi session.use_cookies tắt. 6349 kiểm tra dữ liệu công T2 đạt |
| PHP HTTP và MariaDB 11.7.2 | Chặn sai quyền, CSRF, khóa HR, nghỉ việc, khác công ty, hai phiên tạo đơn trùng, tranh số dư, check-in và duyệt cùng đơn |
| SMTP cục bộ | 6 thư qua máy chủ giả lập cho luồng tạo, duyệt và từ chối. Chưa có bằng chứng hộp thư thật |

Chưa chốt T4. Chờ review phần C của Mạnh, hợp nhất trên main, chạy luồng A/B đăng ký công ty → mời NV → đặt mật khẩu, xác nhận nhận email thật và xác nhận của ba thành viên. #48 còn lỗi phản hồi 413 trên PHP 8.6. Không có kết luận đã nộp bài.

### Ghép thử với cấu hình công ty

Nhánh local preview-t4 tại 5847278 ghép mã phần C f39b599 với PR #49 tại 499e042. Đã xử lý xung đột App.vue và roleShell.js trên nhánh này. Bản ghép qua 43 kiểm tra frontend, build và c-t4.sh với SMTP giả lập. Trên bản sao tạm của test Chrome, bổ sung thao tác NV0002 gửi đơn ngày 07/06/2027 rồi HR duyệt trên giao diện. Tổng 71 kiểm tra đạt, có thông báo đúng khi thiếu SMTP và đơn biến mất khỏi hàng chờ. Hai thao tác ghi này chỉ chạy trong DB tạm, không thêm vào bộ test trình duyệt T2 dùng lại. PR #48 chưa ghép.
