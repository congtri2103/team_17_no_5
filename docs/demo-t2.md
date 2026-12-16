# Luồng demo chung T2 — Nhóm 17, đề No5

Bản code dùng kiểm thử: `main` tại **f30990a78960d2171a22ead6638319206d839ae2**. Đã có No1/No7/No8/No11, SQL và dữ liệu mẫu. Bản bổ sung hồ sơ chỉ sửa cảnh báo trong test và thêm công cụ thu thập môi trường; không đổi logic sản phẩm.

## Chuẩn bị

1. Lấy đúng commit/bản main đã ghép; cài/chạy theo README.
2. Import schema.sql rồi seed.sql vào **database phát triển mới/trống**. Nếu đã có dữ liệu cần giữ, dùng DB khác; không import lại seed để thay dữ liệu đang dùng.
3. Chạy PHP và Vue, mở `http://127.0.0.1:5173`. Dùng cùng hostname cho PHP/Vue.
4. Ghi kết quả phiên bản theo [hướng dẫn từng máy](xac-nhan-moi-truong-t2.md).

Máy Trí đang chạy bản demo bằng PHP 8.6.0, Node 26.14.0 LTS, Vue 3.5.47, MariaDB 11.7.2. Cấu hình DB riêng không nằm trong repo. Nếu các tiến trình local đã tắt, khởi động lại runtime/DB theo máy rồi chạy PHP/Vue như README; không coi đường dẫn localhost là link triển khai dùng được trên máy khác.

## Tài khoản

| Vai trò | Tài khoản | Mật khẩu | Mã công ty |
|---|---|---|---|
| Admin | admin001 | AdminDemo@123 | để trống |
| HR TechViet | hr1@company1.demo | HrDemo@123 | để trống |
| HR NovaSoft | hr2@company2.demo | Hr2Demo@123 | để trống |
| NV TechViet | nv0002@techviet.example.com | Demo@12345 | techviet |
| NV NovaSoft | nv0002@novasoft.example.com | Demo@12345 | novasoft |

## Các bước nghiệm thu

| Bước | Thao tác | Kết quả cần thấy |
|---|---|---|
| 1 — No1/A | Đăng nhập Admin, tải lại, đăng xuất | Đúng trang chủ Admin, có header; sau logout tải lại không vào lại |
| 2 — No1/A | Đăng nhập NV bằng mã công ty + email, thử route HR | Đúng trang chủ NV; route/API HR bị chặn |
| 3 — No7/B | HR TechViet mở Phòng ban, tìm kiếm | Dữ liệu DB của công ty 1, có trưởng phòng và số NV đang làm |
| 4 — No7/B | Thêm phòng ban mới, bỏ trống trường bắt buộc rồi nhập hợp lệ | Lỗi dưới từng ô; lưu xong đọc lại DB; trùng mã cùng công ty bị chặn |
| 5 — No8/B | Mở Nhân viên, tìm theo mã/tên/email; đổi 10/20 dòng và trang | 18 NV seed/công ty, đủ cột/nhãn/kỹ năng, STT nối tiếp; rỗng/lỗi/Thử lại rõ |
| 6 — No11/C | Mở Bảng công, chọn tháng seed, chuyển trang | Mã/tên/ngày/giờ/phút khớp DB, nhãn thiếu giờ ra; tháng không có công hiện rỗng |
| 7 — Tích hợp | Chuyển Phòng ban → Nhân viên → Bảng công, tải lại | Cùng phiên HR; menu/route và dữ liệu vẫn đúng công ty |
| 8 — Tenant | Đăng xuất rồi vào HR NovaSoft | Không thấy phòng ban vừa thêm của công ty 1; NV/công đúng công ty 2 |
| 9 — Quyền | Admin/NV/chưa đăng nhập gọi thẳng API HR, sửa tenant/ID trong request | 403/401 hoặc validation 422, không có dữ liệu công ty khác |
| 10 — Phiên/lỗi | Thử logout khi mất kết nối/sai CSRF, hết phiên, khóa HR trong DB test | Logout chưa thành công giữ phiên và báo lỗi; HR khóa bị chặn, UI về login |

Chỉ khóa tài khoản trong **DB test** khi thử bước 10, mở lại khi kết thúc. API dùng company_id từ session, không lấy từ ô nhập trên giao diện. Bản T2 của Admin/NV chỉ có chức năng No1 và khung trang chủ; chưa yêu cầu quản lý tài khoản/check-in/out/nghỉ phép mốc sau.

## Bằng chứng đã chạy và xác nhận cuối

Ngày 16/12, kiểm tra tự động trên source main đạt **80 ca App thật**, có No7 thêm phòng ban rồi tiếp tục No8/No11 trong cùng phiên, hai công ty, ba vai trò và khóa HR thật. URL API được điều phối trong fixture sang PHP/DB test riêng, không giả dữ liệu/response; chỉ lỗi mạng được mô phỏng. Profile trình duyệt tách riêng khỏi người dùng.

[Kết quả chi tiết](ket-qua-kiem-thu-t2.md), [JSON tổng hợp](evidence/t2-main-results.json). Các số liệu trên là kết quả gốc máy Trí. Mạnh đã demo lại main sau nâng PHP 8.6; Hiền đã xác nhận đầy đủ môi trường/import/demo trên PHP 8.6/MariaDB 11.4.5. Nguồn từng máy và các lưu ý kiểm thử nằm trong [biên bản chốt T2](chot-t2.md); #19 được chốt theo các bằng chứng đó.
