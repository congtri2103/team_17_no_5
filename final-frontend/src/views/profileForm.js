// Quy tắc dùng chung cho màn Hồ sơ của tôi (No17). Máy chủ luôn kiểm lại; đây chỉ để báo sớm.
export const PHONE_PATTERN = '0[0-9]{9,10}'

export function isValidPhone(value) {
  const text = String(value ?? '').trim()
  return text === '' || new RegExp(`^${PHONE_PATTERN}$`).test(text)
}

// Lỗi từng trường của máy chủ (nếu có) cụ thể hơn thông báo chung "Vui lòng kiểm tra lại thông tin."
export function feedbackMessage(error) {
  const fields = Object.values(error?.errors ?? {}).filter((text) => typeof text === 'string' && text)
  return fields.length ? [...new Set(fields)].join(' ') : (error?.message || 'Yêu cầu thất bại.')
}
