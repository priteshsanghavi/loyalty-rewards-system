## 6. `AI_LOG.md`

> **Important before committing:** Read through every entry below and make sure you can explain each bug and fix in your own words during a live demo. If you also hit and fixed any local XAMPP/environment errors while testing, add them too.

```markdown
# AI Collaboration & Decision Log

This log documents 7 key interactions used to design, build, and harden the Customer Loyalty Rewards System, including **3 specific cases where AI-generated code or design had flaws** that were identified and corrected.

---

### Interaction 1 — Understanding the Physical-to-Digital Loyalty Flow
* **Prompt Goal:** Break down how a factory selling physical boxes via retail stores proves purchase, prevents fraud, and monitors rewards in a web app.
* **Outcome:** Established the two-portal architecture (Customer Portal + Factory Admin Command Center) and the 5-layer anti-fraud model (inside-box high-entropy codes, atomic locking, draft/active/revoked batch lifecycle, rate limiting, and velocity anomaly detection).

### Interaction 2 — Choosing PHP + MySQL & Structuring the Repository
* **Prompt Goal:** Organize a clean PHP + MySQL folder structure suitable for XAMPP with separation of concerns and staged Git commits.
* **Outcome:** Separated `config/` (reusable DB/auth/security helpers), `admin/`, `customer/`, `includes/`, `database/`, and `tests/` so business and anti-fraud logic can be tested directly via CLI without duplicating code in page templates.

### Interaction 3 — Designing InnoDB Schema & Seeding Strategy *(AI Flaw #1 Caught & Fixed)*
* **Prompt Goal:** Create `database/schema.sql` with all tables and starter accounts.
* **Where the AI Was Wrong:** An initial draft pattern hardcoded static password hashes inside `schema.sql` and lacked a separate immutable ledger table (`point_transactions`), relying only on `users.points_balance`.
* **How I Noticed:** Hardcoded hashes in SQL are fragile and easy to mismatch during testing, and storing only a single integer balance made it impossible to audit refunds or prove how a customer reached their point total.
* **How I Fixed It:** Added a dedicated `point_transactions` ledger table (`earn`, `spend`, `refund`) to `schema.sql` and moved account creation into `database/seed.php` using PHP's native `password_hash(..., PASSWORD_DEFAULT)`.

### Interaction 4 — Atomic Code Redemption & Audit Persistence *(AI Flaw #2 Caught & Fixed)*
* **Prompt Goal:** Build `redeem_product_code()` in `config/security.php` with InnoDB transactions, rate limiting, and audit logging.
* **Where the AI Was Wrong:** When combining InnoDB transactions with failure logging, placing `log_audit()` *before* `$pdo->rollBack()` caused MySQL to roll back the `audit_logs` insert along with the failed transaction.
* **How I Noticed:** Testing repeated invalid/duplicate codes showed zero failed entries in `audit_logs`, meaning `is_rate_limited()` never reached the 5-attempt threshold and brute-force protection silently failed.
* **How I Fixed It:** Restructured every failure branch inside `redeem_product_code()` to call `$pdo->rollBack()` **first**, then call `log_audit()` outside the transaction so every failed attempt persists and reliably trips the 5-attempt rate limit (verified by Test 7 in `tests/test_redemption.php`).

### Interaction 5 — Factory Batch Generator & Safe CSV Export *(AI Flaw #3 Caught & Fixed)*
* **Prompt Goal:** Build `admin/batches.php` to generate random codes, toggle batch states, and export CSV files for factory printing.
* **Where the AI Was Wrong:** Initial CSV export logic wrote `product_name` directly to `fputcsv()` without sanitizing spreadsheet control characters, and a naive `INSERT` loop could fail an entire 5,000-code batch if a rare unique-key collision occurred.
* **How I Noticed:** Reviewed edge cases for Excel/Google Sheets opening untrusted product names (CSV formula injection via leading `=`, `+`, `-`, `@`) and unique-constraint handling during bulk inserts.
* **How I Fixed It:** Added `csv_safe()` sanitization before `fputcsv()` and switched bulk code generation to `INSERT IGNORE` with a retry counter checking `$insertCode->rowCount() === 1` inside a single transaction.

### Interaction 6 — QR Deep-Linking & Deadlock-Safe Reward Redemptions
* **Prompt Goal:** Build the Customer Portal (`customer/dashboard.php`, `claim.php`, `rewards.php`, `history.php`) and Admin fulfillment workflow (`admin/redemptions.php`).
* **Outcome:** Added safe internal `?next=` redirect validation in `login.php` (blocking external open-redirect phishing URLs) so logged-out QR scans land straight on `customer/claim.php?code=...` after sign-in. Enforced identical lock ordering (`users` row locked before `rewards` row via `SELECT ... FOR UPDATE`) in both `customer/rewards.php` and `admin/redemptions.php` to prevent deadlocks under concurrent redemptions and admin refunds.

### Interaction 7 — Automated Anti-Fraud Testing & Cleanup Isolation
* **Prompt Goal:** Write an automated PHP CLI test script covering single-use locking, batch states, rate limiting, and velocity flagging.