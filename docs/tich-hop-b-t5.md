# Tích hợp phần B, kiểm thử hai công ty và review phần A — T5 (Issue #72)

Nền kiểm thử: nhánh `issue-68` = bản tích hợp `issue-73` (PR #80: #48, #49, #60–#64 trên giao diện #65) + hồ sơ nhân viên (PR #83). Môi trường: Windows 11, **PHP 8.2.12, MariaDB 10.4.32 (XAMPP)**, Node 26.14.0. **Chưa chạy trên PHP 8.6 / MySQL 8 / MariaDB 10.6+** (Trí đã chạy trên PHP 8.6 + MariaDB 11.7.2 cho #80).

## 1. Bộ kiểm thử PHP (DB mới import `schema.sql` + `seed.sql` cho từng bộ)
| Bộ | Kết quả |
|---|---|
| `test_upload.php` (#48) | 86 PASS (Trí ghi 87 trên PHP 8.6 — chênh 1 kiểm tra giữa hai phiên bản PHP, chưa xác định nguyên nhân) |
| `test_company_config.php` (#49) | 168 PASS |
| `test_department.php` (#60) | 218 PASS |
| `test_employee.php` (#61) | 379 PASS |
| `test_employee_form.php` (#62, #63) | 340 PASS |
| `test_profile.php` (#68, PR #83) | 123 PASS (sau khi sửa theo review của Trí; kiểm thứ tự SQL bằng `RecordingPdo` của router test, không dùng `general_log`) |
| A: `test_register_activate` / `test_set_password` / `test_forgot_password` / `test_admin_users` | 4 / 6 / 3 / 6 PASS |

## 2. Luồng tích hợp qua HTTP (45/45)
Đăng ký công ty mới → thư kích hoạt (SMTP giả) → kích hoạt → HR đăng nhập → cấu hình công ty (phép 12 → 15, lưu DB) → thêm phòng ban (trùng mã bị từ chối) → thêm NV kèm ảnh PNG → thư mời → **đổi email khi chưa đặt mật khẩu** (link cũ 404) → **gửi lại thư mời** tới email mới (không gửi email cũ) → NV đặt mật khẩu → đăng nhập → xem hồ sơ (chỉ đọc + điện thoại), sửa điện thoại (trường tên bị bỏ qua), đổi mật khẩu (phiên còn dùng) → API HR trả 403 cho NV → lọc theo phòng ban → **xóa NV đã có chấm công bị chặn (409)** → HR chuyển NV sang Đã nghỉ việc: phiên đang mở bị chặn (403), đăng nhập lại 401, gửi lại thư mời 409 → xóa NV chưa có dữ liệu kèm dọn ảnh.

Upload: ảnh > 2 MB → lỗi đúng trường `avatar`; tệp giả PNG (`<?php …`) bị từ chối; không tạo NV và không để tệp rác; **thay ảnh khi sửa xóa ảnh cũ**. (Giới hạn `post_max_size` của PHP 8.6 trả HTML 413 đã được #65 bắt ở `api.js`; không kiểm lại được trên PHP 8.2 vì XAMPP đặt 40M.)

**Hai công ty** (HR `hr@demo-co.test` và `hr2@company2.demo`, đổi ID trong URL/body): xem, sửa, xóa, gửi lại thư mời NV và sửa phòng ban của công ty kia đều 404; tìm kiếm không thấy dữ liệu công ty kia; dữ liệu nguồn nguyên vẹn sau các lần thử; chiều ngược lại (HR demo với NV 101) cũng 404.

## 3. Giao diện (Edge headless)
`#/employee/profile` 21/21 (PR #83, gồm kiểm tra ô điện thoại hiển thị đúng số vừa lưu). Các E2E #41/#36/#42 đã chạy ở T4 (21/21, 13/13, 22/22) trên bản trước khi ghép với #65; chưa chạy lại trên giao diện #65 — việc của bản chốt (#73).

## 4. Review phần A
| PR | Tình trạng |
|---|---|
| #56 (No3/No4) | **Approve** (commit 1adaa52, review lại 2027-01-02): đổi `'user'` → `hr_avatar` ở cả 3 chỗ; chạy HTTP với #48 ghép vào: PNG 201, tệp giả và ảnh > 2 MB 422, mật khẩu 34 ký tự 422, đăng ký lại xóa ảnh cũ. Lưu ý: mục 4a của `test_register_activate.php` sẽ đỏ sau khi #48 merge (`is_uploaded_file` trong CLI) |
| #59 (No2) | **Approve** (commit ef6f177, review lại 2027-01-02): `upload_delete('hr_avatar', …)` + `try/catch`, lỗi FK → 409; `test_admin_users.php` 9 PASS cả khi ghép #48 |
| #57, #58 | Đã merge (approve) |
| #82 | Approve (tài liệu) |
| A1 (#67), A4 (#76) | Chưa có PR/nhánh tại thời điểm này, chưa review được |

Bản trước của tài liệu này ghi #56/#59 chưa sửa; đã cập nhật sau khi Mạnh sửa và tôi review lại. Đính chính: review trước ghi "#48 chỉ có profile `employee_avatar`" — thực tế #48 có cả `hr_avatar`; vấn đề thật là A gọi profile `'user'` không tồn tại.

## 5. Lỗi và giới hạn còn lại
- `profile_hr.php` (#67) chưa có: HR gọi `profile.php` nhận 501; cờ `VITE_PROFILE_API` vẫn tắt mặc định.
- #56/#59 đã sửa và được approve; #56 còn một lưu ý về test 4a sau khi #48 merge. Chưa có bằng chứng thư thật (Gmail), toàn bộ thư thử qua SMTP giả.
- Chưa chạy: PHP 8.6/MySQL 8, hai HR cùng đổi email/gửi lại đồng thời (Trí nêu ở #80), E2E giao diện trên bản #65.
- Đăng nhập NV sai mật khẩu chưa có giới hạn số lần; đổi mật khẩu trên hồ sơ cũng chưa giới hạn.
- Môi trường này không có npm: build/E2E dùng gói giả cho `@fontsource/be-vietnam-pro`, `@lucide/vue`, `exceljs`; `attendanceExcel.test.js` không chạy được.

## 6. Sửa sau review của Trí (PR #83)
Trí tái hiện trên Chrome: lưu điện thoại thành công nhưng ô vẫn hiện số cũ — đã tái hiện bằng E2E (2 kiểm tra đỏ) rồi sửa (`applySaved`). Rủi ro mất ảnh khi hai phiên cập nhật đồng thời — phiên chỉ sửa điện thoại không còn ghi cột `avatar`, đổi ảnh đọc ảnh cũ dưới khóa dòng (kiểm thứ tự câu lệnh SQL do router test ghi lại, không đổi cấu hình máy chủ DB; chưa dựng được đua thực sự vì `php -S` trên Windows xử lý từng yêu cầu — **chưa kiểm chứng cập nhật avatar đồng thời bằng hai tiến trình**). Mật khẩu đếm ký tự Unicode + giới hạn 72 byte. Chi tiết: `docs/phan-b-profile.md`.

## 7. Nhật ký chập chờn frontend
Trong lúc sửa, một lần `node --test` (loại `attendanceExcel`) báo 56/67 đạt, 11 lỗi; chạy ngay sau E2E khi Vite dev server (cổng 5173) đang chạy và vừa thay tệp `ProfileView.vue`; chưa lưu tên ca lỗi. Chạy lại 9 lần liên tiếp (dev server vẫn chạy): 67/67 đạt, không tái hiện. Nghi vấn: cache `node_modules/.vite` hoặc tệp đang bị ghi khi test chạy; cần ghi tên ca khi gặp lại.

## 8. Tình trạng hồ sơ HR (#67 / PR #87)
Kết quả 501 của `profile.php` cho HR ở các mục trên là của bản đã thử (chưa có `profile_hr.php`). Mạnh đã mở #87; tôi đã review (Request changes: xung đột với main, trùng `profile.php` và `ProfileView.vue` với #83, ghi đè ảnh đồng thời, mật khẩu đếm byte). Khi ghép cần giữ đủ hai vai trò trong `profile.php` và `ProfileView.vue`, rồi chạy lại luồng HR và nhân viên. Ghép `profile_hr.php` của #87 vào nhánh #83 (thử cục bộ) thì `test_profile.php` vẫn đạt và HR nhận 200.
