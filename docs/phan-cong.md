# Phân công và tiến độ — Nhóm 17, đề No5 HRM

Nguồn: [assigne_list.md](de-bai/assigne_list.md), mục No5. Đây là bảng để nhóm điền và theo dõi, không phải xác nhận các chức năng đã hoàn thành. T2/T4/T5 là hạn cuối tuần 2/4/5, có tính cộng dồn.

## Thành viên

| Vai trò | Họ tên | Phụ trách | Điểm BB + NC | Review bởi |
|---|---|---|---|---|
| A | [phamducmanh-k69](https://github.com/phamducmanh-k69) | Tài khoản và phân quyền | 12 + 1 | B |
| B | [Hiencaothanhha](https://github.com/Hiencaothanhha) | Tổ chức và hồ sơ nhân sự | 11 + 1 | C |
| C | [congtri2103](https://github.com/congtri2103) | Chấm công và nghỉ phép | 12 + 1 | A |

Mỗi người phụ trách cả DB → PHP → Vue cho nhóm chức năng của mình. Điểm là khối lượng công việc, không phải điểm chấm bài.

Cập nhật T2 ngày **16/12/2026**: No1/No7/No8/No11 đã merge, demo tự động trên main đạt. Cả ba đã xác nhận môi trường/import/demo, Mạnh đã demo lại sau nâng PHP 8.6. Xem [biên bản chốt T2 và lưu ý](chot-t2.md), [hồ sơ T2](checkpoint-t2.md).

## Chuẩn bị chung trong 1–2 buổi đầu

- [x] Chốt A/B/C và người phụ trách phần chung trên Issues #1–#10.
- [x] Chạy bộ khung PHP/Vue trên từng máy; có xác nhận cả ba tại #5/#19.
- [x] Có SQL tạo bảng và dữ liệu mẫu dùng chung.
- [x] Thống nhất cách gọi API, trả lỗi và sử dụng session.
- [ ] Thống nhất token mời nhân viên giữa B (gửi email) và A (màn đặt mật khẩu), hạn 72 giờ.

Phân công phần chung đã ghi ở Issues #1–#10. Mail/upload chỉ chốt người phụ trách trước, thực hiện theo mốc chức năng. Xem [bàn giao phần C](phan-c-t2.md); chuẩn bị code không thay thế review hoặc xác nhận chạy trên máy cả nhóm.

| Phần dùng chung cần triển khai | Người phụ trách đề xuất |
|---|---|
| `final-api/app/common/auth.php`: kiểm tra đúng vai trò, lấy company_id/employee_id từ session | A |
| `final-api/app/common/mail.php`: gửi email | A |
| Header Vue: avatar và menu con | B |
| Upload ảnh | B |
| `final-frontend/src/services/api.js`: gọi API | C |
| Hàm `work_time.php`: tính thời gian chấm công | C, theo phân công giảng viên |

Không tạo file PHP rỗng để thay thế chức năng phân quyền hoặc gửi mail. Các file dùng chung được viết và kiểm tra khi triển khai chức năng cần chúng.

## Bắt buộc cuối tuần 2

- [x] A — No1: đăng nhập/đăng xuất ba vai trò bằng tài khoản mẫu, kiểm tra quyền phía server và khung trang chủ.
- [x] B — No7: danh sách và thêm phòng ban.
- [x] B — No8: danh sách nhân viên cơ bản.
- [x] C — No11: HR xem được dữ liệu chấm công mẫu.
- [x] Chức năng đến hạn chạy từ Vue → PHP → DB; không thay bằng dữ liệu viết cứng trên giao diện.
- [x] Chuẩn bị mã nguồn, SQL mẫu, bảng phân công và demo.

## Bắt buộc bổ sung cuối tuần 4

- [ ] A — No1: quên mật khẩu.
- [ ] A — No2: Admin quản lý tài khoản công ty; khóa HR phải khóa truy cập của cả công ty.
- [ ] A — No3/No4: đăng ký công ty + HR trong transaction, gửi email kích hoạt và kích hoạt tài khoản.
- [ ] A — No13: nhân viên đặt mật khẩu qua token mời/đặt lại, hạn 72 giờ.
- [ ] B — No6: cấu hình công ty.
- [ ] B — No7: sửa phòng ban.
- [ ] B — No8: đủ bộ lọc tìm nhân viên.
- [ ] B — No9/No10: thêm/sửa nhân viên, kỹ năng, email mời/đặt lại mật khẩu và trạng thái nghỉ việc.
- [ ] C — No14: check-in/check-out bằng giờ server, tính muộn/sớm/giờ làm, lịch sử tháng và khối chấm công nhanh trên trang chủ NV.
- [ ] C — No11: lưới công tháng và sửa công có lý do.
- [ ] C — No16: tạo đơn nghỉ, tính ngày làm việc/nửa ngày, kiểm tra trùng và phép còn lại.
- [ ] C — No12: HR duyệt/từ chối đơn và gửi email thật.
- [ ] Ghép PHP + Vue, cập nhật SQL, checklist A/B/C và danh sách lỗi còn lại.

## Bắt buộc bổ sung cuối tuần 5

- [ ] A — No5: hồ sơ HR.
- [ ] B — No17: hồ sơ nhân viên, sửa số điện thoại/ảnh và đổi mật khẩu.
- [ ] C — No15: đơn nghỉ của tôi, phép còn lại và hủy đơn đúng điều kiện.
- [ ] Review chéo: A review C, B review A, C review B.
- [ ] Thử HR công ty B truy cập/sửa dữ liệu công ty A bằng cách đổi ID; phải bị chặn.
- [ ] Thử nhân viên gọi API duyệt đơn/sửa công của HR, hủy đơn của người khác; phải bị chặn.
- [ ] Thử token hết hạn, tính nghỉ trưa/nửa ngày/ngày không làm việc, đơn nghỉ trùng/vượt phép.
- [ ] Demo luồng công ty/HR → nhân viên → email mời → đặt mật khẩu → chấm công → xin nghỉ → duyệt.
- [ ] Hoàn thành hồ sơ nộp cuối kỳ theo README.

## Nâng cao tùy chọn sau khi BB đã ổn định

- [ ] A — Batch/cron xóa user chưa kích hoạt.
- [ ] B — Thêm/sửa phòng ban bằng popup.
- [ ] C — Popup sửa công và export CSV.
