<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit("Run this verification from the command line.\n"); }
require_once dirname(__DIR__) . '/app/bootstrap.php';

$checks = 0;
$failures = [];
$check = static function (bool $condition, string $label) use (&$checks, &$failures): void {
    $checks++;
    if ($condition) echo "PASS: {$label}\n";
    else { $failures[] = $label; echo "FAIL: {$label}\n"; }
};

try {
    $database = Database::fetchOne('SELECT DATABASE() AS name')['name'];
    $tables = (int) Database::fetchOne('SELECT COUNT(*) AS total FROM information_schema.tables WHERE table_schema = ?', [$database])['total'];
    $check($tables === 10, 'Exactly 10 application tables exist');
    $check((int) Database::fetchOne('SELECT COUNT(*) AS total FROM users')['total'] === 5, 'Five seeded user profiles exist');
    $check((int) Database::fetchOne('SELECT COUNT(*) AS total FROM accounts')['total'] === 4, 'Four seeded accounts exist');
    $check((int) Database::fetchOne('SELECT COUNT(*) AS total FROM transactions')['total'] === 11, 'Eleven seeded transactions exist');
    $check((int) Database::fetchOne('SELECT COUNT(*) AS total FROM ledger_entries')['total'] === 12, 'Twelve seeded ledger entries exist');

    $admin = Database::fetchOne('SELECT password FROM users WHERE email = ?', ['admin@nexabank.local']);
    $customer = Database::fetchOne('SELECT password, transaction_pin FROM users WHERE email = ?', ['customer@example.com']);
    $check($admin && password_verify('Admin@123', $admin['password']), 'Seeded administrator password hash verifies');
    $check($customer && password_verify('Customer@123', $customer['password']), 'Seeded customer password hash verifies');
    $check($customer && password_verify('2468', $customer['transaction_pin']), 'Seeded transaction PIN hash verifies');

    $expected = [1 => ['92500.00', '12000.00'], 2 => ['18000.00', '1500.00'], 3 => ['56200.00', '0.00'], 4 => ['28800.00', '0.00']];
    foreach ($expected as $id => [$balance, $held]) {
        $account = Database::fetchOne('SELECT balance, held_balance FROM accounts WHERE id = ?', [$id]);
        $check($account && databaseMoneyToCents($account['balance']) === databaseMoneyToCents($balance) && databaseMoneyToCents($account['held_balance']) === databaseMoneyToCents($held), 'Seeded account ' . $id . ' balance and hold reconcile');
    }

    $unbalanced = Database::fetchAll("SELECT t.id FROM transactions t JOIN ledger_entries l ON l.transaction_id = t.id WHERE t.transaction_type = 'transfer' AND t.status = 'completed' GROUP BY t.id HAVING SUM(CASE WHEN l.entry_type = 'debit' THEN l.amount ELSE 0 END) <> SUM(CASE WHEN l.entry_type = 'credit' THEN l.amount ELSE 0 END)");
    $check(!$unbalanced, 'Every completed internal transfer has equal debits and credits');
    $badHolds = Database::fetchAll("SELECT a.id FROM accounts a WHERE a.held_balance <> COALESCE((SELECT SUM(t.amount) FROM transactions t WHERE t.sender_account_id = a.id AND t.status IN ('pending','scheduled')),0)");
    $check(!$badHolds, 'Every account hold equals its open outgoing transactions');
    $badBalances = Database::fetchAll('SELECT a.id FROM accounts a WHERE a.balance <> COALESCE((SELECT l.balance_after FROM ledger_entries l WHERE l.account_id = a.id ORDER BY l.created_at DESC, l.id DESC LIMIT 1),0)');
    $check(!$badBalances, 'Every current balance equals its latest ledger balance-after value');
    $check((int) Database::fetchOne('SELECT COUNT(*) AS total FROM accounts WHERE held_balance < 0 OR held_balance > balance OR balance < 0')['total'] === 0, 'No negative balance or invalid hold exists');
} catch (Throwable $exception) {
    fwrite(STDERR, 'Verification could not run: ' . $exception->getMessage() . "\n");
    exit(2);
}

if ($failures) {
    fwrite(STDERR, "\n" . count($failures) . " of {$checks} checks failed. Reset the demo with scripts/install.php --fresh if this is expected to be pristine.\n");
    exit(1);
}
echo "\n{$checks} installation and reconciliation checks passed.\n";
