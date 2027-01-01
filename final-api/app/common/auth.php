<?php
declare(strict_types=1);

require_once __DIR__ . '/api.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/upload.php';

/**
 * Khởi tạo session an toàn dùng chung cho toàn bộ API.
 * Dùng SameSite=Lax để hoạt động ổn định qua cookie trên localhost/127.0.0.1 (HTTP).
 */
function auth_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

/**
 * Lấy hoặc khởi tạo CSRF token gắn với session hiện tại.
 */
function auth_csrf_token(): string
{
    auth_start_session();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Kiểm tra header X-CSRF-Token đối với các request làm thay đổi dữ liệu.
 */
function auth_verify_csrf(): void
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
        return;
    }

    auth_start_session();
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

    if (!is_string($sessionToken) || $sessionToken === ''
        || !is_string($headerToken) || $headerToken === ''
        || !hash_equals($sessionToken, $headerToken)
    ) {
        throw new ApiException(403, 'CSRF token không hợp lệ hoặc đã hết hạn.');
    }
}

/**
 * Lưu thông tin xác thực vào session tách riêng theo vai trò (admin/user/employee)
 * và cấp CSRF token mới.
 */
function auth_login_session(array $authData): string
{
    auth_start_session();
    session_regenerate_id(true);

    $role = (string) ($authData['role'] ?? '');
    $sessionKey = match ($role) {
        'admin' => 'admin',
        'hr' => 'user',
        'employee' => 'employee',
        default => throw new InvalidArgumentException('Vai trò session không hợp lệ.'),
    };

    if (empty($authData['login_at'])) {
        $authData['login_at'] = date('Y-m-d H:i');
    }

    $_SESSION = [
        $sessionKey => $authData,
        'csrf_token' => bin2hex(random_bytes(32)),
    ];
    return $_SESSION['csrf_token'];
}

/**
 * Hủy toàn bộ session và xóa cookie phiên.
 */
function auth_logout_session(): void
{
    auth_start_session();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}

/**
 * Xác thực người dùng hiện tại, đọc lại trạng thái mới nhất từ DB và kiểm tra vai trò.
 *
 * @param string[]|null $allowedRoles Danh sách vai trò cho phép: ['admin', 'hr', 'employee']
 * @param bool $verifyCsrf Có kiểm tra X-CSRF-Token với request ghi hay không
 * @return array Thông tin phiên đã xác thực từ DB
 */
function require_auth(?array $allowedRoles = null, bool $verifyCsrf = true, ?PDO $pdo = null): array
{
    auth_start_session();
    $sessionAuth = null;

    if ($allowedRoles === ['admin']) {
        $sessionAuth = $_SESSION['admin'] ?? null;
    } elseif ($allowedRoles === ['hr']) {
        $sessionAuth = $_SESSION['user'] ?? null;
    } elseif ($allowedRoles === ['employee']) {
        $sessionAuth = $_SESSION['employee'] ?? null;
    } else {
        foreach (['admin', 'user', 'employee'] as $key) {
            if (!empty($_SESSION[$key]) && is_array($_SESSION[$key])) {
                $sessionAuth = $_SESSION[$key];
                break;
            }
        }
    }

    if (!is_array($sessionAuth) || empty($sessionAuth['role']) || empty($sessionAuth['id'])) {
        if ($allowedRoles !== null && (!empty($_SESSION['admin']) || !empty($_SESSION['user']) || !empty($_SESSION['employee']))) {
            throw new ApiException(403, 'Bạn không có quyền truy cập chức năng này.');
        }
        throw new ApiException(401, 'Bạn chưa đăng nhập hoặc phiên làm việc đã hết hạn.');
    }

    if ($verifyCsrf) {
        auth_verify_csrf();
    }

    $role = (string) $sessionAuth['role'];
    $id = (int) $sessionAuth['id'];
    $pdo = $pdo ?? db();
    $verified = null;

    if ($role === 'admin') {
        $stmt = $pdo->prepare(
            'SELECT id, login_id, actived_flag FROM admins WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        if ($row && (int) $row['actived_flag'] === 1) {
            $verified = [
                'role' => 'admin',
                'id' => (int) $row['id'],
                'admin_id' => (int) $row['id'],
                'login_id' => $row['login_id'],
                'name' => $row['login_id'],
                'company_id' => null,
                'employee_id' => null,
            ];
        }
    } elseif ($role === 'hr') {
        $companyId = (int) ($sessionAuth['company_id'] ?? 0);
        $stmt = $pdo->prepare(
            'SELECT u.id, u.email, u.name, u.avatar, u.status, u.company_id,
                    c.code AS company_code, c.name AS company_name
             FROM users u
             INNER JOIN companies c ON c.id = u.company_id
             WHERE u.id = :id AND u.company_id = :company_id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'company_id' => $companyId]);
        $row = $stmt->fetch();

        if ($row && (int) $row['status'] === 1) {
            $verified = [
                'role' => 'hr',
                'id' => (int) $row['id'],
                'user_id' => (int) $row['id'],
                'email' => $row['email'],
                'name' => $row['name'],
                'avatar' => $row['avatar'],
                'company_id' => (int) $row['company_id'],
                'company_code' => $row['company_code'],
                'company_name' => $row['company_name'],
                'employee_id' => null,
            ];
        }
    } elseif ($role === 'employee') {
        $companyId = (int) ($sessionAuth['company_id'] ?? 0);
        $stmt = $pdo->prepare(
            'SELECT e.id, e.code, e.name, e.email, e.avatar, e.status,
                    (e.password IS NOT NULL) AS has_password,
                    e.company_id, e.department_id,
                    c.code AS company_code, c.name AS company_name,
                    u.status AS hr_status
             FROM employees e
             INNER JOIN companies c ON c.id = e.company_id
             INNER JOIN users u ON u.company_id = c.id
             WHERE e.id = :id AND e.company_id = :company_id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id, 'company_id' => $companyId]);
        $row = $stmt->fetch();

        // Khóa tài khoản HR = khóa cả công ty; NV nghỉ việc hoặc chưa đặt mật khẩu cũng bị chặn.
        if ($row
            && (int) $row['status'] === 1
            && (int) $row['has_password'] === 1
            && (int) $row['hr_status'] === 1
        ) {
            $verified = [
                'role' => 'employee',
                'id' => (int) $row['id'],
                'employee_id' => (int) $row['id'],
                'code' => $row['code'],
                'email' => $row['email'],
                'name' => $row['name'],
                'avatar' => $row['avatar'],
                'department_id' => $row['department_id'] !== null ? (int) $row['department_id'] : null,
                'company_id' => (int) $row['company_id'],
                'company_code' => $row['company_code'],
                'company_name' => $row['company_name'],
            ];
        }
    }

    if ($verified === null) {
        auth_logout_session();
        throw new ApiException(403, 'Tài khoản hoặc công ty đã bị khóa hoặc ngừng hoạt động.');
    }

    if ($allowedRoles !== null && !in_array($verified['role'], $allowedRoles, true)) {
        throw new ApiException(403, 'Bạn không có quyền truy cập chức năng này.');
    }

    $verified['avatar_url'] = $role === 'admin' ? null
        : upload_avatar_url($role === 'hr' ? 'hr_avatar' : 'employee_avatar', $verified['avatar'] ?? null);
    $verified['login_at'] = isset($sessionAuth['login_at']) ? (string) $sessionAuth['login_at'] : null;
    $verified['csrf_token'] = auth_csrf_token();
    return $verified;
}

function require_admin(bool $verifyCsrf = true, ?PDO $pdo = null): array
{
    return require_auth(['admin'], $verifyCsrf, $pdo);
}

function require_hr(bool $verifyCsrf = true, ?PDO $pdo = null): array
{
    return require_auth(['hr'], $verifyCsrf, $pdo);
}

function require_employee(bool $verifyCsrf = true, ?PDO $pdo = null): array
{
    return require_auth(['employee'], $verifyCsrf, $pdo);
}

function require_company_member(bool $verifyCsrf = true, ?PDO $pdo = null): array
{
    return require_auth(['hr', 'employee'], $verifyCsrf, $pdo);
}

/**
 * Đối chiếu mật khẩu thuần với chuỗi hash lưu trong DB.
 */
function auth_verify_password(string $plainPassword, string $storedHash): bool
{
    return password_verify($plainPassword, $storedHash);
}
