<?php
declare(strict_types=1);

final class AdminController
{
    private BankService $bank;
    public function __construct() { $this->bank = new BankService(); }

    public function dashboard(): void
    {
        $user = Auth::requireRole('admin');
        $stats = Database::fetchOne("SELECT (SELECT COUNT(*) FROM users WHERE role = 'customer') AS customers,
            (SELECT COUNT(*) FROM users WHERE role = 'customer' AND status = 'pending') AS pending_customers,
            (SELECT COUNT(*) FROM accounts WHERE status = 'active') AS active_accounts,
            (SELECT COALESCE(SUM(balance),0) FROM accounts) AS total_balance,
            (SELECT COALESCE(SUM(held_balance),0) FROM accounts) AS total_held,
            (SELECT COUNT(*) FROM transactions WHERE status = 'pending') AS review_queue,
            (SELECT COUNT(*) FROM transactions WHERE status = 'scheduled') AS scheduled,
            (SELECT COUNT(*) FROM contact_messages WHERE status = 'new') AS messages,
            (SELECT COALESCE(SUM(amount),0) FROM transactions WHERE status = 'completed' AND DATE(created_at) = CURDATE()) AS today_volume");
        $recentUsers = Database::fetchAll("SELECT id, name, email, status, created_at FROM users WHERE role = 'customer' ORDER BY created_at DESC, id DESC LIMIT 6");
        $queue = Database::fetchAll($this->listSelect() . " WHERE t.status IN ('pending', 'scheduled') ORDER BY t.created_at ASC LIMIT 8");
        $volume = Database::fetchAll('SELECT DATE(created_at) AS day, COALESCE(SUM(amount),0) AS total FROM transactions WHERE status = "completed" AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) GROUP BY DATE(created_at) ORDER BY day');
        $totals = array_column($volume, 'total', 'day');
        $chart = [];
        for ($i = 6; $i >= 0; $i--) { $day = date('Y-m-d', strtotime('-' . $i . ' days')); $chart[] = ['day' => $day, 'label' => date('D', strtotime($day)), 'total' => (float) ($totals[$day] ?? 0)]; }
        render('admin/dashboard', compact('user', 'stats', 'recentUsers', 'queue', 'chart'));
    }

    public function customers(): void
    {
        $user = Auth::requireRole('admin');
        $search = trim((string) ($_GET['search'] ?? ''));
        $status = (string) ($_GET['status'] ?? 'all');
        if (!in_array($status, ['all', 'pending', 'active', 'suspended'], true)) $status = 'all';
        $where = ["u.role = 'customer'"]; $params = [];
        if ($search !== '') { $where[] = '(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)'; for ($i = 0; $i < 3; $i++) $params[] = '%' . $search . '%'; }
        if ($status !== 'all') { $where[] = 'u.status = ?'; $params[] = $status; }
        $customers = Database::fetchAll('SELECT u.*, COUNT(DISTINCT a.id) AS account_count, COALESCE(SUM(a.balance),0) AS total_balance FROM users u LEFT JOIN accounts a ON a.user_id = u.id WHERE ' . implode(' AND ', $where) . ' GROUP BY u.id ORDER BY u.created_at DESC, u.id DESC LIMIT 300', $params);
        render('admin/customers', compact('user', 'customers', 'search', 'status'));
    }

    public function customerDetails(): void
    {
        $user = Auth::requireRole('admin');
        $customer = $this->customer((int) ($_GET['id'] ?? 0));
        if (!$customer) { http_response_code(404); render('errors/404'); return; }
        $accounts = Database::fetchAll('SELECT a.*, (a.balance - a.held_balance) AS available_balance FROM accounts a WHERE a.user_id = ? ORDER BY a.id', [$customer['id']]);
        $transactions = Database::fetchAll($this->listSelect() . ' WHERE sa.user_id = ? OR ra.user_id = ? ORDER BY t.created_at DESC, t.id DESC LIMIT 50', [$customer['id'], $customer['id']]);
        render('admin/customer_details', compact('user', 'customer', 'accounts', 'transactions'));
    }

    public function updateCustomer(): void
    {
        $user = Auth::requireRole('admin');
        if (!isPost()) redirect('admin-customers');
        verifyCsrf();
        $id = (int) ($_POST['customer_id'] ?? 0);
        $customer = $this->customer($id);
        if (!$customer) { flash('danger', 'Customer not found.'); redirect('admin-customers'); }
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'verify') {
            if ($customer['status'] !== 'pending') { flash('warning', 'Only pending customer profiles can be verified here.'); redirect('admin-customer', ['id' => $id]); }
            try {
                $result = Database::transaction(function () use ($customer, $user): array {
                    Database::fetchAll('SELECT id FROM accounts WHERE user_id = ? ORDER BY id FOR UPDATE', [$customer['id']]);
                    $fresh = Database::fetchOne("SELECT * FROM users WHERE id = ? AND role = 'customer' FOR UPDATE", [$customer['id']]);
                    if (!$fresh || $fresh['status'] !== 'pending') throw new DomainException('Customer status changed; refresh and try again.');
                    $name = trim((string) ($_POST['name'] ?? $fresh['name']));
                    $address = trim((string) ($_POST['address'] ?? $fresh['address']));
                    $city = trim((string) ($_POST['city'] ?? $fresh['city']));
                    $state = trim((string) ($_POST['state'] ?? $fresh['state']));
                    $pincode = trim((string) ($_POST['pincode'] ?? $fresh['pincode']));
                    if (strlen($name) < 2 || strlen($address) < 5 || !$city || !$state || !validatePincode($pincode)) throw new DomainException('Verify a complete profile: name, address, city, state, and 6-digit PIN code.');
                    $type = (string) ($_POST['account_type'] ?? 'savings');
                    if (!in_array($type, ['savings', 'current'], true)) throw new DomainException('Choose savings or current account.');
                    $depositCents = moneyToCents($_POST['opening_deposit'] ?? '0');
                    if ($depositCents > 10000000000) throw new DomainException('Opening deposit must be between ₹0 and ₹10,00,00,000.');
                    Database::query("UPDATE users SET name = ?, address = ?, city = ?, state = ?, pincode = ?, status = 'active' WHERE id = ?", [$name, $address, $city, $state, $pincode, $fresh['id']]);
                    $accountId = $this->insertAccount((int) $fresh['id'], $type, $depositCents, (int) $user['id']);
                    notifyUser((int) $fresh['id'], 'Welcome to NexaBank', 'Your profile is verified and account ' . maskAccount(Database::fetchOne('SELECT account_number FROM accounts WHERE id = ?', [$accountId])['account_number']) . ' is active. All funds are simulated.');
                    return ['account_id' => $accountId];
                });
                logActivity('customer_verify', 'Verified customer #' . $id . ' and created account #' . $result['account_id'], (int) $user['id']);
                flash('success', 'Customer verified. The selected account was created with a simulated opening deposit.');
            } catch (DomainException $exception) { flash('danger', $exception->getMessage()); }
        } elseif ($action === 'status') {
            $status = (string) ($_POST['status'] ?? '');
            if (!in_array($status, ['active', 'suspended'], true) || $customer['status'] === 'pending') flash('danger', 'Choose active or suspended for an already verified customer.');
            else {
                try {
                    Database::transaction(function () use ($id, $status): void {
                        Database::fetchAll('SELECT id FROM accounts WHERE user_id = ? ORDER BY id FOR UPDATE', [$id]);
                        $fresh = Database::fetchOne("SELECT status FROM users WHERE id = ? AND role = 'customer' FOR UPDATE", [$id]);
                        if (!$fresh || $fresh['status'] === 'pending') throw new DomainException('Customer status cannot be changed while pending.');
                        Database::query('UPDATE users SET status = ? WHERE id = ?', [$status, $id]);
                        Database::query('UPDATE accounts SET status = ? WHERE user_id = ? AND status <> "closed"', [$status, $id]);
                        notifyUser($id, 'Account access ' . $status, $status === 'suspended' ? 'Your NexaBank demo access and outgoing account activity are suspended. Contact the administrator.' : 'Your demo customer access has been restored.');
                    });
                    logActivity('customer_status', 'Customer #' . $id . ' set to ' . $status, (int) $user['id']);
                    flash('success', 'Customer and linked account access updated.');
                } catch (DomainException $exception) { flash('danger', $exception->getMessage()); }
            }
        } else flash('danger', 'Invalid customer action.');
        redirect('admin-customer', ['id' => $id]);
    }

    public function accounts(): void
    {
        $user = Auth::requireRole('admin');
        $search = trim((string) ($_GET['search'] ?? ''));
        $status = (string) ($_GET['status'] ?? 'all');
        if (!in_array($status, ['all', 'active', 'suspended', 'closed'], true)) $status = 'all';
        $where = ['1=1']; $params = [];
        if ($search !== '') { $where[] = '(a.account_number LIKE ? OR u.name LIKE ? OR u.email LIKE ?)'; for ($i = 0; $i < 3; $i++) $params[] = '%' . $search . '%'; }
        if ($status !== 'all') { $where[] = 'a.status = ?'; $params[] = $status; }
        $accounts = Database::fetchAll('SELECT a.*, u.name AS customer_name, u.email, u.status AS owner_status, (a.balance - a.held_balance) AS available_balance FROM accounts a JOIN users u ON u.id = a.user_id WHERE ' . implode(' AND ', $where) . ' ORDER BY a.created_at DESC LIMIT 300', $params);
        $customers = Database::fetchAll("SELECT id, name, email FROM users WHERE role = 'customer' AND status = 'active' ORDER BY name");
        render('admin/accounts', compact('user', 'accounts', 'search', 'status', 'customers'));
    }

    public function createAccount(): void
    {
        $user = Auth::requireRole('admin');
        if (!isPost()) redirect('admin-accounts');
        verifyCsrf();
        $customerId = filter_var($_POST['customer_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $customer = $customerId ? $this->customer((int) $customerId) : null;
        $type = (string) ($_POST['account_type'] ?? '');
        try { $depositCents = moneyToCents($_POST['opening_deposit'] ?? '0'); }
        catch (DomainException $exception) { flash('danger', $exception->getMessage()); redirect('admin-accounts'); }
        if (!$customer || $customer['status'] !== 'active') flash('danger', 'Select an active customer.');
        elseif (!in_array($type, ['savings', 'current'], true)) flash('danger', 'Choose savings or current.');
        elseif ($depositCents > 10000000000) flash('danger', 'Opening deposit must be between ₹0 and ₹10,00,00,000.');
        else {
            try {
                $accountId = Database::transaction(fn(): int => $this->insertAccount((int) $customer['id'], $type, $depositCents, (int) $user['id']));
                $number = Database::fetchOne('SELECT account_number FROM accounts WHERE id = ?', [$accountId])['account_number'];
                notifyUser((int) $customer['id'], 'New demo account opened', 'Account ' . maskAccount($number) . ' was opened by the administrator. Balances are simulated.');
                logActivity('account_create', 'Opened ' . $type . ' account ' . maskAccount($number), (int) $user['id']);
                flash('success', 'Account ' . $number . ' created successfully.');
            } catch (DomainException $exception) { flash('danger', $exception->getMessage()); }
        }
        redirect('admin-accounts');
    }

    public function updateAccount(): void
    {
        $user = Auth::requireRole('admin');
        if (!isPost()) redirect('admin-accounts');
        verifyCsrf();
        $id = (int) ($_POST['account_id'] ?? 0);
        $status = (string) ($_POST['status'] ?? '');
        if (!in_array($status, ['active', 'suspended', 'closed'], true)) { flash('danger', 'Invalid account status.'); redirect('admin-accounts'); }
        try {
            Database::transaction(function () use ($id, $status): void {
                $account = Database::fetchOne('SELECT * FROM accounts WHERE id = ? FOR UPDATE', [$id]);
                if (!$account) throw new DomainException('Account not found.');
                $owner = Database::fetchOne('SELECT status FROM users WHERE id = ? FOR UPDATE', [$account['user_id']]);
                $account['owner_status'] = $owner['status'] ?? 'missing';
                if ($status === 'closed' && (databaseMoneyToCents($account['balance']) !== 0 || databaseMoneyToCents($account['held_balance']) !== 0 || (int) Database::fetchOne('SELECT COUNT(*) AS total FROM transactions WHERE (sender_account_id = ? OR recipient_account_id = ?) AND status IN ("pending", "scheduled")', [$id, $id])['total'])) throw new DomainException('Close only zero-balance accounts with no pending or scheduled holds.');
                if ($account['owner_status'] !== 'active' && $status === 'active') throw new DomainException('Activate the customer before activating this account.');
                Database::query('UPDATE accounts SET status = ? WHERE id = ?', [$status, $id]);
                notifyUser((int) $account['user_id'], 'Account status updated', 'Account ' . maskAccount($account['account_number']) . ' is now ' . $status . '.');
            });
            logActivity('account_status', 'Account #' . $id . ' set to ' . $status, (int) $user['id']);
            flash('success', 'Account status updated. Existing ledger history is preserved.');
        } catch (DomainException $exception) { flash('danger', $exception->getMessage()); }
        redirect('admin-accounts');
    }

    public function transactions(): void
    {
        $user = Auth::requireRole('admin');
        [$where, $params, $filters] = $this->filters($_GET);
        $transactions = Database::fetchAll($this->listSelect() . ' WHERE ' . $where . ' ORDER BY t.created_at DESC, t.id DESC LIMIT 400', $params);
        render('admin/transactions', compact('user', 'transactions', 'filters'));
    }

    public function transactionDetails(): void
    {
        $user = Auth::requireRole('admin');
        $transaction = $this->bank->find((int) ($_GET['id'] ?? 0));
        if (!$transaction) { http_response_code(404); render('errors/404'); return; }
        $events = transactionEvents((int) $transaction['id']);
        $ledger = Database::fetchAll('SELECT l.*, a.account_number, u.name AS customer_name FROM ledger_entries l JOIN accounts a ON a.id = l.account_id JOIN users u ON u.id = a.user_id WHERE l.transaction_id = ? ORDER BY l.id', [$transaction['id']]);
        render('admin/transaction_details', compact('user', 'transaction', 'events', 'ledger'));
    }

    public function reviewTransaction(): void
    {
        $user = Auth::requireRole('admin');
        if (!isPost()) redirect('admin-transactions');
        verifyCsrf();
        $id = (int) ($_POST['transaction_id'] ?? 0);
        $action = (string) ($_POST['action'] ?? '');
        $decision = ['approve' => 'completed', 'reject' => 'rejected'][$action] ?? '';
        $note = trim((string) ($_POST['review_note'] ?? ''));
        try {
            $result = $this->bank->review($id, $decision, $user, $note);
            flash('success', 'Transaction ' . $result['reference'] . ' is now ' . $result['status'] . '. ' . ($action === 'approve' ? 'Ledger entries and balance settlement were committed atomically.' : 'Any reserved hold was released.'));
        } catch (DomainException $exception) { flash('danger', $exception->getMessage()); }
        redirect('admin-transaction', ['id' => $id]);
    }

    public function reports(): void
    {
        $user = Auth::requireRole('admin');
        $range = (int) ($_GET['range'] ?? 30);
        if (!in_array($range, [7, 30, 90], true)) $range = 30;
        $daily = Database::fetchAll('SELECT DATE(created_at) AS day, COUNT(*) AS count, COALESCE(SUM(CASE WHEN status = "completed" THEN amount ELSE 0 END),0) AS volume FROM transactions WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY) GROUP BY DATE(created_at) ORDER BY day', [$range]);
        $statuses = Database::fetchAll('SELECT status, COUNT(*) AS count, COALESCE(SUM(amount),0) AS amount FROM transactions GROUP BY status ORDER BY status');
        $types = Database::fetchAll('SELECT transaction_type, COUNT(*) AS count, COALESCE(SUM(CASE WHEN status = "completed" THEN amount ELSE 0 END),0) AS volume FROM transactions GROUP BY transaction_type ORDER BY transaction_type');
        $accountTypes = Database::fetchAll('SELECT account_type, COUNT(*) AS accounts, COALESCE(SUM(balance),0) AS balance, COALESCE(SUM(held_balance),0) AS held FROM accounts GROUP BY account_type ORDER BY account_type');
        $topCustomers = Database::fetchAll('SELECT u.id, u.name, u.email, COUNT(DISTINCT a.id) AS accounts, COALESCE(SUM(a.balance),0) AS balance FROM users u JOIN accounts a ON a.user_id = u.id WHERE u.role = "customer" GROUP BY u.id ORDER BY balance DESC LIMIT 10');
        $reconciliation = Database::fetchOne('SELECT (SELECT COALESCE(SUM(balance),0) FROM accounts) AS balances, (SELECT COALESCE(SUM(held_balance),0) FROM accounts) AS holds, (SELECT COALESCE(SUM(CASE WHEN entry_type = "debit" THEN amount ELSE -amount END),0) FROM ledger_entries) AS net_debits, (SELECT COUNT(*) FROM transactions WHERE status = "completed") AS completed');
        render('admin/reports', compact('user', 'range', 'daily', 'statuses', 'types', 'accountTypes', 'topCustomers', 'reconciliation'));
    }

    public function messages(): void
    {
        $user = Auth::requireRole('admin');
        $messages = Database::fetchAll('SELECT * FROM contact_messages ORDER BY created_at DESC LIMIT 200');
        render('admin/messages', compact('user', 'messages'));
    }

    public function updateMessage(): void
    {
        $user = Auth::requireRole('admin');
        if (!isPost()) redirect('admin-messages');
        verifyCsrf();
        $id = (int) ($_POST['message_id'] ?? 0);
        $status = (string) ($_POST['status'] ?? 'new');
        if (!in_array($status, ['new', 'read', 'resolved'], true)) $status = 'new';
        Database::query('UPDATE contact_messages SET status = ? WHERE id = ?', [$status, $id]);
        flash('success', 'Support message status updated.');
        redirect('admin-messages');
    }

    public function settings(): void
    {
        $user = Auth::requireRole('admin');
        $settings = getSettings();
        render('admin/settings', compact('user', 'settings'));
    }

    public function updateSettings(): void
    {
        $user = Auth::requireRole('admin');
        if (!isPost()) redirect('admin-settings');
        verifyCsrf();
        try {
            $perTransaction = moneyToCents($_POST['per_transaction_limit'] ?? '');
            $daily = moneyToCents($_POST['daily_limit'] ?? '');
            $review = moneyToCents($_POST['review_threshold'] ?? '');
        } catch (DomainException $exception) {
            flash('danger', $exception->getMessage());
            redirect('admin-settings');
        }
        $horizon = filter_var($_POST['schedule_horizon_days'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 365]]);
        if ($perTransaction < 100 || $daily < $perTransaction || $review < 0 || $review > $perTransaction) flash('danger', 'Limits are invalid: daily must be at least per-transaction; review must be between ₹0 and per-transaction.');
        elseif ($horizon === false) flash('danger', 'Schedule horizon must be between 1 and 365 days.');
        else {
            Database::transaction(function () use ($perTransaction, $daily, $review, $horizon): void {
                foreach (['per_transaction_limit' => centsToMoney($perTransaction), 'daily_limit' => centsToMoney($daily), 'review_threshold' => centsToMoney($review), 'schedule_horizon_days' => (string) $horizon] as $key => $value) Database::query('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)', [$key, $value]);
            });
            logActivity('settings_update', 'Updated transaction limits and scheduling horizon', (int) $user['id']);
            flash('success', 'Banking policy settings updated. Existing transactions retain their original review requirements.');
        }
        redirect('admin-settings');
    }

    public function activity(): void
    {
        $user = Auth::requireRole('admin');
        $logs = Database::fetchAll('SELECT l.*, u.name, u.email FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.created_at DESC, l.id DESC LIMIT 300');
        render('admin/activity', compact('user', 'logs'));
    }

    private function customer(int $id): ?array
    {
        return Database::fetchOne("SELECT * FROM users WHERE id = ? AND role = 'customer'", [$id]) ?: null;
    }

    private function insertAccount(int $customerId, string $type, int $depositCents, int $actorId): int
    {
        $cents = $depositCents;
        if ($cents < 0) throw new DomainException('Opening deposit cannot be negative.');
        Database::fetchAll('SELECT id FROM accounts WHERE user_id = ? ORDER BY id FOR UPDATE', [$customerId]);
        $customer = Database::fetchOne("SELECT id FROM users WHERE id = ? AND role = 'customer' AND status = 'active' FOR UPDATE", [$customerId]);
        if (!$customer) throw new DomainException('Only an active customer can receive a new account.');
        if ((int) Database::fetchOne('SELECT COUNT(*) AS total FROM accounts WHERE user_id = ?', [$customerId])['total'] >= 5) throw new DomainException('A customer can have at most 5 demo accounts.');
        $prefix = $type === 'current' ? '2' : '1';
        for ($attempt = 0; $attempt < 20; $attempt++) {
            try {
                $number = $prefix . str_pad((string) random_int(0, 99999999999), 11, '0', STR_PAD_LEFT);
                $accountId = Database::insert('INSERT INTO accounts (user_id, account_number, account_type, balance, status) VALUES (?, ?, ?, ?, "active")', [$customerId, $number, $type, centsToMoney($cents)]);
                if ($cents > 0) {
                    $reference = 'NB' . date('YmdHis') . strtoupper(bin2hex(random_bytes(3)));
                    $transactionId = Database::insert('INSERT INTO transactions (reference, transaction_type, recipient_account_id, amount, description, status, client_reference, created_by, reviewed_by, reviewed_at) VALUES (?, "deposit", ?, ?, "Administrator opening deposit (simulated)", "completed", ?, ?, ?, NOW())', [$reference, $accountId, centsToMoney($cents), 'ADMIN-OPEN-' . $accountId . '-' . $reference, $actorId, $actorId]);
                    Database::insert('INSERT INTO ledger_entries (transaction_id, account_id, entry_type, amount, balance_after, available_after, description) VALUES (?, ?, "credit", ?, ?, ?, "Administrator opening deposit (simulated)")', [$transactionId, $accountId, centsToMoney($cents), centsToMoney($cents), centsToMoney($cents)]);
                    Database::insert('INSERT INTO transaction_events (transaction_id, status, note, changed_by) VALUES (?, "completed", "Opening deposit recorded", ?)', [$transactionId, $actorId]);
                }
                return $accountId;
            } catch (PDOException $exception) {
                if ($exception->getCode() !== '23000' || $attempt === 19) throw $exception;
            }
        }
        throw new DomainException('Could not allocate a unique account number.');
    }

    private function listSelect(): string
    {
        return 'SELECT t.*, sa.account_number AS sender_account_number, sa.user_id AS sender_user_id, su.name AS sender_name, ra.account_number AS recipient_account_number, ra.user_id AS recipient_user_id, ru.name AS recipient_name FROM transactions t LEFT JOIN accounts sa ON sa.id = t.sender_account_id LEFT JOIN users su ON su.id = sa.user_id LEFT JOIN accounts ra ON ra.id = t.recipient_account_id LEFT JOIN users ru ON ru.id = ra.user_id';
    }

    private function filters(array $source): array
    {
        $where = ['1=1']; $params = [];
        $filters = ['status' => (string) ($source['status'] ?? 'all'), 'type' => (string) ($source['type'] ?? 'all'), 'search' => trim((string) ($source['search'] ?? '')), 'from' => (string) ($source['from'] ?? ''), 'to' => (string) ($source['to'] ?? '')];
        if (!in_array($filters['status'], ['all', 'pending', 'scheduled', 'completed', 'rejected', 'cancelled'], true)) $filters['status'] = 'all';
        if (!in_array($filters['type'], ['all', 'deposit', 'withdrawal', 'transfer'], true)) $filters['type'] = 'all';
        if ($filters['status'] !== 'all') { $where[] = 't.status = ?'; $params[] = $filters['status']; }
        if ($filters['type'] !== 'all') { $where[] = 't.transaction_type = ?'; $params[] = $filters['type']; }
        if ($filters['search'] !== '') { $where[] = '(t.reference LIKE ? OR t.description LIKE ? OR sa.account_number LIKE ? OR ra.account_number LIKE ? OR su.name LIKE ? OR ru.name LIKE ?)'; for ($i = 0; $i < 6; $i++) $params[] = '%' . $filters['search'] . '%'; }
        foreach (['from' => '>=', 'to' => '<='] as $key => $operator) if ($this->validDate($filters[$key])) { $where[] = 'DATE(t.created_at) ' . $operator . ' ?'; $params[] = $filters[$key]; } else $filters[$key] = '';
        return [implode(' AND ', $where), $params, $filters];
    }

    private function validDate(string $date): bool
    {
        $parsed = DateTime::createFromFormat('!Y-m-d', $date);
        return $parsed && $parsed->format('Y-m-d') === $date;
    }
}
