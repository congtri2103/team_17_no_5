<?php
declare(strict_types=1);

// Tách phần mã để kiểm tra keyword, không sửa nội dung SQL dùng để ghép.
// Hỗ trợ quote/escape và comment MySQL thông thường; executable comment vẫn được kiểm tra.
function sql_executable_code(string $sql): string
{
    if (str_starts_with($sql, "\xEF\xBB\xBF")) { $sql = substr($sql, 3); }
    $code = '';
    $length = strlen($sql);
    for ($i = 0; $i < $length;) {
        $char = $sql[$i];
        if ($char === "'" || $char === '"' || $char === '`') {
            $quote = $char;
            $i++;
            $closed = false;
            while ($i < $length) {
                // Backtick identifier escape bằng ``; backslash là ký tự thường.
                if ($quote !== '`' && $sql[$i] === '\\') { $i += 2; continue; }
                if ($sql[$i] === $quote) {
                    if ($i + 1 < $length && $sql[$i + 1] === $quote) { $i += 2; continue; }
                    $i++;
                    $closed = true;
                    break;
                }
                $i++;
            }
            if (!$closed) { throw new RuntimeException('SQL có chuỗi hoặc identifier chưa đóng quote.'); }
            $code .= ' ';
            continue;
        }
        $dashComment = substr($sql, $i, 2) === '--'
            && ($i + 2 === $length || ord($sql[$i + 2]) <= 32 || ord($sql[$i + 2]) === 127);
        if ($char === '#' || $dashComment) {
            while ($i < $length && $sql[$i] !== "\n" && $sql[$i] !== "\r") { $i++; }
            $code .= ' ';
            continue;
        }
        if (substr($sql, $i, 2) === '/*') {
            $end = strpos($sql, '*/', $i + 2);
            if ($end === false) { throw new RuntimeException('SQL có block comment chưa đóng.'); }
            $body = substr($sql, $i + 2, $end - $i - 2);
            if (str_starts_with($body, '!') || str_starts_with($body, 'M!')) {
                // MySQL /*!80000 ... */ và MariaDB /*M! ... */ có thể thực thi SQL.
                $body = preg_replace('/\A(?:M!|!)[0-9]*\s*/', '', $body);
                $code .= ' ' . sql_executable_code($body) . ' ';
            } else {
                $code .= ' ';
            }
            $i = $end + 2;
            continue;
        }
        $code .= $char;
        $i++;
    }
    return $code;
}

function validate_seed_sql(string $sql, string $name): void
{
    foreach (explode(';', sql_executable_code($sql)) as $statement) {
        $statement = trim($statement);
        // Bảng tạm MySQL không implicit commit, C dùng chúng để tạo công mẫu.
        if (preg_match('/\A(?:CREATE|DROP)\s+TEMPORARY\s+TABLE\b/i', $statement)) { continue; }
        if (preg_match('/\A(?:START\s+TRANSACTION|BEGIN|COMMIT|ROLLBACK|CREATE|ALTER|DROP|TRUNCATE)\b/i', $statement)) {
            throw new RuntimeException("$name phải là phần seed không chứa DDL/transaction riêng; xem docs/phan-c-t2.md.");
        }
    }
}
