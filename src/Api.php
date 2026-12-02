<?php
declare(strict_types=1);

namespace Vms;

/**
 * Helpers shared by every endpoint in public/php/api.
 * All responses use the same envelope: { success, message, data, meta }.
 */
final class Api
{
    public static function ok(mixed $data = null, string $message = '', array $meta = []): never
    {
        self::send(200, ['success' => true, 'message' => $message, 'data' => $data, 'meta' => (object) $meta]);
    }

    /** @param array<string,string> $errors field => message */
    public static function fail(string $message, int $status = 400, array $errors = []): never
    {
        $meta = $errors ? ['errors' => $errors] : [];
        self::send($status, ['success' => false, 'message' => $message, 'data' => null, 'meta' => (object) $meta]);
    }

    private static function send(int $status, array $body): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function method(string $expected): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== $expected) {
            header('Allow: ' . $expected);
            self::fail('Method not allowed.', 405);
        }
        if ($expected === 'POST') {
            self::checkCsrf();
        }
    }

    /** JSON body for application/json requests, otherwise form fields. */
    public static function input(): array
    {
        $type = $_SERVER['CONTENT_TYPE'] ?? '';
        if (str_starts_with($type, 'application/json')) {
            $data = json_decode((string) file_get_contents('php://input'), true);
            return is_array($data) ? $data : [];
        }
        return $_POST;
    }

    public static function str(array $in, string $key): string
    {
        return trim((string) ($in[$key] ?? ''));
    }

    public static function query(string $key, string $default = ''): string
    {
        return trim((string) ($_GET[$key] ?? $default));
    }

    // --- Session / auth ------------------------------------------------------

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name('vms_session');
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => ($_SERVER['HTTPS'] ?? '') === 'on',
        ]);
        session_start();
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
        }
    }

    public static function csrfToken(): string
    {
        self::startSession();
        return $_SESSION['csrf'];
    }

    private static function checkCsrf(): void
    {
        $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!is_string($sent) || !hash_equals(self::csrfToken(), $sent)) {
            self::fail('Your session has expired. Refresh the page and try again.', 419);
        }
    }

    /** The signed-in user with their company and access rights, or null. */
    public static function currentUser(): ?array
    {
        self::startSession();
        $id = $_SESSION['user_id'] ?? null;
        if (!$id) {
            return null;
        }
        return Database::one(
            'SELECT u.id, u.first_name, u.last_name, u.name, u.initials, u.email, u.mobile, u.role, u.team, u.avatar,
                    u.access_tickets, u.access_vehicles, u.access_po, u.po_can_create, u.po_can_approve, u.po_approval_limit,
                    u.account_company_id, c.name AS company_name, c.fy_start_month, c.vehicle_reg_on_po
               FROM users u JOIN account_companies c ON c.id = u.account_company_id
              WHERE u.id = ? AND u.active = 1',
            [$id]
        );
    }

    /** @param string $module tickets|vehicles|po, or empty for pages everyone can open */
    public static function requireUser(string $module = '', bool $admin = false): array
    {
        $user = self::currentUser();
        if (!$user) {
            self::fail('Please sign in to continue.', 401);
        }
        if ($module !== '' && !$user['access_' . $module]) {
            self::fail('You do not have access to this module.', 403);
        }
        if ($admin && $user['role'] !== 'admin') {
            self::fail('Only an administrator can do this.', 403);
        }
        return $user;
    }
}
