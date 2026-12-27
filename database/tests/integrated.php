<?php
// Kiểm tra bản SQL tổng thật A/B/C vừa import; không tạo schema hoặc dùng fixture.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$options = getopt('', ['database:']);
$name = $options['database'] ?? '';
if (!is_string($name) || !preg_match('/\Ahrm17_integrated_test[a-z0-9_]*\z/', $name)) {
    fwrite(STDERR, "Dùng DB test vừa import: php database/tests/integrated.php --database=hrm17_integrated_test\n");
    exit(1);
}
$checks = 0;
function check(bool $ok, string $message): void {
    global $checks;
    if (!$ok) { throw new RuntimeException($message); }
    $checks++;
}
function rejects(PDO $db, string $sql, int $error): void {
    $db->beginTransaction();
    try {
        try { $db->exec($sql); } catch (PDOException $e) {
            check((int)($e->errorInfo[1] ?? 0) === $error, 'Không phải lỗi constraint mong đợi: '.$e->getMessage());
            return;
        }
        throw new RuntimeException('DB chấp nhận dữ liệu đáng lẽ phải chặn: '.$sql);
    } finally {
        if ($db->inTransaction()) { $db->rollBack(); }
    }
}
try {
    date_default_timezone_set('Asia/Ho_Chi_Minh');
    $socket = getenv('HRM_TEST_SOCKET');
    $connection = $socket ? 'unix_socket='.$socket : sprintf('host=%s;port=%d',
        getenv('HRM_TEST_HOST') ?: '127.0.0.1', (int)(getenv('HRM_TEST_PORT') ?: 3306));
    $db = new PDO("mysql:$connection;dbname=$name;charset=utf8mb4",
        getenv('HRM_TEST_USER') ?: 'root', getenv('HRM_TEST_PASSWORD') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $db->exec("SET time_zone = '+07:00'");
    $counts = [];
    foreach (['companies'=>2, 'departments'=>8, 'employees'=>36, 'skills'=>11,
              'employee_skills'=>58, 'admins'=>1, 'users'=>2] as $table=>$expected) {
        $counts[$table] = (int)$db->query("SELECT COUNT(*) FROM $table")->fetchColumn();
        check($counts[$table] === $expected, "Số dòng $table không khớp seed thật");
    }
    $companies = [];
    foreach ($db->query('SELECT * FROM companies') as $company) { $companies[$company['id']] = $company; }
    $admin = $db->query("SELECT * FROM admins WHERE login_id='admin001'")->fetch();
    check($admin !== false && (int)$admin['actived_flag'] === 1
        && password_verify('AdminDemo@123', $admin['password']), 'Tài khoản Admin mẫu không dùng được');
    $hrByCompany = [];
    foreach (['hr1@company1.demo'=>['techviet','HrDemo@123'], 'hr2@company2.demo'=>['novasoft','Hr2Demo@123']] as $email=>$demo) {
        $stmt = $db->prepare('SELECT u.*, c.code FROM users u JOIN companies c ON c.id=u.company_id WHERE u.email=?');
        $stmt->execute([$email]);
        $hr = $stmt->fetch();
        check($hr !== false && $hr['code'] === $demo[0] && (int)$hr['status'] === 1
            && password_verify($demo[1], $hr['password']), "Tài khoản HR không khớp công ty: $email");
        $hrByCompany[$hr['company_id']] = (int)$hr['id'];
    }
    $today = new DateTimeImmutable($db->query('SELECT CURDATE()')->fetchColumn());
    $first = $today->modify('first day of previous month');
    $employees = [];
    $expectedDays = [];
    foreach ($db->query('SELECT * FROM employees') as $employee) {
        $employees[$employee['id']] = $employee;
        if ($employee['password'] !== null) {
            check(password_verify('Demo@12345', $employee['password']), 'Hash mật khẩu NV không khớp seed B');
        }
        if ((int)$employee['status'] !== 1 || $employee['password'] === null) { continue; }
        $company = $companies[$employee['company_id']];
        for ($day = $first; $day < $today; $day = $day->modify('+1 day')) {
            if ($day->format('Y-m-d') >= $employee['join_date']
                && in_array($day->format('N'), explode(',', $company['work_days']), true)) {
                $expectedDays[$employee['id'].'/'.$day->format('Y-m-d')] = true;
            }
        }
    }
    check((int)$db->query('SELECT COUNT(*) FROM employees WHERE password IS NULL')->fetchColumn() === 2,
        'Thiếu hai nhân viên chưa đặt mật khẩu');
    check((int)$db->query('SELECT COUNT(*) FROM employees WHERE status=2')->fetchColumn() === 2,
        'Thiếu hai nhân viên đã nghỉ việc');
    check((int)$db->query('SELECT COUNT(*) FROM departments WHERE manager_id IS NOT NULL')->fetchColumn() === 8,
        'Chưa gắn đủ trưởng phòng');
    check((int)$db->query('SELECT COUNT(*) FROM employees e LEFT JOIN departments d ON d.id=e.department_id AND d.company_id=e.company_id WHERE d.id IS NULL')->fetchColumn() === 0,
        'Nhân viên sai công ty/phòng ban');
    check((int)$db->query('SELECT COUNT(*) FROM departments d LEFT JOIN employees e ON e.id=d.manager_id AND e.company_id=d.company_id WHERE d.manager_id IS NOT NULL AND e.id IS NULL')->fetchColumn() === 0,
        'Trưởng phòng sai công ty');
    $rows = $db->query('SELECT * FROM attendances ORDER BY id')->fetchAll();
    check(count($rows) === count($expectedDays) && count($rows) > 0, 'Thiếu/thừa ngày công so với lịch và nhân viên thật');
    $cases = ['late'=>0, 'early'=>0, 'missing'=>0, 'normal'=>0];
    $perCompany = [];
    foreach ($rows as $row) {
        $key = $row['employee_id'].'/'.$row['work_date'];
        check(isset($expectedDays[$key]), 'Công trùng ngày, ngoài lịch, chưa đặt mật khẩu hoặc đã nghỉ');
        unset($expectedDays[$key]);
        $employee = $employees[$row['employee_id']];
        check((int)$employee['company_id'] === (int)$row['company_id'], 'Công gắn sai công ty');
        $company = $companies[$row['company_id']];
        $start = new DateTimeImmutable($row['work_date'].' '.$company['work_start']);
        $end = new DateTimeImmutable($row['work_date'].' '.$company['work_end']);
        $in = new DateTimeImmutable($row['check_in']);
        $out = $row['check_out'] !== null ? new DateTimeImmutable($row['check_out']) : null;
        check($in->format('Y-m-d') === $row['work_date']
            && ($out === null || ($out >= $in && $out->format('Y-m-d') === $row['work_date'])), 'Giờ công sai ngày/thứ tự');
        $late = $in > $start->modify('+'.(int)$company['late_grace_minutes'].' minutes')
            ? max(0, (int)(($in->getTimestamp()-$start->getTimestamp())/60)) : 0;
        $early = $out ? max(0, (int)(($end->getTimestamp()-$out->getTimestamp())/60)) : 0;
        $seconds = $out ? $out->getTimestamp()-$in->getTimestamp() : 0;
        if ($out && $company['break_start'] !== null && $company['break_end'] !== null) {
            $breakStart = new DateTimeImmutable($row['work_date'].' '.$company['break_start']);
            $breakEnd = new DateTimeImmutable($row['work_date'].' '.$company['break_end']);
            $seconds -= max(0, min($out->getTimestamp(),$breakEnd->getTimestamp())-max($in->getTimestamp(),$breakStart->getTimestamp()));
        }
        check((int)$row['late_minutes'] === $late && (int)$row['early_minutes'] === $early
            && (int)$row['work_minutes'] === max(0, (int)($seconds/60)), 'Phút công không khớp lịch/nghỉ trưa thực');
        $cases['late'] += $late > 0;
        $cases['early'] += $early > 0;
        $cases['missing'] += $out === null;
        $cases['normal'] += $out !== null && $late === 0 && $early === 0;
        $perCompany[$company['code']] = ($perCompany[$company['code']] ?? 0) + 1;
    }
    check($expectedDays === [], 'Còn thiếu ngày công');
    check(count($perCompany) === 2 && min($cases) > 0, 'Thiếu công ty hoặc trường hợp công mẫu');

    // Probe constraint trong transaction rồi rollback, không sửa seed lưu lại.
    $sample = $rows[0];
    $id = (int)$sample['id'];
    $companyId = (int)$sample['company_id'];
    $otherId = (int)array_values(array_filter(array_keys($companies), static fn($value) => (int)$value !== $companyId))[0];
    foreach ([$companyId, $otherId] as $cid) {
        check((int)$db->query("SELECT COUNT(DISTINCT status) FROM leave_requests WHERE company_id=$cid")->fetchColumn() === 4, 'Thiếu trạng thái nghỉ');
    }
    rejects($db, "UPDATE leave_requests SET company_id=$otherId WHERE company_id=$companyId AND status=1", 1452);
    rejects($db, "UPDATE leave_requests SET approved_by={$hrByCompany[$otherId]} WHERE company_id=$companyId AND status=2", 1452);
    rejects($db, "UPDATE attendances SET company_id=$otherId WHERE id=$id", 1452);
    rejects($db, "UPDATE attendances SET edited_by={$hrByCompany[$otherId]}, edited_reason='test' WHERE id=$id", 1452);
    $constraintError = str_contains($db->getAttribute(PDO::ATTR_SERVER_VERSION), 'MariaDB') ? 4025 : 3819;
    rejects($db, "UPDATE attendances SET edited_by={$hrByCompany[$companyId]}, edited_reason='' WHERE id=$id", $constraintError);
    rejects($db, "UPDATE attendances SET check_out=DATE_ADD(check_in, INTERVAL 1 DAY) WHERE id=$id", $constraintError);
    rejects($db, "INSERT INTO attendances (company_id,employee_id,work_date,check_in) SELECT company_id,employee_id,work_date,check_in FROM attendances WHERE id=$id", 1062);
    $db->beginTransaction();
    try {
        check($db->exec("UPDATE attendances SET edited_by={$hrByCompany[$companyId]}, edited_reason='test rollback' WHERE id=$id") === 1,
            'Khóa ghép không chấp nhận HR cùng công ty');
    } finally { $db->rollBack(); }
    check($db->query("SELECT * FROM attendances WHERE id=$id")->fetch() === $sample, 'Probe làm thay đổi dữ liệu mẫu');
    echo json_encode(['database'=>$name, 'server'=>$db->getAttribute(PDO::ATTR_SERVER_VERSION), 'php'=>PHP_VERSION,
        'checks'=>$checks, 'counts'=>$counts, 'attendances'=>count($rows), 'per_company'=>$perCompany,
        'cases'=>$cases, 'from'=>$first->format('Y-m-d'), 'through'=>$today->modify('-1 day')->format('Y-m-d')],
        JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)."\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage()."\n");
    exit(1);
}
