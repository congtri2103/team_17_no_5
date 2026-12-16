# Hồ sơ checkpoint T2 — Nhóm 17, đề No5 HRM

Cập nhật **16/12/2026**. Điều phối: Nguyễn Công Trí (`congtri2103`), Issue #19. Yêu cầu gốc: [assigne_list.md](de-bai/assigne_list.md), mốc T2 và bảng No5.

**Đã chốt hồ sơ checkpoint T2 theo phạm vi yêu cầu.** Bản bàn giao `main` tại **71ecb4624b2a14a9450dcbb43154cd963833a363** đã merge PR #29; source sản phẩm trùng `f30990a` được kiểm thử. Cả ba đã xác nhận môi trường/import/demo, Mạnh đã chạy lại demo sau nâng PHP 8.6. Xem [biên bản chốt và lưu ý còn lại](chot-t2.md). Đây là trạng thái hoàn thành công việc/hồ sơ, không xác nhận thầy đã nhận hoặc chấm bài.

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
| Mã nguồn PHP/Vue đã ghép | `final-api/`, `final-frontend/`, main bàn giao `71ecb46` | Có |
| SQL tạo bảng + dữ liệu mẫu | `database/schema.sql`, `database/seed.sql`, [hướng dẫn](sql-chung-t2.md) | Có; import DB test mới đạt |
| Bảng phân công | [phan-cong.md](phan-cong.md), Issues/PR theo A/B/C | Có |
| Hướng dẫn cài/chạy và tài khoản | [README](../README.md), bảng dưới | Có |
| Demo các chức năng T2 | [demo-t2.md](demo-t2.md) | Trí đạt 80 ca; Mạnh/Hiền đã xác nhận demo riêng, xem [biên bản](chot-t2.md) |
| Kết quả kiểm thử | [ket-qua-kiem-thu-t2.md](ket-qua-kiem-thu-t2.md), [JSON](evidence/t2-main-results.json) | Có |
| Xác nhận môi trường từng máy | [xac-nhan-moi-truong-t2.md](xac-nhan-moi-truong-t2.md), Issue #5 | Cả ba đạt; có nguồn xác nhận trong [biên bản](chot-t2.md) |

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

## Checklist chốt T2

- [x] Code No1/No7/No8/No11 đã review và merge.
- [x] SQL mẫu, bảng phân công, tài khoản và hướng dẫn đã có.
- [x] Bản main chung đã được kiểm tra tự động toàn luồng.
- [x] Máy Trí có báo cáo phiên bản đúng yêu cầu và kết quả chạy thật.
- [x] Mạnh xác nhận môi trường đạt, import và demo lại trên PHP 8.6: [phiên bản](https://github.com/congtri2103/team_17_no_5/issues/5#issuecomment-7746069099), [demo](https://github.com/congtri2103/team_17_no_5/issues/19#issuecomment-7766711611).
- [x] Hiền xác nhận PHP 8.6/MariaDB 11.4.5, import và demo: [báo cáo](https://github.com/congtri2103/team_17_no_5/issues/5#issuecomment-7763808561).
- [x] Nhóm trưởng chốt bản demo theo bằng chứng cả ba; [lưu ý kiểm thử của Hiền](chot-t2.md#lưu-ý-kiểm-thử-còn-tồn-tại) được ghi rõ để chốt #19.

#4/#5/#19 được chốt dựa trên xác nhận của thành viên và [biên bản T2](chot-t2.md). PR #29 đã được Mạnh Approve và merge; các bản xác nhận PHP/DB cũ vẫn giữ làm lịch sử. Test auth CLI có cảnh báo và frontend từng chập chờn theo báo cáo Hiền; đã ghi nhận, chưa sửa nguyên nhân. Các nghiệp vụ T4/T5 giữ nguyên mốc.
