# B2 — No6 Cấu hình công ty (giờ làm, ngày làm việc, phép mặc định)

Issue #32. Màn `#/hr/company-config`, API `final-api/app/controller/company_config.php`.

## API
| Phương thức | Việc | Ghi chú |
|---|---|---|
| `GET` | Đọc cấu hình công ty của HR đang đăng nhập | Không nhận tham số truy vấn (422) |
| `POST` JSON `action=confirm` | Kiểm tra dữ liệu, trả giá trị đã chuẩn hóa, **không ghi DB** | Bước "xác nhận" |
| `POST` JSON `action=save` | Kiểm tra lại rồi `UPDATE companies` | Thông báo "Bạn đã cập nhật thành công cấu hình công ty." |

- Chỉ HR (`require_hr`), CSRF + Origin như các API B khác; admin/nhân viên → 403, chưa đăng nhập → 401.
- `company_id` lấy từ phiên; `company_id`, `id`, `code` trong body bị bỏ qua. Mã công ty chỉ đọc.
- Trường: `name`, `work_start`, `work_end`, `break_start`/`break_end` (cùng trống hoặc cùng có), `late_grace_minutes` 0–60, `work_days` (≥1 ngày ISO 1–7), `annual_leave_days` 0–30 bước 0,5.
- Thông báo lỗi theo đúng đặc tả No6 (xem `validate_company_config`).

## Phạm vi ảnh hưởng
`UPDATE` chỉ sửa 1 dòng `companies` của công ty phiên. Không đụng `employees` (phép riêng của nhân viên hiện có giữ nguyên; giá trị mới chỉ dùng cho nhân viên tạo mới) và `attendances` (phút muộn/sớm cũ không tính lại; cấu hình mới áp dụng từ lúc lưu).

## Kiểm thử
- `php tests/test_company_config.php --database=hrm17_b_test` — 168 kiểm tra HTTP (xác thực/CSRF, từng lỗi, biên, không ghi ở bước confirm, cách ly công ty, bảng khác không đổi, khóa HR giữa chừng).
- `node --test tests/*.test.js` (frontend) — thêm `companyConfig.test.js`, `role-shell.test.js`.
- E2E trình duyệt (Edge headless) trên luồng nhập → xác nhận → sửa lại → cập nhật, HR khóa giữa chừng, HR công ty 2, nhân viên bị 403.
- Môi trường chạy: PHP 8.2.12 / MariaDB 10.4.32 (XAMPP), chưa chạy trên PHP 8.6.x / MariaDB 10.6+/MySQL 8 theo yêu cầu của giáo viên.
