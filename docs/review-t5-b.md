# Review phần B và tích hợp T5 — #73

Đã đồng bộ với main 80b67bc sau khi #65 và các PR T4 được ghép. PR #80 dựa trên #79 (95e0829). Phần cập nhật email nhân viên và xử lý lỗi khi xóa ảnh HR giữ theo main.

## Kết quả sau đồng bộ

- 70/70 kiểm thử Vue, build thành công. Cấu hình mặc định bật VITE_REQUESTS_API và VITE_CSV_API. Nếu dùng tệp .env cũ, bỏ hai dòng đặt false hoặc đổi thành true rồi khởi động lại Vite.
- 34 kiểm tra HTTP và 80 kiểm tra Chrome cho Admin, HR và nhân viên. Dùng cổng 5179 trong bản sao kiểm thử, dữ liệu chấm công mẫu lấy mốc 16/01/2027 để đủ trang. Dữ liệu nghỉ phép vẫn theo ngày thực.
- PHP 8.6 và MariaDB tạm, 9 kiểm tra quản lý tài khoản công ty và 346 kiểm tra biểu mẫu nhân viên. Bộ c-t4.sh đạt các luồng #69, #70, #73 và #78 với SMTP giả lập.

## Đối chiếu các PR nguồn

| PR và commit đã đọc | Kết quả và việc cần đối chiếu |
|---|---|
| #48 4a5d9c1 | PHP 8.6 có thể trả HTML 413 trước khi chạy router. Test kiểm tra mã 413 và lỗi trường avatar hoặc thông báo post_max_size từ PHP. #65 xử lý mã 413. Đã thống nhất tên profile hr_avatar khi đăng ký và xóa tài khoản. |
| #49 5011e3e | Test cấu hình đạt. Sửa nội suy biến trong thông báo kiểm thử giờ nghỉ. |
| #60 06beae1 | API hỗ trợ thêm và sửa. Dùng popup từ #65, bỏ nút xóa phòng ban vì API không có DELETE. |
| #61 705ecf9 | Xóa nhân viên phải gỡ liên kết trưởng phòng, chặn khi có công hoặc phép. Bản ghép dọn ảnh sau khi commit. |
| #62 bdaa2ff và #63 75563e3 | Khi gửi lại lời mời, chỉ ghi token nếu email vẫn là địa chỉ định gửi. Khi sửa, so lại email sau khi khóa dòng nhân viên để vô hiệu hóa link cũ. Cần kiểm tra thêm hai HR đổi email và gửi lại đồng thời trên bản cuối. |
| #64 fcf0b16 | Hướng dẫn cũ ghi DB trống và thiếu Admin. Các test B ngoài upload cần import schema và seed mới cho từng lần chạy. Seed có admin001. |

## Kết quả trước khi đồng bộ và cách chạy lại

- PHP 8.6, MariaDB 11.7.2. Các bộ B đạt 87 kiểm tra upload, 168 cấu hình, 218 phòng ban, 379 danh sách và 340 biểu mẫu nhân viên.
- Các bộ A đạt 4 kiểm tra đăng ký và kích hoạt, 6 đặt mật khẩu, 3 quên mật khẩu, 6 quản lý tài khoản.
- Trong container PHP tạm, mount final-api tại /api. Trỏ HRM_TEST_HOST, HRM_TEST_PORT, HRM_TEST_USER, HRM_TEST_PASSWORD tới MariaDB thử nghiệm. Dùng DB tên bắt đầu hrm17_integrated_test_ vừa import schema.sql và seed.sql. Chạy `SMTP_TEST=1 sh /api/tests/c-t4.sh`. Bộ test **ghi dữ liệu** và thay đổi trạng thái tài khoản trong DB thử nghiệm.
- Luồng #73 đọc link từ thư SMTP giả lập, kiểm tra kích hoạt và đặt mật khẩu, tạo phòng ban, mời nhân viên, chấm công, xin nghỉ nửa ngày, duyệt và đối chiếu số dư với bảng công. Các ca khác kiểm tra quyền, hai công ty, ngày không làm việc, đơn trùng, vượt phép, tranh chấp và CSV.
- Chạy `npm test` và `npm run build` trong final-frontend. Bản tích hợp bật các API T4 mặc định. VITE_PROFILE_API chỉ bật khi có cả hai nhánh nghiệp vụ của profile.php (#67, #68). No15 và CSV dùng được độc lập.

## Giới hạn

Đã nhận email thật trên bản T4. Chưa kiểm tra thư thật của luồng hủy đơn trên bản T5. Chờ tích hợp hồ sơ HR và nhân viên trước khi bật VITE_PROFILE_API và nghiệm thu lại với A/B.
