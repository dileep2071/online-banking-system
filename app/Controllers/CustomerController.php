<?php
declare(strict_types=1);

final class CustomerController
{
    private BankService $bank;
    public function __construct() { $this->bank = new BankService(); }

    public function dashboard(): void
    {
        $user = Auth::requireRole('customer');
        $stats = $this->stats((int) $user['id']);
        $accounts = $this->getAccounts((int) $user['id']);
        $recent = Database::fetchAll($this->listSelect() . ' WHERE (sa.user_id = ? OR ra.user_id = ?) ORDER BY t.created_at DESC, t.id DESC LIMIT 6', [$user['id'], $user['id']]);
        $notifications = Database::fetchAll('SELECT * FROM notifications WHERE user_id = ? ORDER BY is_read ASC, created_at DESC LIMIT 5', [$user['id']]);
        $chart = $this->chart((int) $user['id'], $accounts);
        render('customer/dashboard', compact('user', 'stats', 'accounts', 'recent', 'notifications', 'chart'));
    }

    public function accounts(): void
    {
        $user = Auth::requireRole('customer');
        $accounts = $this->getAccounts((int) $user['id']);
        foreach ($accounts as &$account) {
            $account['open_holds'] = (int) (Database::fetchOne('SELECT COUNT(*) AS total FROM transactions WHERE sender_account_id = ? AND status IN ("pending", "scheduled")', [$account['id']])['total'] ?? 0);
        }
        unset($account);
        render('customer/accounts', compact('user', 'accounts'));
    }

    public function transferForm(): void
    {
        $user = Auth::requireRole('customer');
        $this->renderTransfer($user, $this->transferOld($_GET), []);
    }

    public function transferStore(): void
    {
        $user = Auth::requireRole('customer');
        if (!isPost()) redirect('transfer');
        verifyCsrf();
        $old = $this->transferOld($_POST);
        $errors = [];
        if (!Auth::verifyTransactionPin((int) $user['id'], (string) ($_POST['transaction_pin'] ?? ''))) $errors[] = 'Transaction PIN is incorrect or temporarily locked. No money or hold was changed.';
        if (!$errors) {
            try {
                $result = $this->bank->createTransfer($_POST, $user);
                unset($_SESSION['transfer_client_reference']);
                flash($result['duplicate'] ? 'warning' : 'success', $result['duplicate'] ? 'This submission was already processed. No duplicate transfer was created.' : 'Transaction ' . $result['reference'] . ' is ' . $result['status'] . '. Available balance and holds were updated atomically.');
                redirect('transaction-details', ['id' => $result['id']]);
            } catch (DomainException $exception) {
                unset($_SESSION['transfer_client_reference']);
                $errors[] = $exception->getMessage();
            }
        }
        $this->renderTransfer($user, $old, $errors);
    }

    public function adjustmentForm(string $type): void
    {
        $user = Auth::requireRole('customer');
        $this->renderAdjustment($user, $type, ['account_id' => '', 'amount' => '', 'description' => $type === 'deposit' ? 'Simulated add-money deposit' : 'Simulated cash withdrawal'], []);
    }

    public function adjustmentStore(): void
    {
        $user = Auth::requireRole('customer');
        if (!isPost()) redirect('dashboard');
        verifyCsrf();
        $type = (string) ($_POST['type'] ?? '');
        if (!in_array($type, ['deposit', 'withdrawal'], true)) { flash('danger', 'Invalid simulation type.'); redirect('dashboard'); }
        $old = ['account_id' => $_POST['account_id'] ?? '', 'amount' => $_POST['amount'] ?? '', 'description' => trim((string) ($_POST['description'] ?? ''))];
        $errors = [];
        if (!Auth::verifyTransactionPin((int) $user['id'], (string) ($_POST['transaction_pin'] ?? ''))) $errors[] = 'Transaction PIN is incorrect or temporarily locked. No balance was changed.';
        if (!$errors) {
            try {
                $result = $this->bank->createAdjustment($type, $_POST, $user);
                unset($_SESSION['adjustment_client_reference_' . $type]);
                flash($result['duplicate'] ? 'warning' : 'success', $result['duplicate'] ? 'This simulation was already processed; no duplicate entry was created.' : 'External simulation ' . $result['reference'] . ' completed. No real money moved.');
                redirect('transaction-details', ['id' => $result['id']]);
            } catch (DomainException $exception) {
                unset($_SESSION['adjustment_client_reference_' . $type]);
                $errors[] = $exception->getMessage();
            }
        }
        $this->renderAdjustment($user, $type, $old, $errors);
    }

    public function transactions(): void
    {
        $user = Auth::requireRole('customer');
        [$where, $params, $filters] = $this->filters($user, $_GET);
        $transactions = Database::fetchAll($this->listSelect() . ' WHERE ' . $where . ' ORDER BY t.created_at DESC, t.id DESC LIMIT 300', $params);
        render('customer/transactions', ['user' => $user, 'transactions' => $transactions, 'filters' => $filters]);
    }

    public function show(): void
    {
        $user = Auth::requireRole('customer');
        $transaction = $this->bank->find((int) ($_GET['id'] ?? 0));
        if (!$transaction) { http_response_code(404); render('errors/404'); return; }
        if (!$this->bank->canView($transaction, $user)) { http_response_code(403); render('errors/403'); return; }
        $events = transactionEvents((int) $transaction['id']);
        $ledger = Database::fetchAll('SELECT l.*, a.account_number FROM ledger_entries l JOIN accounts a ON a.id = l.account_id WHERE l.transaction_id = ? ORDER BY l.id', [$transaction['id']]);
        render('customer/transaction_details', compact('user', 'transaction', 'events', 'ledger'));
    }

    public function cancel(): void
    {
        $user = Auth::requireRole('customer');
        if (!isPost()) redirect('transactions');
        verifyCsrf();
        $id = (int) ($_POST['transaction_id'] ?? 0);
        try {
            $result = $this->bank->cancelOwn($id, $user, trim((string) ($_POST['note'] ?? '')));
            flash('success', 'Transaction ' . $result['reference'] . ' was cancelled and its hold released.');
        } catch (DomainException $exception) { flash('danger', $exception->getMessage()); }
        redirect('transaction-details', ['id' => $id]);
    }

    public function statement(): void
    {
        $user = Auth::requireRole('customer');
        $accounts = $this->getAccounts((int) $user['id']);
        $accountId = (int) ($_GET['account_id'] ?? ($accounts[0]['id'] ?? 0));
        $account = null;
        foreach ($accounts as $option) if ((int) $option['id'] === $accountId) $account = $option;
        if (!$account) { http_response_code(404); render('errors/404'); return; }
        $from = (string) ($_GET['from'] ?? date('Y-m-01'));
        $to = (string) ($_GET['to'] ?? date('Y-m-d'));
        if (!$this->validDate($from) || !$this->validDate($to) || $from > $to) { $from = date('Y-m-01'); $to = date('Y-m-d'); }
        $openingCents = databaseMoneyToCents(Database::fetchOne("SELECT COALESCE(SUM(CASE WHEN entry_type = 'credit' THEN amount ELSE -amount END),0) AS total FROM ledger_entries WHERE account_id = ? AND created_at < ?", [$accountId, $from . ' 00:00:00'])['total'] ?? '0');
        $entries = Database::fetchAll('SELECT l.*, t.reference FROM ledger_entries l JOIN transactions t ON t.id = l.transaction_id WHERE l.account_id = ? AND DATE(l.created_at) BETWEEN ? AND ? ORDER BY l.created_at ASC, l.id ASC', [$accountId, $from, $to]);
        $running = $openingCents;
        $debitCents = 0; $creditCents = 0;
        foreach ($entries as &$entry) {
            $amountCents = databaseMoneyToCents($entry['amount']);
            if ($entry['entry_type'] === 'credit') { $running += $amountCents; $creditCents += $amountCents; }
            else { $running -= $amountCents; $debitCents += $amountCents; }
            $entry['running_balance'] = centsToMoney($running);
        }
        unset($entry);
        $opening = centsToMoney($openingCents);
        $closing = centsToMoney($running);
        $debits = centsToMoney($debitCents);
        $credits = centsToMoney($creditCents);
        render('customer/statement', compact('user', 'accounts', 'account', 'accountId', 'from', 'to', 'opening', 'entries', 'closing', 'debits', 'credits'));
    }

    public function exportTransactions(): void
    {
        $user = Auth::requireRole('customer');
        [$where, $params, $filters] = $this->filters($user, $_GET);
        $rows = Database::fetchAll('SELECT t.reference, t.created_at, t.transaction_type, t.amount, t.status, t.description, sa.account_number AS sender, ra.account_number AS recipient FROM transactions t LEFT JOIN accounts sa ON sa.id = t.sender_account_id LEFT JOIN accounts ra ON ra.id = t.recipient_account_id WHERE ' . $where . ' ORDER BY t.created_at DESC', $params);
        logActivity('statement_export', 'Customer transaction CSV exported', (int) $user['id']);
        $this->csv('nexabank-my-transactions.csv', ['Reference', 'Date', 'Type', 'Amount', 'Status', 'Description', 'Sender account', 'Recipient account'], $rows);
    }

    public function beneficiaries(): void
    {
        $user = Auth::requireRole('customer');
        $beneficiaries = $this->beneficiaryList((int) $user['id']);
        render('customer/beneficiaries', compact('user', 'beneficiaries'));
    }

    public function saveBeneficiary(): void
    {
        $user = Auth::requireRole('customer');
        if (!isPost()) redirect('beneficiaries');
        verifyCsrf();
        $nickname = trim((string) ($_POST['nickname'] ?? ''));
        $number = preg_replace('/\s+/', '', (string) ($_POST['account_number'] ?? ''));
        $recipient = Database::fetchOne('SELECT a.*, u.status AS owner_status FROM accounts a JOIN users u ON u.id = a.user_id WHERE a.account_number = ?', [$number]);
        if (strlen($nickname) < 2 || strlen($nickname) > 80 || !$recipient || $recipient['status'] !== 'active' || $recipient['owner_status'] !== 'active') {
            flash('danger', 'Enter a nickname and a valid active NexaBank demo account number.');
        } elseif ((int) $recipient['user_id'] === (int) $user['id']) {
            flash('danger', 'Your own accounts already appear in the transfer form; add another customer as beneficiary.');
        } elseif (Database::fetchOne('SELECT id FROM beneficiaries WHERE user_id = ? AND recipient_account_id = ?', [$user['id'], $recipient['id']])) {
            flash('danger', 'This account is already in your beneficiary list.');
        } else {
            Database::insert('INSERT INTO beneficiaries (user_id, recipient_account_id, nickname) VALUES (?, ?, ?)', [$user['id'], $recipient['id'], $nickname]);
            logActivity('beneficiary_add', 'Beneficiary added for account ' . maskAccount($number), (int) $user['id']);
            flash('success', 'Beneficiary saved. You can now use the quick-fill option on the transfer form.');
        }
        redirect('beneficiaries');
    }

    public function deleteBeneficiary(): void
    {
        $user = Auth::requireRole('customer');
        if (!isPost()) redirect('beneficiaries');
        verifyCsrf();
        $id = (int) ($_POST['beneficiary_id'] ?? 0);
        $statement = Database::query('DELETE FROM beneficiaries WHERE id = ? AND user_id = ?', [$id, $user['id']]);
        if ($statement->rowCount() === 1) {
            logActivity('beneficiary_delete', 'Beneficiary #' . $id . ' removed', (int) $user['id']);
            flash('success', 'Beneficiary removed. Existing transactions are unchanged.');
        } else {
            flash('warning', 'Beneficiary not found in your list. No record was changed.');
        }
        redirect('beneficiaries');
    }

    public function statusApi(): void
    {
        $user = Auth::user();
        if (!$user) jsonResponse(['success' => false, 'message' => 'Authentication required'], 401);
        $transaction = $this->bank->find((int) ($_GET['id'] ?? 0));
        if (!$transaction || !$this->bank->canView($transaction, $user)) jsonResponse(['success' => false, 'message' => 'Transaction not found'], 404);
        $events = array_map(static fn(array $event): array => ['status' => $event['status'], 'label' => statusLabel($event['status']), 'note' => $event['note'], 'date' => formatDate($event['created_at'], 'd M Y, h:i A')], transactionEvents((int) $transaction['id']));
        jsonResponse(['success' => true, 'transaction' => ['reference' => $transaction['reference'], 'status' => $transaction['status'], 'status_label' => statusLabel($transaction['status']), 'status_class' => statusClass($transaction['status']), 'updated_at' => formatDate($transaction['updated_at'], 'd M Y, h:i A')], 'events' => $events]);
    }

    public function liveApi(): void
    {
        $user = Auth::requireRole('customer');
        jsonResponse(['success' => true, 'stats' => $this->stats((int) $user['id']), 'unread' => (int) (Database::fetchOne('SELECT COUNT(*) AS total FROM notifications WHERE user_id = ? AND is_read = 0', [$user['id']])['total'] ?? 0), 'server_time' => date('d M Y, h:i:s A')]);
    }

    private function renderTransfer(array $user, array $old, array $errors): void
    {
        $accounts = array_values(array_filter($this->getAccounts((int) $user['id']), static fn(array $account): bool => $account['status'] === 'active'));
        $beneficiaries = $this->beneficiaryList((int) $user['id']);
        $recipientAccounts = Database::fetchAll('SELECT a.account_number, a.account_type, u.name FROM accounts a JOIN users u ON u.id = a.user_id WHERE a.status = "active" AND u.status = "active" AND u.role = "customer" ORDER BY u.name, a.account_number');
        $clientReference = $_SESSION['transfer_client_reference'] ??= generateClientToken();
        $limits = ['per_transaction' => setting('per_transaction_limit', '50000.00'), 'daily' => setting('daily_limit', '100000.00'), 'review' => setting('review_threshold', '10000.00'), 'horizon' => setting('schedule_horizon_days', '90')];
        render('customer/transfer', compact('user', 'accounts', 'beneficiaries', 'recipientAccounts', 'old', 'errors', 'clientReference', 'limits'));
    }

    private function renderAdjustment(array $user, string $type, array $old, array $errors): void
    {
        $accounts = array_values(array_filter($this->getAccounts((int) $user['id']), static fn(array $account): bool => $account['status'] === 'active'));
        $clientReference = $_SESSION['adjustment_client_reference_' . $type] ??= generateClientToken();
        render('customer/adjustment', compact('user', 'type', 'accounts', 'old', 'errors', 'clientReference'));
    }

    private function transferOld(?array $source = null): array
    {
        $source ??= [];
        return ['sender_account_id' => $source['sender_account_id'] ?? '', 'recipient_account_number' => $source['recipient_account_number'] ?? '', 'amount' => $source['amount'] ?? '', 'description' => $source['description'] ?? '', 'timing' => $source['timing'] ?? 'immediate', 'scheduled_for' => $source['scheduled_for'] ?? date('Y-m-d\TH:i', strtotime('+1 day 10:00'))];
    }

    private function stats(int $userId): array
    {
        $stats = Database::fetchOne('SELECT COUNT(*) AS accounts, COALESCE(SUM(balance),0) AS balance, COALESCE(SUM(held_balance),0) AS held, COALESCE(SUM(balance - held_balance),0) AS available FROM accounts WHERE user_id = ?', [$userId]) ?? ['accounts' => 0, 'balance' => 0, 'held' => 0, 'available' => 0];
        $stats['open'] = (int) (Database::fetchOne('SELECT COUNT(*) AS total FROM transactions t LEFT JOIN accounts sa ON sa.id = t.sender_account_id LEFT JOIN accounts ra ON ra.id = t.recipient_account_id WHERE (sa.user_id = ? OR ra.user_id = ?) AND t.status IN ("pending", "scheduled")', [$userId, $userId])['total'] ?? 0);
        $stats['month_outgoing'] = Database::fetchOne('SELECT COALESCE(SUM(t.amount),0) AS total FROM transactions t JOIN accounts a ON a.id = t.sender_account_id WHERE a.user_id = ? AND t.status = "completed" AND t.transaction_type IN ("transfer", "withdrawal") AND DATE_FORMAT(t.created_at, "%Y-%m") = ?', [$userId, date('Y-m')])['total'] ?? 0;
        return $stats;
    }

    private function getAccounts(int $userId): array
    {
        return Database::fetchAll('SELECT a.*, (a.balance - a.held_balance) AS available_balance FROM accounts a WHERE a.user_id = ? ORDER BY a.id', [$userId]);
    }

    private function beneficiaryList(int $userId): array
    {
        return Database::fetchAll('SELECT b.*, a.account_number, a.account_type, a.status AS account_status, u.name AS recipient_name, u.status AS owner_status FROM beneficiaries b JOIN accounts a ON a.id = b.recipient_account_id JOIN users u ON u.id = a.user_id WHERE b.user_id = ? ORDER BY b.nickname', [$userId]);
    }

    private function chart(int $userId, array $accounts): array
    {
        $ids = array_map(static fn(array $account): int => (int) $account['id'], $accounts);
        if (!$ids) $ids = [0];
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $params = array_merge([date('Y-m-d', strtotime('-6 days')) . ' 00:00:00'], $ids, $ids);
        $rows = Database::fetchAll('SELECT DATE(t.created_at) AS day, COALESCE(SUM(t.amount),0) AS total FROM transactions t WHERE t.status = "completed" AND t.created_at >= ? AND (t.sender_account_id IN (' . $placeholders . ') OR t.recipient_account_id IN (' . $placeholders . ')) GROUP BY DATE(t.created_at)', $params);
        $totals = array_column($rows, 'total', 'day');
        $chart = [];
        for ($i = 6; $i >= 0; $i--) { $day = date('Y-m-d', strtotime('-' . $i . ' days')); $chart[] = ['day' => $day, 'label' => date('D', strtotime($day)), 'total' => (float) ($totals[$day] ?? 0)]; }
        return $chart;
    }

    private function filters(array $user, array $source): array
    {
        $where = ['(sa.user_id = ? OR ra.user_id = ?)'];
        $params = [$user['id'], $user['id']];
        $filters = ['status' => (string) ($source['status'] ?? 'all'), 'type' => (string) ($source['type'] ?? 'all'), 'search' => trim((string) ($source['search'] ?? '')), 'from' => (string) ($source['from'] ?? ''), 'to' => (string) ($source['to'] ?? '')];
        if (!in_array($filters['status'], ['all', 'pending', 'scheduled', 'completed', 'rejected', 'cancelled'], true)) $filters['status'] = 'all';
        if (!in_array($filters['type'], ['all', 'deposit', 'withdrawal', 'transfer'], true)) $filters['type'] = 'all';
        if ($filters['status'] !== 'all') { $where[] = 't.status = ?'; $params[] = $filters['status']; }
        if ($filters['type'] !== 'all') { $where[] = 't.transaction_type = ?'; $params[] = $filters['type']; }
        if ($filters['search'] !== '') { $where[] = '(t.reference LIKE ? OR t.description LIKE ? OR sa.account_number LIKE ? OR ra.account_number LIKE ?)'; for ($i = 0; $i < 4; $i++) $params[] = '%' . $filters['search'] . '%'; }
        if ($this->validDate($filters['from'])) { $where[] = 'DATE(t.created_at) >= ?'; $params[] = $filters['from']; } else $filters['from'] = '';
        if ($this->validDate($filters['to'])) { $where[] = 'DATE(t.created_at) <= ?'; $params[] = $filters['to']; } else $filters['to'] = '';
        return [implode(' AND ', $where), $params, $filters];
    }

    private function listSelect(): string
    {
        return 'SELECT t.*, sa.account_number AS sender_account_number, sa.user_id AS sender_user_id, su.name AS sender_name, ra.account_number AS recipient_account_number, ra.user_id AS recipient_user_id, ru.name AS recipient_name FROM transactions t LEFT JOIN accounts sa ON sa.id = t.sender_account_id LEFT JOIN users su ON su.id = sa.user_id LEFT JOIN accounts ra ON ra.id = t.recipient_account_id LEFT JOIN users ru ON ru.id = ra.user_id';
    }

    private function csv(string $filename, array $headers, array $rows): never
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $output = fopen('php://output', 'w');
        fputcsv($output, $headers, ',', '"', '');
        foreach ($rows as $row) {
            $values = array_values($row);
            foreach ($values as $index => $value) if (is_string($value) && preg_match('/^\s*[=+\-@]/', $value)) $values[$index] = "'" . $value;
            fputcsv($output, $values, ',', '"', '');
        }
        fclose($output);
        exit;
    }

    private function validDate(string $date): bool
    {
        if ($date === '') return false;
        $parsed = DateTime::createFromFormat('!Y-m-d', $date);
        return $parsed && $parsed->format('Y-m-d') === $date;
    }
}
