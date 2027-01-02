import test from 'node:test'
import assert from 'node:assert/strict'
import { routeAvailable, profileApi, requestsApi, csvApi } from '../src/services/features.js'

test('Các trang quản trị T4 theo cấu hình API, kể cả hash có query', () => {
  for (const hash of ['#/admin/users?status=1', '#/hr/employee-new', '#/hr/employee-edit?id=105', '#/hr/company-config']) {
    assert.equal(routeAvailable(hash), true)
    assert.equal(routeAvailable(hash, false), false)
  }
  for (const hash of ['#/hr/departments', '#/hr/employees', '#/activate?token=test', '#/set-password?token=test']) {
    assert.equal(routeAvailable(hash, false), true)
  }
})

test('Bật API T4 không tự mở các chức năng chưa có backend', () => {
  assert.equal(profileApi, false)
  assert.equal(requestsApi, false)
  assert.equal(csvApi, false)
  for (const hash of ['#/hr/profile', '#/employee/profile', '#/employee/requests']) {
    assert.equal(routeAvailable(hash, true), false)
  }
})
