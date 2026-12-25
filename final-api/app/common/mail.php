<?php
declare(strict_types=1);

/**
 * Đọc cấu hình SMTP từ mail.config.local.php (ưu tiên) hoặc mail.config.example.php.
 */
function hrm_mail_config(): array
{
    $examplePath = __DIR__ . '/mail.config.example.php';
    $localPath = __DIR__ . '/mail.config.local.php';

    $config = is_file($examplePath) ? (array) require $examplePath : [];
    if (is_file($localPath)) {
        $local = (array) require $localPath;
        $config = array_merge($config, $local);
    }

    return $config;
}

/**
 * Tạo URL giao diện Vue công khai kèm đường dẫn và tham số query.
 */
function hrm_frontend_url(string $hashPath = '', array $query = []): string
{
    $config = hrm_mail_config();
    $base = rtrim((string) ($config['frontend_url'] ?? 'http://127.0.0.1:5173'), '/');
    $trimmed = ltrim(trim($hashPath), '/');
    if ($trimmed !== '' && !str_starts_with($trimmed, '#')) {
        $trimmed = '#/' . ltrim($trimmed, '/');
    } elseif (str_starts_with($trimmed, '#') && !str_starts_with($trimmed, '#/')) {
        $trimmed = '#/' . ltrim(substr($trimmed, 1), '/');
    }
    $hash = $trimmed !== '' ? '/' . $trimmed : '';
    $qs = $query !== [] ? '?' . http_build_query($query) : '';

    return $base . $hash . $qs;
}

/**
 * Đọc phản hồi nhiều dòng từ SMTP server và kiểm tra mã trạng thái mong đợi.
 */
function hrm_smtp_expect($socket, array $expectedCodes): string
{
    $response = '';
    while (($line = fgets($socket, 2048)) !== false) {
        $response .= $line;
        if (strlen($line) < 4 || $line[3] === ' ') {
            break;
        }
    }

    if ($response === '') {
        throw new RuntimeException('SMTP server không phản hồi.');
    }

    $code = (int) substr($response, 0, 3);
    if (!in_array($code, $expectedCodes, true)) {
        throw new RuntimeException("SMTP lỗi mã $code.");
    }

    return $response;
}

/**
 * Gửi lệnh SMTP và kiểm tra mã phản hồi.
 */
function hrm_smtp_command($socket, string $command, array $expectedCodes): string
{
    if (fwrite($socket, $command . "\r\n") === false) {
        throw new RuntimeException('Không gửi được lệnh tới SMTP server.');
    }

    return hrm_smtp_expect($socket, $expectedCodes);
}

/**
 * Gửi email SMTP thật (TLS/STARTTLS) dùng chung cho A, B, C.
 *
 * @return array{ok: bool, error: ?string}
 */
function hrm_send_mail(string $toEmail, string $toName, string $subject, string $htmlBody): array
{
    $toEmail = trim($toEmail);
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Địa chỉ email người nhận không hợp lệ.'];
    }

    $config = hrm_mail_config();
    $host = trim((string) ($config['host'] ?? ''));
    $port = (int) ($config['port'] ?? 587);
    $encryption = strtolower(trim((string) ($config['encryption'] ?? 'tls')));
    $allowInsecure = (bool) ($config['allow_insecure_local'] ?? false);
    $username = trim((string) ($config['username'] ?? ''));
    $password = (string) ($config['password'] ?? '');
    $fromEmail = trim((string) ($config['from_email'] ?? $username));
    $fromName = trim((string) ($config['from_name'] ?? 'HRM Nhóm 17'));

    if (!in_array($encryption, ['tls', 'ssl'], true) && !($allowInsecure && $encryption === 'none')) {
        return ['ok' => false, 'error' => 'Cấu hình SMTP không hợp lệ.'];
    }

    if ($host === '' || $port <= 0 || $username === '' || $password === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Chưa cấu hình đầy đủ SMTP trong mail.config.local.php.'];
    }

    $socket = null;
    try {
        $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $socket = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT);
        if (!is_resource($socket)) {
            throw new RuntimeException('Không kết nối được tới máy chủ SMTP.');
        }

        stream_set_timeout($socket, 15);
        hrm_smtp_expect($socket, [220]);
        hrm_smtp_command($socket, 'EHLO localhost', [250]);

        if ($encryption === 'tls') {
            hrm_smtp_command($socket, 'STARTTLS', [220]);
            $cryptoOk = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT);
            if ($cryptoOk !== true) {
                throw new RuntimeException('Không thiết lập được kết nối TLS với SMTP.');
            }
            hrm_smtp_command($socket, 'EHLO localhost', [250]);
        }

        hrm_smtp_command($socket, 'AUTH LOGIN', [334]);
        hrm_smtp_command($socket, base64_encode($username), [334]);
        hrm_smtp_command($socket, base64_encode($password), [235]);

        hrm_smtp_command($socket, 'MAIL FROM:<' . $fromEmail . '>', [250]);
        hrm_smtp_command($socket, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
        hrm_smtp_command($socket, 'DATA', [354]);

        $safeFromName = str_replace(["\r", "\n"], '', $fromName);
        $safeToName = str_replace(["\r", "\n"], '', trim($toName));
        $encodedSubject = '=?UTF-8?B?' . base64_encode(str_replace(["\r", "\n"], '', $subject)) . '?=';
        $encodedFrom = '=?UTF-8?B?' . base64_encode($safeFromName) . '?= <' . $fromEmail . '>';
        $encodedTo = $safeToName !== ''
            ? '=?UTF-8?B?' . base64_encode($safeToName) . '?= <' . $toEmail . '>'
            : '<' . $toEmail . '>';

        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'From: ' . $encodedFrom,
            'To: ' . $encodedTo,
            'Subject: ' . $encodedSubject,
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];

        $body = chunk_split(base64_encode($htmlBody));
        $message = implode("\r\n", $headers) . "\r\n\r\n" . $body . "\r\n.";
        hrm_smtp_command($socket, $message, [250]);
        @fwrite($socket, "QUIT\r\n");

        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        error_log('[HRM Mail] ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Gửi email thất bại: ' . $e->getMessage()];
    } finally {
        if (is_resource($socket)) {
            @fclose($socket);
        }
    }
}
