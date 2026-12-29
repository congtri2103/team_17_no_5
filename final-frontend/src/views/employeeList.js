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

// ---- Bộ lọc No8 ----
export const DEFAULT_STATUSES = [1]

export function emptyFilters() {
  return { department_id: '', job_title: '', skills: [], statuses: [...DEFAULT_STATUSES] }
}

// Query gửi lên API. Giá trị bỏ trống thì không gửi (không lọc); trạng thái luôn gửi để "bỏ chọn hết" = không lọc,
// khác với chưa gửi (server mặc định Đang làm). Không gửi company_id: tenant lấy từ session.
export function buildQuery({ keyword = '', filters = emptyFilters(), page = 1, perPage = PER_PAGE_OPTIONS[0] } = {}) {
  const query = { q: keyword, page, per_page: perPage }
  if (filters.department_id !== '' && filters.department_id !== null) query.department_id = filters.department_id
  if (filters.job_title !== '' && filters.job_title !== null) query.job_title = filters.job_title
  if (filters.skills?.length) query.skills = [...filters.skills].join(',')
  query.status = [...(filters.statuses ?? [])].sort().join(',')
  return query
}

// Đổi một giá trị trong danh sách chọn nhiều, trả mảng mới (không sửa mảng cũ).
export function toggleValue(list, value, on) {
  const rest = (list ?? []).filter((item) => item !== value)
  return on ? [...rest, value] : rest
}

// Có đang lọc khác mặc định không (để chọn câu "không có kết quả" phù hợp).
export function isFiltered(keyword, filters) {
  const f = filters ?? emptyFilters()
  return Boolean(String(keyword ?? '').trim())
    || f.department_id !== '' || f.job_title !== '' || (f.skills?.length ?? 0) > 0
    || [...(f.statuses ?? [])].sort().join(',') !== DEFAULT_STATUSES.join(',')
}

export function deleteQuestion(employee) {
  return `Bạn có chắc chắn muốn xóa nhân viên ${employee?.code ?? ''} – ${employee?.name ?? ''}?`
}

// Hash của màn Sửa (No10): ID chỉ để tải dữ liệu, server vẫn kiểm tra ID thuộc công ty của HR.
export function editHash(employee) {
  return `#/hr/employee-edit?id=${encodeURIComponent(String(employee?.id ?? ''))}`
}
