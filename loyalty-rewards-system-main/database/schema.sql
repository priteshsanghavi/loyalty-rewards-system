CREATE DATABASE IF NOT EXISTS loyalty_rewards
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE loyalty_rewards;

-- 1. Users (Customers & Factory Admins)
CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
    points_balance INT NOT NULL DEFAULT 0,
    is_flagged TINYINT(1) NOT NULL DEFAULT 0,
    flag_reason VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB;

-- 2. Factory Batches (Printed box runs)
CREATE TABLE IF NOT EXISTS batches (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    batch_code VARCHAR(40) NOT NULL,
    product_name VARCHAR(150) NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    points_value INT UNSIGNED NOT NULL,
    status ENUM('draft', 'active', 'revoked') NOT NULL DEFAULT 'draft',
    expires_at DATETIME DEFAULT NULL,
    created_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_batches_code (batch_code),
    CONSTRAINT fk_batches_creator FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- 3. Individual Box Codes (Single-use proof of purchase)
CREATE TABLE IF NOT EXISTS product_codes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    batch_id INT UNSIGNED NOT NULL,
    code VARCHAR(32) NOT NULL,
    status ENUM('unused', 'redeemed', 'revoked') NOT NULL DEFAULT 'unused',
    redeemed_by INT UNSIGNED DEFAULT NULL,
    redeemed_at DATETIME DEFAULT NULL,
    redeemed_ip VARCHAR(45) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_product_codes_code (code),
    KEY idx_product_codes_batch_status (batch_id, status),
    CONSTRAINT fk_codes_batch FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE CASCADE,
    CONSTRAINT fk_codes_user FOREIGN KEY (redeemed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 4. Rewards Catalog
CREATE TABLE IF NOT EXISTS rewards (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,
    points_cost INT UNSIGNED NOT NULL,
    stock_qty INT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 5. Customer Reward Redemptions
CREATE TABLE IF NOT EXISTS redemptions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    reward_id INT UNSIGNED NOT NULL,
    points_spent INT UNSIGNED NOT NULL,
    status ENUM('pending', 'approved', 'fulfilled', 'rejected') NOT NULL DEFAULT 'pending',
    voucher_code VARCHAR(64) DEFAULT NULL,
    admin_note VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_redemptions_user (user_id, created_at),
    CONSTRAINT fk_redemptions_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_redemptions_reward FOREIGN KEY (reward_id) REFERENCES rewards(id)
) ENGINE=InnoDB;

-- 6. Immutable Points Ledger (Earn & Spend history)
CREATE TABLE IF NOT EXISTS point_transactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    type ENUM('earn', 'spend', 'refund') NOT NULL,
    points INT NOT NULL,
    reference_code VARCHAR(64) DEFAULT NULL,
    description VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pt_user_date (user_id, created_at),
    CONSTRAINT fk_pt_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- 7. Security & Fraud Audit Log
CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED DEFAULT NULL,
    ip_address VARCHAR(45) NOT NULL,
    attempted_code VARCHAR(64) DEFAULT NULL,
    action VARCHAR(50) NOT NULL,
    status ENUM('success', 'failed', 'blocked', 'flagged') NOT NULL,
    details VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_audit_rate_ip (ip_address, action, status, created_at),
    KEY idx_audit_rate_user (user_id, action, status, created_at),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Starter Rewards Catalog
INSERT INTO rewards (title, description, points_cost, stock_qty, is_active) VALUES
('Rs. 100 Cashback Voucher', 'Instant Rs. 100 discount voucher valid on your next retail pack.', 200, 100, 1),
('Free Standard Product Box', 'Redeem for one complimentary standard factory-sealed box delivered to your address.', 500, 50, 1),
('Factory VIP Gift Hamper', 'Limited edition assorted family gift box with bonus merchandise.', 1200, 20, 1);