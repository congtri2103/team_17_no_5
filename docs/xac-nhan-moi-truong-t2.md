# Xác nhận môi trường và demo trên từng máy — T2

Ngày cập nhật: **16/12/2026**. Nguồn yêu cầu: [assigne_list.md](de-bai/assigne_list.md), phần môi trường chung. Mỗi thành viên tự chạy trên máy mình; kết quả kiểm thử của Trí không thay xác nhận của Mạnh/Hiền.

## Phiên bản cần đạt

| Thành phần | Yêu cầu |
|---|---|
| PHP | 8.6.x, bản mốc 8.6.0; có `pdo_mysql`, `mbstring` |
| Node | 26.x **LTS**, bản mốc 26.14.0 |
| Vue | 3.5.47 theo package-lock.json |
| DB server | MySQL 8+ hoặc MariaDB 10.6+ theo README |

Trí đã kiểm chứng PHP 8.6.0 trong container riêng, Node 26.14.0 LTS portable trên macOS, Vue 3.5.47 và MariaDB 11.7.2. Đây là runtime của dự án, không có nghĩa lệnh PHP hệ thống của macOS đã được thay thế. [Báo cáo JSON](evidence/t2-environment-congtri2103.json) ghi rõ nền tảng Node/PHP.

## Một lệnh thu thập phiên bản

Sau khi lấy bản code có script này, cài dependency theo README, nhập SQL vào DB mới và chỉnh giá trị cấu hình DB trên máy mình, chạy từ gốc repo:

```sh
node tools/check-environment.mjs --member=phamducmanh-k69 > t2-env-manh.json
node tools/check-environment.mjs --member=Hiencaothanhha > t2-env-hien.json
```

Mỗi người chỉ chạy dòng của mình. Script in JSON gồm commit, phiên bản Node/LTS, Vue, PHP, extension và **phiên bản DB server thực sự kết nối bằng PDO**. Không dùng phiên bản mysql client để thay cho DB server. Không in mật khẩu/DSN hoặc stack trace riêng.

- `versions_pass: true`: các kiểm tra phiên bản đã đạt.
- `versions_pass: false`: đọc các khóa `checks` để biết thành phần chưa đạt; script kết thúc mã 1 và vẫn xuất báo cáo.
- Script không tự xác nhận đã import đúng dữ liệu hoặc đã demo giao diện. Ghi hai phần đó riêng theo mẫu dưới.

Nếu PHP không nằm trong PATH hoặc dự án dùng runtime riêng, chỉ rõ binary và đường dẫn cấu hình **theo ngữ cảnh của PHP đó**:

```sh
node tools/check-environment.mjs --member=TEN_GITHUB --php=DUONG_DAN_PHP --db-config=DUONG_DAN_DB_PHP > t2-env.json
```

Trên Windows có thể dùng đường dẫn `php.exe` trong XAMPP/runtime PHP; trên máy Trí PHP dự án nằm trong container nên dùng wrapper local và `/web/app/common/db.php`. Cấu hình/mật khẩu local không đưa vào Git.

## Mẫu gửi vào Issue #5

```text
Thành viên: <tên/GitHub>
Commit dùng chạy: <git rev-parse HEAD>
PHP / Node LTS / Vue / MySQL-MariaDB server: <kết quả từ JSON>
versions_pass: true/false
Import schema.sql rồi seed.sql vào DB mới: đạt/lỗi
Đăng nhập/đăng xuất Admin, HR, NV: đạt/lỗi
HR1: thêm phòng ban, danh sách NV, xem công: đạt/lỗi
HR2: chỉ thấy công ty mình: đạt/lỗi
Admin/NV gọi API HR bị chặn: đạt/lỗi
Lỗi còn lại: <ghi rõ hoặc không có>
Đính kèm/dán nội dung t2-env-*.json
```

Không gửi mật khẩu DB/SMTP. Tài khoản demo của đề đã có trong [checklist](checkpoint-t2.md).

## Trạng thái bằng chứng

| Thành viên | Phiên bản đúng yêu cầu | Chạy chức năng | Xác nhận cuối |
|---|---|---|---|
| Trí | Đạt trên runtime dự án 16/12, có JSON | Đã chạy demo tự động toàn T2 trên source main | Đã ghi bằng chứng trong hồ sơ/#5 |
| Mạnh | PHP 8.6.0 / Node 26.14.0 LTS / Vue 3.5.47 / MySQL 8.0.43; versions_pass=true | Đã import; đã demo lại toàn T2 trên main sau nâng PHP | [Phiên bản](https://github.com/congtri2103/team_17_no_5/issues/5#issuecomment-7746069099) · [Demo](https://github.com/congtri2103/team_17_no_5/issues/19#issuecomment-7766711611) |
| Hiền | PHP 8.6.0 / Node 26.14.0 LTS / Vue 3.5.47 / MariaDB 11.4.5; versions_pass=true | Import DB mới, No1/No7/No8/No11 và quyền/tách công ty đạt | [Báo cáo đầy đủ](https://github.com/congtri2103/team_17_no_5/issues/5#issuecomment-7763808561) |

Cả ba đã có xác nhận thật; chốt Issue #5 theo [biên bản](chot-t2.md). Báo cáo cũ được giữ làm lịch sử, lưu ý kiểm thử của Hiền được ghi riêng. PHP 8.6 được phát hành theo [trang PHP chính thức](https://www.php.net/releases/8.6/en.php); Node portable dùng [phân phối chính thức 26.14.0](https://nodejs.org/dist/v26.14.0/) và được đối chiếu `SHASUMS256.txt` khi chuẩn bị trên máy Trí.
