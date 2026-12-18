# NexaBank release verification

Verified on **18 December 2026** with an isolated user-space runtime:

- PHP 8.4.29 with native PDO MySQL
- MariaDB 11.8.9 / InnoDB
- Chromium 153 via Playwright
- Six PHP built-in web workers for concurrency scenarios
- Fresh schema imports for test isolation

The completed GasConnect and AllocEdu projects were not modified.

## Results

| Suite | Result | Coverage |
|---|---:|---|
| Native PHP lint | **50/50 files** | Every PHP source, view, controller, script, and test |
| JavaScript syntax | **Pass** | `public/assets/js/app.js` with `node --check` |
| Schema/installer | **Pass** | Safety refusal without `--fresh`; fresh import; exactly 10 tables; socket PDO verification |
| Public/authenticated smoke | **39 checks** | Every public, customer, and admin route; role and ownership boundaries |
| Financial workflows | **168 checks** | Real HTTP forms plus independent SQL balance/hold/ledger assertions |
| Multi-worker concurrency | **43 checks** | Six-worker transfer/adjustment idempotency, opposing transfers, limit race, review races, scheduler and suspension races |
| Chromium | **33 checks** | Desktop/mobile, no root overflow, forms, admin review, polling, labels, console |
| Additional hardening | **31 checks** | Payload-mismatched tokens, PIN lockout, input limits, settings, avatar security |
| Included money tests | **16 checks** | Exact parsing, signed decimals, rounding boundaries, invalid input |
| Included install tests | **16 checks** | Seed hashes, counts, balances, holds, ledger reconciliation |

## Financial workflow evidence

The HTTP/SQL workflow suite verified:

- Wrong PIN, invalid CSRF, cross-owner sender, zero amount, and insufficient available balance cause no mutation.
- ₹100.25 immediate transfer debits/credits exact integer-paise amounts and writes two ledger entries.
- Same-token retries return the original transaction without a second balance effect.
- High-value holds reserve available balance without prematurely changing settled balance.
- Administrator rejection releases a hold; approval settles balance and hold exactly once.
- Review and cancellation replays cannot release or settle twice.
- Customer cancellation releases pending and scheduled holds.
- Due low-value schedules complete through the CLI; due high-value schedules move to review and retain their hold.
- Simulated deposits/withdrawals are exact, labelled, and idempotent.
- Statement ownership, beneficiary ownership, CSV formula neutralization, and support-message escaping hold.
- Registration starts pending; verification and first-account creation commit together.
- Zero and positive opening deposits work; positive openings write a credit ledger entry.
- Password/PIN changes, suspension sign-out, reactivation, and guarded account closure work.
- Policy changes affect new checks; invalid policy combinations store nothing.
- Notification read state, logout CSRF, and session-local login throttling work.

## Concurrency evidence

Separate sessions and PHP workers were used rather than relying only on sequential requests:

1. **Six identical submissions:** one transaction ID, one debit, one credit, one ledger pair.
2. **Opposing transfers:** sorted account locking avoids deadlock; both net correctly.
3. **Daily-limit race:** exactly one request fits the remaining policy amount; the other receives a validation error and no debit occurs.
4. **Two simultaneous approvals:** one settlement and one completion event only.
5. **Approval versus cancellation:** either serial outcome is valid; no residual hold or double effect is allowed.
6. **Two scheduler processes:** one due schedule settles once with one ledger pair and one completion event.
7. **Six identical simulated deposits:** the unique-key exception path returns the original transaction for every retry; exactly one credit and one ledger entry commit.
8. **Transfer versus account suspension:** consistent account-then-owner locking avoids deadlock; the transfer either commits before suspension or is rejected without a partial ledger effect.

Existing transaction rows are locked before account rows during review/settlement and idempotency lookup. Account administration locks existing accounts in ascending ID order before locking owner rows in ascending ID order. This avoids optimizer-dependent joined-`FOR UPDATE` lock ordering.

`READ COMMITTED` is intentional: aggregate daily-limit reads must see the latest committed state after waiting for an account lock.

## Browser evidence

Chromium verified:

- Distinct public hero and six feature cards
- Customer accounts, dashboard, and administrator console
- Beneficiary quick-fill and exact transfer preview
- Progressive schedule fields and required date behavior
- Real customer transfer and administrator approval submissions
- Live customer polling after an administrator decision
- Desktop and 390 px mobile layouts without root-level horizontal overflow
- Wide tables retain their own internal scrollers
- Mobile public menu and settled customer sidebar open/close
- Accessible labels on transfer controls
- No browser console errors or uncaught page errors

Screens were also visually reviewed at desktop and mobile sizes.

## Hardening evidence

- Reusing an idempotency token with different details is rejected and issues a fresh token.
- Five bad transaction PINs trigger a session throttle; the correct sixth PIN cannot move money during that window.
- HTML `maxlength` bypass attempts are rejected server-side.
- Malformed policy amounts return validation feedback without changing settings.
- Valid avatars use random filenames outside the public root.
- Owners and administrators can use the media endpoint; another customer receives HTTP 403.
- Fake images are rejected and cannot replace an existing avatar.

## Repeatable tests included in the ZIP

```bash
php tests/money_test.php
php tests/verify_install.php
```

The full release harness used isolated HTTP/SQL/browser drivers and is not required to run the application. The included tests are lightweight, portable starting points. `verify_install.php` expects pristine demo data.

## Verification boundary

These results demonstrate the implemented educational workflows in the stated runtime. They are not a production security certification, a real payment-network test, or cross-browser coverage beyond Chromium. Login/PIN throttling is application/session-level; a public deployment still needs infrastructure rate limiting, HTTPS, monitoring, backups, and independent security review.

The release archive is assembled from the pristine, artifact-free tree after restoring the demo data and removing runtime sessions/logs/uploads. The exact tree is linted, the ZIP file list is audited, and archive integrity plus SHA-256 are verified externally before delivery. The archive hash is supplied with the download rather than embedded recursively in the ZIP.
