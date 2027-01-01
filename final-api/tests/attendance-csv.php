<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !isset($db,$hr,$nv)) exit(1);
$csv = 'hr_calendar.php?format=csv&month=2024-02';
callApi($csv, $nv, null, 403);
callApi($csv, null, null, 401);
callApi($csv.'&company_id=2', $hr, null, 422);
$download = function ($user, $filters) use ($csv) {
    $ch = requestHandle($csv.$filters, $user, null);
    $raw = curl_exec($ch);
    $size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    verify(curl_getinfo($ch,CURLINFO_RESPONSE_CODE) === 200 &&
        str_contains(substr($raw,0,$size),'attendance_2024-02.csv') &&
        substr($raw,$size,3) === "\xEF\xBB\xBF", 'CSV filename and BOM');
    return array_map(fn($line)=>str_getcsv($line, ',', '"', ''),explode("\r\n",rtrim(substr($raw,$size+3))));
};
$insert = $db->prepare('INSERT INTO employees(company_id,department_id,code,name,email,gender,job_title,level,contract_type,join_date)
    VALUES(1,11,?,?,?,1,1,1,1,"2023-01-01")');
for ($n=1; $n<=22; $n++) $insert->execute(["CSV$n","=Test, $n","csv$n@example.com"]);
$lines = $download($hr,'&department=11&q=CSV&page=2');
verify(count($lines)===23 && count($lines[0])===38 && count($lines[1])===38, 'CSV all pages including leap day');
verify(str_starts_with($lines[1][1],"'=Test,") && $lines[1][2] !== '', 'formula and department');
verify(count($download($other,'&q=CSV'))===1, 'CSV tenant filter');
verify(count($download($hr,'&department=12&q=CSV'))===1, 'CSV department filter');
echo "PASS #78\n";
