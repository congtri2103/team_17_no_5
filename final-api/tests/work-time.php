<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/../app/common/work_time.php';
$c = ['work_start'=>'08:30', 'work_end'=>'17:30', 'break_start'=>'12:00', 'break_end'=>'13:00',
    'late_grace_minutes'=>5, 'work_days'=>'1,2,3,4,5'];
foreach ([
    ['08:35','17:30',[0,0,475]], ['08:35:01',null,[5,0,0]], ['08:40','12:30',[10,300,200]],
    ['12:30','13:10',[240,260,10]], ['12:00','13:00',[210,270,0]],
] as [$in,$out,$expected]) {
    if (array_values(work_minutes($c,$in,$out)) !== $expected) throw new Exception($in);
}
$c['break_start'] = $c['break_end'] = null;
if (work_minutes($c,'08:30','17:30')['work_minutes'] !== 540) throw new Exception('break');
foreach ([[25,28,0,2.0],[26,26,1,0.0],[28,28,1,0.5],[28,28,2,0.5]] as [$a,$b,$h,$n]) {
    if (leave_days($c,"2026-12-$a","2026-12-$b",$h) !== $n) throw new Exception('days');
}
echo "PASS work-time\n";
