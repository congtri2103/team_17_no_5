<?php
// Kiểm thử HTTP cho employee.php (Issue #17) trên SQL tổng thật (database/schema.sql + seed.sql).
// Chuẩn bị: DB mới tên bắt đầu hrm17_b_test, đã import schema.sql rồi seed.sql. Chạy từ final-api:
//   php tests/test_employee.php --database=hrm17_b_test
// Script tự bật php -S với employee_router.php, tạo dữ liệu tạm rồi dọn lại.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$options = getopt('', ['database:']);
$dbName = $options['database'] ?? '';
if (!is_string($dbName) || !preg_match('/\Ahrm17_b_test[a-z0-9_]*\z/', $dbName)) {
    fwrite(STDERR, "Dùng DB test đã import SQL tổng: php tests/test_employee.php --database=hrm17_b_test\n");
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
foreach (['departments' => 8, 'employees' => 36, 'users' => 2, 'employee_skills' => 58] as $table => $expected) {
    $n = (int) $pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    if ($n !== $expected) {
        fwrite(STDERR, "Bảng $table có $n dòng, kỳ vọng $expected: hãy dùng DB mới import schema.sql + seed.sql.\n");
        exit(1);
    }
}

require_once __DIR__ . '/../app/common/define.php';

// --- Máy chủ PHP tạm ---
$sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
$port = (int) substr(strrchr(stream_socket_get_name($sock, false), ':'), 1);
fclose($sock);
$base = "http://127.0.0.1:$port";
$env = array_merge(getenv(), ['HRM_TEST_DB' => $dbName]);
$log = sys_get_temp_dir() . '/hrm_emp_srv.log';
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/employee_router.php'],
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
        curl_close($ch);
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
/** Tất cả trang của danh sách (per_page=20) gộp lại. */
function allItems(Client $c, string $path, string $extra = ''): array
{
    $items = [];
    for ($page = 1;; $page++) {
        $r = $c->call('GET', "$path?per_page=20&page=$page$extra");
        check($r[0] === 200, 'Lấy trang ' . $page);
        $items = array_merge($items, $r[1]['data']['items']);
        if ($page >= $r[1]['data']['pagination']['total_pages']) { return $items; }
    }
}

$E = '/app/controller/employee.php';
$created = false;
try {
    $hr1 = actor($base, 'hr', 1, 1);
    $hr2 = actor($base, 'hr', 2, 2);

    // 1. Đối chiếu với SQL chung: mỗi công ty 18 nhân viên (17 đang làm + 1 đã nghỉ việc)
    foreach ([[1, $hr1, 101, 118], [2, $hr2, 201, 218]] as [$cid, $hr, $first, $last]) {
        $r = $hr->call('GET', $E);
        expectStatus($r, 200, "HR$cid xem danh sách");
        $dbTotal = (int) $pdo->query("SELECT COUNT(*) FROM employees WHERE company_id = $cid")->fetchColumn();
        check($r[1]['data']['pagination']['total'] === $dbTotal && $dbTotal === 18, "HR$cid: tổng khớp DB (18)");
        $items = allItems($hr, $E);
        check(count($items) === 18, "HR$cid: gộp các trang đủ 18");
        check(array_column($items, 'id') === range($last, $first), "HR$cid: ID giảm dần $last..$first");
        $dbIds = array_map('intval', $pdo->query("SELECT id FROM employees WHERE company_id = $cid")->fetchAll(PDO::FETCH_COLUMN));
        check(!array_diff(array_column($items, 'id'), $dbIds), "HR$cid: không có nhân viên công ty khác");
        $working = count(array_filter($items, fn($i) => $i['status'] === 1));
        check($working === 17 && count($items) - $working === 1, "HR$cid: 17 đang làm, 1 đã nghỉ việc");
        $skillTotal = array_sum(array_map(fn($i) => count($i['skills']), $items));
        $dbSkills = (int) $pdo->query("SELECT COUNT(*) FROM employee_skills es JOIN employees e ON e.id = es.employee_id WHERE e.company_id = $cid")->fetchColumn();
        check($skillTotal === $dbSkills, "HR$cid: tổng số kỹ năng khớp employee_skills ($dbSkills)");
    }

    // 2. Từng dòng khớp DB, nhãn danh mục đúng, phòng ban đúng công ty
    $rows = $pdo->query('SELECT e.*, d.name AS dname, d.company_id AS dcid FROM employees e JOIN departments d ON d.id = e.department_id ORDER BY e.id')->fetchAll();
    foreach ([[1, $hr1], [2, $hr2]] as [$cid, $hr]) {
        $byId = [];
        foreach (allItems($hr, $E) as $item) { $byId[$item['id']] = $item; }
        foreach ($rows as $row) {
            if ((int) $row['company_id'] !== $cid) { continue; }
            $it = $byId[(int) $row['id']];
            $label = "{$row['code']} công ty $cid";
            check($it['code'] === $row['code'] && $it['name'] === $row['name'], "$label: mã và tên");
            check((int) $row['dcid'] === $cid && $it['department_name'] === $row['dname'] && $it['department_id'] === (int) $row['department_id'], "$label: phòng ban đúng công ty");
            check($it['job_title_label'] === JOB_TITLES[(int) $row['job_title']] && $it['level_label'] === LEVELS[(int) $row['level']]
                && $it['contract_label'] === CONTRACT_TYPES[(int) $row['contract_type']], "$label: nhãn chức danh/cấp bậc/hợp đồng");
            check($it['join_date'] === $row['join_date'], "$label: ngày vào làm");
            check($it['status'] === (int) $row['status'] && $it['status_label'] === EMPLOYEE_STATUSES[(int) $row['status']], "$label: trạng thái");
        }
    }
    check(JOB_TITLES[1] === 'Developer' && JOB_TITLES[9] === 'Khác' && LEVELS[1] === 'Intern' && LEVELS[7] === 'Manager'
        && CONTRACT_TYPES[1] === 'Thử việc' && CONTRACT_TYPES[4] === 'Freelance' && count(JOB_TITLES) === 9 && count(LEVELS) === 7, 'Danh mục đúng đặc tả');
    check(catalog_label(JOB_TITLES, 99) === '—' && catalog_label(LEVELS, '1') === '—' && catalog_label(LEVELS, null) === '—', 'Mã lạ hiển thị "—"');

    // 3. Kỹ năng: tên theo sort_order, khớp seed
    $nv1 = array_values(array_filter(allItems($hr1, $E), fn($i) => $i['code'] === 'NV0001'))[0];
    $expectSkills = $pdo->query("SELECT s.name FROM employee_skills es JOIN skills s ON s.code = es.skill_code WHERE es.employee_id = 101 ORDER BY s.sort_order")->fetchAll(PDO::FETCH_COLUMN);
    check($nv1['skills'] === $expectSkills && $expectSkills !== [], 'Kỹ năng của NV0001 đúng thứ tự: ' . implode(',', $expectSkills));

    // 4. Hai nhân viên đặc biệt vẫn có trong danh sách
    $items1 = allItems($hr1, $E);
    $nv17 = array_values(array_filter($items1, fn($i) => $i['code'] === 'NV0017'))[0] ?? null;
    $nv18 = array_values(array_filter($items1, fn($i) => $i['code'] === 'NV0018'))[0] ?? null;
    check($nv17 !== null && $nv17['status_label'] === 'Đang làm', 'NV0017 (chưa đặt mật khẩu) vẫn có trong danh sách, đang làm');
    check($nv18 !== null && $nv18['status_label'] === 'Đã nghỉ việc', 'NV0018 hiển thị Đã nghỉ việc');

    // 5. Không lộ cột nhạy cảm: kiểm tra chính xác danh sách khóa
    $allowed = ['id', 'code', 'name', 'department_id', 'department_name', 'job_title', 'job_title_label', 'level', 'level_label',
        'contract_type', 'contract_label', 'skills', 'join_date', 'status', 'status_label'];
    foreach ($items1 as $it) { check(array_keys($it) === $allowed, 'Khóa của một dòng: ' . implode(',', array_keys($it))); }
    $raw = json_encode($hr1->call('GET', "$E?per_page=20")[1]);
    foreach (['password', 'token', 'last_login', '$2y$', '@example.com', 'phone', 'birthday', 'avatar'] as $secret) {
        check(stripos($raw, $secret) === false, "Phản hồi không chứa '$secret'");
    }

    // 6. Tenant: email và mã trùng giữa hai công ty không lẫn
    $shared1 = array_values(array_filter(allItems($hr1, $E, '&q=' . rawurlencode('minh.pham@example.com')), fn($i) => true));
    $shared2 = array_values(array_filter(allItems($hr2, $E, '&q=' . rawurlencode('minh.pham@example.com')), fn($i) => true));
    check(count($shared1) === 1 && $shared1[0]['id'] === 101 && count($shared2) === 1 && $shared2[0]['id'] === 204, 'Email dùng chung ở hai công ty: mỗi HR chỉ thấy nhân viên của mình');
    $nv0001 = allItems($hr2, $E, '&q=NV0001');
    check(count($nv0001) === 1 && $nv0001[0]['id'] === 201, 'Mã NV0001 trùng giữa hai công ty: HR2 chỉ thấy 201');
    foreach (['company_id=2', 'department_id=11', 'status=1', 'skill=PHP', 'id=201', 'job_title=1'] as $param) {
        expectStatus($hr1->call('GET', "$E?$param"), 422, "Tham số '$param' bị từ chối");
    }

    // 7. Tìm kiếm
    $r = $hr1->call('GET', "$E?q=" . rawurlencode('Phạm Thị Minh'));
    check(array_column($r[1]['data']['items'], 'id') === [101], 'Tìm theo tên');
    check(array_column($hr1->call('GET', "$E?q=nv0017")[1]['data']['items'], 'code') === ['NV0017'], 'Tìm theo mã (không phân biệt hoa thường)');
    $email = (string) $pdo->query('SELECT email FROM employees WHERE id = 102')->fetchColumn();
    check(array_column($hr1->call('GET', "$E?q=" . rawurlencode($email))[1]['data']['items'], 'id') === [102], 'Tìm theo email');
    $phone = (string) $pdo->query('SELECT phone FROM employees WHERE id = 103')->fetchColumn();
    check(array_column($hr1->call('GET', "$E?q=" . rawurlencode($phone))[1]['data']['items'], 'id') === [103], 'Tìm theo số điện thoại');
    foreach (['%', '_'] as $wild) {
        check($hr1->call('GET', "$E?q=" . rawurlencode($wild))[1]['data']['pagination']['total'] === 0, "Ký tự $wild không phải ký tự đại diện");
    }
    check($hr1->call('GET', "$E?q=zzzkhongco")[1]['data']['items'] === [], 'Không khớp: danh sách rỗng');
    expectStatus($hr1->call('GET', "$E?q=" . str_repeat('a', 101)), 422, 'Từ khóa quá 100 ký tự');

    // 8. Phân trang
    $r = $hr1->call('GET', $E)[1]['data'];
    check($r['pagination'] === ['page' => 1, 'per_page' => 10, 'total' => 18, 'total_pages' => 2] && count($r['items']) === 10, 'Mặc định 10 dòng, 2 trang');
    $r = $hr1->call('GET', "$E?page=2")[1]['data'];
    check(count($r['items']) === 8 && $r['items'][0]['id'] === 108, 'Trang 2 có 8 dòng, bắt đầu từ ID 108');
    $r = $hr1->call('GET', "$E?per_page=20")[1]['data'];
    check(count($r['items']) === 18 && $r['pagination']['total_pages'] === 1, 'per_page=20: một trang');
    check($hr1->call('GET', "$E?page=99")[1]['data']['items'] === [], 'Trang vượt quá: rỗng');
    foreach (['per_page=5', 'per_page=100', 'page=0', 'page=abc', 'per_page=-10'] as $bad) {
        expectStatus($hr1->call('GET', "$E?$bad"), 422, "Phân trang '$bad' bị từ chối");
    }

    // 9. Phương thức và Origin
    foreach (['POST', 'PUT', 'DELETE'] as $method) {
        expectStatus($hr1->call($method, $E, $method === 'DELETE' ? null : ['name' => 'X']), 405, "$method chưa hỗ trợ ở T2");
    }
    expectStatus($hr1->call('GET', $E, null, ['Origin: http://evil.test']), 403, 'Origin lạ');

    // 10. Phân quyền
    expectStatus((new Client($base))->call('GET', $E), 401, 'Chưa đăng nhập');
    expectStatus(actor($base, 'admin', 1, null)->call('GET', $E), 403, 'Admin');
    expectStatus(actor($base, 'employee', 101, 1)->call('GET', $E), 403, 'Nhân viên');
    expectStatus(actor($base, 'hr', 1, 2)->call('GET', $E), 403, 'Session HR sai company_id');
    expectStatus(actor($base, 'hr', 999, 1)->call('GET', $E), 403, 'Session HR không tồn tại');
    // Tài khoản bị khóa không giữ quyền nhờ session cũ: session tạo trước, khóa sau.
    $pdo->exec('UPDATE users SET status = 2 WHERE id = 2');
    expectStatus($hr2->call('GET', $E), 403, 'HR bị khóa mất quyền ở request kế tiếp (session cũ)');
    $pdo->exec('UPDATE users SET status = 0 WHERE id = 2');
    expectStatus(actor($base, 'hr', 2, 2)->call('GET', $E), 403, 'HR chưa kích hoạt');
    $pdo->exec('UPDATE users SET status = 1 WHERE id = 2');
    expectStatus(actor($base, 'hr', 2, 2)->call('GET', $E), 200, 'HR được mở khóa dùng lại được');
    expectStatus(actor($base, 'hr', 1, 1)->call('GET', $E), 200, 'HR1 vẫn bình thường');

    // 11. Công ty không có nhân viên: danh sách rỗng, không lỗi
    $pdo->exec("INSERT INTO companies (id, code, name) VALUES (3, 'emptyco', 'Công ty trống')");
    $pdo->exec("INSERT INTO users (id, email, password, name, status, company_id) VALUES (3, 'hr3@company3.demo', 'x', 'HR 3', 1, 3)");
    $created = true;
    $r = actor($base, 'hr', 3, 3)->call('GET', $E);
    check($r[0] === 200 && $r[1]['data']['items'] === [] && $r[1]['data']['pagination']['total'] === 0 && $r[1]['data']['pagination']['total_pages'] === 1, 'Công ty trống: danh sách rỗng');

    // 12. Nhân viên chưa có kỹ năng: skills là mảng rỗng, không lỗi
    $pdo->exec("INSERT INTO departments (id, company_id, code, name) VALUES (31, 3, 'X', 'Phòng X')");
    $pdo->exec("INSERT INTO employees (id, company_id, department_id, code, name, email, gender, job_title, level, contract_type, join_date, status)
                VALUES (301, 3, 31, 'NV9', 'Không kỹ năng', 'k@x.test', 1, 9, 7, 4, '2026-01-02', 1)");
    $one = actor($base, 'hr', 3, 3)->call('GET', $E)[1]['data']['items'];
    check(count($one) === 1 && $one[0]['skills'] === [] && $one[0]['job_title_label'] === 'Khác' && $one[0]['level_label'] === 'Manager' && $one[0]['contract_label'] === 'Freelance', 'Nhân viên không kỹ năng, nhãn mã cuối danh mục');

    echo "PASS: $checks kiểm tra employee.php thành công.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . "\n");
    $exit = 1;
} finally {
    // Dọn dữ liệu do test tạo để chạy lại được trên cùng DB.
    $pdo->exec('UPDATE users SET status = 1 WHERE id IN (1, 2)');
    if ($created) {
        $pdo->exec('DELETE FROM employees WHERE company_id = 3');
        $pdo->exec('DELETE FROM departments WHERE company_id = 3');
        $pdo->exec('DELETE FROM users WHERE id = 3');
        $pdo->exec('DELETE FROM companies WHERE id = 3');
    }
}
exit($exit ?? 0);
