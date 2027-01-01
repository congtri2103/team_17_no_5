# Review phần B và tích hợp T5 — #73

Bản ghép dùng Vue từ #65, No15 từ 75249c6, No11 từ 00995fd, PHP phần A từ #56–#59 và phần B từ #60, #64 (bao gồm mã #48, #49, #61–#63). Những thay đổi dưới đây nằm trên nhánh tích hợp. Các PR gốc vẫn cần chủ nhánh và người review đối chiếu trước khi merge.

| PR và commit đã đọc | Kết quả và việc cần đối chiếu |
|---|---|
| #48 4a5d9c1 | PHP 8.6 có thể trả HTML 413 trước khi chạy router. Test kiểm tra mã 413 và lỗi trường avatar hoặc thông báo post_max_size từ PHP. #65 xử lý mã 413. Đã thống nhất tên profile hr_avatar khi đăng ký và xóa tài khoản. |
| #49 5011e3e | Test cấu hình đạt. Sửa nội suy biến trong thông báo kiểm thử giờ nghỉ. |
| #60 06beae1 | API hỗ trợ thêm và sửa. Dùng popup từ #65, bỏ nút xóa phòng ban vì API không có DELETE. |
| #61 705ecf9 | Xóa nhân viên phải gỡ liên kết trưởng phòng, chặn khi có công hoặc phép. Bản ghép dọn ảnh sau khi commit. |
| #62 bdaa2ff và #63 75563e3 | Khi gửi lại lời mời, chỉ ghi token nếu email vẫn là địa chỉ định gửi. Khi sửa, so lại email sau khi khóa dòng nhân viên để vô hiệu hóa link cũ. Cần kiểm tra thêm hai HR đổi email và gửi lại đồng thời trên bản cuối. |
| #64 fcf0b16 | Hướng dẫn cũ ghi DB trống và thiếu Admin. Các test B ngoài upload cần import schema và seed mới cho từng lần chạy. Seed có admin001. |

## Kiểm tra trên bản ghép

- PHP 8.6, MariaDB 11.7.2. Các bộ B đạt 87 kiểm tra upload, 168 cấu hình, 218 phòng ban, 379 danh sách và 340 biểu mẫu nhân viên.
- Các bộ A đạt 4 kiểm tra đăng ký và kích hoạt, 6 đặt mật khẩu, 3 quên mật khẩu, 6 quản lý tài khoản.
- Trong container PHP tạm, mount final-api tại /api. Trỏ HRM_TEST_HOST, HRM_TEST_PORT, HRM_TEST_USER, HRM_TEST_PASSWORD tới MariaDB thử nghiệm. Dùng DB tên bắt đầu hrm17_integrated_test_ vừa import schema.sql và seed.sql. Chạy `SMTP_TEST=1 sh /api/tests/c-t4.sh`. Bộ test **ghi dữ liệu** và thay đổi trạng thái tài khoản trong DB thử nghiệm.
- Luồng #73 đọc link từ thư SMTP giả lập, kiểm tra kích hoạt và đặt mật khẩu, tạo phòng ban, mời nhân viên, chấm công, xin nghỉ nửa ngày, duyệt và đối chiếu số dư với bảng công. Các ca khác kiểm tra quyền, hai công ty, ngày không làm việc, đơn trùng, vượt phép, tranh chấp và CSV.
- Chạy `npm test` và `npm run build` trong final-frontend. Bản tích hợp bật các API T4 mặc định. VITE_PROFILE_API chỉ bật khi có cả hai nhánh nghiệp vụ của profile.php (#67, #68). No15 và CSV dùng được độc lập.

## Giới hạn

Chưa có bằng chứng nhận thư từ hộp thư thực. Chưa ghép API hồ sơ HR/NV, chưa có xác nhận cuối của A/B. Review này không thay thế trạng thái phê duyệt trên GitHub. #56 còn yêu cầu thay đổi trên PR gốc.
