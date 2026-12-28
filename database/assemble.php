<?php
// Điều phối SQL / Issue #4. Chỉ ghép file do A/B cung cấp, không tạo thay schema của họ.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/sql_guard.php';

$options = getopt('', ['a-schema:', 'b-schema:', 'a-seed:', 'b-seed:', 'out-dir:']);
try {
    $read = static function (string $path): string {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException("Chưa có file đầu vào: $path");
        }
        $text = trim(file_get_contents($path));
        $sql = trim(sql_executable_code($text));
        if ($sql === '') { throw new RuntimeException("File chỉ có chú thích/chưa có SQL: $path"); }
        // Các phần seed chỉ chứa dữ liệu; transaction do file tổng quản lý.
        return $text;
    };
    foreach (['a-schema', 'b-schema', 'a-seed', 'b-seed'] as $key) {
        if (!isset($options[$key]) || !is_string($options[$key])) {
            throw new RuntimeException('Chờ SQL A/B. Dùng: php database/assemble.php --b-schema=... --a-schema=... --b-seed=... --a-seed=... [--out-dir=...]');
        }
    }
    $parts = [];
    foreach (['b-schema', 'a-schema', 'b-seed', 'a-seed'] as $key) { $parts[$key] = $read($options[$key]); }
    $parts['c-schema'] = $read(__DIR__ . '/parts/c_attendances.sql');
    $parts['c-seed'] = $read(__DIR__ . '/parts/c_attendances_seed.sql');
    $parts['leave-schema'] = $read(__DIR__ . '/parts/c_leave.sql');
    $parts['leave-seed'] = $read(__DIR__ . '/parts/c_leave_seed.sql');
    foreach (['b-seed', 'a-seed', 'c-seed', 'leave-seed'] as $key) {
        validate_seed_sql($parts[$key], $key);
    }
    $out = $options['out-dir'] ?? __DIR__;
    if (!is_string($out) || !is_dir($out) || !is_writable($out)) { throw new RuntimeException('Thư mục đầu ra phải có sẵn và ghi được.'); }
    // Kiểm tra cả hai file trước khi ghi; không ghi đè SQL đã có.
    foreach (['schema.sql', 'seed.sql'] as $name) {
        if (is_file("$out/$name") && trim(sql_executable_code(file_get_contents("$out/$name"))) !== '') {
            throw new RuntimeException("$out/$name đã có SQL. Chọn thư mục trống bằng --out-dir và review diff trước khi thay.");
        }
    }
    $schema = "-- SQL tổng: B (tổ chức) -> A (tài khoản) -> C (công và nghỉ phép). Review vòng tham chiếu A/B trước khi import.\nSET NAMES utf8mb4;\n\n";
    foreach (['b-schema', 'a-schema', 'c-schema', 'leave-schema'] as $key) { $schema .= "-- ===== $key =====\n" . $parts[$key] . "\n\n"; }
    $schema = rtrim($schema) . "\n";
    $seed = "-- Chỉ import trên database phát triển trống sau schema.sql.\nSET NAMES utf8mb4;\nSET time_zone = '+07:00';\nSTART TRANSACTION;\n\n";
    foreach (['b-seed', 'a-seed', 'c-seed', 'leave-seed'] as $key) { $seed .= "-- ===== $key =====\n" . $parts[$key] . "\n\n"; }
    $seed .= "COMMIT;\n";
    foreach (['schema.sql'=>$schema, 'seed.sql'=>$seed] as $name=>$text) {
        if (file_put_contents("$out/$name", $text) === false) { throw new RuntimeException("Không ghi được $out/$name"); }
    }
    echo "Đã ghép schema.sql và seed.sql vào $out. Chưa chạy SQL; cần review và import DB trống.\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
