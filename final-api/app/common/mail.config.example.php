<?php
declare(strict_types=1);

/**
 * Cấu hình SMTP mẫu cho mail.php (Issue #9).
 * Copy thành mail.config.local.php trên máy cá nhân và điền App Password thật.
 * Tuyệt đối không commit mail.config.local.php lên Git.
 */
return [
    'host' => 'smtp.gmail.com',
    'port' => 587,
    'encryption' => 'tls', // 'tls' (STARTTLS, cổng 587) hoặc 'ssl' (SMTPS, cổng 465)
    'username' => '',
    'password' => '',
    'from_email' => '',
    'from_name' => 'HRM Nhóm 17',
    'frontend_url' => 'http://127.0.0.1:5173',
];
