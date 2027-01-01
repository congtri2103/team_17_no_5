// Logic thuần của màn Cấu hình công ty (không phụ thuộc Vue) để kiểm thử bằng node --test.
// Server (company_config.php) là nơi kiểm tra dữ liệu; phía Vue chỉ gom dữ liệu, hiển thị lỗi theo ô và định dạng.

export const FIELDS = [
  'name', 'work_start', 'work_end', 'break_start', 'break_end', 'late_grace_minutes', 'work_days', 'annual_leave_days',
]

// Mã ISO 1–7 (1 = T2 … 7 = CN) theo đặc tả.
export const WEEKDAYS = [
  { value: 1, label: 'T2' }, { value: 2, label: 'T3' }, { value: 3, label: 'T4' }, { value: 4, label: 'T5' },
  { value: 5, label: 'T6' }, { value: 6, label: 'T7' }, { value: 7, label: 'CN' },
]

// Dữ liệu từ API (hoặc từ bước xác nhận) -> giá trị các ô nhập.
export function toForm(config) {
  return {
    code: config?.code ?? '',
    name: config?.name ?? '',
    work_start: config?.work_start ?? '',
    work_end: config?.work_end ?? '',
    break_start: config?.break_start ?? '',
    break_end: config?.break_end ?? '',
    late_grace_minutes: config?.late_grace_minutes ?? '',
    work_days: Array.isArray(config?.work_days) ? [...config.work_days] : [],
    annual_leave_days: config?.annual_leave_days ?? '',
  }
}

// Chỉ gửi các trường cấu hình. Không gửi company_id hay mã công ty: công ty lấy từ session phía server.
export function toPayload(form, action) {
  const blank = (v) => v === '' || v === null || v === undefined
  return {
    action,
    name: String(form.name ?? '').trim(),
    work_start: String(form.work_start ?? '').trim(),
    work_end: String(form.work_end ?? '').trim(),
    break_start: blank(form.break_start) ? null : String(form.break_start).trim(),
    break_end: blank(form.break_end) ? null : String(form.break_end).trim(),
    late_grace_minutes: blank(form.late_grace_minutes) ? '' : Number(form.late_grace_minutes),
    work_days: [...(form.work_days ?? [])].map(Number).sort((a, b) => a - b),
    annual_leave_days: blank(form.annual_leave_days) ? '' : Number(String(form.annual_leave_days).replace(',', '.')),
  }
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

export function dayLabels(days) {
  const set = new Set((days ?? []).map(Number))
  return WEEKDAYS.filter((d) => set.has(d.value)).map((d) => d.label)
}

// Số ngày phép hiển thị theo kiểu Việt: 12 -> "12", 14.5 -> "14,5".
export function formatLeaveDays(value) {
  const n = Number(value)
  if (!Number.isFinite(n)) return '—'
  return String(n).replace('.', ',')
}

// Nghỉ trưa rỗng hiển thị "Không nghỉ trưa".
export function breakText(config) {
  return config?.break_start && config?.break_end ? `${config.break_start} – ${config.break_end}` : 'Không nghỉ trưa'
}

// Các dòng của bước XÁC NHẬN THÔNG TIN (chỉ đọc), theo thứ tự của đặc tả.
export function summaryRows(config) {
  return [
    ['Mã công ty', config.code || '—'],
    ['Tên công ty', config.name],
    ['Giờ bắt đầu làm', config.work_start],
    ['Giờ kết thúc', config.work_end],
    ['Nghỉ trưa từ', config.break_start || '—'],
    ['Nghỉ trưa đến', config.break_end || '—'],
    ['Số phút cho phép đi muộn', String(config.late_grace_minutes)],
    ['Ngày làm việc', dayLabels(config.work_days).join(', ')],
    ['Số ngày phép năm mặc định', formatLeaveDays(config.annual_leave_days)],
  ]
}
