<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/common/mail.php';

$options = getopt('', ['to:', 'name::']);
$toEmail = $options['to'] ?? ($argv[1] ?? '');
$toName = $options['name'] ?? 'Người kiểm thử';

if (!is_string($toEmail) || trim($toEmail) === '') {
    fwrite(STDERR, "Cách dùng: php tests/test_mail_smoke.php --to=email@example.com [--name=\"Tên\"]\n");
    exit(1);
}

$subject = '[HRM Nhóm 17] Kiểm tra gửi email SMTP (Issue #9)';
$html = '<p>Đây là email kiểm thử từ <strong>final-api/app/common/mail.php</strong> trên PHP ' . htmlspecialchars(PHP_VERSION) . '.</p>';

$result = hrm_send_mail($toEmail, (string) $toName, $subject, $html);
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
exit($result['ok'] ? 0 : 1);
