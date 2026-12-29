import { after, before, test } from 'node:test'
import assert from 'node:assert/strict'
import { fileURLToPath } from 'node:url'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createServer } from 'vite'
import { PER_PAGE_OPTIONS, dateText, labelText, pageWindow, rowNumber, skillsText, statusClass } from '../src/views/employeeList.js'

test('STT nối tiếp qua các trang; số dòng mặc định 10 hoặc 20', () => {
  assert.equal(rowNumber(0, { page: 1, per_page: 10 }), 1)
  assert.equal(rowNumber(9, { page: 1, per_page: 10 }), 10)
  assert.equal(rowNumber(0, { page: 3, per_page: 20 }), 41)
  assert.equal(rowNumber(0, undefined), 1)
  assert.deepEqual(PER_PAGE_OPTIONS, [10, 20])
})

test('pageWindow bật/tắt nút Trước/Sau đúng biên', () => {
  assert.deepEqual(pageWindow({ page: 1, total_pages: 1 }), { page: 1, total: 1, hasPrev: false, hasNext: false })
  assert.deepEqual(pageWindow({ page: 1, total_pages: 2 }), { page: 1, total: 2, hasPrev: false, hasNext: true })
  assert.deepEqual(pageWindow({ page: 2, total_pages: 2 }), { page: 2, total: 2, hasPrev: true, hasNext: false })
  assert.deepEqual(pageWindow(undefined), { page: 1, total: 1, hasPrev: false, hasNext: false })
})

test('kỹ năng nối bằng dấu phẩy; rỗng hoặc sai kiểu hiển thị "—"', () => {
  assert.equal(skillsText({ skills: ['PHP', 'React / Vue', 'Tiếng Anh'] }), 'PHP, React / Vue, Tiếng Anh')
  assert.equal(skillsText({ skills: [] }), '—')
  assert.equal(skillsText({ skills: [' ', null, 5] }), '—')
  assert.equal(skillsText({}), '—')
  assert.equal(skillsText(undefined), '—')
  assert.equal(skillsText({ skills: 'PHP' }), '—')
})

test('nhãn và ngày thiếu hoặc sai định dạng hiển thị "—", ngày hợp lệ giữ nguyên chuỗi', () => {
  assert.equal(labelText('Developer'), 'Developer')
  assert.equal(labelText('  '), '—')
  assert.equal(labelText(null), '—')
  assert.equal(labelText(3), '—')
  assert.equal(dateText('2021-03-01'), '2021-03-01')
  assert.equal(dateText('01/03/2021'), '—')
  assert.equal(dateText(null), '—')
  assert.equal(dateText('2021-03-01T00:00:00Z'), '—')
})

test('class trạng thái: đang làm, đã nghỉ việc, mã lạ không tô màu', () => {
  assert.equal(statusClass({ status: 1 }), 'status-ok')
  assert.equal(statusClass({ status: 2 }), 'status-off')
  assert.equal(statusClass({ status: 9 }), '')
  assert.equal(statusClass({ status: '1' }), '')
  assert.equal(statusClass(undefined), '')
})

let vite
let EmployeeView
before(async () => {
  vite = await createServer({
    root: fileURLToPath(new URL('..', import.meta.url)),
    appType: 'custom', logLevel: 'silent', server: { middlewareMode: true, hmr: false, watch: null },
  })
  EmployeeView = (await vite.ssrLoadModule('/src/views/EmployeeView.vue')).default
})
after(async () => { await vite?.close() })

test('màn Nhân viên lúc đầu: có ô tìm kiếm, đang tải, chưa có bảng và không có dữ liệu viết cứng', async () => {
  const html = await renderToString(createSSRApp(EmployeeView))
  assert.ok(html.includes('role="search"'))
  assert.ok(html.includes('Tìm kiếm'))
  assert.ok(html.includes('Đang tải danh sách nhân viên'))
  assert.ok(!html.includes('<table'))
  for (const hardcoded of ['Phạm Thị Minh', 'NV0001', 'Developer', 'Đang làm']) assert.ok(!html.includes(hardcoded), hardcoded)
})

import { DEFAULT_STATUSES, buildQuery, deleteQuestion, editHash, emptyFilters, isFiltered, toggleValue } from '../src/views/employeeList.js'

test('buildQuery: mặc định gửi trạng thái Đang làm, không gửi bộ lọc trống và không có company_id', () => {
  const query = buildQuery({ keyword: 'minh', page: 2, perPage: 20 })
  assert.deepEqual(query, { q: 'minh', page: 2, per_page: 20, status: '1' })
  assert.ok(!('company_id' in query))
})

test('buildQuery: gửi phòng ban, chức danh, nhiều kỹ năng và trạng thái đã chọn; bỏ chọn hết trạng thái = status rỗng', () => {
  const filters = { department_id: 11, job_title: 2, skills: ['SQL', 'PHP'], statuses: [2, 1] }
  assert.deepEqual(buildQuery({ filters }), { q: '', page: 1, per_page: 10, department_id: 11, job_title: 2, skills: 'SQL,PHP', status: '1,2' })
  assert.equal(buildQuery({ filters: { ...emptyFilters(), statuses: [] } }).status, '')
})

test('toggleValue không sửa mảng cũ và không thêm trùng', () => {
  const list = [1]
  assert.deepEqual(toggleValue(list, 2, true), [1, 2])
  assert.deepEqual(toggleValue([1, 2], 2, true), [1, 2])
  assert.deepEqual(toggleValue([1, 2], 1, false), [2])
  assert.deepEqual(list, [1])
})

test('isFiltered chỉ true khi khác mặc định', () => {
  assert.equal(isFiltered('', emptyFilters()), false)
  assert.equal(isFiltered(' x ', emptyFilters()), true)
  assert.equal(isFiltered('', { ...emptyFilters(), statuses: [1, 2] }), true)
  assert.equal(isFiltered('', { ...emptyFilters(), skills: ['PHP'] }), true)
  assert.deepEqual(DEFAULT_STATUSES, [1])
})

test('câu hỏi xóa và hash sửa nhân viên', () => {
  assert.equal(deleteQuestion({ code: 'NV0001', name: 'Phạm Thị Minh' }), 'Bạn có chắc chắn muốn xóa nhân viên NV0001 – Phạm Thị Minh?')
  assert.equal(editHash({ id: 101 }), '#/hr/employee-edit?id=101')
  assert.equal(editHash({ id: '1&x=2' }), '#/hr/employee-edit?id=1%26x%3D2')
})
