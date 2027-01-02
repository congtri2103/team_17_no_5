const defaultBase = import.meta.env?.VITE_API_BASE_URL || 'http://127.0.0.1:8000'

export function assetUrl(path) {
  return path?.startsWith('/avatar/') ? defaultBase.replace(/\/$/, '') + path : null
}

export class ApiError extends Error {
  constructor(message, status = 0, errors = {}) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.errors = errors && typeof errors === 'object' && !Array.isArray(errors) ? errors : {}
  }
}

// Mỗi client giữ token trong bộ nhớ, không dùng localStorage hay token giả.
// A nối setCsrfToken() với token thật từ backend khi auth.php sẵn sàng.
export function createApiClient({ baseUrl = defaultBase, fetchImpl = (...args) => fetch(...args) } = {}) {
  const base = new URL(baseUrl)
  if (!['http:', 'https:'].includes(base.protocol) || base.search || base.hash || base.username || base.password) {
    throw new Error('URL backend không hợp lệ.')
  }
  const prefix = base.href.replace(/\/$/, '')
  let token = null

  function setCsrfToken(value) {
    if (value !== null && (typeof value !== 'string' || /[\r\n]/.test(value))) {
      throw new TypeError('CSRF token phải là chuỗi hoặc null.')
    }
    token = value || null
  }

  async function request(path, { method = 'GET', query = {}, body, signal } = {}) {
    if (!/^\/app\/controller\/[a-z0-9_-]+\.php(?:\?[^#]*)?$/.test(path)) {
      throw new Error('Đường dẫn API phải thuộc /app/controller/.')
    }
    const url = new URL(`${prefix}${path}`)
    for (const [key, value] of Object.entries(query)) {
      if (value !== null && value !== undefined) url.searchParams.set(key, String(value))
    }
    method = method.toUpperCase()
    const write = !['GET', 'HEAD'].includes(method)
    if (!write && body !== undefined) throw new Error('GET/HEAD không nhận request body.')
    const headers = { Accept: 'application/json' }
    if (write && token) headers['X-CSRF-Token'] = token
    const multipart = body instanceof FormData
    if (body !== undefined && !multipart) headers['Content-Type'] = 'application/json'

    let response
    try {
      response = await fetchImpl(url.href, {
        method, credentials: 'include', redirect: 'error', headers, signal,
        body: body === undefined ? undefined : multipart ? body : JSON.stringify(body),
      })
    } catch (error) {
      if (signal?.aborted || error?.name === 'AbortError') throw error
      throw new ApiError('Không kết nối được PHP API. Kiểm tra backend và cấu hình URL.', 0)
    }
    // PHP's built-in server can reject oversized requests before invoking the controller.
    if (response.status === 413) {
      const message = 'Dung lượng tải lên vượt quá giới hạn của máy chủ.'
      throw new ApiError(message, 413, { avatar: message })
    }
    let result
    try { result = await response.json() } catch (error) {
      if (signal?.aborted || error?.name === 'AbortError') throw error
      throw new ApiError('PHP API trả về dữ liệu không phải JSON hợp lệ.', response.status)
    }
    if (!result || typeof result.success !== 'boolean') {
      throw new ApiError('JSON không đúng định dạng api.php của giảng viên.', response.status)
    }
    if (!response.ok || !result.success) {
      if ([401, 403].includes(response.status)) token = null
      // Không tự retry request ghi: tránh thêm dữ liệu hai lần khi mạng lỗi.
      throw new ApiError(result.message || 'Yêu cầu thất bại.', response.status, result.errors)
    }
    return result.data
  }

  return { request, setCsrfToken }
}

const client = createApiClient()
export const apiRequest = client.request
export const setCsrfToken = client.setCsrfToken
