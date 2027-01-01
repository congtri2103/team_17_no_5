import test from 'node:test'
import assert from 'node:assert/strict'
import { PHONE_PATTERN, feedbackMessage, isValidPhone } from '../src/views/profileForm.js'

test('số điện thoại: trống hoặc 10–11 chữ số bắt đầu bằng 0', () => {
  for (const ok of ['', '  ', '0912345678', '09123456789', ' 0912345678 ']) assert.equal(isValidPhone(ok), true, ok)
  for (const bad of ['912345678', '091234567', '091234567890', '09123abc89', '+84912345678', '0912 345 678']) assert.equal(isValidPhone(bad), false, bad)
  assert.equal(isValidPhone(null), true)
})

test('pattern của ô nhập khớp quy tắc', () => {
  assert.equal(new RegExp(`^${PHONE_PATTERN}$`).test('0912345678'), true)
  assert.equal(new RegExp(`^${PHONE_PATTERN}$`).test('1912345678'), false)
})

test('thông báo lấy lỗi từng trường, bỏ trùng lặp, rơi về message', () => {
  assert.equal(feedbackMessage({ message: 'Vui lòng kiểm tra lại thông tin.', errors: { phone: 'Số điện thoại không hợp lệ.', avatar: 'Ảnh phải là jpg, jpeg, png và không quá 2MB.' } }),
    'Số điện thoại không hợp lệ. Ảnh phải là jpg, jpeg, png và không quá 2MB.')
  assert.equal(feedbackMessage({ message: 'x', errors: { a: 'Lỗi.', b: 'Lỗi.' } }), 'Lỗi.')
  assert.equal(feedbackMessage({ message: 'Mật khẩu hiện tại không đúng.', errors: {} }), 'Mật khẩu hiện tại không đúng.')
  assert.equal(feedbackMessage(null), 'Yêu cầu thất bại.')
})

test('applySaved: hiển thị số điện thoại vừa lưu, không sửa đối tượng cũ', async () => {
  const { applySaved } = await import('../src/views/profileForm.js')
  const old = { phone: '0911111111', department: 'Kinh doanh' }
  const next = applySaved(old, { phone: '0987654321', avatar_url: '/avatar/employee/a.png' })
  assert.equal(next.phone, '0987654321')
  assert.equal(next.department, 'Kinh doanh')
  assert.equal(old.phone, '0911111111')
  assert.equal(applySaved(old, { phone: '' }).phone, '')
  assert.equal(applySaved(old, { avatar_url: 'x' }).phone, '0911111111')
  assert.equal(applySaved(null, { phone: '1' }), null)
  assert.equal(applySaved(old, null), old)
})
