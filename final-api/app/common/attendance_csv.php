<?php
declare(strict_types=1);

function attendance_csv_text(string $value): string
{
    // Protect spreadsheet cells even when whitespace precedes a formula.
    return preg_match('/^(?:[\t\r\n]|[\s\p{Z}\p{Cf}]*[=+@-])/u', $value) ? "'".$value : $value;
}

function download_attendance_csv(HrCalendar $model, string $month, string $keyword, ?int $department): never
{
    $stream = fopen('php://temp', 'w+b');
    fwrite($stream, "\xEF\xBB\xBF");
    $days = (int)work_date($month.'-01')->format('t');
    fputcsv($stream, ['Mã','Họ và tên','Phòng ban', ...range(1,$days),
        'Công','Muộn','Sớm','Phép','KL','Vắng'], ',', '"', '', "\r\n");
    $page = 1;
    do {
        $grid = $model->grid($month, pagination_params(['page'=>$page,'per_page'=>20]), $keyword, $department);
        $names = array_column($grid['departments'], 'name', 'id');
        foreach ($grid['rows'] as $row) {
            $total = $row['total'];
            $identity = [$row['code'], $row['name'], $names[$row['department_id']] ?? ''];
            fputcsv($stream, [
                ...array_map('attendance_csv_text', $identity), ...array_column($row['days'], 'symbol'),
                $total['worked'], $total['late'], $total['early'], $total['paid'], $total['unpaid'], $total['absent'],
            ], ',', '"', '', "\r\n");
        }
    } while (++$page <= $grid['pages']);

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="attendance_'.$month.'.csv"');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    rewind($stream);
    fpassthru($stream);
    exit;
}
