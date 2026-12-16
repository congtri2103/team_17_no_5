# Bàn giao phần làm chung C — chuẩn bị T2

Phụ trách: congtri2103. Review: phamducmanh-k69. Liên quan Issues #3, #4, #5, #7.

## Trạng thái bàn giao ngày 16/12/2026

| Phần C | Đã bàn giao | Còn phối hợp |
|---|---|---|
| #3 SQL công | Đã review/merge qua #11; issue đã đóng | Giữ SQL cùng hợp đồng A/B khi mốc sau thay đổi |
| #4 SQL chung | Hai file tổng thật đã review/merge qua #21; cả ba có bằng chứng import | Cả ba đã xác nhận; nguồn trong [biên bản T2](chot-t2.md) |
| #5 bộ khung/môi trường | Vue, hướng dẫn và kiểm thử Vue → PHP → DB trên máy Trí | Cả ba đạt PHP 8.6/Node 26 LTS, có import/demo riêng; [biên bản](chot-t2.md) |
| #7 API client | Đã review/merge qua #11; issue đã đóng; 34 ca No1 thật đạt | Các nghiệp vụ sau tiếp tục dùng cùng client |
| #18 No11 | Đã review/merge qua #23, HR xem công thật hai công ty | Hồ sơ/demo xem tài liệu No11 và checkpoint; main chung đã demo tự động ngày 16/12; xem hồ sơ T2 |

Auth/mail do A, header/upload do B; A đã nối header vào khung qua #28. Không làm check-in/out, sửa công, nghỉ phép hoặc work_time.php T4 trong T2. Kết quả cũ trong các mục dưới là lịch sử thử nghiệm; [hồ sơ T2](checkpoint-t2.md) và [No11](phan-c-no11-t2.md) ghi trạng thái hiện tại.

## Hợp đồng SQL A/B/C

B cung cấp bảng `companies`, `employees` và dữ liệu mẫu; A cung cấp `users` cùng dữ liệu tài khoản. Tên cột theo đặc tả. Phần C không giả định ID/mã công ty; seed JOIN dữ liệu thật.

Để DB chặn liên kết khác tenant, schema C dùng khóa ghép:

- ID và FK là `INT UNSIGNED`; nếu A/B thống nhất kiểu khác, phải sửa đồng bộ trước khi ghép.
- `companies.id`: primary key.
- `employees`: có `id`, `company_id`, `join_date`, `status`, `password`, cùng UNIQUE `(company_id, id)`.
- `users`: có `id`, `company_id`, cùng UNIQUE `(company_id, id)`.
- `companies`: cấu hình `work_start`, `work_end`, `break_start`, `break_end`, `late_grace_minutes`, `work_days` theo đề.
- Giờ làm trong cùng ngày; nghỉ trưa cùng NULL hoặc cùng có giá trị hợp lệ.

Cần thống nhất schema tổ chức B trước schema tài khoản A rồi bảng công C. Nếu A/B thêm quan hệ vòng như trưởng phòng, các ALTER tương ứng phải được nhóm sắp xếp sau khi bảng được tham chiếu đã tạo; công cụ tập hợp không tự sửa schema hoặc giải quyết vòng tham chiếu.

### Dữ liệu công mẫu

`database/parts/c_attendances_seed.sql` lấy nhân viên đang làm, đã có mật khẩu, từ hai công ty trở lên. Nếu thiếu dữ liệu này, CHECK của bảng tạm `c_seed_ready` báo lỗi; cần nhập seed A/B trước.

Công được tạo từ đầu tháng trước đến hết hôm qua theo giờ +07:00; không trước ngày vào làm, chỉ ngày làm việc cấu hình từng công ty. Có đúng giờ, muộn, sớm, thiếu giờ ra; tính phút dựa giờ thực và phần giao nghỉ trưa, hỗ trợ công ty không nghỉ trưa. Ca quá ngắn không bị thêm độ lệch làm giờ ra trước giờ vào. Không UPDATE/DELETE công có sẵn; import trùng báo lỗi.

Bảng công giữ các cột theo đề (kể cả edited_by/reason), nhưng không triển khai thao tác sửa công tại bước này.

## Tập hợp SQL A/B/C

SQL thật A/B đã vào `main` qua PR #12 và #13. `database/schema.sql`, `database/seed.sql` đã ghép từ các file đó và phần C; xem [hướng dẫn SQL chung T2](sql-chung-t2.md) để import, kiểm tra tài khoản và ghép lại khi có thay đổi. Các kiểm thử fixture bên dưới là kết quả trước đó, không thay kết quả kiểm tra bản tổng thật.

Chuẩn bị bốn file SQL thành phần:

- Schema B: tổ chức/nhân viên.
- Schema A: tài khoản.
- Seed B: công ty/nhân viên.
- Seed A: tài khoản/mật khẩu mẫu.

Các phần seed không tự START/COMMIT, không chứa DDL thường; transaction do seed tổng quản lý. File C có CREATE/DROP TEMPORARY TABLE theo cơ chế bảng tạm MySQL. Dữ liệu mẫu thực sự vẫn do từng người chịu trách nhiệm; không dùng file trong `final-api/tests/fixtures` thay SQL A/B.

Từ gốc repo, dùng đường dẫn thật đến các file đã bàn giao:

```sh
mkdir sql-output
php database/assemble.php --b-schema=database/parts/b_organization.sql --a-schema=database/parts/a_accounts.sql --b-seed=database/parts/b_organization_seed.sql --a-seed=database/parts/a_accounts_seed.sql --out-dir=sql-output
```

Công cụ kiểm tra đủ input trước khi viết, ghép B → A → C, không chạy SQL, không ghi đè file tổng đã có SQL. Có thể dùng `--out-dir=thu-muc-trong` để xuất bản mới, review diff rồi cập nhật hai file tổng. Khi thiếu A/B, dừng với lỗi rõ ràng và giữ file hiện tại.

Bộ kiểm tra seed bỏ qua chuỗi có quote, identifier có backtick và comment MySQL (`-- `, `#`, `/* ... */`) khi nhận diện câu lệnh DDL/transaction. Keyword nằm trong dữ liệu như `'CREATE account'` không bị báo nhầm; nội dung gốc vẫn được giữ nguyên khi ghép. Executable comment `/*! ... */`/`/*M! ... */` vẫn được kiểm tra vì có thể thực thi SQL. Chạy regression test từ gốc repo bằng `php database/tests/assemble.php`.

Chỉ sau khi review bản tổng mới import trên DB phát triển trống:

```sh
mysql -u root -p ten_db_test < database/schema.sql
mysql -u root -p ten_db_test < database/seed.sql
```

Tài khoản demo lấy từ seed thật A/B, được ghi trong [hướng dẫn SQL chung](sql-chung-t2.md#tài-khoản-demo).

## Lớp gọi API cho A/B

```js
import { apiRequest, setCsrfToken } from './services/api.js'

// API mẫu đã có sẵn từ thầy:
const data = await apiRequest('/app/controller/announcement.php', {
  query: { page: 1, per_page: 5, q: 'từ khóa' },
})

// Ví dụ POST vào API mẫu, không phải API nghiệp vụ mới:
await apiRequest('/app/controller/announcement.php', {
  method: 'POST', body: { title: 'Tiêu đề', content: 'Nội dung' },
})

// Token thật do endpoint No1 của A trả sau đăng nhập/khôi phục phiên:
setCsrfToken(tokenThatTuServer)
// Đăng xuất hoặc session hết hạn:
setCsrfToken(null)
```

- `apiRequest()` trả `data` trong JSON của thầy; lỗi là `ApiError` có `status`, `errors` theo trường.
- Cookie session luôn `credentials: include`. Token CSRF chỉ gửi với thao tác ghi khi A đã cấp; không tự bịa token/endpoint đăng nhập, không lưu localStorage.
- 401/403 xóa token trong bộ nhớ; màn hình của A xử lý đăng nhập lại theo lỗi, client không tự redirect hoặc retry POST.
- GET/HEAD không gửi body; POST/PUT dùng JSON hoặc FormData, không tự đặt boundary multipart.
- Chỉ nhận đường dẫn controller nội bộ; URL backend cấu hình trong `.env.local`. HTTP redirect bị chặn để không chuyển credential/token sang URL ngoài.
- Có thể truyền `signal` từ AbortController. Lỗi mạng có status 0, JSON sai giữ HTTP status, validation giữ `errors`.

Tên controller cho phép chữ thường, số, `_` và `-` (ví dụ `leave_v2.php`, `time-off.php`); vẫn chặn thư mục con, traversal và URL ngoài. Hủy request giữ nguyên lỗi/reason thực tế, kể cả hủy khi đang đọc response body, để không hiển thị nhầm thành lỗi mạng hoặc JSON.

Hỗ trợ FormData chỉ là khả năng của client, không triển khai upload hoặc hồ sơ mốc sau. Endpoint auth chính thức đã có qua #24; bộ `attendance-login-http.mjs` kiểm tra cookie/CSRF và quyền bằng endpoint thật, không cấp phiên giả. Unit test client vẫn dùng response giả để kiểm tra từng nhánh lỗi.

## Kiểm thử có thể chạy lại

### Frontend và HTTP

Từ `final-frontend`:

```sh
npm ci
npm test
npm run build
# PHP/DB mẫu cần chạy trước theo README:
npm run test:php
```

Nếu backend cổng khác, dùng biến môi trường `API_TEST_BASE_URL` khi chạy test HTTP. Test dùng đúng API announcement nguyên bản của thầy, tạo/xóa bản ghi riêng.

### SQL C trong `final-api`

Dùng MySQL/MariaDB test riêng và tạo DB **trống** tên `hrm17_c_test`:

```sh
mysql -u root -p -e "CREATE DATABASE hrm17_c_test CHARACTER SET utf8mb4;"
cd final-api
php tests/c-attendances.php --database=hrm17_c_test
```

Kết nối mặc định root/password rỗng tại 127.0.0.1:3306. Nếu khác, cấu hình biến môi trường `HRM_TEST_HOST`, `HRM_TEST_PORT`, `HRM_TEST_USER`, `HRM_TEST_PASSWORD` trong môi trường riêng, không commit mật khẩu. Test từ chối tên DB không có tiền tố `hrm17_c_test` hoặc DB đã có bảng, không xóa dữ liệu của bạn.

Test tự tạo fixture A/B tối thiểu chỉ để C kiểm tra: hai công ty có ID không tuần tự, lịch/giờ/nghỉ khác nhau; đủ loại trạng thái NV. Đối chiếu từng dòng công bằng cách tính độc lập; thử duplicate, sai tenant, người sửa công khác công ty, thiếu lý do và giờ ra qua ngày. Không coi fixture này là SQL phần A/B đã hoàn thành.

### Kết quả thực tế

Đã chạy trong môi trường kiểm thử riêng:

- MySQL 8.4.13 + PHP 8.3.37 (Docker), Node 24.18.0 trên máy; Vue 3.5.47. Đây chưa phải xác nhận đúng bộ phiên bản PHP 8.6/Node 26 theo mốc thầy.
- SQL C: 3.973 assertion đạt, 990 dòng công trên fixture 2 công ty/40 nhân viên, gồm 145 dòng muộn, 89 dòng sớm, 42 thiếu giờ ra, 735 dòng đúng giờ. Một dòng có thể vừa muộn vừa sớm nên các nhóm không cộng thành tổng số dòng.
- Tính độc lập từng dòng theo lịch công ty; chặn duplicate, sai công ty/NV/người sửa, thiếu lý do, giờ ra qua ngày; import lặp không ghi đè dữ liệu.
- Công cụ tập hợp: thiếu A/B không ghi file; ghép fixture đủ vào thư mục thử và import thành công trên DB trống; từ chối ghi đè SQL tổng đã có.
- API client: 8 nhóm test đạt sau review; build Vite đạt.
- HTTP thực: GET/POST/PUT/DELETE qua PHP nguyên bản và MySQL đạt, lỗi validation 422, 404 sau xóa, CORS cho phép/chặn và preflight đạt. Bản ghi test được dọn sau khi chạy.
- Năm file PHP giảng viên khớp nguyên bản `main`; chưa kiểm tra giao diện bằng trình duyệt, chưa tích hợp auth/CSRF server thật của A.

Số dòng công phụ thuộc ngày chạy và dữ liệu A/B; các số trên chỉ là fixture kiểm thử, không phải seed nhân sự cuối của nhóm. Người review vẫn phải tự chạy; chưa xác nhận máy Mạnh/Hiền thay các bạn.

### Sau góp ý review PR #11

- 34 kiểm tra SQL guard/CLI đạt: keyword trong chuỗi, quote escape, comment `#`, DDL/transaction thực, executable comment, identifier backtick có backslash và việc giữ nguyên dữ liệu khi ghép.
- 8 nhóm test API client đạt, gồm tên controller có số/gạch ngang và hủy bằng reason tùy chỉnh; build Vite đạt.
- PHP lint đạt; 5 file bộ khung thầy giữ nguyên. Kiểm tra trên MySQL tạm xác nhận SQL ghép giữ nguyên các chuỗi keyword/comment và vẫn tạo công mẫu từ fixture.
- `App.vue` dùng `ApiError` khi dữ liệu API mẫu sai cấu trúc. Các thay đổi này sửa phần chung C, không mở rộng chức năng mốc sau.

Backtick identifier chỉ escape dấu backtick bằng cách viết đôi; backslash được giữ như ký tự thường theo [cú pháp identifier MySQL](https://dev.mysql.com/doc/refman/8.4/en/identifiers.html).

## Xác nhận bàn giao còn lại

- [x] A/B cung cấp SQL thật, khóa/index ghép được qua PR #12 và #13.
- [x] Ghép và import SQL thật trên DB kiểm thử trống, đối chiếu hash tài khoản và công mẫu; kết quả trong hướng dẫn SQL chung.
- [x] Mạnh review phần chuẩn bị C trong PR #11, đã merge.
- [x] Mạnh review và merge SQL tổng qua #21.
- [x] Hiền có xác nhận Vue/PHP/DB trong #4/#5; phiên bản thực tế ghi rõ ở checkpoint.
- [x] Mạnh đã xác nhận Vue/PHP/DB và demo lại toàn T2 trên main sau nâng PHP 8.6; [bằng chứng](chot-t2.md).
- [x] Trí chạy lại trên PHP 8.6.0/Node 26.14.0 LTS; không xác nhận thay môi trường A/B.
- [x] A cấp auth/token chính thức qua #20/#24; C thử No1 thật và quyền HR/NV hai công ty. Không đồng nghĩa tất cả thành viên đã demo trên máy mình.
