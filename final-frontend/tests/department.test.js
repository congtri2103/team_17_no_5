import { after, before, test } from 'node:test'
import assert from 'node:assert/strict'
import { fileURLToPath } from 'node:url'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createServer } from 'vite'
import {
  PER_PAGE_OPTIONS, emptyForm, formFromDepartment, managerOptionLabel, managerText, pageWindow, rowNumber, splitErrors, toPayload,
} from '../src/views/departmentForm.js'

test('toPayload chỉ gửi bốn trường nghiệp vụ, cắt khoảng trắng, trưởng phòng rỗng = null, không có company_id', () => {
  const payload = toPayload({ code: ' DEV ', name: '  Phòng A ', manager_id: '', description: ' mô tả ', company_id: 2, id: 9 })
  assert.deepEqual(payload, { code: 'DEV', name: 'Phòng A', manager_id: null, description: 'mô tả' })
  assert.equal(toPayload({ ...emptyForm(), manager_id: '102' }).manager_id, 102)
  assert.deepEqual(Object.keys(toPayload(emptyForm())), ['code', 'name', 'manager_id', 'description'])
  assert.equal(toPayload({}).code, '')
})

test('toPayload không tự đổi chữ thường thành chữ hoa (để PHP báo lỗi đúng đặc tả)', () => {
  assert.equal(toPayload({ code: 'dev' }).code, 'dev')
})

test('splitErrors tách lỗi theo ô, khóa lạ vào general, dữ liệu rỗng hoặc sai kiểu không gây lỗi', () => {
  const result = splitErrors({ code: 'Mã phòng ban đã tồn tại.', manager_id: 'Trưởng phòng không hợp lệ.', per_page: 'x' })
  assert.deepEqual(result.byField, { code: 'Mã phòng ban đã tồn tại.', manager_id: 'Trưởng phòng không hợp lệ.' })
  assert.deepEqual(result.general, ['x'])
  assert.deepEqual(splitErrors(null), { byField: {}, general: [] })
  assert.deepEqual(splitErrors(undefined), { byField: {}, general: [] })
  assert.deepEqual(splitErrors('lỗi'), { byField: {}, general: [] })
})

test('STT nối tiếp qua các trang; số dòng mặc định 10 hoặc 20', () => {
  assert.equal(rowNumber(0, { page: 1, per_page: 10 }), 1)
  assert.equal(rowNumber(9, { page: 1, per_page: 10 }), 10)
  assert.equal(rowNumber(0, { page: 3, per_page: 20 }), 41)
  assert.equal(rowNumber(0, undefined), 1)
  assert.deepEqual(PER_PAGE_OPTIONS, [10, 20])
})

test('trưởng phòng rỗng hiển thị "—"; nhãn danh sách chọn là "mã – tên"', () => {
  assert.equal(managerText({ manager_name: null }), '—')
  assert.equal(managerText({ manager_name: '   ' }), '—')
  assert.equal(managerText({}), '—')
  assert.equal(managerText(undefined), '—')
  assert.equal(managerText({ manager_name: 'Phạm Thị Minh' }), 'Phạm Thị Minh')
  assert.equal(managerOptionLabel({ code: 'NV0001', name: 'Phạm Thị Minh' }), 'NV0001 – Phạm Thị Minh')
})

test('pageWindow bật/tắt nút Trước/Sau đúng biên', () => {
  assert.deepEqual(pageWindow({ page: 1, total_pages: 1 }), { page: 1, total: 1, hasPrev: false, hasNext: false })
  assert.deepEqual(pageWindow({ page: 1, total_pages: 3 }), { page: 1, total: 3, hasPrev: false, hasNext: true })
  assert.deepEqual(pageWindow({ page: 3, total_pages: 3 }), { page: 3, total: 3, hasPrev: true, hasNext: false })
  assert.deepEqual(pageWindow(undefined), { page: 1, total: 1, hasPrev: false, hasNext: false })
})

let vite
let DepartmentView
before(async () => {
  vite = await createServer({
    root: fileURLToPath(new URL('..', import.meta.url)),
    appType: 'custom', logLevel: 'silent', server: { middlewareMode: true, hmr: false, watch: null },
  })
  DepartmentView = (await vite.ssrLoadModule('/src/views/DepartmentView.vue')).default
})
after(async () => { await vite?.close() })

test('màn Phòng ban lúc đầu: có ô tìm kiếm và nút Thêm mới, đang tải, chưa có dữ liệu viết cứng, chưa mở form', async () => {
  const html = await renderToString(createSSRApp(DepartmentView))
  assert.ok(html.includes('role="search"'))
  assert.ok(html.includes('Thêm mới') && html.includes('Tìm kiếm'))
  assert.ok(html.includes('Đang tải danh sách phòng ban'))
  assert.ok(!html.includes('<table'))
  assert.ok(!html.includes('Thêm phòng ban'))
  for (const hardcoded of ['Phòng Phát triển', 'Phòng Kiểm thử', 'DEV', 'QA']) assert.ok(!html.includes(hardcoded), hardcoded)
})

test('formFromDepartment điền sẵn form Sửa, null thành chuỗi rỗng, giữ trưởng phòng', () => {
  assert.deepEqual(
    formFromDepartment({ id: 12, code: 'QA', name: 'Phòng Kiểm thử', manager_id: 107, description: null }),
    { code: 'QA', name: 'Phòng Kiểm thử', manager_id: 107, description: '' },
  )
  assert.deepEqual(formFromDepartment({ code: 'HR', name: 'N', manager_id: null }), { code: 'HR', name: 'N', manager_id: '', description: '' })
  assert.deepEqual(formFromDepartment(null), emptyForm())
})
