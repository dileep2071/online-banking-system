<?php
declare(strict_types=1);

final class Auth
{
    public static function user(): ?array
    {
        if (empty($_SESSION['user_id'])) return null;
        $user = Database::fetchOne('SELECT id, name, email, phone, role, address, city, state, pincode, avatar, status, created_at FROM users WHERE id = ? LIMIT 1', [(int) $_SESSION['user_id']]);
        if (!$user || $user['status'] !== 'active') {
            self::logout();
            return null;
        }
        return $user;
    }

    public static function check(): bool { return self::user() !== null; }
    public static function isAdmin(): bool { $user = self::user(); return $user !== null && $user['role'] === 'admin'; }

    public static function requireLogin(): array
    {
        $user = self::user();
        if (!$user) {
            flash('warning', 'Please sign in to continue to your secure banking workspace.');
            redirect('login');
        }
        return $user;
    }

    public static function requireRole(string $role): array
    {
        $user = self::requireLogin();
        if ($user['role'] !== $role) {
            http_response_code(403);
            render('errors/403', ['user' => $user]);
            exit;
        }
        return $user;
    }

    public static function attempt(string $email, string $password): array
    {
        $user = Database::fetchOne('SELECT * FROM users WHERE email = ? LIMIT 1', [$email]);
        if (!$user || !password_verify($password, $user['password'])) return ['success' => false, 'message' => 'The email or password is incorrect.'];
        if ($user['status'] === 'pending') return ['success' => false, 'message' => 'Your customer profile is awaiting administrator verification.'];
        if ($user['status'] !== 'active') return ['success' => false, 'message' => 'This profile is suspended. Contact NexaBank support.'];
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['role'] = $user['role'];
        unset($_SESSION['login_attempts'], $_SESSION['login_window']);
        logActivity('login', 'User signed in', (int) $user['id']);
        return ['success' => true, 'user' => $user];
    }

    public static function verifyTransactionPin(int $userId, string $pin): bool
    {
        $now = time();
        $attemptKey = 'pin_attempts_' . $userId;
        $windowKey = 'pin_window_' . $userId;
        $window = (int) ($_SESSION[$windowKey] ?? $now);
        $attempts = (int) ($_SESSION[$attemptKey] ?? 0);
        if ($now - $window > 900) { $window = $now; $attempts = 0; }
        if ($attempts >= 5) return false;

        $validFormat = preg_match('/^[0-9]{4,6}$/', $pin) === 1;
        $user = $validFormat ? Database::fetchOne('SELECT transaction_pin FROM users WHERE id = ?', [$userId]) : null;
        $valid = $user && !empty($user['transaction_pin']) && password_verify($pin, $user['transaction_pin']);
        if ($valid) {
            unset($_SESSION[$attemptKey], $_SESSION[$windowKey]);
            return true;
        }

        $_SESSION[$windowKey] = $window;
        $_SESSION[$attemptKey] = $attempts + 1;
        logActivity('pin_failed', 'Invalid transaction PIN attempt', $userId);
        return false;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
    }
}
