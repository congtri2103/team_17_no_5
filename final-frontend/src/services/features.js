// T4 is integrated here. No5/No17 still depend on the shared profile endpoint.
export const extendedApi = import.meta.env?.VITE_EXTENDED_API !== 'false'
export const profileApi = import.meta.env?.VITE_PROFILE_API === 'true'

export const requestsApi = import.meta.env?.VITE_REQUESTS_API !== 'false'
export const csvApi = import.meta.env?.VITE_CSV_API !== 'false'

const extendedRoutes = new Set([
  '#/admin/users', '#/hr/employee-new', '#/hr/employee-edit', '#/hr/company-config',
])

export function routeAvailable(hash, extended = extendedApi) {
  const path = hash.split('?')[0]
  if (path === '#/employee/profile' || path === '#/hr/profile') return profileApi
  if (path === '#/employee/requests') return requestsApi
  return extended || !extendedRoutes.has(path)
}
