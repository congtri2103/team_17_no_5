export const ROLE_HOME_HASH = {
  admin: '#/admin',
  hr: '#/hr',
  employee: '#/employee',
}

export const KNOWN_HASHES = ['#/', '#/admin', '#/hr', '#/hr/attendances', '#/hr/attendance-list', '#/hr/leave', '#/hr/departments', '#/hr/employees', '#/hr/company-config', '#/employee', '#/employee/attendance', '#/employee/leave']

export function defaultHashForRole(role) {
  return ROLE_HOME_HASH[role] || '#/'
}

export function isKnownHash(hash) {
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
