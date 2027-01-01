<?php
// Run inside a disposable PHP container against a newly seeded test database.
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !str_starts_with((string)getenv('DB'), 'hrm17_integrated_test_')) exit(1);
$base = 'http://127.0.0.1:8098/app/controller/';
function requestHandle(string $path, ?array $user, ?array $body): CurlHandle
{
    global $base;
    $ch = curl_init($base.$path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HEADER=>true, CURLOPT_TIMEOUT=>10,
        CURLOPT_HTTPHEADER=>['Content-Type: application/json','Cookie: '.($user[0] ?? ''),'X-CSRF-Token: '.($user[1] ?? '')]]);
    if ($body !== null) curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($body));
    return $ch;
}
function callApi(string $path, ?array $user, ?array $body = null, int $expected = 200): array
{
    $ch = requestHandle($path,$user,$body);
    $raw = curl_exec($ch);
    $size = curl_getinfo($ch,CURLINFO_HEADER_SIZE);
    $result = json_decode(substr($raw,$size),true);
    if (curl_getinfo($ch,CURLINFO_RESPONSE_CODE) !== $expected || !$result) {
        throw new Exception("$path expected $expected ".substr($raw,$size,350));
    }
    if ($path === 'auth.php') {
        preg_match_all('/^Set-Cookie: ([^;]+)/mi',substr($raw,0,$size),$cookies);
        return [end($cookies[1]),$result['data']['csrf_token']];
    }
    return $result['data'] ?? [];
}
function race(string $path, array $users, array $payloads): void
{
    $multi = curl_multi_init();
    foreach ($users as $i=>$user) {
        $handles[] = $ch = requestHandle($path,$user,$payloads[$i]);
        curl_multi_add_handle($multi,$ch);
    }
    do {
        curl_multi_exec($multi,$active);
        if ($active) curl_multi_select($multi);
    } while ($active);
    $codes = array_map(fn($ch)=>curl_getinfo($ch,CURLINFO_RESPONSE_CODE),$handles);
    sort($codes);
    if ($codes !== [200,409]) throw new Exception("$path race ".json_encode($codes));
}
function verify(bool $ok, string $case): void {
    if (!$ok) throw new Exception($case);
}
$login = ['company_code'=>'techviet','username'=>'minh.pham@example.com','password'=>'Demo@12345'];
$nv = callApi('auth.php',null,$login);
$nv2 = callApi('auth.php',null,$login);
$hr = callApi('auth.php',null,['username'=>'hr1@company1.demo','password'=>'HrDemo@123']);
$other = callApi('auth.php',null,['username'=>'hr2@company2.demo','password'=>'Hr2Demo@123']);
$mine = 'attendance.php?view=mine';
callApi($mine,$hr,null,403);
callApi($mine,null,null,401);
callApi($mine,[$nv[0],''],['action'=>'check_in'],403);
callApi($mine.'&employee_id=201',$nv,null,422);
callApi($mine.'&month=9999-01',$nv,null,422);
callApi($mine,$nv,['action'=>'check_out'],409);
callApi($mine,$nv,['action'=>'check_in','check_in'=>'08:00'],422);
race($mine,[$nv,$nv2],array_fill(0,2,['action'=>'check_in']));
$a = callApi($mine,$nv,['action'=>'check_out']);
verify($a['id'] == 101 && $a['today']['attendance']['check_out'], 'checkout');
callApi($mine,$nv,['action'=>'check_out'],409);
callApi($mine,$nv,['action'=>'check_out','replace'=>true]);
echo "PASS #37\n";
$leave = 'leave.php';
date_default_timezone_set('Asia/Ho_Chi_Minh');
$monday = new DateTimeImmutable('first monday of March '.(date('Y')+1));
$day = fn(int $offset) => $monday->modify("+$offset days")->format('Y-m-d');
$body = ['action'=>'create','start_date'=>$day(0),'end_date'=>$day(0),'half_day'=>1,'leave_type'=>1,'reason'=>'Test'];
callApi($leave,$hr,['action'=>'create'],422);
callApi($leave,$nv,$body+['employee_id'=>201],422);
callApi($leave,$nv,array_replace($body,['start_date'=>$day(6),'end_date'=>$day(6)]),422);
callApi($leave,$nv,array_replace($body,['end_date'=>$day(2)]),422);
callApi($leave,$nv,array_replace($body,['reason'=>' ']),422);
callApi($leave,$nv,array_replace($body,['half_day'=>0,'end_date'=>$day(29)]),409);
$preview = callApi($leave,$nv,array_replace($body,['action'=>'confirm']));
verify($preview['days']===0.5,'half');
race($leave,[$nv,$nv2],[$body,$body]);
$second = callApi($leave,$nv,array_replace($body,['half_day'=>2]));
verify($second['mail_sent'] === (getenv('SMTP_TEST') === '1'),'SMTP result');
$balance = callApi($leave.'?year='.$monday->format('Y'),$nv);
verify($balance['balance']==11,'balance');
echo "PASS #38\n";
$grid = 'hr_calendar.php';
callApi($grid,$nv,null,403);
$edit = ['employee_id'=>101,'date'=>date('Y-m-d'),'check_in'=>'08:40','check_out'=>'17:00','reason'=>'Quên giờ'];
callApi($grid,$other,$edit,404);
callApi($grid,$hr,array_replace($edit,['reason'=>'']),422);
callApi($grid,$hr,array_replace($edit,['date'=>$day(1)]),422);
callApi($grid,$hr,array_replace($edit,['check_out'=>'07:30']),422);
callApi($grid,$hr,$edit);
$rows = callApi($grid.'?department=11&q=NV0001',$hr)['rows'];
verify(count($rows)===1 && $rows[0]['days'][date('j')-1]['symbol']==='MS','grid');
$updated = callApi($mine,$nv)['today'];
verify($updated['attendance']['work_minutes']==440 && str_contains($updated['note'],'Quên giờ'),'shared calendar');
echo "PASS #43\n";
$hr2 = callApi('auth.php',null,['username'=>'hr1@company1.demo','password'=>'HrDemo@123']);
$decision = ['id'=>$second['id'],'action'=>'approve'];
callApi($leave,$nv,$decision,403);
callApi($leave,$other,$decision,404);
$list = callApi($leave.'?status=1&type=1&department=11&q=NV0001&from='.$day(0).'&to='.$day(0),$hr);
verify(count($list['rows'])===2 && $list['rows'][0]['balance']==11.5,'filter and self exclusion');
race($leave,[$hr,$hr2],[$decision,$decision]);
$reject = ['id'=>$list['rows'][0]['id'],'action'=>'reject'];
callApi($leave,$hr,$reject,422);
callApi($leave,$hr,$reject+['reject_reason'=>'Đổi lịch']);
callApi($leave,$hr,$reject+['reject_reason'=>'Lặp'],409);
verify(callApi($leave.'?year='.$monday->format('Y'),$nv)['balance']==11.5,'release balance');
$past = new DateTimeImmutable('last monday');
$date = $past->format('Y-m-d');
$recent = callApi($leave,$nv,array_replace($body,['start_date'=>$date,'end_date'=>$date,'leave_type'=>2]));
callApi($leave,$hr,['id'=>$recent['id'],'action'=>'approve']);
$month = $past->format('Y-m');
$index = (int)$past->format('j')-1;
verify(callApi($mine.'&month='.$month,$nv)['days'][$index]['symbol']==='½P','history');
verify(callApi($grid.'?q=NV0001&month='.$month,$hr)['rows'][0]['days'][$index]['symbol']==='½P','HR');
echo "PASS #44\n";
if (getenv('SMTP_TEST') === '1') {
    $mail = file_get_contents('/tmp/c-mail.log');
    verify(substr_count($mail,'Subject: ') === 6 && str_contains($mail,'hr1@company1.demo')
        && str_contains($mail,'minh.pham@example.com') && str_contains($mail,'#/hr/leave')
        && str_contains($mail,'Đổi lịch'), 'SMTP content and duplicate guard');
    echo "PASS SMTP mock (6)\n";
}
require getenv('TEST_APP').'/app/common/db.php';
$db = db();
require __DIR__."/attendance-csv.php";
$history = 'leave.php?view=history';
callApi($history,null,null,401);
callApi($history,$hr,null,403);
foreach (['year=2020', 'year='.(date('Y')+1), 'year[]=2022', 'year=abc', 'employee_id=102', 'company_id=2'] as $invalid) {
    callApi($history.'&'.$invalid,$nv,null,422);
}
$current = callApi($history,$nv);
verify($current['year'] === (int)date('Y') && $current['years'] === range((int)date('Y'),2021), 'year selector');
$empty = callApi($history.'&year=2021',$nv);
verify(!$empty['rows'] && $empty['summary']['remaining'] == 12, 'empty history');
// Dedicated historical year independent of the moving dates in seed.sql.
$db->exec("INSERT INTO leave_requests
    (company_id,employee_id,leave_type,start_date,end_date,half_day,days,reason,status,approved_by,approved_at,reject_reason,created)
    VALUES
    (1,101,1,'2022-04-01','2022-04-01',1,0.5,'approved',2,1,'2022-03-31',NULL,'2022-03-30'),
    (1,101,1,'2022-05-02','2022-05-02',0,1,'pending',1,NULL,NULL,NULL,'2022-04-30'),
    (1,101,1,'2022-06-01','2022-06-01',0,1,'rejected',3,1,'2022-05-31','Đổi lịch','2022-05-30'),
    (1,101,1,'2022-06-02','2022-06-02',0,1,'cancelled',4,NULL,NULL,NULL,'2022-05-30'),
    (1,101,2,'2022-01-03','2022-01-03',0,1,'sick',2,1,'2022-01-02',NULL,'2021-12-31'),
    (1,102,1,'2022-04-01','2022-04-01',0,1,'other employee',1,NULL,NULL,NULL,'2022-03-30'),
    (2,201,1,'2022-04-01','2022-04-01',0,1,'other company',1,NULL,NULL,NULL,'2022-03-30')");
$report = callApi($history.'&year=2022',$nv);
verify(array_column($report['rows'],'reason') === ['cancelled','rejected','pending','approved','sick'], 'scope, year and order');
verify($report['rows'][1]['reject_reason'] === 'Đổi lịch' && $report['rows'][1]['reviewer']
    && $report['rows'][1]['approved_at'], 'decision details');
verify($report['summary'] == ['annual'=>12,'used'=>0.5,'pending'=>1,'remaining'=>10.5], 'annual leave cards');
verify(callApi($leave.'?year=2022',$nv)['balance'] == $report['summary']['remaining'], 'No15 matches No16');
echo "PASS #69\n";
require __DIR__.'/leave-cancel.php';
// Two non-overlapping requests compete for the final half day.
$db->exec('UPDATE employees SET leave_days_per_year=1 WHERE id=101 AND company_id=1');
race($leave,[$nv,$nv2],array_map(fn($i)=>array_replace($body,['start_date'=>$day($i),'end_date'=>$day($i)]),[1,2]));
$db->exec('UPDATE employees SET leave_days_per_year=0 WHERE id=101 AND company_id=1');
$pending = callApi($leave.'?status=1&q=NV0001&from='.$day(1),$hr)['rows'][0];
callApi($leave,$hr,['action'=>'approve','id'=>$pending['id']],409);
$db->exec("UPDATE employees SET status=2,resign_date=CURDATE() WHERE company_id=1 AND id=101");
callApi($mine,$nv,null,403);
$db->exec("UPDATE employees SET status=1,resign_date=NULL WHERE company_id=1 AND id=101");
$db->exec('UPDATE users SET status=2 WHERE company_id=1');
callApi($mine,$nv2,null,403);
callApi($grid,$hr,null,403);
echo "PASS #30\n";
if (getenv('SMTP_TEST') === '1') require __DIR__.'/t5-flow.php';
