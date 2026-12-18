<?php $pageTitle = 'Secure sign in'; ?>
<div class="auth-shell">
    <aside class="auth-aside"><span class="hero-kicker">Welcome back</span><h1>Your financial workspace, in focus.</h1><p>Sign in to explore simulated accounts, atomic transfers and a complete audit trail.</p><div class="auth-benefits"><span><?= icon('shield', 19) ?> Role-based customer and admin access</span><span><?= icon('lock', 19) ?> Separate PIN for financial actions</span><span><?= icon('file', 19) ?> Permanent transaction event history</span></div></aside>
    <section class="auth-form-side"><div class="auth-card"><span class="eyebrow">Secure access</span><h2>Sign in to NexaBank</h2><p>Use your demo credentials. This is not a real banking login.</p>
        <?php if ($errors): ?><div class="form-error-summary" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <form method="post" action="<?= e(url('login')) ?>"><?= csrfField() ?>
            <div class="form-group"><label for="email">Email address</label><div class="input-icon"><?= icon('mail', 18) ?><input class="form-control" type="email" id="email" name="email" value="<?= e($email) ?>" required autofocus autocomplete="username" placeholder="you@example.com"></div></div>
            <div class="form-group"><label for="password">Password</label><div class="input-action"><input class="form-control" type="password" id="password" name="password" required autocomplete="current-password" placeholder="Enter your password"><button class="icon-button" type="button" data-password-toggle="password" aria-label="Show password" aria-pressed="false"><span class="sr-only">Show</span><?= icon('eye', 18) ?></button></div></div>
            <button class="button button-primary button-block button-large" type="submit">Sign in securely <?= icon('arrow', 18) ?></button>
        </form>
        <div class="demo-credentials"><strong>Explore with seeded demo access</strong>Customer: <code>customer@example.com</code> / <code>Customer@123</code><br>Admin: <code>admin@nexabank.local</code> / <code>Admin@123</code><br>Transaction PIN: <code>2468</code></div>
        <p class="auth-switch">New to the simulation? <a href="<?= e(url('register')) ?>">Create a demo profile</a></p>
    </div></section>
</div>
