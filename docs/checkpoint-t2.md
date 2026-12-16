# Hồ sơ checkpoint T2 — Nhóm 17, đề No5 HRM

Cập nhật **16/12/2026**. Điều phối: Nguyễn Công Trí (`congtri2103`), Issue #19. Yêu cầu gốc: [assigne_list.md](de-bai/assigne_list.md), mốc T2 và bảng No5.

**Code của cả ba phần A/B/C đã review và merge đầy đủ.** Bản sản phẩm đối chiếu là `main` tại **f30990a78960d2171a22ead6638319206d839ae2**. Demo tự động toàn luồng trên máy Trí đã đạt bằng đúng bộ phiên bản yêu cầu. Chưa tự xác nhận môi trường/demo trên máy Mạnh hoặc Hiền; hai xác nhận đó vẫn cần để chốt toàn bộ checkpoint.

## Trạng thái chức năng T2

| Người | Chức năng T2 | Bằng chứng đã merge | Trạng thái |
|---|---|---|---|
| A — Phạm Đức Mạnh | No1 đăng nhập/đăng xuất ba vai trò, quyền server, khung trang chủ/header | #20, #24, #28; được B review | Xong phần chức năng |
| B — Cao Ngọc Thanh Hiền | No7 danh sách và thêm phòng ban | #25; C review lại bản ghép | Xong phần chức năng |
| B — Cao Ngọc Thanh Hiền | No8 danh sách nhân viên cơ bản | #27; C Approve đúng `4c412d2`, đã merge | Xong phần chức năng |
| C — Nguyễn Công Trí | No11 HR xem công mẫu, API client, ghép màn công | #11, #21, #23, #26; Mạnh Approve đúng `6931e36` của #26 | Xong phần chức năng |

Vòng review: **A review C, B review A, C review B**. SQL chung đã merge qua #21; dữ liệu thật đủ hai công ty, vai trò và các màn T2. Bản main hiện có cả Phòng ban / Nhân viên / Bảng công trong khung HR; không còn phải chờ ghép #25/#27 hoặc duyệt #26 như các bản checklist cũ.

## Hồ sơ nộp đã chuẩn bị

| Mục thầy yêu cầu T2 | Đường dẫn / bằng chứng | Trạng thái |
|---|---|---|
| Mã nguồn PHP/Vue đã ghép | `final-api/`, `final-frontend/`, main `f30990a` | Có |
| SQL tạo bảng + dữ liệu mẫu | `database/schema.sql`, `database/seed.sql`, [hướng dẫn](sql-chung-t2.md) | Có; import DB test mới đạt |
| Bảng phân công | [phan-cong.md](phan-cong.md), Issues/PR theo A/B/C | Có |
| Hướng dẫn cài/chạy và tài khoản | [README](../README.md), bảng dưới | Có |
| Demo các chức năng T2 | [demo-t2.md](demo-t2.md) | 80 ca App tự động đạt trên máy Trí; chờ nhóm xác nhận để nộp |
| Kết quả kiểm thử | [ket-qua-kiem-thu-t2.md](ket-qua-kiem-thu-t2.md), [JSON](evidence/t2-main-results.json) | Có |
| Xác nhận môi trường từng máy | [xac-nhan-moi-truong-t2.md](xac-nhan-moi-truong-t2.md), Issue #5 | Trí đạt; chờ báo cáo mới Mạnh/Hiền |

Không thêm báo cáo cuối kỳ T5 hoặc nghiệp vụ T4/T5 vào phần nộp T2. Ngày nộp theo thông báo thầy, không tự đặt hạn ngày lịch ở đây.

## Tài khoản demo

Chỉ dùng với dữ liệu seed của nhóm; Admin/HR để trống ô Mã công ty.

| Vai trò | Tài khoản | Mật khẩu | Mã công ty |
|---|---|---|---|
| Admin | `admin001` | `AdminDemo@123` | để trống |
| HR TechViet | `hr1@company1.demo` | `HrDemo@123` | để trống |
| HR NovaSoft | `hr2@company2.demo` | `Hr2Demo@123` | để trống |
| NV TechViet | `nv0002@techviet.example.com` | `Demo@12345` | `techviet` |
| NV NovaSoft | `nv0002@novasoft.example.com` | `Demo@12345` | `novasoft` |

Một URL dùng chung, route theo tài khoản. Muốn thử đồng thời nhiều vai trò, dùng các profile trình duyệt riêng. Seed có NV0017 chưa đặt mật khẩu và NV0018 đã nghỉ việc để kiểm tra bị chặn; không dùng làm tài khoản đăng nhập thành công.

## Kiểm chứng bản main chung ngày 16/12

Runtime trên máy Trí: **PHP 8.6.0, Node 26.14.0 LTS (Lithium), Vue 3.5.47, MariaDB 11.7.2**. PHP chạy trong container riêng của dự án, Node portable trên macOS; PHP hệ thống cũ không bị thay thế.

| Bộ kiểm tra | Kết quả |
|---|---|
| SQL tổng A/B/C và đối chiếu dữ liệu | 4.539 kiểm tra đạt; 2 công ty, 36 NV, 1.120 dòng công |
| SQL guard/CLI | 34 đạt |
| API phòng ban | 136 đạt, sạch cảnh báo curl_close trên PHP mới |
| API danh sách NV | 285 đạt, sạch cảnh báo curl_close trên PHP mới |
| API công / đối chiếu từng dòng | 12.414 đạt |
| No1 thật → api.js → công | 34 đạt |
| Nghiệm thu No1: session/khóa/nghỉ/chưa mật khẩu | 42 đạt |
| Frontend Node 26 / build | 35/35, build đạt |
| App thật, đủ No1/No7/No8/No11 | 80 ca đạt |

Demo tự động đăng nhập thật, thêm/validate/trùng mã phòng ban rồi qua Nhân viên/Bảng công trong cùng phiên; HR hai công ty, Admin/NV, cookie/CSRF, rỗng/lỗi/Thử lại, logout lỗi và khóa HR thật. Dữ liệu đọc từ PHP/DB, không viết cứng trên giao diện. Fixture chỉ mô phỏng lỗi mạng; URL API được điều phối sang DB test riêng. Không dùng router cấp phiên giả cho bộ No1/UI. [Phạm vi và giới hạn chi tiết](ket-qua-kiem-thu-t2.md).

Kết quả C ngày 15/12 (12.060 API, 1.088 dòng, 67 ca UI bổ sung) là lịch sử. Số dòng tăng theo ngày tạo seed; không coi khác số dòng là lỗi. Không suy ra đã thử Firefox/Safari/trình đọc màn hình hoặc máy A/B từ kết quả này.

## Việc cần xác nhận trước khi tuyên bố xong toàn bộ T2

- [x] Code No1/No7/No8/No11 đã review và merge.
- [x] SQL mẫu, bảng phân công, tài khoản và hướng dẫn đã có.
- [x] Bản main chung đã được kiểm tra tự động toàn luồng.
- [x] Máy Trí có báo cáo phiên bản đúng yêu cầu và kết quả chạy thật.
- [ ] Mạnh gửi xác nhận môi trường/import/demo trên máy mình theo mẫu Issue #5.
- [ ] Hiền gửi báo cáo môi trường mới đạt yêu cầu, import/demo trên máy mình.
- [ ] Cả nhóm xác nhận bản demo dùng nộp và lỗi còn lại (nếu có) tại #19.

#4/#5/#19 tiếp tục theo dõi các xác nhận cá nhân/nhóm còn thiếu. Không giữ ô chức năng chưa hoàn thành chỉ vì trạng thái cũ chưa được cập nhật; cũng không tick thay kết quả trên máy thành viên khác. Bản bổ sung script kiểm tra môi trường, hai dòng sửa test và hồ sơ này cần review trước khi ghép.
