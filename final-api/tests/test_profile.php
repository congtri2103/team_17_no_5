<?php
// Kiểm thử HTTP cho profile.php phần nhân viên (Issue #68, No17) trên SQL tổng thật.
// Chuẩn bị: DB mới tên bắt đầu hrm17_b_test, đã import schema.sql rồi seed.sql. Chạy từ final-api:
//   php tests/test_profile.php --database=hrm17_b_test
// Script tự bật php -S (profile_router.php), dùng thư mục ảnh tạm; đặt mật khẩu tạm cho NV 101/201 và khôi phục sau khi chạy.
declare(strict_types=1);
date_default_timezone_set('Asia/Ho_Chi_Minh');
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$options = getopt('', ['database:']);
$dbName = $options['database'] ?? '';
if (!is_string($dbName) || !preg_match('/\Ahrm17_b_test[a-z0-9_]*\z/', $dbName)) {
    fwrite(STDERR, "Dùng DB test đã import SQL tổng: php tests/test_profile.php --database=hrm17_b_test\n");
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

$tmp = sys_get_temp_dir() . '/hrm_profile_' . bin2hex(random_bytes(4));
mkdir($tmp . '/avatar/employee', 0777, true);
$port = free_port();
$base = "http://127.0.0.1:$port";
$env = array_merge(getenv(), ['HRM_TEST_DB' => $dbName, 'HRM_TEST_UPLOAD_ROOT' => $tmp]);
$log = sys_get_temp_dir() . '/hrm_profile_srv.log';
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/profile_router.php'],
    [0 => ['file', 'php://stdin', 'r'], 1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']], $p2, __DIR__, $env);
register_shutdown_function(static function () use ($server): void {
    if (is_resource($server)) { proc_terminate($server); }
});
for ($i = 0; $i < 50; $i++) {
    if (@fsockopen('127.0.0.1', $port)) { break; }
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
        $h = ['Accept: application/json', 'Origin: http://127.0.0.1:5173'];
        if (is_string($body) && !preg_grep('/^Content-Type:/i', $headers)) { $h[] = 'Content-Type: application/json'; }
        if ($this->csrf !== null && $sendCsrf && $method !== 'GET') { $h[] = 'X-CSRF-Token: ' . $this->csrf; }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => array_merge($h, $headers), CURLOPT_POSTFIELDS => $body,
        ]);
        if ($this->cookie !== '') { curl_setopt($ch, CURLOPT_COOKIE, $this->cookie); }
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $size = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        if (preg_match('/^Set-Cookie:\s*(PHPSESSID=[^;]+)/mi', substr($raw, 0, $size), $m)) { $this->cookie = $m[1]; }
        $json = json_decode(substr($raw, $size), true);
        return [$status, is_array($json) ? $json : null];
    }
    /** Form cập nhật hồ sơ (multipart như FormData của Vue). */
    public function update(array $fields, ?string $file = null, string $mime = 'image/png', ?string $name = null): array
    {
        if ($file !== null) { $fields['avatar'] = new CURLFile($file, $mime, $name ?? basename($file)); }
        return $this->call('POST', '/app/controller/profile.php', $fields);
    }
    /** Form đổi mật khẩu (JSON như apiRequest). */
    public function password(string $current, string $new, ?string $confirm = null): array
    {
        return $this->call('POST', '/app/controller/profile.php', json_encode(['current' => $current, 'password' => $new, 'confirm' => $confirm ?? $new]));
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
function make_png(string $path, int $variant = 1): void
{
    file_put_contents($path, base64_decode($variant === 1
        ? 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='
        : 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAYAAABytg0kAAAAFklEQVR42mP8z8Dwn4EIwDiqEF8oAFxRBAcT0gh+AAAAAElFTkSuQmCC'));
}

$P = '/app/controller/profile.php';
$count = static fn(string $sql): int => (int) $GLOBALS['pdo']->query($sql)->fetchColumn();
$row = static fn(string $sql): array|false => $GLOBALS['pdo']->query($sql)->fetch();
$snapSql = static fn(string $where): string => 'SELECT MD5(GROUP_CONCAT(CONCAT_WS("|", id, company_id, code, name, email, IFNULL(phone,""), IFNULL(avatar,""), status, IFNULL(department_id,""), IFNULL(password,"")) ORDER BY id)) FROM employees WHERE ' . $where;
$avatarDir = $tmp . '/avatar/employee';
$png = $tmp . '/ok.png';  make_png($png, 1);
$png2 = $tmp . '/ok2.png'; make_png($png2, 2);

// Hai NV có mật khẩu biết trước; khôi phục ở finally.
$backup = $pdo->query('SELECT id, password, phone, avatar FROM employees WHERE id IN (101, 102, 201, 118)')->fetchAll();
$pw = 'Mk@12345';
$pdo->prepare('UPDATE employees SET password = ?, status = 1 WHERE id IN (101, 102, 201)')->execute([password_hash($pw, PASSWORD_DEFAULT)]);

try {
    $e1 = actor($base, 'employee', 101, 1);

    // 1. Đọc hồ sơ: thông tin công việc chỉ đọc, đúng dữ liệu của chính mình
    $r = $e1->call('GET', $P);
    expectStatus($r, 200, 'Đọc hồ sơ');
    $d = $r[1]['data'];
    $db = $row('SELECT e.code, e.name, e.email, d.name AS dept FROM employees e JOIN departments d ON d.id = e.department_id WHERE e.id = 101');
    check($d['code'] === $db['code'] && $d['name'] === $db['name'] && $d['email'] === $db['email'] && $d['department'] === $db['dept'], 'Mã, họ tên, email, phòng ban đúng NV 101');
    check($d['company_code'] === 'techviet' && $d['company_name'] !== '', 'Công ty của NV');
    $skillNames = $pdo->query("SELECT GROUP_CONCAT(s.name ORDER BY s.sort_order, s.code SEPARATOR ', ') FROM employee_skills es JOIN skills s ON s.code = es.skill_code WHERE es.employee_id = 101")->fetchColumn();
    check($d['skills'] === (string) $skillNames, 'Kỹ năng nối bằng dấu phẩy');
    check(in_array($d['job_title'], ['Developer', 'Tester / QA', 'BA', 'PM', 'Designer', 'DevOps', 'HR', 'Kế toán', 'Khác'], true), 'Chức danh là tên hiển thị');
    check(!array_key_exists('password', $d) && !array_key_exists('password_token', $d) && !array_key_exists('company_id', $d), 'Không lộ mật khẩu/token/company_id');
    $e2 = actor($base, 'employee', 201, 2);
    $d2 = $e2->call('GET', $P)[1]['data'];
        check($d2['email'] !== $d['email'] && $d2['company_code'] !== $d['company_code'], 'Hai NV hai công ty khác nhau');

    // 2. Quyền truy cập
    expectStatus((new Client($base))->call('GET', $P), 401, 'Chưa đăng nhập');
    expectStatus($e1->call('GET', "$P?id=102"), 400, 'GET có tham số id bị từ chối (không thể xem hồ sơ người khác)');
    expectStatus($e1->call('PUT', $P, '{}'), 405, 'PUT không hỗ trợ');
    expectStatus($e1->call('DELETE', $P), 405, 'DELETE không hỗ trợ');
    $hr = actor($base, 'hr', 1, 1);
    $hrRes = $hr->call('GET', $P);
    check(is_file(__DIR__ . '/../app/controller/profile_hr.php') ? $hrRes[0] === 200 : $hrRes[0] === 501, 'HR: phần HR do A1 (#67), chưa có thì 501, không đụng dữ liệu NV');
    $noCsrf = actor($base, 'employee', 101, 1);
    expectStatus($noCsrf->call('POST', $P, ['phone' => '0912345678'], [], false), 403, 'POST không CSRF');
    expectStatus($e1->call('POST', $P, 'x=1', ['Content-Type: text/plain']), 415, 'Content-Type lạ');
    check($row('SELECT phone FROM employees WHERE id = 101')['phone'] === $backup[array_search(101, array_column($backup, 'id'))]['phone'], 'Các yêu cầu trái phép không sửa dữ liệu');

    // 3. Cập nhật số điện thoại
    expectStatus($e1->update(['phone' => '0912345678']), 200, 'Cập nhật điện thoại 10 số');
    check($row('SELECT phone FROM employees WHERE id = 101')['phone'] === '0912345678', 'Điện thoại đã lưu');
    expectStatus($e1->update(['phone' => '09123456789']), 200, '11 chữ số hợp lệ');
    foreach (['912345678', '091234567', '091234567890', '09123abc89', '+84912345678', '0912 345 678'] as $bad) {
        expectError($e1->update(['phone' => $bad]), 'phone', 'Số điện thoại không hợp lệ.', "Điện thoại sai '$bad'");
    }
    check($row('SELECT phone FROM employees WHERE id = 101')['phone'] === '09123456789', 'Điện thoại sai không ghi đè');
    expectStatus($e1->update(['phone' => '']), 200, 'Điện thoại trống được phép');
    check($row('SELECT phone FROM employees WHERE id = 101')['phone'] === null, 'Điện thoại trống lưu NULL');
    check($e1->call('GET', $P)[1]['data']['phone'] === '', 'GET trả chuỗi rỗng khi chưa có số');

    // 4. Chỉ sửa phone và avatar: các trường khác trong form bị bỏ qua
    $before = $pdo->query($snapSql('id <> 101 OR 1 = 0'))->fetchColumn();
    $keep = $row('SELECT code, name, email, status, department_id, company_id, leave_days_per_year FROM employees WHERE id = 101');
    expectStatus($e1->update(['phone' => '0987654321', 'name' => 'Hacker', 'email' => 'h@evil.test', 'code' => 'ZZ', 'status' => '2',
        'department_id' => '21', 'company_id' => '2', 'leave_days_per_year' => '30', 'id' => '102', 'password' => 'x']), 200, 'Form thừa trường');
    check($row('SELECT code, name, email, status, department_id, company_id, leave_days_per_year FROM employees WHERE id = 101') === $keep, 'Tên/email/mã/trạng thái/phòng ban/công ty/phép không đổi');
    check($row('SELECT phone FROM employees WHERE id = 101')['phone'] === '0987654321', 'Điện thoại vẫn được lưu');
    check($pdo->query($snapSql('id <> 101'))->fetchColumn() === $before, 'Không NV nào khác bị đổi (kể cả id=102 trong form)');

    // 5. Ảnh đại diện
    $r = $e1->update(['phone' => '0987654321'], $png);
    expectStatus($r, 200, 'Tải ảnh PNG');
    $a1 = $row('SELECT avatar FROM employees WHERE id = 101')['avatar'];
    check($a1 !== null && is_file("$avatarDir/$a1") && str_ends_with($a1, '.png'), 'Ảnh lưu đúng thư mục, tên mới');
    check($r[1]['data']['avatar_url'] === "/avatar/employee/$a1", 'Trả avatar_url để giao diện cập nhật');
    check($e1->call('GET', $P)[1]['data']['avatar_url'] === "/avatar/employee/$a1", 'GET trả avatar_url');
    expectStatus($e1->update(['phone' => '0987654321']), 200, 'Bỏ trống ảnh');
    check($row('SELECT avatar FROM employees WHERE id = 101')['avatar'] === $a1 && is_file("$avatarDir/$a1"), 'Bỏ trống ảnh: giữ ảnh cũ');
    $r = $e1->update(['phone' => '0987654321'], $png2);
    expectStatus($r, 200, 'Thay ảnh');
    $a2 = $row('SELECT avatar FROM employees WHERE id = 101')['avatar'];
    check($a2 !== $a1 && is_file("$avatarDir/$a2") && !is_file("$avatarDir/$a1"), 'Thay ảnh: ảnh cũ bị xóa, ảnh mới còn');
    check(count(glob("$avatarDir/*")) === 1, 'Thư mục ảnh chỉ còn một tệp');
    $tooBig = $tmp . '/big.png'; make_png($tooBig);
    file_put_contents($tooBig, str_repeat("\0", 2 * 1024 * 1024 + 10), FILE_APPEND);
    expectError($e1->update(['phone' => '0911111111'], $tooBig), 'avatar', 'Ảnh phải là jpg, jpeg, png và không quá 2MB.', 'Ảnh quá 2MB');
    $gif = $tmp . '/a.gif'; file_put_contents($gif, base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));
    expectError($e1->update(['phone' => '0911111111'], $gif, 'image/gif'), 'avatar', 'Ảnh phải là jpg, jpeg, png và không quá 2MB.', 'GIF không được phép với nhân viên');
    $fake = $tmp . '/fake.png'; file_put_contents($fake, '<?php echo 1;');
    expectError($e1->update(['phone' => '0911111111'], $fake, 'image/png'), 'avatar', 'Ảnh phải là jpg, jpeg, png và không quá 2MB.', '.php giả PNG');
    expectError($e1->update(['phone' => '0911111111'], $png, 'image/png', 'x.php'), 'avatar', 'Ảnh phải là jpg, jpeg, png và không quá 2MB.', 'Đuôi .php với nội dung PNG');
    check($row('SELECT avatar, phone FROM employees WHERE id = 101') === ['avatar' => $a2, 'phone' => '0987654321'] && count(glob("$avatarDir/*")) === 1, 'Ảnh sai: giữ nguyên ảnh và điện thoại, không rác tệp');
    // Lỗi điện thoại + ảnh hợp lệ -> không lưu gì
    $r = $e1->update(['phone' => 'sai'], $png);
    check($r[0] === 422 && isset($r[1]['errors']['phone']) && count(glob("$avatarDir/*")) === 1, 'Điện thoại sai kèm ảnh tốt: không lưu ảnh');
    $r = $e1->update(['phone' => 'sai'], $fake);
    check($r[0] === 422 && isset($r[1]['errors']['phone'], $r[1]['errors']['avatar']), 'Báo đồng thời lỗi điện thoại và ảnh');

    // 6. Đổi mật khẩu
    expectError($e1->password('', 'Newpass1'), 'current', 'Hãy nhập mật khẩu hiện tại.', 'Thiếu mật khẩu hiện tại');
    expectError($e1->password('Sai@12345', 'Newpass1'), 'current', 'Mật khẩu hiện tại không đúng.', 'Sai mật khẩu hiện tại');
    expectError($e1->password($pw, ''), 'password', 'Hãy nhập mật khẩu mới.', 'Thiếu mật khẩu mới');
    foreach (['abc12', 'abcdefgh', '12345678', str_repeat('a1', 17)] as $bad) {
        expectError($e1->password($pw, $bad), 'password', 'Mật khẩu từ 8 đến 32 ký tự, có cả chữ và số.', 'Mật khẩu mới yếu ' . strlen($bad));
    }
    expectError($e1->password($pw, $pw), 'password', 'Mật khẩu mới phải khác mật khẩu hiện tại.', 'Mới trùng cũ');
    expectError($e1->password($pw, 'Newpass1', 'Newpass2'), 'confirm', 'Mật khẩu nhập lại không khớp.', 'Nhập lại không khớp');
    $hashNow = $row('SELECT password FROM employees WHERE id = 101')['password'];
    check(password_verify($pw, $hashNow), 'Lỗi biểu mẫu: mật khẩu không đổi');
    // Hai form độc lập: lỗi mật khẩu không ảnh hưởng điện thoại đã lưu
    check($row('SELECT phone FROM employees WHERE id = 101')['phone'] === '0987654321', 'Hai form độc lập');

    $cookieBefore = $e1->cookie;
    expectStatus($e1->password($pw, 'Newpass1'), 200, 'Đổi mật khẩu');
    $hashNew = $row('SELECT password FROM employees WHERE id = 101')['password'];
    check($hashNew !== $hashNow && password_verify('Newpass1', $hashNew) && !password_verify($pw, $hashNew) && str_starts_with($hashNew, '$2y$'), 'Mật khẩu được băm bằng password_hash');
    check($e1->cookie !== $cookieBefore && $e1->cookie !== '', 'Đổi ID phiên sau khi đổi mật khẩu');
    expectStatus($e1->call('GET', $P), 200, 'Phiên mới vẫn dùng được');
    expectStatus($e1->update(['phone' => '0987654321']), 200, 'CSRF vẫn hợp lệ sau khi đổi ID phiên');
    $old = new Client($base); $old->cookie = $cookieBefore;
    expectStatus($old->call('GET', $P), 401, 'ID phiên cũ không còn dùng được');
    expectError($e1->password($pw, 'Another123'), 'current', 'Mật khẩu hiện tại không đúng.', 'Mật khẩu cũ không còn đúng');
    check($pdo->query('SELECT password_token FROM employees WHERE id = 101')->fetchColumn() === null, 'Không còn token đặt mật khẩu');

    // 7. Cách ly hai công ty / hai nhân viên
    $s102 = $pdo->query($snapSql('id IN (102, 201)'))->fetchColumn();
    $e1->update(['phone' => '0900000001'], $png);
    $e1->password('Newpass1', 'Newpass2');
    check($pdo->query($snapSql('id IN (102, 201)'))->fetchColumn() === $s102, 'Thao tác của NV 101 không đổi NV 102 và 201');
    $e2->update(['phone' => '0900000002']);
    check($row('SELECT phone FROM employees WHERE id = 201')['phone'] === '0900000002' && $row('SELECT phone FROM employees WHERE id = 101')['phone'] === '0900000001', 'NV công ty 2 chỉ sửa hồ sơ của mình');

    // 7b. Mật khẩu Unicode: đếm ký tự (không đếm byte), bcrypt chỉ dùng 72 byte đầu nên từ chối chuỗi dài hơn 72 byte
    $msgPw = 'Mật khẩu từ 8 đến 32 ký tự, có cả chữ và số.';
    expectStatus($e1->password('Newpass2', 'Mậtkhẩu1'), 200, 'Mật khẩu tiếng Việt 8 ký tự (10 byte) hợp lệ');
    check(password_verify('Mậtkhẩu1', $row('SELECT password FROM employees WHERE id = 101')['password']), 'Mật khẩu tiếng Việt được băm nguyên vẹn');
    $vi32 = str_repeat('ă', 30) . '12';   // 32 ký tự, 62 byte
    expectStatus($e1->password('Mậtkhẩu1', $vi32), 200, 'Mật khẩu 32 ký tự tiếng Việt (62 byte) hợp lệ');
    check(password_verify($vi32, $row('SELECT password FROM employees WHERE id = 101')['password']), 'Mật khẩu 32 ký tự Unicode băm đủ, không bị cắt');
    expectError($e1->password($vi32, str_repeat('ă', 31) . '12'), 'password', $msgPw, 'Mật khẩu 33 ký tự Unicode bị từ chối');
    expectError($e1->password($vi32, 'Mậtkh1'), 'password', $msgPw, 'Mật khẩu 6 ký tự Unicode bị từ chối (dù 8 byte)');
    expectError($e1->password($vi32, str_repeat('ắ', 31) . '1'), 'password', $msgPw, 'Mật khẩu 32 ký tự nhưng 94 byte (> 72) bị từ chối thay vì bị cắt');
    expectError($e1->password($vi32, 'ăăăăăăăăăăăă'), 'password', $msgPw, 'Mật khẩu Unicode thiếu chữ số bị từ chối');
    expectError($e1->password($vi32, '12345678901'), 'password', $msgPw, 'Mật khẩu chỉ gồm số bị từ chối');
    expectStatus($e1->password($vi32, 'Newpass2'), 200, 'Trả về mật khẩu ASCII');

    // 7c. Cập nhật đồng thời: phiên chỉ sửa điện thoại không được ghi lại tên ảnh; thay ảnh đọc ảnh cũ dưới khóa dòng.
    // php -S trên Windows chỉ xử lý từng yêu cầu một nên không dựng được đua thật; kiểm bằng nhật ký câu lệnh của DB.
    $logOk = true;
    try {
        $pdo->exec("SET GLOBAL log_output = 'TABLE'");
        $pdo->exec('TRUNCATE TABLE mysql.general_log');
        $pdo->exec("SET GLOBAL general_log = 'ON'");
    } catch (Throwable) { $logOk = false; }
    if ($logOk) {
        $sql = static function (): array {
            $GLOBALS['pdo']->exec("SET GLOBAL general_log = 'OFF'");
            $rows = $GLOBALS['pdo']->query("SELECT CONVERT(argument USING utf8mb4) AS a FROM mysql.general_log WHERE command_type IN ('Query', 'Execute') ORDER BY event_time, thread_id")->fetchAll(PDO::FETCH_COLUMN);
            $GLOBALS['pdo']->exec('TRUNCATE TABLE mysql.general_log');
            $GLOBALS['pdo']->exec("SET GLOBAL general_log = 'ON'");
            return array_values(array_filter($rows, static fn(string $q): bool => stripos($q, 'FROM employees') !== false || stripos($q, 'UPDATE employees') !== false || stripos($q, 'START TRANSACTION') !== false || stripos($q, 'BEGIN') === 0 || stripos($q, 'COMMIT') === 0));
        };
        $sql();
        expectStatus($e1->update(['phone' => '0900000007']), 200, 'Chỉ sửa điện thoại');
        $q = $sql();
        $updates = array_values(array_filter($q, static fn(string $s): bool => stripos($s, 'UPDATE employees SET') === 0));
        check(count($updates) === 1 && stripos($updates[0], 'avatar') === false && stripos($updates[0], 'phone') !== false, 'Chỉ sửa điện thoại: câu UPDATE không chạm cột avatar → không ghi đè ảnh do phiên khác thay: ' . json_encode($updates));
        expectStatus($e1->update(['phone' => '0900000008'], $png), 200, 'Thay ảnh');
        $q = $sql();
        $pos = static function (array $q, string $needle): int { foreach ($q as $i => $s) { if (stripos($s, $needle) !== false) { return $i; } } return -1; };
        $iBegin = $pos($q, 'START TRANSACTION') >= 0 ? $pos($q, 'START TRANSACTION') : $pos($q, 'BEGIN');
        $iLock = $pos($q, 'FOR UPDATE'); $iUpd = $pos($q, 'UPDATE employees SET phone'); $iCommit = $pos($q, 'COMMIT');
        check($iBegin >= 0 && $iBegin < $iLock && $iLock < $iUpd && $iUpd < $iCommit, 'Thay ảnh: giao dịch → SELECT … FOR UPDATE đọc ảnh cũ → UPDATE → COMMIT: ' . json_encode($q));
        $pdo->exec("SET GLOBAL general_log = 'OFF'");
    }
    $after = $row('SELECT avatar FROM employees WHERE id = 101')['avatar'];
    check($after !== null && is_file("$avatarDir/$after") && count(glob("$avatarDir/*")) === 1, 'Sau các lần cập nhật DB trỏ tới đúng một ảnh còn tồn tại');

    // 8. Tài khoản bị khóa / nghỉ việc bị chặn ở từng yêu cầu
    $pdo->exec('UPDATE users SET status = 2 WHERE id = 1');
    expectStatus($e1->call('GET', $P), 403, 'HR công ty khóa: NV bị chặn');
    expectStatus($e1->update(['phone' => '0900000003']), 401, 'Phiên đã bị hủy sau lần chặn');
    $pdo->exec('UPDATE users SET status = 1 WHERE id = 1');
    $e3 = actor($base, 'employee', 102, 1);
    expectStatus($e3->call('GET', $P), 200, 'NV 102 đọc được');
    $pdo->exec('UPDATE employees SET status = 2, resign_date = CURDATE() WHERE id = 102');
    expectStatus($e3->update(['phone' => '0900000004']), 403, 'NV nghỉ việc không sửa được hồ sơ');
    check($row('SELECT phone FROM employees WHERE id = 102')['phone'] === $backup[array_search(102, array_column($backup, 'id'))]['phone'], 'NV nghỉ việc: không ghi');
    $pdo->exec('UPDATE employees SET status = 1, resign_date = NULL WHERE id = 102');
    $pdo->exec('UPDATE employees SET password = NULL WHERE id = 102');
    $e4 = actor($base, 'employee', 102, 1);
    expectStatus($e4->call('GET', $P), 403, 'NV chưa có mật khẩu bị chặn');

    // 9. Giữ nguyên dữ liệu khác
    check(count(glob("$avatarDir/*")) === 1, 'Chỉ còn đúng một ảnh của NV 101');

    echo "PASS: $checks kiểm tra profile.php (nhân viên) thành công.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . "\n");
    $exit = 1;
} finally {
    try { $pdo->exec("SET GLOBAL general_log = 'OFF'"); } catch (Throwable) {}
    $pdo->exec('UPDATE users SET status = 1 WHERE id IN (1, 2)');
    foreach ($backup as $b) {
        $pdo->prepare('UPDATE employees SET password = ?, phone = ?, avatar = ?, status = IF(id = 118, 2, 1) WHERE id = ?')
            ->execute([$b['password'], $b['phone'], $b['avatar'], $b['id']]);
    }
    rrmdir($tmp);
}
exit($exit ?? 0);
