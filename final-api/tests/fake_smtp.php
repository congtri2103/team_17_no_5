<?php
// SMTP giả chỉ để kiểm thử (không mã hóa, nghe 127.0.0.1): ghi mỗi thư nhận được thành một dòng JSON.
// Dùng: php tests/fake_smtp.php <cổng> <tệp-ghi>. Không nằm trong luồng chạy thật.
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || $argc < 3) { exit(1); }
$server = stream_socket_server('tcp://127.0.0.1:' . (int) $argv[1], $errno, $errstr);
if ($server === false) { fwrite(STDERR, "$errstr\n"); exit(1); }
while ($client = @stream_socket_accept($server, 3600)) {
    stream_set_timeout($client, 10);
    $say = static fn(string $line) => fwrite($client, $line . "\r\n");
    $say('220 fake-smtp');
    $mail = ['from' => null, 'to' => [], 'data' => ''];
    $state = 'cmd';
    while (($line = fgets($client)) !== false) {
        $line = rtrim($line, "\r\n");
        if ($state === 'data') {
            if ($line === '.') {
                $mail['data'] = trim($mail['data']);
                file_put_contents($argv[2], json_encode($mail, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
                $say('250 queued');
                $state = 'cmd';
            } else {
                $mail['data'] .= $line . "\r\n";
            }
            continue;
        }
        $u = strtoupper($line);
        if (str_starts_with($u, 'EHLO')) { $say('250 fake'); }
        elseif ($u === 'AUTH LOGIN') { $say('334 VXNlcm5hbWU6'); $state = 'user'; }
        elseif ($state === 'user') { $say('334 UGFzc3dvcmQ6'); $state = 'pass'; }
        elseif ($state === 'pass') { $say('235 ok'); $state = 'cmd'; }
        elseif (str_starts_with($u, 'MAIL FROM:')) { $mail['from'] = substr($line, 10); $say('250 ok'); }
        elseif (str_starts_with($u, 'RCPT TO:')) { $mail['to'][] = substr($line, 8); $say('250 ok'); }
        elseif ($u === 'DATA') { $say('354 go'); $state = 'data'; }
        elseif ($u === 'QUIT') { $say('221 bye'); break; }
        else { $say('250 ok'); }
    }
    fclose($client);
}
