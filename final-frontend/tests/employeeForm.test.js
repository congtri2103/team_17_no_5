import test from 'node:test'
import assert from 'node:assert/strict'
import { editIdFromHash, emptyForm, formFromEmployee, resendLabel, splitErrors, summaryRows, toFields } from '../src/views/employeeForm.js'

const options = {
  genders: [{ id: 1, name: 'Nam' }, { id: 2, name: 'Nữ' }],
  departments: [{ id: 11, name: 'Phòng Phát triển' }],
  job_titles: [{ id: 1, name: 'Developer' }], levels: [{ id: 3, name: 'Junior' }],
  contract_types: [{ id: 2, name: 'Chính thức' }], statuses: [{ id: 1, name: 'Đang làm' }, { id: 2, name: 'Đã nghỉ việc' }],
  skills: [{ code: 'PHP', name: 'PHP' }, { code: 'FE', name: 'React / Vue' }],
}

test('emptyForm điền phép năm mặc định của công ty và trạng thái Đang làm', () => {
  const form = emptyForm(12)
  assert.equal(form.leave_days_per_year, '12')
  assert.equal(form.status, 1)
  assert.deepEqual(form.skills, [])
  assert.equal(emptyForm().leave_days_per_year, '')
})

test('toFields khi thêm: không gửi id/trạng thái/ngày nghỉ, không có company_id hay mật khẩu', () => {
  const form = { ...emptyForm(12), name: ' An ', email: ' a@x.test ', skills: ['PHP', 'FE'], gender: '1', status: 2, resign_date: '2026-01-01' }
  const fields = toFields(form, { operation: 'create', action: 'confirm' })
  assert.equal(fields.name, 'An')
  assert.equal(fields.email, 'a@x.test')
  assert.equal(fields.skills, 'PHP,FE')
  for (const key of ['id', 'status', 'resign_date', 'company_id', 'password', 'password_token']) assert.ok(!(key in fields), key)
})

test('toFields khi sửa: gửi id, trạng thái; ngày nghỉ việc chỉ khi Đã nghỉ việc', () => {
  const base = { ...emptyForm(12), code: 'NV0001', resign_date: '2026-03-01' }
  const working = toFields({ ...base, status: 1 }, { operation: 'update', action: 'save', id: '105' })
  assert.equal(working.id, '105')
  assert.equal(working.status, 1)
  assert.equal(working.resign_date, '')
  assert.equal(toFields({ ...base, status: 2 }, { operation: 'update', action: 'save', id: '105' }).resign_date, '2026-03-01')
})

test('formFromEmployee đổi null thành chuỗi rỗng và giữ kỹ năng', () => {
  const form = formFromEmployee({ code: 'NV1', name: 'A', email: 'a@x', phone: null, birthday: null, gender: 2, department_id: 11,
    job_title: 1, level: 3, skills: ['PHP'], contract_type: 2, join_date: '2026-01-02', leave_days_per_year: 12.5, status: 2, resign_date: null })
  assert.equal(form.phone, '')
  assert.equal(form.gender, '2')
  assert.equal(form.leave_days_per_year, '12.5')
  assert.equal(form.status, 2)
  assert.deepEqual(form.skills, ['PHP'])
})

test('splitErrors tách lỗi theo ô, general và khóa lạ vào general', () => {
  const { byField, general } = splitErrors({ email: 'Email đã được dùng cho nhân viên khác.', general: 'Ngày nghỉ việc không hợp lệ.', zzz: 'x' })
  assert.deepEqual(byField, { email: 'Email đã được dùng cho nhân viên khác.' })
  assert.deepEqual(general, ['Ngày nghỉ việc không hợp lệ.', 'x'])
  assert.deepEqual(splitErrors(null), { byField: {}, general: [] })
})

test('summaryRows: đủ 14 dòng khi thêm, 16 dòng khi sửa, nhãn lấy từ danh mục', () => {
  const form = { ...emptyForm(12), name: 'An', email: 'a@x.test', gender: '1', department_id: '11', job_title: '1', level: '3', contract_type: '2',
    skills: ['PHP', 'FE'], join_date: '2026-01-02', leave_days_per_year: '12.5' }
  const create = summaryRows(form, options, { operation: 'create' })
  assert.equal(create.length, 14)
  assert.deepEqual(create[0], ['Mã nhân viên', 'Tự sinh khi đăng ký'])
  assert.deepEqual(create.find(([l]) => l === 'Kỹ năng'), ['Kỹ năng', 'PHP, React / Vue'])
  assert.deepEqual(create.find(([l]) => l === 'Phòng ban'), ['Phòng ban', 'Phòng Phát triển'])
  assert.deepEqual(create.find(([l]) => l === 'Số ngày phép / năm'), ['Số ngày phép / năm', '12,5'])
  assert.deepEqual(create.find(([l]) => l === 'Ảnh đại diện'), ['Ảnh đại diện', 'Không chọn ảnh'])
  const update = summaryRows({ ...form, code: 'NV0001', status: 2, resign_date: '2026-03-01' }, options, { operation: 'update', avatarName: 'a.png' })
  assert.equal(update.length, 16)
  assert.deepEqual(update.at(-1), ['Ngày nghỉ việc', '2026-03-01'])
  assert.deepEqual(update.at(-2), ['Trạng thái', 'Đã nghỉ việc'])
  assert.deepEqual(update.find(([l]) => l === 'Ảnh đại diện'), ['Ảnh đại diện', 'a.png'])
})

test('nhãn nút gửi email và đọc ID từ hash', () => {
  assert.equal(resendLabel(false), 'Gửi lại email mời')
  assert.equal(resendLabel(true), 'Gửi email đặt lại mật khẩu')
  assert.equal(editIdFromHash('#/hr/employee-edit?id=105'), '105')
  for (const bad of ['#/hr/employee-edit', '#/hr/employee-edit?id=', '#/hr/employee-edit?id=0', '#/hr/employee-edit?id=1a', '#/hr/employee-edit?id=1&x=2', '', null]) {
    assert.equal(editIdFromHash(bad), '', String(bad))
  }
})
