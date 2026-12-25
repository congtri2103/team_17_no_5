import { after, before, test } from 'node:test'
import assert from 'node:assert/strict'
import { fileURLToPath } from 'node:url'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createServer } from 'vite'
import {
  FIELDS, WEEKDAYS, breakText, dayLabels, formatLeaveDays, splitErrors, summaryRows, toForm, toPayload,
} from '../src/views/companyConfig.js'

const config = {
  code: 'techviet', name: 'Công ty A', work_start: '08:30', work_end: '17:30', break_start: '12:00', break_end: '13:00',
  late_grace_minutes: 5, work_days: [1, 2, 3, 4, 5], annual_leave_days: 12,
}

test('toForm đọc dữ liệu API; dữ liệu thiếu cho form rỗng, không lỗi', () => {
  assert.deepEqual(toForm(config), config)
  assert.deepEqual(toForm(null).work_days, [])
  assert.equal(toForm(undefined).name, '')
  const copy = toForm(config)
  copy.work_days.push(7)
  assert.deepEqual(config.work_days, [1, 2, 3, 4, 5], 'toForm không dùng chung mảng với dữ liệu gốc')
})

test('toPayload chỉ gửi trường cấu hình và action; không có company_id hay mã công ty', () => {
  const payload = toPayload({ ...toForm(config), company_id: 2, id: 9, code: 'hacked' }, 'confirm')
  assert.deepEqual(Object.keys(payload), ['action', ...FIELDS])
  assert.equal(payload.action, 'confirm')
  assert.equal(payload.late_grace_minutes, 5)
  assert.equal(payload.annual_leave_days, 12)
  assert.ok(!('company_id' in payload) && !('code' in payload) && !('id' in payload))
})

test('toPayload: cắt khoảng trắng, nghỉ trưa rỗng = null, số rỗng giữ rỗng để PHP báo lỗi, ngày sắp xếp', () => {
  const payload = toPayload({
    name: '  X  ', work_start: ' 09:00 ', work_end: '18:00', break_start: '', break_end: null,
    late_grace_minutes: '', work_days: ['5', 1, '3'], annual_leave_days: '14,5',
  }, 'save')
  assert.equal(payload.name, 'X')
  assert.equal(payload.work_start, '09:00')
  assert.equal(payload.break_start, null)
  assert.equal(payload.break_end, null)
  assert.equal(payload.late_grace_minutes, '')
  assert.deepEqual(payload.work_days, [1, 3, 5])
  assert.equal(payload.annual_leave_days, 14.5)
  assert.equal(toPayload({}, 'confirm').annual_leave_days, '')
})

test('splitErrors tách lỗi theo ô; lỗi liên trường (general) và khóa lạ vào general', () => {
  const result = splitErrors({ work_end: 'Giờ kết thúc phải sau giờ bắt đầu.', general: 'Khung giờ làm việc không hợp lệ.', action: 'x' })
  assert.deepEqual(result.byField, { work_end: 'Giờ kết thúc phải sau giờ bắt đầu.' })
  assert.deepEqual(result.general, ['Khung giờ làm việc không hợp lệ.', 'x'])
  assert.deepEqual(splitErrors(null), { byField: {}, general: [] })
  assert.deepEqual(splitErrors('lỗi'), { byField: {}, general: [] })
})

test('nhãn ngày làm việc theo ISO 1–7, định dạng phép và nghỉ trưa', () => {
  assert.deepEqual(WEEKDAYS.map((d) => d.value), [1, 2, 3, 4, 5, 6, 7])
  assert.deepEqual(dayLabels([1, 2, 3, 4, 5]), ['T2', 'T3', 'T4', 'T5', 'T6'])
  assert.deepEqual(dayLabels([7, 1]), ['T2', 'CN'])
  assert.deepEqual(dayLabels(null), [])
  assert.equal(formatLeaveDays(12), '12')
  assert.equal(formatLeaveDays(14.5), '14,5')
  assert.equal(formatLeaveDays('x'), '—')
  assert.equal(breakText(config), '12:00 – 13:00')
  assert.equal(breakText({ break_start: null, break_end: null }), 'Không nghỉ trưa')
})

test('bước xác nhận liệt kê đủ 9 dòng theo đặc tả, đúng thứ tự', () => {
  const rows = summaryRows(config)
  assert.deepEqual(rows.map((r) => r[0]), [
    'Mã công ty', 'Tên công ty', 'Giờ bắt đầu làm', 'Giờ kết thúc', 'Nghỉ trưa từ', 'Nghỉ trưa đến',
    'Số phút cho phép đi muộn', 'Ngày làm việc', 'Số ngày phép năm mặc định',
  ])
  assert.equal(rows[7][1], 'T2, T3, T4, T5, T6')
  assert.equal(summaryRows({ ...config, break_start: null, break_end: null })[4][1], '—')
})

let vite
let CompanyConfigView
before(async () => {
  vite = await createServer({
    root: fileURLToPath(new URL('..', import.meta.url)),
    appType: 'custom', logLevel: 'silent', server: { middlewareMode: true, hmr: false, watch: null },
  })
  CompanyConfigView = (await vite.ssrLoadModule('/src/views/CompanyConfigView.vue')).default
})
after(async () => { await vite?.close() })

test('màn Cấu hình lúc đầu: đang tải, chưa có form hay dữ liệu viết cứng', async () => {
  const html = await renderToString(createSSRApp(CompanyConfigView))
  assert.ok(html.includes('Công ty &gt; Cấu hình'))
  assert.ok(html.includes('Đang tải cấu hình công ty'))
  assert.ok(!html.includes('<form') && !html.includes('techviet') && !html.includes('08:30'))
})
