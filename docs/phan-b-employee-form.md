# B4/B6 — No9 Thêm nhân viên và No10 Sửa nhân viên (một API, một màn Vue)

Issue #36 (thêm, kỹ năng, email mời) và Issue #42 (sửa, nghỉ việc, gửi lại email). API `final-api/app/controller/employee_form.php`, màn `EmployeeFormView.vue` (`#/hr/employee-new`, `#/hr/employee-edit?id=N`).

## API (chỉ HR, `company_id` từ phiên)
| Gọi | Việc |
|---|---|
| `GET ?resource=options` | Danh mục form: phòng ban **của công ty**, kỹ năng, giới tính, chức danh, cấp bậc, hợp đồng, trạng thái, phép năm mặc định theo cấu hình công ty (No6) |
| `GET ?id=N` | Một nhân viên để điền form Sửa (không có mật khẩu/token); ID công ty khác/sai định dạng → 404 |
| `POST` multipart `operation=create|update`, `action=confirm|save` | `confirm` chỉ kiểm tra (không ghi DB, không gửi mail, trả giá trị chuẩn hóa); `save` kiểm tra lại rồi ghi |
| `POST` multipart `operation=resend`, `id` | Gửi lại email mời / đặt lại mật khẩu |

Dùng multipart vì ảnh đại diện đi cùng form (PHP không điền `$_FILES` cho PUT); Vue dùng `buildAvatarForm` của Issue #10. JSON không được nhận (415).

## Thêm nhân viên (No9)
- Validate đúng thông báo đặc tả (mã/tên/email/SĐT/ngày sinh 16–70 tuổi/giới tính/phòng ban của công ty/chức danh/cấp bậc/kỹ năng có trong `skills`/hợp đồng/ngày vào làm ≤ hôm nay + 60 ngày/phép 0–30 bước 0,5).
- Một transaction: sinh mã (trống → `NV` + 4 chữ số = lớn nhất + 1, đọc với `FOR UPDATE`; `UNIQUE (company_id, code)` là chốt cuối, đụng nhau thì thử lại), INSERT `employees` (password NULL, `password_token = bin2hex(random_bytes(32))`, `token_expired` = +72 giờ, status 1) và `employee_skills`. Ảnh lưu bằng `upload_with_avatar` (lỗi DB thì xóa tệp mới).
- Sau COMMIT mới gửi email (`hrm_send_mail`): tên, tên + **mã công ty**, email đăng nhập, link `hrm_frontend_url('#/set-password', ['token' => …])` (hợp đồng No13 của A), hiệu lực 72 giờ, không có mật khẩu. Gửi lỗi: vẫn giữ nhân viên, trả 201 với `mail_sent:false` và thông báo "Đã tạo nhân viên nhưng chưa gửi được email mời. Hãy bấm Gửi lại email ở màn hình Sửa." (chi tiết lỗi ghi `error_log`, không lộ ra client).

## Sửa nhân viên (No10)
- Mã bắt buộc; mã/email không trùng nhân viên khác trong công ty (giữ nguyên của chính mình hợp lệ); thêm trạng thái và ngày nghỉ việc (bắt buộc khi Đã nghỉ việc, ≥ ngày vào làm, lỗi liên trường "Ngày nghỉ việc không hợp lệ."; Đang làm thì xóa ngày nghỉ việc).
- Một transaction khóa dòng nhân viên, UPDATE kèm `company_id`, thay kỹ năng (xóa cũ, thêm lại). Không chọn ảnh mới thì giữ ảnh cũ; có ảnh mới thì ảnh cũ chỉ bị xóa sau khi DB đã lưu.
- Đổi email: `password_token` cũ bị xóa (link mời gửi tới địa chỉ cũ hết hiệu lực), thông báo cho HR gửi lại.
- Đã nghỉ việc: `require_auth` đọc lại `employees.status` mỗi request nên phiên cũ không dùng được nữa.
- Gửi lại email: chỉ nhân viên Đang làm (khác → 409); sinh token mới +72 giờ, token cũ mất hiệu lực, hai lần gửi liên tiếp chỉ link mới nhất dùng được; mật khẩu cũ giữ nguyên tới khi nhân viên đặt mật khẩu mới. Mail lỗi → 502 "Chưa gửi được email tới {email}. Hãy thử lại sau." (token mới đã lưu, thử lại được). Nhãn nút: "Gửi lại email mời" (chưa có mật khẩu) / "Gửi email đặt lại mật khẩu".

## Kiểm thử
- `php tests/test_employee_form.php --database=hrm17_b_test`: 340 kiểm tra qua HTTP thật, gồm SMTP giả (`tests/fake_smtp.php`) để đọc đúng nội dung mail, 6 tiến trình tạo mã tự sinh đồng thời, ảnh thật/giả/quá 2MB, DB lỗi giữa chừng, tenant (ID/phòng ban công ty khác), 401/403/CSRF, HR bị khóa.
- `node --test tests/*.test.js` (frontend), `vite build`.
- Duyệt thật bằng Edge headless qua SMTP giả: thêm nhân viên, lỗi từng ô, xác nhận/sửa lại, mail lỗi.
- **Chưa có** bằng chứng thư thật tới hộp thư: nhóm chưa cấu hình SMTP Gmail (cần App Password của người phụ trách A1); nội dung và luồng đã kiểm bằng SMTP giả.
- Chạy trên PHP 8.2.12 / MariaDB 10.4.32; chưa chạy trên PHP 8.6.x / MySQL 8.

## Ghép luồng No8 → No10 → email → No13 (Issue #42)

Nhánh `issue-42` = `issue-36` + `issue-41` (danh sách có liên kết Sửa/nút Xóa). Màn Sửa mở từ tên hoặc nút **Sửa** ở danh sách (`#/hr/employee-edit?id=N`); ID công ty khác/không tồn tại → API 404 và Vue quay về danh sách.

Bằng chứng ghép với phần A (chạy trên nhánh tích hợp tạm gồm `issue-42` + PR #57 `set_password.php`/`#/set-password`, không đẩy lên repo), Edge headless thật, SMTP giả:

| Bước | Kết quả |
|---|---|
| HR thêm NV trên Vue | NV tạo, mail mời tới hộp thư giả, link `http://127.0.0.1:5173/#/set-password?token=…` |
| NV đăng nhập khi chưa có mật khẩu | bị từ chối |
| HR mở NV từ danh sách, sửa trùng email NV khác | lỗi đúng ô, giữ giá trị; xác nhận không ghi DB; Cập nhật ghi DB |
| NV mở link mời, đặt mật khẩu | thành công, đăng nhập bằng mã công ty + email + mật khẩu |
| HR "Gửi email đặt lại mật khẩu" (hộp thoại xác nhận) ×2 | ba link khác nhau; link cũ báo "Liên kết không hợp lệ hoặc đã được sử dụng."; link mới nhất đặt lại được, mật khẩu cũ hết dùng |
| HR chuyển Đã nghỉ việc + ngày nghỉ | NV không đăng nhập được; màn Sửa không còn nút gửi email |
| Mở `#/hr/employee-edit?id=` của công ty khác | quay về danh sách |

22/22 mục đạt. Chưa có thư thật tới hộp thư (cần SMTP Gmail của A1).

Lưu ý khi PR #57 (A) và PR này cùng vào `main`: `isKnownHash` của A bỏ phần `?query` rồi so với `KNOWN_HASHES`, vì vậy cần có `'#/hr/employee-edit'` trong `KNOWN_HASHES` và có thể bỏ nhánh regex riêng của nhánh này.
