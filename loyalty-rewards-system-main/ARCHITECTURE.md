# System Architecture

## 1. Tech Stack & Rationale

| Layer | Technology | Why Chosen |
| :--- | :--- | :--- |
| **Server / Logic** | PHP 8.x (`strict_types=1`) | Native XAMPP support, zero build pipeline, fast server-rendered pages, strong built-in CSPRNG (`random_bytes`) and password hashing (`password_hash`). |
| **Database** | MySQL / MariaDB (InnoDB) | Relational integrity via foreign keys plus ACID transactions and `SELECT ... FOR UPDATE` row-level locks—critical for preventing double-redemption and double-spend race conditions. |
| **Data Access** | PDO (`ATTR_EMULATE_PREPARES => false`) | Enforces true server-side prepared statements against SQL injection across all queries. |
| **UI Layer** | HTML5 + Tailwind CSS (CDN) | Responsive customer and admin dashboards without frontend bundler overhead. |
| **Security** | Custom `config/auth.php` + `config/security.php` | Centralizes CSRF validation, XSS escaping (`e()`), session fixation protection, rate limiting, and atomic redemption logic so web routes and CLI tests execute identical rules. |

## 2. System Flow Diagram (Atomic Code Claim & Anti-Fraud)

```mermaid
sequenceDiagram
    actor Customer
    participant Claim as customer/claim.php
    participant Sec as config/security.php
    participant DB as MySQL (InnoDB)
    actor Admin as Factory Owner

    Admin->>DB: 1. Create Batch (DRAFT) + Generate Random Codes
    Admin->>DB: 2. Export CSV & Activate Batch (ACTIVE)
    Customer->>Claim: 3. Scan Box QR / Submit Code (+ CSRF token)
    Claim->>Sec: redeem_product_code(userId, code, ip)
    Sec->>DB: Check is_flagged & 15-min rate limit (audit_logs)
    alt Flagged or Rate-Limited
        Sec->>DB: INSERT audit_logs (blocked)
        Sec-->>Customer: Reject with cooldown/review message
    else Allowed
        Sec->>DB: BEGIN TRANSACTION
        Sec->>DB: SELECT code + batch ... FOR UPDATE (row lock)
        alt Invalid / Draft / Revoked / Expired / Already Redeemed
            Sec->>DB: ROLLBACK
            Sec->>DB: INSERT audit_logs (failed)
            Sec-->>Customer: Reject with specific error
        else Unused & Active
            Sec->>DB: UPDATE product_codes SET status='redeemed'
            Sec->>DB: UPDATE users SET points_balance = points_balance + pts
            Sec->>DB: INSERT point_transactions (type='earn')
            Sec->>DB: COMMIT
            Sec->>DB: INSERT audit_logs (success) + check_velocity_anomaly()
            Sec-->>Customer: Success! Points credited
        end
    end