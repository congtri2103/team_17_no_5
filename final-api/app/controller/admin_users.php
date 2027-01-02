<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/../common/mail.php';
require_once __DIR__ . '/common.php';

if (is_file(__DIR__ . '/../common/upload.php')) {
    require_once __DIR__ . '/../common/upload.php';
}

function admin_generate_password(int $length = 10): string
{
    $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $lower = 'abcdefghijkmnopqrstuvwxyz';
    $digits = '23456789';
    $all = $upper . $lower . $digits;

    $chars = [
        $upper[random_int(0, strlen($upper) - 1)],
        $lower[random_int(0, strlen($lower) - 1)],
        $digits[random_int(0, strlen($digits) - 1)],
    ];
    for ($i = count($chars); $i < $length; $i++) {
        $chars[] = $all[random_int(0, strlen($all) - 1)];
    }
    for ($i = count($chars) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
    }
    return implode('', $chars);
}

function admin_users_api(?PDO $pdo = null, ?callable $mailer = null): never
{
    api_init();
    $method = require_method(['GET', 'POST']);
    $pdo ??= db();
    $mailer ??= 'hrm_send_mail';
    require_admin(true, $pdo);

    if ($method === 'GET') {
        $f = $_GET + ['status' => '', 'q' => '', 'reset_requested' => '', 'per_page' => '10'];
        if (array_diff(array_keys($f), ['status', 'q', 'reset_requested', 'page', 'per_page'])
            || !in_array((string) $f['per_page'], ['10', '20'], true)
            || !in_array((string) $f['status'], ['', '0', '1', '2'], true)
            || !in_array((string) $f['reset_requested'], ['', '0', '1'], true)
        ) {
            throw new ApiException(422, 'Bộ lọc không hợp lệ.');
        }

        $where = ' WHERE 1=1';
        $params = [];
        if ($f['status'] !== '') {
            $where .= ' AND u.status = ?';
            $params[] = (int) $f['status'];
        }
        if ($f['reset_requested'] === '1') {
            $where .= ' AND u.reset_requested = 1';
        }
        $q = search_keyword($f);
        if ($q !== '') {
            $where .= ' AND (LOCATE(?, u.email) > 0 OR LOCATE(?, u.name) > 0)';
            $params[] = $q;
            $params[] = $q;
        }

        $page = pagination_params($f);
        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM users u' . $where);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = 'SELECT u.id, u.company_id, c.code AS company_code, c.name AS company_name,
                       u.email, u.name, u.avatar, u.status, u.reset_requested,
                       u.reset_requested_at, u.last_login, u.created
                FROM users u
                INNER JOIN companies c ON c.id = u.company_id'
            . $where
            . ' ORDER BY u.created DESC, u.id DESC LIMIT ' . $page['per_page'] . ' OFFSET ' . $page['offset'];
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $items = $stmt->fetchAll();
        foreach ($items as $index => $item) {
            $items[$index]['avatar'] = upload_avatar_url('hr_avatar', $item['avatar']);
        }

        json_response(true, 'Danh sách tài khoản công ty.', [
            'items' => $items,
            'pagination' => [
                'page' => $page['page'],
                'per_page' => $page['per_page'],
                'total' => $total,
                'total_pages' => max(1, (int) ceil($total / $page['per_page'])),
            ],
        ]);
    }

    $body = read_json_body();
    $action = (string) ($body['action'] ?? '');
    if (!in_array($action, ['lock', 'unlock', 'delete', 'reset_password'], true)) {
        throw new ApiException(422, 'Thao tác không hợp lệ.');
    }
    $id = positive_integer($body['id'] ?? null, 'id');

    if ($action === 'lock' || $action === 'unlock') {
        $newStatus = $action === 'lock' ? 2 : 1;
        $expectedStatus = $action === 'lock' ? 1 : 2;
        $stmt = $pdo->prepare('UPDATE users SET status = :new_status WHERE id = :id AND status = :expected');
        $stmt->execute(['new_status' => $newStatus, 'id' => $id, 'expected' => $expectedStatus]);
        if ($stmt->rowCount() !== 1) {
            throw new ApiException(409, 'Trạng thái tài khoản đã thay đổi hoặc không hợp lệ.');
        }
        json_response(true, $action === 'lock' ? 'Đã khóa tài khoản công ty.' : 'Đã mở khóa tài khoản công ty.', null);
    }

    if ($action === 'delete') {
        $pdo->beginTransaction();
        try {
            $uStmt = $pdo->prepare('SELECT id, company_id, avatar FROM users WHERE id = :id FOR UPDATE');
            $uStmt->execute(['id' => $id]);
            $userRow = $uStmt->fetch();
            if (!$userRow) {
                $pdo->rollBack();
                throw new ApiException(404, 'Không tìm thấy tài khoản.');
            }
            $cid = (int) $userRow['company_id'];

            $empStmt = $pdo->prepare('SELECT COUNT(*) FROM employees WHERE company_id = :cid');
            $empStmt->execute(['cid' => $cid]);
            if ((int) $empStmt->fetchColumn() > 0) {
                $pdo->rollBack();
                throw new ApiException(409, 'Công ty đã có dữ liệu nhân viên, không thể xóa. Hãy khóa tài khoản.');
            }

            $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $id]);
            $pdo->prepare('DELETE FROM departments WHERE company_id = :cid')->execute(['cid' => $cid]);
            $pdo->prepare('DELETE FROM companies WHERE id = :cid')->execute(['cid' => $cid]);
            $pdo->commit();

            $avatar = $userRow['avatar'] ?? null;
            if (is_string($avatar) && $avatar !== '' && !str_contains($avatar, '..') && !preg_match('/^https?:\/\//i', $avatar)) {
                try {
                    if (function_exists('upload_delete')) {
                        upload_delete('hr_avatar', $avatar);
                    } else {
                        $root = defined('HRM_UPLOAD_ROOT') ? rtrim((string) HRM_UPLOAD_ROOT, '/\\') : dirname(__DIR__, 2) . '/web';
                        $avatarPath = $root . '/avatar/' . basename($avatar);
                        if (is_file($avatarPath)) {
                            @unlink($avatarPath);
                        }
                    }
                } catch (\Throwable $e) {
                    error_log('admin_users avatar delete failed: ' . $e->getMessage());
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ((int) ($e->errorInfo[1] ?? 0) === 1451 || (string) $e->getCode() === '23000') {
                throw new ApiException(409, 'Công ty đã có dữ liệu liên quan, không thể xóa. Hãy khóa tài khoản.');
            }
            throw $e;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        json_response(true, 'Đã xóa tài khoản công ty.', null);
    }

    // reset_password
    $plainPassword = admin_generate_password(10);
    $hash = password_hash($plainPassword, PASSWORD_DEFAULT);

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id, email, name, reset_requested FROM users WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            $pdo->rollBack();
            throw new ApiException(404, 'Không tìm thấy tài khoản.');
        }
        if ((int) $row['reset_requested'] !== 1) {
            $pdo->rollBack();
            throw new ApiException(409, 'Tài khoản không có yêu cầu cấp lại mật khẩu.');
        }

        $upd = $pdo->prepare('UPDATE users SET password = :hash, reset_requested = 0 WHERE id = :id AND reset_requested = 1');
        $upd->execute(['hash' => $hash, 'id' => $id]);
        if ($upd->rowCount() !== 1) {
            $pdo->rollBack();
            throw new ApiException(409, 'Yêu cầu đã được xử lý trước đó.');
        }

        $html = '<p>Xin chào ' . htmlspecialchars((string) $row['name'], ENT_QUOTES, 'UTF-8') . ',</p>'
            . '<p>Mật khẩu mới cho tài khoản HR của bạn là: <strong>' . htmlspecialchars($plainPassword, ENT_QUOTES, 'UTF-8') . '</strong></p>'
            . '<p>Vui lòng đăng nhập và đổi lại mật khẩu sau khi vào hệ thống.</p>';

        $mailResult = $mailer((string) $row['email'], (string) $row['name'], '[Quản lý nhân sự (HRM)] Mật khẩu mới của bạn', $html);
        if (empty($mailResult['ok'])) {
            $pdo->rollBack();
            error_log('[Admin Reset Password] Gửi mail thất bại cho user #' . $id);
            throw new ApiException(500, 'Không gửi được email mật khẩu mới. Đã hủy thay đổi.');
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    json_response(true, 'Đã cấp lại mật khẩu và gửi qua email cho HR.', null);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    admin_users_api();
}
