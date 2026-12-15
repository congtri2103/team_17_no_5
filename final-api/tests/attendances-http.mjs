// Chỉ dùng DB test đã import SQL tổng thật. Router cấp session chỉ tồn tại trong thư mục tạm.
import assert from 'node:assert/strict'
import { spawn } from 'node:child_process'
import { mkdtemp, readFile, rm, writeFile } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { dirname, resolve, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { createServer } from 'node:net'

const database = process.argv.find((arg) => arg.startsWith('--database='))?.slice(11) || ''
if (!/^hrm17_c_attendance_test[a-z0-9_]*$/.test(database)) {
  throw new Error('Dùng DB test vừa import: node final-api/tests/attendances-http.mjs --database=hrm17_c_attendance_test')
}
const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
try { await readFile(join(root, 'final-api/app/common/auth.php')) } catch {
  throw new Error('Cần helper auth.php của A (PR #20) trước khi kiểm thử API công.')
}
const temporary = await mkdtemp(join(tmpdir(), 'hrm17-c-http-'))
const quote = (value) => "'" + value.replaceAll('\\', '\\\\').replaceAll("'", "\\'") + "'"
const router = `<?php
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
$name = getenv('HRM_C_TEST_DATABASE');
if (!preg_match('/\\Ahrm17_c_attendance_test[a-z0-9_]*\\z/', $name ?: '')) { exit; }
require_once ${quote(join(root, 'final-api/app/controller/attendance.php'))};
$socket = getenv('HRM_TEST_SOCKET');
$location = $socket ? 'unix_socket='.$socket : 'host='.(getenv('HRM_TEST_HOST') ?: '127.0.0.1').';port='.(getenv('HRM_TEST_PORT') ?: '3306');
$pdo = new PDO('mysql:'.$location.';dbname='.$name.';charset=utf8mb4', getenv('HRM_TEST_USER') ?: 'root', getenv('HRM_TEST_PASSWORD') ?: '',
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/app/controller/attendance.php') { attendance_api($pdo); }
api_init();
if ($path === '/_test/session') {
    // Tạo session kiểm thử qua helper thật, không phải endpoint đăng nhập sản phẩm.
    $body = read_json_body();
    $code = $body['company'] ?? 'techviet';
    $stmt = $pdo->prepare('SELECT id FROM companies WHERE code=?'); $stmt->execute([$code]);
    $cid = (int)$stmt->fetchColumn();
    $role = $body['role'] ?? 'hr';
    if ($role === 'admin') { $id = (int)$pdo->query("SELECT id FROM admins WHERE login_id='admin001'")->fetchColumn(); }
    elseif ($role === 'hr') { $stmt=$pdo->prepare('SELECT id FROM users WHERE company_id=?'); $stmt->execute([$cid]); $id=(int)$stmt->fetchColumn(); }
    elseif ($role === 'employee') { $stmt=$pdo->prepare("SELECT id FROM employees WHERE company_id=? AND code='NV0002'"); $stmt->execute([$cid]); $id=(int)$stmt->fetchColumn(); }
    else { throw new ApiException(422, 'Test role invalid.'); }
    if (!empty($body['wrong_company'])) { $cid = (int)$pdo->query('SELECT id FROM companies WHERE id<>'.$cid.' LIMIT 1')->fetchColumn(); }
    auth_login_session(['role'=>$role, 'id'=>$id, 'company_id'=>$cid]);
    json_response(true, 'Test session ready.');
}
if ($path === '/_test/status') {
    $body=read_json_body();
    if (!in_array($body['status'] ?? null, [1,2], true)) { throw new ApiException(422, 'Invalid status.'); }
    $stmt=$pdo->prepare("UPDATE users u JOIN companies c ON c.id=u.company_id SET u.status=? WHERE c.code='techviet'");
    $stmt->execute([$body['status']]); json_response(true, 'Test status ready.');
}
if ($path === '/_test/facts') {
    $pdo->exec("SET time_zone='+07:00'");
    json_response(true, 'Test oracle.', [
        'month'=>$pdo->query("SELECT DATE_FORMAT(CURDATE(), '%Y-%m')")->fetchColumn(),
        'previous'=>$pdo->query("SELECT DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL DAYOFMONTH(CURDATE()) DAY), '%Y-%m')")->fetchColumn(),
        'server'=>$pdo->getAttribute(PDO::ATTR_SERVER_VERSION), 'php'=>PHP_VERSION,
        'rows'=>$pdo->query('SELECT a.*, c.code AS company_code, e.code AS employee_code, e.name AS employee_name FROM attendances a JOIN companies c ON c.id=a.company_id JOIN employees e ON e.id=a.employee_id ORDER BY a.id')->fetchAll(),
    ]);
}
throw new ApiException(404, 'Not found.');
`
await writeFile(join(temporary, 'router.php'), router)
const reserve = createServer()
await new Promise((resolve, reject) => { reserve.once('error', reject); reserve.listen(0, '127.0.0.1', resolve) })
const port = reserve.address().port
await new Promise((resolve) => reserve.close(resolve))
let logs = ''
let startupError
const php = spawn(process.env.HRM_TEST_PHP || 'php', ['-d', `session.save_path=${temporary}`, '-S', `127.0.0.1:${port}`, join(temporary, 'router.php')], {
  cwd: root, env: { ...process.env, HRM_C_TEST_DATABASE: database }, stdio: ['ignore','pipe','pipe'],
})
php.on('error', (error) => { startupError = error })
php.stdout.on('data', (value) => { logs += value })
php.stderr.on('data', (value) => { logs += value })
const base = `http://127.0.0.1:${port}`
const cookies = new Map()
let checks = 0
function verify(value, message) { assert.ok(value, message); checks++ }
async function request(path, { method = 'GET', body, origin = 'http://127.0.0.1:5173' } = {}) {
  const response = await fetch(base + path, { method, headers: {
    Origin: origin, Cookie: [...cookies].map(([key,value]) => `${key}=${value}`).join('; '),
    ...(body ? { 'Content-Type':'application/json' } : {}),
  }, ...(body ? { body:JSON.stringify(body) } : {}) })
  for (const header of response.headers.getSetCookie()) {
    const [pair] = header.split(';'); const split = pair.indexOf('=')
    cookies.set(pair.slice(0,split), pair.slice(split+1))
  }
  const data = response.status === 204 ? null : await response.json()
  return { response, data }
}
async function status(path, expected, options) {
  const result = await request(path, options)
  verify(result.response.status === expected, `${path}: expected ${expected}, got ${result.response.status}: ${JSON.stringify(result.data)}`)
  return result
}
const endpoint = '/app/controller/attendance.php'
try {
  let ready = false
  for (let attempt=0; attempt<100; attempt++) {
    if (startupError) throw startupError
    if (php.exitCode !== null) throw new Error(logs)
    try { await fetch(base + '/_ready'); ready=true; break } catch { await new Promise((resolve) => setTimeout(resolve, 50)) }
  }
  if (!ready) throw new Error('PHP server chưa khởi động. '+logs)
  const facts = (await status('/_test/facts',200)).data.data
  verify(facts.rows.length > 0, 'Cần import schema.sql và seed.sql thật trước khi chạy')
  await status(endpoint,401)
  for (const role of ['admin','employee']) {
    await status('/_test/session',200,{ method:'POST', body:{role} })
    await status(endpoint,403)
  }
  await status('/_test/session',200,{ method:'POST', body:{role:'hr',wrong_company:true} })
  await status(endpoint,403)
  await status(endpoint,401)
  for (const company of ['techviet','novasoft']) {
    cookies.clear()
    await status('/_test/session',200,{ method:'POST', body:{role:'hr',company} })
    const initial = await status(endpoint,200)
    verify(initial.data.data.month === facts.month, 'Tháng mặc định phải là tháng hiện tại')
    verify(initial.data.data.pagination.per_page === 20, 'Mặc định 20 dòng/trang')
    verify(initial.response.headers.get('access-control-allow-credentials') === 'true', 'Cần hỗ trợ cookie Vue/PHP')
    for (const month of [facts.previous, facts.month]) {
      const expected = facts.rows.filter((row) => row.company_code === company && row.work_date.startsWith(month))
      const rows = []
      let pages = 1
      for (let page=1; page<=pages; page++) {
        const { data } = await status(`${endpoint}?month=${month}&per_page=100&page=${page}`,200)
        verify(data.data.pagination.total === expected.length, 'Số dòng phải đúng DB và đúng công ty')
        pages = data.data.pagination.total_pages
        rows.push(...data.data.items)
      }
      verify(rows.length === expected.length, 'Phân trang phải lấy đủ dữ liệu, không trùng')
      verify(new Set(rows.map((row) => row.id)).size === rows.length, 'Không trùng bản ghi giữa các trang')
      for (const row of rows) {
        const source = expected.find((item) => Number(item.id) === row.id)
        verify(!!source, 'API trả dữ liệu công ty/tháng khác')
        for (const field of ['employee_code','employee_name','work_date','check_in','check_out']) verify(row[field] === source[field], `Sai dữ liệu ${field}`)
        for (const field of ['employee_id','late_minutes','early_minutes','work_minutes']) verify(row[field] === Number(source[field]), `Sai kiểu/giá trị ${field}`)
        verify(!('password' in row) && !('email' in row) && !('edited_reason' in row), 'Không trả trường ngoài bảng công T2')
      }
    }
    for (const query of ['company_id=2','employee_id=201','id=1','month[]=2026-12','month=2026-13','month=9999-01','month=%27%20OR%201%3D1','page=0','per_page=101']) {
      await status(`${endpoint}?${query}`,422)
    }
    const empty = (await status(`${endpoint}?month=2000-01`,200)).data.data
    verify(empty.items.length === 0 && empty.pagination.total === 0, 'Tháng trống phải trả danh sách rỗng')
    await status(endpoint,405,{ method:'POST', body:{} })
    await status(endpoint,405,{ method:'PUT', body:{} })
    await status(endpoint,405,{ method:'DELETE' })
    await status(endpoint,204,{ method:'OPTIONS' })
    await status(endpoint,403,{ origin:'https://untrusted.invalid' })
  }
  await status('/_test/session',200,{ method:'POST', body:{role:'hr',company:'techviet'} })
  await status(endpoint,200)
  await status('/_test/status',200,{ method:'POST', body:{status:2} })
  await status(endpoint,403)
  await status(endpoint,401)
  await status('/_test/status',200,{ method:'POST', body:{status:1} })
  const after = (await status('/_test/facts',200)).data.data
  assert.deepEqual(after.rows, facts.rows); checks++
  console.log(JSON.stringify({checks, rows:facts.rows.length, server:facts.server, php:facts.php, month:facts.month, auth:'A/PR #20'},null,2))
} catch (error) {
  error.message += '\nPHP log:\n'+logs
  throw error
} finally {
  try { await request('/_test/status',{method:'POST',body:{status:1}}) } catch {}
  if (php.exitCode === null && php.signalCode === null && !startupError) {
    const stopped = new Promise((resolve) => php.once('close', resolve))
    php.kill('SIGTERM'); await stopped
  }
  await rm(temporary,{recursive:true,force:true})
}
