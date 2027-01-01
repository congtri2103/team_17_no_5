export const ROLE_HOME_HASH = {
  admin: '#/admin',
  hr: '#/hr',
  employee: '#/employee',
}

export const KNOWN_HASHES = ['#/', '#/register', '#/activate', '#/forgot-password', '#/set-password', '#/admin', '#/admin/users', '#/hr', '#/hr/attendances', '#/hr/attendance-list', '#/hr/leave', '#/hr/departments', '#/hr/employees', '#/hr/company-config', '#/hr/employee-new', '#/employee', '#/employee/attendance', '#/employee/leave']

export function baseHash(hash) {
  return (hash || '#/').split('?')[0] || '#/'
}

export function defaultHashForRole(role) {
  return ROLE_HOME_HASH[role] || '#/'
}

export function isKnownHash(hash) {
  if (/^#\/hr\/employee-edit\?id=[1-9][0-9]{0,9}$/.test(hash || '')) return true
  const clean = baseHash(hash)
  return !clean || clean === '#' || KNOWN_HASHES.includes(clean)
}

export function requiredRoleForHash(hash) {
  const clean = baseHash(hash)
  if (clean === '#/admin' || clean.startsWith('#/admin/')) return 'admin'
  if (clean === '#/hr' || clean.startsWith('#/hr/')) return 'hr'
  if (clean === '#/employee' || clean.startsWith('#/employee/')) return 'employee'
  return null
}

export function canAccessHash(role, hash) {
  const required = requiredRoleForHash(hash)
  if (!required) return true
  return required === role
}
