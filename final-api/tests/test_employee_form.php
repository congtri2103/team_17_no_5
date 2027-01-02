<?php
// Kiểm thử HTTP cho employee_form.php (Issue #36 thêm nhân viên, Issue #42 sửa/gửi lại email) trên SQL tổng thật.
// Chuẩn bị: DB mới tên bắt đầu hrm17_b_test, đã import schema.sql rồi seed.sql. Chạy từ final-api:
//   php tests/test_employee_form.php --database=hrm17_b_test
// Script tự bật php -S (employee_form_router.php) và một SMTP giả (fake_smtp.php), ghi mail.config.local.php tạm
// (đã .gitignore, khôi phục sau khi chạy), dùng thư mục ảnh tạm, rồi dọn dữ liệu đã tạo.
declare(strict_types=1);
date_default_timezone_set('Asia/Ho_Chi_Minh'); // cùng múi giờ với api_init()
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$options = getopt('', ['database:']);
$dbName = $options['database'] ?? '';
if (!is_string($dbName) || !preg_match('/\Ahrm17_b_test[a-z0-9_]*\z/', $dbName)) {
    fwrite(STDERR, "Dùng DB test đã import SQL tổng: php tests/test_employee_form.php --database=hrm17_b_test\n");
    exit(1);
}
$host = getenv('HRM_TEST_HOST') ?: '127.0.0.1';
$dbPort = (int) (getenv('HRM_TEST_PORT') ?: 3306);
$pdo = new PDO("mysql:host=$host;port=$dbPort;dbname=$dbName;charset=utf8mb4",
    getenv('HRM_TEST_USER') ?: 'root', getenv('HRM_TEST_PASSWORD') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

$checks = 0;
function check(bool $ok, string $message): void
{
    global $checks;
    if (!$ok) { throw new RuntimeException($message); }
    $checks++;
}
foreach (['departments' => 8, 'employees' => 36, 'users' => 2, 'employee_skills' => 58] as $table => $expected) {
    $n = (int) $pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    if ($n !== $expected) {
        fwrite(STDERR, "Bảng $table có $n dòng, kỳ vọng $expected: hãy dùng DB mới import schema.sql + seed.sql.\n");
        exit(1);
    }
}

function free_port(): int
{
    $sock = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr(strrchr(stream_socket_get_name($sock, false), ':'), 1);
    fclose($sock);
    return $port;
}
function rrmdir(string $dir): void
{
    foreach (glob($dir . '/*') ?: [] as $f) { is_dir($f) ? rrmdir($f) : @unlink($f); }
    @rmdir($dir);
}

$tmp = sys_get_temp_dir() . '/hrm_empform_' . bin2hex(random_bytes(4));
mkdir($tmp . '/avatar/employee', 0777, true);
$mailLog = $tmp . '/mail.jsonl';
touch($mailLog);
$smtpPort = free_port();
$mailConfig = __DIR__ . '/../app/common/mail.config.local.php';
$mailBackup = is_file($mailConfig) ? file_get_contents($mailConfig) : null;
function write_mail_config(int $port): void
{
    global $mailConfig;
    file_put_contents($mailConfig, '<?php return ' . var_export([
        'host' => '127.0.0.1', 'port' => $port, 'encryption' => 'none', 'allow_insecure_local' => true,
        'username' => 'sender@t41.test', 'password' => 'pw', 'from_email' => 'sender@t41.test',
        'from_name' => 'HRM Test', 'frontend_url' => 'http://127.0.0.1:5173',
    ], true) . ';');
}
write_mail_config($smtpPort);

$port = free_port();
$base = "http://127.0.0.1:$port";
$env = array_merge(getenv(), ['HRM_TEST_DB' => $dbName, 'HRM_TEST_UPLOAD_ROOT' => $tmp]);
$log = sys_get_temp_dir() . '/hrm_empform_srv.log';
$smtp = proc_open([PHP_BINARY, __DIR__ . '/fake_smtp.php', (string) $smtpPort, $mailLog], [0 => ['file', 'php://stdin', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $p1, __DIR__);
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/employee_form_router.php'],
    [0 => ['file', 'php://stdin', 'r'], 1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']], $p2, __DIR__, $env);
register_shutdown_function(static function () use ($server, $smtp): void {
    foreach ([$server, $smtp] as $proc) { if (is_resource($proc)) { proc_terminate($proc); } }
});
for ($i = 0; $i < 50; $i++) {
    if (@fsockopen('127.0.0.1', $port) && @fsockopen('127.0.0.1', $smtpPort)) { break; }
    usleep(100000);
}

final class Client
{
    public string $cookie = '';
    public ?string $csrf = null;
    public function __construct(private string $base) {}

    public function call(string $method, string $path, mixed $body = null, array $headers = [], bool $sendCsrf = true): array
    {
        $ch = curl_init($this->base . $path);
        $h = ['Accept: application/json'];
        if (!preg_grep('/^Origin:/i', $headers)) { $h[] = 'Origin: http://127.0.0.1:5173'; }
        $multipart = is_array($body);
        if ($body !== null && !$multipart && !preg_grep('/^Content-Type:/i', $headers)) { $h[] = 'Content-Type: application/json'; }
        if ($this->csrf !== null && $sendCsrf && $method !== 'GET') { $h[] = 'X-CSRF-Token: ' . $this->csrf; }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => array_merge($h, $headers),
            CURLOPT_POSTFIELDS => $body,
        ]);
        if ($this->cookie !== '') { curl_setopt($ch, CURLOPT_COOKIE, $this->cookie); }
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $size = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        if (preg_match('/^Set-Cookie:\s*(PHPSESSID=[^;]+)/mi', substr($raw, 0, $size), $m)) { $this->cookie = $m[1]; }
        $json = json_decode(substr($raw, $size), true);
        return [$status, is_array($json) ? $json : null];
    }
    /** Gửi biểu mẫu multipart (như FormData của Vue); $file là đường dẫn ảnh hoặc null. */
    public function form(array $fields, ?string $file = null, ?string $mime = null): array
    {
        $fields = array_map(static fn($v) => is_bool($v) ? (int) $v : $v, $fields);
        if ($file !== null) { $fields['avatar'] = new CURLFile($file, $mime ?? 'image/png', basename($file)); }
        return $this->call('POST', '/app/controller/employee_form.php', $fields);
    }
    public function login(string $role, int $id, ?int $companyId): void
    {
        [$status, $json] = $this->call('GET', "/__login?role=$role&id=$id&company_id=" . (int) $companyId);
        check($status === 200, 'Đăng nhập giả của test thất bại');
        $this->csrf = $json['data']['csrf_token'];
    }
}
function actor(string $base, string $role, int $id, ?int $companyId): Client { $c = new Client($base); $c->login($role, $id, $companyId); return $c; }
function expectStatus(array $res, int $status, string $what): void
{
    check($res[0] === $status, "$what: kỳ vọng HTTP $status, thực tế {$res[0]} " . json_encode($res[1], JSON_UNESCAPED_UNICODE));
}
function expectError(array $res, string $field, string $message, string $what): void
{
    expectStatus($res, 422, $what);
    check(($res[1]['errors'][$field] ?? null) === $message, "$what: lỗi '$field' = " . json_encode($res[1]['errors'] ?? null, JSON_UNESCAPED_UNICODE));
}
function mails(string $file): array
{
    return array_map(static fn(string $l): array => json_decode($l, true), array_filter(explode("\n", (string) file_get_contents($file))));
}
function mail_body(array $mail): string
{
    $parts = explode("\r\n\r\n", $mail['data'], 2);
    return (string) base64_decode(str_replace("\r\n", '', $parts[1] ?? ''));
}
function mail_header(array $mail, string $name): string
{
    return preg_match('/^' . $name . ': (.*)$/mi', $mail['data'], $m) ? trim($m[1]) : '';
}
function make_png(string $path, int $variant = 1): void
{
    // PNG 1x1 hợp lệ (kích thước thật khác nhau theo $variant để hai tệp có nội dung khác nhau).
    file_put_contents($path, base64_decode($variant === 1
        ? 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='
        : 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAYAAABytg0kAAAAFklEQVR42mP8z8Dwn4EIwDiqEF8oAFxRBAcT0gh+AAAAAElFTkSuQmCC'));
}

$F = '/app/controller/employee_form.php';
/** Dữ liệu hợp lệ cho một nhân viên mới, ghi đè theo $o. */
$valid = static fn(array $o = []): array => array_merge([
    'operation' => 'create', 'action' => 'save', 'code' => '', 'name' => 'Nguyễn Văn Thử', 'email' => 'thu@t41.test',
    'phone' => '0912345678', 'birthday' => '1995-05-20', 'gender' => '1', 'department_id' => '11', 'job_title' => '1',
    'level' => '3', 'skills' => 'PHP,SQL', 'contract_type' => '2', 'join_date' => '2026-01-02', 'leave_days_per_year' => '12',
], $o);
$count = static fn(string $sql): int => (int) $GLOBALS['pdo']->query($sql)->fetchColumn();
$row = static fn(string $sql): array|false => $GLOBALS['pdo']->query($sql)->fetch();
$seedSql = 'SELECT MD5(GROUP_CONCAT(CONCAT_WS("|", id, company_id, code, name, email, IFNULL(password,""), IFNULL(password_token,""), IFNULL(avatar,""), status, department_id, leave_days_per_year) ORDER BY id)) FROM employees WHERE id BETWEEN 101 AND 118 OR id BETWEEN 201 AND 218';
$seedSnapshot = $pdo->query($seedSql)->fetchColumn();
$avatarDir = $tmp . '/avatar/employee';
$png = $tmp . '/ok.png';
make_png($png);

try {
    $hr1 = actor($base, 'hr', 1, 1);
    $hr2 = actor($base, 'hr', 2, 2);

    // 1. Danh mục cho form
    $r = $hr1->call('GET', "$F?resource=options");
    expectStatus($r, 200, 'Danh mục form');
    $o = $r[1]['data'];
    check($o['company']['code'] === 'techviet' && (float) $o['default_leave_days'] === 12.0, 'Mã công ty và phép mặc định theo cấu hình công ty');
    check(array_column($o['departments'], 'id') === array_map('intval', $pdo->query('SELECT id FROM departments WHERE company_id = 1 ORDER BY name, id')->fetchAll(PDO::FETCH_COLUMN)), 'Phòng ban chỉ của công ty mình');
    check(count($o['skills']) === 11 && count($o['job_titles']) === 9 && count($o['levels']) === 7 && count($o['contract_types']) === 4
        && count($o['genders']) === 3 && array_column($o['statuses'], 'id') === [1, 2], 'Danh mục kỹ năng/chức danh/cấp bậc/hợp đồng/giới tính/trạng thái');
    $r2 = $hr2->call('GET', "$F?resource=options")[1]['data'];
    check((float) $r2['default_leave_days'] === 14.0 && $r2['company']['code'] === 'novasoft' && !array_intersect(array_column($r2['departments'], 'id'), array_column($o['departments'], 'id')), 'HR2 thấy cấu hình và phòng ban công ty 2');
    expectStatus($hr1->call('GET', "$F?resource=x"), 422, 'resource lạ');

    // 2. Đọc một nhân viên để sửa
    $r = $hr1->call('GET', "$F?id=102");
    expectStatus($r, 200, 'Đọc NV0002');
    $d = $r[1]['data'];
    $dbRow = $row('SELECT * FROM employees WHERE id = 102');
    check($d['code'] === $dbRow['code'] && $d['name'] === $dbRow['name'] && $d['email'] === $dbRow['email'] && $d['department_id'] === (int) $dbRow['department_id']
        && $d['status'] === (int) $dbRow['status'] && (float) $d['leave_days_per_year'] === (float) $dbRow['leave_days_per_year'], 'Dữ liệu đọc khớp DB');
    check($d['skills'] === $pdo->query('SELECT es.skill_code FROM employee_skills es JOIN skills s ON s.code = es.skill_code WHERE es.employee_id = 102 ORDER BY s.sort_order, s.code')->fetchAll(PDO::FETCH_COLUMN), 'Kỹ năng đúng thứ tự');
    foreach (['password', 'password_token', 'token_expired', 'company_id', 'last_login'] as $secret) {
        check(!array_key_exists($secret, $d), "Không trả '$secret'");
    }
    check($d['has_password'] === true && array_key_exists('avatar_url', $d), 'Có has_password và avatar_url');
    foreach (['201', '218', '999999', '0', '-1', 'abc', '1.5', '', '102 OR 1=1'] as $bad) {
        expectStatus($hr1->call('GET', "$F?id=" . rawurlencode($bad)), 404, "Đọc ID '$bad'");
    }
    expectStatus($hr1->call('GET', "$F?id=102&company_id=2"), 422, 'id kèm company_id');
    expectStatus($hr1->call('GET', $F), 404, 'GET không id');

    // 3. Thêm: bước xác nhận không ghi gì và không gửi mail
    $empBefore = $count('SELECT COUNT(*) FROM employees');
    $r = $hr1->form($valid(['action' => 'confirm']));
    expectStatus($r, 200, 'Xác nhận hợp lệ');
    check($r[1]['data']['values']['name'] === 'Nguyễn Văn Thử' && $r[1]['data']['values']['skills'] === ['PHP', 'SQL'] && $r[1]['data']['avatar_selected'] === false, 'Trả giá trị đã chuẩn hóa');
    check($count('SELECT COUNT(*) FROM employees') === $empBefore && mails($mailLog) === [], 'Xác nhận không ghi DB, không gửi mail');

    // 4. Validate từng ô (thêm mới)
    $err = static fn(array $o, string $field, string $msg, string $what) => expectError($GLOBALS['hr1']->form($GLOBALS['valid']($o)), $field, $msg, $what);
    $err(['name' => ''], 'name', 'Hãy nhập họ và tên.', 'Thiếu tên');
    $err(['name' => '   '], 'name', 'Hãy nhập họ và tên.', 'Tên toàn khoảng trắng');
    $err(['name' => str_repeat('Ư', 101)], 'name', 'Không nhập quá 100 ký tự.', 'Tên 101 ký tự');
    $err(['email' => ''], 'email', 'Hãy nhập email.', 'Thiếu email');
    foreach (['abc', 'a@b', 'a b@c.de', '@x.com', 'a@@x.com', str_repeat('a', 95) . '@x.com'] as $bad) {
        $err(['email' => $bad], 'email', 'Email không đúng định dạng.', "Email sai '$bad'");
    }
    $err(['email' => 'minh.pham@example.com'], 'email', 'Email đã được dùng cho nhân viên khác.', 'Email trùng trong công ty');
    $err(['email' => 'MINH.PHAM@EXAMPLE.COM'], 'email', 'Email đã được dùng cho nhân viên khác.', 'Email trùng khác hoa/thường');
    $err(['code' => 'NV0001'], 'code', 'Mã nhân viên đã tồn tại.', 'Mã trùng');
    $err(['code' => 'ABCDEFGHIJK'], 'code', 'Không nhập quá 10 ký tự.', 'Mã 11 ký tự');
    foreach (['nv1', 'A-1', 'A B', 'Ê1'] as $bad) { $err(['code' => $bad], 'code', 'Mã chỉ gồm chữ in hoa và số.', "Mã sai '$bad'"); }
    foreach (['12345', '812345678', '09123456789012', '091234567a', '+84912345678', '09 1234567'] as $bad) {
        $err(['phone' => $bad], 'phone', 'Số điện thoại không hợp lệ.', "SĐT sai '$bad'");
    }
    foreach (['0912345678', '09123456789', ''] as $ok) { check($hr1->form($valid(['action' => 'confirm', 'phone' => $ok]))[0] === 200, "SĐT hợp lệ '$ok'"); }
    $today = new DateTimeImmutable('today');
    foreach ([$today->modify('-15 years')->format('Y-m-d'), $today->modify('-71 years')->format('Y-m-d'), $today->modify('+1 day')->format('Y-m-d'), '2000-02-30', 'abc', '1995/05/20'] as $bad) {
        $err(['birthday' => $bad], 'birthday', 'Ngày sinh không hợp lệ (tuổi từ 16 đến 70).', "Ngày sinh sai '$bad'");
    }
    foreach ([$today->modify('-16 years')->format('Y-m-d'), $today->modify('-70 years')->format('Y-m-d'), ''] as $ok) { check($hr1->form($valid(['action' => 'confirm', 'birthday' => $ok]))[0] === 200, "Ngày sinh hợp lệ '$ok'"); }
    foreach (['', '0', '4', 'x'] as $bad) { $err(['gender' => $bad], 'gender', 'Hãy chọn giới tính.', "Giới tính '$bad'"); }
    $err(['department_id' => ''], 'department_id', 'Hãy chọn phòng ban.', 'Thiếu phòng ban');
    foreach (['21', '24', '999999', 'abc', '0', '-1'] as $bad) { $err(['department_id' => $bad], 'department_id', 'Phòng ban không hợp lệ.', "Phòng ban '$bad'"); }
    foreach (['', '0', '10', 'x'] as $bad) { $err(['job_title' => $bad], 'job_title', 'Hãy chọn chức danh.', "Chức danh '$bad'"); }
    foreach (['', '0', '8', 'x'] as $bad) { $err(['level' => $bad], 'level', 'Hãy chọn cấp bậc.', "Cấp bậc '$bad'"); }
    foreach (['', '0', '5', 'x'] as $bad) { $err(['contract_type' => $bad], 'contract_type', 'Hãy chọn loại hợp đồng.', "Hợp đồng '$bad'"); }
    foreach (['NOPE', 'PHP,NOPE', 'php', "PHP'", 'A B'] as $bad) { $err(['skills' => $bad], 'skills', 'Kỹ năng không hợp lệ.', "Kỹ năng '$bad'"); }
    $err(['join_date' => ''], 'join_date', 'Hãy nhập ngày vào làm.', 'Thiếu ngày vào làm');
    foreach ([$today->modify('+61 days')->format('Y-m-d'), '2026-13-01', 'abc', '1969-12-31'] as $bad) { $err(['join_date' => $bad], 'join_date', 'Ngày vào làm không hợp lệ.', "Ngày vào làm '$bad'"); }
    foreach ([$today->modify('+60 days')->format('Y-m-d'), $today->format('Y-m-d')] as $ok) { check($hr1->form($valid(['action' => 'confirm', 'join_date' => $ok]))[0] === 200, "Ngày vào làm hợp lệ '$ok'"); }
    $err(['leave_days_per_year' => ''], 'leave_days_per_year', 'Hãy nhập số ngày phép.', 'Thiếu phép');
    foreach (['-1', '30.5', '31', '12.3', 'abc', '1e1', '12.25'] as $bad) { $err(['leave_days_per_year' => $bad], 'leave_days_per_year', 'Số ngày phép từ 0 đến 30, bước 0,5.', "Phép '$bad'"); }
    foreach (['0', '30', '0.5', '12,5', '14.0'] as $ok) { check($hr1->form($valid(['action' => 'confirm', 'leave_days_per_year' => $ok]))[0] === 200, "Phép hợp lệ '$ok'"); }
    $r = $hr1->form(['operation' => 'create', 'action' => 'confirm']);
    check($r[0] === 422 && count($r[1]['errors']) >= 8, 'Form rỗng: nhiều lỗi cùng lúc');
    check($count('SELECT COUNT(*) FROM employees') === $empBefore, 'Lỗi validate không ghi gì');
    foreach ([['operation' => 'x'], ['operation' => 'create', 'action' => 'x']] as $bad) {
        expectStatus($hr1->form($bad + $valid()), 422, 'operation/action sai ' . json_encode($bad));
    }
    // Bước thêm mới không nhận trạng thái/ngày nghỉ/mật khẩu từ client
    $r = $hr1->form($valid(['email' => 'inject@t41.test', 'status' => '2', 'resign_date' => '2026-02-02', 'password' => 'Hack12345', 'password_token' => str_repeat('a', 64), 'company_id' => '2', 'id' => '102']));
    expectStatus($r, 201, 'Thêm với trường lạ');
    $inj = $row("SELECT * FROM employees WHERE email = 'inject@t41.test'");
    check((int) $inj['status'] === 1 && $inj['resign_date'] === null && (int) $inj['company_id'] === 1 && $inj['password'] === null && $inj['password_token'] !== str_repeat('a', 64) && (int) $inj['id'] !== 102, 'Trường lạ bị bỏ qua (status, company_id, mật khẩu, token, id)');

    // 5. Thêm thật: mã tự sinh, mật khẩu NULL, token 72 giờ, email mời
    $before = time();
    $mailsAtStart = count(mails($mailLog));
    $r = $hr1->form($valid(['name' => 'Trần Thị <b>Mời</b>', 'email' => 'moi@t41.test']));
    expectStatus($r, 201, 'Thêm nhân viên');
    $newId = $r[1]['data']['id'];
    $maxNv = (int) $pdo->query("SELECT MAX(CAST(SUBSTRING(code, 3) AS UNSIGNED)) FROM employees WHERE company_id = 1 AND code REGEXP '^NV[0-9]+$' AND id <> $newId")->fetchColumn();
    check($r[1]['data']['code'] === sprintf('NV%04d', $maxNv + 1) && $r[1]['data']['mail_sent'] === true, 'Mã tự sinh = lớn nhất + 1 và đã gửi mail: ' . $r[1]['data']['code']);
    check(str_contains($r[1]['message'], 'Bạn đã đăng ký thành công nhân viên.'), 'Thông báo thành công');
    $e = $row("SELECT * FROM employees WHERE id = $newId");
    check((int) $e['company_id'] === 1 && $e['password'] === null && (int) $e['status'] === 1 && $e['resign_date'] === null && $e['avatar'] === '', 'company_id từ phiên, password NULL, Đang làm, không ảnh');
    check(preg_match('/\A[0-9a-f]{64}\z/', (string) $e['password_token']) === 1, 'Token 64 hex');
    $exp = strtotime((string) $e['token_expired']);
    check($exp >= $before + 72 * 3600 - 5 && $exp <= time() + 72 * 3600 + 5, 'Token hết hạn sau 72 giờ');
    check((float) $e['leave_days_per_year'] === 12.0 && $e['phone'] === '0912345678' && $e['birthday'] === '1995-05-20' && (int) $e['job_title'] === 1 && (int) $e['level'] === 3 && (int) $e['contract_type'] === 2 && (int) $e['gender'] === 1 && $e['join_date'] === '2026-01-02', 'Các trường lưu đúng');
    check($pdo->query("SELECT GROUP_CONCAT(skill_code ORDER BY skill_code) FROM employee_skills WHERE employee_id = $newId")->fetchColumn() === 'PHP,SQL', 'Kỹ năng đã lưu');
    $m = mails($mailLog);
    $mail0 = end($m);
    check($mail0['to'] === ['<moi@t41.test>'] && count($m) === $mailsAtStart + 1, 'Đúng một mail mới, gửi tới email nhân viên');
    $body = mail_body($mail0);
    check(base64_decode(substr(mail_header($mail0, 'Subject'), 10, -2)) === '[Quản lý nhân sự (HRM)] Mời bạn đặt mật khẩu tài khoản nhân viên', 'Tiêu đề đúng đặc tả');
    check(str_contains($body, 'techviet') && str_contains($body, 'Công ty TNHH Công nghệ TechViet') && str_contains($body, 'moi@t41.test') && str_contains($body, 'Trần Thị &lt;b&gt;Mời&lt;/b&gt;') && !str_contains($body, '<b>Mời'), 'Mail có tên, mã công ty, email đăng nhập; tên bị escape HTML');
    check(str_contains($body, 'http://127.0.0.1:5173/#/set-password?token=' . $e['password_token']) && str_contains($body, '72 giờ'), 'Mail có link No13 với token và hiệu lực 72 giờ');
    check(!preg_match('/mật khẩu(:| là| mới)\s*\S*\d/iu', $body) && !str_contains($body, '$2y$'), 'Mail không chứa mật khẩu');
    $second = $hr1->form($valid(['email' => 'hai@t41.test']));
    check($second[1]['data']['code'] === sprintf('NV%04d', $maxNv + 2), 'Mã tự sinh tiếp theo');
    // Mã nhập tay, mã không theo mẫu NV, và công ty khác độc lập
    $r = $hr1->form($valid(['code' => 'ZZ9', 'email' => 'tay@t41.test']));
    check($r[0] === 201 && $r[1]['data']['code'] === 'ZZ9', 'Mã nhập tay được giữ nguyên');
    $r = $hr1->form($valid(['email' => 'ba@t41.test']));
    check($r[1]['data']['code'] === sprintf('NV%04d', $maxNv + 3), 'Mã nhập tay ngoài mẫu NV không làm lệch mã tự sinh');
    $r = $hr2->form($valid(['department_id' => '21', 'email' => 'moi@t41.test']));
    check($r[0] === 201 && $r[1]['data']['code'] === sprintf('NV%04d', (int) $pdo->query("SELECT MAX(CAST(SUBSTRING(code, 3) AS UNSIGNED)) FROM employees WHERE company_id = 2 AND id <> {$r[1]['data']['id']}")->fetchColumn() + 1), 'Công ty 2: email trùng công ty 1 được phép, mã tự sinh riêng');
    expectError($hr1->form($valid(['department_id' => '21', 'email' => 'x@t41.test'])), 'department_id', 'Phòng ban không hợp lệ.', 'HR1 chọn phòng ban công ty 2');
    expectError($hr2->form($valid(['department_id' => '11', 'email' => 'y@t41.test'])), 'department_id', 'Phòng ban không hợp lệ.', 'HR2 chọn phòng ban công ty 1');
    check(count(mails($mailLog)) === $mailsAtStart + 5, 'Số mail mới khớp số lần thêm thành công (5)');

    // 6. Ảnh đại diện
    $r = $hr1->form($valid(['email' => 'anh@t41.test']), $png);
    expectStatus($r, 201, 'Thêm có ảnh');
    $avatar = (string) $pdo->query("SELECT avatar FROM employees WHERE id = {$r[1]['data']['id']}")->fetchColumn();
    check(preg_match('/\A[0-9a-f]+_[0-9a-f]{8}\.png\z/', $avatar) === 1 && is_file("$avatarDir/$avatar"), 'Ảnh lưu đúng thư mục nhân viên, DB chỉ lưu tên tệp');
    $filesBefore = count(glob("$avatarDir/*"));
    $bad = $tmp . '/fake.png'; file_put_contents($bad, '<?php echo 1;');
    expectError($hr1->form($valid(['email' => 'anh2@t41.test']), $bad), 'avatar', 'Ảnh phải là jpg, jpeg, png và không quá 2MB.', 'Ảnh giả');
    expectError($hr1->form($valid(['email' => 'anh2@t41.test', 'action' => 'confirm']), $bad), 'avatar', 'Ảnh phải là jpg, jpeg, png và không quá 2MB.', 'Ảnh giả ở bước xác nhận');
    $gif = $tmp . '/a.gif'; file_put_contents($gif, base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));
    expectError($hr1->form($valid(['email' => 'anh2@t41.test']), $gif, 'image/gif'), 'avatar', 'Ảnh phải là jpg, jpeg, png và không quá 2MB.', 'GIF không được phép với nhân viên');
    $big = $tmp . '/big.png'; file_put_contents($big, file_get_contents($png) . str_repeat("\0", 2097153));
    expectError($hr1->form($valid(['email' => 'anh2@t41.test']), $big), 'avatar', 'Ảnh phải là jpg, jpeg, png và không quá 2MB.', 'Ảnh quá 2MB');
    check($count("SELECT COUNT(*) FROM employees WHERE email = 'anh2@t41.test'") === 0 && count(glob("$avatarDir/*")) === $filesBefore, 'Ảnh lỗi: không tạo nhân viên, không để tệp mồ côi');
    // DB lỗi sau khi đã lưu tệp (mã trùng do hai request đồng thời) -> dọn tệp mới
    $pdo->exec("CREATE TRIGGER trg_t41_dup BEFORE INSERT ON employees FOR EACH ROW BEGIN IF NEW.email = 'trigger@t41.test' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'boom'; END IF; END");
    $r = $hr1->form($valid(['email' => 'trigger@t41.test']), $png);
    $pdo->exec('DROP TRIGGER IF EXISTS trg_t41_dup');
    check($r[0] === 500 && $count("SELECT COUNT(*) FROM employees WHERE email = 'trigger@t41.test'") === 0 && count(glob("$avatarDir/*")) === $filesBefore, 'DB lỗi khi thêm: không mất dữ liệu nhất quán, tệp ảnh mới được dọn');

    // 7. Gửi mail lỗi: vẫn giữ nhân viên
    write_mail_config(free_port());
    $r = $hr1->form($valid(['email' => 'loimail@t41.test']));
    expectStatus($r, 201, 'Mail lỗi vẫn tạo nhân viên');
    check($r[1]['data']['mail_sent'] === false && $r[1]['message'] === 'Đã tạo nhân viên nhưng chưa gửi được email mời. Hãy bấm Gửi lại email ở màn hình Sửa.', 'Thông báo mail lỗi đúng đặc tả');
    $nm = $row("SELECT * FROM employees WHERE email = 'loimail@t41.test'");
    check($nm !== false && $nm['password'] === null && $nm['password_token'] !== null, 'Nhân viên vẫn được giữ, có token để gửi lại');
    $dup = $hr1->form($valid(['email' => 'loimail@t41.test']));
    expectError($dup, 'email', 'Email đã được dùng cho nhân viên khác.', 'Gửi lại form sau lỗi mail không tạo trùng');
    write_mail_config($smtpPort);

    // 8. Tranh chấp mã tự sinh giữa nhiều tiến trình
    $workers = [];
    for ($i = 1; $i <= 6; $i++) {
        $workers[$i] = proc_open([PHP_BINARY, __DIR__ . '/employee_form_worker.php', $dbName, (string) $i], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $wp[$i], __DIR__);
    }
    $codes = [];
    foreach ($workers as $i => $proc) {
        $res = json_decode((string) stream_get_contents($wp[$i][1]), true);
        proc_close($proc);
        check(($res['ok'] ?? false) === true, "Tiến trình $i tạo được nhân viên: " . json_encode($res));
        $codes[] = $res['code'];
    }
    check(count(array_unique($codes)) === 6, 'Sáu tiến trình đồng thời nhận sáu mã khác nhau: ' . implode(',', $codes));
    check($count("SELECT COUNT(*) FROM (SELECT code FROM employees WHERE company_id = 1 GROUP BY code HAVING COUNT(*) > 1) d") === 0, 'Không có mã trùng trong công ty');

    // 9. Sửa nhân viên
    $mk = $hr1->form($valid(['email' => 'sua@t41.test', 'name' => 'Người Để Sửa']), $png);
    $id = $mk[1]['data']['id'];
    $cur = $hr1->call('GET', "$F?id=$id")[1]['data'];
    $upd = static fn(array $o = []): array => array_merge([
        'operation' => 'update', 'action' => 'save', 'id' => (string) $GLOBALS['id'], 'code' => $GLOBALS['cur']['code'], 'name' => 'Người Đã Sửa',
        'email' => 'sua@t41.test', 'phone' => '0987654321', 'birthday' => '1990-01-01', 'gender' => '2', 'department_id' => '12',
        'job_title' => '2', 'level' => '4', 'skills' => 'JS', 'contract_type' => '1', 'join_date' => '2026-01-02',
        'leave_days_per_year' => '10.5', 'status' => '1', 'resign_date' => '',
    ], $o);
    $errU = static fn(array $o, string $field, string $msg, string $what) => expectError($GLOBALS['hr1']->form($GLOBALS['upd']($o)), $field, $msg, $what);
    $errU(['code' => ''], 'code', 'Hãy nhập mã nhân viên.', 'Sửa: mã bắt buộc');
    $errU(['code' => 'NV0001'], 'code', 'Mã nhân viên đã tồn tại.', 'Sửa: trùng mã NV khác');
    $errU(['code' => 'nv'], 'code', 'Mã chỉ gồm chữ in hoa và số.', 'Sửa: mã sai định dạng');
    $errU(['email' => 'minh.pham@example.com'], 'email', 'Email đã được dùng cho nhân viên khác.', 'Sửa: trùng email NV khác');
    $errU(['status' => ''], 'status', 'Hãy chọn trạng thái.', 'Sửa: thiếu trạng thái');
    $errU(['status' => '3'], 'status', 'Hãy chọn trạng thái.', 'Sửa: trạng thái sai');
    $errU(['status' => '2', 'resign_date' => ''], 'resign_date', 'Hãy nhập ngày nghỉ việc.', 'Nghỉ việc thiếu ngày');
    $errU(['status' => '2', 'resign_date' => '2026-02-31'], 'resign_date', 'Ngày nghỉ việc không hợp lệ.', 'Ngày nghỉ việc sai');
    $rr = $hr1->form($upd(['status' => '2', 'resign_date' => '2026-01-01']));
    check($rr[0] === 422 && ($rr[1]['errors']['general'] ?? '') === 'Ngày nghỉ việc không hợp lệ.', 'Nghỉ việc trước ngày vào làm: lỗi chung');
    $errU(['gender' => ''], 'gender', 'Hãy chọn giới tính.', 'Sửa: thiếu giới tính');
    $errU(['department_id' => '21'], 'department_id', 'Phòng ban không hợp lệ.', 'Sửa: phòng ban công ty khác');
    check($row("SELECT name FROM employees WHERE id = $id")['name'] === 'Người Để Sửa', 'Sửa lỗi không ghi DB');
    $r = $hr1->form($upd(['action' => 'confirm']));
    check($r[0] === 200 && $r[1]['data']['values']['name'] === 'Người Đã Sửa' && $row("SELECT name FROM employees WHERE id = $id")['name'] === 'Người Để Sửa', 'Xác nhận khi sửa không ghi DB');
    $tokenBefore = $row("SELECT password_token, token_expired FROM employees WHERE id = $id");
    $mailsBefore = count(mails($mailLog));
    $r = $hr1->form($upd());
    expectStatus($r, 200, 'Sửa hợp lệ');
    check($r[1]['message'] === 'Bạn đã cập nhật thành công nhân viên.' && $r[1]['data']['invite_invalidated'] === false, 'Thông báo sửa thành công');
    $e = $row("SELECT * FROM employees WHERE id = $id");
    check($e['name'] === 'Người Đã Sửa' && $e['phone'] === '0987654321' && (int) $e['gender'] === 2 && (int) $e['department_id'] === 12 && (int) $e['job_title'] === 2
        && (int) $e['level'] === 4 && (int) $e['contract_type'] === 1 && (float) $e['leave_days_per_year'] === 10.5 && (int) $e['company_id'] === 1, 'Các trường đã cập nhật');
    check($pdo->query("SELECT GROUP_CONCAT(skill_code) FROM employee_skills WHERE employee_id = $id")->fetchColumn() === 'JS', 'Kỹ năng thay đúng (xóa cũ, thêm mới)');
    check($e['avatar'] === $avatar || preg_match('/\.png\z/', (string) $e['avatar']) === 1, 'Ảnh còn nguyên khi không chọn ảnh mới');
    $keptAvatar = (string) $e['avatar'];
    check(is_file("$avatarDir/$keptAvatar"), 'Tệp ảnh cũ còn khi không chọn ảnh mới');
    check($e['password_token'] === $tokenBefore['password_token'] && $e['password'] === null && count(mails($mailLog)) === $mailsBefore, 'Sửa không đổi token/mật khẩu và không gửi mail');
    // Giữ nguyên mã/email của chính mình
    expectStatus($hr1->form($upd()), 200, 'Sửa giữ nguyên mã và email của chính bản ghi');
    // Ảnh mới thay ảnh cũ
    $png2 = $tmp . '/two.png'; make_png($png2, 2);
    $r = $hr1->form($upd(), $png2);
    expectStatus($r, 200, 'Sửa kèm ảnh mới');
    $newAvatar = (string) $pdo->query("SELECT avatar FROM employees WHERE id = $id")->fetchColumn();
    check($newAvatar !== $keptAvatar && is_file("$avatarDir/$newAvatar") && !is_file("$avatarDir/$keptAvatar"), 'Ảnh mới lưu, ảnh cũ bị xóa sau khi DB đã lưu');
    expectError($hr1->form($upd(), $bad), 'avatar', 'Ảnh phải là jpg, jpeg, png và không quá 2MB.', 'Sửa với ảnh giả');
    check((string) $pdo->query("SELECT avatar FROM employees WHERE id = $id")->fetchColumn() === $newAvatar && is_file("$avatarDir/$newAvatar"), 'Ảnh giả không làm mất ảnh đang dùng');
    // Nghỉ việc
    $r = $hr1->form($upd(['status' => '2', 'resign_date' => '2026-03-01']));
    expectStatus($r, 200, 'Chuyển Đã nghỉ việc');
    $e = $row("SELECT status, resign_date FROM employees WHERE id = $id");
    check((int) $e['status'] === 2 && $e['resign_date'] === '2026-03-01', 'Đã nghỉ việc + ngày nghỉ việc lưu đúng');
    $r = $hr1->form($upd(['status' => '1', 'resign_date' => '2026-03-01']));
    $e = $row("SELECT status, resign_date FROM employees WHERE id = $id");
    check($r[0] === 200 && (int) $e['status'] === 1 && $e['resign_date'] === null, 'Quay lại Đang làm xóa ngày nghỉ việc');
    // Đổi email vô hiệu token cũ
    $tok = $row("SELECT password_token FROM employees WHERE id = $id")['password_token'];
    $r = $hr1->form($upd(['email' => 'suamoi@t41.test']));
    $e = $row("SELECT email, password_token, token_expired FROM employees WHERE id = $id");
    check($r[1]['data']['invite_invalidated'] === true && $e['email'] === 'suamoi@t41.test' && $e['password_token'] === null && $e['token_expired'] === null && $tok !== null, 'Đổi email: link mời gửi tới địa chỉ cũ bị vô hiệu');
    // Tenant khi sửa
    $snapOther = $row('SELECT MD5(GROUP_CONCAT(CONCAT_WS("|", id, name, email, code, department_id) ORDER BY id)) AS h FROM employees WHERE company_id = 2')['h'];
    foreach (['201', '218', '999999', '0', '-5', 'abc', ''] as $badId) {
        $res = $hr1->form($upd(['id' => $badId, 'code' => 'HACK1', 'email' => 'hack@t41.test']));
        check($res[0] === 404, "Sửa ID '$badId' trả " . $res[0]);
    }
    $res = $hr2->form($upd(['id' => (string) $id, 'code' => 'HACK2', 'email' => 'hack2@t41.test', 'department_id' => '21']));
    check($res[0] === 404 && $row("SELECT code FROM employees WHERE id = $id")['code'] === $cur['code'], 'HR2 không sửa được nhân viên công ty 1');
    check($row('SELECT MD5(GROUP_CONCAT(CONCAT_WS("|", id, name, email, code, department_id) ORDER BY id)) AS h FROM employees WHERE company_id = 2')['h'] === $snapOther, 'Nhân viên công ty 2 không đổi');
    $r = $hr1->form($upd(['company_id' => '2']));
    check($r[0] === 200 && (int) $pdo->query("SELECT company_id FROM employees WHERE id = $id")->fetchColumn() === 1, 'company_id trong body khi sửa bị bỏ qua');

    // 10. Gửi lại email mời / đặt lại mật khẩu
    $mk2 = $hr1->form($valid(['email' => 'resend@t41.test']));
    $rid = $mk2[1]['data']['id'];
    $oldTok = $row("SELECT password_token FROM employees WHERE id = $rid")['password_token'];
    $n0 = count(mails($mailLog));
    $r = $hr1->form(['operation' => 'resend', 'id' => (string) $rid]);
    expectStatus($r, 200, 'Gửi lại email mời');
    check($r[1]['message'] === 'Đã gửi email tới resend@t41.test.' && $r[1]['data']['has_password'] === false, 'Thông báo "Đã gửi email tới {email}."');
    $newTok = $row("SELECT password_token, token_expired FROM employees WHERE id = $rid");
    check($newTok['password_token'] !== $oldTok && preg_match('/\A[0-9a-f]{64}\z/', $newTok['password_token']) === 1 && strtotime($newTok['token_expired']) > time() + 72 * 3600 - 10, 'Token mới 72 giờ, token cũ không còn');
    $m = mails($mailLog);
    check(count($m) === $n0 + 1 && str_contains(mail_body(end($m)), $newTok['password_token']) && !str_contains(mail_body(end($m)), $oldTok), 'Mail chứa token mới, không chứa token cũ');
    check($count("SELECT COUNT(*) FROM employees WHERE password_token = '$oldTok'") === 0, 'Token cũ không còn trong DB');
    // Hai lần gửi liên tiếp: token thứ nhất bị thay thế
    $tok1 = $newTok['password_token'];
    $hr1->form(['operation' => 'resend', 'id' => (string) $rid]);
    $tok2 = $row("SELECT password_token FROM employees WHERE id = $rid")['password_token'];
    check($tok2 !== $tok1 && $count("SELECT COUNT(*) FROM employees WHERE password_token = '$tok1'") === 0, 'Hai lần gửi lại: chỉ link mới nhất còn hiệu lực');
    // Đã có mật khẩu: mật khẩu cũ giữ nguyên
    $hash = password_hash('Demo@12345', PASSWORD_DEFAULT);
    $pdo->prepare('UPDATE employees SET password = ? WHERE id = ?')->execute([$hash, $rid]);
    $r = $hr1->form(['operation' => 'resend', 'id' => (string) $rid]);
    check($r[0] === 200 && $r[1]['data']['has_password'] === true && $row("SELECT password FROM employees WHERE id = $rid")['password'] === $hash, 'Gửi đặt lại mật khẩu: mật khẩu cũ giữ nguyên');
    // Mail lỗi: báo rõ, có thể thử lại
    write_mail_config(free_port());
    $r = $hr1->form(['operation' => 'resend', 'id' => (string) $rid]);
    check($r[0] === 502 && str_contains($r[1]['message'], 'resend@t41.test') && str_contains($r[1]['message'], 'thử lại'), 'Mail lỗi: báo rõ để thử lại: ' . ($r[1]['message'] ?? ''));
    write_mail_config($smtpPort);
    expectStatus($hr1->form(['operation' => 'resend', 'id' => (string) $rid]), 200, 'Thử lại thành công');
    // Nhân viên đã nghỉ việc / công ty khác / ID lạ
    expectStatus($hr1->form(['operation' => 'resend', 'id' => '118']), 409, 'Gửi cho NV đã nghỉ việc');
    foreach (['201', '999999', '0', 'abc', ''] as $badId) { expectStatus($hr1->form(['operation' => 'resend', 'id' => $badId]), 404, "Gửi lại ID '$badId'"); }
    $tokOther = $row('SELECT password_token FROM employees WHERE id = 201')['password_token'];
    expectStatus($hr1->form(['operation' => 'resend', 'id' => '201']), 404, 'Gửi lại cho NV công ty khác');
    check($row('SELECT password_token FROM employees WHERE id = 201')['password_token'] === $tokOther, 'Token công ty khác không đổi');

    // 10b. Đổi email xen kẽ với gửi lại / sửa (kiểm tra ở tầng model, vì php -S đơn luồng không tạo được đua thật)
    require_once __DIR__ . '/../app/model/employee_form.php';
    $model = new EmployeeFormModel($pdo);
    $race = $model->find(1, $rid);
    $oldEmail = $race['email'];
    $future = date('Y-m-d H:i:s', time() + 3600);
    // (a) Gửi lại đọc email cũ, trước khi ghi token thì email bị đổi: không được ghi token cho địa chỉ đã bỏ.
    $model->update(1, $rid, array_merge($race, ['email' => 'doimail@t41.test']), null);
    $tokBefore = $row("SELECT password_token FROM employees WHERE id = $rid")['password_token'];
    check($model->rotateToken(1, $rid, $oldEmail, str_repeat('a', 64), $future) === false, 'Gửi lại với email cũ sau khi email đổi: rotateToken trả false');
    check($row("SELECT password_token FROM employees WHERE id = $rid")['password_token'] === $tokBefore && $count("SELECT COUNT(*) FROM employees WHERE password_token = '" . str_repeat('a', 64) . "'") === 0, 'Không ghi token cho email đã bị đổi');
    check($model->rotateToken(1, $rid, 'doimail@t41.test', str_repeat('b', 64), $future) === true, 'Gửi lại tới email hiện tại vẫn ghi token');
    // (b) Sửa đọc sẵn email cũ nhưng trong lúc đó email đã đổi kèm token mới: token phải bị xóa, cờ phản ánh đúng.
    $stale = $model->find(1, $rid); // email doimail@t41.test
    $pdo->prepare('UPDATE employees SET email = ?, password_token = ? WHERE id = ?')->execute(['xenke@t41.test', str_repeat('c', 64), $rid]);
    $saved = $model->update(1, $rid, $stale, null); // dữ liệu cũ còn email doimail@: khác email đang bị khóa
    $e = $row("SELECT email, password_token, token_expired FROM employees WHERE id = $rid");
    check($saved['invite_invalidated'] === true && $e['email'] === 'doimail@t41.test' && $e['password_token'] === null && $e['token_expired'] === null, 'Email đổi xen giữa: token bị xóa và invite_invalidated = true');
    $model->rotateToken(1, $rid, 'doimail@t41.test', str_repeat('d', 64), $future);
    $saved = $model->update(1, $rid, $model->find(1, $rid), null);
    check($saved['invite_invalidated'] === false && $row("SELECT password_token FROM employees WHERE id = $rid")['password_token'] === str_repeat('d', 64), 'Email không đổi: giữ token, invite_invalidated = false');
    // Link cũ đã bị xóa/thay nên không còn dòng nào khớp: set_password.php không đặt được mật khẩu bằng chúng.
    check($count("SELECT COUNT(*) FROM employees WHERE password_token IN ('" . str_repeat('b', 64) . "','" . str_repeat('c', 64) . "')") === 0, 'Link cũ không còn khớp nhân viên nào');
    $pdo->prepare('UPDATE employees SET email = ?, password_token = NULL, token_expired = NULL WHERE id = ?')->execute([$oldEmail, $rid]);

    // 11. Quyền, CSRF, phương thức, định dạng
    $anon = new Client($base);
    foreach ([['GET', "$F?resource=options"], ['GET', "$F?id=102"]] as [$mth, $path]) { expectStatus($anon->call($mth, $path), 401, "Chưa đăng nhập $path"); }
    expectStatus($anon->form($valid(['email' => 'anon@t41.test'])), 401, 'Chưa đăng nhập: thêm');
    // Phiên sai quyền bị hủy sau lần 403 đầu tiên, nên mỗi lần gọi dùng một phiên mới.
    foreach ([['admin', 1, null], ['employee', 101, 1], ['hr', 1, 2]] as $i => $who) {
        expectStatus(actor($base, ...$who)->call('GET', "$F?resource=options"), 403, "Vai trò sai #$i đọc");
        expectStatus(actor($base, ...$who)->form($valid(['email' => 'forbid@t41.test'])), 403, "Vai trò sai #$i thêm");
        expectStatus(actor($base, ...$who)->form(['operation' => 'resend', 'id' => '102']), 403, "Vai trò sai #$i gửi lại");
    }
    $noCsrf = actor($base, 'hr', 1, 1);
    expectStatus($noCsrf->call('POST', $F, $valid(['email' => 'nocsrf@t41.test']), [], false), 403, 'Thiếu CSRF');
    $badCsrf = actor($base, 'hr', 1, 1); $badCsrf->csrf = 'sai';
    expectStatus($badCsrf->form($valid(['email' => 'nocsrf@t41.test'])), 403, 'Sai CSRF');
    expectStatus($hr1->call('POST', $F, $valid(['email' => 'evil@t41.test']), ['Origin: http://evil.test']), 403, 'Origin lạ');
    expectStatus($hr1->call('PUT', $F, $valid()), 405, 'PUT không hỗ trợ');
    expectStatus($hr1->call('DELETE', $F), 405, 'DELETE không hỗ trợ');
    expectStatus($hr1->call('POST', "$F?company_id=2", $valid(['email' => 'url@t41.test'])), 400, 'POST kèm tham số URL');
    expectStatus($hr1->call('POST', $F, '{"operation":"create"}', ['Content-Type: application/json']), 415, 'JSON không được nhận (cần multipart)');
    check($count("SELECT COUNT(*) FROM employees WHERE email IN ('anon@t41.test','forbid@t41.test','nocsrf@t41.test','evil@t41.test','url@t41.test')") === 0, 'Các yêu cầu trái phép không tạo nhân viên');
    $pdo->exec('UPDATE users SET status = 2 WHERE id = 1');
    expectStatus($hr1->form($valid(['email' => 'locked@t41.test'])), 403, 'HR bị khóa không thêm được');
    $pdo->exec('UPDATE users SET status = 1 WHERE id = 1');
    check($count("SELECT COUNT(*) FROM employees WHERE email = 'locked@t41.test'") === 0, 'HR bị khóa: không tạo nhân viên');

    // 12. Nhân viên seed của hai công ty không bị đổi bởi các thao tác trên
    check($pdo->query($GLOBALS['seedSql'])->fetchColumn() === $seedSnapshot, 'Nhân viên seed (101-118, 201-218) giữ nguyên');

    echo "PASS: $checks kiểm tra employee_form.php thành công.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . "\n");
    $exit = 1;
} finally {
    $pdo->exec('DROP TRIGGER IF EXISTS trg_t41_dup');
    $pdo->exec('UPDATE users SET status = 1 WHERE id IN (1, 2)');
    $ids = $pdo->query('SELECT id FROM employees WHERE id > 218 AND id NOT BETWEEN 201 AND 218')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $tid) {
        $pdo->exec("DELETE FROM employee_skills WHERE employee_id = $tid");
        $pdo->exec("DELETE FROM employees WHERE id = $tid");
    }
    if ($mailBackup === null) { @unlink($mailConfig); } else { file_put_contents($mailConfig, $mailBackup); }
    rrmdir($tmp);
}
exit($exit ?? 0);
