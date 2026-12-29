# Phần B (Tổ chức & hồ sơ nhân sự) — hướng dẫn chạy, demo và bằng chứng T4 (Issue #46)

Người thực hiện: Hiền (B). Người review phần B: Trí (C). Môi trường kiểm: Windows 11, **PHP 8.2.12 / MariaDB 10.4.32 (XAMPP)**, Node 26.14.0 — **chưa chạy trên PHP 8.6 / MySQL 8 / MariaDB 10.6+** như đề yêu cầu; cần máy có đúng phiên bản để xác nhận.

## 1. Chạy phần B

```bash
# Backend (docroot = final-api)
cd final-api && php -S 127.0.0.1:8000
# Frontend
cd final-frontend && npm install && npm run dev      # http://127.0.0.1:5173
# Mail thử (không cần Gmail): php tests/fake_smtp.php (xem docs/phan-b-employee-form.md)
```
Cấu hình mail thật: `final-api/app/common/mail.config.local.php` (gitignored, mẫu `mail.config.example.php`).

Kiểm thử:
```bash
cd final-api
php tests/test_department.php  --database=<DB trống>     # 218 kiểm tra (nhánh issue-35)
php tests/test_employee.php    --database=<DB trống>     # 379 kiểm tra (nhánh issue-41)
php tests/test_employee_form.php --database=<DB trống>   # 340 kiểm tra (nhánh issue-36/42)
php tests/test_company_config.php --database=<DB trống>  # 168 kiểm tra (nhánh issue-32)
cd ../final-frontend && node --test tests/*.test.js && npm run build
```

## 2. Pull request / commit của phần B

| Issue | Nội dung | PR | Commit (đầu nhánh) | Trạng thái |
|---|---|---|---|---|
| #10 | Upload avatar dùng chung (`upload.php`) | #48 | 4a5d9c1 | Chờ Trí review |
| #32 | No6 cấu hình công ty | #49 | 5011e3e | Chờ Trí review |
| #35 | No7 sửa phòng ban | #60 | 06beae1 | Chờ Trí review |
| #41 | No8 đủ bộ lọc + xóa có ràng buộc | #61 | 705ecf9 | Chờ Trí review |
| #36 | No9 thêm nhân viên + email mời | #62 | bdaa2ff | Chờ Trí review |
| #42 | No10 sửa NV + gửi lại email + bằng chứng E2E | #63 (base issue-36) | 75563e3 | Chờ Trí review |
| #46 | Tài liệu/bằng chứng B7 (file này) | PR của nhánh issue-46 | — | — |

Thứ tự merge gợi ý: #48 → #49 → #60 → #61 → #62 → #63 (các nhánh xếp chồng; sau mỗi lần merge cần merge lại main vào nhánh kế).

## 3. Review phần A (vòng B review A)

| PR | Issue | Kết quả | Ý chính |
|---|---|---|---|
| #47 | mail dùng chung | Approve có điều kiện (đã merge) | còn thiếu bằng chứng mail thật |
| #56 | No3/No4 đăng ký + kích hoạt | **Request changes** | mật khẩu tới 100 ký tự (đặc tả 8–32), avatar chưa qua hàm upload chung, thiếu kiểm tra nhập lại, tiêu đề/nội dung mail và thông báo lỗi chưa đúng đặc tả |
| #57 | No13 đặt mật khẩu NV | Approve | test mỏng (6) |
| #58 | No1 quên mật khẩu | Approve | giới hạn tần suất theo session |
| #59 | No2 Admin quản lý user | Comment | xóa avatar sai thư mục, nên xử lý FK khi xóa công ty |

Các test của #56–#59 (3 / 6 / 3 / 5 kiểm tra) đều PASS trên máy Hiền; đều rất mỏng.

## 4. Demo vòng đời (chạy lại bằng HTTP, nhánh B + backend của #56–#59, SMTP giả)

Kịch bản: đăng ký công ty mới → mail kích hoạt → kích hoạt → HR đăng nhập (không nhập mã công ty) → cấu hình mặc định (08:30–17:30, 12 ngày phép) → tạo/sửa phòng ban → thêm NV → mail mời → NV đặt mật khẩu → NV đăng nhập → HR lọc theo phòng ban → xóa NV vừa tạo → HR gửi yêu cầu quên mật khẩu.

Kết quả: **28/30 kiểm tra đạt** theo kịch bản gốc; 2 mục không đạt đã phân loại:
- Mật khẩu 72 ký tự vẫn đăng ký được (lỗi thật của #56 — đã ghi trong review).
- Một kiểm tra cấu hình do script đọc sai khóa JSON (lỗi của script, DB xác nhận mặc định 12.0 ngày/08:30/5 phút/T2–T6) — đã sửa script, không phải lỗi sản phẩm.

Thử các trường hợp xấu (đều đạt): trùng mã công ty/email khi đăng ký (422 đúng trường), chưa kích hoạt đăng nhập (403), dùng lại link kích hoạt/đặt mật khẩu (404), mật khẩu thiếu số (422), thêm NV trùng email (422), upload `.php` giả `image/png` (422), HR đổi ID sang công ty khác khi xem/sửa/xóa NV (404) và sửa phòng ban (404/400, không ghi), đã chạy thêm E2E giao diện Edge headless: #41 21/21, #36 13/13, #42 22/22.

Chưa có: demo qua giao diện cho bước đăng ký/kích hoạt/quên mật khẩu/Admin (cần merge #56–#59 và xử lý xung đột `App.vue`/`roleShell.js`), đăng nhập Admin (seed không có tài khoản admin), mail thật qua Gmail.

## 5. Nhật ký lỗi chập chờn T2 frontend

- Ca nghi ngờ: bộ `final-frontend/tests/*.test.js` (Node `--test`, Vite SSR) từng báo chập chờn ở T2 trên máy khác.
- Lần chạy trên máy Hiền (Node 26.14.0, nhánh issue-42, 61 test): **6/6 lần PASS** (61/61, 847–917 ms); xóa cache `node_modules/.vite` rồi chạy lại: PASS; `vite build` OK (384 ms).
- **Không tái hiện được.** Chưa xác định nguyên nhân (nghi ngờ phụ thuộc thứ tự tệp test/cache Vite hoặc phiên bản Node). Cần người gặp lỗi ghi tên ca, runtime (phiên bản Node), có/không cache `.vite`, và thứ tự chạy khi tái hiện.

## 6. Danh sách còn lại / rủi ro

- [ ] Trí review #48, #49, #60–#63; sau khi #57 merge, thêm `'#/hr/employee-edit'` (và dọn nhánh regex) vào `KNOWN_HASHES`.
- [ ] A sửa #56 (xem review), #59 (avatar).
- [ ] Bằng chứng gửi mail thật (Gmail) cho #47/#56/#62 — hiện chỉ có SMTP giả.
- [ ] Chạy lại trên PHP 8.6 / MySQL 8 / MariaDB 10.6+.
- [ ] Ảnh avatar chưa bị xóa khi xóa NV (#61) — có thể bổ sung sau khi #48 merge.
- [ ] Commit #13/#22 còn dòng Co-Authored-By (cần xác nhận mới được viết lại lịch sử `main`).
