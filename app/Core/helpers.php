<?php
declare(strict_types=1);

function e(mixed $value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function render(string $view, array $data = []): void
{
    extract($data, EXTR_SKIP);
    $viewFile = APP_PATH . '/Views/' . $view . '.php';
    if (!is_file($viewFile)) throw new RuntimeException('View not found: ' . $view);
    ob_start();
    require $viewFile;
    $content = ob_get_clean();
    require APP_PATH . '/Views/layout.php';
}
function url(string $route = 'home', array $params = []): string { return 'index.php?' . http_build_query(array_merge(['r' => $route], $params)); }
function asset(string $path): string { return 'assets/' . ltrim($path, '/'); }
function redirect(string $route = 'home', array $params = []): never { header('Location: ' . url($route, $params)); exit; }
function isPost(): bool { return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'; }
function flash(string $type, string $message): void { $_SESSION['flashes'][] = ['type' => $type, 'message' => $message]; }
function flashes(): array { $items = $_SESSION['flashes'] ?? []; unset($_SESSION['flashes']); return $items; }
function csrfToken(): string { if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); return $_SESSION['csrf_token']; }
function csrfField(): string { return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">'; }
function verifyCsrf(bool $ajax = false): void
{
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (is_string($token) && hash_equals(csrfToken(), $token)) return;
    if ($ajax) jsonResponse(['success' => false, 'message' => 'Your session expired. Refresh and try again.'], 419);
    http_response_code(419);
    exit('Your session expired. Please go back, refresh the page, and try again.');
}
function jsonResponse(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}
function formatDate(?string $date, string $format = 'd M Y'): string
{
    if (!$date) return '—';
    $timestamp = strtotime($date);
    return $timestamp ? date($format, $timestamp) : (string) $date;
}
function databaseMoneyToCents(mixed $amount): int
{
    $value = trim((string) $amount);
    if (!preg_match('/^(-?)([0-9]+)(?:\.([0-9]{1,2}))?$/', $value, $matches)) throw new DomainException('Invalid decimal amount read from storage.');
    $significant = ltrim($matches[2], '0');
    if (strlen($significant) > 16) throw new DomainException('The stored decimal amount is too large to calculate safely.');
    $rupees = $significant === '' ? '0' : $significant;
    $cents = ((int) $rupees * 100) + (int) str_pad($matches[3] ?? '', 2, '0');
    return $matches[1] === '-' ? -$cents : $cents;
}
function money(mixed $amount): string
{
    if (is_string($amount) && preg_match('/^-?[0-9]+(?:\.[0-9]{1,2})?$/', trim($amount))) {
        $cents = databaseMoneyToCents($amount);
        $absolute = abs($cents);
        return '₹' . ($cents < 0 ? '-' : '') . number_format(intdiv($absolute, 100), 0, '.', ',') . '.' . str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }
    return '₹' . number_format((float) $amount, 2, '.', ',');
}
function moneyPlain(mixed $amount): string
{
    if (is_string($amount) && preg_match('/^-?[0-9]+(?:\.[0-9]{1,2})?$/', trim($amount))) {
        $cents = databaseMoneyToCents($amount);
        $absolute = abs($cents);
        return ($cents < 0 ? '-' : '') . number_format(intdiv($absolute, 100), 0, '.', '') . '.' . str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }
    return number_format((float) $amount, 2, '.', '');
}
function moneyToCents(mixed $amount): int
{
    $value = trim((string) $amount);
    if (!preg_match('/^[0-9]+(?:\.[0-9]{1,2})?$/', $value)) throw new DomainException('Enter a valid amount with up to two decimal places.');
    [$rupees, $paise] = array_pad(explode('.', $value, 2), 2, '');
    $significantRupees = ltrim($rupees, '0');
    if (strlen($significantRupees) > 10) throw new DomainException('The amount is too large for this demonstration system.');
    $normalizedRupees = $significantRupees === '' ? '0' : $significantRupees;
    $cents = ((int) $normalizedRupees * 100) + (int) str_pad($paise, 2, '0');
    if ($cents > 100000000000) throw new DomainException('The amount is too large for this demonstration system.');
    return $cents;
}
function transactionAmountToCents(mixed $amount): int
{
    $cents = moneyToCents($amount);
    if ($cents < 100) throw new DomainException('The minimum transaction amount is ₹1.00.');
    return $cents;
}
function centsToMoney(int $cents): string
{
    $absolute = abs($cents);
    return ($cents < 0 ? '-' : '') . intdiv($absolute, 100) . '.' . str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
}
function subtractMoney(mixed $first, mixed $second): string
{
    return centsToMoney(databaseMoneyToCents($first) - databaseMoneyToCents($second));
}
function statusClass(string $status): string
{
    return match ($status) {
        'completed', 'active', 'approved', 'read', 'replied', 'success' => 'success',
        'pending', 'scheduled', 'review', 'suspended', 'warning', 'new' => 'warning',
        'rejected', 'cancelled', 'failed', 'closed', 'danger' => 'danger',
        'processing', 'info' => 'info',
        default => 'neutral',
    };
}
function statusLabel(string $status): string { return ucwords(str_replace('_', ' ', $status)); }
function generateTransactionRef(): string { return 'NB' . date('ymdHis') . strtoupper(bin2hex(random_bytes(3))); }
function generateClientToken(): string { return bin2hex(random_bytes(16)); }
function generateAccountNumber(): string
{
    do { $number = (string) random_int(100000000000, 999999999999); }
    while (Database::fetchOne('SELECT id FROM accounts WHERE account_number = ?', [$number]));
    return $number;
}
function maskAccount(string $number): string { return '•••• •••• ' . substr($number, -4); }
function logActivity(string $action, string $description, ?int $userId = null): void
{
    try {
        Database::insert('INSERT INTO activity_logs (user_id, action, description, ip_address) VALUES (?, ?, ?, ?)', [$userId ?? ($_SESSION['user_id'] ?? null), $action, $description, $_SERVER['REMOTE_ADDR'] ?? 'local']);
    } catch (Throwable $exception) { error_log('Activity log failed: ' . $exception->getMessage()); }
}
function notifyUser(int $userId, string $title, string $message, string $type = 'info'): void
{
    Database::insert('INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, ?)', [$userId, $title, $message, $type]);
}
function notifyAdmins(string $title, string $message): void
{
    Database::query('INSERT INTO notifications (user_id, title, message, type) SELECT id, ?, ?, "info" FROM users WHERE role = "admin" AND status = "active"', [$title, $message]);
}
function getSettings(): array
{
    $rows = Database::fetchAll('SELECT setting_key, setting_value, updated_at FROM settings ORDER BY setting_key');
    $settings = [];
    foreach ($rows as $row) $settings[$row['setting_key']] = $row['setting_value'];
    return $settings;
}
function setting(string $key, string $default = ''): string
{
    static $settings = null;
    if ($settings === null) {
        try { $settings = array_column(Database::fetchAll('SELECT setting_key, setting_value FROM settings'), 'setting_value', 'setting_key'); }
        catch (Throwable $exception) { $settings = []; }
    }
    return (string) ($settings[$key] ?? $default);
}
function transactionEvents(int $transactionId): array
{
    return Database::fetchAll('SELECT ev.*, u.name AS changed_by_name FROM transaction_events ev LEFT JOIN users u ON u.id = ev.changed_by WHERE ev.transaction_id = ? ORDER BY ev.created_at ASC, ev.id ASC', [$transactionId]);
}
function uploadAvatar(array $file, int $userId): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) throw new RuntimeException('The profile photo could not be uploaded.');
    if (($file['size'] ?? 0) > 2 * 1024 * 1024) throw new RuntimeException('Profile photo must be smaller than 2 MB.');
    $mime = mime_content_type($file['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extensions[$mime])) throw new RuntimeException('Use a JPG, PNG, or WebP image for your profile photo.');
    $imageInfo = @getimagesize($file['tmp_name']);
    if (!$imageInfo || ($imageInfo['mime'] ?? '') !== $mime || $imageInfo[0] > 2000 || $imageInfo[1] > 2000) throw new RuntimeException('The profile photo is not a valid image within the 2000 × 2000 pixel limit.');
    $directory = STORAGE_PATH . '/uploads/avatars';
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) throw new RuntimeException('Avatar storage is not writable.');
    $filename = 'user-' . $userId . '-' . bin2hex(random_bytes(8)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $filename)) throw new RuntimeException('The profile photo could not be saved.');
    return $filename;
}
function avatarUrl(?string $filename): string { return $filename ? 'media.php?type=avatars&file=' . rawurlencode($filename) : ''; }
function initials(string $name): string { $parts = preg_split('/\s+/', trim($name)) ?: []; return strtoupper(substr($parts[0] ?? 'U', 0, 1) . substr($parts[1] ?? '', 0, 1)); }
function validatePincode(string $pincode): bool { return (bool) preg_match('/^[0-9]{6}$/', $pincode); }

function processDueTransfers(): array
{
    $results = [];
    $ids = Database::fetchAll("SELECT id FROM transactions WHERE status = 'scheduled' AND scheduled_for IS NOT NULL AND scheduled_for <= NOW() ORDER BY scheduled_for, id LIMIT 25");
    $bank = new BankService();
    foreach ($ids as $row) {
        try { $results[] = $bank->processScheduled((int) $row['id']); }
        catch (Throwable $exception) { error_log('Scheduled transaction ' . $row['id'] . ' failed: ' . $exception->getMessage()); }
    }
    return $results;
}

function icon(string $name, int $size = 20): string
{
    $paths = [
        'home' => '<path d="M3 11.5 12 4l9 7.5"/><path d="M5.5 10v10h13V10M9 20v-6h6v6"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/>',
        'card' => '<rect x="2.5" y="5" width="19" height="14" rx="3"/><path d="M2.5 10h19M6 15h4"/>',
        'transfer' => '<path d="M4 7h14m-4-4 4 4-4 4M20 17H6m4 4-4-4 4-4"/>',
        'wallet' => '<path d="M4 6.5h14a2 2 0 0 1 2 2V19H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h12v3.5"/><path d="M15 11h7v5h-7a2.5 2.5 0 0 1 0-5Z"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/>',
        'lock' => '<rect x="4" y="10" width="16" height="11" rx="3"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/>',
        'bell' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 13h8M8 17h6"/>',
        'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.88l.06.06-2.83 2.83-.06-.06A1.7 1.7 0 0 0 15 19.4a1.7 1.7 0 0 0-1 .6 1.7 1.7 0 0 0-.4 1.1V21h-4v-.09A1.7 1.7 0 0 0 8.6 19.4a1.7 1.7 0 0 0-1.88.34l-.06.06-2.83-2.83.06-.06A1.7 1.7 0 0 0 4.6 15a1.7 1.7 0 0 0-1.6-1H3v-4h.09A1.7 1.7 0 0 0 4.6 9a1.7 1.7 0 0 0-.34-1.88l-.06-.06 2.83-2.83.06.06A1.7 1.7 0 0 0 9 4.6a1.7 1.7 0 0 0 1-1.6V3h4v.09A1.7 1.7 0 0 0 15 4.6a1.7 1.7 0 0 0 1.88-.34l.06-.06 2.83 2.83-.06.06A1.7 1.7 0 0 0 19.4 9a1.7 1.7 0 0 0 1.6 1h.09v4H21a1.7 1.7 0 0 0-1.6 1Z"/>',
        'logout' => '<path d="M10 17l5-5-5-5M15 12H3M15 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'arrow' => '<path d="M5 12h14m-6-6 6 6-6 6"/>',
        'check' => '<path d="m5 12 4 4L19 6"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'search' => '<circle cx="10.5" cy="10.5" r="7.5"/><path d="m16 16 5 5"/>',
        'download' => '<path d="M12 3v12m-5-5 5 5 5-5M4 19h16"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'close' => '<path d="m6 6 12 12M18 6 6 18"/>',
        'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'phone' => '<path d="M22 16.9v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.69 2.8a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.9.33 1.84.56 2.8.69A2 2 0 0 1 22 16.9Z"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7h.01"/>',
        'trash' => '<path d="M3 6h18M8 6V4h8v2M19 6l-1 15H6L5 6M10 11v5M14 11v5"/>',
    ];
    $path = $paths[$name] ?? $paths['info'];
    return '<svg class="icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
}
