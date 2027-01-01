// Tùy chọn của attendance-login-http.mjs: chạy App thật với PHP/DB thật trong Chrome riêng.
import assert from 'node:assert/strict'
import { spawn } from 'node:child_process'
import { mkdir, readFile, writeFile } from 'node:fs/promises'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { createServer } from 'vite'

export async function testAttendanceApp({ phpBase, temporary, binary, artifacts, port = 5173 }) {
  const frontend = resolve(dirname(fileURLToPath(import.meta.url)), '..')
  const html = await readFile(join(frontend, 'tests/attendance-app.html'), 'utf8')
  const previousBase = process.env.VITE_API_BASE_URL
  process.env.VITE_API_BASE_URL = phpBase
  let browser
  let vite
  try {
    vite = await createServer({
      root: frontend, logLevel: 'error',
      define: { 'import.meta.env.VITE_API_BASE_URL': JSON.stringify(phpBase) },
      server: { host:'127.0.0.1', port, strictPort:true, hmr:false },
      plugins: [{ name:'attendance-browser-test', configureServer(server) {
        server.middlewares.use(async (req,res,next) => {
          if (req.url?.split('?')[0] !== '/__attendance_test') return next()
          try {
            const output = await server.transformIndexHtml('/__attendance_test',html)
            res.setHeader('Content-Type','text/html; charset=utf-8'); res.end(output)
          } catch (error) { next(error) }
        })
      } }],
    })
    await vite.listen()
    const output = artifacts ? resolve(artifacts) : temporary
    await mkdir(output,{recursive:true})
    const screenshot = join(output,'attendance-app.png')
    let dom = '', errors = '', spawnError
    browser = spawn(binary, ['--headless','--disable-gpu','--no-first-run','--no-default-browser-check',
      '--disable-background-networking',`--user-data-dir=${join(temporary,'browser-profile')}`,
      '--window-size=1100,900','--virtual-time-budget=25000',`--screenshot=${screenshot}`,
      '--dump-dom',`http://127.0.0.1:${port}/__attendance_test`], {stdio:['ignore','pipe','pipe']})
    browser.stdout.on('data',(value)=>{dom+=value})
    browser.stderr.on('data',(value)=>{errors+=value})
    browser.on('error',(error)=>{spawnError=error})
    const exit = await Promise.race([
      new Promise((done)=>browser.once('close',(code)=>done(code))),
      new Promise((_,fail)=>{const timer=setTimeout(()=>fail(new Error('Chrome chưa kết thúc sau 45 giây')),45000);timer.unref()}),
    ])
    if (spawnError) throw spawnError
    await writeFile(join(output,'attendance-app.html'),dom)
    assert.equal(exit,0,errors)
    const summary = dom.match(/<p id="test-result"[^>]*>([\s\S]*?)<\/p>/)?.[1]
    assert.ok(/data-c-status="PASS"/.test(dom),'Kiểm thử App thất bại: '+summary)
    const checks = Number(dom.match(/data-c-checks="(\d+)"/)?.[1])
    assert.ok(checks > 0,'Không nhận được số kiểm tra App')
    return {checks,screenshot:artifacts ? screenshot : '(ảnh trong thư mục test tạm đã dọn)',summary}
  } finally {
    if (browser && browser.exitCode===null && browser.signalCode===null) {
      const closed=new Promise((done)=>browser.once('close',done)); browser.kill('SIGTERM'); await closed
    }
    await vite?.close()
    if (previousBase === undefined) delete process.env.VITE_API_BASE_URL
    else process.env.VITE_API_BASE_URL = previousBase
  }
}
