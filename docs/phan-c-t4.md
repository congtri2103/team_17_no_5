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
