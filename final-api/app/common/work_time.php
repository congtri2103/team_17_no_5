<?php
declare(strict_types=1);

function work_seconds(string $time): int
{
    if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/D', $time, $m)) {
        throw new InvalidArgumentException('Giờ không hợp lệ.');
    }
    return 3600 * $m[1] + 60 * $m[2] + (int)($m[3] ?? 0);
}

function work_minutes(array $company, string $in, ?string $out): array
{
    $arrival = work_seconds($in);
    $delay = $arrival - work_seconds($company['work_start']);
    $late = $delay > 60 * $company['late_grace_minutes'] ? intdiv($delay, 60) : 0;
    $early = $worked = 0;
    if ($out !== null) {
        $exit = work_seconds($out);
        if ($exit < $arrival) {
            throw new InvalidArgumentException('Giờ ra không được trước giờ vào.');
        }
        $early = intdiv(max(0, work_seconds($company['work_end']) - $exit), 60);
        $break = 0;
        if ($company['break_start'] !== null && $company['break_end'] !== null) {
            $break = max(0, min($exit, work_seconds($company['break_end']))
                - max($arrival, work_seconds($company['break_start'])));
        }
        $worked = intdiv($exit - $arrival - $break, 60);
    }
    return ['late_minutes' => $late, 'early_minutes' => $early, 'work_minutes' => $worked];
}

function work_date(string $date): DateTimeImmutable
{
    $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$day || $day->format('Y-m-d') !== $date || $date < '1000-01-01') {
        throw new InvalidArgumentException('Ngày không hợp lệ.');
    }
    return $day;
}

function is_work_day(array $company, DateTimeImmutable $day): bool
{
    return in_array($day->format('N'), explode(',', $company['work_days']), true);
}

function leave_days(array $company, string $start, string $end, int $half): float
{
    $day = work_date($start);
    $last = work_date($end);
    if ($last < $day || substr($start, 0, 4) !== substr($end, 0, 4)
        || !in_array($half, [0,1,2], true) || ($half && $day != $last)) {
        throw new InvalidArgumentException('Khoảng nghỉ không hợp lệ.');
    }
    $days = 0;
    for (; $day <= $last; $day = $day->modify('+1 day')) {
        if (is_work_day($company, $day)) {
            $days += $half ? 0.5 : 1;
        }
    }
    return $days;
}
