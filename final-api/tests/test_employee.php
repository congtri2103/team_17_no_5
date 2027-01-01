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
        $r = $c->call('GET', "$path?per_page=20&page=$page" . (str_contains($extra, 'status=') ? '' : '&status=1,2') . $extra);
        check($r[0] === 200, 'Lấy trang ' . $page);
        $items = array_merge($items, $r[1]['data']['items']);
        if ($page >= $r[1]['data']['pagination']['total_pages']) { return $items; }
    }
}

$E = '/app/controller/employee.php';
$created = false;
$origManager14 = $pdo->query("SELECT manager_id FROM departments WHERE id = 14")->fetchColumn();
try {
    $hr1 = actor($base, 'hr', 1, 1);
    $hr2 = actor($base, 'hr', 2, 2);

    // 1. Đối chiếu với SQL chung: mỗi công ty 18 nhân viên (17 đang làm + 1 đã nghỉ việc)
    foreach ([[1, $hr1, 101, 118], [2, $hr2, 201, 218]] as [$cid, $hr, $first, $last]) {
        $r = $hr->call('GET', "$E?status=1,2");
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
    foreach (['company_id=2', 'skill=PHP', 'id=201', 'job=1'] as $param) {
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
    $r = $hr1->call('GET', "$E?status=1,2")[1]['data'];
    check($r['pagination'] === ['page' => 1, 'per_page' => 10, 'total' => 18, 'total_pages' => 2] && count($r['items']) === 10, 'Mặc định 10 dòng, 2 trang');
    $r = $hr1->call('GET', "$E?page=2&status=1,2")[1]['data'];
    check(count($r['items']) === 8 && $r['items'][0]['id'] === 108, 'Trang 2 có 8 dòng, bắt đầu từ ID 108');
    $r = $hr1->call('GET', "$E?per_page=20&status=1,2")[1]['data'];
    check(count($r['items']) === 18 && $r['pagination']['total_pages'] === 1, 'per_page=20: một trang');
    check($hr1->call('GET', "$E?page=99")[1]['data']['items'] === [], 'Trang vượt quá: rỗng');
    foreach (['per_page=5', 'per_page=100', 'page=0', 'page=abc', 'per_page=-10'] as $bad) {
        expectStatus($hr1->call('GET', "$E?$bad"), 422, "Phân trang '$bad' bị từ chối");
    }

    // 9. Phương thức và Origin
    foreach (['POST', 'PUT', 'PATCH'] as $method) {
        expectStatus($hr1->call($method, $E, ['name' => 'X']), 405, "$method chưa hỗ trợ");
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

    // 13. Bộ lọc No8 (Issue #41)
    $hr1 = actor($base, 'hr', 1, 1); $hr2 = actor($base, 'hr', 2, 2);
    $ids = fn(array $res): array => array_column($res[1]['data']['items'], 'id');
    $dbIds = fn(string $sql): array => array_map('intval', $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN));
    $q = fn(string $qs, ?Client $c = null): array => ($c ?? $hr1)->call('GET', "$E?per_page=20&$qs");

    // 13.1 Mặc định chỉ "Đang làm"; chọn cả hai hoặc chỉ Đã nghỉ việc
    $r = $hr1->call('GET', "$E?per_page=20");
    check($r[1]['data']['pagination']['total'] === 17 && !in_array(118, $ids($r), true), 'Mặc định chỉ Đang làm (17), không có NV đã nghỉ');
    check($q('status=2')[1]['data']['pagination']['total'] === 1 && $ids($q('status=2')) === [118], 'status=2: chỉ NV đã nghỉ việc');
    check($q('status=1,2')[1]['data']['pagination']['total'] === 18, 'status=1,2: cả hai');
    check($q('status=')[1]['data']['pagination']['total'] === 18, 'status rỗng (không chọn ô nào): không lọc trạng thái');
    foreach (['status=3', 'status=0', 'status=a', 'status=1,,2', 'status=1,3'] as $bad) {
        expectStatus($q($bad), 422, "Trạng thái sai '$bad'");
    }
    check($ids($q('status=1,1,2')) === $ids($q('status=1,2')), 'Giá trị trùng được gộp');

    // 13.2 Phòng ban
    $dev = $dbIds('SELECT id FROM employees WHERE company_id = 1 AND department_id = 11 AND status = 1 ORDER BY id DESC');
    check($ids($q('department_id=11')) === $dev && count($dev) > 0, 'Lọc phòng ban DEV khớp DB');
    check($q('department_id=')[1]['data']['pagination']['total'] === 17, 'department_id rỗng: không lọc');
    foreach (['21', '24', '999999'] as $otherDept) {
        $r = $q("department_id=$otherDept");
        check($r[0] === 200 && $r[1]['data']['items'] === [] && $r[1]['data']['pagination']['total'] === 0, "Phòng ban $otherDept của công ty khác/không tồn tại: rỗng, không lộ dữ liệu");
    }
    foreach (['abc', '0', '-1', '1.5', '11 OR 1=1'] as $bad) {
        expectStatus($q('department_id=' . rawurlencode($bad)), 422, "department_id sai '$bad'");
    }

    // 13.3 Chức danh
    $dbDevs = $dbIds('SELECT id FROM employees WHERE company_id = 1 AND job_title = 1 AND status = 1 ORDER BY id DESC');
    check($ids($q('job_title=1')) === $dbDevs && $dbDevs !== [], 'Lọc chức danh Developer khớp DB');
    foreach (['0', '10', 'x', '99'] as $bad) {
        expectStatus($q("job_title=$bad"), 422, "job_title sai '$bad'");
    }

    // 13.4 Kỹ năng: ít nhất một mã trong danh sách chọn
    $dbPhp = $dbIds("SELECT DISTINCT e.id FROM employees e JOIN employee_skills es ON es.employee_id = e.id WHERE e.company_id = 1 AND e.status = 1 AND es.skill_code = 'PHP' ORDER BY e.id DESC");
    check($ids($q('skills=PHP')) === $dbPhp && $dbPhp !== [], 'Lọc kỹ năng PHP khớp DB');
    $dbEither = $dbIds("SELECT DISTINCT e.id FROM employees e JOIN employee_skills es ON es.employee_id = e.id WHERE e.company_id = 1 AND e.status = 1 AND es.skill_code IN ('PHP','SQL') ORDER BY e.id DESC");
    check($ids($q('skills=PHP,SQL')) === $dbEither && count($dbEither) >= count($dbPhp), 'Nhiều kỹ năng = ít nhất một (OR), không trùng dòng');
    check(count($ids($q('skills=PHP,SQL'))) === count(array_unique($ids($q('skills=PHP,SQL')))), 'Nhân viên có nhiều kỹ năng chọn chỉ xuất hiện một lần');
    check($q('skills=')[1]['data']['pagination']['total'] === 17, 'skills rỗng: không lọc');
    foreach (['NOPE', 'PHP,NOPE', 'php', "PHP'--", 'PHP;DROP', 'A B'] as $bad) {
        expectStatus($q('skills=' . rawurlencode($bad)), 422, "Kỹ năng sai '$bad'");
    }
    expectStatus($hr1->call('GET', "$E?skills[]=PHP"), 422, 'skills dạng mảng bị từ chối');
    expectStatus($q('skills=' . implode(',', array_map(fn($i) => "S$i", range(1, 21)))), 422, 'Quá 20 kỹ năng');

    // 13.5 Tổ hợp bộ lọc + từ khóa + phân trang
    $combo = $dbIds("SELECT DISTINCT e.id FROM employees e JOIN employee_skills es ON es.employee_id = e.id WHERE e.company_id = 1 AND e.department_id = 11 AND e.job_title = 1 AND e.status = 1 AND es.skill_code IN ('PHP','JS') ORDER BY e.id DESC");
    check($ids($q('department_id=11&job_title=1&skills=PHP,JS&status=1')) === $combo, 'Tổ hợp phòng ban + chức danh + kỹ năng + trạng thái khớp DB (' . count($combo) . ' dòng)');
    $r = $q('department_id=11&q=' . rawurlencode('Minh'));
    check($ids($r) === array_values(array_intersect($ids($r), $dev)) && $r[1]['data']['pagination']['total'] === count($ids($r)), 'Từ khóa kết hợp với bộ lọc');
    $r = $hr1->call('GET', "$E?per_page=10&page=2&status=1,2&department_id=11");
    check($r[0] === 200 && $r[1]['data']['pagination']['page'] === 2, 'Phân trang với bộ lọc');
    $r = $q('department_id=14&job_title=1&skills=AWS&status=2');
    check($r[0] === 200 && $r[1]['data']['items'] === [] && $r[1]['data']['pagination']['total_pages'] === 1, 'Tổ hợp không có kết quả: rỗng, total_pages = 1');
    // Số đếm khớp tổng các trang
    $first = $hr1->call('GET', "$E?per_page=10&status=1,2&department_id=11&page=1")[1]['data'];
    $seen = 0;
    for ($p = 1; $p <= $first['pagination']['total_pages']; $p++) {
        $seen += count($hr1->call('GET', "$E?per_page=10&status=1,2&department_id=11&page=$p")[1]['data']['items']);
    }
    check($seen === $first['pagination']['total'], 'Tổng số dòng các trang bằng số đếm');
    // HR2 chỉ thấy công ty mình khi lọc cùng id phòng ban của công ty 1
    $r = $q('department_id=11', $hr2);
    check($r[1]['data']['items'] === [], 'HR2 lọc phòng ban công ty 1: không thấy gì');
    $r = $q('department_id=21&status=1,2', $hr2);
    check($r[0] === 200 && count($ids($r)) > 0 && !array_diff($ids($r), $dbIds('SELECT id FROM employees WHERE company_id = 2')), 'HR2 lọc phòng ban của mình: chỉ nhân viên công ty 2');

    // 13.6 Danh mục cho bộ lọc
    $r = $hr1->call('GET', "$E?resource=filters");
    expectStatus($r, 200, 'Danh mục bộ lọc');
    check(array_column($r[1]['data']['departments'], 'id') === $dbIds('SELECT id FROM departments WHERE company_id = 1 ORDER BY name, id'), 'Phòng ban chỉ của công ty mình');
    check(count($r[1]['data']['skills']) === 11 && count($r[1]['data']['job_titles']) === 9 && array_column($r[1]['data']['statuses'], 'id') === [1, 2], 'Danh mục kỹ năng/chức danh/trạng thái');
    expectStatus($hr1->call('GET', "$E?resource=x"), 422, 'resource lạ');
    expectStatus(actor($base, 'employee', 101, 1)->call('GET', "$E?resource=filters"), 403, 'Nhân viên không đọc danh mục');

    // 14. Xóa nhân viên
    $mk = function (int $id, string $code, int $company = 1, int $dept = 11) use ($pdo): void {
        $pdo->exec("INSERT INTO employees (id, company_id, department_id, code, name, email, gender, job_title, level, contract_type, join_date, status)
                    VALUES ($id, $company, $dept, '$code', 'Tạm $code', '" . strtolower($code) . "@del.test', 1, 1, 1, 1, '2026-01-02', 1)");
    };
    $count = fn(string $sql): int => (int) $pdo->query($sql)->fetchColumn();
    $D = ['id' => 0];

    // 14.1 Xóa được: có kỹ năng, không công/nghỉ phép
    $mk(901, 'DEL1');
    $pdo->exec("INSERT INTO employee_skills (employee_id, skill_code) VALUES (901, 'PHP'), (901, 'SQL')");
    $r = $hr1->call('DELETE', $E, ['id' => 901]);
    expectStatus($r, 200, 'Xóa nhân viên chưa có dữ liệu');
    check($count('SELECT COUNT(*) FROM employees WHERE id = 901') === 0 && $count('SELECT COUNT(*) FROM employee_skills WHERE employee_id = 901') === 0, 'Đã xóa nhân viên và kỹ năng');
    check(!in_array(901, $ids($q('status=1,2')), true), 'Danh sách không còn nhân viên đã xóa');
    expectStatus($hr1->call('DELETE', $E, ['id' => 901]), 404, 'Xóa lại: không tồn tại');

    // 14.2 Có chấm công: bị chặn, đúng thông báo, không đổi gì
    $attBefore = $count('SELECT COUNT(*) FROM attendances WHERE employee_id = 101');
    check($attBefore > 0, 'NV0001 có chấm công trong seed');
    $r = $hr1->call('DELETE', $E, ['id' => 101]);
    expectStatus($r, 409, 'Xóa nhân viên có chấm công');
    check($r[1]['message'] === 'Nhân viên đã có dữ liệu chấm công / nghỉ phép, không thể xóa. Hãy chuyển trạng thái Đã nghỉ việc.', 'Thông báo chặn xóa');
    check($count('SELECT COUNT(*) FROM employees WHERE id = 101') === 1 && $count('SELECT COUNT(*) FROM attendances WHERE employee_id = 101') === $attBefore, 'Bị chặn: dữ liệu giữ nguyên');

    // 14.3 Chỉ có đơn nghỉ phép: bị chặn
    $mk(902, 'DEL2');
    $pdo->exec("INSERT INTO leave_requests (company_id, employee_id, leave_type, start_date, end_date, half_day, days, reason, status)
                VALUES (1, 902, 1, '2026-03-02', '2026-03-03', 0, 2, 'Nghỉ phép', 1)");
    expectStatus($hr1->call('DELETE', $E, ['id' => 902]), 409, 'Xóa nhân viên chỉ có đơn nghỉ phép');
    check($count('SELECT COUNT(*) FROM employees WHERE id = 902') === 1, 'Nhân viên có đơn nghỉ phép còn nguyên');

    // 14.4 Trưởng phòng: gỡ liên kết rồi xóa trong một transaction
    $mk(903, 'DEL3');
    $pdo->exec('UPDATE departments SET manager_id = 903 WHERE id = 14');
    $pdo->exec("INSERT INTO employee_skills (employee_id, skill_code) VALUES (903, 'EN')");
    expectStatus($hr1->call('DELETE', $E, ['id' => 903]), 200, 'Xóa nhân viên đang là trưởng phòng');
    check($pdo->query('SELECT manager_id FROM departments WHERE id = 14')->fetchColumn() === null, 'Trưởng phòng được đặt NULL');
    check($count('SELECT COUNT(*) FROM employees WHERE id = 903') === 0, 'Trưởng phòng đã bị xóa');
    $mgrBefore = $pdo->query('SELECT manager_id FROM departments WHERE id = 11')->fetchColumn();
    $mk(904, 'DEL4');
    expectStatus($hr1->call('DELETE', $E, ['id' => 904]), 200, 'Xóa nhân viên không phải trưởng phòng');
    check($pdo->query('SELECT manager_id FROM departments WHERE id = 11')->fetchColumn() === $mgrBefore, 'Phòng ban khác không bị đổi trưởng phòng');

    // 14.5 Tenant: không xóa được nhân viên công ty khác; ID lạ = 404
    $mk(905, 'DEL5', 2, 21);
    $snap = $count('SELECT COUNT(*) FROM employees');
    foreach ([905, 201, 999999, 0, -1, 'abc', null, [101], 1.5, '905'] as $bad) {
        $r = $hr1->call('DELETE', $E, ['id' => $bad]);
        check($r[0] === 404, 'HR1 xóa ID ' . json_encode($bad) . ' trả ' . $r[0]);
    }
    check($count('SELECT COUNT(*) FROM employees') === $snap && $count('SELECT COUNT(*) FROM employees WHERE id = 905') === 1, 'Không có nhân viên nào (kể cả công ty khác) bị xóa');
    $r = $hr1->call('DELETE', $E, ['id' => 905, 'company_id' => 2]);
    check($r[0] === 404 && $count('SELECT COUNT(*) FROM employees WHERE id = 905') === 1, 'company_id trong body không đổi tenant');
    expectStatus($hr1->call('DELETE', "$E?id=905", ['id' => 905]), 400, 'DELETE kèm tham số URL');
    expectStatus($hr1->call('DELETE', $E, 'a=b', ['Content-Type: application/x-www-form-urlencoded']), 415, 'DELETE không phải JSON');
    expectStatus($hr2->call('DELETE', $E, ['id' => 905]), 200, 'HR2 xóa được nhân viên của chính mình');

    // 14.6 Quyền/CSRF
    $mk(906, 'DEL6');
    expectStatus((new Client($base))->call('DELETE', $E, ['id' => 906]), 401, 'Chưa đăng nhập xóa');
    expectStatus(actor($base, 'admin', 1, null)->call('DELETE', $E, ['id' => 906]), 403, 'Admin xóa');
    expectStatus(actor($base, 'employee', 101, 1)->call('DELETE', $E, ['id' => 906]), 403, 'Nhân viên xóa');
    $noCsrf = actor($base, 'hr', 1, 1);
    expectStatus($noCsrf->call('DELETE', $E, ['id' => 906], [], false), 403, 'Xóa thiếu CSRF');
    $pdo->exec('UPDATE users SET status = 2 WHERE id = 1');
    expectStatus($hr1->call('DELETE', $E, ['id' => 906]), 403, 'HR bị khóa không xóa được');
    $pdo->exec('UPDATE users SET status = 1 WHERE id = 1');
    check($count('SELECT COUNT(*) FROM employees WHERE id = 906') === 1, 'Các lần xóa trái phép không xóa gì');
    $hr1 = actor($base, 'hr', 1, 1);
    expectStatus($hr1->call('DELETE', $E, ['id' => 906]), 200, 'HR hợp lệ xóa được sau khi bị từ chối');
    // Sau khi xóa, nhân viên khác của công ty không bị ảnh hưởng
    check($count('SELECT COUNT(*) FROM employees WHERE company_id = 1 AND id < 900') === 18 && $count('SELECT COUNT(*) FROM employees WHERE company_id = 2 AND id < 900') === 18, 'Số nhân viên seed của hai công ty giữ nguyên');

    // 14.7 Dữ liệu chấm công chen vào sau khi kiểm tra: khóa ngoại là chốt cuối (model trả blocked)
    require_once __DIR__ . '/../app/model/employee.php';
    $mk(907, 'DEL7');
    $pdo2 = new PDO("mysql:host=$host;port=$dbPort;dbname=$dbName;charset=utf8mb4", getenv('HRM_TEST_USER') ?: 'root', getenv('HRM_TEST_PASSWORD') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $model = new EmployeeModel($pdo2);
    check($model->delete(1, 907) === 'deleted' && $model->delete(1, 907) === 'missing' && $model->delete(2, 101) === 'missing', 'Model: deleted / missing / ID công ty khác = missing');
    check($model->delete(1, 101) === 'blocked', 'Model: blocked khi có chấm công');
    echo "PASS: $checks kiểm tra employee.php thành công.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . "\n");
    $exit = 1;
} finally {
    // Dọn dữ liệu do test tạo để chạy lại được trên cùng DB.
    $pdo->exec('UPDATE users SET status = 1 WHERE id IN (1, 2)');
    $pdo->exec('UPDATE departments SET manager_id = NULL WHERE id = 14');
    $pdo->exec('UPDATE departments SET manager_id = ' . (int) $origManager14 . ' WHERE id = 14 AND ' . (int) $origManager14 . ' > 0');
    $pdo->exec('DELETE FROM leave_requests WHERE employee_id >= 900');
    $pdo->exec('DELETE FROM employee_skills WHERE employee_id >= 900');
    $pdo->exec('DELETE FROM employees WHERE id >= 900 AND id < 1000');
    if ($created) {
        $pdo->exec('DELETE FROM employees WHERE company_id = 3');
        $pdo->exec('DELETE FROM departments WHERE company_id = 3');
        $pdo->exec('DELETE FROM users WHERE id = 3');
        $pdo->exec('DELETE FROM companies WHERE id = 3');
    }
}
exit($exit ?? 0);
