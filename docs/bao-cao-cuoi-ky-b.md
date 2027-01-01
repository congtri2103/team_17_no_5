# Báo cáo cuối kỳ phần B và kịch bản demo — đề No5 HRM (Issue #75)

Người viết: Hiền (B — Tổ chức & hồ sơ nhân sự). Tài liệu này tổng hợp **phần B** và tham chiếu hồ sơ của A/C; phần A/C chưa được tôi tự kiểm lại trừ những mục ghi rõ "đã chạy". Mọi kết quả kiểm thử bên dưới chạy trên **PHP 8.2.12, MariaDB 10.4.32 (XAMPP), Node 26.14.0**; chưa chạy trên PHP 8.6 / MySQL 8 / MariaDB 10.6+ (Trí có kết quả PHP 8.6.0 + MariaDB 11.7.2 cho bản ghép #80). **Không có bằng chứng gửi email thật (Gmail/SMTP thật)**: toàn bộ thư được thử qua SMTP giả lập (`final-api/tests/fake_smtp.php`); đề yêu cầu email thật nên đây là mục **chưa đạt** cho đến khi có ảnh/log hộp thư thật.

## 1. Kết quả phần B theo đề No5

| Màn hình | Loại | Issue / PR | Trạng thái | Bằng chứng |
|---|---|---|---|---|
| Upload ảnh dùng chung | hạ tầng | #10 / #48 | Xong, chờ review và merge | `test_upload.php` 86 PASS |
| No6 Công ty > Cấu hình | BB | #32 / #49 | Xong, chờ merge | `test_company_config.php` 168 PASS |
| No7 Phòng ban: danh sách, thêm | BB | #16 / #25 (đã merge, T2) | Xong | `test_department.php` |
| No7 Phòng ban: sửa | BB | #35 / #60 | Xong, chờ merge | `test_department.php` 218 PASS |
| No7 popup thêm/sửa | **NC** | #77 / #85 | Xong | E2E trình duyệt 24/24 |
| No8 Nhân viên: đủ bộ lọc, xóa có ràng buộc | BB | #41 / #61 | Xong, chờ merge | `test_employee.php` 379 PASS; E2E 21/21 |
| No9 Nhân viên: đăng ký, kỹ năng, email mời | BB | #36 / #62 | Xong, **thư chỉ qua SMTP giả** | `test_employee_form.php` 340 PASS; E2E 13/13 |
| No10 Nhân viên: sửa, nghỉ việc, gửi lại email | BB | #42 / #63 | Xong, **thư chỉ qua SMTP giả** | E2E 22/22 |
| No17 Hồ sơ của tôi (nhân viên) | BB | #68 / #83 | Xong; HR dùng chung `profile.php`: phần HR nằm ở #87 (đang chờ sửa/ghép) | `test_profile.php` 123 PASS; E2E 21/21; đã sửa 3 điểm theo review của Trí |
| Tích hợp, hai công ty, review A | — | #46, #72 / #64, #84 | Xong | HTTP 45/45; `docs/tich-hop-b-t5.md` |

Thứ tự merge gợi ý (các nhánh xếp chồng): #48 → #49 → #60 → #61 → #62 → #63 → #64 → #80 (bản ghép của Trí) → #83 → #84 → #85 → báo cáo này.

**Chưa đạt / chưa xác minh:** (1) email thật; (2) PHP 8.6 / MySQL 8 / MariaDB 10.6+; (3) E2E giao diện #41/#36/#42 chưa chạy lại trên giao diện #65 (mới chạy trên bản trước); (4) hai HR cùng đổi email và gửi lại đồng thời trên bản cuối; (5) không giới hạn số lần nhập sai mật khẩu hiện tại ở hồ sơ; (6) `profile_hr.php` (No5 HR, A1 #67) chưa có nên HR gọi `profile.php` nhận 501 và cờ `VITE_PROFILE_API` còn tắt; (7) sau khi #48 merge, mục 4a của `test_register_activate.php` (#56) sẽ đỏ vì `is_uploaded_file` trong CLI (đã ghi trong review); (8) chưa dựng được đua thật giữa hai phiên cập nhật hồ sơ (`php -S` trên Windows xử lý từng yêu cầu), mới kiểm bằng thứ tự câu lệnh DB; (9) một lần `node --test` chập chờn (56/67) khi Vite dev server đang chạy, không tái hiện trong 9 lần chạy lại (xem `docs/tich-hop-b-t5.md` mục 7).

**NC:** popup phòng ban (#77) làm; không làm thêm NC nào khác của B.

## 2. Đóng góp cá nhân của B (Hiền)

| Issue | Nội dung | PR | Commit đầu nhánh |
|---|---|---|---|
| #16, #17 | Danh sách phòng ban và nhân viên cơ bản (T2) | #25, #27 (đã merge) | — |
| #10 | Upload avatar dùng chung | #48 | 4a5d9c1 |
| #32 | Cấu hình công ty | #49 | 5011e3e |
| #35 | Sửa phòng ban | #60 | 06beae1 |
| #41 | Bộ lọc + xóa nhân viên | #61 | 705ecf9 |
| #36 | Thêm nhân viên + email mời | #62 | bdaa2ff |
| #42 | Sửa nhân viên + gửi lại email | #63 | 75563e3 |
| #46 | Hướng dẫn, demo, review A (T4) | #64 | fcf0b16 |
| #68 | Hồ sơ nhân viên | #83 | 499916e |
| #72 | Tích hợp B, hai công ty, review A | #84 | — |
| #77 | Popup phòng ban (NC) | #85 | — |
| #75 | Báo cáo và kịch bản demo | PR của nhánh `issue-75` | — |

Review chéo của B (B review A): #47 (Approve có điều kiện), #56 (Request changes → sau khi Mạnh sửa, Approve ở commit 1adaa52), #57, #58 (Approve), #59 (Comment → Approve ở commit ef6f177), #82 (Approve). Khi review, đã phát hiện và ghi (các lỗi ở #56/#59 đã được Mạnh sửa): mật khẩu đăng ký tới 100 ký tự (đặc tả 8–32), avatar đăng ký không qua hàm chung, profile upload `'user'` không tồn tại, xóa avatar sai thư mục. Đính chính: lần đầu tôi ghi #48 thiếu profile `hr_avatar` — thực tế có.

## 3. Hướng dẫn chạy nhanh phần B

```bash
# DB mới: schema rồi seed
mysql -uroot -e "create database final_course character set utf8mb4"
mysql -uroot final_course < database/schema.sql && mysql -uroot final_course < database/seed.sql
cd final-api && php -S 127.0.0.1:8000                      # backend
cd final-frontend && npm install && VITE_PROFILE_API=true npm run dev   # 127.0.0.1:5173
# thư thử (không cần SMTP thật): php tests/fake_smtp.php 10425 mail.jsonl + mail.config.local.php trỏ 127.0.0.1:10425
```
Kiểm thử: `php tests/test_<tên>.php --database=hrm17_b_test` (DB mới import SQL), riêng `test_upload.php --database=hrm17_b_upload_test` (DB trống); frontend `node --test tests/*.test.js`.

## 4. Kịch bản demo theo vai trò

Dữ liệu mẫu (`database/seed.sql`): 2 công ty — `techviet` (HR `hr1@company1.demo` / `HrDemo@123`; NV 101–118, ví dụ `minh.pham@example.com`) và `novasoft` (HR `hr2@company2.demo` / `Hr2Demo@123`; NV 201–218, ví dụ `nv0001@novasoft.example.com`). Mật khẩu NV mẫu `Demo@12345`. Admin `admin001` / `AdminDemo@123`. Đăng nhập Admin/HR: để trống Mã công ty; NV: nhập Mã công ty + email.

### 4.1 Admin
| Bước | Dữ liệu vào | Kết quả mong đợi |
|---|---|---|
| Đăng nhập `admin001` | AdminDemo@123 | Vào `#/admin`, thấy danh sách tài khoản công ty |
| Khóa tài khoản `hr1@company1.demo` | Bấm Khóa | HR1 và **mọi NV công ty 1** bị chặn ở yêu cầu kế tiếp (403), mở khóa thì dùng lại được |
| Quên mật khẩu → cấp lại | HR gửi yêu cầu ở màn Quên mật khẩu; Admin bấm cấp lại | Mật khẩu mới gửi qua thư (giả lập) |

### 4.2 HR (B demo chính)
| Bước | Dữ liệu vào | Kết quả mong đợi |
|---|---|---|
| Đăng ký công ty mới | Mã `demo-co`, email `hr@demo-co.test`, mật khẩu `Passw0rd1` | Thư kích hoạt; chưa kích hoạt không đăng nhập được (403) |
| Kích hoạt, đăng nhập | Link trong thư | Đăng nhập HR thành công; dùng lại link → "không hợp lệ hoặc đã sử dụng" |
| Cấu hình công ty `#/hr/company-config` | Phép năm 15 ngày | Lưu, đọc lại đúng; giờ/ngày làm việc ảnh hưởng chấm công |
| Phòng ban `#/hr/departments` | Thêm `KD`/"Kinh doanh"; thêm lại mã `KD` | Thêm được; lần hai báo trùng mã, giữ dữ liệu; Sửa mở popup điền sẵn |
| Thêm nhân viên `#/hr/employee-new` | Họ tên, email mới, phòng ban, ảnh PNG hợp lệ | Xác nhận → Đăng ký; mã tự sinh `NV0001`; thư mời gửi; ảnh > 2 MB hoặc tệp giả PNG bị từ chối |
| Sửa nhân viên, đổi email khi chưa đặt mật khẩu | Email mới | Link mời cũ hết hiệu lực; "Gửi lại email mời" gửi tới email mới |
| Danh sách nhân viên `#/hr/employees` | Lọc phòng ban/chức danh/kỹ năng/trạng thái | Kết quả đúng công ty mình; Đặt lại bỏ lọc |
| Xóa nhân viên | Xóa NV đã có chấm công / NV mới | NV có dữ liệu: 409 "hãy chuyển trạng thái Đã nghỉ việc"; NV mới xóa được, ảnh được dọn |
| Nghỉ việc | Trạng thái "Đã nghỉ việc" + ngày | NV đang đăng nhập bị chặn ở yêu cầu kế tiếp, không đăng nhập lại được |
| Tách công ty | Đăng nhập HR2, đổi `id` trong request vào NV/phòng ban công ty 1 | 404 ở xem, sửa, xóa, gửi lại thư; danh sách không lộ dữ liệu công ty kia |
| Hồ sơ HR (No5, A1) | Chưa có trên bản đã thử: `profile.php` trả **501** cho HR. Mạnh đã mở #87 (`profile_hr.php`); đang chờ sửa theo review và ghép với `profile.php`/`ProfileView.vue` dùng chung của #83 | Sau khi ghép: HR xem hồ sơ, đổi tên/ảnh, đổi mật khẩu; nhân viên vẫn dùng được |

(Chấm công tháng, duyệt nghỉ phép: phần C, xem `docs/phan-c-t4.md` và #80.)

### 4.3 Nhân viên
| Bước | Dữ liệu vào | Kết quả mong đợi |
|---|---|---|
| Đặt mật khẩu từ link mời | Mật khẩu `Nv123456` (8–32, chữ+số, nhập lại khớp) | Thành công; link dùng lại/hết hạn 72 giờ bị từ chối |
| Đăng nhập | Mã công ty `demo-co`, email, mật khẩu | Vào `#/employee` |
| Hồ sơ của tôi `#/employee/profile` | Điện thoại `0912345678`, ảnh PNG | Thông tin công việc chỉ đọc; chỉ sửa được điện thoại và ảnh; số sai (`123`) bị chặn; GIF bị từ chối; thay ảnh xóa ảnh cũ |
| Đổi mật khẩu (form riêng) | Sai mật khẩu hiện tại / mới trùng cũ / nhập lại sai / hợp lệ | Lỗi đúng trường; hợp lệ: đổi thành công, đổi ID phiên, mật khẩu cũ không đăng nhập được |
| Gọi API của HR (`employee.php`) | — | 403 |
| Chấm công, xin nghỉ, hủy đơn | (phần C) | Theo `docs/phan-c-t4.md`, #80 |

## 5. Chạy thử chung A/B/C
Chưa tổ chức buổi chạy chung trên bản chốt (#73 chưa merge; #67 mới có PR #87 chưa merge, #76 chưa có PR). **Chưa có**: bằng chứng nhận email thật, kết quả chạy chung A/B/C trên cùng một commit, liên kết vào #66, và kiểm chứng cập nhật avatar đồng thời bằng hai tiến trình. Kết quả của từng môi trường được giữ riêng: của tôi PHP 8.2.12 / MariaDB 10.4.32; của Trí PHP 8.6 / MariaDB 11.7.2. Việc còn lại: ghép #83–#85 và báo cáo này vào bản chung, chạy lại bộ PHP + E2E giao diện trên bản #65, rồi gắn liên kết vào #66.
