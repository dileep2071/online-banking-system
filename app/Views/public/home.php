<?php $pageTitle = 'Digital banking, clearly simulated'; ?>
<section class="hero">
    <div class="public-container hero-grid">
        <div>
            <span class="hero-kicker">A modern core banking learning lab</span>
            <h1>Money in motion.<br><span class="gradient-text">Clarity in every move.</span></h1>
            <p class="hero-copy">Explore atomic transfers, reserved balances, scheduled payments and administrator review in a secure educational banking simulation—without touching real money.</p>
            <div class="hero-actions"><a class="button button-primary button-large" href="<?= e(url('register')) ?>">Create your demo profile <?= icon('arrow', 18) ?></a><a class="button button-ghost button-large" href="<?= e(url('about')) ?>"><?= icon('grid', 18) ?> Explore the platform</a></div>
            <div class="hero-assurance"><span><?= icon('shield', 16) ?> CSRF & session protection</span><span><?= icon('lock', 16) ?> Transaction PIN</span><span><?= icon('check', 16) ?> Atomic MySQL ledger</span></div>
        </div>
        <div class="hero-visual" aria-label="Illustrative NexaBank account dashboard">
            <div class="hero-orb"></div>
            <div class="bank-preview">
                <div class="preview-top"><span class="preview-brand"><i></i> NEXABANK</span><span class="preview-avatar">AS</span></div>
                <div class="preview-body"><span class="preview-label">Total demo balance</span><div class="preview-balance">₹1,10,500 <small>.00</small></div>
                    <div class="preview-card"><div class="preview-card-row"><span>NEXA / SAVINGS</span><span>INR</span></div><div class="preview-number">•••• &nbsp;•••• &nbsp;0001</div><div class="preview-card-row"><span>AARAV SHARMA</span><span>DEMO</span></div></div>
                    <div class="preview-chart" aria-hidden="true"><i style="height:28%"></i><i style="height:44%"></i><i style="height:36%"></i><i style="height:65%"></i><i style="height:52%"></i><i style="height:78%"></i><i style="height:62%"></i><i style="height:88%"></i></div>
                </div>
            </div>
            <div class="floating-chip chip-one"><span class="chip-icon"><?= icon('shield', 19) ?></span><span><strong>Hold protected</strong><small>Available balance updated</small></span></div>
            <div class="floating-chip chip-two"><span class="chip-icon"><?= icon('check', 19) ?></span><span><strong>Transfer posted</strong><small>Two ledger entries created</small></span></div>
        </div>
    </div>
</section>
<section class="trust-strip"><div class="public-container trust-grid">
    <div class="trust-item"><?= icon('users') ?><span><strong><?= e(number_format((int) ($stats['customers'] ?? 0))) ?></strong><small>Demo customer profiles</small></span></div>
    <div class="trust-item"><?= icon('card') ?><span><strong><?= e(number_format((int) ($stats['accounts'] ?? 0))) ?></strong><small>Active simulated accounts</small></span></div>
    <div class="trust-item"><?= icon('transfer') ?><span><strong><?= e(number_format((int) ($stats['transactions'] ?? 0))) ?></strong><small>Completed ledger transactions</small></span></div>
    <div class="trust-item"><?= icon('shield') ?><span><strong>100% local</strong><small>No external payment network</small></span></div>
</div></section>
<section class="public-section"><div class="public-container">
    <div class="section-heading center"><span class="section-kicker">Banking, under the hood</span><h2>Everything a modern ledger needs.<br>Nothing a classroom doesn’t.</h2><p>Follow every rupee from validation to settlement. NexaBank makes complex financial workflows visible, testable and safe to explore.</p></div>
    <div class="feature-grid">
        <article class="feature-card"><span class="feature-number">01</span><span class="feature-icon"><?= icon('transfer', 23) ?></span><h3>Atomic transfers</h3><p>Deterministic row locks, ownership checks and transactional balance updates keep every demo transfer consistent—even under concurrency.</p></article>
        <article class="feature-card"><span class="feature-number">02</span><span class="feature-icon"><?= icon('wallet', 23) ?></span><h3>Available-balance holds</h3><p>High-value and scheduled payments reserve funds up front. Approval settles the hold; rejection or cancellation releases it.</p></article>
        <article class="feature-card"><span class="feature-number">03</span><span class="feature-icon"><?= icon('clock', 23) ?></span><h3>Scheduled payments</h3><p>Choose a future date within the configured horizon. Due transfers process through the same controlled ledger workflow.</p></article>
        <article class="feature-card"><span class="feature-number">04</span><span class="feature-icon"><?= icon('file', 23) ?></span><h3>Double-entry history</h3><p>Every internal transfer creates matching debit and credit entries with balance-after values and a permanent event timeline.</p></article>
        <article class="feature-card"><span class="feature-number">05</span><span class="feature-icon"><?= icon('shield', 23) ?></span><h3>Layered security</h3><p>Prepared statements, CSRF tokens, password hashing, role checks and a separate transaction PIN protect each workflow.</p></article>
        <article class="feature-card"><span class="feature-number">06</span><span class="feature-icon"><?= icon('chart', 23) ?></span><h3>Operational insight</h3><p>Statements, CSV exports, notifications, policy limits and administrator reports turn raw records into useful learning material.</p></article>
    </div>
</div></section>
<section class="public-section light-section"><div class="public-container split-section">
    <div><span class="section-kicker">Precision by design</span><h2 style="color:var(--ink)">A ledger that adds up.<br>By construction.</h2><p>Money is parsed into integer minor units before any calculation. MySQL transactions commit account updates, holds, ledger entries, events and notifications as one unit of work.</p><ul class="check-list"><li><?= icon('check', 18) ?><span><strong>Deterministic locking</strong><br><span class="muted">Accounts are locked in ascending ID order.</span></span></li><li><?= icon('check', 18) ?><span><strong>Duplicate-submission protection</strong><br><span class="muted">Unique client tokens prevent accidental repeat transfers.</span></span></li><li><?= icon('check', 18) ?><span><strong>Explicit simulation boundary</strong><br><span class="muted">External deposits and withdrawals are labelled as simulated.</span></span></li></ul></div>
    <div class="code-window" aria-label="Illustrative transaction pseudocode"><div class="code-top"><i></i><i></i><i></i></div><div class="code-body"><span class="purple">beginTransaction</span>();
lockAccounts(<span class="cyan">ascendingIdOrder</span>);
assertOwnershipAndLimits();

<span class="purple">if</span> (requiresReview || scheduled) {
    reserveAvailableBalance();
} <span class="purple">else</span> {
    postDebitAndCredit();
}

writeLedgerAndEvents();
<span class="green">commit</span>(); <span class="cyan">// atomically</span></div></div>
</div></section>
<section class="public-section" style="padding-top:0"><div class="public-container"><div class="cta-panel"><div><span class="section-kicker" style="color:#d9ccff">Your sandbox is ready</span><h2>See every move. Learn every rule.</h2><p>Sign in with the demo customer or administrator to explore both sides of the ledger.</p></div><a class="button button-cyan button-large" href="<?= e(url('login')) ?>">Enter the demo <?= icon('arrow', 18) ?></a></div></div></section>
