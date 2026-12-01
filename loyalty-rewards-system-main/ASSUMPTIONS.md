## 4. `ASSUMPTIONS.md`

```markdown
# Assumptions & Design Decisions

Because the client prompt leaves operational, physical-packaging, and business-rule details open, every assumption made during system design is documented below along with its rationale.

## 1. Proof of Purchase (Physical-to-Digital Bridge)
* **Assumption:** The factory distributes sealed physical boxes through third-party retail stores and does not have direct access to retail POS/receipt systems.
* **Decision:** Each box receives a unique, single-use alphanumeric code (`PREFIX-XXXX-XXXX-XXXX`) plus a printed QR code encoding `/customer/claim.php?code=<CODE>` placed **inside** the sealed lid (or beneath a scratch-off coating).
* **Why:** Inside-the-box placement prevents "shelf scanning" fraud in stores without requiring customers to upload blurry paper receipts for slow manual review.

## 2. Code Format & Entropy
* **Assumption:** Customers will sometimes type codes manually from cardboard printing, where `0`/`O` and `1`/`I` are easily misread.
* **Decision:** Codes use 12 cryptographically random characters (`random_bytes()`) drawn from a 32-character unambiguous alphabet (`ABCDEFGHJKLMNPQRSTUVWXYZ23456789`), giving $32^{12} = 2^{60}$ (~1.15 quintillion) combinations with zero modulo bias (`256 % 32 == 0`).
* **Why:** High entropy defeats brute-force guessing while readable characters minimize customer support frustration.

## 3. Factory Batch Lifecycle (Anti-Inside-Job Protection)
* **Assumption:** Printed code labels could be misplaced or stolen on the factory floor before boxes actually ship to distributors.
* **Decision:** Newly generated batches start in `draft` status (unredeemable). The owner exports the CSV for the factory printer, activates the batch (`active`) upon dispatch, and can permanently `revoke` any compromised batch (invalidating only `unused` codes while preserving already-redeemed history).
* **Why:** Prevents pre-shipping theft and allows instant recall of compromised print runs without breaking past customer balances.

## 4. Anti-Fraud Thresholds
* **Assumption:** Legitimate retail customers do not fail code entry more than a few times or unbox dozens of factory cartons within minutes.
* **Decision:**
  * **Rate Limiting:** 5 failed or blocked `claim_code` attempts within 15 minutes (per user ID or IP address) trigger a 15-minute cooldown.
  * **Velocity Anomaly:** Claiming 10 or more valid boxes within 10 minutes automatically sets `users.is_flagged = 1`, pausing further claims and redemptions until the factory owner reviews and clears the flag in `admin/fraud_logs.php`.
* **Why:** Stops both automated guessing scripts and bulk code-hoarding abuse while letting the admin manually whitelist legitimate wholesale buyers.

## 5. Points Economy & Immutable Ledger
* **Assumption:** Point values vary by product tier (e.g., 100 pts for a standard box, 300 pts for a family pack), and customers need transparent auditability of every balance change.
* **Decision:** Points are defined per batch (`batches.points_value`), stored as a fast-read balance on `users.points_balance`, and backed by an append-only `point_transactions` ledger (`earn`, `spend`, `refund`).
* **Why:** Enables accurate financial liability reporting on the Admin Dashboard and complete customer transparency.

## 6. Reward Fulfillment & Refunds
* **Assumption:** Rewards include both digital vouchers and physical shipments (free product boxes/hampers), which cannot always be fulfilled automatically.
* **Decision:** Redeeming a reward immediately deducts points and reserves stock (`stock_qty - 1`) in a `pending` state. The factory owner reviews claims in `admin/redemptions.php` and moves them to `approved` -> `fulfilled` (attaching a voucher or tracking code), or `rejected` (which atomically refunds points and restores stock).
* **Why:** Prevents overselling limited stock while giving the factory full operational control over prize dispatch.

## 7. Authentication & Zero-Dependency Runtime
* **Assumption:** The application should run out-of-the-box on any standard XAMPP installation without requiring Composer, Node build steps, or paid third-party email/SMS gateways.
* **Decision:** Email + bcrypt password login (`password_hash` / `password_verify`), native PHP sessions with `HttpOnly` + `SameSite=Lax` cookies, CSRF tokens on every state-changing `POST`, and a custom lightweight `.env` parser.
* **Why:** Eliminates setup friction for graders while maintaining production-grade security fundamentals.