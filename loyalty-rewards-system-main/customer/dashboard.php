<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

$user = require_role('customer');
$pdo = get_db();
$userId = (int) $user['id'];

// Summary metrics
$boxesStmt = $pdo->prepare('SELECT COUNT(*) FROM product_codes WHERE redeemed_by = ?');
$boxesStmt->execute([$userId]);
$boxesClaimed = (int) $boxesStmt->fetchColumn();

$redemptionsStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM redemptions WHERE user_id = ? AND status != 'rejected'"
);
$redemptionsStmt->execute([$userId]);
$rewardsClaimed = (int) $redemptionsStmt->fetchColumn();

// Recent ledger activity
$txStmt = $pdo->prepare(
    'SELECT type, points, reference_code, description, created_at
     FROM point_transactions
     WHERE user_id = ?
     ORDER BY created_at DESC, id DESC
     LIMIT 5'
);
$txStmt->execute([$userId]);
$recentTx = $txStmt->fetchAll();

// Top active rewards preview
$rewardsStmt = $pdo->query(
    'SELECT id, title, points_cost, stock_qty
     FROM rewards
     WHERE is_active = 1
     ORDER BY points_cost ASC
     LIMIT 3'
);
$featuredRewards = $rewardsStmt->fetchAll();

$pageTitle = 'Customer Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<?php if ((int) $user['is_flagged'] === 1): ?>
    <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm">
        <strong>Account Under Review:</strong>
        Code claims and reward redemptions are temporarily paused due to unusual activity. Please contact factory support to verify your account.
    </div>
<?php endif; ?>

<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">Welcome, <?= e($user['name']) ?></h1>
        <p class="text-sm text-slate-600">Claim codes from your product boxes and track your rewards balance.</p>
    </div>
    <a href="<?= e(app_url('customer/rewards.php')) ?>" class="inline-flex items-center justify-center px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700 transition">
        Browse Rewards Catalog
    </a>
</div>

<!-- KPI Summary Cards -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-5 mb-8">
    <div class="bg-white border border-slate-200 rounded-2xl p-6 shadow-sm">
        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Available Points</p>
        <p class="mt-2 text-3xl font-extrabold text-indigo-600">
            <?= number_format((int) $user['points_balance']) ?> <span class="text-base font-semibold text-slate-500">pts</span>
        </p>
    </div>

    <div class="bg-white border border-slate-200 rounded-2xl p-6 shadow-sm">
        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Verified Boxes Claimed</p>
        <p class="mt-2 text-3xl font-extrabold text-slate-900"><?= number_format($boxesClaimed) ?></p>
    </div>

    <div class="bg-white border border-slate-200 rounded-2xl p-6 shadow-sm">
        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Rewards Redeemed</p>
        <p class="mt-2 text-3xl font-extrabold text-emerald-600"><?= number_format($rewardsClaimed) ?></p>
    </div>
</div>

<!-- Quick Claim Box Code Card -->
<section class="bg-white border border-indigo-200 rounded-2xl p-6 shadow-sm mb-8">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h2 class="text-lg font-semibold text-slate-900">Have a Product Box Code?</h2>
            <p class="text-sm text-slate-600">Enter the single-use code printed inside your sealed box lid.</p>
        </div>

        <form method="POST" action="<?= e(app_url('customer/claim.php')) ?>" class="flex flex-col sm:flex-row gap-2 w-full md:w-auto">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input
                type="text"
                name="code"
                required
                placeholder="BOX-XXXX-XXXX-XXXX"
                autocomplete="off"
                class="sm:w-64 rounded-lg border border-slate-300 px-3.5 py-2 text-sm font-mono uppercase focus:outline-none focus:ring-2 focus:ring-indigo-500"
            >
            <button
                type="submit"
                <?= (int) $user['is_flagged'] === 1 ? 'disabled' : '' ?>
                class="px-5 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed transition"
            >
                Claim Points
            </button>
        </form>
    </div>
</section>

<!-- Two-column lower section -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Recent Transactions -->
    <section class="lg:col-span-2 bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
            <h2 class="text-base font-semibold text-slate-900">Recent Points Activity</h2>
            <a href="<?= e(app_url('customer/history.php')) ?>" class="text-xs font-semibold text-indigo-600 hover:underline">
                View Full History
            </a>
        </div>

        <?php if (empty($recentTx)): ?>
            <div class="p-8 text-center text-sm text-slate-500">
                No activity yet. Claim your first box code above to earn points.
            </div>
        <?php else: ?>
            <div class="divide-y divide-slate-100">
                <?php foreach ($recentTx as $tx): ?>
                    <?php
                    $pts = (int) $tx['points'];
                    $ptsClass = $pts >= 0 ? 'text-emerald-600' : 'text-rose-600';
                    $ptsLabel = ($pts >= 0 ? '+' : '') . number_format($pts) . ' pts';
                    ?>
                    <div class="px-6 py-3.5 flex items-center justify-between gap-4 text-sm">
                        <div>
                            <div class="font-medium text-slate-900"><?= e($tx['description']) ?></div>
                            <div class="text-xs text-slate-500">
                                <?= e(substr((string) $tx['created_at'], 0, 16)) ?>
                                <?php if ($tx['reference_code']): ?>
                                    &middot; <span class="font-mono"><?= e($tx['reference_code']) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="font-bold whitespace-nowrap <?= $ptsClass ?>">
                            <?= e($ptsLabel) ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Featured Rewards -->
    <section class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
            <h2 class="text-base font-semibold text-slate-900">Rewards Snapshot</h2>
            <a href="<?= e(app_url('customer/rewards.php')) ?>" class="text-xs font-semibold text-indigo-600 hover:underline">
                All Rewards
            </a>
        </div>

        <div class="p-5 space-y-4">
            <?php foreach ($featuredRewards as $rw): ?>
                <?php
                $cost = (int) $rw['points_cost'];
                $canAfford = (int) $user['points_balance'] >= $cost && (int) $rw['stock_qty'] > 0;
                ?>
                <div class="p-3.5 rounded-xl border border-slate-200 flex items-center justify-between gap-3">
                    <div>
                        <div class="text-sm font-semibold text-slate-900"><?= e($rw['title']) ?></div>
                        <div class="text-xs text-slate-500 mt-0.5">
                            <?= number_format($cost) ?> pts &middot; <?= (int) $rw['stock_qty'] ?> in stock
                        </div>
                    </div>
                    <span class="px-2.5 py-1 rounded-full text-xs font-semibold <?= $canAfford ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' ?>">
                        <?= $canAfford ? 'Ready' : 'Locked' ?>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>