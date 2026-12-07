// Chỉ chạy với API announcement mẫu trên DB phát triển riêng.
// Tạo/xóa đúng bản ghi do test tạo, không dùng dữ liệu HRM.
import assert from 'node:assert/strict'
import { createApiClient } from '../src/services/api.js'

const base = process.env.API_TEST_BASE_URL || 'http://127.0.0.1:8000'
const api = createApiClient({ baseUrl: base })
const path = '/app/controller/announcement.php'
let createdId
try {
  const list = await api.request(path, { query: { page: 1, per_page: 5 } })
  assert.ok(Array.isArray(list.items))
  assert.ok(list.pagination.total >= 1, 'Chưa nhập database/smoke/announcements.sql')
  await assert.rejects(api.request(path, { method: 'POST', body: {} }), (e) => e.status === 422 && typeof e.errors.title === 'string')
  const item = await api.request(path, { method: 'POST', body: { title: 'C kiểm thử kết nối', content: 'Chỉ là dữ liệu kiểm thử API mẫu.' } })
  createdId = item.id
  assert.equal((await api.request(path, { query: { id: createdId } })).title, 'C kiểm thử kết nối')
  await api.request(path, { method: 'PUT', query: { id: createdId }, body: { title: 'C đã kiểm tra', content: 'Kiểm thử request ghi.' } })
  assert.equal((await api.request(path, { query: { id: createdId } })).title, 'C đã kiểm tra')
  const allowed = await fetch(`${base}${path}`, { headers: { Origin: 'http://127.0.0.1:5173' } })
  assert.equal(allowed.headers.get('Access-Control-Allow-Origin'), 'http://127.0.0.1:5173')
  assert.equal(allowed.headers.get('Access-Control-Allow-Credentials'), 'true')
  const blocked = await fetch(`${base}${path}`, { headers: { Origin: 'https://outside.example' } })
  assert.equal(blocked.status, 403)
  const preflight = await fetch(`${base}${path}`, { method: 'OPTIONS', headers: { Origin: 'http://127.0.0.1:5173', 'Access-Control-Request-Method': 'POST', 'Access-Control-Request-Headers': 'Content-Type,X-CSRF-Token' } })
  assert.equal(preflight.status, 204)
  assert.ok(preflight.headers.get('Access-Control-Allow-Headers').includes('X-CSRF-Token'))
  console.log('PASS: API client -> PHP gốc -> MySQL; GET/POST/PUT, validation 422, CORS và preflight.')
} finally {
  if (createdId) {
    await api.request(path, { method: 'DELETE', query: { id: createdId } })
    await assert.rejects(api.request(path, { query: { id: createdId } }), (e) => e.status === 404)
  }
}
