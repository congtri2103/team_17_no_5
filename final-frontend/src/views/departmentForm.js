// Logic thuần của màn Phòng ban (không phụ thuộc Vue) để kiểm thử bằng node --test.
// Server là nơi kiểm tra dữ liệu; phía Vue chỉ gom dữ liệu, hiển thị lỗi theo trường và định dạng.

export const PER_PAGE_OPTIONS = [10, 20]
export const FIELDS = ['code', 'name', 'manager_id', 'description']

export function emptyForm() {
  return { code: '', name: '', manager_id: '', description: '' }
}

// Điền form Sửa từ bản ghi DB; null thành chuỗi rỗng để ô nhập/danh sách chọn hiển thị đúng.
export function formFromDepartment(department) {
  return {
    code: String(department?.code ?? ''),
    name: String(department?.name ?? ''),
    manager_id: department?.manager_id ?? '',
    description: String(department?.description ?? ''),
  }
}

// Chỉ gửi bốn trường nghiệp vụ. Không gửi company_id: tenant lấy từ session phía server.
export function toPayload(form) {
  const managerId = form.manager_id === '' || form.manager_id === null || form.manager_id === undefined
    ? null
    : Number(form.manager_id)
  return {
    code: String(form.code ?? '').trim(),
    name: String(form.name ?? '').trim(),
    manager_id: managerId,
    description: String(form.description ?? '').trim(),
  }
}

// Tách lỗi PHP thành lỗi từng ô; khóa lạ (ví dụ pagination) gom vào `general`.
export function splitErrors(errors) {
  const byField = {}
  const general = []
  for (const [key, message] of Object.entries(errors && typeof errors === 'object' ? errors : {})) {
    if (FIELDS.includes(key)) byField[key] = String(message)
    else general.push(String(message))
  }
  return { byField, general }
}

// STT nối tiếp giữa các trang (đặc tả: "số thứ tự tăng dần của bản ghi").
export function rowNumber(index, pagination) {
  const page = Number(pagination?.page) || 1
  const perPage = Number(pagination?.per_page) || PER_PAGE_OPTIONS[0]
  return (page - 1) * perPage + index + 1
}

// Trưởng phòng rỗng hiển thị "—".
export function managerText(item) {
  const name = typeof item?.manager_name === 'string' ? item.manager_name.trim() : ''
  return name || '—'
}

// Nhãn danh sách chọn trưởng phòng: "mã – tên".
export function managerOptionLabel(employee) {
  return `${employee.code} – ${employee.name}`
}

export function pageWindow(pagination) {
  const page = Number(pagination?.page) || 1
  const total = Number(pagination?.total_pages) || 1
  return { page, total, hasPrev: page > 1, hasNext: page < total }
}
