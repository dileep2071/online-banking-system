<?php /** @var array $tableTransactions */ ?>
<div class="table-responsive">
<table class="data-table transaction-table">
    <thead><tr><th>Transaction</th><th>Date</th><th>Parties</th><th>Type</th><th class="align-right">Amount</th><th>Status</th><th><span class="sr-only">Open</span></th></tr></thead>
    <tbody>
    <?php foreach ($tableTransactions as $row): ?>
        <?php $outgoing = (int) ($row['sender_user_id'] ?? 0) === (int) $tableUser['id']; ?>
        <tr>
            <td><a class="reference-link" href="<?= e(url($tableAdmin ? 'admin-transaction' : 'transaction-details', ['id' => $row['id']])) ?>"><?= e($row['reference']) ?></a><small class="cell-subtitle"><?= e($row['description']) ?></small></td>
            <td><span class="nowrap"><?= e(formatDate($row['created_at'], 'd M Y')) ?></span><small class="cell-subtitle"><?= e(formatDate($row['created_at'], 'h:i A')) ?></small></td>
            <td><?php if ($row['sender_account_number']): ?><span class="party-name"><?= e($row['sender_name'] ?? 'External simulation') ?></span><small class="cell-subtitle"><?= e(maskAccount($row['sender_account_number'])) ?></small><?php else: ?><span class="party-name">External demo source</span><small class="cell-subtitle">No real funds</small><?php endif; ?><?php if ($row['recipient_account_number']): ?><span class="party-arrow">→ <?= e($row['recipient_name'] ?? '') ?></span><small class="cell-subtitle"><?= e(maskAccount($row['recipient_account_number'])) ?></small><?php endif; ?></td>
            <td><span class="type-label"><?= e(ucfirst($row['transaction_type'])) ?></span><?php if ($row['scheduled_for']): ?><small class="cell-subtitle">For <?= e(formatDate($row['scheduled_for'], 'd M, h:i A')) ?></small><?php endif; ?></td>
            <td class="align-right"><strong class="amount <?= !$tableAdmin ? ($outgoing ? 'amount-out' : 'amount-in') : '' ?>"><?= !$tableAdmin ? ($outgoing ? '−' : '+') : '' ?><?= e(money($row['amount'])) ?></strong></td>
            <td><span class="status status-<?= e(statusClass($row['status'])) ?>" data-status-badge><span></span><?= e(statusLabel($row['status'])) ?></span></td>
            <td><a class="row-action" href="<?= e(url($tableAdmin ? 'admin-transaction' : 'transaction-details', ['id' => $row['id']])) ?>" aria-label="View <?= e($row['reference']) ?>"><?= icon('arrow', 17) ?></a></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php if (!$tableTransactions): ?><div class="empty-state"><?= icon('file', 30) ?><h3>No transactions found</h3><p>Try changing the filters or create a new simulated transaction.</p></div><?php endif; ?>
