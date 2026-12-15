# Bàn giao T2 — Nhóm 17, đề No5 HRM

Cập nhật **15/12/2026**. Điều phối: Nguyễn Công Trí (`congtri2103`), Issue #19. Căn cứ [assigne_list.md](de-bai/assigne_list.md), mốc T2 và bảng No5.

**Phần chức năng C của T2 đã có trên `main` qua PR #23.** Bản đối chiếu là `233ccd8bdc951b2880b8b173fec314bcc34e577a`. Đây chưa phải xác nhận toàn nhóm hoàn thành T2: phần B còn ghép nhánh, khung/header của A còn review và môi trường từng máy còn cần xác nhận.

## Trạng thái A/B/C

| Người | Phần T2 | Bằng chứng | Còn lại |
|---|---|---|---|
| A — Phạm Đức Mạnh | No1 đăng nhập/đăng xuất ba vai trò, quyền server | Auth #20 và login/logout #24 đã merge; Hiền đã duyệt bản sửa #24 | PR #28 khung ba vai trò/header đang Request changes; A sửa, B review lại |
| B — Cao Ngọc Thanh Hiền | No7 danh sách/thêm phòng ban | PR #25 `1062025`: C Approve; 136 kiểm tra backend, 27 frontend, build và 32 ca App đăng nhập thật đạt | Xung đột README/App.vue với main; ghép và kiểm tra lại trước merge |
| B — Cao Ngọc Thanh Hiền | No8 danh sách nhân viên cơ bản | PR #27 `0e5bd9a`: C Approve; 285 backend, 33 frontend, build và 62 ca App đăng nhập thật đạt | Xây trên #25; đồng bộ sau khi #25 được ghép, giữ đủ ba màn HR |
| C — Nguyễn Công Trí | No11 HR xem dữ liệu công mẫu | PR #23 đã merge; Mạnh Approve code C tại `5e686c3`; bằng chứng API/UI bên dưới | Cập nhật hồ sơ ở #26 để Mạnh review; xác nhận môi trường chung theo #5 |

Review đúng vòng: **A review C, B review A, C review B**. Không nhận code A/B là đóng góp C hoặc tick chạy trên máy người khác thay các bạn.

## Phần C đã bàn giao

- [x] SQL công và dữ liệu mẫu: #3; SQL chung A/B/C đã merge qua #21.
- [x] Lớp gọi API `src/services/api.js`: #7, đã review/merge qua #11.
- [x] Bộ khung Vue và hướng dẫn chạy PHP/Vue/DB: phần chuẩn bị của C trong #5.
- [x] No11 chỉ HR đọc công đúng công ty, Vue → PHP → DB, có tháng/phân trang và tải/rỗng/lỗi/thử lại.
- [x] Hiển thị đúng ngày/giờ/phút DB và nhãn thiếu giờ ra; không viết cứng bản ghi trên giao diện.
- [x] Đường đi trang chủ HR → Bảng công, khôi phục phiên, logout và 401/403 về đăng nhập.
- [x] Quyền server, hai công ty, chống đổi tenant/ID và khóa HR bằng phiên cũ.
- [x] Mạnh review code C; C review lại #25/#27 đúng commit và ghi bằng chứng trên GitHub.
- [x] Có hồ sơ cài/chạy, tài khoản, luồng demo và danh sách phần nhóm còn chờ.

PR #26 được đồng bộ về main và thu gọn thành **hồ sơ bàn giao C**. App/test/API/SQL dùng đúng bản main đã có #23/#24. Header/khung trang chủ tiếp tục do A hoàn thiện ở #28; không ghép lại bản `handleLogout` cũ trong lịch sử nháp #26.

Không làm thêm check-in/out, lưới tháng đầy đủ/sửa công, nghỉ phép, email, CSV hoặc popup T4/T5.

## Bộ hồ sơ nộp T2

| Mục | Đường dẫn | Trạng thái |
|---|---|---|
| Mã nguồn PHP/Vue | `final-api/`, `final-frontend/`, nhánh `main` | Phần C đã merge; chưa phải bản đã ghép đủ A/B/C |
| SQL và dữ liệu mẫu | `database/schema.sql`, `database/seed.sql` | Có SQL thật A/B/C; import DB mới theo [hướng dẫn](sql-chung-t2.md) |
| Bảng phân công | [phan-cong.md](phan-cong.md), Issues theo A/B/C | Có; các ô tiến độ phải đối chiếu PR và bảng cập nhật này |
| Hướng dẫn cài/chạy và demo C | [README](../README.md), [No11](phan-c-no11-t2.md), [tích hợp C](phan-c-integration-t2.md) | Đã chuẩn bị |
| Demo chung No1/No7/No8/No11 | Dùng main sau khi ghép các PR đã review | Còn chờ A/B và môi trường #5 |

Không thêm báo cáo cuối kỳ T5 thành yêu cầu nộp T2. Ngày nộp theo thông báo thầy; tài liệu không tự đặt ngày lịch.

## Tài khoản demo

Chỉ dùng với DB seed của nhóm.

| Vai trò | Tài khoản | Mã công ty | Mật khẩu |
|---|---|---|---|
| Admin | `admin001` | để trống | `AdminDemo@123` |
| HR TechViet | `hr1@company1.demo` | để trống | `HrDemo@123` |
| HR NovaSoft | `hr2@company2.demo` | để trống | `Hr2Demo@123` |
| NV TechViet | `nv0002@techviet.example.com` | `techviet` | `Demo@12345` |
| NV NovaSoft | `nv0002@novasoft.example.com` | `novasoft` | `Demo@12345` |

Seed có 2 công ty, 36 NV; NV0017 chưa có mật khẩu, NV0018 đã nghỉ việc. Dữ liệu công từ đầu tháng trước tới hết hôm qua theo giờ +07:00; số dòng thay đổi theo ngày import.

## Bằng chứng phần C trên bản main đối chiếu

Tree của main `233ccd8` trùng tree bản `4c1a89e` đã kiểm thử trước merge. Ngày 15/12 đã kiểm tra bổ sung các ca còn thiếu trên chính source đó, không thay logic sản phẩm.

| Bộ kiểm tra | Kết quả | Phạm vi |
|---|---|---|
| API công với SQL tổng mới | 12.060 kiểm tra, 1.088 dòng, đạt | Đối chiếu DB hai công ty, tháng/trang, tenant/ID, quyền, HR khóa, CORS và không ghi công |
| api.js → No1 PHP thật → API công | 34 đạt | Cookie/CSRF thật, HR hai công ty, Admin/NV, logout và sai mật khẩu; không cấp phiên giả |
| Chrome App thật, kiểm tra bổ sung | 64 đạt | Đăng nhập thật, tháng trước, thiếu giờ ra, tháng rỗng, phân trang, thử lại, HR hai công ty, khóa HR thật và 403→401, logout mạng/CSRF lỗi |
| Frontend/build bản main | 20/20 và build đạt | API client, auth flow, header; bằng chứng bản `4c1a89e` có cùng tree main |
| SQL guard/CLI | 34 đạt | Ghép SQL, không ghi đè và kiểm tra seed |

Bộ HTTP riêng dùng router cấp phiên **chỉ để test quyền chi tiết**; bộ No1 và bộ UI dùng form/endpoint đăng nhập thật. Phép thử UI bổ sung chỉ mô phỏng lỗi mạng; khóa HR được thực hiện trong DB test riêng, không giả response 403. Khôi phục phiên UI được thử bằng remount App sau xóa token client, không tuyên bố đã thử mọi chế độ reload. Ảnh/DOM và fixture kiểm tra bổ sung lưu ngoài repo ở `/private/tmp/hrm17-c-t2-final-20261215` trên máy Trí; không coi đường dẫn local là tệp đã nộp lên GitHub. Bộ test có thể chạy lại từ repo ghi ở tài liệu No11.

Môi trường chạy: **PHP 8.3.33, MariaDB 11.7.2, Node 24.18.0, Vue 3.5.47**. Chưa kiểm chứng PHP 8.6/Node 26, MySQL 8/MariaDB 10.6 và các trình duyệt khác; không tự thay yêu cầu thầy.

## Checklist demo và việc chung còn lại

| Mã | Ca demo | Trạng thái bằng chứng |
|---|---|---|
| T2-01 | C import schema rồi seed vào DB trống | Đạt: 2 công ty, 36 NV, 1.088 dòng công ở lần import 15/12 |
| T2-02 | A đăng nhập/đăng xuất ba vai trò, khôi phục phiên | No1 đã merge/test; khung/header #28 còn review |
| T2-03 | Lỗi mạng/CSRF lúc đăng xuất | Đạt trên bản main đối chiếu: giữ phiên, báo lỗi và thử lại |
| T2-04 | B HR1 tìm/thêm phòng ban, validate và trùng mã | Đạt ở branch #25; chưa nghiệm thu main đã ghép |
| T2-05 | B HR2 và danh sách NV cơ bản | Đạt ở branch #27; chưa nghiệm thu main đã ghép |
| T2-06 | C HR1 mở Bảng công, dữ liệu khớp DB | Đạt qua App/No1 thật |
| T2-07 | C tháng trước/phân trang/thiếu giờ ra | Đạt qua App thật và đối chiếu API/SQL |
| T2-08 | C HR2 chỉ thấy NovaSoft | Đạt qua App/No1 thật |
| T2-09 | C sửa company_id/employee_id/id request | Đạt qua test HTTP: 422, không lấy dữ liệu công ty khác |
| T2-10 | C Admin/NV/chưa đăng nhập gọi API công | Đạt: 403/401, không có dữ liệu HR |
| T2-11 | C khóa HR trên DB test khi đang xem công | Đạt: phiên cũ 403, UI về đăng nhập; request sau 401 |
| T2-12 | C tháng rỗng/lỗi tải/Thử lại | Đạt qua App thật; lỗi mạng được mô phỏng |

Khi ghép #25/#27/#28, phải giữ cả ba màn HR và kiểm tra lại từ main mới. Kết quả C ở `233ccd8` không tự áp dụng cho một App.vue được sửa sau đó.

## Môi trường và trách nhiệm còn mở

Thầy ghi PHP 8.6.x (8.6.0), Vue 3.5.x (3.5.47), Node 26.x LTS (26.14.0); README yêu cầu MySQL 8+ hoặc MariaDB 10.6+.

| Thành viên | Bằng chứng đã có | Còn xác nhận |
|---|---|---|
| Mạnh | SQL/PHP ở #21; code No1 #24 được Hiền review | Môi trường theo thầy, Vue/PHP/DB trên máy mình; #28 cần B duyệt lại |
| Hiền | Vue/PHP/DB, Node 26.14.0/Vue 3.5.47; PHP 8.2.12/MariaDB 10.4.32 theo bình luận #4/#5 | PHP/DB theo yêu cầu; bản ghép main mới |
| Trí | SQL, Vue/PHP/DB và kiểm thử C trên các phiên bản thực tế ở trên | PHP/Node theo yêu cầu; không xác nhận thay máy A/B |

Giữ **#4/#5/#19 mở** cho việc chung tương ứng. Chỉ chốt #18 theo chức năng No11 đã review/merge và bằng chứng test; không đồng nghĩa môi trường hoặc checkpoint của cả nhóm đã hoàn tất.
