<?php
// Disposable SMTP sink for c-t4.sh. Listen only inside the test container.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
$server = stream_socket_server('tcp://127.0.0.1:10255');
while ($client = @stream_socket_accept($server,30)) {
    fwrite($client,"220 localhost\r\n");
    foreach ([250,334,334,235,250,250,354] as $code) {
        if (!fgets($client)) break 2;
        fwrite($client,"$code OK\r\n");
    }
    $mail = '';
    while (($line=fgets($client)) !== false && trim($line)!=='.') $mail .= $line;
    [$headers,$body] = explode("\r\n\r\n",$mail,2);
    file_put_contents('/tmp/c-mail.log',$headers."\n".base64_decode($body)."\n",FILE_APPEND);
    fwrite($client,"250 OK\r\n");
    fclose($client);
}
