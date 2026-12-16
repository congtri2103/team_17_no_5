# Chốt hồ sơ T2 - Nhóm 17, đề No5 HRM

Ngày chốt: **16/12/2026**. Điều phối: Nguyễn Công Trí (`congtri2103`). Phạm vi T2: No1 đăng nhập/đăng xuất, quyền server và khung trang chủ; No7 danh sách/thêm phòng ban; No8 danh sách nhân viên cơ bản; No11 xem công mẫu; SQL, phân công và demo.

## Bản chung được chốt

- Nhánh chính: `main`, bản bàn giao **71ecb4624b2a14a9450dcbb43154cd963833a363**, sau khi [PR #29](https://github.com/congtri2103/team_17_no_5/pull/29) được Mạnh Approve đúng commit và merge.
- Source sản phẩm trong bản này trùng `f30990a78960d2171a22ead6638319206d839ae2` đã kiểm thử. PR #29 chỉ bổ sung hồ sơ/công cụ môi trường và bỏ hai lời gọi `curl_close()` trong test. Đợt chốt hiện tại chỉ cập nhật tài liệu; giữ nguyên source/SQL đã nghiệm thu.
- Trí chốt bộ hồ sơ theo các xác nhận bên dưới và yêu cầu chốt T2 của nhóm trưởng. Hồ sơ sẵn dùng cho checkpoint; tài liệu này không ghi rằng đã gửi hoặc được thầy chấm.

## Xác nhận của từng thành viên

| Thành viên | PHP / Node LTS / Vue / DB server | Import / demo | Nguồn |
|---|---|---|---|
| Trí | 8.6.0 / 26.14.0 Lithium / 3.5.47 / MariaDB 11.7.2 | SQL tổng và demo App 80 ca đạt trên runtime dự án | [Môi trường JSON](evidence/t2-environment-congtri2103.json), [báo cáo](ket-qua-kiem-thu-t2.md) |
| Mạnh | 8.6.0 / 26.14.0 Lithium / 3.5.47 / MySQL 8.0.43 | Đã xác nhận import; sau nâng PHP đã demo lại toàn T2 trên main, đủ 3 vai trò và quyền 403, không phát sinh lỗi | [Import](https://github.com/congtri2103/team_17_no_5/issues/4#issuecomment-7745061865), [phiên bản đạt](https://github.com/congtri2103/team_17_no_5/issues/5#issuecomment-7746069099), [demo PHP 8.6](https://github.com/congtri2103/team_17_no_5/issues/19#issuecomment-7766711611) |
| Hiền | 8.6.0 NTS x64 / 26.14.0 Lithium / 3.5.47 / MariaDB 11.4.5 | Import DB mới đạt; 3 vai trò, No7/No8/No11, tách công ty, khóa HR và quyền API đạt | [Xác nhận đầy đủ + JSON](https://github.com/congtri2103/team_17_no_5/issues/5#issuecomment-7763808561) |

Mạnh ghi bản main trong xác nhận demo cuối, không cung cấp SHA riêng cho lần đó. Báo cáo phiên bản của Mạnh ghi `f30990a`; báo cáo Hiền ghi `9a978e4` (đầu PR #29), source sản phẩm trùng bản đã kiểm thử. Không thay SHA hoặc số test trong bằng chứng gốc. Cả ba có `versions_pass: true`; kết quả từng máy được ghi theo chính thành viên xác nhận, không suy ra từ máy Trí.

## Lưu ý kiểm thử còn tồn tại

Các mục dưới đây được ghi nhận từ [báo cáo Hiền](https://github.com/congtri2103/team_17_no_5/issues/5#issuecomment-7763808561); không có báo cáo lỗi chặn luồng nghiệp vụ T2. Không coi việc ghi nhận là đã sửa nguyên nhân.

| Mục | Quan sát / tác động | Cách chạy lại đã được báo cáo / theo dõi |
|---|---|---|
| Test auth CLI trên PHP 8.6 | Với `php.ini-development`, `tests/test_auth.php` đặt `session.use_cookies=0`, phát cảnh báo `session_set_cookie_params()` rồi `headers already sent`, có lần báo lỗi 401. Endpoint thật trên `php -S` vẫn đạt cookie/CSRF và đăng nhập. | Hiền báo chạy với `-d display_errors=0 -d log_errors=0` được 27/27. Đây là cách chạy lại của báo cáo, không phải sửa nguyên nhân. A phụ trách rà soát harness khi chỉnh test; không thay cấu hình endpoint để che lỗi. |
| Frontend test chập chờn | Một lần đầu ở worktree mới có 6/35 ca lỗi, chưa thu đủ chi tiết; 12 lần chạy lại đều 35/35, gồm 5 lần xóa cache Vite. | Chưa xác định nguyên nhân. Nếu lặp lại, giữ log/tên ca, môi trường và trạng thái cache; giả thuyết Vite server chạy song song dùng chung cache chưa được chứng minh. Build và demo UI được Hiền xác nhận đạt. |
| Phạm vi trình duyệt | Trí dùng Chrome, Hiền dùng Edge; chưa có xác nhận Firefox/Safari/trình đọc màn hình. | Giữ giới hạn kiểm chứng này trong hồ sơ; không ghi thành đã thử tất cả trình duyệt. |

## Checklist bàn giao

- [x] No1/No7/No8/No11 đã ghép và review chéo A review C, B review A, C review B.
- [x] Có mã nguồn, `database/schema.sql`, `database/seed.sql`, [bảng phân công](phan-cong.md), [hướng dẫn chạy](../README.md), tài khoản và [kịch bản demo](demo-t2.md).
- [x] Cả ba đã gửi bằng chứng môi trường đạt, import và demo trên máy riêng; Mạnh đã demo lại sau nâng PHP.
- [x] Đã ghi lưu ý kiểm thử của Hiền, không gắn nhãn đã sửa.
- [x] Nhóm trưởng chốt bản chung và hồ sơ theo các xác nhận; #4/#5/#19 được chốt bằng các bằng chứng liên kết ở trên.

Chỉ chốt checkpoint T2. Mail, upload, sửa công, check-in/out và nghỉ phép theo T4/T5; không đánh dấu các chức năng đó hoàn thành ở đợt này.
