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

test('T5 bật CSV và lịch sử nghỉ phép, chờ API hồ sơ', () => {
  assert.equal(profileApi, false)
  assert.equal(requestsApi, true)
  assert.equal(routeAvailable('#/employee/requests'), true)
  assert.equal(csvApi, true)
  for (const hash of ['#/hr/profile', '#/employee/profile']) {
    assert.equal(routeAvailable(hash, true), false)
  }
})
