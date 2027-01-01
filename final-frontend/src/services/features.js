// Bật khi triển khai cùng bộ API đầy đủ của giao diện HRM 17.
export const extendedApi = import.meta.env?.VITE_EXTENDED_API === 'true'

const extendedRoutes = new Set([
  '#/admin/users', '#/hr/profile', '#/hr/employee-new', '#/hr/employee-edit',
  '#/hr/company-config', '#/employee/profile', '#/employee/requests',
])

export function routeAvailable(hash) {
  return extendedApi || !extendedRoutes.has(hash.split('?')[0])
}
