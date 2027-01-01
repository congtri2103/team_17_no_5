// Logic thuần của màn Thêm/Sửa nhân viên (No9/No10), không phụ thuộc Vue, để kiểm thử bằng node --test.
// Server (employee_form.php) là nơi kiểm tra dữ liệu; phía Vue chỉ gom dữ liệu, hiển thị lỗi theo ô và nhãn.

export const FIELDS = [
  'code', 'name', 'email', 'phone', 'birthday', 'gender', 'avatar', 'department_id', 'job_title', 'level',
  'skills', 'contract_type', 'join_date', 'leave_days_per_year', 'status', 'resign_date',
]

export function emptyForm(defaultLeaveDays = '') {
  return {
    code: '', name: '', email: '', phone: '', birthday: '', gender: '', department_id: '', job_title: '', level: '',
    skills: [], contract_type: '', join_date: '', leave_days_per_year: defaultLeaveDays === '' ? '' : String(defaultLeaveDays),
    status: 1, resign_date: '',
  }
}

// Bản ghi từ GET ?id= -> giá trị các ô nhập (null thành chuỗi rỗng).
export function formFromEmployee(employee) {
  const text = (v) => (v === null || v === undefined ? '' : String(v))
  return {
    code: text(employee?.code), name: text(employee?.name), email: text(employee?.email), phone: text(employee?.phone),
    birthday: text(employee?.birthday), gender: text(employee?.gender), department_id: text(employee?.department_id),
    job_title: text(employee?.job_title), level: text(employee?.level), skills: Array.isArray(employee?.skills) ? [...employee.skills] : [],
    contract_type: text(employee?.contract_type), join_date: text(employee?.join_date),
    leave_days_per_year: text(employee?.leave_days_per_year), status: Number(employee?.status) || 1, resign_date: text(employee?.resign_date),
  }
}

// Các trường gửi lên cùng operation/action. Không bao giờ gửi company_id, mật khẩu, token.
// Ngày nghỉ việc chỉ gửi khi trạng thái Đã nghỉ việc; mã/trạng thái chỉ có ở màn Sửa (id bắt buộc khi sửa).
export function toFields(form, { operation, action, id = null }) {
  const trim = (v) => String(v ?? '').trim()
  const fields = {
    operation, action,
    name: trim(form.name), email: trim(form.email), phone: trim(form.phone), birthday: trim(form.birthday),
    gender: form.gender, department_id: form.department_id, job_title: form.job_title, level: form.level,
    skills: [...(form.skills ?? [])].join(','), contract_type: form.contract_type, join_date: trim(form.join_date),
    leave_days_per_year: trim(form.leave_days_per_year), code: trim(form.code),
  }
  if (operation === 'update') {
    fields.id = id
    fields.status = form.status
    fields.resign_date = Number(form.status) === 2 ? trim(form.resign_date) : ''
  }
  return fields
}

// Tách lỗi PHP thành lỗi từng ô; khóa `general` (liên trường) và khóa lạ gom vào `general`.
export function splitErrors(errors) {
  const byField = {}
  const general = []
  for (const [key, message] of Object.entries(errors && typeof errors === 'object' ? errors : {})) {
    if (FIELDS.includes(key)) byField[key] = String(message)
    else general.push(String(message))
  }
  return { byField, general }
}

function nameOf(list, id) {
  const found = (list ?? []).find((item) => String(item.id ?? item.code) === String(id))
  return found ? found.name : ''
}

// Các dòng của bước XÁC NHẬN, đúng thứ tự đặc tả. `options` là dữ liệu resource=options.
export function summaryRows(form, options, { avatarName = '', operation = 'create' } = {}) {
  const dash = '—'
  const skillNames = (form.skills ?? []).map((code) => nameOf(options?.skills, code) || code)
  const rows = [
    ['Mã nhân viên', String(form.code ?? '').trim() || (operation === 'create' ? 'Tự sinh khi đăng ký' : dash)],
    ['Họ và tên', String(form.name ?? '').trim() || dash],
    ['Email đăng nhập', String(form.email ?? '').trim() || dash],
    ['Số điện thoại', String(form.phone ?? '').trim() || dash],
    ['Ngày sinh', String(form.birthday ?? '').trim() || dash],
    ['Giới tính', nameOf(options?.genders, form.gender) || dash],
    ['Ảnh đại diện', avatarName || (operation === 'update' ? 'Giữ ảnh hiện tại' : 'Không chọn ảnh')],
    ['Phòng ban', nameOf(options?.departments, form.department_id) || dash],
    ['Chức danh', nameOf(options?.job_titles, form.job_title) || dash],
    ['Cấp bậc', nameOf(options?.levels, form.level) || dash],
    ['Kỹ năng', skillNames.length ? skillNames.join(', ') : dash],
    ['Loại hợp đồng', nameOf(options?.contract_types, form.contract_type) || dash],
    ['Ngày vào làm', String(form.join_date ?? '').trim() || dash],
    ['Số ngày phép / năm', String(form.leave_days_per_year ?? '').trim().replace('.', ',') || dash],
  ]
  if (operation === 'update') {
    rows.push(['Trạng thái', nameOf(options?.statuses, form.status) || dash])
    rows.push(['Ngày nghỉ việc', Number(form.status) === 2 ? (String(form.resign_date ?? '').trim() || dash) : dash])
  }
  return rows
}

// Nhãn nút gửi email theo việc nhân viên đã có mật khẩu hay chưa (đặc tả No10 mục 2.2).
export function resendLabel(hasPassword) {
  return hasPassword ? 'Gửi email đặt lại mật khẩu' : 'Gửi lại email mời'
}

// '#/hr/employee-edit?id=105' -> '105'; không hợp lệ -> ''.
export function editIdFromHash(hash) {
  const match = /^#\/hr\/employee-edit\?id=([1-9][0-9]{0,9})$/.exec(String(hash ?? ''))
  return match ? match[1] : ''
}
