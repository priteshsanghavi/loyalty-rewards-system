<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/security.php';

$admin = require_role('admin');
$pdo = get_db();

// Handle unflagging or manually flagging a customer account
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        flash_set('error', 'Invalid security token. Please try again.');
        header('Location: ' . app_url('admin/fraud_logs.php'));
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    $targetUserId = (int) ($_POST['user_id'] ?? 0);

    if ($action === 'unflag_user' && $targetUserId > 0) {
        $stmt = $pdo->prepare(
            "UPDATE users SET is_flagged = 0, flag_reason = NULL WHERE id = ? AND role = 'customer'"
        );
        $stmt->execute([$targetUserId]);

        if ($stmt->rowCount() === 1) {
            log_audit(
                $pdo,
                (int) $admin['id'],
                get_client_ip(),
                null,
                'unflag_user',
                'success',
                "Admin cleared flag on customer #{$targetUserId}"
            );
            flash_set('success', "Customer #{$targetUserId} has been cleared and can claim codes again.");
        }
    } elseif ($action === 'flag_user' && $targetUserId > 0) {
        $reason = trim((string) ($_POST['reason'] ?? 'Manually flagged by factory admin'));
        $stmt = $pdo->prepare(
            "UPDATE users SET is_flagged = 1, flag_reason = ? WHERE id = ? AND role = 'customer'"
        );
        $stmt->execute([substr($reason, 0, 255), $targetUserId]);

        if ($stmt->rowCount() === 1) {
            log_audit(
                $pdo,
                (int) $admin['id'],
                get_client_ip(),
                null,
                'flag_user',
                'flagged',
                "Admin flagged customer #{$targetUserId}: {$reason}"
            );
            flash_set('success', "Customer #{$targetUserId} has been flagged and paused.");
        }
    }

    header('Location: ' . app_url('admin/fraud_logs.php'));
    exit;
}

// 1. Flagged Accounts
$flaggedAccounts = $pdo->query(
    "SELECT id, name, email, points_balance, flag_reason, created_at
     FROM users
     WHERE is_flagged = 1 AND role = 'customer'
     ORDER BY id DESC"
)->fetchAll();

// 2. Top Suspicious IPs in last 24 hours
$suspiciousIps = $pdo->query(
    "SELECT ip_address,
            COUNT(*) AS fail_count,
            MAX(created_at) AS last_seen
     FROM audit_logs
     WHERE status IN ('failed', 'blocked', 'flagged')
       AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
     GROUP BY ip_address
     HAVING fail_count >= 3
     ORDER BY fail_count DESC
     LIMIT 10"
)->fetchAll();

// 3. Filterable Audit Logs
$allowedStatus = ['all', 'failed', 'blocked', 'flagged', 'success'];
$statusFilter = (string) ($_GET['status'] ?? 'all');
if (!in_array($statusFilter, $allowedStatus, true)) {
    $statusFilter = 'all';
}

$allowedActions = ['all', 'claim_code', 'redeem_reward', 'login', 'flag_user', 'unflag_user', 'create_batch', 'revoke_batch'];
$actionFilter = (string) ($_GET['action'] ?? 'all');
if (!in_array($actionFilter, $allowedActions, true)) {
    $actionFilter = 'all';
}

$where = [];
$params = [];
if ($statusFilter !== 'all') {
    $where[] = 'al.status = ?';
    $params[] = $statusFilter;
}
if ($actionFilter !== 'all') {
    $where[] = 'al.action = ?';
    $params[] = $actionFilter;
}

$logSql = 'SELECT al.*, u.name AS user_name, u.email AS user_email, u.role AS user_role, u.is_flagged AS user_flagged
           FROM audit_logs al
           LEFT JOIN users u ON u.id = al.user_id';
if (!empty($where)) {
    $logSql .= ' WHERE ' . implode(' AND ', $where);
}
$logSql .= ' ORDER BY al.created_at DESC, al.id DESC LIMIT 100';

$logStmt = $pdo->prepare($logSql);
$logStmt->execute($params);
$logs = $logStmt->fetchAll();

$pageTitle = 'Fraud & Audit Logs';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mb-6">
    <h1 class="text-2xl font-bold text-slate-900">Anti-Fraud &amp; Security Audit Log</h1>
    <p class="text-sm text-slate-600">Review velocity-flagged accounts, brute-force IP spikes, and every code verification attempt.</p>
</div>

<!-- Top Row: Flagged Accounts + Suspicious IPs -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
    <!-- Flagged Accounts -->
    <section class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
            <h2 class="text-base font-semibold text-slate-900">Flagged Customer Accounts</h2>
            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold <?= count($flaggedAccounts) > 0 ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800' ?>">
                <?= count($flaggedAccounts) ?> flagged
            </span>
        </div>

        <?php if (empty($flaggedAccounts)): ?>
            <div class="p-6 text-sm text-slate-500 text-center">
                No customer accounts are currently flagged.
            </div>
        <?php else: ?>
            <div class="divide-y divide-slate-100">
                <?php foreach ($flaggedAccounts as $acc): ?>
                    <div class="px-6 py-4 flex items-start justify-between gap-4">
                        <div>
                            <div class="font-semibold text-slate-900 text-sm">
                                <?= e($acc['name']) ?>
                                <span class="text-xs font-normal text-slate-500">(<?= e($acc['email']) ?>)</span>
                            </div>
                            <div class="text-xs text-rose-700 mt-1">
                                Reason: <?= e($acc['flag_reason'] ?: 'Suspicious activity detected') ?>
                            </div>
                            <div class="text-xs text-slate-500 mt-0.5">
                                Wallet balance: <?= number_format((int) $acc['points_balance']) ?> pts
                            </div>
                        </div>
                        <form method="POST" action="" onsubmit="return confirm('Clear the security flag on this customer account?');">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="unflag_user">
                            <input type="hidden" name="user_id" value="<?= (int) $acc['id'] ?>">
                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white text-xs font-semibold hover:bg-emerald-700">
                                Clear Flag
                            </button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Suspicious IPs -->
    <section class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
            <h2 class="text-base font-semibold text-slate-900">High-Failure IP Addresses (24h)</h2>
            <span class="text-xs text-slate-500">3+ failed/blocked events</span>
        </div>

        <?php if (empty($suspiciousIps)): ?>
            <div class="p-6 text-sm text-slate-500 text-center">
                No IPs have triggered repeated failures in the last 24 hours.
            </div>
        <?php else: ?>
            <div class="divide-y divide-slate-100">
                <?php foreach ($suspiciousIps as $ipRow): ?>
                    <div class="px-6 py-3.5 flex items-center justify-between text-sm">
                        <div>
                            <div class="font-mono font-semibold text-slate-900"><?= e($ipRow['ip_address']) ?></div>
                            <div class="text-xs text-slate-500">Last attempt: <?= e(substr((string) $ipRow['last_seen'], 0, 16)) ?></div>
                        </div>
                        <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800">
                            <?= (int) $ipRow['fail_count'] ?> alerts
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<!-- Audit Log Filter & Table -->
<section class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <h2 class="text-lg font-semibold text-slate-900">Security Audit Stream (Latest 100)</h2>

        <form method="GET" action="" class="flex flex-wrap items-center gap-2 text-xs">
            <select name="status" class="rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
                <?php foreach ($allowedStatus as $st): ?>
                    <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>>
                        Status: <?= e(ucfirst($st)) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="action" class="rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white">
                <?php foreach ($allowedActions as $ac): ?>
                    <option value="<?= e($ac) ?>" <?= $actionFilter === $ac ? 'selected' : '' ?>>
                        Action: <?= e($ac) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white font-semibold hover:bg-slate-800">
                Filter
            </button>
        </form>
    </div>

    <?php if (empty($logs)): ?>
        <div class="p-8 text-center text-sm text-slate-500">No audit records match the selected filters.</div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="min-w-full text-xs">
                <thead class="bg-slate-50 border-b border-slate-200 text-left uppercase text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Timestamp</th>
                        <th class="px-4 py-3">User / IP</th>
                        <th class="px-4 py-3">Action</th>
                        <th class="px-4 py-3">Code / Ref</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Details</th>
                        <th class="px-5 py-3 text-right">Control</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($logs as $log): ?>
                        <?php
                        $badge = match ($log['status']) {
                            'success' => 'bg-emerald-100 text-emerald-800',
                            'flagged' => 'bg-rose-100 text-rose-800',
                            'blocked' => 'bg-amber-100 text-amber-800',
                            default   => 'bg-slate-200 text-slate-700',
                        };
                        ?>
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3 text-slate-500 whitespace-nowrap">
                                <?= e(substr((string) $log['created_at'], 0, 19)) ?>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-900"><?= $log['user_email'] ? e($log['user_email']) : 'Guest' ?></div>
                                <div class="font-mono text-slate-500"><?= e($log['ip_address']) ?></div>
                            </td>
                            <td class="px-4 py-3 font-mono text-slate-700"><?= e($log['action']) ?></td>
                            <td class="px-4 py-3 font-mono text-slate-700">
                                <?= $log['attempted_code'] ? e($log['attempted_code']) : '—' ?>
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded-full font-semibold <?= $badge ?>">
                                    <?= e(ucfirst($log['status'])) ?>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-slate-700 max-w-xs"><?= e($log['details'] ?? '') ?></td>
                            <td class="px-5 py-3 text-right whitespace-nowrap">
                                <?php if ($log['user_id'] && $log['user_role'] === 'customer' && (int) $log['user_flagged'] === 0): ?>
                                    <form method="POST" action="" class="inline" onsubmit="return confirm('Flag this customer account and pause their redemptions?');">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="flag_user">
                                        <input type="hidden" name="user_id" value="<?= (int) $log['user_id'] ?>">
                                        <input type="hidden" name="reason" value="Flagged from audit log review">
                                        <button type="submit" class="px-2 py-1 rounded border border-rose-300 text-rose-700 hover:bg-rose-50 font-semibold">
                                            Flag User
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-slate-400">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>