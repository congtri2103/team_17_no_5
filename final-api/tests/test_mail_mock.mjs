// Kiểm thử offline mail.php bằng mock SMTP server cục bộ (không cần mạng).
import assert from 'node:assert/strict'
import { spawn, spawnSync } from 'node:child_process'
import { mkdirSync, rmSync, writeFileSync } from 'node:fs'
import net from 'node:net'
import { tmpdir } from 'node:os'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const mailPhp = join(root, 'final-api/app/common/mail.php')
const phpBin = process.env.HRM_TEST_PHP || 'php'

function runPhpAsync(code) {
  return new Promise((resolvePromise, rejectPromise) => {
    const child = spawn(phpBin, ['-r', code], { stdio: ['ignore', 'pipe', 'pipe'] })
    let stdout = ''
    let stderr = ''
    child.stdout.on('data', (d) => { stdout += d })
    child.stderr.on('data', (d) => { stderr += d })
    child.on('close', (status) => {
      if (status !== 0) return rejectPromise(new Error(stderr || stdout || `PHP exited ${status}`))
      resolvePromise(JSON.parse(stdout.trim()))
    })
  })
}

// 1. Kiểm tra hrm_frontend_url() tự chuẩn hóa hash
const urls = await runPhpAsync(`
require ${JSON.stringify(mailPhp)};
echo json_encode([
  hrm_frontend_url('#/activate', ['token' => 'abc']),
  hrm_frontend_url('/#/activate', ['token' => 'abc']),
  hrm_frontend_url('/activate', ['token' => 'abc']),
  hrm_frontend_url('activate', ['token' => 'abc']),
]);
`)
for (const u of urls) {
  assert.equal(u, 'http://127.0.0.1:5173/#/activate?token=abc')
}

// 2. Mock SMTP server cục bộ
const received = []
const server = net.createServer((socket) => {
  socket.on('error', () => {})
  let step = 'greeting'
  let dataBuf = ''
  socket.write('220 localhost ESMTP Mock\r\n')
  socket.on('data', (chunk) => {
    const text = chunk.toString('utf8')
    if (step === 'data') {
      dataBuf += text
      if (dataBuf.includes('\r\n.\r\n')) {
        received.push(dataBuf)
        step = 'done'
        socket.write('250 2.0.0 OK\r\n')
      }
      return
    }
    for (const line of text.split(/\r?\n/).filter(Boolean)) {
      if (line.startsWith('EHLO')) socket.write('250-localhost\r\n250 AUTH LOGIN\r\n')
      else if (line === 'AUTH LOGIN') { step = 'user'; socket.write('334 VXNlcm5hbWU6\r\n') }
      else if (step === 'user') { step = 'pass'; socket.write('334 UGFzc3dvcmQ6\r\n') }
      else if (step === 'pass') { step = 'mail'; socket.write('235 2.7.0 Authentication successful\r\n') }
      else if (line.startsWith('MAIL FROM:')) socket.write('250 2.1.0 OK\r\n')
      else if (line.startsWith('RCPT TO:')) socket.write('250 2.1.5 OK\r\n')
      else if (line === 'DATA') { step = 'data'; socket.write('354 End data with <CR><LF>.<CR><LF>\r\n') }
      else if (line === 'QUIT') socket.end('221 Bye\r\n')
    }
  })
})

await new Promise((r) => server.listen(0, '127.0.0.1', r))
const { port } = server.address()
const tmpDir = join(tmpdir(), 'hrm17-mail-mock-' + Date.now())
mkdirSync(tmpDir, { recursive: true })
const mailCopy = join(tmpDir, 'mail.php')
const cfgPath = join(tmpDir, 'mail.config.local.php')

try {
  // Copy mail.php vào tmpDir để dùng mail.config.local.php giả lập riêng
  const src = (await import('node:fs')).readFileSync(mailPhp, 'utf8')
  writeFileSync(mailCopy, src)

  // 2a. Từ chối sai encryption ('starttls', 'none' khi chưa bật allow_insecure_local, '')
  for (const enc of ['starttls', 'none', '']) {
    writeFileSync(cfgPath, `<?php return ['host'=>'127.0.0.1','port'=>${port},'encryption'=>${JSON.stringify(enc)},'username'=>'u@x.co','password'=>'secret','from_email'=>'u@x.co'];`)
    const out = await runPhpAsync(`require ${JSON.stringify(mailCopy)}; echo json_encode(hrm_send_mail('to@x.co','Test','Sub','<p>Hi</p>'));`)
    assert.equal(out.ok, false)
    assert.equal(out.error, 'Cấu hình SMTP không hợp lệ.')
  }
  assert.equal(received.length, 0, 'Không được mở kết nối khi encryption sai')

  // 2b. Gửi thành công qua mock SMTP (allow_insecure_local => true) và chống chèn CRLF
  writeFileSync(cfgPath, `<?php return ['host'=>'127.0.0.1','port'=>${port},'encryption'=>'none','allow_insecure_local'=>true,'username'=>'u@x.co','password'=>'secret','from_email'=>'u@x.co'];`)
  const okOut = await runPhpAsync(`require ${JSON.stringify(mailCopy)}; echo json_encode(hrm_send_mail('to@x.co',"A\\r\\nBcc: evil@x.co","Xin chào\\r\\nBcc: evil@x.co",'<p>Nội dung</p>'));`)
  assert.equal(okOut.ok, true, okOut.error)
  assert.equal(received.length, 1)
  assert.ok(!received[0].includes('\r\nBcc:'), 'Không được chèn header Bcc')

  console.log('PASS: 4 nhóm kiểm tra offline mail.php (encryption, mock SMTP, CRLF, hrm_frontend_url) đạt.')
} finally {
  server.close()
  rmSync(tmpDir, { recursive: true, force: true })
}
