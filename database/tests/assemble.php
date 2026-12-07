<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/sql_guard.php';

$checks = 0;
$temporary = sys_get_temp_dir() . '/hrm17-assemble-' . bin2hex(random_bytes(8));
function check(bool $condition, string $message): void {
    global $checks;
    if (!$condition) { throw new RuntimeException($message); }
    $checks++;
}
try {
    $accepted = [
        "INSERT INTO notes VALUES ('CREATE account', 'BEGIN work', 'COMMIT; ROLLBACK', 'ALTER DROP TRUNCATE');",
        <<<'SQL'
INSERT INTO notes VALUES ('it\'s CREATE; account', 'it''s BEGIN; work', "DROP TABLE ignored");
SQL,
        "# CREATE TABLE ignored; COMMIT\n-- BEGIN; ROLLBACK\n/* DROP TABLE ignored; */\nINSERT INTO notes VALUES ('# -- /* COMMIT */');",
        'CREATE /* comment */ TEMPORARY TABLE offsets (n INT); DROP TEMPORARY TABLE offsets;',
        "INSERT INTO `BEGIN` (`COMMIT`) VALUES ('DROP');",
        "SELECT 1--2; # COMMIT\nINSERT INTO notes VALUES ('-- CREATE');",
        <<<'SQL'
SELECT 1 AS `path\`;
SQL,
        <<<'SQL'
SELECT 1 AS `path\``suffix`;
SQL,
    ];
    foreach ($accepted as $sql) { validate_seed_sql($sql, 'test-seed'); check(true, 'Seed hợp lệ'); }
    foreach ([
        'CREATE TABLE unwanted(id INT);', 'ALTER TABLE notes ADD x INT;',
        'DROP TABLE notes;', 'TRUNCATE TABLE notes;', 'START TRANSACTION;',
        'BEGIN;', 'COMMIT;', 'ROLLBACK;',
        "INSERT INTO notes VALUES ('CREATE; BEGIN'); COMMIT;",
        'CREATE TEMPORARY TABLE offsets(n INT); DROP TABLE notes;',
        '/*!80000 COMMIT */;', '/*M!100100 DROP TABLE notes */;',
        "\xEF\xBB\xBF# comment\nSTART /* comment */ TRANSACTION;",
        <<<'SQL'
SELECT 1 AS `path\`; COMMIT;
SQL,
    ] as $sql) {
        $blocked = false;
        try { validate_seed_sql($sql, 'test-seed'); } catch (RuntimeException $e) { $blocked = true; }
        check($blocked, 'Không chặn SQL thật: '.$sql);
    }
    check(trim(sql_executable_code("# COMMIT\n-- DROP\n/* BEGIN */")) === '', 'Comment-only chưa được bỏ qua');
    check(str_contains(sql_executable_code('SELECT 1--2;'), '1--2'), 'MySQL -- không có whitespace bị hiểu nhầm');
    foreach (["INSERT INTO notes VALUES ('chưa đóng);", '/* chưa đóng'] as $sql) {
        $blocked = false;
        try { sql_executable_code($sql); } catch (RuntimeException $e) { $blocked = true; }
        check($blocked, 'Không chặn SQL chưa đóng quote/comment');
    }

    // Regression qua CLI thật: dữ liệu không bị sửa khi dùng để ghép.
    mkdir($temporary);
    $files = [
        'b-schema' => 'CREATE TABLE notes(value TEXT);',
        'a-schema' => 'CREATE TABLE accounts(id INT);',
        'b-seed' => $accepted[0] . "\n# COMMIT trong comment\n",
        'a-seed' => "INSERT INTO notes VALUES ('BEGIN work');",
    ];
    $command = [PHP_BINARY, dirname(__DIR__).'/assemble.php'];
    foreach ($files as $key=>$sql) {
        $path = "$temporary/$key.sql";
        file_put_contents($path, $sql);
        $command[] = "--$key=$path";
    }
    $run = static function (string $out) use ($command): array {
        mkdir($out);
        $process = proc_open([...$command, '--out-dir='.$out], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes);
        if (!is_resource($process)) { throw new RuntimeException('Không chạy được CLI test'); }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
        return [proc_close($process), $stdout, $stderr];
    };
    [$status, , $stderr] = $run("$temporary/valid");
    check($status === 0, 'CLI từ chối seed chứa keyword trong dữ liệu: '.$stderr);
    $generated = file_get_contents("$temporary/valid/seed.sql");
    check(str_contains($generated, $files['b-seed']), 'Công cụ ghép đã sửa dữ liệu/comment đầu vào');
    foreach ([
        'blocked'=>'COMMIT;',
        'executable'=>'/*!80000 COMMIT */;',
        'comment-only'=>"# CREATE\n-- BEGIN\n/* COMMIT */",
    ] as $name=>$sql) {
        file_put_contents("$temporary/a-seed.sql", $sql);
        [$status] = $run("$temporary/$name");
        check($status === 1, 'CLI không chặn '.$name);
        check(!is_file("$temporary/$name/schema.sql") && !is_file("$temporary/$name/seed.sql"), 'CLI đã ghi output dù input lỗi');
    }
    echo "PASS: $checks kiểm tra SQL guard và CLI assemble.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: '.$e->getMessage()."\n");
    exit(1);
} finally {
    if (is_dir($temporary)) {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) { $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname()); }
        rmdir($temporary);
    }
}
