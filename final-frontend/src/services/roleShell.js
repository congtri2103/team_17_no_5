export const ROLE_HOME_HASH = {
  admin: '#/admin',
  hr: '#/hr',
  employee: '#/employee',
}

export const KNOWN_HASHES = ['#/', '#/register', '#/forgot-password', '#/activate', '#/set-password', '#/admin/users', '#/hr/profile', '#/employee/profile', '#/employee/requests', '#/admin', '#/hr', '#/hr/attendances', '#/hr/attendance-list', '#/hr/leave', '#/hr/departments', '#/hr/employees', '#/hr/company-config', '#/hr/employee-new', '#/employee', '#/employee/attendance', '#/employee/leave']

export function defaultHashForRole(role) {
  return ROLE_HOME_HASH[role] || '#/'
}

export function isKnownHash(hash) {
  if (/^#\/admin\/users\?status=[012]$/.test(hash)) return true
  // Màn Sửa nhân viên nhận ID trên hash: #/hr/employee-edit?id=105 (chỉ chữ số, kiểm tra quyền/công ty ở server).
  if (/^#\/hr\/employee-edit\?id=[1-9][0-9]{0,9}$/.test(hash || '')) return true
  if (['#/activate', '#/set-password'].includes(hash?.split('?')[0])) return true
  return !hash || hash === '#' || KNOWN_HASHES.includes(hash)
}

export function requiredRoleForHash(hash) {
  if (hash === '#/admin' || hash.startsWith('#/admin/')) return 'admin'
  if (hash === '#/hr' || hash.startsWith('#/hr/')) return 'hr'
  if (hash === '#/employee' || hash.startsWith('#/employee/')) return 'employee'
  return null
}

export function canAccessHash(role, hash) {
  const required = requiredRoleForHash(hash)
  if (!required) return true
  return required === role
}
