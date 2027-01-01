# No17 — Hồ sơ của tôi (nhân viên), Issue #68

## Phạm vi
- `final-api/app/controller/profile.php`: một endpoint dùng chung cho HR (No5, A1 #67) và nhân viên (No17, B1 #68), tách theo vai trò trong session. Phần nhân viên nằm ở `profile_employee.php`. Phần HR do Mạnh triển khai trong `profile_hr.php` (hàm `profile_hr_handle($pdo, $auth, $method, $isPassword)`); chưa có tệp này thì HR nhận 501, không ảnh hưởng nhân viên. Hai bên không sửa chung một tệp nên không xung đột.
- Giao diện dùng lại `ProfileView.vue` của #65 (chỉ thêm `profileForm.js`: mẫu số điện thoại và gộp lỗi từng trường).

## Hợp đồng API
| Yêu cầu | Nội dung | Kết quả |
|---|---|---|
| `GET profile.php` | — | thông tin công việc chỉ đọc (công ty, mã, họ tên, email, phòng ban, chức danh, cấp bậc, kỹ năng, hợp đồng, ngày vào làm) + `phone` + `avatar_url` |
| `POST` multipart | `phone`, `avatar` | chỉ UPDATE `phone`, `avatar` của chính mình; trả `phone`, `avatar_url` |
| `POST` JSON | `current`, `password`, `confirm` | đổi mật khẩu; lỗi theo khóa `current` / `password` / `confirm` |

Bảo mật: `require_auth(['hr','employee'])` đọc lại DB mỗi yêu cầu (NV nghỉ việc, chưa có mật khẩu, HR công ty bị khóa → 403 và hủy phiên); CSRF bắt buộc với POST; mọi truy vấn kèm `id = :eid AND company_id = :cid` lấy từ session, không nhận ID từ client (`?id=` bị 400); các trường thừa trong form (tên, email, mã, phòng ban, trạng thái, công ty…) bị bỏ qua.

Số điện thoại: trống hoặc `0` + 9–10 chữ số. Ảnh: JPG/JPEG/PNG ≤ 2 MB qua `upload.php` (profile `employee_avatar`, kiểm MIME thật): bỏ trống giữ ảnh cũ, ảnh mới lưu trước, ghi DB rồi mới xóa ảnh cũ; lỗi điện thoại hoặc ảnh thì không lưu tệp nào. Đổi mật khẩu: `password_verify` mật khẩu hiện tại, mới 8–32 ký tự có chữ và số, khác cũ, nhập lại khớp; `password_hash`; mật khẩu mới đếm **ký tự Unicode** (`mb_strlen` 8–32, có chữ cái Unicode và chữ số) và bị từ chối nếu quá 72 byte (bcrypt chỉ dùng 72 byte đầu, không cắt ngầm); `UPDATE … AND password = :hash cũ` (hai yêu cầu đồng thời không ghi đè nhau → 409); xóa token đặt mật khẩu; `session_regenerate_id(true)`, ID phiên cũ không dùng lại được.

## Kiểm thử
- `php tests/test_profile.php --database=hrm17_b_test` (DB mới import `schema.sql` + `seed.sql`): 123 kiểm tra — thông tin chỉ đọc đúng và không lộ mật khẩu/token, cách ly hai công ty/hai nhân viên, 6 kiểu số điện thoại sai, trường thừa bị bỏ qua, ảnh đúng/GIF/quá 2MB/`.php` giả PNG/đuôi `.php`, thay ảnh xóa ảnh cũ, đổi mật khẩu 10 kiểu lỗi, băm, đổi ID phiên, CSRF, HR khóa, NV nghỉ việc/chưa có mật khẩu. Đã thử đột biến: bỏ `session_regenerate_id` và bỏ kiểm "mới khác cũ" đều làm test đỏ.
- `node --test tests/profile.test.js`: 4 kiểm tra (mẫu số điện thoại, gộp lỗi, `applySaved`).
- E2E Edge headless (CDP, `VITE_PROFILE_API=true`): 21/21 (gồm ô điện thoại hiển thị đúng số vừa lưu và sau khi tải lại trang) — xem hồ sơ, ô sửa chỉ gồm điện thoại/ảnh, điện thoại sai, GIF bị từ chối, tải/giữ/thay ảnh, 3 lỗi đổi mật khẩu và đổi thành công (mật khẩu cũ hết hiệu lực), sửa tiếp sau khi đổi ID phiên, HR khóa → về đăng nhập.

Phiên bản: PHP 8.2.12, MariaDB 10.4.32 (XAMPP), Node 26.14.0. Chưa chạy trên PHP 8.6/MySQL 8. Build và E2E dùng gói giả lập cho `@fontsource/be-vietnam-pro`, `@lucide/vue`, `exceljs` (máy này không có npm) nên `attendanceExcel.test.js` không chạy được ở đây.

## Còn lại
- `profile_hr.php` (A1 #67); sau đó bật `VITE_PROFILE_API=true` trong môi trường chạy.
- Chưa giới hạn số lần nhập sai mật khẩu hiện tại trên màn hồ sơ (phiên đã đăng nhập).

## Sửa sau review của Trí (PR #83)
- **Giao diện vẫn hiện số cũ sau khi lưu** (`ProfileView.vue`): sau khi API thành công, `info` không được cập nhật. Đã thêm `applySaved()` (`profileForm.js`) cập nhật `info.phone` theo kết quả máy chủ và `:key` cho ô nhập. Tái hiện trước khi sửa bằng E2E trình duyệt (2 kiểm tra đỏ: sau lần lưu thứ nhất và thứ hai), sau khi sửa 21/21; có test đơn vị `applySaved`.
- **Mất ảnh khi cập nhật đồng thời** (`profile_employee.php`): không chọn ảnh mới thì câu UPDATE chỉ gồm `phone` (không đọc/ghi `avatar`); có ảnh mới thì mở giao dịch, `SELECT avatar … FOR UPDATE`, UPDATE, COMMIT rồi mới xóa đúng ảnh đọc được dưới khóa; lỗi thì xóa tệp mới. Test kiểm thứ tự câu lệnh SQL do router test ghi lại (`RecordingPdo` trong `profile_router.php`, bật bằng `HRM_TEST_SQL_LOG`) — **không** dùng `general_log`, không `TRUNCATE` hay `SET GLOBAL`, nên không đổi cấu hình máy chủ DB (đã kiểm `general_log`, `log_output`, số dòng `mysql.general_log` không đổi trước/sau khi chạy). Đã thử đột biến (thêm `avatar = avatar` vào UPDATE làm test đỏ). Chưa chạy được đua thực sự giữa hai tiến trình (`php -S` trên Windows xử lý từng yêu cầu một).
- **Độ dài mật khẩu**: `strlen` → `mb_strlen` (8–32 ký tự), chữ cái Unicode, thêm giới hạn 72 byte; test tiếng Việt (8 ký tự/10 byte hợp lệ, 32 ký tự/62 byte hợp lệ và băm đủ, 33 ký tự, 6 ký tự, 32 ký tự/94 byte bị từ chối, thiếu số, chỉ số).
