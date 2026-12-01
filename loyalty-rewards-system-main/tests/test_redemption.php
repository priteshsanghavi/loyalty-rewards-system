<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this test suite from the command line.');
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/security.php';

$pdo = get_db();

$passed = 0;
$failed = 0;

function assert_true(bool $condition, string$label): void
{
    global $passed,$failed;
    if ($condition) {$passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

$createdUserIds = [];
$createdBatchIds = [];$testIps = ['198.51.100.11', '198.51.100.12', '198.51.100.13'];

try {
    echo "=== Running BoxRewards Automated Anti-Fraud Test Suite ===\n\n";

    // Helper: create isolated test user
    $createUser = static function (string $prefix, string$role = 'customer') use ($pdo, &$createdUserIds): int {
        $email =$prefix . '_' . bin2hex(random_bytes(4)) . '@test.local';
        $stmt =$pdo->prepare(
            'INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$prefix, $email, password_hash('TestPass@123', PASSWORD_DEFAULT),$role]);
        $id = (int)$pdo->lastInsertId();
        $createdUserIds[] =$id;
        return $id;
    };

    // Helper: create isolated batch + codes
    $createBatch = static function (
        int $adminId,
        string $status,
        int $points,
        int $qty,
        ?string $expiresAt = null
    ) use ($pdo, &$createdBatchIds): array {$batchCode = 'TST-' . strtoupper(bin2hex(random_bytes(4)));
        $stmt = $pdo->prepare( 'INSERT INTO batches (batch_code, product_name, quantity, points_value, status, expires_at, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)' );$stmt->execute([$batchCode, 'Automated Test Box',$qty, $points,$status, $expiresAt,$adminId]);
        $batchId = (int)$pdo->lastInsertId();
        $createdBatchIds[] =$batchId;

        $codeStatus =$status === 'revoked' ? 'revoked' : 'unused';
        $insCode =$pdo->prepare(
            'INSERT INTO product_codes (batch_id, code, status) VALUES (?, ?, ?)'
        );

        $codes = [];
        for ($i = 0; $i <$qty; $i++) {$code = generate_product_code('TST');
            $insCode->execute([$batchId, $code,$codeStatus]);
            $codes[] =$code;
        }
        return ['batch_id' => $batchId, 'codes' =>$codes];
    };

    $adminId =$createUser('test_admin', 'admin');
    $userCore =$createUser('test_core', 'customer');
    $userRate =$createUser('test_rate', 'customer');
    $userVelocity =$createUser('test_velocity', 'customer');

    // Test 1: Random Code Format & Unambiguous Character Set
    $sampleCode = generate_product_code('BOX');
    assert_true(
        preg_match('/^BOX-[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{4}-[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{4}-[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{4}$/',$sampleCode) === 1,
        "Test 1: Generated code ({$sampleCode}) matches unambiguous 32-char format (no 0/O/1/I)"
    );

    // Test 2: Valid Active Batch Code Credits Points & Marks Code Redeemed
    $activeBatch =$createBatch($adminId, 'active', 150, 2);$resValid = redeem_product_code($pdo,$userCore, $activeBatch['codes'][0],$testIps[0]);
    $balStmt =$pdo->prepare('SELECT points_balance FROM users WHERE id = ?');
    $balStmt->execute([$userCore]);
    $balanceAfterValid = (int)$balStmt->fetchColumn();

    assert_true(
        $resValid['ok'] === true &&$balanceAfterValid === 150,
        'Test 2: Valid active box code succeeds and credits exact points (150 pts)'
    );

    // Test 3: Duplicate Code Reuse Blocked (Single-Use Lock)
    $resDup = redeem_product_code($pdo,$userCore, $activeBatch['codes'][0],$testIps[0]);
    $balStmt->execute([$userCore]);
    $balanceAfterDup = (int)$balStmt->fetchColumn();

    assert_true(
        $resDup['ok'] === false && str_contains($resDup['message'], 'already been redeemed') &&$balanceAfterDup === 150,
        'Test 3: Reusing the same code is rejected and does not double-credit points'
    );

    // Test 4: Draft (Unshipped) Batch Code Rejected
    $draftBatch =$createBatch($adminId, 'draft', 100, 1);$resDraft = redeem_product_code($pdo,$userCore, $draftBatch['codes'][0],$testIps[0]);
    assert_true(
        $resDraft['ok'] === false && str_contains($resDraft['message'], 'not active yet'),
        'Test 4: Code from a DRAFT (unshipped) batch is rejected'
    );

    // Test 5: Revoked Batch Code Rejected
    $revokedBatch =$createBatch($adminId, 'revoked', 100, 1);$resRevoked = redeem_product_code($pdo,$userCore, $revokedBatch['codes'][0],$testIps[0]);
    assert_true(
        $resRevoked['ok'] === false && str_contains($resRevoked['message'], 'revoked'),
        'Test 5: Code from a REVOKED batch is rejected'
    );

    // Test 6: Expired Batch Code Rejected
    $expiredBatch =$createBatch($adminId, 'active', 100, 1, '2020-01-01 00:00:00');$resExpired = redeem_product_code($pdo,$userCore, $expiredBatch['codes'][0],$testIps[0]);
    assert_true(
        $resExpired['ok'] === false && str_contains($resExpired['message'], 'expired'),
        'Test 6: Code from an EXPIRED batch is rejected'
    );

    // Test 7: Brute-Force Rate Limiting (5 Failed Attempts Block the 6th)
    for ($i = 1; $i <= 5; $i++) {
        redeem_product_code($pdo, $userRate, "TST-FAKE-000{$i}-AAAA", $testIps[1]); }$resBlocked = redeem_product_code($pdo,$userRate, $activeBatch['codes'][1],$testIps[1]);
    assert_true(
        $resBlocked['ok'] === false && str_contains($resBlocked['message'], 'Too many invalid attempts'),
        'Test 7: 5 invalid attempts trigger 15-minute brute-force rate limit (audit logs persist after rollback)'
    );

    // Test 8: Velocity Anomaly Detection (10 Claims in 10 Minutes Auto-Flags Account)
    $velBatch = $createBatch($adminId, 'active', 50, 11);
    for ($i = 0; $i < 10; $i++) {
        $r = redeem_product_code($pdo, $userVelocity,$velBatch['codes'][$i],$testIps[2]);
        if (!$r['ok']) {
            throw new RuntimeException("Unexpected failure on velocity setup claim #{$i}: {$r['message']}");
        }
    }
    $flagStmt = $pdo->prepare('SELECT is_flagged FROM users WHERE id = ?');$flagStmt->execute([$userVelocity]);$isFlagged = (int) $flagStmt->fetchColumn();$res11th = redeem_product_code($pdo,$userVelocity, $velBatch['codes'][10],$testIps[2]);

    assert_true(
        $isFlagged === 1 && $res11th['ok'] === false && str_contains($res11th['message'], 'under review'),
        'Test 8: 10 rapid redemptions auto-flag the account and pause the 11th claim'
    );
} finally {
    // Clean up all temporary test records in FK-safe order
    if (!empty($testIps)) {$inIps = implode(',', array_fill(0, count($testIps), '?'));$pdo->prepare("DELETE FROM audit_logs WHERE ip_address IN ({$inIps})")->execute($testIps);
    }
    if (!empty($createdUserIds)) {$inUsers = implode(',', array_fill(0, count($createdUserIds), '?'));$pdo->prepare("DELETE FROM audit_logs WHERE user_id IN ({$inUsers})")->execute($createdUserIds);$pdo->prepare("DELETE FROM point_transactions WHERE user_id IN ({$inUsers})")->execute($createdUserIds);
    }
    if (!empty($createdBatchIds)) {$inBatches = implode(',', array_fill(0, count($createdBatchIds), '?'));$pdo->prepare("DELETE FROM batches WHERE id IN ({$inBatches})")->execute($createdBatchIds);
    }
    if (!empty($createdUserIds)) {$inUsers = implode(',', array_fill(0, count($createdUserIds), '?'));$pdo->prepare("DELETE FROM users WHERE id IN ({$inUsers})")->execute($createdUserIds);
    }
}

echo "\n=== Test Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);