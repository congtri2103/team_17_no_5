import { after, before, test } from 'node:test'
import assert from 'node:assert/strict'
import { fileURLToPath } from 'node:url'
import { createSSRApp, h } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createServer } from 'vite'
import { displayName, menuHeading, menuItems, safeAvatarUrl, toHeaderUser } from '../src/components/headerMenu.js'

test('menu theo vai trò: chỉ có Đăng xuất; hồ sơ chỉ hiện khi được bật và không dành cho Admin', () => {
  const labels = (role, options) => menuItems(role, options).map((item) => item.label)
  assert.deepEqual(labels('admin'), ['Đăng xuất'])
  assert.deepEqual(labels('hr'), ['Đăng xuất'])
  assert.deepEqual(labels('employee'), ['Đăng xuất'])
  assert.deepEqual(labels('hr', { profileAvailable: true }), ['Hồ sơ', 'Đăng xuất'])
  assert.deepEqual(labels('employee', { profileAvailable: true }), ['Hồ sơ của tôi', 'Đăng xuất'])
  assert.deepEqual(labels('admin', { profileAvailable: true }), ['Đăng xuất'])
  assert.deepEqual(labels('root', { profileAvailable: true }), ['Đăng xuất'])
  assert.deepEqual(labels(undefined), ['Đăng xuất'])
  // Không có mục nghiệp vụ nào vượt checkpoint T2.
  for (const role of ['admin', 'hr', 'employee']) {
    for (const item of menuItems(role, { profileAvailable: true })) assert.ok(['profile', 'logout'].includes(item.key))
  }
})

test('tên hiển thị có dự phòng theo vai trò, không để trống', () => {
  assert.equal(displayName({ role: 'hr', name: '  Phạm Thị Minh ' }), 'Phạm Thị Minh')
  assert.equal(displayName({ role: 'admin', name: '' }), 'Quản trị viên')
  assert.equal(displayName({ role: 'employee' }), 'Nhân viên')
  assert.equal(displayName({ role: 'hr', name: 42 }), 'HR')
  assert.equal(displayName(null), 'Tài khoản')
})

test('dòng đầu menu: Admin/HR hiện giờ đăng nhập do server cấp, nhân viên hiện mã · công ty', () => {
  assert.equal(menuHeading({ role: 'admin', loginAt: '2026-12-09 08:30' }), 'Đăng nhập lúc: 2026-12-09 08:30')
  assert.equal(menuHeading({ role: 'hr', loginAt: '2026-12-09 08:30' }), 'Đăng nhập lúc: 2026-12-09 08:30')
  assert.equal(menuHeading({ role: 'hr' }), '')
  assert.equal(menuHeading({ role: 'employee', employeeCode: 'NV0002', companyName: 'TechViet' }), 'NV0002 · TechViet')
  assert.equal(menuHeading({ role: 'employee', employeeCode: 'NV0002' }), 'NV0002')
  assert.equal(menuHeading({ role: 'employee' }), '')
})

test('avatar chỉ nhận http(s) hoặc đường dẫn gốc; chặn javascript:, data:, //host', () => {
  assert.equal(safeAvatarUrl('https://cdn.example.com/a.png'), 'https://cdn.example.com/a.png')
  assert.equal(safeAvatarUrl('/avatar/a.png'), '/avatar/a.png')
  for (const bad of ['javascript:alert(1)', 'data:image/png;base64,AAAA', '//evil.example/a.png', 'a.png', '', '  ', null, undefined, 5]) {
    assert.equal(safeAvatarUrl(bad), null, String(bad))
  }
})

test('toHeaderUser đổi dữ liệu snake_case của auth.php sang props và không tự biến tên tệp avatar thành URL', () => {
  const user = toHeaderUser({
    role: 'employee', id: 101, name: 'Phạm Thị Minh', email: 'a@example.com', code: 'NV0001',
    company_name: 'TechViet', avatar: 'abc123.png', login_at: '2026-12-09 08:30', csrf_token: 'x',
  })
  assert.deepEqual(user, {
    role: 'employee', name: 'Phạm Thị Minh', email: 'a@example.com', companyName: 'TechViet',
    employeeCode: 'NV0001', avatarUrl: null, loginAt: '2026-12-09 08:30',
  })
  assert.equal(toHeaderUser({ role: 'hr', name: 'HR', avatar_url: '/avatar/x.png' }).avatarUrl, '/avatar/x.png')
  assert.equal('csrf_token' in user, false)
  for (const bad of [null, undefined, 'x', [], {}, { role: 'root', name: 'x' }]) assert.equal(toHeaderUser(bad), null)
})

// --- Render phía server bằng Vite sẵn có (không thêm thư viện) ---
let vite
let AppHeader
before(async () => {
  vite = await createServer({
    root: fileURLToPath(new URL('..', import.meta.url)),
    appType: 'custom', logLevel: 'silent', server: { middlewareMode: true, hmr: false, watch: null },
  })
  AppHeader = (await vite.ssrLoadModule('/src/components/AppHeader.vue')).default
})
after(async () => { await vite?.close() })

const render = (props, slots) => renderToString(createSSRApp({ render: () => h(AppHeader, props, slots) }))

test('chưa có user (đang tải/chưa đăng nhập): không có khối tài khoản, slot start vẫn hiển thị', async () => {
  const html = await render({ user: null }, { start: () => h('b', 'Thương hiệu') })
  assert.ok(html.includes('Thương hiệu'))
  assert.ok(!html.includes('aria-haspopup'))
  assert.ok(!html.includes('role="menu"'))
})

test('Admin: tên từ props, avatar mặc định (SVG), menu đóng sẵn và có thuộc tính ARIA', async () => {
  const html = await render({ user: { role: 'admin', name: 'admin001' } })
  assert.ok(html.includes('admin001'))
  assert.ok(html.includes('<svg'))
  assert.ok(!html.includes('<img'))
  assert.ok(html.includes('aria-haspopup="menu"'))
  assert.ok(html.includes('aria-expanded="false"'))
  assert.ok(!html.includes('role="menu"'))
  assert.ok(!html.includes('aria-controls'))
})

test('có avatarUrl hợp lệ thì dùng ảnh; URL không an toàn thì quay về avatar mặc định', async () => {
  const withImg = await render({ user: { role: 'hr', name: 'HR', avatarUrl: 'https://cdn.example.com/a.png' } })
  assert.ok(withImg.includes('<img') && withImg.includes('https://cdn.example.com/a.png'))
  const unsafe = await render({ user: { role: 'hr', name: 'HR', avatarUrl: 'javascript:alert(1)' } })
  assert.ok(!unsafe.includes('<img') && unsafe.includes('<svg'))
})

test('tên và email có ký tự HTML bị escape, không chèn được thẻ script', async () => {
  const html = await render({ user: { role: 'hr', name: '<script>alert(1)</script>' } })
  assert.ok(!html.includes('<script>alert(1)</script>'))
  assert.ok(html.includes('&lt;script&gt;'))
})
