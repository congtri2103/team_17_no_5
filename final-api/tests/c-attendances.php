<?php
// Chỉ chạy trong DB kiểm thử riêng/trống. Fixture không thay SQL A/B.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$options = getopt('', ['database:']);
$name = $options['database'] ?? '';
if (!is_string($name) || !preg_match('/\Ahrm17_c_test[a-z0-9_]*\z/', $name)) {
    fwrite(STDERR, "Chọn database kiểm thử trống: php tests/c-attendances.php --database=hrm17_c_test\n");
    exit(1);
}
$count = 0;
function verify(bool $value, string $message): void {
    global $count;
    if (!$value) { throw new RuntimeException($message); }
    $count++;
}
function rejects(PDO $db, string $sql): void {
    try { $db->exec($sql); } catch (PDOException $e) {
        verify(in_array((int)($e->errorInfo[1] ?? 0), [1062,1452,3819,4025], true), 'Không phải lỗi constraint mong đợi');
        return;
    }
    throw new RuntimeException('Database chấp nhận dữ liệu đáng lẽ phải chặn.');
}
try {
    $db = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        getenv('HRM_TEST_HOST') ?: '127.0.0.1', (int)(getenv('HRM_TEST_PORT') ?: 3306), $name),
        getenv('HRM_TEST_USER') ?: 'root', getenv('HRM_TEST_PASSWORD') ?: '',
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    if ($db->query('SHOW TABLES')->fetch()) { throw new RuntimeException('DB đã có bảng: dừng để giữ dữ liệu.'); }
    $root = dirname(__DIR__, 2);
    foreach (['b_schema.sql','a_schema.sql'] as $file) { $db->exec(file_get_contents(__DIR__.'/fixtures/'.$file)); }
    $db->exec(file_get_contents($root.'/database/parts/c_attendances.sql'));
    $db->exec(file_get_contents(__DIR__.'/fixtures/b_seed.sql'));
    $db->exec(file_get_contents(__DIR__.'/fixtures/a_seed.sql'));
    $seed = file_get_contents($root.'/database/parts/c_attendances_seed.sql');
    $db->beginTransaction();
    $db->exec($seed);
    $db->commit();
    $rows = $db->query('SELECT a.*, c.work_start, c.work_end, c.break_start, c.break_end,
        c.late_grace_minutes, c.work_days, e.status, e.password, e.join_date
        FROM attendances a JOIN companies c ON c.id=a.company_id
        JOIN employees e ON e.id=a.employee_id ORDER BY a.id')->fetchAll();
    verify(count($rows)>100, 'Thiếu công mẫu');
    verify(count(array_unique(array_column($rows,'company_id')))===2, 'Chưa có hai công ty');
    $cases = ['late'=>0,'early'=>0,'missing'=>0,'normal'=>0];
    $today = $db->query('SELECT CURDATE()')->fetchColumn();
    foreach ($rows as $row) {
        $start = new DateTimeImmutable($row['work_date'].' '.$row['work_start']);
        $end = new DateTimeImmutable($row['work_date'].' '.$row['work_end']);
        $in = new DateTimeImmutable($row['check_in']);
        $out = $row['check_out'] ? new DateTimeImmutable($row['check_out']) : null;
        $late = $in > $start->modify('+'.(int)$row['late_grace_minutes'].' minutes')
            ? (int)floor(($in->getTimestamp()-$start->getTimestamp())/60) : 0;
        $early = $out ? max(0,(int)floor(($end->getTimestamp()-$out->getTimestamp())/60)) : 0;
        $work = 0;
        if ($out) {
            $seconds = $out->getTimestamp()-$in->getTimestamp();
            if ($row['break_start'] !== null && $row['break_end'] !== null) {
                $breakStart = new DateTimeImmutable($row['work_date'].' '.$row['break_start']);
                $breakEnd = new DateTimeImmutable($row['work_date'].' '.$row['break_end']);
                $seconds -= max(0,min($out->getTimestamp(),$breakEnd->getTimestamp())-max($in->getTimestamp(),$breakStart->getTimestamp()));
            }
            $work = max(0,(int)floor($seconds/60));
        }
        verify((int)$row['late_minutes']===$late && (int)$row['early_minutes']===$early && (int)$row['work_minutes']===$work, 'Tính công không khớp cấu hình');
        verify(in_array((int)$in->format('N'),array_map('intval',explode(',',$row['work_days'])),true), 'Seed ngày ngoài lịch làm');
        verify($row['work_date'] < $today && $row['work_date'] >= $row['join_date'], 'Seed tương lai/trước ngày vào làm');
        verify((int)$row['status']===1 && $row['password']!==null, 'Seed cho NV đã nghỉ/chưa đặt mật khẩu');
        if ($late) $cases['late']++;
        if ($early) $cases['early']++;
        if (!$out) $cases['missing']++;
        if ($out && !$late && !$early) $cases['normal']++;
    }
    foreach ($cases as $value) verify($value>0,'Thiếu loại công mẫu');
    rejects($db, "INSERT INTO attendances(company_id,employee_id,work_date,check_in) VALUES(42,101,'2020-01-01','2020-01-01 08:30')");
    rejects($db, 'INSERT INTO attendances(company_id,employee_id,work_date,check_in) SELECT company_id,employee_id,work_date,check_in FROM attendances LIMIT 1');
    $id = (int)$db->query('SELECT MIN(id) FROM attendances WHERE company_id=31')->fetchColumn();
    rejects($db, "UPDATE attendances SET edited_by=601,edited_reason='Test' WHERE id=$id");
    rejects($db, "UPDATE attendances SET edited_by=501,edited_reason=NULL WHERE id=$id");
    rejects($db, "UPDATE attendances SET check_out=DATE_ADD(check_in,INTERVAL 1 DAY) WHERE id=$id");
    $db->beginTransaction();
    try { $db->exec($seed); throw new RuntimeException('Import lại không báo trùng'); }
    catch (PDOException $e) { verify((int)$e->errorInfo[1]===1062,'Import lại phải lỗi trùng'); }
    finally { $db->rollBack(); }
    verify((int)$db->query('SELECT COUNT(*) FROM attendances')->fetchColumn()===count($rows),'Import lỗi đã thay đổi dữ liệu cũ');
    echo 'PASS: '.$count.' kiểm tra, '.count($rows).' bản ghi, cases='.json_encode($cases)."\n";
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    fwrite(STDERR, 'FAIL: '.$e->getMessage()."\n");
    exit(1);
}
