import test from 'node:test'
import assert from 'node:assert/strict'
import { displayName, menuHeading, menuItems, toHeaderUser } from '../src/components/headerMenu.js'
import { canAccessHash, defaultHashForRole, isKnownHash } from '../src/services/roleShell.js'

test('phân luồng route theo 3 vai trò và chặn truy cập sai vai trò', () => {
  assert.equal(defaultHashForRole('admin'), '#/admin')
  assert.equal(defaultHashForRole('hr'), '#/hr')
  assert.equal(defaultHashForRole('employee'), '#/employee')

  assert.equal(isKnownHash('#/hr/attendances'), true)
  assert.equal(isKnownHash('#/admin/users'), true)
  assert.equal(canAccessHash('admin', '#/admin/users'), true)
  assert.equal(canAccessHash('hr', '#/admin/users'), false)
  assert.equal(canAccessHash('employee', '#/admin/users'), false)
  assert.equal(isKnownHash('#/set-password?token=abc'), true)
  assert.equal(isKnownHash('#/hr/departments'), true)
  assert.equal(canAccessHash('hr', '#/hr/departments'), true)
  assert.equal(canAccessHash('employee', '#/hr/departments'), false)
  assert.equal(canAccessHash('admin', '#/hr/departments'), false)
  assert.equal(isKnownHash('#/hr/employees'), true)
  assert.equal(canAccessHash('hr', '#/hr/employees'), true)
  assert.equal(canAccessHash('employee', '#/hr/employees'), false)
  assert.equal(isKnownHash('#/hr/company-config'), true)
  assert.equal(canAccessHash('hr', '#/hr/company-config'), true)
  assert.equal(canAccessHash('employee', '#/hr/company-config'), false)
  assert.equal(canAccessHash('admin', '#/hr/company-config'), false)
  assert.equal(isKnownHash('#/hr/employee-new'), true)
  assert.equal(isKnownHash('#/hr/employee-edit?id=105'), true)
  assert.equal(isKnownHash('#/hr/employee-edit?id=abc'), false)
  assert.equal(isKnownHash('#/hr/employee-edit?id=1&x=2'), false)
  assert.equal(isKnownHash('#/hr/employee-edit'), false)
  assert.equal(canAccessHash('hr', '#/hr/employee-edit?id=105'), true)
  assert.equal(canAccessHash('employee', '#/hr/employee-edit?id=105'), false)
  assert.equal(canAccessHash('admin', '#/hr/employee-new'), false)
  assert.equal(isKnownHash('#/abc'), false)

  assert.equal(canAccessHash('admin', '#/admin'), true)
  assert.equal(canAccessHash('admin', '#/hr'), false)
  assert.equal(canAccessHash('hr', '#/hr'), true)
  assert.equal(canAccessHash('hr', '#/employee'), false)
  assert.equal(canAccessHash('employee', '#/employee'), true)
  assert.equal(canAccessHash('employee', '#/admin'), false)
})

test('toHeaderUser chuyển đổi login_at, avatar_url và menu cho 3 vai trò', () => {
  const cases = [
    { role: 'admin', name: 'admin001', login_at: '2026-12-15 23:00', avatar_url: null, expectedHeading: 'Đăng nhập lúc: 2026-12-15 23:00' },
    { role: 'hr', name: 'HR TechViet', email: 'hr1@company1.demo', company_name: 'TechViet', login_at: '2026-12-15 23:01', avatar_url: null, expectedHeading: 'Đăng nhập lúc: 2026-12-15 23:01' },
    { role: 'employee', name: 'Nhân viên 2', code: 'NV0002', company_name: 'TechViet', avatar_url: null, expectedHeading: 'NV0002 · TechViet' },
  ]
  for (const payload of cases) {
    const user = toHeaderUser(payload)
    assert.equal(user.role, payload.role)
    assert.equal(displayName(user), payload.name)
    assert.equal(menuHeading(user), payload.expectedHeading)
    assert.deepEqual(menuItems(user.role), [{ key: 'logout', label: 'Đăng xuất' }])
  }
})

test('T4 chỉ mở công và phép đúng vai trò', () => {
  for (const path of ['#/hr/attendances','#/hr/attendance-list','#/hr/leave','#/employee/attendance','#/employee/leave']) {
    assert.ok(isKnownHash(path))
    for (const role of ['hr','employee','admin']) {
      assert.equal(canAccessHash(role,path),path.startsWith('#/'+role+'/'))
    }
  }
})
