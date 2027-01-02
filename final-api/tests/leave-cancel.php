<?php
// Runs inside the disposable c-t4.php database after the No15 history checks.
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !isset($report, $db)) exit(1);

$cancel = fn($id) => ['action'=>'cancel', 'id'=>$id];
$requests = array_column($report['rows'], null, 'reason');
verify(array_column($report['rows'], 'can_cancel') === [false,false,true,false,false], 'cancellation eligibility');
$pendingCancel = $cancel($requests['pending']['id']);
callApi($leave,null,$pendingCancel,401);
callApi($leave,[$nv[0],''],$pendingCancel,403);
callApi($leave,$hr,$pendingCancel,422);
callApi($leave,$nv,$cancel(0),422);
callApi($leave,$nv,$pendingCancel+['employee_id'=>102],422);
foreach ($db->query("SELECT id FROM leave_requests WHERE reason IN ('other employee','other company')") as $foreign) {
    callApi($leave,$nv,$cancel($foreign['id']),404);
}
foreach (['approved','rejected','cancelled'] as $reason) {
    callApi($leave,$nv,$cancel($requests[$reason]['id']),409);
}
$cancelled = callApi($leave,$nv,$pendingCancel);
verify($cancelled['mail_sent'] === null, 'pending cancellation does not send mail');
callApi($leave,$nv,$pendingCancel,409);
$after = callApi($history.'&year=2022',$nv);
verify($after['summary']['pending']==0 && $after['summary']['remaining']==11.5, 'release pending only once');
verify($after['rows'][2]['status']==4 && !$after['rows'][2]['can_cancel'], 'cancelled history row');

$add = $db->prepare("INSERT INTO leave_requests
    (company_id,employee_id,leave_type,start_date,end_date,half_day,days,reason,status,approved_by,approved_at)
    VALUES (1,101,1,?,?,1,0.5,?,2,1,NOW())");
$today = date('Y-m-d');
$add->execute([$today,$today,'starts today']);
callApi($leave,$nv,$cancel($db->lastInsertId()),409);
$future = date('Y-m-d',strtotime('+2 days'));
$add->execute([$future,$future,'approved cancellation']);
$approvedCancel = $cancel($db->lastInsertId());
$yearQuery = $leave.'?year='.substr($future,0,4);
$before = callApi($yearQuery,$nv)['balance'];
callApi($leave,$nv,$approvedCancel+['expected_status'=>1],409);
$result = callApi($leave,$nv,$approvedCancel+['expected_status'=>2]);
verify($result['mail_sent'] === (getenv('SMTP_TEST')==='1'), 'approved cancellation mail result');
callApi($leave,$nv,$approvedCancel,409);
verify(callApi($yearQuery,$nv)['balance']==$before+0.5, 'release approved half day exactly once');
if (getenv('SMTP_TEST') === '1') {
    $sent = substr(file_get_contents('/tmp/c-mail.log'),strlen($mail));
    verify(substr_count($sent,'Subject: ')===1 && str_contains($sent,'hr1@company1.demo')
        && str_contains($sent,'approved cancellation') && str_contains($sent,'#/hr/leave'), 'one notification to HR');
}

$insertPending = $db->prepare("INSERT INTO leave_requests
    (company_id,employee_id,leave_type,start_date,end_date,days,reason) VALUES (1,101,2,?,?,1,'cancel race')");
$insertPending->execute([$future,$future]);
$twice = $cancel($db->lastInsertId());
race($leave,[$nv,$nv2],[$twice,$twice]);
$insertPending->execute([$future,$future]);
$raceId = (int)$db->lastInsertId();
race($leave,[$nv,$hr],[$cancel($raceId)+['expected_status'=>1],['action'=>'approve','id'=>$raceId]]);
$state = $db->query("SELECT status FROM leave_requests WHERE id=$raceId")->fetchColumn();
verify(in_array((int)$state,[2,4],true), 'approval versus cancellation');
echo "PASS #70\n";
