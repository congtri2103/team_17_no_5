<?php
// Kiểm thử upload.php (Issue #10) qua HTTP multipart thật (php -S + curl), không cần SQL tổng.
// Chuẩn bị: DB trống tên bắt đầu hrm17_b_upload_test. Chạy từ final-api:
//   php tests/test_upload.php --database=hrm17_b_upload_test
// Script tạo bảng tạm upload_demo, thư mục ảnh tạm ngoài repo, rồi dọn lại.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$options = getopt('', ['database:']);
$dbName = $options['database'] ?? '';
if (!is_string($dbName) || !preg_match('/\Ahrm17_b_upload_test[a-z0-9_]*\z/', $dbName)) {
    fwrite(STDERR, "Dùng DB trống: php tests/test_upload.php --database=hrm17_b_upload_test\n");
    exit(1);
}
$host = getenv('HRM_TEST_HOST') ?: '127.0.0.1';
$dbPort = (int) (getenv('HRM_TEST_PORT') ?: 3306);
$pdo = new PDO("mysql:host=$host;port=$dbPort;dbname=$dbName;charset=utf8mb4",
    getenv('HRM_TEST_USER') ?: 'root', getenv('HRM_TEST_PASSWORD') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
if ((int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn() !== 0) {
    fwrite(STDERR, "DB $dbName đã có bảng: dừng để bảo vệ dữ liệu.\n");
    exit(1);
}
$pdo->exec('CREATE TABLE upload_demo (id INT AUTO_INCREMENT PRIMARY KEY, avatar VARCHAR(250) NOT NULL DEFAULT \'\')');

$checks = 0;
function check(bool $ok, string $message): void
{
    global $checks;
    if (!$ok) { throw new RuntimeException($message); }
    $checks++;
}

// --- Ảnh mẫu thật (1x1) và tiện ích tạo tệp ---
$PNG = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
$GIF = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
$JPG = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=');
foreach (['PNG' => $PNG, 'GIF' => $GIF, 'JPG' => $JPG] as $label => $bytes) {
    check($bytes !== false && @getimagesizefromstring($bytes) !== false, "Ảnh mẫu $label không hợp lệ");
}
$workDir = sys_get_temp_dir() . '/hrm_upload_' . bin2hex(random_bytes(4));
mkdir($workDir . '/src', 0777, true);
function sample(string $bytes, string $name = 'x'): string
{
    global $workDir;
    $path = $workDir . '/src/' . $name . bin2hex(random_bytes(3));
    file_put_contents($path, $bytes);
    return $path;
}
function removeTree(string $dir): void
{
    if (!is_dir($dir)) { return; }
    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') { continue; }
        $p = "$dir/$item";
        is_dir($p) && !is_link($p) ? removeTree($p) : @unlink($p);
    }
    @rmdir($dir);
}
register_shutdown_function(static function () use ($workDir, $pdo): void {
    removeTree($workDir);
    try { $pdo->exec('DROP TABLE IF EXISTS upload_demo'); } catch (Throwable) {}
});

// --- Máy chủ PHP tạm ---
$servers = [];
function startServer(string $root, array $ini = []): string
{
    global $servers, $dbName, $workDir;
    $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    $port = (int) substr(strrchr(stream_socket_get_name($sock, false), ':'), 1);
    fclose($sock);
    $env = array_merge(getenv(), ['HRM_TEST_DB' => $dbName, 'HRM_TEST_UPLOAD_ROOT' => $root]);
    $cmd = [PHP_BINARY];
    foreach ($ini as $k => $v) { $cmd[] = '-d'; $cmd[] = "$k=$v"; }
    array_push($cmd, '-S', "127.0.0.1:$port", __DIR__ . '/upload_router.php');
    $log = $workDir . '/srv' . count($servers) . '.log';
    $proc = proc_open($cmd, [0 => ['file', 'php://stdin', 'r'], 1 => ['file', $log, 'w'], 2 => ['file', $log, 'w']], $pipes, __DIR__, $env);
    $servers[] = $proc;
    for ($i = 0; $i < 50; $i++) {
        if (@fsockopen('127.0.0.1', $port)) { break; }
        usleep(100000);
    }
    return "http://127.0.0.1:$port";
}
register_shutdown_function(static function () use (&$servers): void {
    foreach ($servers as $s) { if (is_resource($s)) { proc_terminate($s); } }
});

/** POST multipart; $file = [đường dẫn, tên gửi lên, mime gửi lên] hoặc null. */
function post(string $base, string $query, array $fields, ?array $file, array $extraFiles = []): array
{
    $body = $fields;
    if ($file !== null) { $body['avatar'] = new CURLFile($file[0], $file[2] ?? 'application/octet-stream', $file[1]); }
    foreach ($extraFiles as $key => $f) { $body[$key] = new CURLFile($f[0], $f[2] ?? 'application/octet-stream', $f[1]); }
    $ch = curl_init("$base/avatar-demo$query");
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Origin: http://127.0.0.1:5173', 'Expect:'],
    ]);
    $raw = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $json = json_decode($raw, true);
    return [$status, is_array($json) ? $json : null, $raw];
}
function files(string $dir): array
{
    $out = [];
    foreach (is_dir($dir) ? scandir($dir) : [] as $f) {
        if ($f !== '.' && $f !== '..' && is_file("$dir/$f")) { $out[] = $f; }
    }
    sort($out);
    return $out;
}
function avatarOf(PDO $pdo, int $id): string
{
    $s = $pdo->prepare('SELECT avatar FROM upload_demo WHERE id = ?'); $s->execute([$id]);
    return (string) $s->fetchColumn();
}
function errorOf(array $res): ?string { return $res[1]['errors']['avatar'] ?? null; }

$root = $workDir . '/web';
mkdir($root, 0777, true);
$EMP = $root . '/avatar/employee';
$HR = $root . '/avatar';
$empMsg = 'Ảnh phải là jpg, jpeg, png và không quá 2MB.';
$hrTypeMsg = 'Avatar phải là ảnh jpg, jpeg, png hoặc gif.';
$hrSizeMsg = 'Avatar không vượt quá 2MB.';

// Máy chủ chính: giới hạn ini rộng hơn 2MB để chính upload.php là nơi chặn 2MB.
$base = startServer($root, ['upload_max_filesize' => '4M', 'post_max_size' => '8M']);

// 1. Ảnh hợp lệ: đúng thư mục, tên mới, DB chỉ lưu tên.
$r = post($base, '?profile=employee_avatar', [], [sample($PNG), 'Ảnh của tôi.PNG', 'image/png']);
check($r[0] === 200, 'NV: PNG hợp lệ phải 200: ' . json_encode($r[1], JSON_UNESCAPED_UNICODE));
$name = $r[1]['data']['avatar'];
check(preg_match('/\A[0-9a-f]{13}_[0-9a-f]{8}\.png\z/', $name) === 1, "Tên tệp sinh ra không đúng dạng: $name");
check(files($EMP) === [$name] && files($HR) === [], 'Avatar NV phải nằm trong avatar/employee');
check(avatarOf($pdo, $r[1]['data']['id']) === $name, 'DB phải lưu đúng tên tệp');
check(str_contains($name, '/') === false && !str_contains($name, 'Ảnh'), 'DB không được chứa đường dẫn hoặc tên gốc');
check($r[1]['data']['avatar_url'] === "/avatar/employee/$name", 'avatar_url sai');
check(file_get_contents("$EMP/$name") === $PNG, 'Nội dung tệp lưu phải giống tệp gửi lên');
$id1 = $r[1]['data']['id'];

$r = post($base, '?profile=employee_avatar', [], [sample($JPG), 'a.jpg', 'image/jpeg']);
check($r[0] === 200 && str_ends_with($r[1]['data']['avatar'], '.jpg'), 'NV: JPG hợp lệ');
$r = post($base, '?profile=employee_avatar', [], [sample($JPG), 'a.JPEG', 'image/jpeg']);
check($r[0] === 200 && str_ends_with($r[1]['data']['avatar'], '.jpg'), 'NV: đuôi .JPEG viết hoa vẫn hợp lệ, lưu đuôi theo kiểu ảnh thật');

// HR: avatar nằm ở avatar/, cho phép gif.
$r = post($base, '?profile=hr_avatar', [], [sample($GIF), 'me.gif', 'image/gif']);
check($r[0] === 200 && str_ends_with($r[1]['data']['avatar'], '.gif'), 'HR: GIF hợp lệ');
check(in_array($r[1]['data']['avatar'], files($HR), true) && !in_array($r[1]['data']['avatar'], files($EMP), true), 'Avatar HR phải nằm trong avatar/');
check($r[1]['data']['avatar_url'] === '/avatar/' . $r[1]['data']['avatar'], 'avatar_url HR sai');
$r = post($base, '?profile=hr_avatar', [], [sample($PNG), 'me.png', 'image/png']);
check($r[0] === 200, 'HR: PNG hợp lệ');

// 2. NV không nhận gif; sai đuôi; sai nội dung.
$before = files($EMP);
$r = post($base, '?profile=employee_avatar', [], [sample($GIF), 'a.gif', 'image/gif']);
check($r[0] === 422 && errorOf($r) === $empMsg, 'NV: gif phải bị từ chối: ' . json_encode($r[1], JSON_UNESCAPED_UNICODE));
foreach ([
    'đuôi .php, nội dung PNG' => [$PNG, 'shell.php', 'image/png'],
    'đuôi .txt, nội dung PNG' => [$PNG, 'a.txt', 'image/png'],
    'không có đuôi' => [$PNG, 'avatar', 'image/png'],
    'nội dung văn bản đuôi .png, MIME giả image/png' => ['hello world', 'a.png', 'image/png'],
    'mã PHP đuôi .jpg' => ['<?php echo 1; ?>', 'a.jpg', 'image/jpeg'],
    'mã PHP gắn sau ảnh nhưng đuôi .php' => [$PNG . '<?php echo 1; ?>', 'a.php', 'image/png'],
    'nội dung GIF đuôi .png (lệch đuôi/MIME thật)' => [$GIF, 'a.png', 'image/png'],
    'nội dung PNG đuôi .jpg' => [$PNG, 'a.jpg', 'image/jpeg'],
    'tệp rỗng' => ['', 'a.png', 'image/png'],
    'HTML/SVG đuôi .png' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>', 'a.png', 'image/png'],
] as $label => [$bytes, $filename, $mime]) {
    $r = post($base, '?profile=employee_avatar', [], [sample($bytes), $filename, $mime]);
    check($r[0] === 422 && errorOf($r) === $empMsg, "NV: $label phải bị từ chối 422: " . json_encode($r[1], JSON_UNESCAPED_UNICODE));
}
check(files($EMP) === array_values($before) || count(files($EMP)) === count($before), 'Tệp bị từ chối không được để lại trên đĩa');
$rowsBefore = (int) $pdo->query('SELECT COUNT(*) FROM upload_demo')->fetchColumn();
$r = post($base, '?profile=hr_avatar', [], [sample('hello', 'x'), 'a.bmp', 'image/bmp']);
check($r[0] === 422 && errorOf($r) === $hrTypeMsg, 'HR: bmp bị từ chối với thông báo đặc tả');
check((int) $pdo->query('SELECT COUNT(*) FROM upload_demo')->fetchColumn() === $rowsBefore, 'Ảnh sai không được tạo bản ghi DB');

// Đuôi kép: lưu với tên mới + đuôi theo kiểu ảnh thật, không bao giờ giữ .php.
$r = post($base, '?profile=employee_avatar', [], [sample($PNG), 'evil.php.png', 'image/png']);
check($r[0] === 200 && str_ends_with($r[1]['data']['avatar'], '.png') && !str_contains($r[1]['data']['avatar'], 'php'), 'Đuôi kép chỉ được lưu dưới tên mới .png');
foreach (array_merge(files($EMP), files($HR)) as $f) {
    check(preg_match('/\.(jpg|png|gif)\z/', $f) === 1 && !str_contains($f, 'php'), "Tệp lạ trong thư mục ảnh: $f");
}

// 3. Dung lượng: đúng 2MB hợp lệ, hơn 2MB (kể cả 1 byte) bị chặn.
$atLimit = $PNG . str_repeat("\0", 2097152 - strlen($PNG));
$over = $atLimit . "\0";
check(strlen($atLimit) === 2097152 && strlen($over) === 2097153, 'Tệp mẫu phải đúng cỡ');
$r = post($base, '?profile=employee_avatar', [], [sample($atLimit), 'big.png', 'image/png']);
check($r[0] === 200, 'Đúng 2MB phải hợp lệ: ' . json_encode($r[1], JSON_UNESCAPED_UNICODE));
$rowsBefore = (int) $pdo->query('SELECT COUNT(*) FROM upload_demo')->fetchColumn();
$filesBefore = count(files($EMP));
$r = post($base, '?profile=employee_avatar', [], [sample($over), 'big.png', 'image/png']);
check($r[0] === 422 && errorOf($r) === $empMsg, 'NV: 2MB+1 byte bị chặn');
$r = post($base, '?profile=hr_avatar', [], [sample($over), 'big.png', 'image/png']);
check($r[0] === 422 && errorOf($r) === $hrSizeMsg, 'HR: quá 2MB báo "Avatar không vượt quá 2MB."');
check((int) $pdo->query('SELECT COUNT(*) FROM upload_demo')->fetchColumn() === $rowsBefore && count(files($EMP)) === $filesBefore, 'Ảnh quá lớn không để lại bản ghi/tệp');

// 4. Không chọn tệp: thêm mới => rỗng; sửa => giữ ảnh cũ.
$r = post($base, '?profile=employee_avatar', [], null);
check($r[0] === 200 && $r[1]['data']['avatar'] === '' && $r[1]['data']['avatar_url'] === null, 'Thêm không có ảnh: avatar rỗng');
$before = files($EMP);
$r = post($base, '?profile=employee_avatar', ['id' => (string) $id1], null);
check($r[0] === 200 && $r[1]['data']['avatar'] === $name && files($EMP) === $before, 'Sửa bỏ trống file: giữ ảnh cũ');
// Trường file có nhưng trống (trình duyệt gửi ô chọn tệp chưa chọn): cũng coi như không chọn.
$ch = curl_init("$base/avatar-demo?profile=employee_avatar");
curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Expect:', 'Origin: http://127.0.0.1:5173', 'Content-Type: multipart/form-data; boundary=XX'],
    CURLOPT_POSTFIELDS => "--XX\r\nContent-Disposition: form-data; name=\"id\"\r\n\r\n$id1\r\n--XX\r\nContent-Disposition: form-data; name=\"avatar\"; filename=\"\"\r\nContent-Type: application/octet-stream\r\n\r\n\r\n--XX--\r\n"]);
$j = json_decode((string) curl_exec($ch), true);
check(($j['data']['avatar'] ?? null) === $name, 'Ô chọn tệp để trống khi sửa: giữ ảnh cũ');

// 5. Sửa với ảnh mới: xóa ảnh cũ sau khi DB lưu xong.
$r = post($base, '?profile=employee_avatar', ['id' => (string) $id1], [sample($JPG), 'new.jpg', 'image/jpeg']);
check($r[0] === 200 && $r[1]['data']['avatar'] !== $name, 'Sửa với ảnh mới');
$new = $r[1]['data']['avatar'];
check(is_file("$EMP/$new") && !is_file("$EMP/$name") && avatarOf($pdo, $id1) === $new, 'Ảnh cũ bị xóa, ảnh mới còn, DB trỏ ảnh mới');

// 6. DB lỗi khi sửa: giữ ảnh cũ, xóa ảnh mới vừa lưu. DB lỗi khi thêm: không để file mồ côi.
$before = files($EMP);
$r = post($base, '?profile=employee_avatar', ['id' => (string) $id1, 'fail' => '1'], [sample($PNG), 'x.png', 'image/png']);
check($r[0] === 500, 'DB lỗi phải trả 500: ' . json_encode($r[1], JSON_UNESCAPED_UNICODE));
check(files($EMP) === $before && is_file("$EMP/$new") && avatarOf($pdo, $id1) === $new, 'DB lỗi khi sửa: ảnh đang dùng còn nguyên, không có tệp mới mồ côi');
check(!str_contains(json_encode($r[1]), 'DB lỗi giả lập') && !str_contains(json_encode($r[1]), $workDir), 'Thông báo lỗi không lộ chi tiết nội bộ');
$rows = (int) $pdo->query('SELECT COUNT(*) FROM upload_demo')->fetchColumn();
$r = post($base, '?profile=employee_avatar', ['fail' => '1'], [sample($PNG), 'x.png', 'image/png']);
check($r[0] === 500 && files($EMP) === $before && (int) $pdo->query('SELECT COUNT(*) FROM upload_demo')->fetchColumn() === $rows, 'DB lỗi khi thêm: không có tệp mồ côi, không có bản ghi');
$r = post($base, '?profile=employee_avatar', ['id' => (string) $id1, 'fail' => '1'], null);
check($r[0] === 500 && files($EMP) === $before && avatarOf($pdo, $id1) === $new, 'Lỗi DB khi không có ảnh mới không động tới ảnh cũ');

// 7. Nhiều tệp trong một trường.
$r = post($base, '?profile=employee_avatar', [], null, ['avatar[]' => [sample($PNG), 'a.png', 'image/png']]);
check(in_array($r[0], [200, 422], true), 'Gửi avatar[] không được gây lỗi 500');
$ch = curl_init("$base/avatar-demo?profile=employee_avatar");
curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Expect:'],
    CURLOPT_POSTFIELDS => ['avatar' => new CURLFile(sample($PNG), 'image/png', 'a.png'), 'avatar[]' => new CURLFile(sample($PNG), 'image/png', 'b.png')]]);
$raw = (string) curl_exec($ch);
check(curl_getinfo($ch, CURLINFO_RESPONSE_CODE) < 500, 'Trường trùng tên không gây lỗi 500');

// 8. Giới hạn của chính PHP: upload_max_filesize nhỏ -> 422; thân quá post_max_size -> 413.
// display_errors=0 là cấu hình chuẩn khi chạy thật: nếu bật, PHP in cảnh báo "POST Content-Length ... exceeds the limit" trước cả JSON.
$small = startServer($root, ['upload_max_filesize' => '1M', 'post_max_size' => '3M', 'display_errors' => '0', 'log_errors' => '0']);
$r = post($small, '?profile=employee_avatar', [], [sample($PNG . str_repeat("\0", 1500000)), 'm.png', 'image/png']);
check($r[0] === 422 && errorOf($r) === $empMsg, 'Vượt upload_max_filesize của PHP -> 422 đúng thông báo: ' . json_encode($r[1], JSON_UNESCAPED_UNICODE));
$r = post($small, '?profile=employee_avatar', [], [sample($PNG . str_repeat("\0", 4000000)), 'm.png', 'image/png']);
// PHP 8.6's CLI server can reject the body before the router runs.
check($r[0] === 413 && (isset($r[1]['errors']['avatar']) || (PHP_VERSION_ID >= 80600 && str_contains($r[2], 'post_max_size'))), 'Vượt post_max_size -> 413 từ API hoặc máy chủ PHP: ' . json_encode($r[1], JSON_UNESCAPED_UNICODE));

// 9. Lỗi ghi tệp: thư mục đích không tạo được (avatar là một tệp thường).
$bad = $workDir . '/badroot';
mkdir($bad, 0777, true);
file_put_contents("$bad/avatar", 'not a directory');
$brokenBase = startServer($bad, ['upload_max_filesize' => '4M', 'post_max_size' => '8M']);
$rows = (int) $pdo->query('SELECT COUNT(*) FROM upload_demo')->fetchColumn();
$r = post($brokenBase, '?profile=employee_avatar', [], [sample($PNG), 'a.png', 'image/png']);
check($r[0] === 500 && ($r[1]['message'] ?? '') === 'Không lưu được ảnh. Vui lòng thử lại.', 'Lỗi ghi tệp: 500 thông báo chung');
check(!str_contains(json_encode($r[1]), $bad) && (int) $pdo->query('SELECT COUNT(*) FROM upload_demo')->fetchColumn() === $rows, 'Lỗi ghi tệp: không lộ đường dẫn, không tạo bản ghi');
$r = post($brokenBase, '?profile=employee_avatar', ['id' => (string) $id1], [sample($PNG), 'a.png', 'image/png']);
check($r[0] === 500 && avatarOf($pdo, $id1) === $new, 'Lỗi ghi tệp khi sửa: DB và ảnh cũ không đổi');

// --- Hàm dùng trực tiếp (CLI) ---
ini_set('error_log', $workDir . '/direct-errors.log'); // lỗi cố ý được ghi log, không in ra màn hình
define('HRM_UPLOAD_ROOT', $workDir . '/direct');
require_once __DIR__ . '/../app/common/upload.php';
mkdir(HRM_UPLOAD_ROOT . '/avatar/employee', 0777, true);
check(upload_directory('hr_avatar') === HRM_UPLOAD_ROOT . '/avatar' && upload_directory('employee_avatar') === HRM_UPLOAD_ROOT . '/avatar/employee', 'Thư mục theo profile');
// Không phải tệp do HTTP tải lên (mảo $_FILES) bị từ chối.
$forged = sample($PNG);
$threw = false;
try { upload_validate('employee_avatar', ['name' => 'a.png', 'type' => 'image/png', 'tmp_name' => $forged, 'error' => 0, 'size' => 10]); }
catch (ApiException $e) { $threw = $e->status === 422; }
check($threw, '$_FILES giả (tmp_name là tệp bất kỳ trên máy) phải bị từ chối');
check(upload_validate('employee_avatar', null) === null && upload_validate('employee_avatar', ['error' => UPLOAD_ERR_NO_FILE, 'tmp_name' => '', 'name' => '']) === null, 'Không chọn tệp => null');
foreach ([UPLOAD_ERR_PARTIAL, UPLOAD_ERR_INI_SIZE] as $code) {
    $threw = null;
    try { upload_validate('employee_avatar', ['name' => 'a.png', 'tmp_name' => '', 'error' => $code, 'size' => 0]); }
    catch (ApiException $e) { $threw = $e->status; }
    check($threw === 422, "Mã lỗi upload $code => 422");
}
$threw = null;
try { upload_validate('employee_avatar', ['name' => 'a.png', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_TMP_DIR, 'size' => 0]); }
catch (ApiException $e) { $threw = $e->status; }
check($threw === 500, 'Thiếu thư mục tạm => 500');

// upload_delete chỉ xóa đúng tệp trong đúng thư mục.
$hrFile = HRM_UPLOAD_ROOT . '/avatar/hr1.png';
$empFile = HRM_UPLOAD_ROOT . '/avatar/employee/emp1.png';
file_put_contents($hrFile, $PNG);
file_put_contents($empFile, $PNG);
$outside = $workDir . '/outside.png';
file_put_contents($outside, $PNG);
foreach (['../outside.png', '../../outside.png', '../employee/emp1.png', 'employee/emp1.png', '..\\outside.png', '', '.', '..', 'a/../hr1.png', 'hr1.png.php', "hr1.png\0.php", '/etc/passwd'] as $bad) {
    check(upload_delete('hr_avatar', $bad) === false, 'upload_delete phải từ chối: ' . json_encode($bad));
}
check(is_file($hrFile) && is_file($empFile) && is_file($outside), 'Tên độc hại không được xóa tệp nào');
check(upload_delete('hr_avatar', null) === false && upload_delete('hr_avatar', 'missing.png') === false, 'Tên rỗng/không tồn tại: false, không lỗi');
check(upload_delete('employee_avatar', 'hr1.png') === false && is_file($hrFile), 'Xóa avatar NV không đụng tệp trùng tên của HR');
check(upload_delete('hr_avatar', 'hr1.png') === true && !is_file($hrFile) && is_file($empFile), 'Xóa đúng tệp HR');
check(upload_delete('employee_avatar', 'emp1.png') === true && !is_file($empFile), 'Xóa đúng tệp NV');
check(upload_avatar_url('employee_avatar', 'a1.png') === '/avatar/employee/a1.png' && upload_avatar_url('hr_avatar', 'a1.png') === '/avatar/a1.png', 'avatar_url theo profile');
check(upload_avatar_url('hr_avatar', '') === null && upload_avatar_url('hr_avatar', null) === null && upload_avatar_url('hr_avatar', '../x.png') === null && upload_avatar_url('hr_avatar', 'x.php') === null, 'avatar_url từ chối tên rỗng/độc hại');
check(upload_ini_bytes('2M') === 2097152 && upload_ini_bytes('8M') === 8388608 && upload_ini_bytes('512K') === 524288 && upload_ini_bytes('1G') === 1073741824 && upload_ini_bytes('1000') === 1000, 'upload_ini_bytes');
$threw = false;
try { upload_profile('nope'); } catch (InvalidArgumentException) { $threw = true; }
check($threw, 'Profile lạ là lỗi lập trình');

// Liên kết biểu tượng không bị theo (bỏ qua nếu hệ thống không cho tạo symlink).
$link = HRM_UPLOAD_ROOT . '/avatar/link.png';
if (@symlink($outside, $link)) {
    check(upload_delete('hr_avatar', 'link.png') === false && is_file($outside), 'Không xóa qua symlink');
    @unlink($link);
}

echo "PASS: $checks kiểm tra upload.php thành công.\n";
