<?php
// Kiểm thử HTTP cho company_config.php (Issue #32, No6) trên SQL tổng thật (database/schema.sql + seed.sql).
// Chuẩn bị: DB mới tên bắt đầu hrm17_b_test, đã import schema.sql rồi seed.sql. Chạy từ final-api:
//   php tests/test_company_config.php --database=hrm17_b_test
// Script tự bật php -S với company_config_router.php, tạo dữ liệu tạm rồi dọn lại.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$options = getopt('', ['database:']);
$dbName = $options['database'] ?? '';
if (!is_string($dbName) || !preg_match('/\Ahrm17_b_test[a-z0-9_]*\z/', $dbName)) {
    fwrite(STDERR, "Dùng DB test đã import SQL tổng: php tests/test_company_config.php --database=hrm17_b_test\n");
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

// Bắt buộc là seed thật còn nguyên, tránh chạy nhầm lên DB khác.
$seedRows = $pdo->query('SELECT id, code, name, work_start, work_end, break_start, break_end, late_grace_minutes, work_days, annual_leave_days FROM companies ORDER BY id')->fetchAll();
if (count($seedRows) !== 2 || $seedRows[0]['code'] !== 'techviet' || $seedRows[1]['code'] !== 'novasoft'
    || (int) $pdo->query('SELECT COUNT(*) FROM employees')->fetchColumn() !== 36) {
    fwrite(STDERR, "DB chưa phải seed gốc (2 công ty techviet/novasoft, 36 nhân viên): hãy dùng DB mới import schema.sql + seed.sql.\n");
    exit(1);
}


// --- Máy chủ PHP tạm ---
$sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
$port = (int) substr(strrchr(stream_socket_get_name($sock, false), ':'), 1);
fclose($sock);
$base = "http://127.0.0.1:$port";
$env = array_merge(getenv(), ['HRM_TEST_DB' => $dbName]);
$log = sys_get_temp_dir() . '/hrm_cfg_srv.log';
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/company_config_router.php'],
    [0 => ['file', 'php://stdin', 'r'], 1 => ['file', $log, 'w'], 2 => ['file', $log, 'w']], $pipes, __DIR__, $env);
register_shutdown_function(static function () use ($server): void {
    if (is_resource($server)) { proc_terminate($server); }
});
for ($i = 0; $i < 50; $i++) {
    if (@fsockopen('127.0.0.1', $port)) { break; }
    usleep(100000);
}

/** Một "trình duyệt": giữ cookie và CSRF token riêng. */
final class Client
{
    public string $cookie = '';
    public ?string $csrf = null;
    public function __construct(private string $base) {}

    public function call(string $method, string $path, mixed $body = null, array $headers = []): array
    {
        $ch = curl_init($this->base . $path);
        $h = ['Accept: application/json'];
        if (!preg_grep('/^Origin:/i', $headers)) { $h[] = 'Origin: http://127.0.0.1:5173'; }
        if ($body !== null && !preg_grep('/^Content-Type:/i', $headers)) { $h[] = 'Content-Type: application/json'; }
        if ($this->csrf !== null && $method !== 'GET') { $h[] = 'X-CSRF-Token: ' . $this->csrf; }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => array_merge($h, $headers),
            CURLOPT_POSTFIELDS => $body === null ? null : (is_string($body) ? $body : json_encode($body, JSON_UNESCAPED_UNICODE)),
        ]);
        if ($this->cookie !== '') { curl_setopt($ch, CURLOPT_COOKIE, $this->cookie); }
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        if (preg_match('/^Set-Cookie:\s*(PHPSESSID=[^;]+)/mi', substr($raw, 0, $headerSize), $m)) { $this->cookie = $m[1]; }
        $json = json_decode(substr($raw, $headerSize), true);
        return [$status, is_array($json) ? $json : null];
    }

    public function login(string $role, int $id, ?int $companyId): void
    {
        [$status, $json] = $this->call('GET', "/__login?role=$role&id=$id&company_id=" . (int) $companyId);
        check($status === 200, 'Đăng nhập giả của test thất bại');
        $this->csrf = $json['data']['csrf_token'];
    }
}
function actor(string $base, string $role, int $id, ?int $companyId): Client
{
    $c = new Client($base); $c->login($role, $id, $companyId); return $c;
}
function expectStatus(array $res, int $status, string $what): void
{
    check($res[0] === $status, "$what: kỳ vọng HTTP $status, thực tế {$res[0]} " . json_encode($res[1], JSON_UNESCAPED_UNICODE));
}

$C = '/app/controller/company_config.php';
$cols = 'id, code, name, work_start, work_end, break_start, break_end, late_grace_minutes, work_days, annual_leave_days';
$company = fn(int $id): array => $pdo->query("SELECT $cols FROM companies WHERE id = $id")->fetch();
$orig1 = $company(1);
$orig2 = $company(2);
$digest = fn(string $sql): string => md5(json_encode($pdo->query($sql)->fetchAll(), JSON_UNESCAPED_UNICODE));
$restore = static function () use ($pdo, $orig1, $orig2): void {
    $st = $pdo->prepare('UPDATE companies SET name=?, work_start=?, work_end=?, break_start=?, break_end=?, late_grace_minutes=?, work_days=?, annual_leave_days=? WHERE id=?');
    foreach ([$orig1, $orig2] as $o) {
        $st->execute([$o['name'], $o['work_start'], $o['work_end'], $o['break_start'], $o['break_end'], $o['late_grace_minutes'], $o['work_days'], $o['annual_leave_days'], $o['id']]);
    }
    $pdo->exec('UPDATE users SET status = 1 WHERE id = 1');
};
$valid = [
    'name' => 'Công ty Thử Nghiệm', 'work_start' => '09:00', 'work_end' => '18:00', 'break_start' => '12:00', 'break_end' => '13:30',
    'late_grace_minutes' => 10, 'work_days' => [1, 2, 3, 4, 5, 6], 'annual_leave_days' => 14.5,
];
$errs = static fn(array $res): array => $res[1]['errors'] ?? [];

try {
    $hr1 = actor($base, 'hr', 1, 1);
    $hr2 = actor($base, 'hr', 2, 2);

    // 1. Đọc cấu hình: đúng công ty của HR, khớp DB, định dạng giờ H:i, ngày là mảng số ISO
    $r = $hr1->call('GET', $C);
    expectStatus($r, 200, 'HR1 xem cấu hình');
    $d = $r[1]['data'];
    check($d['code'] === 'techviet' && $d['name'] === $orig1['name'] && $d['work_start'] === '08:30' && $d['work_end'] === '17:30'
        && $d['break_start'] === '12:00' && $d['break_end'] === '13:00' && $d['late_grace_minutes'] === 5
        && $d['work_days'] === [1, 2, 3, 4, 5] && (float) $d['annual_leave_days'] === 12.0, 'HR1 đọc đúng cấu hình công ty 1: ' . json_encode($d, JSON_UNESCAPED_UNICODE));
    check(array_keys($d) === ['code', 'name', 'work_start', 'work_end', 'break_start', 'break_end', 'late_grace_minutes', 'work_days', 'annual_leave_days'], 'Chỉ trả đúng các trường cấu hình (không có id/company_id)');
    $r = $hr2->call('GET', $C);
    $d2 = $r[1]['data'];
    check($d2['code'] === 'novasoft' && $d2['break_start'] === null && $d2['break_end'] === null && $d2['work_days'] === [1, 2, 3, 4, 5, 6]
        && (float) $d2['annual_leave_days'] === 14.0 && $d2['late_grace_minutes'] === 10, 'HR2 đọc đúng cấu hình công ty 2 (không nghỉ trưa, T2–T7)');

    // 2. Quyền: chưa đăng nhập, admin, nhân viên, HR bị khóa, thiếu CSRF, sai Origin, phương thức, tham số lạ
    expectStatus((new Client($base))->call('GET', $C), 401, 'Chưa đăng nhập GET');
    $anon = new Client($base);
    expectStatus($anon->call('POST', $C, ['action' => 'save'] + $valid), 401, 'Chưa đăng nhập POST');
    $admin = actor($base, 'admin', 1, null);
    expectStatus($admin->call('GET', $C), 403, 'Admin GET');
    expectStatus($admin->call('POST', $C, ['action' => 'save'] + $valid), 403, 'Admin POST');
    $emp = actor($base, 'employee', 102, 1);
    expectStatus($emp->call('GET', $C), 403, 'Nhân viên GET');
    expectStatus($emp->call('POST', $C, ['action' => 'save'] + $valid), 403, 'Nhân viên POST');
    check($company(1) === $orig1, 'Admin/NV gọi POST không làm đổi công ty');
    $noCsrf = actor($base, 'hr', 1, 1); $noCsrf->csrf = null;
    expectStatus($noCsrf->call('POST', $C, ['action' => 'save'] + $valid), 403, 'Thiếu CSRF');
    $bad = actor($base, 'hr', 1, 1); $bad->csrf = 'sai';
    expectStatus($bad->call('POST', $C, ['action' => 'save'] + $valid), 403, 'Sai CSRF');
    expectStatus($hr1->call('POST', $C, ['action' => 'save'] + $valid, ['Origin: http://evil.example']), 403, 'Origin lạ');
    check($company(1) === $orig1, 'Thiếu/sai CSRF và Origin lạ không làm đổi dữ liệu');
    expectStatus($hr1->call('PUT', $C, ['action' => 'save'] + $valid), 405, 'PUT');
    expectStatus($hr1->call('DELETE', $C), 405, 'DELETE');
    expectStatus($hr1->call('GET', $C . '?company_id=2'), 422, 'GET có company_id');
    expectStatus($hr1->call('POST', $C . '?company_id=2', ['action' => 'save'] + $valid), 400, 'POST có tham số URL');
    expectStatus($hr1->call('POST', $C, 'khong phai json', ['Content-Type: application/json']), 400, 'JSON hỏng');
    expectStatus($hr1->call('POST', $C, ['action' => 'save'] + $valid, ['Content-Type: text/plain']), 415, 'Sai Content-Type');
    expectStatus($hr1->call('POST', $C, $valid), 422, 'Thiếu action');
    expectStatus($hr1->call('POST', $C, ['action' => 'xoa'] + $valid), 422, 'action lạ');
    // HR bị khóa: phiên cũ mất quyền ngay
    $locked = actor($base, 'hr', 1, 1);
    $locked2 = actor($base, 'hr', 1, 1);
    $pdo->exec('UPDATE users SET status = 2 WHERE id = 1');
    expectStatus($locked->call('GET', $C), 403, 'HR bị khóa GET');
    expectStatus($locked2->call('POST', $C, ['action' => 'save'] + $valid), 403, 'HR bị khóa POST (phiên cũ)');
    expectStatus($locked->call('GET', $C), 401, 'Phiên của HR bị khóa đã bị hủy');
    $pdo->exec('UPDATE users SET status = 1 WHERE id = 1');
    check($company(1) === $orig1, 'HR bị khóa không ghi được');

    // 3. Kiểm tra từng trường (thông báo đúng đặc tả No6)
    $post = fn(array $over, string $action = 'confirm') => $hr1->call('POST', $C, ['action' => $action] + $over + $valid);
    $expect = function (array $over, string $field, string $message, string $what) use ($post, $errs): void {
        $res = $post($over);
        check($res[0] === 422 && ($errs($res)[$field] ?? null) === $message, "$what: kỳ vọng [$field] \"$message\", nhận " . json_encode($res[1], JSON_UNESCAPED_UNICODE));
    };
    $expect(['name' => ''], 'name', 'Hãy nhập tên công ty.', 'tên rỗng');
    $expect(['name' => '   '], 'name', 'Hãy nhập tên công ty.', 'tên toàn khoảng trắng');
    $expect(['name' => str_repeat('a', 101)], 'name', 'Không nhập quá 100 ký tự.', 'tên 101 ký tự');
    $expect(['name' => str_repeat('Ạ', 101)], 'name', 'Không nhập quá 100 ký tự.', 'tên 101 ký tự tiếng Việt');
    $expect(['name' => ['x']], 'name', 'Hãy nhập tên công ty.', 'tên không phải chuỗi');
    $expect(['work_start' => ''], 'work_start', 'Hãy nhập giờ bắt đầu.', 'giờ bắt đầu rỗng');
    foreach (['25:00', '24:00', '8:30', '08:60', 'abc', '08-30', '08:30:15', '0830', '08:30 '] as $t) {
        if ($t === '08:30 ') { continue; } // khoảng trắng hai đầu được trim
        $expect(['work_start' => $t], 'work_start', 'Giờ không hợp lệ.', "giờ bắt đầu \"$t\"");
    }
    $expect(['work_end' => ''], 'work_end', 'Hãy nhập giờ kết thúc.', 'giờ kết thúc rỗng');
    $expect(['work_end' => '99:99'], 'work_end', 'Giờ không hợp lệ.', 'giờ kết thúc sai định dạng');
    $expect(['work_end' => '09:00'], 'work_end', 'Giờ kết thúc phải sau giờ bắt đầu.', 'kết thúc = bắt đầu');
    $expect(['work_end' => '08:00'], 'work_end', 'Giờ kết thúc phải sau giờ bắt đầu.', 'kết thúc trước bắt đầu');
    $expect(['break_start' => '08:59'], 'break_start', 'Giờ nghỉ trưa phải nằm trong giờ làm.', 'nghỉ trưa trước giờ làm');
    $expect(['break_start' => '18:00', 'break_end' => '18:30'], 'break_start', 'Giờ nghỉ trưa phải nằm trong giờ làm.', 'nghỉ trưa bắt đầu đúng giờ kết thúc');
    $expect(['break_start' => 'xx'], 'break_start', 'Giờ không hợp lệ.', 'nghỉ trưa từ sai định dạng');
    $expect(['break_start' => '12:00', 'break_end' => ''], 'break_end', 'Hãy nhập giờ kết thúc nghỉ trưa.', 'có "từ" thiếu "đến"');
    $expect(['break_start' => '', 'break_end' => '13:00'], 'break_start', 'Hãy nhập giờ bắt đầu nghỉ trưa.', 'có "đến" thiếu "từ"');
    $expect(['break_end' => '12:00'], 'break_end', 'Giờ nghỉ trưa không hợp lệ.', 'nghỉ trưa đến = từ');
    $expect(['break_end' => '11:00'], 'break_end', 'Giờ nghỉ trưa không hợp lệ.', 'nghỉ trưa đến trước từ');
    $expect(['break_end' => '18:01'], 'break_end', 'Giờ nghỉ trưa không hợp lệ.', 'nghỉ trưa đến sau giờ làm');
    $expect(['late_grace_minutes' => ''], 'late_grace_minutes', 'Hãy nhập số phút.', 'số phút rỗng');
    foreach ([-1, 61, 1000, '61', 'abc', 5.5, '5.5', '-3', true, [5]] as $v) {
        $expect(['late_grace_minutes' => $v], 'late_grace_minutes', 'Số phút phải từ 0 đến 60.', 'số phút ' . json_encode($v));
    }
    $expect(['work_days' => []], 'work_days', 'Hãy chọn ít nhất 1 ngày làm việc.', 'ngày làm việc rỗng');
    $expect(['work_days' => null], 'work_days', 'Hãy chọn ít nhất 1 ngày làm việc.', 'ngày làm việc null');
    foreach ([[0], [8], [1, 9], ['a'], [1.5], ['1,2'], [null], [[1]], 7.5, true] as $v) {
        $expect(['work_days' => $v], 'work_days', 'Ngày làm việc không hợp lệ.', 'ngày làm việc ' . json_encode($v));
    }
    $expect(['annual_leave_days' => ''], 'annual_leave_days', 'Hãy nhập số ngày phép.', 'phép rỗng');
    foreach ([-0.5, 30.5, 31, 12.25, 12.3, 'abc', '12.25', '1e1', 100, [1], true] as $v) {
        $expect(['annual_leave_days' => $v], 'annual_leave_days', 'Số ngày phép từ 0 đến 30, bước 0,5.', 'phép ' . json_encode($v));
    }
    // Nhiều lỗi cùng lúc: trả đủ từng ô, giữ nguyên dữ liệu
    $res = $hr1->call('POST', $C, ['action' => 'save', 'name' => '', 'work_start' => 'x', 'work_end' => '', 'late_grace_minutes' => 99, 'work_days' => [], 'annual_leave_days' => 99]);
    check($res[0] === 422 && array_keys($errs($res)) === ['name', 'work_start', 'work_end', 'late_grace_minutes', 'work_days', 'annual_leave_days'], 'Nhiều ô sai trả lỗi từng ô: ' . json_encode($errs($res), JSON_UNESCAPED_UNICODE));
    check($company(1) === $orig1, 'Dữ liệu sai không làm đổi DB (kể cả action=save)');
    // 1.2: kiểm tra liên trường chỉ khi từng trường hợp lệ (ở đây các ca đã bị chặn ở từng ô)
    check(!isset($errs($post(['work_end' => '09:00']))['general']), 'Lỗi từng ô không kèm lỗi liên trường');

    // 4. Giá trị biên hợp lệ
    foreach ([
        ['00:00', '23:59', null, null], ['08:30', '17:30', '08:30', '17:30'], ['08:00', '12:00', '11:59', '12:00'], ['08:00', '12:00', null, null],
    ] as [$s, $e, $bs, $be]) {
        $res = $post(['work_start' => $s, 'work_end' => $e, 'break_start' => $bs, 'break_end' => $be]);
        check($res[0] === 200, "Biên hợp lệ {$s}–{$e} nghỉ " . json_encode([$bs, $be]) . ': ' . json_encode($res[1], JSON_UNESCAPED_UNICODE));
    }
    foreach ([[0, 0.0], [60, 30], ['0', '0,5'], ['60', '30.0'], [5, 12.5]] as [$late, $leave]) {
        $res = $post(['late_grace_minutes' => $late, 'annual_leave_days' => $leave]);
        check($res[0] === 200, 'Biên hợp lệ phút=' . json_encode($late) . ' phép=' . json_encode($leave) . ': ' . json_encode($res[1], JSON_UNESCAPED_UNICODE));
    }
    $res = $post(['work_start' => ' 09:00 ', 'work_end' => '18:00:00', 'work_days' => ['5', 1, '3', 3, 1]]);
    check($res[0] === 200 && $res[1]['data']['work_start'] === '09:00' && $res[1]['data']['work_end'] === '18:00' && $res[1]['data']['work_days'] === [1, 3, 5],
        'Chuẩn hóa: trim, bỏ giây :00, ngày làm việc sắp xếp và bỏ trùng');
    $res = $post(['work_days' => '1,2,3']);
    check($res[0] === 200 && $res[1]['data']['work_days'] === [1, 2, 3], 'Chuỗi "1,2,3" được chấp nhận');

    // 5. Xác nhận không ghi DB; mã công ty lấy từ DB; company_id/id/code trong body bị bỏ qua
    $snapshot = $digest("SELECT $cols FROM companies ORDER BY id");
    $res = $hr1->call('POST', $C, ['action' => 'confirm', 'company_id' => 2, 'id' => 2, 'code' => 'hacked'] + $valid);
    expectStatus($res, 200, 'Xác nhận');
    check($res[1]['data']['code'] === 'techviet' && $res[1]['data']['name'] === 'Công ty Thử Nghiệm' && $res[1]['data']['annual_leave_days'] === 14.5
        && $res[1]['data']['break_end'] === '13:30', 'Xác nhận trả giá trị đã chuẩn hóa, mã công ty từ DB');
    check($digest("SELECT $cols FROM companies ORDER BY id") === $snapshot, 'Bước xác nhận không ghi DB');

    // 6. Lưu: chỉ công ty của HR; nhân viên và công sổ cũ không đổi
    $empDigest = $digest('SELECT * FROM employees ORDER BY id');
    $attDigest = $digest('SELECT * FROM attendances ORDER BY id');
    $skillDigest = $digest('SELECT * FROM employee_skills ORDER BY employee_id, skill_code');
    $deptDigest = $digest('SELECT * FROM departments ORDER BY id');
    $before = $pdo->query('SELECT updated FROM companies WHERE id = 1')->fetchColumn();
    sleep(1);
    $res = $hr1->call('POST', $C, ['action' => 'save', 'company_id' => 2, 'id' => 2, 'code' => 'hacked'] + $valid);
    expectStatus($res, 200, 'Lưu cấu hình');
    check($res[1]['message'] === 'Bạn đã cập nhật thành công cấu hình công ty.', 'Thông báo hoàn tất theo đặc tả');
    $row = $company(1);
    check($row['name'] === 'Công ty Thử Nghiệm' && $row['work_start'] === '09:00:00' && $row['work_end'] === '18:00:00'
        && $row['break_start'] === '12:00:00' && $row['break_end'] === '13:30:00' && (int) $row['late_grace_minutes'] === 10
        && $row['work_days'] === '1,2,3,4,5,6' && (float) $row['annual_leave_days'] === 14.5, 'DB lưu đúng cấu hình: ' . json_encode($row, JSON_UNESCAPED_UNICODE));
    check($row['code'] === 'techviet', 'Mã công ty không đổi (chỉ đọc)');
    check($company(2) === $orig2, 'Công ty 2 không bị đổi khi HR1 gửi company_id=2');
    check($pdo->query('SELECT updated FROM companies WHERE id = 1')->fetchColumn() > $before, 'Cột updated được cập nhật');
    check($res[1]['data'] === $hr1->call('GET', $C)[1]['data'], 'GET sau khi lưu trả đúng dữ liệu vừa lưu');
    check($digest('SELECT * FROM employees ORDER BY id') === $empDigest, 'Nhân viên hiện có (kể cả phép năm riêng) không bị đổi');
    check($digest('SELECT * FROM attendances ORDER BY id') === $attDigest, 'Bảng công cũ (số phút muộn/sớm/làm) không bị tính lại');
    check($digest('SELECT * FROM employee_skills ORDER BY employee_id, skill_code') === $skillDigest && $digest('SELECT * FROM departments ORDER BY id') === $deptDigest, 'Phòng ban, kỹ năng không đổi');
    check($hr2->call('GET', $C)[1]['data']['name'] === $orig2['name'], 'HR2 vẫn thấy cấu hình cũ của công ty 2');

    // 7. HR2 lưu bỏ nghỉ trưa, đổi ngày làm việc: công ty 1 không đổi
    $res = $hr2->call('POST', $C, ['action' => 'save', 'name' => 'NovaSoft Mới', 'work_start' => '07:45', 'work_end' => '16:15', 'break_start' => '', 'break_end' => null,
        'late_grace_minutes' => '0', 'work_days' => [7, 6, 1], 'annual_leave_days' => '0,5']);
    expectStatus($res, 200, 'HR2 lưu');
    $row2 = $company(2);
    check($row2['break_start'] === null && $row2['break_end'] === null && $row2['work_days'] === '1,6,7' && (float) $row2['annual_leave_days'] === 0.5
        && (int) $row2['late_grace_minutes'] === 0 && $row2['work_start'] === '07:45:00' && $row2['name'] === 'NovaSoft Mới', 'HR2: bỏ nghỉ trưa, ngày 1,6,7, phép 0,5');
    check($company(1)['name'] === 'Công ty Thử Nghiệm', 'Lưu của HR2 không đổi công ty 1');

    // 8. Tên có HTML được lưu nguyên văn (Vue escape khi hiển thị), lỗi DB không lộ chi tiết
    $res = $post(['name' => '<script>alert(1)</script> & "Co"'], 'save');
    check($res[0] === 200 && $company(1)['name'] === '<script>alert(1)</script> & "Co"', 'Tên chứa HTML được lưu nguyên văn');

    // 9. Hai lần lưu liên tiếp: giá trị sau cùng thắng; lưu lại cùng giá trị vẫn 200
    $post(['name' => 'Lần 1', 'late_grace_minutes' => 1], 'save');
    $res = $post(['name' => 'Lần 2', 'late_grace_minutes' => 2], 'save');
    check($res[0] === 200 && $company(1)['name'] === 'Lần 2' && (int) $company(1)['late_grace_minutes'] === 2, 'Lưu liên tiếp: bản sau cùng thắng');
    $res = $post(['name' => 'Lần 2', 'late_grace_minutes' => 2], 'save');
    check($res[0] === 200, 'Lưu lại cùng giá trị vẫn thành công');

    // 10. Mọi tổ hợp hợp lệ qua validate đều được ràng buộc CHECK của DB chấp nhận (không ném lỗi 500)
    $combos = 0;
    foreach (['00:00', '08:30', '12:00'] as $s) {
        foreach (['12:00', '17:30', '23:59'] as $e) {
            foreach ([[null, null], ['12:00', '13:00'], ['08:30', '12:00'], ['11:00', '12:00']] as [$bs, $be]) {
                $o = ['work_start' => $s, 'work_end' => $e, 'break_start' => $bs, 'break_end' => $be];
                $res = $post($o, 'confirm');
                if ($res[0] === 200) {
                    $res = $post($o, 'save');
                    check($res[0] === 200, 'Tổ hợp hợp lệ phải lưu được: ' . json_encode($o) . json_encode($res[1], JSON_UNESCAPED_UNICODE));
                    $combos++;
                } else {
                    check($res[0] === 422, 'Tổ hợp không hợp lệ phải 422, không 500: ' . json_encode($o));
                }
            }
        }
    }
    check($combos >= 10, "Đã thử $combos tổ hợp giờ hợp lệ");
} finally {
    $restore();
}
check($company(1) === $orig1 && $company(2) === $orig2, 'Đã khôi phục dữ liệu gốc');
echo "PASS: $checks kiểm tra company_config.php thành công.\n";
