<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function get_client_ip(): string
{
    if (PHP_SAPI === 'cli') {
        return '127.0.0.1';
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function normalize_code(string $raw): string
{
    $clean = strtoupper(trim($raw));
    return preg_replace('/\s+/', '', $clean) ?? '';
}

function generate_product_code(string $prefix = 'BOX'): string
{
    // 32 unambiguous characters (no 0/O or 1/I confusion on printed boxes)
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $bytes = random_bytes(12);
    $chars = '';

    for ($i = 0; $i < 12; $i++) {
        $chars .= $alphabet[ord($bytes[$i]) % 32];
    }

    return sprintf(
        '%s-%s-%s-%s',
        strtoupper($prefix),
        substr($chars, 0, 4),
        substr($chars, 4, 4),
        substr($chars, 8, 4)
    );
}

function log_audit(
    PDO $pdo,
    ?int $userId,
    string $ip,
    ?string $attemptedCode,
    string $action,
    string $status,
    string $details = ''
): void {
    $stmt = $pdo->prepare(
        'INSERT INTO audit_logs (user_id, ip_address, attempted_code, action, status, details)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $userId,
        substr($ip, 0, 45),
        $attemptedCode !== null ? substr($attemptedCode, 0, 64) : null,
        substr($action, 0, 50),
        $status,
        substr($details, 0, 255),
    ]);
}

function is_rate_limited(
    PDO $pdo,
    ?int $userId,
    string $ip,
    int $maxAttempts = 5,
    int $windowMinutes = 15
): bool {
    $minutes = max(1, $windowMinutes);

    $sql = "SELECT COUNT(*) FROM audit_logs
            WHERE action = 'claim_code'
              AND status IN ('failed', 'blocked')
              AND created_at >= DATE_SUB(NOW(), INTERVAL {$minutes} MINUTE)
              AND (ip_address = ? OR (? IS NOT NULL AND user_id = ?))";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$ip, $userId, $userId]);

    return (int) $stmt->fetchColumn() >= $maxAttempts;
}

function check_velocity_anomaly(
    PDO $pdo,
    int $userId,
    string $ip,
    int $maxClaims = 10,
    int $windowMinutes = 10
): bool {
    $minutes = max(1, $windowMinutes);

    $sql = "SELECT COUNT(*) FROM audit_logs
            WHERE action = 'claim_code'
              AND status = 'success'
              AND user_id = ?
              AND created_at >= DATE_SUB(NOW(), INTERVAL {$minutes} MINUTE)";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$userId]);

    if ((int) $stmt->fetchColumn() >= $maxClaims) {
        $reason = "High redemption velocity: {$maxClaims}+ boxes claimed within {$minutes} minutes.";
        $flagStmt = $pdo->prepare(
            'UPDATE users SET is_flagged = 1, flag_reason = ? WHERE id = ?'
        );
        $flagStmt->execute([$reason, $userId]);
        log_audit($pdo, $userId, $ip, null, 'flag_user', 'flagged', $reason);
        return true;
    }

    return false;
}

/**
 * Atomically validates and redeems a single-use box code.
 * Returns ['ok' => bool, 'message' => string, 'points' => int, 'product' => string].
 */
function redeem_product_code(
    PDO $pdo,
    int $userId,
    string $rawCode,
    ?string $ip = null
): array {
    $clientIp = $ip ?? get_client_ip();
    $code = normalize_code($rawCode);

    if ($code === '' || !preg_match('/^[A-Z0-9\-]{6,32}$/', $code)) {
        log_audit($pdo, $userId, $clientIp, $rawCode, 'claim_code', 'failed', 'Malformed code format');
        return ['ok' => false, 'message' => 'Invalid code format. Check the code printed inside your box.'];
    }

    // 1. Block flagged accounts until reviewed by admin
    $userCheck = $pdo->prepare('SELECT is_flagged FROM users WHERE id = ?');
    $userCheck->execute([$userId]);
    if ((int) $userCheck->fetchColumn() === 1) {
        log_audit($pdo, $userId, $clientIp, $code, 'claim_code', 'blocked', 'Account flagged for suspicious activity');
        return ['ok' => false, 'message' => 'Your account is temporarily under review. Please contact support.'];
    }

    // 2. Enforce brute-force rate limit (5 failed attempts / 15 min)
    if (is_rate_limited($pdo, $userId, $clientIp, 5, 15)) {
        log_audit($pdo, $userId, $clientIp, $code, 'claim_code', 'blocked', 'Rate limit exceeded');
        return ['ok' => false, 'message' => 'Too many invalid attempts. Please wait 15 minutes before trying again.'];
    }

    try {
        // 3. Atomic transaction with row-level lock
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'SELECT pc.id AS code_id,
                    pc.status AS code_status,
                    b.id AS batch_id,
                    b.product_name,
                    b.points_value,
                    b.status AS batch_status,
                    (b.expires_at IS NOT NULL AND b.expires_at < NOW()) AS is_expired
             FROM product_codes pc
             INNER JOIN batches b ON b.id = pc.batch_id
             WHERE pc.code = ?
             FOR UPDATE'
        );
        $stmt->execute([$code]);
        $row = $stmt->fetch();

        if (!$row) {
            $pdo->rollBack();
            log_audit($pdo, $userId, $clientIp, $code, 'claim_code', 'failed', 'Code does not exist');
            return ['ok' => false, 'message' => 'This code was not found. Please double-check and try again.'];
        }

        if ($row['batch_status'] === 'draft') {
            $pdo->rollBack();
            log_audit($pdo, $userId, $clientIp, $code, 'claim_code', 'failed', 'Batch not yet activated');
            return ['ok' => false, 'message' => 'This product batch is not active yet.'];
        }

        if ($row['batch_status'] === 'revoked' || $row['code_status'] === 'revoked') {
            $pdo->rollBack();
            log_audit($pdo, $userId, $clientIp, $code, 'claim_code', 'failed', 'Batch or code revoked');
            return ['ok' => false, 'message' => 'This code has been revoked and cannot be redeemed.'];
        }

        if ((int) $row['is_expired'] === 1) {
            $pdo->rollBack();
            log_audit($pdo, $userId, $clientIp, $code, 'claim_code', 'failed', 'Batch expired');
            return ['ok' => false, 'message' => 'This reward code has expired.'];
        }

        if ($row['code_status'] !== 'unused') {
            $pdo->rollBack();
            log_audit($pdo, $userId, $clientIp, $code, 'claim_code', 'failed', 'Duplicate redemption attempt');
            return ['ok' => false, 'message' => 'This code has already been redeemed.'];
        }

        // 4. Mark code used, credit wallet, and record immutable ledger entry
        $points = (int) $row['points_value'];

        $updateCode = $pdo->prepare(
            "UPDATE product_codes
             SET status = 'redeemed', redeemed_by = ?, redeemed_at = NOW(), redeemed_ip = ?
             WHERE id = ?"
        );
        $updateCode->execute([$userId, $clientIp, (int) $row['code_id']]);

        $creditUser = $pdo->prepare(
            'UPDATE users SET points_balance = points_balance + ? WHERE id = ?'
        );
        $creditUser->execute([$points, $userId]);

        $ledger = $pdo->prepare(
            "INSERT INTO point_transactions (user_id, type, points, reference_code, description)
             VALUES (?, 'earn', ?, ?, ?)"
        );
        $ledger->execute([
            $userId,
            $points,
            $code,
            'Box claimed: ' . $row['product_name'],
        ]);

        $pdo->commit();

        // 5. Log success & evaluate velocity anomaly
        log_audit($pdo, $userId, $clientIp, $code, 'claim_code', 'success', "Credited {$points} pts");
        check_velocity_anomaly($pdo, $userId, $clientIp);

        return [
            'ok'      => true,
            'message' => "Success! You earned {$points} points for {$row['product_name']}.",
            'points'  => $points,
            'product' => $row['product_name'],
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        log_audit($pdo, $userId, $clientIp, $code, 'claim_code', 'failed', 'Internal transaction error');
        return ['ok' => false, 'message' => 'Could not process your code right now. Please try again.'];
    }
}