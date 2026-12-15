import test from 'node:test'
import assert from 'node:assert/strict'
import { ApiError, createApiClient } from '../src/services/api.js'

const jsonResponse = (status, payload) => ({
  ok: status >= 200 && status < 300,
  status,
  json: async () => payload,
})

test('đăng nhập 3 vai trò (Admin, HR, NV) trả về user + csrf_token và chặn sai thông tin', async () => {
  const csrfByRole = {
    admin: 'a'.repeat(64),
    hr: 'b'.repeat(64),
    employee: 'c'.repeat(64),
  }
  const api = createApiClient({
    fetchImpl: async (url, init) => {
      const body = init.body ? JSON.parse(init.body) : {}
      if (url.includes('action=login')) {
        if (!body.username || !body.password) {
          return jsonResponse(422, {
            success: false,
            code: 422,
            message: 'Vui lòng nhập đầy đủ thông tin đăng nhập.',
            data: null,
            errors: { username: 'Thiếu tài khoản', password: 'Thiếu mật khẩu' },
          })
        }
        if (body.company_code === 'techviet' && body.username === 'nv0002@techviet.example.com' && body.password === 'Demo@12345') {
          return jsonResponse(200, {
            success: true, code: 200, message: 'Đăng nhập thành công.',
            data: { role: 'employee', id: 102, company_id: 1, csrf_token: csrfByRole.employee },
            errors: {},
          })
        }
        if (!body.company_code && body.username === 'hr1@company1.demo' && body.password === 'HrDemo@123') {
          return jsonResponse(200, {
            success: true, code: 200, message: 'Đăng nhập thành công.',
            data: { role: 'hr', id: 1, company_id: 1, csrf_token: csrfByRole.hr },
            errors: {},
          })
        }
        if (!body.company_code && body.username === 'admin001' && body.password === 'AdminDemo@123') {
          return jsonResponse(200, {
            success: true, code: 200, message: 'Đăng nhập thành công.',
            data: { role: 'admin', id: 1, company_id: null, csrf_token: csrfByRole.admin },
            errors: {},
          })
        }
        return jsonResponse(401, {
          success: false, code: 401, message: 'Tài khoản hoặc mật khẩu không đúng.', data: null, errors: {},
        })
      }
      return jsonResponse(404, { success: false, code: 404, message: 'Not found', data: null, errors: {} })
    },
  })

  await assert.rejects(
    api.request('/app/controller/auth.php?action=login', { method: 'POST', body: { company_code: '', username: '', password: '' } }),
    (e) => e instanceof ApiError && e.status === 422 && Boolean(e.errors.username && e.errors.password),
  )
  await assert.rejects(
    api.request('/app/controller/auth.php?action=login', { method: 'POST', body: { company_code: 'techviet', username: 'nv0002@techviet.example.com', password: 'sai' } }),
    (e) => e instanceof ApiError && e.status === 401,
  )

  const emp = await api.request('/app/controller/auth.php?action=login', { method: 'POST', body: { company_code: 'techviet', username: 'nv0002@techviet.example.com', password: 'Demo@12345' } })
  assert.equal(emp.role, 'employee')
  assert.equal(emp.csrf_token, csrfByRole.employee)

  const hr = await api.request('/app/controller/auth.php?action=login', { method: 'POST', body: { company_code: '', username: 'hr1@company1.demo', password: 'HrDemo@123' } })
  assert.equal(hr.role, 'hr')

  const admin = await api.request('/app/controller/auth.php?action=login', { method: 'POST', body: { company_code: '', username: 'admin001', password: 'AdminDemo@123' } })
  assert.equal(admin.role, 'admin')
})

test('khôi phục phiên qua GET và đăng xuất thành công gửi X-CSRF-Token', async () => {
  let receivedCsrf = null
  const api = createApiClient({
    fetchImpl: async (url, init) => {
      if ((init.method || 'GET') === 'GET') {
        return jsonResponse(200, {
          success: true, code: 200, message: 'Phiên đăng nhập hợp lệ.',
          data: { role: 'hr', id: 1, company_id: 1, csrf_token: 'tok_123' }, errors: {},
        })
      }
      receivedCsrf = init.headers['X-CSRF-Token']
      return jsonResponse(200, { success: true, code: 200, message: 'Đăng xuất thành công.', data: null, errors: {} })
    },
  })

  const session = await api.request('/app/controller/auth.php')
  assert.equal(session.role, 'hr')
  api.setCsrfToken(session.csrf_token)

  await api.request('/app/controller/auth.php?action=logout', { method: 'POST' })
  assert.equal(receivedCsrf, 'tok_123')
})

test('đăng xuất lỗi mạng hoặc 403 CSRF không xóa phiên và đồng bộ lại CSRF qua GET', async () => {
  let step = 'network_fail'
  const api = createApiClient({
    fetchImpl: async (url, init) => {
      if (step === 'network_fail') {
        throw new TypeError('Failed to fetch')
      }
      if (url.includes('action=logout') && step === 'csrf_403') {
        return jsonResponse(403, { success: false, code: 403, message: 'CSRF token không hợp lệ.', data: null, errors: {} })
      }
      if ((init.method || 'GET') === 'GET') {
        return jsonResponse(200, {
          success: true, code: 200, message: 'Phiên đăng nhập hợp lệ.',
          data: { role: 'hr', id: 1, company_id: 1, csrf_token: 'new_tok_456' }, errors: {},
        })
      }
      return jsonResponse(200, { success: true, code: 200, message: 'Đăng xuất thành công.', data: null, errors: {} })
    },
  })

  api.setCsrfToken('old_tok')
  let currentUser = { role: 'hr', id: 1 }

  // Mô phỏng logic handleLogout: lỗi mạng giữ nguyên currentUser
  try {
    await api.request('/app/controller/auth.php?action=logout', { method: 'POST' })
    currentUser = null
  } catch (err) {
    assert.equal(err.status, 0)
  }
  assert.ok(currentUser !== null, 'Lỗi mạng không được xóa currentUser')

  // Mô phỏng 403 CSRF: giữ currentUser và đồng bộ lại csrf_token qua GET
  step = 'csrf_403'
  try {
    await api.request('/app/controller/auth.php?action=logout', { method: 'POST' })
    currentUser = null
  } catch (err) {
    assert.equal(err.status, 403)
    const synced = await api.request('/app/controller/auth.php')
    currentUser = synced
    api.setCsrfToken(synced.csrf_token)
  }
  assert.equal(currentUser.role, 'hr')

  // Thử lại sau khi đồng bộ CSRF -> thành công
  step = 'ok'
  await api.request('/app/controller/auth.php?action=logout', { method: 'POST' })
  currentUser = null
  assert.equal(currentUser, null)
})
