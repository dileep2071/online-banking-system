<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/Core/helpers.php';

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    $checks++;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
};
$throws = static function (callable $callback, string $label) use ($check): void {
    try { $callback(); } catch (DomainException $exception) { $check(true, $label); return; }
    $check(false, $label);
};

$check(moneyToCents('0.00') === 0, 'Zero is valid for internal balance calculations');
$check(moneyToCents('0001.20') === 120, 'Leading zeroes and paise parse exactly');
$check(moneyToCents(str_repeat('0', 30) . '1.25') === 125, 'Long leading zeroes cannot overflow integer parsing');
$check(transactionAmountToCents('1.00') === 100, 'One rupee is the minimum transaction');
$check(databaseMoneyToCents('-100.25') === -10025, 'Signed database decimals decode exactly');
$check(centsToMoney(-10025) === '-100.25', 'Negative cents format without remainder errors');
$check(subtractMoney('100.25', '0.25') === '100.00', 'Balance subtraction uses integer minor units');
$check(money('100.25') === '₹100.25', 'Decimal display does not require a float');
$check(money(centsToMoney(10025)) === '₹100.25', 'Cents round-trip through display formatting');
$throws(static fn() => transactionAmountToCents('0.00'), 'Zero-width transaction is rejected');
$throws(static fn() => transactionAmountToCents('0.99'), 'Sub-rupee transaction is rejected');
$throws(static fn() => moneyToCents('-1.00'), 'Negative user input is rejected');
$throws(static fn() => moneyToCents('1.001'), 'Three decimal places are rejected');
$throws(static fn() => moneyToCents('1000000001.00'), 'Oversized user amount is rejected');
$throws(static fn() => moneyToCents('1e3'), 'Scientific notation is rejected');
$throws(static fn() => moneyToCents('abc'), 'Non-numeric input is rejected');

echo "\n{$checks} money/security checks passed.\n";
