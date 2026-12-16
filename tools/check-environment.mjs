// Thu thập bằng chứng môi trường T2; không thay xác nhận import/demo của thành viên.
import { spawnSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const option = (key, fallback) => process.argv.find((arg) => arg.startsWith(`--${key}=`))?.slice(key.length + 3) ?? fallback
const php = option('php', 'php')
const config = option('db-config', resolve(root, 'final-api/app/common/db.php'))
const script = String.raw`
$result=['version'=>PHP_VERSION,'platform'=>PHP_OS_FAMILY,'extensions'=>[],'database'=>null];
foreach (['pdo_mysql','mbstring'] as $name) {$result['extensions'][$name]=extension_loaded($name);}
try {
    if (!is_file($argv[1])) {throw new RuntimeException('config_not_found');}
    require $argv[1];
    $pdo=db();
    $result['database']=['connected'=>true,'version'=>$pdo->getAttribute(PDO::ATTR_SERVER_VERSION)];
} catch (Throwable $e) {
    // Không in DSN, mật khẩu hoặc stack trace của cấu hình riêng.
    $result['database']=['connected'=>false,'error_code'=>(string)$e->getCode()];
}
echo json_encode($result);
`
const runtime = spawnSync(php, ['-r', script, '--', config], { encoding: 'utf8', timeout: 15000 })
let observedPhp = null
try { if (runtime.status === 0) observedPhp = JSON.parse(runtime.stdout) } catch {}
let vue = null
try { vue = JSON.parse(readFileSync(resolve(root, 'final-frontend/node_modules/vue/package.json'), 'utf8')).version } catch {}
const revision = spawnSync('git', ['rev-parse', 'HEAD'], { cwd: root, encoding: 'utf8' })
const dbVersion = observedPhp?.database?.version ?? ''
const maria = /MariaDB/i.test(dbVersion)
const dbNumbers = (maria ? dbVersion.match(/(\d+)\.(\d+)\.(\d+)-MariaDB/i) : dbVersion.match(/(\d+)\.(\d+)\.(\d+)/))?.slice(1).map(Number)
const databasePass = observedPhp?.database?.connected === true && !!dbNumbers && (
  maria ? dbNumbers[0] > 10 || (dbNumbers[0] === 10 && dbNumbers[1] >= 6) : dbNumbers[0] >= 8
)
const checks = {
  php_8_6_x: /^8\.6\./.test(observedPhp?.version ?? ''),
  node_26_lts: /^v26\./.test(process.version) && typeof process.release.lts === 'string',
  vue_3_5_47: vue === '3.5.47',
  pdo_mysql: observedPhp?.extensions?.pdo_mysql === true,
  mbstring: observedPhp?.extensions?.mbstring === true,
  mysql_8_or_mariadb_10_6: databasePass,
}
const report = {
  member: option('member', 'chua-ghi-ten'),
  checked_at: new Date().toISOString(),
  commit: revision.status === 0 ? revision.stdout.trim() : null,
  platform: `${process.platform}/${process.arch}`,
  observed: { node: process.version, node_lts: process.release.lts ?? null, vue, php: observedPhp },
  checks,
  versions_pass: Object.values(checks).every(Boolean),
  import_and_ui_demo: 'Thanh vien can ghi ket qua rieng; script nay khong tu xac nhan demo.',
}
if (!observedPhp) report.php_check_error = runtime.error?.code ?? 'php_not_available_or_invalid_output'
console.log(JSON.stringify(report, null, 2))
process.exitCode = report.versions_pass ? 0 : 1
