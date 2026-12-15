// Tích hợp api.js -> endpoint đăng nhập thật của A -> API công của C, không cấp session giả.
import assert from 'node:assert/strict'
import { spawn } from 'node:child_process'
import { cp, mkdtemp, mkdir, readFile, rm, writeFile } from 'node:fs/promises'
import { createHash } from 'node:crypto'
import { tmpdir } from 'node:os'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath, pathToFileURL } from 'node:url'
import { createServer } from 'node:net'
import { createApiClient, ApiError } from '../../final-frontend/src/services/api.js'

const option = (key) => process.argv.find((value) => value.startsWith(`--${key}=`))?.slice(key.length + 3)
const database = option('database') || ''
if (!/^hrm17_c_attendance_test[a-z0-9_]*$/.test(database)) throw new Error('Chọn DB test mới đã import SQL: --database=hrm17_c_attendance_test_login')
const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const authPath = resolve(option('auth-controller') || join(root, 'final-api/app/controller/auth.php'))
let authSource
try { authSource = await readFile(authPath) } catch { throw new Error('Cần endpoint auth.php thật của A; xem --auth-controller trong docs/phan-c-no11-t2.md.') }
const temporary = await mkdtemp(join(tmpdir(), 'hrm17-login-attendance-'))
const web = join(temporary, 'web')
let server, logs = '', startError
const authDigest = createHash('sha256').update(authSource).digest('hex')
try {
  await mkdir(web)
  await mkdir(join(temporary, 'sessions'))
  await cp(join(root, 'final-api/app'), join(web, 'app'), { recursive: true })
  await writeFile(join(web, 'app/controller/auth.php'), authSource)
  // Chỉ sửa GIÁ TRỊ cấu hình trong bản sao tạm; file bộ khung gốc giữ nguyên byte.
  let config = await readFile(join(web, 'app/common/db.php'), 'utf8')
  const quote = (value) => "'" + value.replaceAll('\\', '\\\\').replaceAll("'", "\\'") + "'"
  const dbPort = Number(process.env.HRM_TEST_PORT || 3306)
  assert.ok(Number.isInteger(dbPort) && dbPort > 0 && dbPort <= 65535, 'Port DB không hợp lệ')
  const settings = { host: process.env.HRM_TEST_HOST || '127.0.0.1', port: dbPort,
    name: database, username: process.env.HRM_TEST_USER || 'root', password: process.env.HRM_TEST_PASSWORD || '' }
  for (const [key, value] of Object.entries(settings)) {
    const pattern = new RegExp(`('${key}'\\s*=>\\s*)(?:'[^']*'|[0-9]+)`, 'g')
    assert.equal([...config.matchAll(pattern)].length, 1, `Không tìm được đúng một cấu hình ${key}`)
    config = config.replace(pattern, (_, prefix) => prefix + (typeof value === 'number' ? String(value) : quote(value)))
  }
  await writeFile(join(web, 'app/common/db.php'), config)
  const reserve = createServer()
  await new Promise((done, fail) => { reserve.once('error', fail); reserve.listen(0, '127.0.0.1', done) })
  const port = reserve.address().port
  await new Promise((done) => reserve.close(done))
  server = spawn(process.env.HRM_TEST_PHP || 'php', ['-d', `session.save_path=${join(temporary, 'sessions')}`,
    '-S', `127.0.0.1:${port}`, '-t', web], { stdio: ['ignore','pipe','pipe'] })
  server.on('error', (error) => { startError = error })
  server.stdout.on('data', (value) => { logs += value })
  server.stderr.on('data', (value) => { logs += value })
  const base = `http://127.0.0.1:${port}`
  let ready = false
  for (let n=0; n<100; n++) {
    if (startError) throw startError
    if (server.exitCode !== null) throw new Error(logs)
    try { await fetch(base + '/'); ready = true; break } catch { await new Promise((done) => setTimeout(done, 50)) }
  }
  assert.ok(ready, 'PHP test server chưa khởi động')
  let checks = 0
  const verify = (value, message) => { assert.ok(value, message); checks++ }
  const browser = () => {
    const jar = new Map()
    return createApiClient({ baseUrl: base, fetchImpl: async (url, options) => {
      const headers = new Headers(options.headers)
      headers.set('Origin', 'http://127.0.0.1:5173')
      headers.set('Cookie', [...jar].map(([key,value]) => `${key}=${value}`).join('; '))
      const response = await fetch(url, { ...options, headers })
      for (const cookie of response.headers.getSetCookie()) {
        const [pair] = cookie.split(';'); const at = pair.indexOf('=')
        if (at > 0) jar.set(pair.slice(0,at), pair.slice(at+1))
      }
      return response
    } })
  }
  const rejects = async (client, path, status, options) => {
    await assert.rejects(client.request(path, options), (error) => error instanceof ApiError && error.status === status)
    checks++
  }
  const auth = '/app/controller/auth.php'
  const attendance = '/app/controller/attendance.php'
  await rejects(browser(), attendance, 401)
  for (const account of [
    { company:1, code:'techviet', username:'hr1@company1.demo', password:'HrDemo@123' },
    { company:2, code:'novasoft', username:'hr2@company2.demo', password:'Hr2Demo@123' },
  ]) {
    const client = browser()
    const user = await client.request(auth+'?action=login', { method:'POST', body:{ username:account.username, password:account.password } })
    verify(user.role === 'hr' && user.company_id === account.company && user.company_code === account.code, 'Đăng nhập HR sai công ty')
    verify(typeof user.csrf_token === 'string' && user.csrf_token.length === 64, 'Thiếu CSRF thật từ A')
    client.setCsrfToken(user.csrf_token)
    const restored = await client.request(auth)
    verify(restored.id === user.id && restored.company_id === user.company_id, 'GET session phải giữ đúng HR')
    const data = await client.request(attendance)
    verify(data.company.id === account.company && data.items.length > 0, 'Không xem được công của công ty HR')
    verify(data.items.every((item) => Number.isInteger(item.work_minutes) && typeof item.employee_name === 'string'), 'Dữ liệu công sai kiểu')
    await rejects(client, attendance+'?company_id='+(account.company === 1 ? 2 : 1), 422)
    // api.js xóa token khi 403; lấy lại bằng GET phiên thật, như lúc A khôi phục phiên.
    client.setCsrfToken('invalid-csrf')
    await rejects(client, auth+'?action=logout', 403, { method:'POST' })
    const stillActive = await client.request(auth)
    verify(stillActive.id === user.id, 'CSRF sai không đồng nghĩa đã đăng xuất')
    client.setCsrfToken(stillActive.csrf_token)
    await client.request(auth+'?action=logout', { method:'POST' }); checks++
    await rejects(client, auth, 401)
    await rejects(client, attendance, 401)
  }
  for (const body of [
    { username:'admin001', password:'AdminDemo@123' },
    { company_code:'techviet', username:'nv0002@techviet.example.com', password:'Demo@12345' },
    { company_code:'novasoft', username:'nv0002@novasoft.example.com', password:'Demo@12345' },
  ]) {
    const client = browser()
    const user = await client.request(auth+'?action=login', { method:'POST', body })
    verify(['admin','employee'].includes(user.role), 'Sai vai trò thử quyền')
    await rejects(client, attendance, 403)
    client.setCsrfToken((await client.request(auth)).csrf_token)
    await client.request(auth+'?action=logout', { method:'POST' }); checks++
  }
  const client = browser()
  await rejects(client, auth+'?action=login', 401, { method:'POST', body:{ username:'hr1@company1.demo',password:'incorrect' } })
  await rejects(client, attendance, 401)
  let ui
  if (option('browser')) {
    const {testAttendanceApp}=await import(pathToFileURL(join(root,'final-frontend/tests/attendance-browser.mjs')).href)
    ui=await testAttendanceApp({phpBase:base,temporary,binary:option('browser'),artifacts:option('artifacts-dir')})
  }
  console.log(JSON.stringify({ checks, database, auth_controller_sha256:authDigest, ui,
    source:'Endpoint đăng nhập thật của A + api.js thật của C, không tạo session giả', php:process.env.HRM_TEST_PHP || 'php' }, null, 2))
} catch (error) {
  error.message += '\nPHP log:\n' + logs
  throw error
} finally {
  if (server && server.exitCode === null && server.signalCode === null && !startError) {
    const done = new Promise((resolve) => server.once('close', resolve))
    server.kill('SIGTERM'); await done
  }
  await rm(temporary, { recursive:true, force:true })
}
