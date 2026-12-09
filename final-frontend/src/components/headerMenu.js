// Logic thuần của header (không phụ thuộc Vue) để kiểm thử bằng node --test.
// Phạm vi T2: chỉ menu tài khoản. Không có menu nghiệp vụ, không có mục dẫn tới màn chưa làm.

export const ROLES = ['admin', 'hr', 'employee']

const FALLBACK_NAME = { admin: 'Quản trị viên', hr: 'HR', employee: 'Nhân viên' }
const PROFILE_LABEL = { hr: 'Hồ sơ', employee: 'Hồ sơ của tôi' }

function text(value) {
  return typeof value === 'string' ? value.trim() : ''
}

// Mục hồ sơ chỉ xuất hiện khi profileAvailable = true (màn hồ sơ là mốc T5).
// Admin không có hồ sơ (tài khoản cấu hình trực tiếp trong DB).
export function menuItems(role, { profileAvailable = false } = {}) {
  const items = []
  if (profileAvailable && PROFILE_LABEL[role]) {
    items.push({ key: 'profile', label: PROFILE_LABEL[role] })
  }
  items.push({ key: 'logout', label: 'Đăng xuất' })
  return items
}

export function displayName(user) {
  return text(user?.name) || FALLBACK_NAME[user?.role] || 'Tài khoản'
}

// Dòng đầu menu theo đặc tả: Admin/HR hiện thời điểm đăng nhập (server định dạng sẵn,
// ví dụ "2026-12-09 08:30"); nhân viên hiện "mã NV · tên công ty".
// Không tự lấy giờ trình duyệt: tải lại trang sẽ sai.
export function menuHeading(user) {
  if (user?.role === 'employee') {
    return [text(user.employeeCode), text(user.companyName)].filter(Boolean).join(' · ')
  }
  const loginAt = text(user?.loginAt)
  return loginAt ? `Đăng nhập lúc: ${loginAt}` : ''
}

// Chỉ nhận http(s) hoặc đường dẫn bắt đầu bằng một dấu "/" (không nhận "//host", "javascript:", "data:").
export function safeAvatarUrl(value) {
  const url = text(value)
  if (/^https?:\/\//i.test(url)) return url
  if (url.startsWith('/') && !url.startsWith('//')) return url
  return null
}

// Chuyển dữ liệu JSON của API (snake_case, theo auth.php) sang props của header.
// `avatar` trong DB chỉ là tên tệp nên KHÔNG tự đổi thành URL: bên cung cấp dữ liệu gửi avatar_url.
export function toHeaderUser(data) {
  if (!data || typeof data !== 'object' || !ROLES.includes(data.role)) return null
  return {
    role: data.role,
    name: text(data.name),
    email: text(data.email),
    companyName: text(data.company_name ?? data.companyName),
    employeeCode: text(data.code ?? data.employee_code ?? data.employeeCode),
    avatarUrl: safeAvatarUrl(data.avatar_url ?? data.avatarUrl),
    loginAt: text(data.login_at ?? data.loginAt),
  }
}
