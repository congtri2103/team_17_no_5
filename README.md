# Nhóm 17 — Quản lý nhân sự (HRM)

Đồ án cuối kỳ đề No5. Tên repo theo nhóm và đề tài: `team_17_no_5`; nhánh chung: `main`.

GitHub: https://github.com/congtri2103/team_17_no_5

Hiện repo mới có bộ khung: giữ nguyên backend mẫu của giảng viên, chuẩn bị chỗ cho frontend và SQL, lưu tài liệu để cả nhóm cùng làm. Ứng dụng Vue, SQL tạo bảng/dữ liệu và chức năng HRM chưa được triển khai. Tên repo tuân theo yêu cầu của giảng viên: `team_<số nhóm>_no_<số đề>`. Cấu trúc thư mục được nhóm tổ chức để đáp ứng các phần cần bàn giao.

## Cấu trúc

```text
team_17_no_5/
├── final-api/        # Bộ khung PHP do giảng viên cung cấp
│   └── app/
│       ├── common/
│       ├── controller/
│       └── model/
├── final-frontend/   # Nơi đặt ứng dụng Vue
├── database/
│   ├── schema.sql   # Nơi viết SQL tạo bảng và ràng buộc
│   └── seed.sql     # Nơi viết SQL thêm dữ liệu mẫu
├── docs/
│   ├── de-bai/      # Bản sao tài liệu gốc của giảng viên
│   └── phan-cong.md # Phân công A/B/C và checklist mốc nộp
├── .gitignore
└── README.md
```

## Tài liệu và yêu cầu

- [Phân công và quy định của giảng viên](docs/de-bai/assigne_list.md): xem yêu cầu chung và mục No5.
- [Đặc tả HRM](docs/de-bai/No5_quan_ly_nhan_su_hrm.md): cấu trúc dữ liệu, quyền và nghiệp vụ.
- [Giao diện mẫu HRM](docs/de-bai/No5_quan_ly_nhan_su_hrm.html): mở bằng trình duyệt để xem giao diện tham khảo.
- [Bảng phân công và checklist nhóm 17](docs/phan-cong.md): điền tên thành viên và cập nhật tiến độ thực tế.

Theo tài liệu giảng viên, frontend Vue trong `final-frontend` phải gọi PHP trong `final-api`, dữ liệu nghiệp vụ lấy từ DB, phân quyền kiểm tra phía server, gửi email thật cho các chức năng bắt buộc tương ứng. Các mục nâng cao chỉ làm sau khi phần bắt buộc đã ghép và chạy ổn định.

Các phiên bản sau được ghi lại nguyên theo tài liệu giảng viên, chưa kiểm chứng khả năng cài đặt hoặc đối chiếu với môi trường trên máy:

| Thành phần | Yêu cầu ghi trong tài liệu |
|---|---|
| PHP | 8.6.x — bản mốc 8.6.0 |
| Vue.js | 3.5.x — bản mốc 3.5.47 |
| Node.js | 26.x LTS — bản mốc 26.14.0 |

## Backend có sẵn

Thư mục `final-api` được sao chép nguyên trạng từ bộ khung giảng viên:

- `app/common/db.php`: kết nối MySQL bằng PDO.
- `app/common/api.php`: định dạng JSON và CORS.
- `app/controller/common.php`: hàm validate và phân trang.
- `app/controller/announcement.php`, `app/model/announcement.php`: API mẫu Model – Controller.

Dùng lại các phần này khi phát triển. Cấu hình kết nối DB cho từng máy trong `final-api/app/common/db.php`; cấu hình mẫu đang dùng database `final_course`. Không đưa thông tin đăng nhập thật lên repo.

## Các bước tiếp theo

1. Chốt người phụ trách A (tài khoản), B (nhân sự), C (chấm công và nghỉ phép).
2. Viết `database/schema.sql` và `database/seed.sql` theo [đặc tả HRM](docs/de-bai/No5_quan_ly_nhan_su_hrm.md). Hai file hiện chỉ có chú thích, chưa tạo database hoặc dữ liệu. Dữ liệu mẫu nên có ít nhất hai công ty để thử tách dữ liệu.
3. Sau khi có SQL, tạo database MySQL, nhập `schema.sql` rồi `seed.sql`, cập nhật cấu hình kết nối cho đúng.
4. Khởi tạo ứng dụng Vue trong `final-frontend`. Thư mục hiện chỉ có `.gitkeep` để Git lưu được thư mục trống.
5. Phân công các phần dùng chung: kiểm tra quyền, gửi mail, header Vue, upload ảnh và `src/services/api.js`.
6. Bổ sung hướng dẫn chạy backend/frontend và tài khoản demo khi đã triển khai.

## Cộng tác

Mỗi người làm trên nhánh riêng và tạo Pull Request vào `main`. Review chéo: A review C, B review A, C review B. Sau khi kiểm tra và sửa lỗi, merge vào nhánh chung.

## Hồ sơ nộp theo mốc

| Mốc | Hồ sơ cần chuẩn bị |
|---|---|
| Cuối tuần 2 | Mã nguồn, SQL mẫu, bảng phân công và demo chức năng T2 |
| Cuối tuần 4 | Bản PHP + Vue đã ghép, SQL cập nhật, checklist A/B/C và danh sách lỗi còn lại |
| Cuối tuần 5 | Mã nguồn cuối, SQL/dữ liệu mẫu, hướng dẫn cài/chạy, tài khoản demo, checklist BB/NC, kết quả kiểm thử, báo cáo cuối kỳ và đóng góp từng thành viên; demo nghiệm thu |

Các tài liệu nộp bổ sung có thể lưu trong `docs/` khi được soạn. Theo thông báo bổ sung của giảng viên, nhóm cần điền link Git vào danh sách được cung cấp. Link repo của nhóm là https://github.com/congtri2103/team_17_no_5; việc điền vào danh sách thực hiện riêng.
