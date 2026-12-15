# Bàn giao T2 — Nhóm 17, đề No5 HRM

Điều phối: Nguyễn Công Trí (`congtri2103`), Issue #19. Căn cứ [mốc T2 và phân công No5](de-bai/assigne_list.md). Bản theo dõi ngày **11/12/2026**, chưa phải xác nhận cả nhóm hoàn thành checkpoint.

## Cập nhật phần A/C ngày 15/12/2026

PR #24 đã được Hiền duyệt và merge (`bd345ce`). Nhánh PR #23 đã ghép main này, xử lý xung đột `App.vue` với nguyên logic phiên/đăng nhập/đăng xuất của A; HR có đường vào bảng công và callback 401/403 về đăng nhập. Mạnh đã duyệt phần C tại `5e686c3`; bản đồng bộ mới có bằng chứng kiểm thử bên dưới và trong [bàn giao No11](phan-c-no11-t2.md).

Kiểm tra bản ghép: 12.060 API công / 1.088 dòng thật, 34 login/API thật, 56 ca giao diện App (có lỗi mạng/CSRF logout), 20 frontend, build và 34 SQL guard đều đạt. PHP 8.3.33/MariaDB 11.7.2/Node 24.18.0/Vue 3.5.47; chưa thay xác nhận đúng môi trường theo thầy. Phần B và các ô nghiệm thu toàn nhóm trong bản theo dõi 11/12 dưới đây chưa được xác nhận lại ở lần sửa xung đột này. PR #26 cần đồng bộ main mới trước khi ghép header.

## Bản theo dõi tại ngày 11/12/2026

## Bản mã và phạm vi

- Repo: https://github.com/congtri2103/team_17_no_5 ; nhánh chính: `main`.
- Main đối chiếu: `11218528f8fceeb1c0b7b29007570352575023ed` (đã có SQL chung #21, auth #20, header #22).
- Phần C bàn giao ở `feature/c-attendance-t2`, [PR #23](https://github.com/congtri2103/team_17_no_5/pull/23), sẵn sàng để Mạnh review code C độc lập. Chưa merge/nghiệm thu trước khi A được duyệt và ghép đăng nhập/trang chủ; Ready for review không thay demo toàn luồng.
- [Bảng phân công](phan-cong.md), [hướng dẫn chạy chung](../README.md), [SQL/tài khoản mẫu](sql-chung-t2.md), [bàn giao No11](phan-c-no11-t2.md).

| Người | Chức năng T2 | Bằng chứng hiện có | Còn lại trước nghiệm thu |
|---|---|---|---|
| A — Phạm Đức Mạnh | No1 đăng nhập/đăng xuất ba vai trò, quyền server, khung trang chủ | Auth #20 đã merge; API và form ở [PR #24](https://github.com/congtri2103/team_17_no_5/pull/24) | Sửa lỗi đăng xuất UI và bổ sung test/tài liệu theo review của Hiền; review lại/merge, nối các màn HR |
| B — Cao Ngọc Thanh Hiền | No7 danh sách/thêm phòng ban | [PR #25](https://github.com/congtri2103/team_17_no_5/pull/25) được C Approve, 131 test backend/24 frontend và build; C còn thử 41 ca UI | Chưa merge; ghép đăng nhập thật, demo từ main chung |
| B — Cao Ngọc Thanh Hiền | No8 danh sách nhân viên cơ bản | [Issue #17](https://github.com/congtri2103/team_17_no_5/issues/17) | Chưa có bằng chứng nghiệm thu ở thời điểm lập tài liệu; B cập nhật PR/demo khi bàn giao |
| C — Nguyễn Công Trí | No11 HR xem dữ liệu công mẫu | API/Vue và test trong PR #23; kết quả bên dưới | Chờ No1 được duyệt, ghép trang chủ HR và Mạnh review/demo trước merge |

Phần C chỉ đọc công, không làm kèm check-in/out, lưới tháng đầy đủ/sửa công, nghỉ phép, export CSV hoặc popup mốc sau. Mỗi người phụ trách DB → PHP → Vue cho phần mình; review theo A review C, B review A, C review B.

## Bộ hồ sơ T2

| Mục cần nộp | Đường dẫn / cách chuẩn bị | Trạng thái |
|---|---|---|
| Mã nguồn PHP + Vue đã ghép | `final-api/`, `final-frontend/`, ghi SHA main dùng demo | Chờ ghép các PR đã review; không dùng riêng branch C thay toàn bộ bản nghiệm thu |
| SQL tạo bảng và dữ liệu mẫu | `database/schema.sql`, `database/seed.sql`; hướng dẫn `docs/sql-chung-t2.md` | Đã merge và có xác nhận SQL của cả ba |
| Bảng phân công | `docs/phan-cong.md`, Issues và PR gắn từng người | Có tài liệu, giữ nguyên quyền sở hữu chức năng A/B/C |
| Hướng dẫn chạy/tài khoản | README và bảng demo bên dưới | Có; từng người còn xác nhận đúng môi trường |
| Demo các chức năng T2 | Checklist bên dưới, ghi kết quả và SHA main sau khi ghép | Chưa nghiệm thu toàn nhóm |

Không tự thêm báo cáo cuối kỳ hoặc chức năng T4/T5 vào hồ sơ T2. Hạn ngày lịch theo thông báo thầy; tài liệu này không tự đặt ngày nộp.

## Tài khoản demo

Chỉ dùng với DB mẫu của nhóm.

| Vai trò | Định danh | Mã công ty nếu là NV | Mật khẩu |
|---|---|---|---|
| Admin | `admin001` | — | `AdminDemo@123` |
| HR TechViet | `hr1@company1.demo` | — | `HrDemo@123` |
| HR NovaSoft | `hr2@company2.demo` | — | `Hr2Demo@123` |
| NV TechViet | `nv0002@techviet.example.com` | `techviet` | `Demo@12345` |
| NV NovaSoft | `nv0002@novasoft.example.com` | `novasoft` | `Demo@12345` |

NV0017 chưa đặt mật khẩu, NV0018 đã nghỉ; dùng làm ca bị chặn, không làm tài khoản đăng nhập thành công. Seed công tạo từ đầu tháng trước đến hết hôm qua theo giờ +07:00 nên ghi lại khoảng ngày và số dòng tại lúc import.

## Checklist demo sau khi ghép main

Các ô dưới đây dành cho **luồng qua giao diện thật trên main chung**, không tick từ test session giả hoặc chỉ từ việc file đã tồn tại.

| Mã | Người chạy / thao tác | Kết quả cần đạt | Đã xác nhận |
|---|---|---|---|
| T2-01 | C nhập schema rồi seed vào DB mới | Có 2 công ty, 36 NV và công 1–2 tháng; không cần dữ liệu viết cứng trên Vue | [ ] |
| T2-02 | A đăng nhập/đăng xuất Admin, HR, NV và tải lại trang | Đúng trang chủ, cookie phiên; đăng xuất thành công thì tải lại không vào lại | [ ] |
| T2-03 | A ngắt kết nối lúc đăng xuất | Báo chưa đăng xuất thành công; không giả vờ đã kết thúc phiên | [ ] |
| T2-04 | B dùng HR1 xem/tìm/thêm phòng ban | Đọc DB, lỗi dưới từng ô, mã trùng cùng công ty bị chặn | [ ] |
| T2-05 | B dùng HR2 thêm cùng mã, xem nhân viên cơ bản | Dữ liệu riêng công ty; danh sách nhân viên lấy từ DB | [ ] |
| T2-06 | C dùng HR1 mở Bảng công từ trang chủ | Tháng, mã/tên NV, ngày/giờ/phút khớp DB TechViet | [ ] |
| T2-07 | C chuyển tháng/phân trang, xem dòng thiếu giờ ra | Đọc lại API, giữ định dạng giờ server và nhãn rõ ràng | [ ] |
| T2-08 | C dùng HR2 mở Bảng công | Chỉ nhận NV/công NovaSoft, không dữ liệu TechViet | [ ] |
| T2-09 | C sửa company_id/employee_id/id trong request | API từ chối tham số, không lấy công ty khác | [ ] |
| T2-10 | C dùng Admin/NV/chưa đăng nhập gọi API công của HR | 403/401, không trả dữ liệu HR | [ ] |
| T2-11 | C khóa HR trên DB demo, gọi lại bằng phiên cũ | 403 rồi 401; giao diện về luồng đăng nhập của A sau khi được ghép | [ ] |
| T2-12 | C thử tháng rỗng, lỗi mạng và Thử lại | Hiển thị tải/rỗng/lỗi đúng, không dùng dữ liệu giả | [ ] |

Sau khi chạy, ghi **người chạy — phiên bản — SHA main — ca đạt/lỗi — PR sửa lỗi** trong Issue #19. Đọc lại trạng thái PR/Issue vì bảng trên là ảnh chụp tiến độ 11/12/2026.

## Bằng chứng phần C đã kiểm tra

- PR #11 và #21 được Mạnh Approve, đã merge: SQL, công cụ ghép và API client. Xác nhận SQL Mạnh/Hiền ở PR #21 và Issue #4. Ghi nhận phiên bản thấp hơn yêu cầu của từng máy trong Issue #5, không coi xác nhận import là xác nhận đúng phiên bản.
- Ngày 11/12: DB mới `hrm17_c_attendance_test_finish_20261211`, MariaDB 11.7.2/PHP 8.3.33, Node 24.18.0/Vue 3.5.47: **11.180 kiểm tra HTTP đạt**, **1.008 dòng công**, **17/17 test frontend**, build đạt.
- Test mới `final-api/tests/attendance-login-http.mjs`: **34 kiểm tra đạt** với endpoint PHP No1 thật từ commit `3ff30c4` của PR #24 và `api.js` thật, không cấp session giả. Hai HR đăng nhập/khôi phục phiên/xem công/đăng xuất; Admin/NV bị chặn; logout CSRF sai không hủy phiên, lấy lại token thật rồi logout thành công. Mã A chỉ được đưa vào webroot tạm để test, không commit vào C.
- Kết quả Chrome màn C trước đó và hướng dẫn chạy lại nằm trong `docs/phan-c-no11-t2.md`. Các test HTTP này không thay cho demo No1 qua giao diện; lỗi `handleLogout` ở PR #24 vẫn do A sửa và B review.

## Việc môi trường còn mở (#5)

Yêu cầu thầy ghi PHP 8.6.x (8.6.0), Vue 3.5.x (3.5.47), Node 26.x LTS (26.14.0). README yêu cầu MySQL 8+ hoặc MariaDB 10.6+. Không tự thay yêu cầu theo bản đã cài.

| Thành viên | Kết quả đã báo | Phần còn xác nhận |
|---|---|---|
| Mạnh | SQL/test trên MySQL 8.0.43 + PHP 8.2.12 ở PR #21 | PHP đúng yêu cầu; xác nhận Vue/PHP/DB và No1 sau bản sửa |
| Hiền | Vue/PHP/DB, Node 26.14.0/Vue 3.5.47, PHP 8.2.12/MariaDB 10.4.32 ở #4/#5 | PHP và DB theo mức yêu cầu, demo từ main đã ghép |
| Trí | Vue/PHP/DB và test phần C trên PHP 8.3.33/MariaDB 11.7.2/Node 24.18.0 | PHP/Node theo yêu cầu và demo đăng nhập/giao diện chung |

Giữ #5 và #19 mở cho các mục này. Không tick thay kết quả của thành viên khác.
