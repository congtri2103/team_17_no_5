export const ROLE_HOME_HASH = {
  admin: '#/admin',
  hr: '#/hr',
  employee: '#/employee',
}

export const KNOWN_HASHES = ['#/', '#/forgot-password', '#/set-password', '#/admin', '#/admin/users', '#/hr', '#/hr/attendances', '#/hr/attendance-list', '#/hr/leave', '#/hr/departments', '#/hr/employees', '#/employee', '#/employee/attendance', '#/employee/leave']

export function baseHash(hash) {
  return (hash || '#/').split('?')[0] || '#/'
}

export function defaultHashForRole(role) {
  return ROLE_HOME_HASH[role] || '#/'
}

export function isKnownHash(hash) {
  const clean = baseHash(hash)
  return !clean || clean === '#' || KNOWN_HASHES.includes(clean)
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
