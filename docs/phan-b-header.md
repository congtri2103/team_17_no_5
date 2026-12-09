# Bàn giao phần B — Header Vue dùng chung (T2, Issue #8)

Phụ trách: Hiencaothanhha. Review: congtri2103. Chỉ là component giao diện; không gọi API, chưa có màn hồ sơ, upload ảnh hay menu nghiệp vụ.

## File

| File | Nội dung |
|---|---|
| `final-frontend/src/components/AppHeader.vue` | Component header: tên, avatar, menu tài khoản |
| `final-frontend/src/components/headerMenu.js` | Logic thuần: menu theo vai trò, tên hiển thị, dòng đầu menu, kiểm tra URL avatar, `toHeaderUser()` |
| `final-frontend/tests/header.test.js` | Test logic và render server-side, chạy bằng `npm test` |

`App.vue` không bị sửa: khung trang chủ ba vai trò là việc của A (Issue #15), A import header này.

## Cách dùng

```vue
<script setup>
import { ref } from 'vue'
import AppHeader from './components/AppHeader.vue'
import { toHeaderUser } from './components/headerMenu.js'
import { setCsrfToken } from './services/api.js'

const user = ref(null)            // null = đang tải/chưa đăng nhập: header chỉ hiện slot "start"
function onSession(data) {        // data: object JSON của API trả về phiên hiện tại
  user.value = toHeaderUser(data)
}
async function onLogout() {
  // Gọi endpoint đăng xuất do A định nghĩa (Issue #14), rồi:
  setCsrfToken(null)
  user.value = null
}
</script>

<template>
  <AppHeader :user="user" @logout="onLogout">
    <template #start><strong>HRM</strong></template> <!-- tùy chọn: thương hiệu/điều hướng của A -->
  </AppHeader>
</template>
```

### Props

| Prop | Kiểu | Ghi chú |
|---|---|---|
| `user` | object hoặc `null` | `{ role, name, email?, companyName?, employeeCode?, avatarUrl?, loginAt? }`. `role` là `admin`, `hr` hoặc `employee`. `null` thì không hiện khối tài khoản |
| `profileAvailable` | boolean, mặc định `false` | Bật khi màn hồ sơ đã có (T5). Khi `false`, không có nút hồ sơ nào |

### Sự kiện

| Sự kiện | Khi nào |
|---|---|
| `logout` | Người dùng chọn "Đăng xuất". Header không tự gọi API |
| `profile` | Chọn "Hồ sơ" (HR) hoặc "Hồ sơ của tôi" (NV); chỉ xảy ra khi `profileAvailable` là `true` |

Slot `start`: vùng bên trái header (tùy chọn).

### Menu theo vai trò (phạm vi T2)

| Vai trò | Mục | Dòng đầu menu |
|---|---|---|
| `admin` | Đăng xuất | "Đăng nhập lúc: …" nếu có `loginAt` |
| `hr` | Đăng xuất (+ Hồ sơ khi `profileAvailable`) | "Đăng nhập lúc: …" nếu có `loginAt` |
| `employee` | Đăng xuất (+ Hồ sơ của tôi khi `profileAvailable`) | "mã NV · tên công ty" |

Không có menu nghiệp vụ. Điều hướng tới phòng ban, nhân viên, công do A gắn ở khung trang chủ.

## Hợp đồng dữ liệu cần từ A

`toHeaderUser(data)` đọc dữ liệu giống mảng `require_auth()` trong `auth.php` (PR #20), đổi sang props:

| API (JSON) | Prop |
|---|---|
| `role` | `role` (khác `admin`/`hr`/`employee` thì `toHeaderUser` trả `null`) |
| `name` | `name` (Admin: `login_id`; rỗng thì dùng nhãn dự phòng theo vai trò) |
| `email` | `email` |
| `company_name` | `companyName` |
| `code` | `employeeCode` |
| `avatar_url` | `avatarUrl` |
| `login_at` | `loginAt` |

Hai điểm A cần quyết định, vì `auth.php` hiện chưa có:

1. **`login_at`:** `auth.php` chưa lưu thời điểm đăng nhập. Nếu A lưu vào session và trả về (chuỗi đã định dạng `Y-m-d H:i` theo đặc tả), header sẽ hiện dòng "Đăng nhập lúc". Nếu không có, header bỏ dòng này. Header không tự lấy giờ trình duyệt vì tải lại trang sẽ sai.
2. **Ảnh đại diện:** cột `avatar` trong DB chỉ là tên tệp và backend chưa có thư mục hay URL ảnh (upload thuộc Issue #10). Vì vậy `toHeaderUser` **không** tự biến `avatar` thành URL. Bên cung cấp dữ liệu gửi `avatar_url` đã dựng sẵn; không có thì header dùng avatar mặc định.

Chưa có endpoint "lấy phiên hiện tại": tên và cấu trúc do Issue #14/#15 của A định nghĩa; header không phụ thuộc vào tên đó.

## Hành vi giao diện

- Avatar tròn 32px; chưa có ảnh, ảnh lỗi hoặc URL không an toàn thì dùng icon mặc định (hình người xám theo mockup). Chỉ nhận URL `http(s)://` hoặc đường dẫn bắt đầu bằng một dấu `/`.
- Bấm tên để mở/đóng menu; bấm ra ngoài, nhấn `Esc` (trả focus về nút tên) hoặc `Tab` rời khỏi khối thì menu đóng. Hỗ trợ phím mũi tên, `Home`, `End`.
- Có `aria-haspopup`, `aria-expanded`, `role="menu"` và `role="menuitem"`.
- Tên, email, tên công ty luôn được escape, không dùng `v-html`.
- CSS scoped trong component để không đụng CSS toàn cục của A và C.

## Kiểm thử đã chạy

Môi trường: Node 26.14.0 (bản portable chính thức, đã kiểm checksum), Vue 3.5.47, Vite 8.4.1, Windows 11. Các phiên bản này đúng mốc thầy yêu cầu cho Node và Vue.

- `npm test`: 17/17 đạt (8 test cũ của `api.js` và 9 test mới: menu từng vai trò, tên dự phòng, dòng đầu menu, URL avatar, `toHeaderUser`, render không user, Admin, avatar, escape HTML). Đã thử phá cố ý code ở 3 chỗ (cho Admin thấy hồ sơ, dùng `v-html`, bỏ lọc URL avatar) và cả 3 lần test đều báo lỗi.
- `npm run build`: đạt.
- Trình duyệt thật (Edge headless, điều khiển bằng CDP, trang xem thử tạm đã xóa): 30/30 kiểm tra đạt gồm mở/đóng menu, bấm ra ngoài, Esc và focus, chọn mục phát đúng sự kiện, ba vai trò, bàn phím, avatar tải được/lỗi/URL không an toàn, tên chứa HTML, màn 380px không tràn, console không lỗi hay cảnh báo.

Chưa kiểm chứng: trình duyệt khác (Firefox, Safari), trình đọc màn hình, chạy cùng backend PHP thật và phiên đăng nhập thật (chờ #14 và #15 của A), và PHP 8.6. `npm run build` chưa biên dịch header vì chưa có trang nào import nó; phần biên dịch được bao phủ bởi test render.
