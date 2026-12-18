<?php
$pageTitle = $pageTitle ?? 'NexaBank · Digital banking, clearly simulated';
$route = (string) ($_GET['r'] ?? 'home');
$currentUser = is_array($user ?? null) ? $user : null;
if (!$currentUser && !empty($_SESSION['user_id'])) {
    try { $currentUser = Auth::user(); } catch (Throwable $exception) { $currentUser = null; }
}
$unreadCount = 0;
if ($currentUser) {
    try { $unreadCount = (int) (Database::fetchOne('SELECT COUNT(*) AS total FROM notifications WHERE user_id = ? AND is_read = 0', [$currentUser['id']])['total'] ?? 0); }
    catch (Throwable $exception) { $unreadCount = 0; }
}
$isActive = static fn(array $routes): string => in_array($route, $routes, true) ? ' active' : '';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="NexaBank is an educational PHP and MySQL online banking simulation. No real money or banking network is used.">
    <meta name="theme-color" content="#090e21">
    <title><?= e($pageTitle) ?> · NexaBank</title>
    <link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script defer src="<?= e(asset('js/app.js')) ?>"></script>
</head>
<body class="<?= $currentUser ? 'authenticated-body' : 'public-body' ?>">
<a class="skip-link" href="#main-content">Skip to main content</a>
<?php if ($currentUser): ?>
<div class="app-frame">
    <div class="sidebar-overlay" data-sidebar-close aria-hidden="true"></div>
    <aside class="sidebar" id="app-sidebar" aria-label="Main navigation">
        <div class="sidebar-brand">
            <a class="brand brand-light" href="<?= e(url($currentUser['role'] === 'admin' ? 'admin-dashboard' : 'dashboard')) ?>" aria-label="NexaBank dashboard">
                <span class="brand-mark"><span></span><span></span><span></span></span>
                <span>NEXA<span>BANK</span></span>
            </a>
            <button class="icon-button sidebar-close" type="button" data-sidebar-close aria-label="Close navigation"><?= icon('close') ?></button>
        </div>
        <div class="workspace-label"><span><?= $currentUser['role'] === 'admin' ? 'ADMIN CONSOLE' : 'MY WORKSPACE' ?></span><span class="live-dot"></span></div>
        <nav class="sidebar-nav">
            <?php if ($currentUser['role'] === 'admin'): ?>
                <p class="nav-section">Overview</p>
                <a class="nav-link<?= $isActive(['admin-dashboard']) ?>" href="<?= e(url('admin-dashboard')) ?>"><?= icon('grid') ?><span>Command centre</span></a>
                <a class="nav-link<?= $isActive(['admin-reports']) ?>" href="<?= e(url('admin-reports')) ?>"><?= icon('chart') ?><span>Reports & insights</span></a>
                <p class="nav-section">Operations</p>
                <a class="nav-link<?= $isActive(['admin-customers', 'admin-customer']) ?>" href="<?= e(url('admin-customers')) ?>"><?= icon('users') ?><span>Customers</span></a>
                <a class="nav-link<?= $isActive(['admin-accounts']) ?>" href="<?= e(url('admin-accounts')) ?>"><?= icon('card') ?><span>Accounts</span></a>
                <a class="nav-link<?= $isActive(['admin-transactions', 'admin-transaction']) ?>" href="<?= e(url('admin-transactions')) ?>"><?= icon('transfer') ?><span>Transactions</span></a>
                <a class="nav-link<?= $isActive(['admin-messages']) ?>" href="<?= e(url('admin-messages')) ?>"><?= icon('mail') ?><span>Support inbox</span></a>
                <p class="nav-section">Configuration</p>
                <a class="nav-link<?= $isActive(['admin-settings']) ?>" href="<?= e(url('admin-settings')) ?>"><?= icon('settings') ?><span>Banking policies</span></a>
                <a class="nav-link<?= $isActive(['admin-activity']) ?>" href="<?= e(url('admin-activity')) ?>"><?= icon('file') ?><span>Activity log</span></a>
            <?php else: ?>
                <p class="nav-section">Overview</p>
                <a class="nav-link<?= $isActive(['dashboard']) ?>" href="<?= e(url('dashboard')) ?>"><?= icon('grid') ?><span>Dashboard</span></a>
                <a class="nav-link<?= $isActive(['accounts']) ?>" href="<?= e(url('accounts')) ?>"><?= icon('card') ?><span>My accounts</span></a>
                <a class="nav-link<?= $isActive(['transactions', 'transaction-details']) ?>" href="<?= e(url('transactions')) ?>"><?= icon('transfer') ?><span>Activity</span></a>
                <a class="nav-link<?= $isActive(['statement']) ?>" href="<?= e(url('statement')) ?>"><?= icon('file') ?><span>Statements</span></a>
                <p class="nav-section">Move money</p>
                <a class="nav-link<?= $isActive(['transfer']) ?>" href="<?= e(url('transfer')) ?>"><?= icon('transfer') ?><span>New transfer</span></a>
                <a class="nav-link<?= $isActive(['deposit']) ?>" href="<?= e(url('deposit')) ?>"><?= icon('plus') ?><span>Simulated deposit</span></a>
                <a class="nav-link<?= $isActive(['withdrawal']) ?>" href="<?= e(url('withdrawal')) ?>"><?= icon('wallet') ?><span>Simulated withdrawal</span></a>
                <a class="nav-link<?= $isActive(['beneficiaries']) ?>" href="<?= e(url('beneficiaries')) ?>"><?= icon('users') ?><span>Beneficiaries</span></a>
            <?php endif; ?>
        </nav>
        <div class="sidebar-bottom">
            <div class="simulation-note"><?= icon('info', 18) ?><div><strong>Simulation only</strong><span>No real funds. No bank rails.</span></div></div>
            <a class="sidebar-profile<?= $isActive(['profile']) ?>" href="<?= e(url('profile')) ?>">
                <span class="avatar avatar-small"><?php if ($currentUser['avatar']): ?><img src="<?= e(avatarUrl($currentUser['avatar'])) ?>" alt=""><?php else: ?><?= e(initials($currentUser['name'])) ?><?php endif; ?></span>
                <span><strong><?= e($currentUser['name']) ?></strong><small><?= e(ucfirst($currentUser['role'])) ?> account</small></span>
                <?= icon('settings', 17) ?>
            </a>
        </div>
    </aside>
    <div class="workspace">
        <header class="topbar">
            <div class="topbar-title">
                <button class="icon-button menu-toggle" type="button" data-sidebar-open aria-label="Open navigation" aria-controls="app-sidebar"><?= icon('menu') ?></button>
                <div><span class="eyebrow">NEXABANK / <?= $currentUser['role'] === 'admin' ? 'ADMIN' : 'PERSONAL' ?></span><strong><?= e($pageTitle) ?></strong></div>
            </div>
            <div class="topbar-actions">
                <span class="environment-pill"><span class="live-dot"></span> Demo environment</span>
                <a class="icon-button notification-button" href="<?= e(url('notifications')) ?>" aria-label="Notifications, <?= $unreadCount ?> unread"><?= icon('bell') ?><?php if ($unreadCount): ?><span class="notification-count" data-unread-count><?= $unreadCount > 99 ? '99+' : $unreadCount ?></span><?php else: ?><span class="notification-count" data-unread-count hidden>0</span><?php endif; ?></a>
                <form method="post" action="<?= e(url('logout')) ?>" class="logout-form"><?= csrfField() ?><button class="icon-button" type="submit" aria-label="Sign out" title="Sign out"><?= icon('logout') ?></button></form>
            </div>
        </header>
        <main class="main-content" id="main-content" tabindex="-1">
            <?php foreach (flashes() as $flash): ?><div class="alert alert-<?= e(statusClass($flash['type'])) ?>" role="status"><span><?= icon($flash['type'] === 'success' ? 'check' : 'info', 19) ?></span><p><?= e($flash['message']) ?></p><button type="button" class="alert-close" data-dismiss aria-label="Dismiss">×</button></div><?php endforeach; ?>
            <?= $content ?>
            <footer class="app-footer"><span>© <?= date('Y') ?> NexaBank educational simulation</span><span>PHP · MySQL · Integer-minor-unit ledger</span></footer>
        </main>
    </div>
</div>
<?php else: ?>
<header class="public-header">
    <div class="public-container nav-wrap">
        <a class="brand brand-light" href="<?= e(url('home')) ?>"><span class="brand-mark"><span></span><span></span><span></span></span><span>NEXA<span>BANK</span></span></a>
        <button class="icon-button public-menu-button" type="button" data-public-menu aria-label="Toggle navigation" aria-expanded="false"><?= icon('menu') ?></button>
        <nav class="public-nav" data-public-nav aria-label="Public navigation">
            <a class="<?= $route === 'home' ? 'active' : '' ?>" href="<?= e(url('home')) ?>">Home</a>
            <a class="<?= $route === 'about' ? 'active' : '' ?>" href="<?= e(url('about')) ?>">Why NexaBank</a>
            <a class="<?= $route === 'security' ? 'active' : '' ?>" href="<?= e(url('security')) ?>">Security</a>
            <a class="<?= $route === 'contact' ? 'active' : '' ?>" href="<?= e(url('contact')) ?>">Contact</a>
        </nav>
        <div class="public-actions"><a class="text-link" href="<?= e(url('login')) ?>">Sign in</a><a class="button button-primary button-small" href="<?= e(url('register')) ?>">Open demo account <?= icon('arrow', 16) ?></a></div>
    </div>
</header>
<main id="main-content" tabindex="-1">
    <div class="public-container flash-container"><?php foreach (flashes() as $flash): ?><div class="alert alert-<?= e(statusClass($flash['type'])) ?>" role="status"><span><?= icon('info', 19) ?></span><p><?= e($flash['message']) ?></p><button type="button" class="alert-close" data-dismiss aria-label="Dismiss">×</button></div><?php endforeach; ?></div>
    <?= $content ?>
</main>
<footer class="public-footer"><div class="public-container footer-grid"><div><a class="brand brand-light" href="<?= e(url('home')) ?>"><span class="brand-mark"><span></span><span></span><span></span></span><span>NEXA<span>BANK</span></span></a><p>A clearer way to learn modern digital banking.<br>Built for education, not real financial transactions.</p></div><div><strong>Explore</strong><a href="<?= e(url('about')) ?>">Platform</a><a href="<?= e(url('security')) ?>">Security model</a><a href="<?= e(url('contact')) ?>">Support inbox</a></div><div><strong>Get started</strong><a href="<?= e(url('register')) ?>">Create demo profile</a><a href="<?= e(url('login')) ?>">Customer sign in</a><a href="<?= e(url('login')) ?>">Administrator sign in</a></div><div class="footer-disclaimer"><strong>Important</strong><p>NexaBank is a fictional institution. Balances, deposits, withdrawals and transfers are simulated data only.</p></div></div><div class="public-container footer-bottom"><span>© <?= date('Y') ?> NexaBank Demo</span><span>Designed for learning · Built with PHP & MySQL</span></div></footer>
<?php endif; ?>
<noscript><div class="noscript">JavaScript is disabled. All essential banking forms still work; live status refresh and interactive helpers are unavailable.</div></noscript>
</body>
</html>
