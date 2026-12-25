// Kiểm tra nhanh ảnh đại diện phía trình duyệt (Issue #10). Chỉ để báo lỗi sớm cho người dùng:
// PHP (final-api/app/common/upload.php) luôn kiểm tra lại và là nơi quyết định.
export const MAX_AVATAR_BYTES = 2 * 1024 * 1024

const MIME_BY_EXTENSION = { jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', gif: 'image/gif' }

// 'hr': No3/No4/No15 (avatar HR); 'employee': No9/No10/No17 (ảnh đại diện nhân viên). Thông báo theo đặc tả.
export const AVATAR_PROFILES = {
  hr: {
    extensions: ['jpg', 'jpeg', 'png', 'gif'],
    typeMessage: 'Avatar phải là ảnh jpg, jpeg, png hoặc gif.',
    sizeMessage: 'Avatar không vượt quá 2MB.',
  },
  employee: {
    extensions: ['jpg', 'jpeg', 'png'],
    typeMessage: 'Ảnh phải là jpg, jpeg, png và không quá 2MB.',
    sizeMessage: 'Ảnh phải là jpg, jpeg, png và không quá 2MB.',
  },
}

// Trả chuỗi lỗi, hoặc '' nếu hợp lệ. Không chọn tệp (null/undefined) là hợp lệ: ảnh không bắt buộc.
export function validateAvatarFile(file, profile) {
  const rules = AVATAR_PROFILES[profile]
  if (!rules) throw new Error('profile ảnh không hợp lệ.')
  if (file === null || file === undefined) return ''
  const name = typeof file.name === 'string' ? file.name : ''
  const extension = name.includes('.') ? name.split('.').pop().toLowerCase() : ''
  if (!rules.extensions.includes(extension)) return rules.typeMessage
  if (file.type && file.type !== MIME_BY_EXTENSION[extension]) return rules.typeMessage
  if (!Number.isFinite(file.size) || file.size <= 0) return rules.typeMessage
  if (file.size > MAX_AVATAR_BYTES) return rules.sizeMessage
  return ''
}

// Tạo FormData cho apiRequest(path, { method: 'POST', body }). Trường file tên "avatar" (khớp $_FILES['avatar']).
// Không tự đặt Content-Type: api.js để trình duyệt tự thêm boundary. Bỏ trống file => không gửi trường avatar
// (sửa: giữ ảnh cũ).
export function buildAvatarForm(fields, file) {
  const form = new FormData()
  for (const [key, value] of Object.entries(fields || {})) {
    if (key === 'avatar') throw new Error('Tên trường "avatar" dành riêng cho tệp ảnh.')
    if (value !== null && value !== undefined) form.append(key, String(value))
  }
  if (file) form.append('avatar', file, file.name)
  return form
}
