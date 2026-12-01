<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

$admin = require_role('admin');
$pdo = get_db();

// 1. Code & Redemption Rate KPIs
$codeStats = $pdo->query(
    "SELECT
        COUNT(*) AS total_codes,
        COALESCE(SUM(CASE WHEN status = 'redeemed' THEN 1 ELSE 0 END), 0) AS redeemed_codes,
        COALESCE(SUM(CASE WHEN status = 'unused' THEN 1 ELSE 0 END), 0) AS unused_codes,
        COALESCE(SUM(CASE WHEN status = 'revoked' THEN 1 ELSE 0 END), 0) AS revoked_codes
     FROM product_codes"
)->fetch();

$totalCodes = (int) $codeStats['total_codes'];
$redeemedCodes = (int) $codeStats['redeemed_codes'];
$redemptionRate = $totalCodes > 0 ? round(($redeemedCodes / $totalCodes) * 100, 1) : 0.0;

// 2. Points Economy KPIs
$pointsStats = $pdo->query(
    "SELECT
        COALESCE(SUM(CASE WHEN type = 'earn' THEN points ELSE 0 END), 0) AS total_issued,
        COALESCE(SUM(CASE WHEN type = 'spend' THEN ABS(points) ELSE 0 END), 0) AS total_spent,
        COALESCE(SUM(CASE WHEN type = 'refund' THEN points ELSE 0 END), 0) AS total_refunded
     FROM point_transactions"
)->fetch();

$pointsIssued = (int) $pointsStats['total_issued'];
$netPointsRedeemed = max(0, (int) $pointsStats['total_spent'] - (int) $pointsStats['total_refunded']);

$outstandingPoints = (int) $pdo->query(
    "SELECT COALESCE(SUM(points_balance), 0) FROM users WHERE role = 'customer'"
)->fetchColumn();

// 3. Operational & Security Counts
$activeCustomers = (int) $pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'customer'"
)->fetchColumn();

$pendingRedemptions = (int) $pdo->query(
    "SELECT COUNT(*) FROM redemptions WHERE status IN ('pending', 'approved')"
)->fetchColumn();

$flaggedUsers = (int) $pdo->query(
    "SELECT COUNT(*) FROM users WHERE is_flagged = 1"
)->fetchColumn();

$fraudAlerts24h = (int) $pdo->query(
    "SELECT COUNT(*) FROM audit_logs
     WHERE status IN ('failed', 'blocked', 'flagged')
       AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)"
)->fetchColumn();

// 4. Recent Batches Performance
$recentBatches = $pdo->query(
    "SELECT b.id, b.batch_code, b.product_name, b.quantity, b.points_value, b.status,
            COALESCE(SUM(CASE WHEN pc.status = 'redeemed' THEN 1 ELSE 0 END), 0) AS redeemed_count
     FROM batches b
     LEFT JOIN product_codes pc ON pc.batch_id = b.id
     GROUP BY b.id
     ORDER BY b.created_at DESC
     LIMIT 5"
)->fetchAll();

// 5. Latest Fraud / Security Events
$recentAlerts = $pdo->query(
    "SELECT al.action, al.status, al.attempted_code, al.ip_address, al.details, al.created_at,
            u.email AS user_email
     FROM audit_logs al
     LEFT JOIN users u ON u.id = al.user_id
     WHERE al.status IN ('failed', 'blocked', 'flagged')
     ORDER BY al.created_at DESC, al.id DESC
     LIMIT 6"
)->fetchAll();

$pageTitle = 'Admin Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">Factory Loyalty Command Center</h1>
        <p class="text-sm text-slate-600">Monitor box redemptions, point liability, pending prize claims, and fraud alerts.</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="<?= e(app_url('admin/batches.php')) ?>" class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700 transition">
            + Generate Batch
        </a>
        <a href="<?= e(app_url('admin/redemptions.php')) ?>" class="px-4 py-2 rounded-lg border border-slate-300 bg-white text-slate-700 text-sm font-semibold hover:bg-slate-50 transition">
            Fulfill Rewards (<?= $pendingRedemptions ?>)
        </a>
    </div>
</div>

<!-- Primary KPI Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
    <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-sm">
        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Box Redemption Rate</p>
        <p class="mt-2 text-3xl font-extrabold text-indigo-600"><?= $redemptionRate ?>%</p>
        <p class="mt-1 text-xs text-slate-500">
            <?= number_format($redeemedCodes) ?> claimed of <?= number_format($totalCodes) ?> printed
        </p>
    </div>

    <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-sm">
        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Points Economy</p>
        <p class="mt-2 text-3xl font-extrabold text-slate-900"><?= number_format($outstandingPoints) ?> <span class="text-sm font-semibold text-slate-500">unspent</span></p>
        <p class="mt-1 text-xs text-slate-500">
            <?= number_format($pointsIssued) ?> issued &middot; <?= number_format($netPointsRedeemed) ?> spent
        </p>
    </div>

    <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-sm">
        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Open Reward Claims</p>
        <p class="mt-2 text-3xl font-extrabold text-amber-600"><?= number_format($pendingRedemptions) ?></p>
        <p class="mt-1 text-xs text-slate-500">
            Across <?= number_format($activeCustomers) ?> registered customer(s)
        </p>
    </div>

    <div class="bg-white border <?= ($fraudAlerts24h > 0 || $flaggedUsers > 0) ? 'border-rose-300 bg-rose-50/30' : 'border-slate-200' ?> rounded-2xl p-5 shadow-sm">
        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Security Alerts (24h)</p>
        <p class="mt-2 text-3xl font-extrabold <?= ($fraudAlerts24h > 0 || $flaggedUsers > 0) ? 'text-rose-600' : 'text-emerald-600' ?>">
            <?= number_format($fraudAlerts24h) ?>
        </p>
        <p class="mt-1 text-xs text-slate-600">
            <?= number_format($flaggedUsers) ?> flagged account(s)
            &middot; <a href="<?= e(app_url('admin/fraud_logs.php')) ?>" class="text-indigo-600 font-semibold hover:underline">Inspect</a>
        </p>
    </div>
</div>

<!-- Lower 2-Column Monitoring Panels -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <!-- Recent Batches -->
    <section class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
            <h2 class="text-base font-semibold text-slate-900">Recent Box Batches</h2>
            <a href="<?= e(app_url('admin/batches.php')) ?>" class="text-xs font-semibold text-indigo-600 hover:underline">Manage All</a>
        </div>

        <?php if (empty($recentBatches)): ?>
            <div class="p-8 text-center text-sm text-slate-500">
                No batches generated yet.
            </div>
        <?php else: ?>
            <div class="divide-y divide-slate-100">
                <?php foreach ($recentBatches as $b): ?>
                    <?php
                    $qty = (int) $b['quantity'];
                    $red = (int) $b['redeemed_count'];
                    $pct = $qty > 0 ? (int) round(($red / $qty) * 100) : 0;
                    $badge = match ($b['status']) {
                        'active'  => 'bg-emerald-100 text-emerald-800',
                        'draft'   => 'bg-amber-100 text-amber-800',
                        default   => 'bg-rose-100 text-rose-800',
                    };
                    ?>
                    <div class="px-6 py-4">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <div class="text-sm font-semibold text-slate-900"><?= e($b['product_name']) ?></div>
                                <div class="text-xs font-mono text-slate-500"><?= e($b['batch_code']) ?> &middot; <?= number_format((int) $b['points_value']) ?> pts/box</div>
                            </div>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold <?= $badge ?>">
                                <?= e(ucfirst($b['status'])) ?>
                            </span>
                        </div>
                        <div class="mt-3">
                            <div class="flex justify-between text-xs text-slate-500 mb-1">
                                <span><?= $red ?> / <?= $qty ?> claimed</span>
                                <span><?= $pct ?>%</span>
                            </div>
                            <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                                <div class="h-full bg-indigo-600 rounded-full" style="width: <?= $pct ?>%"></div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Recent Security / Fraud Events -->
    <section class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
            <h2 class="text-base font-semibold text-slate-900">Recent Fraud &amp; Failed Attempts</h2>
            <a href="<?= e(app_url('admin/fraud_logs.php')) ?>" class="text-xs font-semibold text-indigo-600 hover:underline">Full Audit Log</a>
        </div>

        <?php if (empty($recentAlerts)): ?>
            <div class="p-8 text-center text-sm text-emerald-700">
                No suspicious activity or failed attempts recorded yet.
            </div>
        <?php else: ?>
            <div class="divide-y divide-slate-100">
                <?php foreach ($recentAlerts as $al): ?>
                    <?php
                    $stBadge = match ($al['status']) {
                        'flagged' => 'bg-rose-100 text-rose-800',
                        'blocked' => 'bg-amber-100 text-amber-800',
                        default   => 'bg-slate-100 text-slate-700',
                    };
                    ?>
                    <div class="px-6 py-3.5 text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-medium text-slate-900"><?= e($al['details'] ?: $al['action']) ?></span>
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold <?= $stBadge ?>">
                                <?= e(ucfirst($al['status'])) ?>
                            </span>
                        </div>
                        <div class="mt-1 text-xs text-slate-500 flex flex-wrap gap-x-3 gap-y-0.5">
                            <span><?= e(substr((string) $al['created_at'], 0, 16)) ?></span>
                            <span>IP: <?= e($al['ip_address']) ?></span>
                            <?php if ($al['user_email']): ?>
                                <span>User: <?= e($al['user_email']) ?></span>
                            <?php endif; ?>
                            <?php if ($al['attempted_code']): ?>
                                <span class="font-mono text-slate-700">Code: <?= e($al['attempted_code']) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>