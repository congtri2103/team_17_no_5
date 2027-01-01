<?php
// Included only by the isolated HTTP suite with the local SMTP sink.
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('SMTP_TEST') !== '1' || !isset($db)) exit(1);
function invitation(string $route): string
{
    $mail = file_get_contents('/tmp/c-mail.log');
    verify((bool)preg_match_all("~#/$route\\?token=([a-f0-9]{64})~", $mail, $links), "missing $route");
    return end($links[1]);
}
$password = 'SampleOnly42';
$credentials = ['password'=>$password,'confirm_password'=>$password];
$account = ['name'=>'HR Demo','company_name'=>'Demo T5','company_code'=>'test-t5','email'=>'hr@example.test'];
callApi('register.php',null,$account+$credentials,201);
$activation = ['token'=>invitation('activate')];
$db->exec("UPDATE users SET token_expired='2000-01-01' WHERE email='hr@example.test'");
callApi('activate.php',null,$activation,410);
$db->exec("UPDATE users SET token_expired=NOW()+INTERVAL 1 DAY WHERE email='hr@example.test'");
callApi('activate.php',null,$activation);
callApi('activate.php',null,$activation,404);
$manager = callApi('auth.php',null,['username'=>$account['email'],'password'=>$password]);
$dept = callApi('department.php',$manager,['code'=>'DEV','name'=>'Phát triển'],201);
$ch = requestHandle('employee_form.php',$manager,null);
curl_setopt_array($ch,[
    CURLOPT_HTTPHEADER=>['Cookie: '.$manager[0],'X-CSRF-Token: '.$manager[1]],
    CURLOPT_POSTFIELDS=>['operation'=>'create','action'=>'save','name'=>'NV Demo','email'=>'nv@example.test',
        'phone'=>'0912345678','birthday'=>'1995-05-20','gender'=>'1','department_id'=>$dept['id'],
        'job_title'=>'1','level'=>'3','skills'=>'PHP,SQL','contract_type'=>'2','join_date'=>'2026-01-02',
        'leave_days_per_year'=>'12'],
]);
$response = curl_exec($ch);
verify(curl_getinfo($ch,CURLINFO_RESPONSE_CODE)===201,'employee creation '.substr($response,curl_getinfo($ch,CURLINFO_HEADER_SIZE),300));
$invite = ['token'=>invitation('set-password')];
$db->exec("UPDATE employees SET token_expired='2000-01-01' WHERE email='nv@example.test'");
callApi('set_password.php',null,$invite+$credentials,410);
$db->exec("UPDATE employees SET token_expired=NOW()+INTERVAL 3 DAY WHERE email='nv@example.test'");
callApi('set_password.php',null,$invite+$credentials);
callApi('set_password.php',null,$invite+$credentials,404);
$staff = callApi('auth.php',null,['username'=>'nv@example.test','company_code'=>'test-t5','password'=>$password]);
callApi('attendance.php?view=mine',$staff,['action'=>'check_in']);
callApi('attendance.php?view=mine',$staff,['action'=>'check_out']);
$workday = (new DateTimeImmutable('last monday'))->format('Y-m-d');
$new = callApi('leave.php',$staff,['action'=>'create','leave_type'=>1,'start_date'=>$workday,
    'end_date'=>$workday,'half_day'=>1,'reason'=>'T5 integration']);
verify($new['mail_sent'], 'HR notification');
$approved = callApi('leave.php',$manager,['action'=>'approve','id'=>$new['id']]);
verify($approved['mail_sent'], 'employee notification');
$summary = callApi('leave.php?view=history&year='.substr($workday,0,4),$staff)['summary'];
verify($summary['remaining']==11.5 && $summary['used']==0.5,'approved half day');
$calendar = callApi('hr_calendar.php?month='.substr($workday,0,7),$manager);
verify(count($calendar['rows'])===1 && $calendar['rows'][0]['total']['paid']==0.5,'new tenant calendar');
echo "PASS #73 registration → activation → department → invite → password → attendance → paid leave → HR approval → calendar\n";
