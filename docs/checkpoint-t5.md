# Tuần 5 · Nhóm 17 · Quản lý nhân sự

Bản chạy thử cho [#66](https://github.com/congtri2103/team_17_no_5/issues/66), mã tích hợp `5ab53a0`. [Phân công gốc](de-bai/assigne_list.md) · [Đặc tả](de-bai/No5_quan_ly_nhan_su_hrm.md) · [Review phần B và kiểm thử](review-t5-b.md).

## Phạm vi và đóng góp cần xác nhận

| Thành viên | Mã nguồn và công việc đã ghép | Còn mở |
|---|---|---|
| Phạm Đức Mạnh (A) | Tài khoản, phân quyền, SMTP, đăng ký và kích hoạt HR, quản lý công ty, đặt lại mật khẩu. #47, #56–#59 | No5 #67, xác nhận kiểm thử #71, hướng dẫn #74. Cron #76 tùy chọn |
| Cao Ngọc Thanh Hiền (B) | Upload, cấu hình, phòng ban, danh sách nhân viên và luồng mời. #48–#49, #60–#64 | No17 #68, xác nhận kiểm thử #72, báo cáo và kịch bản #75, xác nhận popup #77 |
| Nguyễn Công Trí (C) | Chấm công, nghỉ phép, SQL tổng, giao diện #65, No15 #69–#70, CSV #78, tích hợp #73 và hồ sơ #66 | Chạy lại trên commit cuối, nhận xác nhận A/B và tổng hợp bản nộp |

A review C, B review A, C review B. Bảng ghi phần công việc theo mã đã ghép, chờ từng người xác nhận đóng góp.

## Cài và chạy bản thử

Dùng PHP 8.6.0 với pdo_mysql, mbstring và curl, MariaDB 11.7.2 hoặc môi trường tương thích đề, Node 26.14.0, Vue 3.5.47. Từ thư mục gốc của bản ghép, chọn **DB mới, trống**. Ví dụ dưới dùng MariaDB.

```sh
sh tools/check-t5-sql.sh
mariadb -u root -p -e "CREATE DATABASE hrm17_t5 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mariadb -u root -p hrm17_t5 < database/schema.sql
mariadb -u root -p hrm17_t5 < database/seed.sql
```

Chỉnh kết nối trong `final-api/app/common/db.php` trên máy cá nhân sang DB vừa tạo. Sao chép `mail.config.example.php` cùng thư mục thành `mail.config.local.php` và cấu hình SMTP để thử với địa chỉ do nhóm kiểm soát. Giữ cấu hình riêng ngoài bản nộp. Các địa chỉ trong seed chỉ phục vụ đăng nhập mẫu.

Chạy `php -S 127.0.0.1:8000 -t final-api` tại gốc dự án. Tại terminal thứ hai chạy lần lượt `cd final-frontend`, `npm ci`, `npm test`, `npm run build`, `npm run dev`. Mở http://127.0.0.1:5173. Giữ VITE_EXTENDED_API=true và VITE_PROFILE_API=false cho bản này. Khởi động lại Vite nếu đổi cấu hình.

| Vai trò | Mã công ty | Đăng nhập | Mật khẩu mẫu |
|---|---|---|---|
| Admin | Để trống | admin001 | AdminDemo@123 |
| HR TechViet | Để trống | hr1@company1.demo | HrDemo@123 |
| HR NovaSoft | Để trống | hr2@company2.demo | Hr2Demo@123 |
| Nhân viên | techviet | minh.pham@example.com | Demo@12345 |
| Nhân viên | techviet | nv0002@techviet.example.com | Demo@12345 |
| Nhân viên | novasoft | nv0001@novasoft.example.com | Demo@12345 |

## Bằng chứng kiểm thử ngày 01/01/2027

| Hạng mục | Kết quả bản thử |
|---|---|
| SQL | 34 kiểm tra ghép SQL đạt. Schema và seed tái tạo trùng từng byte với tệp trong repo. |
| Nhập DB mới | 3.263 kiểm tra đạt. Có 2 công ty, 8 phòng ban, 36 NV, 1 Admin, 2 HR, 800 bản ghi công tháng 12/2026. Bộ test C xác nhận 10 đơn mẫu. |
| Vue | 68/68 test và build đạt trên Node 26.14.0. Vite cảnh báo gói ExcelJS 932 kB trước nén, tải khi xuất Excel. |
| Chrome | 79 kiểm tra đạt trên DB riêng với mốc tạo công mẫu dời thêm 14 ngày để đủ phân trang đầu tháng. SQL trong repo giữ nguyên. |
| PHP và HTTP | Auth đạt 27 kiểm tra, có cảnh báo cookie khi CLI tắt session.use_cookies. Work-time, #37, #38, #43, #44, #69, #70, #78, #30 và #73 đạt. SMTP giả lập kiểm tra link và thông báo. Xem thêm [kết quả A/B](review-t5-b.md). |

## Checklist BB và NC

- [x] No1–4 và No13 có mã, kiểm thử tài khoản, kích hoạt, link hết hạn, dùng lại và đặt mật khẩu với SMTP giả.
- [x] No6–10 có kiểm thử từng phần trên DB mẫu. No7 có popup thêm/sửa trên bản ghép.
- [x] No11–12, No14–16 đã thử chấm công, sửa công, duyệt, từ chối, lịch sử, hủy đơn và số dư. NC No11 có popup và CSV, kiểm tra 22 dòng qua hai trang và tháng nhuận.
- [ ] No5 và No17 cần ghép API hồ sơ #67, #68 rồi thử lại quyền, ảnh, đổi mật khẩu.
- [ ] Xác minh email thật cho kích hoạt, mời, đặt lại mật khẩu, xin nghỉ, duyệt và hủy đơn đã duyệt.
- [ ] NC #76 tùy chọn. Ghi rõ thực hiện hoặc bỏ qua sau khi BB ổn định.

## Kịch bản demo liên vai trò

1. Mạnh đăng ký công ty mới bằng hộp thư thử, kích hoạt và đăng nhập HR. Thử lại link đã dùng. Đối chiếu trạng thái công ty ở Admin.
2. Hiền cấu hình giờ và ngày làm việc, thêm phòng ban, mời NV. NV mở thư mời, đặt mật khẩu và đăng nhập với mã công ty.
3. Trí chấm công, tạo đơn phép năm nửa ngày vào ngày làm việc phù hợp. Xem số chờ tăng 0,5 và số còn lại giảm 0,5. HR duyệt, đối chiếu lịch và số dư không bị trừ lần hai.
4. Tạo đơn ngày làm việc tương lai trong năm, duyệt rồi hủy. Đối chiếu thông báo HR và số dư được trả lại. Thử đơn trùng, vượt phép, ngày nghỉ và hủy sai chủ.
5. Dùng dữ liệu có sẵn tháng trước để demo popup sửa công, bắt buộc lý do và xuất CSV. Đăng nhập HR công ty khác để kiểm tra phân tách dữ liệu. NV không được duyệt đơn hoặc sửa công.

## Trước khi nộp

- [ ] A/B/C ghi commit đã thử và xác nhận checklist, lỗi còn lại, báo cáo, hướng dẫn và đóng góp tại #66. Đối chiếu #56 còn yêu cầu thay đổi, tránh ghép lặp các PR đã có trong nhánh tích hợp.
- [ ] Chạy lại kiểm thử trên bản đã ghép đủ, đối chiếu #74 và #75. Ghi mã commit cuối, đường dẫn bản nộp và kết quả demo sau khi có xác nhận.
