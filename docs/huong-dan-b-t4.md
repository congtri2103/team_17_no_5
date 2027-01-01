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

Kiểm thử (chạy từ `final-api`):

- **Bốn bộ `test_department.php`, `test_employee.php`, `test_employee_form.php`, `test_company_config.php`** cần DB có tên bắt đầu bằng `hrm17_b_test` (ví dụ `hrm17_b_test`), **mới tạo và import `database/schema.sql` rồi `database/seed.sql` cho từng bộ** (mỗi bộ đếm số dòng seed rồi tự dọn dữ liệu, nên tạo lại DB trước mỗi bộ cho chắc). Seed có tài khoản `admin001` (Admin), HR `hr1@company1.demo` / `hr2@company2.demo` và NV 101–118 / 201–218.
- **Chỉ `test_upload.php`** dùng DB **trống** tên bắt đầu bằng `hrm17_b_upload_test` (không import SQL).
- `test_employee_form.php` tự bật SMTP giả và **ghi tạm `app/common/mail.config.local.php`** (đã gitignore; khôi phục/xóa sau khi chạy) — nếu đang có cấu hình mail thật thì được sao lưu rồi trả lại.

```bash
cd final-api
php tests/test_upload.php        --database=hrm17_b_upload_test   # DB trống (86 kiểm tra, nhánh issue-10)
php tests/test_department.php    --database=hrm17_b_test          # 218 (issue-35)   — DB import schema.sql + seed.sql
php tests/test_employee.php      --database=hrm17_b_test          # 379 (issue-41)   — tạo lại DB như trên
php tests/test_employee_form.php --database=hrm17_b_test          # 346 (issue-36/42) — tạo lại DB như trên
php tests/test_company_config.php --database=hrm17_b_test         # 168 (issue-32)   — tạo lại DB như trên
cd ../final-frontend && node --test tests/ && npm run build
```

## 2. Pull request / commit của phần B

| Issue | Nội dung | PR | Commit (đầu nhánh) | Trạng thái |
|---|---|---|---|---|
| #10 | Upload avatar dùng chung (`upload.php`) | #48 | đầu nhánh issue-10 | Đã sửa test 413 theo review; chờ Trí duyệt lại |
| #32 | No6 cấu hình công ty | #49 | — | **Đã merge vào main** |
| #35 | No7 sửa phòng ban | #60 | — | **Đã merge vào main** |
| #41 | No8 đủ bộ lọc + xóa có ràng buộc | #61 | — | **Đã merge vào main** |
| #36 | No9 thêm nhân viên + email mời | #62 | đầu nhánh issue-36 | Đã sửa race đổi email/gửi lại; chờ Trí duyệt lại |
| #42 | No10 sửa NV + gửi lại email + bằng chứng E2E | #63 (base issue-36) | đầu nhánh issue-42 | Đã đồng bộ bản sửa #62; chờ Trí |
| #46 | Tài liệu/bằng chứng B7 (file này) | PR của nhánh issue-46 | — | — |

Thứ tự merge còn lại: #48 → #62 → #63 → #64 (các nhánh xếp chồng; sau mỗi lần merge cần merge lại main vào nhánh kế). #49, #60, #61 đã merge.

## 3. Review phần A (vòng B review A)

| PR | Issue | Kết quả | Ý chính |
|---|---|---|---|
| #47 | mail dùng chung | Approve có điều kiện (đã merge) | còn thiếu bằng chứng mail thật |
| #56 | No3/No4 đăng ký + kích hoạt | Lần đầu **Request changes**; sau khi Mạnh sửa: **Approved, đã merge** | (lần đầu) mật khẩu tới 100 ký tự, avatar chưa qua hàm upload chung, thiếu nhập lại, nội dung mail/thông báo lỗi chưa đúng đặc tả |
| #57 | No13 đặt mật khẩu NV | Approve | test mỏng (6) |
| #58 | No1 quên mật khẩu | Approve | giới hạn tần suất theo session |
| #59 | No2 Admin quản lý user | Lần đầu Comment; sau khi Mạnh sửa: **Approved, đã merge** | (lần đầu) xóa avatar sai thư mục, nên xử lý FK khi xóa công ty |

Các test của #56–#59 (3 / 6 / 3 / 5 kiểm tra) đều PASS trên máy Hiền; đều rất mỏng.

## 4. Demo vòng đời (chạy lại bằng HTTP, nhánh B + backend của #56–#59, SMTP giả)

Kịch bản: đăng ký công ty mới → mail kích hoạt → kích hoạt → HR đăng nhập (không nhập mã công ty) → cấu hình mặc định (08:30–17:30, 12 ngày phép) → tạo/sửa phòng ban → thêm NV → mail mời → NV đặt mật khẩu → NV đăng nhập → HR lọc theo phòng ban → xóa NV vừa tạo → HR gửi yêu cầu quên mật khẩu.

Kịch bản này chạy trước khi #56/#59 được sửa và merge; kết quả: **28/30 kiểm tra đạt** theo kịch bản gốc; 2 mục không đạt đã phân loại:
- Mật khẩu 72 ký tự vẫn đăng ký được (lỗi thật của #56 bản cũ — đã ghi trong review, Mạnh đã sửa).
- Một kiểm tra cấu hình do script đọc sai khóa JSON (lỗi của script, DB xác nhận mặc định 12.0 ngày/08:30/5 phút/T2–T6) — đã sửa script, không phải lỗi sản phẩm.

Thử các trường hợp xấu (đều đạt): trùng mã công ty/email khi đăng ký (422 đúng trường), chưa kích hoạt đăng nhập (403), dùng lại link kích hoạt/đặt mật khẩu (404), mật khẩu thiếu số (422), thêm NV trùng email (422), upload `.php` giả `image/png` (422), HR đổi ID sang công ty khác khi xem/sửa/xóa NV (404) và sửa phòng ban (404/400, không ghi), đã chạy thêm E2E giao diện Edge headless: #41 21/21, #36 13/13, #42 22/22.

Bằng chứng mail: toàn bộ chạy với **SMTP giả** (`tests/fake_smtp.php`, ghi JSONL) — chứng minh nội dung/tiêu đề/token đúng, **không** chứng minh Gmail thật gửi và nhận được. Mail thật (Gmail) **chưa xác nhận**.

Chưa có: demo qua giao diện cho bước đăng ký/kích hoạt/quên mật khẩu/Admin (giờ #56–#59 đã merge nên có thể làm, chưa chạy lại). Seed có `admin001` nên đăng nhập Admin demo được.

## 5. Nhật ký lỗi chập chờn T2 frontend

- Ca nghi ngờ: bộ `final-frontend/tests/*.test.js` (Node `--test`, Vite SSR) từng báo chập chờn ở T2 trên máy khác.
- Lần chạy trên máy Hiền (Node 26.14.0, nhánh issue-42, 61 test): **6/6 lần PASS** (61/61, 847–917 ms); xóa cache `node_modules/.vite` rồi chạy lại: PASS; `vite build` OK (384 ms).
- **Không tái hiện được.** Chưa xác định nguyên nhân (nghi ngờ phụ thuộc thứ tự tệp test/cache Vite hoặc phiên bản Node). Cần người gặp lỗi ghi tên ca, runtime (phiên bản Node), có/không cache `.vite`, và thứ tự chạy khi tái hiện.

## 6. Danh sách còn lại / rủi ro

- [ ] Trí duyệt lại #48, #62, #63, #64. (#49, #60, #61 đã merge; #56, #59 của A đã được approve và merge.)
- [ ] `'#/hr/employee-edit'` vẫn nhận bằng regex riêng trong `isKnownHash` (ID nằm trên hash).
- [ ] Bằng chứng gửi mail thật (Gmail) cho #47/#56/#62 — hiện chỉ có SMTP giả.
- [ ] Chạy lại trên PHP 8.6 / MySQL 8 / MariaDB 10.6+.
- [ ] Ảnh avatar chưa bị xóa khi xóa NV (#61) — có thể bổ sung sau khi #48 merge.
- [ ] Commit #13/#22 còn dòng Co-Authored-By (cần xác nhận mới được viết lại lịch sử `main`).

## 7. Chạy lại sau khi đồng bộ #48 vào #62 (theo review của Trí)

- `test_upload.php` (DB trống `hrm17_b_upload_test*`): **86 PASS** (bản test 413 đã chấp nhận phản hồi không phải JSON trên PHP ≥ 8.6; Trí xác nhận 87/87 trên PHP 8.6 ở nhánh #48).
- `test_register_activate.php` (DB trống `hrm17_a_test*`): **10 PASS**. Ca 4a–4c (avatar đăng ký HR) đã chuyển sang multipart thật qua `tests/register_avatar_router.php` + `php -S` + curl, không còn gán tay vào `$_FILES` (vì `is_uploaded_file` từ chối): PNG thật → 200 và có tệp; tệp PHP giả đuôi `.png` → 422 lỗi loại ảnh, không lưu; PNG 2 MB + 1 byte → 422 lỗi dung lượng, không lưu. Server vẫn kiểm tra tệp như cũ.
- `test_employee_form.php` (DB import `schema.sql` + `seed.sql`): **346 PASS**.
- Môi trường: PHP 8.2.12 / MariaDB 10.4.32 (XAMPP); chưa chạy lại trên PHP 8.6 bởi Hiền (Trí đã chạy bản #48 trên PHP 8.6).
