<?php
// Tiến trình con của test_employee_form.php: tạo nhân viên mã tự sinh bằng kết nối DB riêng,
// để thử tranh chấp mã thật giữa nhiều tiến trình. Không nằm trong luồng chạy thật.
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || $argc < 3 || !preg_match('/\Ahrm17_b_test[a-z0-9_]*\z/', $argv[1])) { exit(1); }
require_once __DIR__ . '/../app/model/employee_form.php';
$pdo = new PDO("mysql:host=" . (getenv('HRM_TEST_HOST') ?: '127.0.0.1') . ";port=" . (int) (getenv('HRM_TEST_PORT') ?: 3306) . ";dbname={$argv[1]};charset=utf8mb4",
    getenv('HRM_TEST_USER') ?: 'root', getenv('HRM_TEST_PASSWORD') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$model = new EmployeeFormModel($pdo);
$n = (int) $argv[2];
try {
    $r = $model->create(1, [
        'code' => '', 'name' => "Song song $n", 'email' => "worker$n@t41.test", 'phone' => null, 'birthday' => null, 'gender' => 1,
        'department_id' => 11, 'job_title' => 1, 'level' => 1, 'contract_type' => 1, 'join_date' => '2026-01-02',
        'leave_days_per_year' => 12.0, 'skills' => ['PHP'],
    ], bin2hex(random_bytes(32)), date('Y-m-d H:i:s', time() + 3600), '');
    echo json_encode(['ok' => true, 'code' => $r['code']]);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => get_class($e) . ': ' . $e->getMessage()]);
}
