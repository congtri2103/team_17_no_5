# Bàn giao phần làm chung A — Gửi email thật dùng chung (`mail.php`, Issue #9)

Phụ trách: `phamducmanh-k69`. Review: `Hiencaothanhha`. Liên quan Issue `#9` (chuẩn bị T4).

## 1. Cấu hình `mail.config.local.php` trên máy cá nhân

1. Copy `final-api/app/common/mail.config.example.php` thành `final-api/app/common/mail.config.local.php` (file này đã được chặn trong `.gitignore`, **tuyệt đối không commit**).
2. Điền thông tin SMTP (ví dụ Gmail + App Password 16 ký tự):
   - `host`: `'smtp.gmail.com'`
   - `port`: `587` (`encryption => 'tls'`) hoặc `465` (`encryption => 'ssl'`)
   - `username`: email gửi
   - `password`: App Password
   - `from_email`: email hiển thị người gửi
   - `from_name`: `'HRM Nhóm 17'`
   - `frontend_url`: `'http://127.0.0.1:5173'`

Kiểm tra gửi mail thật qua CLI (từ thư mục `final-api`):

```sh
php tests/test_mail_smoke.php --to=email_nhan@example.com
```

## 2. Chữ ký hàm & Cách gọi cho A, B, C

Include `final-api/app/common/mail.php` và gọi:

```php
require_once __DIR__ . '/../common/mail.php';

/**
 * @return array{ok: bool, error: ?string}
 */
$result = hrm_send_mail(
    $toEmail,
    $toName,
    'Tiêu đề email',
    '<p>Nội dung HTML</p>'
);

if (!$result['ok']) {
    // Thông báo lỗi an toàn, không lộ mật khẩu/token/cấu hình SMTP
    throw new ApiException(500, $result['error'] ?? 'Không gửi được email.');
}
```

## 3. Hợp đồng URL Vue công khai & Thời hạn Token

Dùng helper `hrm_frontend_url(string $hashPath, array $query)` để tạo link trong email (hàm tự động chèn `#/` nếu đường dẫn truyền vào thiếu, ví dụ `'/activate'` hay `'#/activate'` đều ra `http://127.0.0.1:5173/#/activate?token=...`):

```php
$link = hrm_frontend_url('#/activate', ['token' => $token]);
// -> http://127.0.0.1:5173/#/activate?token=...
```

| Luồng | Đường dẫn Vue | Tham số | Thời hạn |
|---|---|---|---|
| Kích hoạt tài khoản HR (No4) | `/#/activate` | `?token=<64-hex>` | **24 giờ** |
| Nhân viên đặt / đặt lại mật khẩu (No13) | `/#/set-password` | `?token=<64-hex>` | **72 giờ** |

*(Lưu ý khi làm màn No4/No13: cập nhật `isKnownHash` trong `final-frontend/src/services/roleShell.js` để nhận diện route có query `?token=...` như `#/activate?token=...`.)*

## 4. Quy tắc xử lý lỗi & Rollback khi gửi mail thất bại

1. **Đăng ký HR (`No3`)**: Tạo `companies` + `users` xong mới gửi mail kích hoạt. Nếu `hrm_send_mail()` trả về `ok = false` → **dọn/xóa bản ghi `users` và `companies` vừa tạo** (hoặc rollback transaction) rồi trả lỗi.
2. **Admin reset mật khẩu HR (`No2`)**: Nếu gửi mail mật khẩu mới thất bại → **rollback lại mật khẩu cũ** trong `users` (không để user bị đổi mật khẩu mà không nhận được mail).
3. **Thêm nhân viên mới (`No9`)**: Nếu gửi mail mời đặt mật khẩu thất bại → **vẫn giữ bản ghi nhân viên trong DB** và báo cảnh báo để HR có thể bấm gửi lại email mời ở màn Sửa nhân viên (`No10`).

## 5. Xử lý cảnh báo `session` trong `test_auth.php` trên PHP 8.6

- **Nguyên nhân**: `final-api/tests/test_auth.php` đặt `ini_set('session.use_cookies', '0')`, sau đó `auth_start_session()` trong `auth.php` gọi `session_set_cookie_params(...)`. Trên PHP 8.6 bật `display_errors` (`php.ini-development`), lệnh này phát sinh `Warning: session_set_cookie_params(): Session cookies cannot be used when session.use_cookies is disabled`, khiến output được gửi sớm trước `session_start()` và gây lỗi dây chuyền ở các lần gọi sau.
- **Cách tái hiện**: Chạy `php final-api/tests/test_auth.php --database=hrm17_a_test` với `php.ini-development`:
  - **Trước khi sửa**: Thoát mã `255` với 22 cảnh báo và lỗi `ApiException 401`.
  - **Sau khi thêm `ob_start();` ở đầu `test_auth.php`**: Output được đệm lại trước khi `session_start()` chạy, test thoát mã `0` (`27/27` kiểm tra đạt).
