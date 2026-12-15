// Logic thuần của màn Nhân viên (không phụ thuộc Vue) để kiểm thử bằng node --test.
// Nhãn chức danh/cấp bậc/hợp đồng/trạng thái do PHP trả sẵn (define.php là nguồn duy nhất).

export const PER_PAGE_OPTIONS = [10, 20]

const DASH = '—'

function text(value) {
  return typeof value === 'string' ? value.trim() : ''
}

// STT nối tiếp giữa các trang (đặc tả: "số thứ tự tăng dần của bản ghi").
export function rowNumber(index, pagination) {
  const page = Number(pagination?.page) || 1
  const perPage = Number(pagination?.per_page) || PER_PAGE_OPTIONS[0]
  return (page - 1) * perPage + index + 1
}

export function pageWindow(pagination) {
  const page = Number(pagination?.page) || 1
  const total = Number(pagination?.total_pages) || 1
  return { page, total, hasPrev: page > 1, hasNext: page < total }
}

// Kỹ năng nối bằng dấu phẩy; không có thì "—".
export function skillsText(employee) {
  const skills = Array.isArray(employee?.skills) ? employee.skills.map(text).filter(Boolean) : []
  return skills.length ? skills.join(', ') : DASH
}

export function labelText(value) {
  return text(value) || DASH
}

// Ngày vào làm hiển thị đúng chuỗi YYYY-MM-DD từ server, không đi qua múi giờ trình duyệt.
export function dateText(value) {
  return /^\d{4}-\d{2}-\d{2}$/.test(text(value)) ? text(value) : DASH
}

// Class trạng thái: 1 = đang làm, 2 = đã nghỉ việc, mã lạ không tô màu.
export function statusClass(employee) {
  if (employee?.status === 1) return 'status-ok'
  if (employee?.status === 2) return 'status-off'
  return ''
}
