import { test } from 'node:test'
import assert from 'node:assert/strict'
import { ApiError, createApiClient } from '../src/services/api.js'

const success = (data) => ({ ok: true, status: 200, json: async () => ({ success: true, code: 200, data, errors: {} }) })

test('GET gửi cookie và mã hóa query; POST gửi JSON/CSRF; token có thể xóa', async () => {
  const calls = []
  const api = createApiClient({ fetchImpl: async (...args) => { calls.push(args); return success({ id: 1 }) } })
  assert.deepEqual(await api.request('/app/controller/announcement.php', { query: { q: 'tiếng Việt & SQL', page: 1 } }), { id: 1 })
  const [url, options] = calls[0]
  assert.equal(new URL(url).searchParams.get('q'), 'tiếng Việt & SQL')
  assert.equal(options.credentials, 'include')
  assert.equal(options.redirect, 'error')
  assert.equal(options.headers['Content-Type'], undefined)
  api.setCsrfToken('server-token')
  await api.request('/app/controller/announcement.php', { method: 'POST', body: { title: 'Xin chào' } })
  assert.equal(calls[1][1].headers['X-CSRF-Token'], 'server-token')
  assert.equal(calls[1][1].headers['Content-Type'], 'application/json')
  assert.equal(JSON.parse(calls[1][1].body).title, 'Xin chào')
  api.setCsrfToken(null)
  await api.request('/app/controller/announcement.php', { method: 'POST', body: {} })
  assert.equal(calls[2][1].headers['X-CSRF-Token'], undefined)
})

test('FormData giữ boundary do trình duyệt tạo', async () => {
  const api = createApiClient({ fetchImpl: async (_, options) => {
    assert.ok(options.body instanceof FormData)
    assert.equal(options.headers['Content-Type'], undefined)
    return success(null)
  } })
  const body = new FormData()
  body.append('name', 'test')
  await api.request('/app/controller/announcement.php', { method: 'POST', body })
})

test('422 giữ lỗi theo trường và không tự retry POST', async () => {
  let calls = 0
  const api = createApiClient({ fetchImpl: async () => {
    calls++
    return { ok: false, status: 422, json: async () => ({ success: false, message: 'Sai dữ liệu', errors: { title: 'Bắt buộc' } }) }
  } })
  await assert.rejects(api.request('/app/controller/announcement.php', { method: 'POST', body: {} }),
    (e) => e instanceof ApiError && e.status === 422 && e.errors.title === 'Bắt buộc')
  assert.equal(calls, 1)
})

test('phân biệt 401/403, lỗi mạng, JSON sai và hủy request', async () => {
  for (const status of [401, 403]) {
    const api = createApiClient({ fetchImpl: async () => ({ ok: false, status, json: async () => ({ success: false, message: 'Không có quyền' }) }) })
    await assert.rejects(api.request('/app/controller/announcement.php'), (e) => e.status === status)
  }
  const offline = createApiClient({ fetchImpl: async () => { throw new TypeError('network') } })
  await assert.rejects(offline.request('/app/controller/announcement.php'), (e) => e.status === 0)
  const html = createApiClient({ fetchImpl: async () => ({ ok: false, status: 500, json: async () => { throw new SyntaxError() } }) })
  await assert.rejects(html.request('/app/controller/announcement.php'), (e) => e.status === 500)
  const invalid = createApiClient({ fetchImpl: async () => ({ ok: true, status: 200, json: async () => ({ items: [] }) }) })
  await assert.rejects(invalid.request('/app/controller/announcement.php'), /định dạng/)
  const aborted = createApiClient({ fetchImpl: async (_, { signal }) => { throw signal.reason } })
  const controller = new AbortController()
  controller.abort()
  await assert.rejects(aborted.request('/app/controller/announcement.php', { signal: controller.signal }), (e) => e.name === 'AbortError')
})

test('chặn đường dẫn ngoài controller, URL credential, header injection và GET body', async () => {
  const api = createApiClient({ fetchImpl: async () => { throw new Error('Không được gọi mạng') } })
  for (const path of ['https://other.example/x', '//other.example/x', '/app/controller/../config.php', '/config/local.php']) {
    await assert.rejects(api.request(path), /Đường dẫn/)
  }
  assert.throws(() => createApiClient({ baseUrl: 'https://user:password@example.com' }), /URL/)
  assert.throws(() => api.setCsrfToken('a\r\nb'), /token/)
  await assert.rejects(api.request('/app/controller/announcement.php', { body: {} }), /GET\/HEAD/)
})

test('tên controller có số và dấu gạch ngang vẫn gọi đúng backend', async () => {
  const calls = []
  const api = createApiClient({ fetchImpl: async (url) => { calls.push(url); return success(null) } })
  await api.request('/app/controller/leave_v2.php')
  await api.request('/app/controller/time-off.php', { query: { page: 2 } })
  assert.equal(new URL(calls[0]).pathname, '/app/controller/leave_v2.php')
  assert.equal(new URL(calls[1]).pathname, '/app/controller/time-off.php')
  assert.equal(new URL(calls[1]).searchParams.get('page'), '2')
  for (const path of ['/app/controller/../leave_v2.php', '/app/controller/%2e%2e/leave_v2.php', '/app/controller/time-off.php#fragment']) {
    await assert.rejects(api.request(path), /Đường dẫn/)
  }
  assert.equal(calls.length, 2)
})

test('hủy request giữ nguyên reason tùy chỉnh, kể cả string/null', async () => {
  for (const reason of [new Error('Người dùng hủy'), 'cancelled', null]) {
    const controller = new AbortController()
    controller.abort(reason)
    const api = createApiClient({ fetchImpl: async (_, { signal }) => { throw signal.reason } })
    let rejected = false
    try {
      await api.request('/app/controller/announcement.php', { signal: controller.signal })
    } catch (error) {
      rejected = true
      assert.equal(error, reason)
    }
    assert.equal(rejected, true)
  }
})

test('hủy khi đọc response body không bị báo nhầm thành JSON sai', async () => {
  const controller = new AbortController()
  const reason = new Error('Hủy trong lúc đọc body')
  const api = createApiClient({ fetchImpl: async () => ({
    ok: true, status: 200,
    json: async () => { controller.abort(reason); throw reason },
  }) })
  await assert.rejects(api.request('/app/controller/announcement.php', { signal: controller.signal }), (error) => error === reason)
})

test('máy chủ từ chối tệp lớn trước khi PHP trả JSON', async () => {
  const client = createApiClient({ fetchImpl: async () => new Response('<html>413</html>', { status: 413 }) })
  await assert.rejects(client.request('/app/controller/profile.php', { method: 'POST', body: new FormData() }),
    e => e.status === 413 && e.errors.avatar.includes('Dung lượng'))
})
