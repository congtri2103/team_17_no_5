# C — Ghép trang chủ HR với công mẫu T2

Ngày kiểm tra: **14/12/2026**. Nhánh `feature/c-t2-integration` ghép phần C đã được Mạnh Approve ở PR #23 với bản No1 của A ở PR #24 để kiểm tra đường đi thật qua giao diện. Đây là nhánh ghép để review, **chưa là bản nghiệm thu trên main**.

## Phần ghép của C

- Giải quyết xung đột `App.vue`, giữ form/endpoint đăng nhập của A và API công của C.
- Dùng `AppHeader` đã merge của B, bỏ nút Đăng xuất bị lặp ở trang chủ; sự kiện header gọi handler của A.
- Chỉ HR có menu **Trang chủ / Bảng công**. Mở công từ trang chủ hoặc giữ deep link `#/hr/attendances` sau khi khôi phục phiên.
- Admin/NV sửa hash không mount bảng công, vẫn giữ trang chủ vai trò của mình. API vẫn kiểm tra quyền riêng ở server.
- Nối `@auth-required` của màn công: 401/403 xóa khung/dữ liệu HR phía Vue, xóa CSRF trong bộ nhớ, về form đăng nhập và báo lý do.
- Chỉ có một landmark `main`; không nhúng `main` của AttendanceView vào `main` khác.

Không có dữ liệu người dùng/công viết cứng trong giao diện. Không làm thêm check-in/out, sửa công, nghỉ phép, CSV hoặc popup T4/T5. `auth.php` controller của A được giữ nguyên byte so với commit `3ff30c4`; bộ khung thầy, helper auth chung và SQL giữ nguyên.

## Vì sao chưa merge

- **PR #23:** core C đã được Mạnh Approve ở `5e686c3`.
- **PR #24:** vẫn Request changes ở `3ff30c4`. Lỗi logout UI khi mạng/CSRF thất bại và yêu cầu bổ sung bằng chứng của Hiền **chưa được sửa trong nhánh này**. Handler `handleLogout` giữ nguyên của A.
- Nhánh ghép này có lịch sử commit No1 của Mạnh, không nhận phần đó là code C và không thay review A của Hiền.
- Cần cập nhật bản sửa #24 sau khi có, Hiền duyệt A, Mạnh review phần ghép C và demo bản đã ghép trước khi merge/nghiệm thu. Khi #23/#24 đã vào main, retarget bản ghép về main rồi đọc lại diff.

## Chạy kiểm thử có thể lặp lại

Trong nhánh này endpoint No1 đã có để thử. Dùng **DB mới/trống** với tiền tố `hrm17_c_attendance_test`, import schema/seed từ gốc repo:

```sh
mysql -u root -p -e "CREATE DATABASE hrm17_c_attendance_test_ui CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p hrm17_c_attendance_test_ui < database/schema.sql
mysql -u root -p hrm17_c_attendance_test_ui < database/seed.sql
cd final-frontend
npm ci
cd ..
HRM_TEST_HOST=127.0.0.1 HRM_TEST_PORT=3306 node final-api/tests/attendance-login-http.mjs --database=hrm17_c_attendance_test_ui --browser="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" --artifacts-dir=/tmp/hrm17-c-ui-results
```

Đổi binary Chrome/Edge theo máy; cổng Vue 5173 cần trống vì CORS gốc của thầy. Biến `HRM_TEST_USER`, `HRM_TEST_PASSWORD`, `HRM_TEST_PHP` dùng như bộ test HTTP. PowerShell đặt biến bằng `$env:HRM_TEST_HOST="127.0.0.1"`, `$env:HRM_TEST_PORT="3306"` trước lệnh Node. Không commit mật khẩu thật.

Test tự tạo bản sao webroot PHP/session/profile trình duyệt tạm, chỉ sửa giá trị DB trong bản sao, dùng Vite thử với endpoint PHP riêng và dọn các tiến trình khi xong. Không dùng profile trình duyệt cá nhân, không sửa `db.php` gốc. Không có route cấp session giả: test nhập tài khoản/mật khẩu vào form No1 thật. Nếu không truyền `--browser`, script chỉ chạy 34 kiểm tra endpoint/API client như trước.

Fixture `final-frontend/tests/attendance-app.html` chỉ được phục vụ ở URL test tạm; không thêm vào App hoặc sản phẩm. Demo credentials trong fixture là tài khoản seed, không thay dữ liệu công trên Vue.

## Kết quả 14/12

Môi trường: PHP 8.3.33, MariaDB 11.7.2 riêng, Node 24.18.0, Vue 3.5.47; chưa là xác nhận đúng PHP 8.6/Node 26 của thầy.

| Kiểm tra | Kết quả |
|---|---|
| API công với schema/seed thật | 11.708 kiểm tra đạt, 1.056 dòng công hai công ty |
| api.js → endpoint No1 thật → API công | 34 kiểm tra đạt |
| App thật qua Chrome headless | 53 kiểm tra đạt |
| Test frontend chung | 17/17 đạt |
| Vite build / Node syntax / diff | Đạt |

Các ca UI: chưa đăng nhập, form HR1, header/menu HR, xem dữ liệu thật, chuyển trang, khôi phục phiên khi remount App sau xóa token trong bộ nhớ, về trang chủ, đăng xuất thành công và server 401, HR2 đổi sang NovaSoft, hết phiên thật qua endpoint logout rồi thao tác công, thông báo/redirect 401, Admin/NV không có menu công và server 403, không tràn ngang và không có lỗi JavaScript.

**Giới hạn phép thử:** ca mapping UI 403 được mô phỏng bằng response 403 để kiểm tra callback; các ca khóa HR/sai vai trò ở bộ HTTP công gọi server thật. Khôi phục phiên được thử bằng remount App và xóa token phía client, không tuyên bố đã thử mọi chế độ reload của trình duyệt. Không chạy ca lỗi mạng lúc logout để rồi tính thành công: đây vẫn là lỗi chặn #24 đã biết. Không thay kết quả này cho review A hoặc nghiệm thu toàn nhóm.

Ảnh và DOM của lần chạy được lưu ở thư mục artifacts đã chỉ định. SQL mẫu phụ thuộc ngày import nên số dòng thay đổi. [Hồ sơ T2](checkpoint-t2.md) và [bàn giao No11](phan-c-no11-t2.md) vẫn giữ phần còn chờ rõ ràng.
