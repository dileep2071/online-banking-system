<?php
declare(strict_types=1);

final class AuthController
{
    public function login(): void
    {
        if (Auth::check()) redirect(Auth::isAdmin() ? 'admin-dashboard' : 'dashboard');
        $errors = [];
        $email = '';
        if (isPost()) {
            verifyCsrf();
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $password = (string) ($_POST['password'] ?? '');
            $window = (int) ($_SESSION['login_window'] ?? time());
            $attempts = (int) ($_SESSION['login_attempts'] ?? 0);
            if (time() - $window > 900) { $window = time(); $attempts = 0; }
            if ($attempts >= 5) $errors[] = 'Too many login attempts. Please wait 15 minutes and try again.';
            elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') $errors[] = 'Enter a valid email and password.';
            else {
                $result = Auth::attempt($email, $password);
                if ($result['success']) {
                    flash('success', 'Secure sign-in completed. Welcome, ' . $result['user']['name'] . '.');
                    redirect($result['user']['role'] === 'admin' ? 'admin-dashboard' : 'dashboard');
                }
                $_SESSION['login_window'] = $window;
                $_SESSION['login_attempts'] = $attempts + 1;
                $errors[] = $result['message'];
                logActivity('login_failed', 'Failed login for ' . $email);
            }
        }
        render('auth/login', compact('errors', 'email'));
    }

    public function register(): void
    {
        if (Auth::check()) redirect(Auth::isAdmin() ? 'admin-dashboard' : 'dashboard');
        $errors = [];
        $old = ['name' => '', 'email' => '', 'phone' => '', 'address' => '', 'city' => '', 'state' => '', 'pincode' => ''];
        if (isPost()) {
            verifyCsrf();
            foreach (array_keys($old) as $key) $old[$key] = trim((string) ($_POST[$key] ?? ''));
            $old['email'] = strtolower($old['email']);
            $password = (string) ($_POST['password'] ?? '');
            $confirmation = (string) ($_POST['password_confirmation'] ?? '');
            $pin = (string) ($_POST['transaction_pin'] ?? '');
            $pinConfirmation = (string) ($_POST['pin_confirmation'] ?? '');
            if (strlen($old['name']) < 2) $errors[] = 'Enter your full name.';
            if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
            if (!preg_match('/^[0-9+ -]{10,20}$/', $old['phone'])) $errors[] = 'Enter a valid phone number.';
            if (strlen($old['address']) < 5 || !$old['city'] || !$old['state']) $errors[] = 'Enter your complete address, city, and state.';
            if (!validatePincode($old['pincode'])) $errors[] = 'Enter a valid 6-digit PIN code.';
            if (strlen($password) < 8 || strlen($password) > 72 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) $errors[] = 'Password must be 8–72 characters with a letter and a number.';
            if ($password !== $confirmation) $errors[] = 'Password confirmation does not match.';
            if (!preg_match('/^[0-9]{4,6}$/', $pin)) $errors[] = 'Transaction PIN must contain 4–6 digits.';
            if ($pin !== $pinConfirmation) $errors[] = 'Transaction PIN confirmation does not match.';
            if ($pin === $password) $errors[] = 'Transaction PIN must be different from your login password.';
            if (empty($_POST['terms'])) $errors[] = 'Please accept the educational simulation terms.';
            if (!$errors && Database::fetchOne('SELECT id FROM users WHERE email = ?', [$old['email']])) $errors[] = 'This email is already registered.';
            if (!$errors) {
                try {
                    $userId = Database::insert('INSERT INTO users (name, email, phone, password, transaction_pin, role, address, city, state, pincode, status) VALUES (?, ?, ?, ?, ?, "customer", ?, ?, ?, ?, "pending")',
                        [$old['name'], $old['email'], $old['phone'], password_hash($password, PASSWORD_DEFAULT), password_hash($pin, PASSWORD_DEFAULT), $old['address'], $old['city'], $old['state'], $old['pincode']]);
                    notifyAdmins('New customer verification', $old['name'] . ' is awaiting profile approval and account creation.');
                    logActivity('register', 'Customer registration pending verification', $userId);
                    flash('success', 'Profile submitted. An administrator must verify it and create your first account.');
                    redirect('login');
                } catch (PDOException $exception) {
                    if ($exception->getCode() === '23000') $errors[] = 'This email is already registered.';
                    else throw $exception;
                }
            }
        }
        render('auth/register', compact('errors', 'old'));
    }

    public function logout(): void
    {
        if (!isPost()) redirect('home');
        verifyCsrf();
        $user = Auth::user();
        if ($user) logActivity('logout', 'User signed out', (int) $user['id']);
        Auth::logout();
        flash('success', 'You have been signed out securely.');
        redirect('home');
    }

    public function profile(): void
    {
        $user = Auth::requireLogin();
        $errors = [];
        if (isPost()) {
            verifyCsrf();
            $name = trim((string) ($_POST['name'] ?? ''));
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $address = trim((string) ($_POST['address'] ?? ''));
            $city = trim((string) ($_POST['city'] ?? ''));
            $state = trim((string) ($_POST['state'] ?? ''));
            $pincode = trim((string) ($_POST['pincode'] ?? ''));
            if (strlen($name) < 2) $errors[] = 'Please enter your full name.';
            if (!preg_match('/^[0-9+ -]{10,20}$/', $phone)) $errors[] = 'Enter a valid phone number.';
            if (strlen($address) < 5 || !$city || !$state) $errors[] = 'Complete your address, city, and state.';
            if (!validatePincode($pincode)) $errors[] = 'Enter a valid 6-digit PIN code.';
            try { $avatar = uploadAvatar($_FILES['avatar'] ?? [], (int) $user['id']); }
            catch (RuntimeException $exception) { $errors[] = $exception->getMessage(); $avatar = null; }
            if (!$errors) {
                if ($avatar) {
                    Database::query('UPDATE users SET name = ?, phone = ?, address = ?, city = ?, state = ?, pincode = ?, avatar = ? WHERE id = ?', [$name, $phone, $address, $city, $state, $pincode, $avatar, $user['id']]);
                    if ($user['avatar'] && is_file(STORAGE_PATH . '/uploads/avatars/' . basename($user['avatar']))) unlink(STORAGE_PATH . '/uploads/avatars/' . basename($user['avatar']));
                } else Database::query('UPDATE users SET name = ?, phone = ?, address = ?, city = ?, state = ?, pincode = ? WHERE id = ?', [$name, $phone, $address, $city, $state, $pincode, $user['id']]);
                logActivity('profile_update', 'Profile details updated', (int) $user['id']);
                flash('success', 'Your profile has been updated.');
                redirect('profile');
            }
            $user = array_merge($user, compact('name', 'phone', 'address', 'city', 'state', 'pincode'));
        }
        render('customer/profile', ['user' => $user, 'errors' => $errors]);
    }

    public function changePassword(): void
    {
        $user = Auth::requireLogin();
        if (!isPost()) redirect('profile');
        verifyCsrf();
        $current = (string) ($_POST['current_password'] ?? '');
        $password = (string) ($_POST['new_password'] ?? '');
        $confirmation = (string) ($_POST['password_confirmation'] ?? '');
        $record = Database::fetchOne('SELECT password FROM users WHERE id = ?', [$user['id']]);
        if (!$record || !password_verify($current, $record['password'])) flash('danger', 'Your current password is incorrect.');
        elseif (strlen($password) < 8 || strlen($password) > 72 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) flash('danger', 'New password must be 8–72 characters with a letter and a number.');
        elseif ($password !== $confirmation) flash('danger', 'The new password confirmation does not match.');
        else {
            Database::query('UPDATE users SET password = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            session_regenerate_id(true);
            logActivity('password_change', 'Account password changed', (int) $user['id']);
            flash('success', 'Password changed successfully.');
        }
        redirect('profile');
    }

    public function changePin(): void
    {
        $user = Auth::requireRole('customer');
        if (!isPost()) redirect('profile');
        verifyCsrf();
        $current = (string) ($_POST['current_pin'] ?? '');
        $pin = (string) ($_POST['new_pin'] ?? '');
        $confirmation = (string) ($_POST['pin_confirmation'] ?? '');
        if (!Auth::verifyTransactionPin((int) $user['id'], $current)) flash('danger', 'Your current transaction PIN is incorrect or temporarily locked.');
        elseif (!preg_match('/^[0-9]{4,6}$/', $pin)) flash('danger', 'New transaction PIN must contain 4–6 digits.');
        elseif ($pin !== $confirmation) flash('danger', 'The new transaction PIN confirmation does not match.');
        else {
            Database::query('UPDATE users SET transaction_pin = ? WHERE id = ?', [password_hash($pin, PASSWORD_DEFAULT), $user['id']]);
            session_regenerate_id(true);
            logActivity('pin_change', 'Transaction PIN changed', (int) $user['id']);
            flash('success', 'Transaction PIN changed successfully.');
        }
        redirect('profile');
    }

    public function notifications(): void
    {
        $user = Auth::requireLogin();
        if (isPost()) {
            verifyCsrf();
            Database::query('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$user['id']]);
            redirect('notifications');
        }
        $notifications = Database::fetchAll('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100', [$user['id']]);
        render('customer/notifications', compact('user', 'notifications'));
    }
}
