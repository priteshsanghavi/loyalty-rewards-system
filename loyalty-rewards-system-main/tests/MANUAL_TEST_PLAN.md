# Manual Test Plan & Execution Results

**Environment:** Windows + XAMPP (Apache + PHP 8.x + MySQL InnoDB)
**Automated CLI Suite:** `C:\xampp\php\php.exe tests\test_redemption.php` (8/8 assertions passing)

| ID | Feature / Scenario | Steps to Reproduce | Expected Outcome | Result |
| :--- | :--- | :--- | :--- | :--- |
| **MT-01** | Customer registration & role protection | Register a new user at `/register.php` and attempt to navigate to `/admin/dashboard.php`. | Account is created with `role = customer`; accessing admin pages redirects back to `/customer/dashboard.php` with a permission error. | PASS |
| **MT-02** | Admin batch creation (Draft state) | Log in as Admin, open `/admin/batches.php`, generate 10 codes for "Premium Tea Box" (150 pts each). | Batch saves in `draft` status, displays 10 unambiguous codes (`BOX-XXXX-XXXX-XXXX`), and rejects customer claims until activated. | PASS |
| **MT-03** | CSV export for factory printing | Click **CSV** on a batch in `/admin/batches.php` and inspect the downloaded file. | Downloads `<batch_code>_codes.csv` containing `box_code`, `points_value`, `expires_at`, and full `qr_claim_url`. | PASS |
| **MT-04** | QR link deep-link across login | Log out, open a copied `qr_claim_url` (`/customer/claim.php?code=...`), then sign in as Customer. | Redirects to `/login.php?next=...`; after login, returns directly to `/customer/claim.php` with the box code pre-filled. | PASS |
| **MT-05** | Single-use code redemption | Submit a valid code from an `active` batch, then submit the exact same code a second time. | First submission credits points and logs `earn` in ledger; second submission fails with *"This code has already been redeemed."* | PASS |
| **MT-06** | Batch revocation | Click **Revoke** on an active batch in `/admin/batches.php`, then try claiming an unused code from it. | Unused codes change to `revoked` (already-redeemed history remains intact); customer claim fails with *"This code has been revoked."* | PASS |
| **MT-07** | Brute-force rate limiting | Enter 5 random invalid codes in a row on `/customer/claim.php`, then try a 6th (valid) code. | 6th attempt is blocked for 15 minutes and logged as `blocked` in `/admin/fraud_logs.php`. | PASS |
| **MT-08** | Reward redemption & inventory lock | Redeem a 200-pt reward on `/customer/rewards.php` with sufficient balance. | Deducts 200 pts, decrements `rewards.stock_qty` by 1, creates a `pending` redemption, and logs negative `spend` transaction. | PASS |
| **MT-09** | Admin fulfillment & voucher issuance | In `/admin/redemptions.php`, enter a voucher/tracking code and click **Fulfill**. | Status changes to `fulfilled`; customer sees the voucher code and admin note on `/customer/history.php`. | PASS |
| **MT-10** | Admin rejection & automatic refund | Redeem another reward, then click **Reject & Refund** in `/admin/redemptions.php`. | Points are refunded to customer balance, reward stock increments by 1, and a `refund` entry appears in customer ledger. | PASS |
| **MT-11** | Flagged account review & unflag | Flag a customer from `/admin/fraud_logs.php`, confirm claims are paused, then click **Clear Flag**. | While flagged, customer cannot claim codes or redeem rewards; after clearing flag, access restores immediately. | PASS |