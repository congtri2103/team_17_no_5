import test from 'node:test'
import assert from 'node:assert/strict'
import { AVATAR_PROFILES, MAX_AVATAR_BYTES, buildAvatarForm, validateAvatarFile } from '../src/services/avatarFile.js'

const file = (name, size = 100, type = '') => ({ name, size, type })

test('không chọn ảnh là hợp lệ (ảnh không bắt buộc)', () => {
  assert.equal(validateAvatarFile(null, 'hr'), '')
  assert.equal(validateAvatarFile(undefined, 'employee'), '')
})

test('HR nhận jpg/jpeg/png/gif, nhân viên không nhận gif', () => {
  for (const n of ['a.jpg', 'a.JPEG', 'a.png', 'a.gif']) assert.equal(validateAvatarFile(file(n), 'hr'), '', n)
  for (const n of ['a.jpg', 'a.jpeg', 'a.PNG']) assert.equal(validateAvatarFile(file(n), 'employee'), '', n)
  assert.equal(validateAvatarFile(file('a.gif'), 'employee'), AVATAR_PROFILES.employee.typeMessage)
})

test('sai đuôi hoặc MIME lệch đuôi bị chặn với thông báo theo đặc tả', () => {
  assert.equal(validateAvatarFile(file('a.php'), 'hr'), 'Avatar phải là ảnh jpg, jpeg, png hoặc gif.')
  assert.equal(validateAvatarFile(file('avatar'), 'hr'), 'Avatar phải là ảnh jpg, jpeg, png hoặc gif.')
  assert.equal(validateAvatarFile(file('a.png', 100, 'text/plain'), 'hr'), AVATAR_PROFILES.hr.typeMessage)
  assert.equal(validateAvatarFile(file('a.png', 100, 'image/jpeg'), 'hr'), AVATAR_PROFILES.hr.typeMessage)
  assert.equal(validateAvatarFile(file('a.png', 100, 'image/png'), 'hr'), '')
  assert.equal(validateAvatarFile(file('a.png', 0), 'hr'), AVATAR_PROFILES.hr.typeMessage)
})

test('giới hạn đúng 2MB', () => {
  assert.equal(validateAvatarFile(file('a.png', MAX_AVATAR_BYTES), 'hr'), '')
  assert.equal(validateAvatarFile(file('a.png', MAX_AVATAR_BYTES + 1), 'hr'), 'Avatar không vượt quá 2MB.')
  assert.equal(validateAvatarFile(file('a.png', MAX_AVATAR_BYTES + 1), 'employee'), 'Ảnh phải là jpg, jpeg, png và không quá 2MB.')
})

test('profile lạ là lỗi lập trình', () => {
  assert.throws(() => validateAvatarFile(file('a.png'), 'admin'))
})

test('buildAvatarForm gửi trường avatar khi có tệp và bỏ qua khi không chọn', () => {
  const png = new File([new Uint8Array([1, 2, 3])], 'me.png', { type: 'image/png' })
  const withFile = buildAvatarForm({ name: 'An', phone: null, id: 7 }, png)
  assert.equal(withFile.get('name'), 'An')
  assert.equal(withFile.get('id'), '7')
  assert.equal(withFile.has('phone'), false)
  assert.equal(withFile.get('avatar').name, 'me.png')
  const without = buildAvatarForm({ name: 'An' }, null)
  assert.equal(without.has('avatar'), false)
  assert.throws(() => buildAvatarForm({ avatar: 'x' }, null))
})
