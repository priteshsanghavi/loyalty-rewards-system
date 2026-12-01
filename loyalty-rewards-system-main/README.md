# BoxRewards — Factory Customer Loyalty Rewards System

A PHP & MySQL web application that connects **physical product boxes** sold through retail stores to a **digital loyalty rewards platform**. Customers verify purchases using unique single-use QR/alphanumeric codes printed inside each sealed box, earn points, and redeem rewards—while the factory owner manages code batches, fulfills prizes, and monitors anti-fraud alerts from a dedicated Admin Command Center.

## Core Capabilities

* **Proof of Purchase:** Cryptographically random, unambiguous 12-character box codes (`BOX-XXXX-XXXX-XXXX`) with deep-linking QR URLs (`/customer/claim.php?code=...`).
* **Layered Anti-Fraud & Reuse Prevention:**
  * Atomic InnoDB transactions with `SELECT ... FOR UPDATE` row-level locking to eliminate double-redemption race conditions.
  * One-way batch lifecycle (`draft` -> `active` -> `revoked`) to neutralize stolen factory print runs before shipping.
  * Brute-force rate limiting (5 failed attempts within 15 minutes per user/IP).
  * Velocity anomaly detection (auto-flags accounts claiming 10+ boxes within 10 minutes).
  * Full immutable `point_transactions` ledger and `audit_logs` security trail.
* **Factory Owner (Admin) Dashboard:** Real-time KPIs (redemption rate, point liability, pending claims, 24h alerts), batch CSV export for printers (with spreadsheet formula-injection protection), rewards catalog management, atomic fulfill/reject-with-refund pipeline, and flagged-account controls.

## Tech Stack

* **Backend:** PHP 8.x (strict types, native PDO prepared statements, zero external Composer dependencies)
* **Database:** MySQL / MariaDB (InnoDB storage engine for ACID transactions & row locks)
* **Frontend:** Server-rendered PHP + Tailwind CSS (CDN)
* **Local Runtime:** XAMPP (Apache + MySQL)

## Project Structure

```text
loyalty-rewards/
├── config/          # .env loader, PDO DB singleton, auth/CSRF guards, anti-fraud engine
├── database/        # schema.sql (7 InnoDB tables) + seed.php (default accounts)
├── includes/        # Shared role-aware navbar, flash alerts, footer
├── admin/           # Dashboard KPIs, batch generator/CSV, rewards CRUD, fulfillment, fraud logs
├── customer/        # Wallet dashboard, QR/manual code claim, rewards catalog, history ledger
├── tests/           # Automated PHP CLI test suite + manual test plan
├── index.php        # Landing page & smart role router
├── login.php        # Shared login with safe ?next= QR redirect
├── register.php     # Customer registration
└── logout.php       # CSRF-protected session teardown