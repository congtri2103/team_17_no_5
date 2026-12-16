# C — Bàn giao tích hợp công mẫu T2

**Cập nhật 16/12:** #23/#24/#25/#26/#27/#28 đã merge; main `f30990a` đã kiểm chứng bằng PHP 8.6.0/Node 26.14.0 LTS/Vue 3.5.47/MariaDB 11.7.2. Kết quả mới: 12.414 API công, 34 No1, 35 frontend/build và 80 ca demo App đủ T2 đạt. Mạnh/Hiền đã có xác nhận môi trường/import/demo, Mạnh đã demo lại sau nâng PHP; xem [biên bản chốt T2](chot-t2.md). [Kết quả chung](ket-qua-kiem-thu-t2.md), [hồ sơ hiện tại](checkpoint-t2.md). Các kết quả ngày 15/12 bên dưới là lịch sử.

Cập nhật **15/12/2026**. Chức năng C đã merge qua #23 vào main `94031499ac819df6ed1db31c3118a4b7bf63dafc`; No1 của A đã merge qua #24. PR #26 đồng bộ main sau #28, sửa DOM của component C và cập nhật fixture/hồ sơ; App/header của A giữ nguyên.

## Đường đi đã ghép

- Form No1 của A cấp cookie/CSRF thật; không có endpoint đăng nhập riêng của C.
- HR mở **Trang chủ → Bảng công**, đường dẫn `#/hr/attendances`; dữ liệu chỉ thuộc công ty trong session.
- Khôi phục phiên bằng GET No1; logout dùng đúng handler an toàn đã được Hiền duyệt ở #24.
- API công trả 401/403: App xóa user/token phía client, bỏ bảng công, về form đăng nhập và báo lý do.
- Admin/NV đổi hash không mount công HR; API kiểm tra quyền độc lập.

Header/khung trang chủ của A ở **PR #28 đã merge** vào main `9403149`; phần C đã kiểm tra lại tương thích. Không ghép lại App.vue/header hoặc handleLogout cũ từ bản nháp #26. #25/#27/#28 đã ghép và ba màn HR đã được kiểm tra chung trên main ngày 16/12.

## Kiểm thử có thể chạy lại

Dùng DB test **mới/trống**, không chạy trên dữ liệu cần giữ. Ví dụ từ gốc repo:

```sh
mysql -u root -p -e "CREATE DATABASE hrm17_c_attendance_test_ui CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p hrm17_c_attendance_test_ui < database/schema.sql
mysql -u root -p hrm17_c_attendance_test_ui < database/seed.sql
cd final-frontend
npm ci
cd ..
node final-api/tests/attendances-http.mjs --database=hrm17_c_attendance_test_ui
node final-api/tests/attendance-login-http.mjs --database=hrm17_c_attendance_test_ui \
  --browser="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" \
  --artifacts-dir=/private/tmp/hrm17-c-ui-results
```

Đổi binary Chrome/Edge theo máy. Cổng Vue 5173 cần trống vì CORS gốc; cấu hình DB test bằng `HRM_TEST_HOST`, `HRM_TEST_PORT`, `HRM_TEST_USER`, `HRM_TEST_PASSWORD`, PHP bằng `HRM_TEST_PHP`. Bộ test tự tạo webroot/session/profile riêng rồi dọn, chỉ đổi giá trị DB trong bản sao; không sửa db.php gốc. Không truyền `--browser` thì chỉ chạy bộ No1/API client.

Fixture UI trong repo dùng form No1 thật; dữ liệu công lấy từ PHP/DB. Bộ UI hiện có 65 kiểm tra trên bản đối chiếu; riêng ca mapping 403 được mô phỏng trong fixture này. Bộ HTTP kiểm tra khóa HR thật trong DB. Kiểm tra bổ sung ngày 15/12 đã thử khóa HR thật qua UI và các ca tháng trước/rỗng/thiếu giờ ra/thử lại; fixture bổ sung lưu ngoài repo, không đổi mã sản phẩm.

## Kết quả và giới hạn

- API công: **12.060 kiểm tra / 1.088 dòng** SQL tổng thật, đạt.
- No1 PHP thật → API công qua api.js thật: **34 kiểm tra**, đạt, không cấp phiên giả.
- UI bổ sung trên App thật: **67 kiểm tra**, đạt; chỉ lỗi mạng được mô phỏng, HR bị khóa trực tiếp trong DB test.
- Frontend/build nhánh C đồng bộ #28: **22/22**, build đạt. SQL guard/CLI **34 kiểm tra** đạt.

Môi trường: PHP 8.3.33/MariaDB 11.7.2/Node 24.18.0/Vue 3.5.47. Chưa chứng minh PHP 8.6/Node 26, MySQL 8/MariaDB 10.6 hoặc trình duyệt khác. Các xác nhận từng máy và demo chung sau khi ghép A/B còn theo #4/#5/#19. Không tự xác nhận người khác đã chạy demo.

[Hồ sơ T2](checkpoint-t2.md) ghi rõ bằng chứng, tài khoản và các phụ thuộc còn mở. Chỉ đọc công mẫu T2; không làm check-in/out, sửa công, nghỉ phép, CSV hoặc popup.
