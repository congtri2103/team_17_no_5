# Phần B — Upload avatar dùng chung (Issue #10, B1)

Phụ trách: `Hiencaothanhha`. Review: `congtri2103`. Dùng cho: No3/No4 (đăng ký HR, A), No9/No10 (thêm/sửa nhân viên, B), No15/No17 (hồ sơ, T5).

## Hợp đồng

| Mục | Giá trị |
|---|---|
| Cách gửi | `multipart/form-data`, **POST** (PHP không điền `$_FILES` cho PUT). Vue: `apiRequest(path, { method: 'POST', body: FormData })` — `api.js` đã hỗ trợ `FormData`, tự gắn CSRF và không đặt `Content-Type` |
| Trường file | `avatar` (một tệp). Bỏ trống/không gửi = không chọn ảnh |
| Nơi lưu (theo đặc tả, "web" = `final-api`) | HR: `final-api/avatar/`; nhân viên: `final-api/avatar/employee/` |
| DB chỉ lưu tên tệp | dạng `<uniqid>_<8 hex>.<jpg|png|gif>`, đuôi lấy theo **kiểu ảnh thật**, không dùng tên người dùng gửi |
| Định dạng / dung lượng | HR: jpg, jpeg, png, gif; nhân viên: jpg, jpeg, png; tối đa **2MB** (đúng 2.097.152 byte vẫn hợp lệ) |
| Kiểm tra | lỗi tải lên của PHP, tệp thật do HTTP gửi (`is_uploaded_file`), kích thước thực, phần mở rộng, kiểu ảnh thật qua nội dung (`getimagesize`, không cần extension `fileinfo`) và **phải khớp** với đuôi |
| Lỗi ảnh | HTTP 422, `errors.avatar` = thông báo của đặc tả (HR: "Avatar phải là ảnh jpg, jpeg, png hoặc gif." / "Avatar không vượt quá 2MB."; NV: "Ảnh phải là jpg, jpeg, png và không quá 2MB.") |
| Thân quá `post_max_size` | HTTP 413, `errors.avatar`. Cần `display_errors=Off` (cấu hình chuẩn), nếu bật PHP in cảnh báo trước JSON |
| Lỗi ghi tệp | HTTP 500, "Không lưu được ảnh. Vui lòng thử lại.", chi tiết chỉ vào log, không lộ đường dẫn |
| URL hiển thị | `upload_avatar_url($profile, $name)` → `/avatar/employee/<tên>` hoặc `/avatar/<tên>` (ghép với URL backend; `null` nếu chưa có ảnh → icon mặc định). `php -S` chạy tại `final-api` phục vụ tĩnh thư mục này |

## Cách gọi trong PHP (`final-api/app/common/upload.php`)

```php
require_once __DIR__ . '/../common/upload.php';

upload_guard_post_size();                         // đầu endpoint nhận file
$current = /* tên avatar hiện tại, đọc từ DB theo đúng công ty/quyền; null khi thêm mới */;
$id = upload_with_avatar('employee_avatar', $_FILES['avatar'] ?? null, $current, function (?string $newName) use ($pdo, ...) {
    $pdo->beginTransaction();
    try {
        // INSERT: avatar = $newName ?? ''   |   UPDATE: chỉ SET avatar khi $newName !== null (null = giữ ảnh cũ)
        $pdo->commit();
        return $rowId;
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
});
```

Profile: `hr_avatar` (No3/No15) và `employee_avatar` (No9/No10/No17). Luồng của `upload_with_avatar`:
1. kiểm tra ảnh — lỗi thì chưa ghi gì (không tệp, không DB);
2. lưu tệp mới với tên mới;
3. chạy callback (ghi DB và **COMMIT trong callback**);
4. callback thành công → xóa ảnh cũ (chỉ khi có ảnh mới thay thế); callback ném lỗi → xóa tệp mới vừa lưu, **ảnh đang dùng giữ nguyên**, lỗi được ném lại.

Các hàm lẻ: `upload_validate`, `upload_store`, `upload_delete($profile, $name)` (xóa an toàn: bỏ qua tên rỗng/có `..`/`/`, chỉ xóa tệp thường trong đúng thư mục của profile, không đi theo symlink — dùng khi xóa tài khoản/NV hoặc batch xóa tài khoản chưa kích hoạt quá 1 ngày), `upload_avatar_url`.

Phía Vue: `final-frontend/src/services/avatarFile.js` — `validateAvatarFile(file, 'hr' | 'employee')` báo lỗi sớm (đuôi, MIME trình duyệt, 2MB, cùng thông báo đặc tả) và `buildAvatarForm(fields, file)` tạo `FormData` (trường `avatar`, bỏ qua khi không chọn). Máy chủ luôn kiểm tra lại.

## Bảo mật và dọn dẹp

- Không dùng tên/đuôi do người dùng gửi; tên mới sinh bằng `uniqid()` + 4 byte ngẫu nhiên; đuôi theo kiểu ảnh thật. Tệp `a.php.png` chỉ được lưu dưới tên mới `.png`.
- `final-api/avatar/.htaccess` tắt thực thi PHP/CGI và cấm các đuôi mã trong thư mục ảnh (Apache). `php -S` không đọc `.htaccess`, nhưng tệp lưu luôn có đuôi ảnh nên không bị thực thi.
- Ảnh người dùng tải lên bị `.gitignore` (chỉ giữ `.htaccess`, `.gitkeep`).
- Tệp tạm của PHP tự bị xóa sau request; tệp mới do hệ thống lưu được dọn khi DB lỗi. Ảnh cũ chỉ xóa sau khi DB đã lưu thành công, nên không xóa nhầm ảnh đang dùng.
- Phần quyền (HR đúng công ty, NV chỉ sửa ảnh của mình) vẫn do endpoint gọi hàm kiểm tra; `$current` phải đọc theo `company_id` từ session.

## Kiểm thử

```sh
# DB trống (script tự tạo/xóa bảng tạm upload_demo, thư mục ảnh tạm ngoài repo)
php final-api/tests/test_upload.php --database=hrm17_b_upload_test     # 86 kiểm tra
node --test final-frontend/tests/avatarFile.test.js                    # 6 test (cùng npm test: 41/41)
```

`test_upload.php` gửi multipart thật qua `php -S` + curl: ảnh PNG/JPG/GIF hợp lệ ở đúng thư mục và đúng tên; đuôi sai, nội dung sai (văn bản, mã PHP, SVG), lệch đuôi/kiểu thật, tệp rỗng, đuôi kép; đúng 2MB hợp lệ và 2MB+1 byte bị chặn; vượt `upload_max_filesize` (422) và `post_max_size` (413); bỏ trống khi sửa giữ ảnh cũ; ảnh mới thay ảnh cũ; DB lỗi khi thêm/sửa không để tệp mồ côi và không mất ảnh cũ; lỗi ghi tệp (500, DB không đổi); `upload_delete` từ chối `../`, `/`, byte NUL, symlink và không xóa tệp trùng tên của profile khác. Đã thử đảo ngược (bỏ dọn tệp mới, bỏ kiểm tra kiểu thật, nới 2MB, bỏ xóa ảnh cũ): test bắt được cả bốn lỗi. Thử thêm `apiRequest` thật của Vue (`FormData`) → PHP: ảnh hợp lệ lưu đúng, ảnh giả 422, bỏ trống giữ ảnh cũ.

Chạy trên PHP 8.2.12 + MariaDB 10.4.32; chưa kiểm chứng PHP 8.6/MySQL 8/MariaDB 10.6+ cho phần này.

## Chưa làm / phối hợp

- Chưa nối vào màn nào: No3/No4 (A) và No9/No10 (B) sẽ gọi `upload_with_avatar` khi làm màn của mình; không đổi `auth.php`. Khi hiển thị header, A có thể đặt `avatar_url` của `require_auth` bằng `upload_avatar_url('hr_avatar'|'employee_avatar', $avatar)` ghép với URL backend.
- `php.ini` cần `upload_max_filesize` ≥ 2M (mặc định 2M đủ) và `post_max_size` > 2M (mặc định 8M).
