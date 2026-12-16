# Kết quả kiểm thử bản main chung T2

Ngày chạy: **16/12/2026**, thực hiện tự động trên máy Trí. Source sản phẩm: `f30990a78960d2171a22ead6638319206d839ae2`. Các PR #23/#24/#25/#26/#27/#28 đã ghép vào main này.

Môi trường: **PHP 8.6.0, Node 26.14.0 LTS (Lithium), Vue 3.5.47, MariaDB 11.7.2**. PHP trong container dự án, Node portable trên macOS; Node Linux cùng phiên bản được dùng bên trong container cho các bộ test HTTP. [Báo cáo môi trường](evidence/t2-environment-congtri2103.json).

## Kết quả

| Bộ kiểm tra | Số kiểm tra | Kết quả |
|---|---:|---|
| SQL tổng A/B/C, tài khoản, ràng buộc, từng dòng công | 4.539 | Đạt |
| SQL guard/CLI assemble | 34 | Đạt |
| No7 phòng ban (HTTP/PHP/DB thật) | 136 | Đạt |
| No8 nhân viên (HTTP/PHP/DB thật) | 285 | Đạt |
| No11 công (HTTP/đối chiếu SQL thật) | 12.414 | Đạt |
| No1 thật → api.js → công | 34 | Đạt |
| Nghiệm thu No1 bổ sung (session, tài khoản khóa/nghỉ/chưa mật khẩu) | 42 | Đạt |
| Frontend Node 26 | 35 | Đạt |
| Vite build Node 26 | — | Đạt |
| Demo App toàn T2 qua Chrome | 80 | Đạt |

SQL mới gồm 2 công ty, 8 phòng ban, 36 NV, 11 kỹ năng và 1.120 dòng công từ 01/11 đến 15/12/2026. Số dòng công phụ thuộc ngày import, không phải hằng số kiểm tra cho các lần chạy sau. Các ca đúng giờ/muộn/sớm/thiếu giờ ra được đối chiếu theo cấu hình từng công ty.

Khi chạy PHP 8.6, hai bộ test B có cảnh báo `curl_close()` đã deprecated; bỏ đúng hai lời gọi không còn tác dụng rồi chạy lại 136/285 kiểm tra, đều đạt và không còn cảnh báo đó. Không thay API hoặc nghiệp vụ. Tài liệu PHP xác nhận [curl_close không còn tác dụng từ PHP 8.0 và deprecated từ 8.5](https://www.php.net/manual/en/function.curl-close.php).

## Phạm vi và giới hạn bằng chứng

- DB test mới tách khỏi DB demo người dùng. Ba DB riêng cho bộ B, bộ C và kiểm tra SQL tổng; quyền test/khóa HR chỉ tác động DB test.
- Bộ HTTP quyền dùng router cấp phiên thử riêng để bao phủ nhiều tình huống. Bộ No1 và bộ UI nhập form/endpoint No1 thật, dùng cookie/CSRF thật, không cấp phiên giả.
- Bộ UI dùng App từ main đang được Vite phục vụ. Fixture điều phối URL API sang PHP/DB test riêng, có kiểm tra marker tên DB/PHP trước khi ghi. Chỉ lỗi mạng được mô phỏng; khóa HR thực hiện bằng UPDATE trên DB test, không giả response 403.
- Bộ demo 80 ca tái sử dụng fixture review PR #27, bổ sung bước No7 thêm/validate/trùng mã. Ảnh gốc cuối lượt có caption PR27 từ fixture cũ: đây là nhãn fixture, source kiểm tra là main được ghi ở trên.
- Ảnh gốc: [App thật sau demo](evidence/t2-main-demo.png). JSON số liệu: [t2-main-results.json](evidence/t2-main-results.json). DOM và fixture bổ sung nằm ngoài repo tại `/private/tmp/hrm17-t2-final-20261216` trên máy Trí; không coi đường dẫn local là tệp đã nộp lên GitHub.
- Chưa thử Firefox/Safari/trình đọc màn hình. Chưa có báo cáo môi trường mới hoặc xác nhận demo trên máy Mạnh/Hiền; giữ riêng việc đó ở #5/#19.

## Chạy lại các bộ có sẵn trong repo

Theo hướng dẫn import DB test mới của từng bộ, dùng đúng prefix để các guard nhận diện:

```sh
node tools/check-environment.mjs --member=TEN_GITHUB
php database/tests/assemble.php
php database/tests/integrated.php --database=hrm17_integrated_test
php final-api/tests/test_department.php --database=hrm17_b_test
php final-api/tests/test_employee.php --database=hrm17_b_test
node final-api/tests/attendances-http.mjs --database=hrm17_c_attendance_test
node final-api/tests/attendance-login-http.mjs --database=hrm17_c_attendance_test
cd final-frontend
npm test
npm run build
```

Đặt `HRM_TEST_HOST/PORT/USER/PASSWORD` cho DB test; mỗi DB được nhập schema.sql rồi seed.sql trước khi chạy. Không dùng DB có dữ liệu cần giữ. [Demo thủ công đủ T2](demo-t2.md) giúp lặp lại các bước toàn nhóm mà không cần fixture ngoài repo.
