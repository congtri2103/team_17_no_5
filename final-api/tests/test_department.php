<?php
// Kiểm thử HTTP cho department.php (Issue #16) trên SQL tổng thật (database/schema.sql + seed.sql).
// Chuẩn bị: DB mới tên bắt đầu hrm17_b_test, đã import schema.sql rồi seed.sql. Chạy từ final-api:
//   php tests/test_department.php --database=hrm17_b_test
// Script tự bật php -S với department_router.php, tạo dữ liệu tạm rồi dọn lại.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$options = getopt('', ['database:']);
$dbName = $options['database'] ?? '';
if (!is_string($dbName) || !preg_match('/\Ahrm17_b_test[a-z0-9_]*\z/', $dbName)) {
    fwrite(STDERR, "Dùng DB test đã import SQL tổng: php tests/test_department.php --database=hrm17_b_test\n");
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
foreach (['departments' => 8, 'employees' => 36, 'users' => 2] as $table => $expected) {
    $n = (int) $pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    if ($n !== $expected) {
        fwrite(STDERR, "Bảng $table có $n dòng, kỳ vọng $expected: hãy dùng DB mới import schema.sql + seed.sql.\n");
        exit(1);
    }
}

// --- Máy chủ PHP tạm ---
$sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
$port = (int) substr(strrchr(stream_socket_get_name($sock, false), ':'), 1);
fclose($sock);
$base = "http://127.0.0.1:$port";
$env = array_merge(getenv(), ['HRM_TEST_DB' => $dbName]);
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/department_router.php'],
    [0 => ['file', 'php://stdin', 'r'], 1 => ['file', sys_get_temp_dir() . '/hrm_dept_srv.log', 'w'], 2 => ['file', sys_get_temp_dir() . '/hrm_dept_srv.log', 'w']],
    $pipes, __DIR__, $env);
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

    public function call(string $method, string $path, mixed $body = null, array $headers = [], bool $sendCsrf = true): array
    {
        $ch = curl_init($this->base . $path);
        $h = ['Accept: application/json'];
        if (!preg_grep('/^Origin:/i', $headers)) { $h[] = 'Origin: http://127.0.0.1:5173'; }
        if ($body !== null && !preg_grep('/^Content-Type:/i', $headers)) { $h[] = 'Content-Type: application/json'; }
        if ($this->csrf !== null && $sendCsrf && $method !== 'GET') { $h[] = 'X-CSRF-Token: ' . $this->csrf; }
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
        curl_close($ch);
        $head = substr($raw, 0, $headerSize);
        if (preg_match('/^Set-Cookie:\s*(PHPSESSID=[^;]+)/mi', $head, $m)) { $this->cookie = $m[1]; }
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
function client(string $base): Client { return new Client($base); }
function hr(string $base, int $userId, int $companyId): Client { $c = client($base); $c->login('hr', $userId, $companyId); return $c; }
function expectStatus(array $res, int $status, string $what): void
{
    check($res[0] === $status, "$what: kỳ vọng HTTP $status, thực tế {$res[0]} " . json_encode($res[1], JSON_UNESCAPED_UNICODE));
}
function expectError(array $res, string $field, string $message, string $what): void
{
    expectStatus($res, 422, $what);
    check(($res[1]['errors'][$field] ?? null) === $message, "$what: lỗi '$field' = " . json_encode($res[1]['errors'] ?? null, JSON_UNESCAPED_UNICODE));
}

$D = '/app/controller/department.php';
$createdCompany = false;
try {
    $hr1 = hr($base, 1, 1);
    $hr2 = hr($base, 2, 2);

    // 1. Danh sách theo công ty của session
    $r = $hr1->call('GET', $D);
    expectStatus($r, 200, 'HR1 xem danh sách');
    check($r[1]['data']['pagination']['total'] === 4, 'HR1 phải thấy đúng 4 phòng ban của công ty 1');
    check(array_column($r[1]['data']['items'], 'id') === [14, 13, 12, 11], 'Sắp xếp ID giảm dần');
    $dev = array_values(array_filter($r[1]['data']['items'], fn($d) => $d['code'] === 'DEV'))[0];
    $devCount = (int) $pdo->query("SELECT COUNT(*) FROM employees WHERE department_id = 11 AND status = 1")->fetchColumn();
    check($dev['employee_count'] === $devCount, 'Số nhân viên chỉ đếm người đang làm');
    check(array_key_exists('manager_name', $dev), 'Có trường manager_name');
    $r = $hr2->call('GET', $D);
    check($r[1]['data']['pagination']['total'] === 4 && array_column($r[1]['data']['items'], 'id') === [24, 23, 22, 21], 'HR2 chỉ thấy phòng ban công ty 2');

    // 2. Tìm kiếm và phân trang
    $r = $hr1->call('GET', "$D?q=" . rawurlencode('kiểm'));
    check(array_column($r[1]['data']['items'], 'code') === ['QA'], 'Tìm theo tên');
    $r = $hr1->call('GET', "$D?q=pmo");
    check(array_column($r[1]['data']['items'], 'code') === ['PMO'], 'Tìm theo mã (không phân biệt hoa thường)');
    foreach (['%', '_'] as $wild) {
        $r = $hr1->call('GET', "$D?q=" . rawurlencode($wild));
        check($r[1]['data']['pagination']['total'] === 0, "Ký tự $wild trong từ khóa không phải ký tự đại diện");
    }
    $r = $hr1->call('GET', "$D?per_page=20&page=1");
    check($r[1]['data']['pagination']['per_page'] === 20, 'per_page=20 hợp lệ');
    expectStatus($hr1->call('GET', "$D?per_page=5"), 422, 'per_page=5 bị từ chối');
    expectStatus($hr1->call('GET', "$D?per_page=100"), 422, 'per_page=100 bị từ chối');
    expectStatus($hr1->call('GET', "$D?page=0"), 422, 'page=0 bị từ chối');
    expectStatus($hr1->call('GET', "$D?company_id=2"), 422, 'company_id trên URL bị từ chối');
    expectStatus($hr1->call('GET', "$D?id=21"), 422, 'id trên URL bị từ chối');
    $r = $hr1->call('GET', "$D?page=99");
    check($r[1]['data']['items'] === [] && $r[1]['data']['pagination']['total'] === 4, 'Trang vượt quá trả danh sách rỗng');

    // 3. Danh sách trưởng phòng
    $r = $hr1->call('GET', "$D?resource=managers");
    $ids = array_column($r[1]['data']['items'], 'id');
    $expected = array_map('intval', $pdo->query('SELECT id FROM employees WHERE company_id = 1 AND status = 1 ORDER BY code, id')->fetchAll(PDO::FETCH_COLUMN));
    check($ids === $expected && !in_array(118, $ids, true) && !in_array(201, $ids, true), 'Chỉ nhân viên đang làm của công ty mình');
    check(!isset($r[1]['data']['items'][0]['password']) && !isset($r[1]['data']['items'][0]['email']), 'Danh sách chọn không lộ mật khẩu/email');
    expectStatus($hr1->call('GET', "$D?resource=x"), 422, 'resource lạ');

    // 4. Thêm hợp lệ, không trưởng phòng
    $r = $hr1->call('POST', $D, ['code' => 'HR', 'name' => '  Phòng Nhân sự  ', 'description' => '']);
    expectStatus($r, 201, 'Thêm HR công ty 1');
    check($r[1]['data']['code'] === 'HR' && $r[1]['data']['name'] === 'Phòng Nhân sự' && $r[1]['data']['manager_id'] === null && $r[1]['data']['description'] === null, 'Dữ liệu trả về đã chuẩn hóa');
    check($r[1]['message'] === 'Đã lưu phòng ban Phòng Nhân sự.', 'Thông báo thành công');
    $row = $pdo->query("SELECT * FROM departments WHERE code='HR' AND company_id=1")->fetch();
    check($row !== false && (int) $row['company_id'] === 1, 'company_id lấy từ session');
    check((int) $hr1->call('GET', $D)[1]['data']['pagination']['total'] === 5, 'Danh sách có phòng ban mới');
    check((int) $hr2->call('GET', $D)[1]['data']['pagination']['total'] === 4, 'Công ty 2 không thấy phòng ban mới của công ty 1');

    // 5. Trùng mã
    expectError($hr1->call('POST', $D, ['code' => 'DEV', 'name' => 'X']), 'code', 'Mã phòng ban đã tồn tại.', 'Trùng mã trong cùng công ty');
    expectError($hr1->call('POST', $D, ['code' => 'HR', 'name' => 'X']), 'code', 'Mã phòng ban đã tồn tại.', 'Trùng mã vừa thêm');
    $r = $hr2->call('POST', $D, ['code' => 'HR', 'name' => 'Phòng Nhân sự NovaSoft']);
    expectStatus($r, 201, 'Cùng mã ở công ty khác được phép');
    $r = $hr2->call('POST', $D, ['code' => 'DEV', 'name' => 'Trùng']);
    expectError($r, 'code', 'Mã phòng ban đã tồn tại.', 'Trùng mã công ty 2');

    // 6. Validate từng trường
    expectError($hr1->call('POST', $D, ['name' => 'X']), 'code', 'Hãy nhập mã phòng ban.', 'Thiếu mã');
    expectError($hr1->call('POST', $D, ['code' => '   ', 'name' => 'X']), 'code', 'Hãy nhập mã phòng ban.', 'Mã toàn khoảng trắng');
    expectError($hr1->call('POST', $D, ['code' => 'ABCDEFGHIJK', 'name' => 'X']), 'code', 'Không nhập quá 10 ký tự.', 'Mã 11 ký tự');
    foreach (['dev1', 'D-1', 'DÉV', 'A B', "A\nB", 'a'] as $bad) {
        expectError($hr1->call('POST', $D, ['code' => $bad, 'name' => 'X']), 'code', 'Mã chỉ gồm chữ in hoa và số.', 'Mã sai định dạng ' . json_encode($bad));
    }
    expectError($hr1->call('POST', $D, ['code' => ['A'], 'name' => 'X']), 'code', 'Mã chỉ gồm chữ in hoa và số.', 'Mã là mảng');
    expectError($hr1->call('POST', $D, ['code' => 123, 'name' => 'X']), 'code', 'Mã chỉ gồm chữ in hoa và số.', 'Mã là số');
    expectError($hr1->call('POST', $D, ['code' => 'T1']), 'name', 'Hãy nhập tên phòng ban.', 'Thiếu tên');
    expectError($hr1->call('POST', $D, ['code' => 'T1', 'name' => str_repeat('Ư', 101)]), 'name', 'Không nhập quá 100 ký tự.', 'Tên 101 ký tự');
    expectStatus($hr1->call('POST', $D, ['code' => 'T1', 'name' => str_repeat('Ư', 100)]), 201, 'Tên đúng 100 ký tự (đa byte)');
    expectError($hr1->call('POST', $D, ['code' => 'T2', 'name' => ['x']]), 'name', 'Hãy nhập tên phòng ban.', 'Tên là mảng');
    expectError($hr1->call('POST', $D, ['code' => 'T2', 'name' => 'X', 'description' => str_repeat('a', 501)]), 'description', 'Không nhập quá 500 ký tự.', 'Mô tả 501 ký tự');
    expectStatus($hr1->call('POST', $D, ['code' => 'T3', 'name' => 'X', 'description' => str_repeat('a', 500)]), 201, 'Mô tả đúng 500 ký tự');
    expectError($hr1->call('POST', $D, ['code' => 'T2', 'name' => 'X', 'description' => ['a']]), 'description', 'Mô tả không hợp lệ.', 'Mô tả là mảng');
    $r = $hr1->call('POST', $D, ['code' => '', 'name' => '', 'manager_id' => 999999]);
    check($r[0] === 422 && count($r[1]['errors']) === 3, 'Nhiều lỗi trả cùng lúc theo từng trường');

    // 7. Trưởng phòng
    $r = $hr1->call('POST', $D, ['code' => 'M1', 'name' => 'Có trưởng phòng', 'manager_id' => 102]);
    expectStatus($r, 201, 'Trưởng phòng hợp lệ');
    check($r[1]['data']['manager_id'] === 102 && $r[1]['data']['manager_name'] === 'Hoàng Thị Hải', 'Trả tên trưởng phòng');
    $r = $hr1->call('POST', $D, ['code' => 'M2', 'name' => 'Chuỗi số', 'manager_id' => '103']);
    expectStatus($r, 201, 'manager_id dạng chuỗi số hợp lệ');
    $r = $hr1->call('POST', $D, ['code' => 'M3', 'name' => 'Rỗng', 'manager_id' => '']);
    check($r[0] === 201 && $r[1]['data']['manager_id'] === null, 'manager_id rỗng = không chọn');
    foreach ([[201, 'nhân viên công ty khác'], [118, 'nhân viên đã nghỉ việc'], [999999, 'ID không tồn tại'], [0, 'ID 0'], [-5, 'ID âm'], ['abc', 'chuỗi'], [[1], 'mảng'], [1.5, 'số thực'], [true, 'boolean']] as [$bad, $what]) {
        expectError($hr1->call('POST', $D, ['code' => 'MX', 'name' => 'X', 'manager_id' => $bad]), 'manager_id', 'Trưởng phòng không hợp lệ.', "Trưởng phòng là $what");
    }
    check((int) $pdo->query("SELECT COUNT(*) FROM departments WHERE code='MX'")->fetchColumn() === 0, 'Lỗi trưởng phòng không để lại bản ghi');

    // 8. Không tin tenant/ID từ client
    $r = $hr1->call('POST', $D, ['code' => 'FAKE', 'name' => 'Giả mạo', 'company_id' => 2, 'id' => 21, 'created' => '2000-01-01']);
    expectStatus($r, 201, 'Body có company_id/id lạ vẫn lưu');
    $row = $pdo->query("SELECT id, company_id FROM departments WHERE code='FAKE'")->fetchAll();
    check(count($row) === 1 && (int) $row[0]['company_id'] === 1 && (int) $row[0]['id'] !== 21, 'company_id/id từ client bị bỏ qua');
    expectStatus($hr1->call('POST', "$D?company_id=2", ['code' => 'FK2', 'name' => 'X']), 400, 'POST có tham số URL bị từ chối');

    // 9. Phương thức và định dạng
    expectStatus($hr1->call('PUT', "$D?id=11", ['code' => 'ZZ', 'name' => 'X']), 405, 'PUT chưa hỗ trợ ở T2');
    expectStatus($hr1->call('DELETE', "$D?id=11"), 405, 'DELETE chưa hỗ trợ ở T2');
    expectStatus($hr1->call('POST', $D, 'a=b', ['Content-Type: application/x-www-form-urlencoded']), 415, 'Không phải JSON');
    expectStatus($hr1->call('POST', $D, '{bad json', ['Content-Type: application/json']), 400, 'JSON hỏng');
    expectStatus($hr1->call('POST', $D, '[1,2]', ['Content-Type: application/json']), 400, 'JSON không phải object');

    // 10. Phân quyền
    $anon = client($base);
    expectStatus($anon->call('GET', $D), 401, 'Chưa đăng nhập GET');
    expectStatus($anon->call('POST', $D, ['code' => 'ANON', 'name' => 'X']), 401, 'Chưa đăng nhập POST');
    $admin = client($base); $admin->login('admin', 1, null);
    expectStatus($admin->call('GET', $D), 403, 'Admin GET');
    expectStatus($admin->call('POST', $D, ['code' => 'ADM', 'name' => 'X']), 403, 'Admin POST');
    $emp = client($base); $emp->login('employee', 101, 1);
    expectStatus($emp->call('GET', $D), 403, 'Nhân viên GET');
    expectStatus($emp->call('POST', $D, ['code' => 'EMP', 'name' => 'X']), 403, 'Nhân viên POST');
    $wrongCompany = client($base); $wrongCompany->login('hr', 1, 2);
    expectStatus($wrongCompany->call('GET', $D), 403, 'Session HR sai company_id');
    $noCsrf = hr($base, 1, 1);
    expectStatus($noCsrf->call('POST', $D, ['code' => 'NOC', 'name' => 'X'], [], false), 403, 'POST thiếu CSRF');
    $badCsrf = hr($base, 1, 1); $badCsrf->csrf = 'sai';
    expectStatus($badCsrf->call('POST', $D, ['code' => 'NOC', 'name' => 'X']), 403, 'POST sai CSRF');
    expectStatus($hr1->call('GET', $D, null, ['Origin: http://evil.test']), 403, 'Origin lạ');
    foreach (['ANON', 'ADM', 'EMP', 'NOC'] as $c) {
        check((int) $pdo->query("SELECT COUNT(*) FROM departments WHERE code='$c'")->fetchColumn() === 0, "Không có bản ghi $c bị lọt");
    }
    // HR bị khóa: mất quyền ngay ở request kế tiếp
    $pdo->exec('UPDATE users SET status = 2 WHERE id = 2');
    expectStatus($hr2->call('GET', $D), 403, 'HR bị khóa');
    $pdo->exec('UPDATE users SET status = 1 WHERE id = 2');

    // 11. Công ty chưa có nhân viên vẫn thêm được phòng ban, để trống trưởng phòng
    $pdo->exec("INSERT INTO companies (id, code, name) VALUES (3, 'emptyco', 'Công ty trống')");
    $createdCompany = true;
    $pdo->exec("INSERT INTO users (id, email, password, name, status, company_id) VALUES (3, 'hr3@company3.demo', 'x', 'HR 3', 1, 3)");
    $hr3 = hr($base, 3, 3);
    $r = $hr3->call('GET', $D);
    check($r[0] === 200 && $r[1]['data']['items'] === [] && $r[1]['data']['pagination']['total'] === 0, 'Công ty chưa có phòng ban: danh sách rỗng');
    check($hr3->call('GET', "$D?resource=managers")[1]['data']['items'] === [], 'Công ty chưa có nhân viên: danh sách chọn rỗng');
    $r = $hr3->call('POST', $D, ['code' => 'FIRST', 'name' => 'Phòng đầu tiên']);
    check($r[0] === 201 && $r[1]['data']['manager_id'] === null && $r[1]['data']['employee_count'] === 0, 'Thêm được khi chưa có nhân viên');
    expectError($hr3->call('POST', $D, ['code' => 'SECOND', 'name' => 'X', 'manager_id' => 101]), 'manager_id', 'Trưởng phòng không hợp lệ.', 'Công ty trống không chọn được NV công ty khác');

    // 12a. Gửi dồn 6 request cùng mã (php -S xử lý tuần tự nên đây KHÔNG chứng minh chạy song song):
    //      chỉ một request thành công, còn lại báo lỗi trùng mã.
    $mh = curl_multi_init(); $handles = [];
    $csrf = hr($base, 1, 1);
    for ($i = 0; $i < 6; $i++) {
        $ch = curl_init("$base$D");
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => 'POST', CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => json_encode(['code' => 'RACE', 'name' => "Đua $i"]),
            CURLOPT_COOKIE => $csrf->cookie,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-CSRF-Token: ' . $csrf->csrf, 'Origin: http://127.0.0.1:5173']]);
        curl_multi_add_handle($mh, $ch); $handles[] = $ch;
    }
    do { curl_multi_exec($mh, $running); curl_multi_select($mh); } while ($running > 0);
    $statuses = array_map(fn($ch) => curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $handles);
    check(count(array_filter($statuses, fn($s) => $s === 201)) === 1 && count(array_filter($statuses, fn($s) => $s === 422)) === 5, 'Gửi dồn: đúng 1 thành công, còn lại 422: ' . implode(',', $statuses));
    check((int) $pdo->query("SELECT COUNT(*) FROM departments WHERE code='RACE'")->fetchColumn() === 1, 'Chỉ một bản ghi RACE');

    // 12b. Tranh chấp thật bằng hai kết nối DB: cả hai cùng kiểm tra "chưa có mã" rồi mới INSERT.
    //      INSERT thứ nhất thành công; INSERT thứ hai bị UNIQUE (company_id, code) chặn, model trả null.
    require_once __DIR__ . '/../app/model/department.php';
    $newPdo = fn() => new PDO("mysql:host=$host;port=$dbPort;dbname=$dbName;charset=utf8mb4",
        getenv('HRM_TEST_USER') ?: 'root', getenv('HRM_TEST_PASSWORD') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $m1 = new DepartmentModel($newPdo());
    $m2 = new DepartmentModel($newPdo());
    check(!$m1->codeExists(1, 'RACE2') && !$m2->codeExists(1, 'RACE2'), 'Hai kết nối cùng thấy chưa có mã RACE2');
    $row = ['code' => 'RACE2', 'name' => 'Tranh chấp', 'manager_id' => null, 'description' => null];
    check($m1->create(1, $row) !== null, 'INSERT thứ nhất thành công');
    check($m2->create(1, $row) === null, 'INSERT thứ hai bị UNIQUE chặn, model trả null');
    check((int) $pdo->query("SELECT COUNT(*) FROM departments WHERE code='RACE2' AND company_id=1")->fetchColumn() === 1, 'Chỉ một bản ghi RACE2');
    check($m2->create(2, $row) !== null, 'Cùng mã ở công ty khác vẫn tạo được');

    // 13. Phản hồi không lộ cột nhạy cảm
    $item = $hr1->call('GET', $D)[1]['data']['items'][0];
    check(array_keys($item) === ['id', 'code', 'name', 'description', 'manager_id', 'manager_name', 'employee_count'], 'Cấu trúc một dòng danh sách: ' . implode(',', array_keys($item)));

    echo "PASS: $checks kiểm tra department.php thành công.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . "\n");
    $exit = 1;
} finally {
    // Dọn dữ liệu do test tạo để chạy lại được trên cùng DB.
    $pdo->exec('DELETE FROM departments WHERE id NOT IN (11,12,13,14,21,22,23,24)');
    $pdo->exec('UPDATE users SET status = 1 WHERE id IN (1, 2)');
    if ($createdCompany) {
        $pdo->exec('DELETE FROM departments WHERE company_id = 3');
        $pdo->exec('DELETE FROM users WHERE id = 3');
        $pdo->exec('DELETE FROM companies WHERE id = 3');
    }
}
exit($exit ?? 0);
