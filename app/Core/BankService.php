<?php
declare(strict_types=1);

final class BankService
{
    public function createTransfer(array $input, array $user): array
    {
        $data = $this->transferInput($input);
        $pdo = Database::connection();
        try {
            $pdo->beginTransaction();
            $existing = $this->existingClient($data['client_reference'], (int) $user['id']);
            if ($existing) {
                $this->assertTransferReuse($existing, $data);
                $pdo->commit();
                return $this->result($existing, true);
            }

            $accounts = $this->lockTransferAccounts($data['sender_account_id'], $data['recipient_account_number']);
            $sender = $accounts['sender'];
            $recipient = $accounts['recipient'];
            if ((int) $sender['user_id'] !== (int) $user['id']) throw new DomainException('You can send only from your own account.');
            if ($sender['account_number'] === $recipient['account_number']) throw new DomainException('Sender and recipient accounts must be different.');
            $this->assertActive($sender, 'Sender');
            $this->assertActive($recipient, 'Recipient');
            if ($sender['currency'] !== $recipient['currency']) throw new DomainException('Cross-currency transfers are not supported in this demo.');
            $this->assertLimits($sender, $data['amount_cents'], $data['target_date'], 0, true);

            $status = $data['scheduled_for'] !== null ? 'scheduled' : ($data['amount_cents'] > $this->limit('review_threshold') ? 'pending' : 'completed');
            $reference = $this->uniqueReference();
            $amount = centsToMoney($data['amount_cents']);
            $transactionId = Database::insert(
                'INSERT INTO transactions (reference, client_reference, transaction_type, sender_account_id, recipient_account_id, amount, currency, description, status, scheduled_for, created_by)
                 VALUES (?, ?, "transfer", ?, ?, ?, ?, ?, ?, ?, ?)',
                [$reference, $data['client_reference'], $sender['id'], $recipient['id'], $amount, $sender['currency'], $data['description'], $status, $data['scheduled_for'], $user['id']]
            );

            if ($status === 'completed') {
                $this->postImmediateTransfer($transactionId, $sender, $recipient, $data['amount_cents']);
            } else {
                $this->changeHold((int) $sender['id'], $data['amount_cents'], true);
            }
            $note = $status === 'completed' ? 'Transfer completed and posted to the ledger' : ($status === 'pending' ? 'Funds held for high-value administrator review' : 'Funds held for the scheduled transfer date');
            $this->event($transactionId, $status, $note, (int) $user['id']);
            notifyUser((int) $user['id'], 'Transaction ' . $reference, money($amount) . ' transfer is ' . statusLabel($status) . '.', $status === 'completed' ? 'success' : 'warning');
            if ($status === 'completed') {
                notifyUser((int) $recipient['user_id'], 'Money received · ' . $reference, money($amount) . ' was credited from account ' . maskAccount($sender['account_number']) . '.', 'success');
            } elseif ($status === 'pending') {
                notifyAdmins('High-value transfer ' . $reference, money($amount) . ' is held and awaiting review.');
            }
            $pdo->commit();
            logActivity('transfer_create', 'Transfer ' . $reference . ' created as ' . $status, (int) $user['id']);
            return ['id' => $transactionId, 'reference' => $reference, 'status' => $status, 'duplicate' => false];
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $duplicate = $this->duplicateAfterException($exception, $data['client_reference'], (int) $user['id'], function (array $existing) use ($data): void { $this->assertTransferReuse($existing, $data); });
            if ($duplicate) return $duplicate;
            throw $exception;
        }
    }

    public function createAdjustment(string $type, array $input, array $user): array
    {
        if (!in_array($type, ['deposit', 'withdrawal'], true)) throw new DomainException('Invalid adjustment type.');
        $accountId = filter_var($input['account_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($accountId === false) throw new DomainException('Select a valid account.');
        $amountCents = transactionAmountToCents($input['amount'] ?? '');
        $description = $this->description($input['description'] ?? ($type === 'deposit' ? 'Simulated add-money deposit' : 'Simulated cash withdrawal'));
        $clientReference = $this->clientReference($input['client_reference'] ?? '');
        $pdo = Database::connection();
        try {
            $pdo->beginTransaction();
            $existing = $this->existingClient($clientReference, (int) $user['id']);
            if ($existing) {
                $this->assertAdjustmentReuse($existing, $type, $accountId, $amountCents, $description);
                $pdo->commit();
                return $this->result($existing, true);
            }
            $accounts = $this->lockAccountsByIds([$accountId]);
            $account = $accounts[$accountId] ?? null;
            if (!$account || (int) $account['user_id'] !== (int) $user['id']) throw new DomainException('Account not found in your profile.');
            $this->assertActive($account, 'Account');
            if ($type === 'withdrawal') $this->assertLimits($account, $amountCents, date('Y-m-d'), 0, true);
            else $this->assertPerTransaction($amountCents);

            $reference = $this->uniqueReference();
            $amount = centsToMoney($amountCents);
            $transactionId = Database::insert(
                'INSERT INTO transactions (reference, client_reference, transaction_type, sender_account_id, recipient_account_id, amount, currency, description, status, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, "completed", ?)',
                [$reference, $clientReference, $type, $type === 'withdrawal' ? $accountId : null, $type === 'deposit' ? $accountId : null, $amount, $account['currency'], $description, $user['id']]
            );
            $balanceCents = moneyToCents($account['balance']) + ($type === 'deposit' ? $amountCents : -$amountCents);
            $availableCents = $balanceCents - moneyToCents($account['held_balance']);
            Database::query('UPDATE accounts SET balance = ? WHERE id = ?', [centsToMoney($balanceCents), $accountId]);
            $this->ledger($transactionId, $accountId, $type === 'deposit' ? 'credit' : 'debit', $amountCents, $balanceCents, $availableCents, 'External simulated ' . $type . ' — no real funds', (int) $user['id']);
            $this->event($transactionId, 'completed', 'External simulation completed; no real money moved', (int) $user['id']);
            notifyUser((int) $user['id'], 'Simulation ' . $reference, money($amount) . ' ' . $type . ' completed in the demo ledger.', 'success');
            $pdo->commit();
            logActivity($type . '_create', 'Simulated ' . $type . ' ' . $reference, (int) $user['id']);
            return ['id' => $transactionId, 'reference' => $reference, 'status' => 'completed', 'duplicate' => false];
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $duplicate = $this->duplicateAfterException($exception, $clientReference, (int) $user['id'], function (array $existing) use ($type, $accountId, $amountCents, $description): void { $this->assertAdjustmentReuse($existing, $type, $accountId, $amountCents, $description); });
            if ($duplicate) return $duplicate;
            throw $exception;
        }
    }

    public function review(int $transactionId, string $decision, array $admin, string $note): array
    {
        if (!in_array($decision, ['completed', 'rejected'], true)) throw new DomainException('Invalid review decision.');
        $note = $this->reviewNote($note);
        $pdo = Database::connection();
        try {
            $pdo->beginTransaction();
            $transaction = Database::fetchOne('SELECT * FROM transactions WHERE id = ? FOR UPDATE', [$transactionId]);
            if (!$transaction) throw new DomainException('Transaction not found.');
            if ($transaction['transaction_type'] !== 'transfer' || !in_array($transaction['status'], ['pending', 'scheduled'], true)) throw new DomainException('Only pending or scheduled transfers can be reviewed.');
            if ($decision === 'completed' && $transaction['status'] !== 'pending') throw new DomainException('Only pending transfers awaiting review can be approved. Due scheduled transfers are processed automatically.');
            $amountCents = moneyToCents($transaction['amount']);
            if ($decision === 'rejected') {
                $accounts = $this->lockAccountsByIds([(int) $transaction['sender_account_id']]);
                $sender = $accounts[(int) $transaction['sender_account_id']];
                $this->assertHold($sender, $amountCents);
                $this->changeHold((int) $sender['id'], $amountCents, false);
                Database::query('UPDATE transactions SET status = "rejected", review_note = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ?', [$note, $admin['id'], date('Y-m-d H:i:s'), $transactionId]);
                $this->event($transactionId, 'rejected', $note !== '' ? $note : 'Administrator rejected the transfer and released the hold', (int) $admin['id']);
                notifyUser((int) $sender['user_id'], 'Transfer rejected · ' . $transaction['reference'], money($transaction['amount']) . ' hold was released. ' . $note, 'warning');
                $pdo->commit();
                logActivity('transaction_reject', 'Transaction ' . $transaction['reference'] . ' rejected; hold released', (int) $admin['id']);
                return ['id' => $transactionId, 'reference' => $transaction['reference'], 'status' => 'rejected', 'duplicate' => false];
            }

            $accounts = $this->lockAccountsByIds([(int) $transaction['sender_account_id'], (int) $transaction['recipient_account_id']]);
            $sender = $accounts[(int) $transaction['sender_account_id']];
            $recipient = $accounts[(int) $transaction['recipient_account_id']];
            $this->assertActive($sender, 'Sender');
            $this->assertActive($recipient, 'Recipient');
            $this->assertHold($sender, $amountCents);
            $targetDate = date('Y-m-d', strtotime($transaction['scheduled_for'] ?: $transaction['created_at']));
            $this->assertLimits($sender, $amountCents, $targetDate, $transactionId);
            $this->completeHeldTransfer($transaction, $sender, $recipient, $amountCents, (int) $admin['id'], $note);
            $pdo->commit();
            logActivity('transaction_approve', 'Transaction ' . $transaction['reference'] . ' approved and posted', (int) $admin['id']);
            return ['id' => $transactionId, 'reference' => $transaction['reference'], 'status' => 'completed', 'duplicate' => false];
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    }

    public function cancelOwn(int $transactionId, array $user, string $note = ''): array
    {
        $note = $this->reviewNote($note);
        $pdo = Database::connection();
        try {
            $pdo->beginTransaction();
            $transaction = Database::fetchOne('SELECT * FROM transactions WHERE id = ? FOR UPDATE', [$transactionId]);
            if (!$transaction || $transaction['transaction_type'] !== 'transfer' || empty($transaction['sender_account_id'])) throw new DomainException('Transfer not found in your account.');
            $accounts = $this->lockAccountsByIds([(int) $transaction['sender_account_id']]);
            $sender = $accounts[(int) $transaction['sender_account_id']] ?? null;
            if (!$sender || (int) $sender['user_id'] !== (int) $user['id']) throw new DomainException('Transfer not found in your account.');
            if (!in_array($transaction['status'], ['pending', 'scheduled'], true)) throw new DomainException('Only pending or scheduled transfers can be cancelled.');
            $amountCents = moneyToCents($transaction['amount']);
            $this->assertHold($sender, $amountCents);
            $this->changeHold((int) $sender['id'], $amountCents, false);
            Database::query('UPDATE transactions SET status = "cancelled", review_note = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ?', [$note !== '' ? $note : 'Cancelled by customer; hold released', $user['id'], date('Y-m-d H:i:s'), $transactionId]);
            $this->event($transactionId, 'cancelled', $note !== '' ? $note : 'Cancelled by customer; hold released', (int) $user['id']);
            notifyUser((int) $user['id'], 'Transfer cancelled · ' . $transaction['reference'], money($transaction['amount']) . ' hold was released to available balance.', 'warning');
            $pdo->commit();
            logActivity('transaction_cancel', 'Transaction ' . $transaction['reference'] . ' cancelled; hold released', (int) $user['id']);
            return ['id' => $transactionId, 'reference' => $transaction['reference'], 'status' => 'cancelled', 'duplicate' => false];
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    }

    public function processScheduled(int $transactionId): array
    {
        $pdo = Database::connection();
        try {
            $pdo->beginTransaction();
            $transaction = Database::fetchOne('SELECT * FROM transactions WHERE id = ? FOR UPDATE', [$transactionId]);
            if (!$transaction || $transaction['status'] !== 'scheduled') throw new DomainException('Scheduled transaction not found or already processed.');
            if ($transaction['scheduled_for'] > date('Y-m-d H:i:s')) throw new DomainException('Scheduled transaction is not due yet.');
            $accounts = $this->lockAccountsByIds([(int) $transaction['sender_account_id'], (int) $transaction['recipient_account_id']]);
            $sender = $accounts[(int) $transaction['sender_account_id']];
            $recipient = $accounts[(int) $transaction['recipient_account_id']];
            $this->assertActive($sender, 'Sender');
            $this->assertActive($recipient, 'Recipient');
            $amountCents = moneyToCents($transaction['amount']);
            $this->assertHold($sender, $amountCents);
            $this->assertLimits($sender, $amountCents, date('Y-m-d', strtotime($transaction['scheduled_for'])), $transactionId);
            if ($amountCents > $this->limit('review_threshold')) {
                Database::query('UPDATE transactions SET status = "pending", review_note = "Scheduled transfer is due and requires administrator review" WHERE id = ?', [$transactionId]);
                $this->event($transactionId, 'pending', 'Scheduled transfer is due and requires administrator review', null);
                notifyUser((int) $sender['user_id'], 'Scheduled transfer needs review · ' . $transaction['reference'], 'The due transfer remains held for administrator review.', 'warning');
                notifyAdmins('Due transfer ' . $transaction['reference'], 'A scheduled high-value transfer now needs review.');
                $pdo->commit();
                logActivity('scheduled_review', 'Scheduled transaction ' . $transaction['reference'] . ' moved to pending');
                return ['id' => $transactionId, 'reference' => $transaction['reference'], 'status' => 'pending', 'duplicate' => false];
            }
            $this->completeHeldTransfer($transaction, $sender, $recipient, $amountCents, null, 'Scheduled transfer completed automatically');
            $pdo->commit();
            logActivity('scheduled_complete', 'Scheduled transaction ' . $transaction['reference'] . ' completed');
            return ['id' => $transactionId, 'reference' => $transaction['reference'], 'status' => 'completed', 'duplicate' => false];
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    }

    public function find(int $id): ?array
    {
        if ($id < 1) return null;
        return Database::fetchOne(
            'SELECT t.*, sa.account_number AS sender_account_number, sa.account_type AS sender_account_type, sa.user_id AS sender_user_id,
                    su.name AS sender_name, su.email AS sender_email, ra.account_number AS recipient_account_number,
                    ra.account_type AS recipient_account_type, ra.user_id AS recipient_user_id, ru.name AS recipient_name, ru.email AS recipient_email,
                    creator.name AS created_by_name, reviewer.name AS reviewed_by_name
             FROM transactions t
             LEFT JOIN accounts sa ON sa.id = t.sender_account_id LEFT JOIN users su ON su.id = sa.user_id
             LEFT JOIN accounts ra ON ra.id = t.recipient_account_id LEFT JOIN users ru ON ru.id = ra.user_id
             LEFT JOIN users creator ON creator.id = t.created_by LEFT JOIN users reviewer ON reviewer.id = t.reviewed_by
             WHERE t.id = ? LIMIT 1', [$id]
        );
    }

    public function canView(array $transaction, array $user): bool
    {
        return $user['role'] === 'admin' || (int) ($transaction['sender_user_id'] ?? 0) === (int) $user['id'] || (int) ($transaction['recipient_user_id'] ?? 0) === (int) $user['id'];
    }

    private function completeHeldTransfer(array $transaction, array $sender, array $recipient, int $amountCents, ?int $actorId, string $note): void
    {
        $transactionId = (int) $transaction['id'];
        $senderBalance = moneyToCents($sender['balance']) - $amountCents;
        $senderHeld = moneyToCents($sender['held_balance']) - $amountCents;
        $recipientBalance = moneyToCents($recipient['balance']) + $amountCents;
        $recipientHeld = moneyToCents($recipient['held_balance']);
        Database::query('UPDATE accounts SET balance = ?, held_balance = ? WHERE id = ?', [centsToMoney($senderBalance), centsToMoney($senderHeld), $sender['id']]);
        Database::query('UPDATE accounts SET balance = ? WHERE id = ?', [centsToMoney($recipientBalance), $recipient['id']]);
        Database::query('UPDATE transactions SET status = "completed", review_note = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ?', [$note, $actorId, date('Y-m-d H:i:s'), $transactionId]);
        $this->ledger($transactionId, (int) $sender['id'], 'debit', $amountCents, $senderBalance, $senderBalance - $senderHeld, 'Transfer to ' . $recipient['account_number'], $actorId);
        $this->ledger($transactionId, (int) $recipient['id'], 'credit', $amountCents, $recipientBalance, $recipientBalance - $recipientHeld, 'Transfer from ' . $sender['account_number'], $actorId);
        $this->event($transactionId, 'completed', $note !== '' ? $note : 'Transfer approved and posted to ledger', $actorId);
        notifyUser((int) $sender['user_id'], 'Transfer completed · ' . $transaction['reference'], money($transaction['amount']) . ' was posted to the recipient account.', 'success');
        notifyUser((int) $recipient['user_id'], 'Money received · ' . $transaction['reference'], money($transaction['amount']) . ' was credited from ' . maskAccount($sender['account_number']) . '.', 'success');
    }

    private function postImmediateTransfer(int $transactionId, array $sender, array $recipient, int $amountCents): void
    {
        $senderBalance = moneyToCents($sender['balance']) - $amountCents;
        $senderHeld = moneyToCents($sender['held_balance']);
        $recipientBalance = moneyToCents($recipient['balance']) + $amountCents;
        $recipientHeld = moneyToCents($recipient['held_balance']);
        Database::query('UPDATE accounts SET balance = ? WHERE id = ?', [centsToMoney($senderBalance), $sender['id']]);
        Database::query('UPDATE accounts SET balance = ? WHERE id = ?', [centsToMoney($recipientBalance), $recipient['id']]);
        $this->ledger($transactionId, (int) $sender['id'], 'debit', $amountCents, $senderBalance, $senderBalance - $senderHeld, 'Transfer to ' . $recipient['account_number'], null);
        $this->ledger($transactionId, (int) $recipient['id'], 'credit', $amountCents, $recipientBalance, $recipientBalance - $recipientHeld, 'Transfer from ' . $sender['account_number'], null);
    }

    private function transferInput(array $input): array
    {
        $senderId = filter_var($input['sender_account_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $recipient = preg_replace('/\s+/', '', (string) ($input['recipient_account_number'] ?? ''));
        if ($senderId === false || !preg_match('/^[0-9]{12}$/', $recipient)) throw new DomainException('Select a sender and enter a valid 12-digit recipient account number.');
        $amountCents = transactionAmountToCents($input['amount'] ?? '');
        $description = $this->description($input['description'] ?? '');
        $clientReference = $this->clientReference($input['client_reference'] ?? '');
        $timing = (string) ($input['timing'] ?? 'immediate');
        if (!in_array($timing, ['immediate', 'scheduled'], true)) throw new DomainException('Invalid transfer timing.');
        $scheduledFor = null;
        $targetDate = date('Y-m-d');
        if ($timing === 'scheduled') {
            $scheduledFor = $this->scheduledDate((string) ($input['scheduled_for'] ?? ''));
            $targetDate = substr($scheduledFor, 0, 10);
        }
        return [
            'sender_account_id' => $senderId,
            'recipient_account_number' => $recipient,
            'amount_cents' => $amountCents,
            'description' => $description,
            'client_reference' => $clientReference,
            'scheduled_for' => $scheduledFor,
            'target_date' => $targetDate,
        ];
    }

    private function scheduledDate(string $value): string
    {
        $date = DateTime::createFromFormat('!Y-m-d\TH:i', $value) ?: DateTime::createFromFormat('!Y-m-d H:i:s', $value);
        if (!$date) throw new DomainException('Enter a valid future schedule date and time.');
        $now = new DateTime();
        $horizon = (int) setting('schedule_horizon_days', '90');
        if ($date <= $now) throw new DomainException('Scheduled time must be in the future.');
        if ($date > (clone $now)->modify('+' . max(1, $horizon) . ' days')) throw new DomainException('Scheduled date exceeds the ' . $horizon . '-day booking horizon.');
        return $date->format('Y-m-d H:i:s');
    }

    private function lockTransferAccounts(int $senderId, string $recipientNumber): array
    {
        $recipientStub = Database::fetchOne('SELECT id FROM accounts WHERE account_number = ?', [$recipientNumber]);
        if (!$recipientStub) throw new DomainException('Recipient account number was not found in this demo bank.');
        $rows = $this->lockAccountsByIds([$senderId, (int) $recipientStub['id']]);
        $sender = $rows[$senderId] ?? null;
        $recipient = $rows[(int) $recipientStub['id']] ?? null;
        if (!$sender) throw new DomainException('Sender account not found.');
        if (!$recipient) throw new DomainException('Recipient account not found.');
        return ['sender' => $sender, 'recipient' => $recipient];
    }

    private function lockAccountsByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids, SORT_NUMERIC);
        if (!$ids || in_array(0, $ids, true)) throw new DomainException('Invalid account lock request.');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        // Lock every account first in ascending ID order, then every owner in
        // ascending ID order. A joined FOR UPDATE would let the optimizer choose
        // the user-lock order and could deadlock with administrator updates.
        $rows = Database::fetchAll('SELECT * FROM accounts WHERE id IN (' . $placeholders . ') ORDER BY id FOR UPDATE', $ids);
        $userIds = array_values(array_unique(array_map(static fn(array $row): int => (int) $row['user_id'], $rows)));
        sort($userIds, SORT_NUMERIC);
        $users = [];
        if ($userIds) {
            $userPlaceholders = implode(',', array_fill(0, count($userIds), '?'));
            $ownerRows = Database::fetchAll('SELECT id, name, status, role FROM users WHERE id IN (' . $userPlaceholders . ') ORDER BY id FOR UPDATE', $userIds);
            foreach ($ownerRows as $owner) $users[(int) $owner['id']] = $owner;
        }
        $accounts = [];
        foreach ($rows as $row) {
            $owner = $users[(int) $row['user_id']] ?? null;
            $row['owner_name'] = $owner['name'] ?? null;
            $row['owner_status'] = $owner['status'] ?? 'missing';
            $row['owner_role'] = $owner['role'] ?? 'missing';
            $accounts[(int) $row['id']] = $row;
        }
        return $accounts;
    }

    private function assertActive(array $account, string $label): void
    {
        if ($account['status'] !== 'active') throw new DomainException($label . ' account is not active.');
        if ($account['owner_status'] !== 'active' || $account['owner_role'] !== 'customer') throw new DomainException($label . ' customer profile is not active.');
    }

    private function assertHold(array $account, int $amountCents): void
    {
        if (moneyToCents($account['held_balance']) < $amountCents) throw new DomainException('The required transaction hold is missing or was already released.');
    }

    private function assertPerTransaction(int $amountCents): void
    {
        $limit = $this->limit('per_transaction_limit');
        if ($amountCents > $limit) throw new DomainException('Amount exceeds the per-transaction limit of ' . money(centsToMoney($limit)) . '.');
    }

    private function assertLimits(array $account, int $amountCents, string $targetDate, int $excludeId = 0, bool $checkAvailable = false): void
    {
        $this->assertPerTransaction($amountCents);
        if ($checkAvailable) {
            $available = moneyToCents($account['balance']) - moneyToCents($account['held_balance']);
            if ($amountCents > $available) throw new DomainException('Insufficient available balance. Available: ' . money(centsToMoney(max(0, $available))) . ', including existing holds.');
        }
        $sql = 'SELECT COALESCE(SUM(amount),0) AS total FROM transactions WHERE sender_account_id = ? AND status IN ("completed", "pending", "scheduled") AND DATE(COALESCE(scheduled_for, created_at)) = ?';
        $params = [$account['id'], $targetDate];
        if ($excludeId > 0) { $sql .= ' AND id <> ?'; $params[] = $excludeId; }
        $used = moneyToCents(Database::fetchOne($sql, $params)['total'] ?? '0');
        $dailyLimit = $this->limit('daily_limit');
        if ($used + $amountCents > $dailyLimit) throw new DomainException('Daily outgoing limit exceeded for ' . $targetDate . '. Limit: ' . money(centsToMoney($dailyLimit)) . '; already reserved/used: ' . money(centsToMoney($used)) . '.');
    }

    private function changeHold(int $accountId, int $amountCents, bool $add): void
    {
        $operator = $add ? '+' : '-';
        Database::query('UPDATE accounts SET held_balance = held_balance ' . $operator . ' ? WHERE id = ?', [centsToMoney($amountCents), $accountId]);
    }

    private function ledger(int $transactionId, int $accountId, string $type, int $amountCents, int $balanceCents, int $availableCents, string $description, ?int $actorId): void
    {
        Database::insert('INSERT INTO ledger_entries (transaction_id, account_id, entry_type, amount, balance_after, available_after, description) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$transactionId, $accountId, $type, centsToMoney($amountCents), centsToMoney($balanceCents), centsToMoney($availableCents), $description]);
    }

    private function event(int $transactionId, string $status, string $note, ?int $userId): void
    {
        Database::insert('INSERT INTO transaction_events (transaction_id, status, note, changed_by) VALUES (?, ?, ?, ?)', [$transactionId, $status, $note, $userId]);
    }

    private function assertTransferReuse(array $existing, array $data): void
    {
        $recipient = Database::fetchOne('SELECT account_number FROM accounts WHERE id = ?', [$existing['recipient_account_id']]);
        $same = (int) $existing['sender_account_id'] === (int) $data['sender_account_id']
            && $recipient && $recipient['account_number'] === $data['recipient_account_number']
            && moneyToCents($existing['amount']) === $data['amount_cents']
            && $existing['description'] === $data['description']
            && (string) ($existing['scheduled_for'] ?? '') === (string) ($data['scheduled_for'] ?? '');
        if (!$same) throw new DomainException('This submission token was already used for different transfer details. Review the form with its fresh token and try again.');
    }

    private function assertAdjustmentReuse(array $existing, string $type, int $accountId, int $amountCents, string $description): void
    {
        $existingAccountId = (int) ($type === 'deposit' ? $existing['recipient_account_id'] : $existing['sender_account_id']);
        $same = $existing['transaction_type'] === $type
            && $existingAccountId === $accountId
            && moneyToCents($existing['amount']) === $amountCents
            && $existing['description'] === $description;
        if (!$same) throw new DomainException('This submission token was already used for different simulation details. Review the form with its fresh token and try again.');
    }

    private function existingClient(string $clientReference, int $userId): ?array
    {
        return Database::fetchOne('SELECT * FROM transactions WHERE client_reference = ? AND created_by = ? FOR UPDATE', [$clientReference, $userId]);
    }

    private function duplicateAfterException(Throwable $exception, string $clientReference, int $userId, ?callable $validator = null): ?array
    {
        if (!$exception instanceof PDOException || $exception->getCode() !== '23000') return null;
        $existing = Database::fetchOne('SELECT * FROM transactions WHERE client_reference = ? AND created_by = ?', [$clientReference, $userId]);
        if (!$existing) return null;
        if ($validator) $validator($existing);
        return $this->result($existing, true);
    }

    private function result(array $transaction, bool $duplicate): array
    {
        return ['id' => (int) $transaction['id'], 'reference' => $transaction['reference'], 'status' => $transaction['status'], 'duplicate' => $duplicate];
    }

    private function uniqueReference(): string
    {
        do { $reference = generateTransactionRef(); }
        while (Database::fetchOne('SELECT id FROM transactions WHERE reference = ?', [$reference]));
        return $reference;
    }

    private function limit(string $key): int
    {
        $defaults = ['per_transaction_limit' => '50000.00', 'daily_limit' => '100000.00', 'review_threshold' => '10000.00'];
        return moneyToCents(setting($key, $defaults[$key] ?? '1.00'));
    }

    private function clientReference(string $value): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $value)) throw new DomainException('Invalid submission token. Refresh the form and try again.');
        return $value;
    }

    private function description(mixed $value): string
    {
        $description = trim((string) $value);
        if (strlen($description) < 3 || strlen($description) > 255) throw new DomainException('Description must be between 3 and 255 characters.');
        return $description;
    }

    private function reviewNote(mixed $value): string
    {
        $note = trim((string) $value);
        if (strlen($note) > 255) throw new DomainException('Review note cannot exceed 255 characters.');
        return $note;
    }
}
