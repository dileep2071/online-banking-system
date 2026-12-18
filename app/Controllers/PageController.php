<?php
declare(strict_types=1);

final class PageController
{
    public function home(): void
    {
        $stats = Database::fetchOne("SELECT (SELECT COUNT(*) FROM users WHERE role = 'customer' AND status = 'active') AS customers,
            (SELECT COUNT(*) FROM accounts WHERE status = 'active') AS accounts,
            (SELECT COUNT(*) FROM transactions WHERE status = 'completed') AS transactions,
            (SELECT COALESCE(SUM(balance),0) FROM accounts) AS balances");
        $features = ['atomic' => 'Atomic transfers', 'ledger' => 'Double-entry ledger', 'schedule' => 'Scheduled payments', 'security' => 'PIN-protected actions'];
        render('public/home', compact('stats', 'features'));
    }
    public function about(): void { render('public/about'); }
    public function security(): void { render('public/security'); }
    public function contact(): void
    {
        $errors = [];
        $old = ['name' => '', 'email' => '', 'phone' => '', 'subject' => '', 'message' => ''];
        if (isPost()) {
            verifyCsrf();
            foreach (array_keys($old) as $key) $old[$key] = trim((string) ($_POST[$key] ?? ''));
            if (strlen($old['name']) < 2 || strlen($old['name']) > 100) $errors[] = 'Please enter a name between 2 and 100 characters.';
            if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || strlen($old['email']) > 150) $errors[] = 'Please enter a valid email.';
            if ($old['phone'] !== '' && !preg_match('/^[0-9+ -]{10,20}$/', $old['phone'])) $errors[] = 'Please enter a valid phone number.';
            if (strlen($old['subject']) < 3 || strlen($old['subject']) > 150) $errors[] = 'Please enter a subject between 3 and 150 characters.';
            if (strlen($old['message']) < 10 || strlen($old['message']) > 5000) $errors[] = 'Your message must be between 10 and 5,000 characters.';
            if (!$errors) {
                Database::insert('INSERT INTO contact_messages (name, email, phone, subject, message) VALUES (?, ?, ?, ?, ?)', array_values($old));
                logActivity('contact', 'Support message received from ' . $old['email']);
                flash('success', 'Your message is now in the local NexaBank support inbox.');
                redirect('contact');
            }
        }
        render('public/contact', compact('errors', 'old'));
    }
}
