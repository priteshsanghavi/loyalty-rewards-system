<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

$user = require_role('customer');
$pdo = get_db();
$userId = (int) $user['id'];

$redemptionsStmt = $pdo->prepare(
    'SELECT rd.id, rd.points_spent, rd.status, rd.voucher_code, rd.admin_note, rd.created_at,
            rw.title AS reward_title
     FROM redemptions rd
     INNER JOIN rewards rw ON rw.id = rd.reward_id
     WHERE rd.user_id = ?
     ORDER BY rd.created_at DESC, rd.id DESC'
);
$redemptionsStmt->execute([$userId]);
$redemptions = $redemptionsStmt->fetchAll();

$ledgerStmt = $pdo->prepare(
    'SELECT id, type, points, reference_code, description, created_at
     FROM point_transactions
     WHERE user_id = ?
     ORDER BY created_at DESC, id DESC'
);
$ledgerStmt->execute([$userId]);
$transactions = $ledgerStmt->fetchAll();

$pageTitle = 'Points & Redemption History';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mb-6">
    <h1 class="text-2xl font-bold text-slate-900">Your Activity &amp; Redemptions</h1>
    <p class="text-sm text-slate-600">Track reward fulfillment status and review every point earned or spent.</p>
</div>

<!-- Reward Redemptions Section -->
<section id="redemptions" class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden mb-8">
    <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
        <h2 class="text-lg font-semibold text-slate-900">Reward Redemptions</h2>
        <span class="text-xs text-slate-500"><?= count($redemptions) ?> request(s)</span>
    </div>

    <?php if (empty($redemptions)): ?>
        <div class="p-8 text-center text-sm text-slate-500">
            You haven't redeemed any rewards yet.
            <a href="<?= e(app_url('customer/rewards.php')) ?>" class="text-indigo-600 font-semibold hover:underline">Browse rewards</a>.
        </div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-left text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-6 py-3">Request ID</th>
                        <th class="px-4 py-3">Reward</th>
                        <th class="px-4 py-3">Points</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Voucher / Admin Note</th>
                        <th class="px-6 py-3">Date</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($redemptions as $rd): ?>
                        <?php
                        $badge = match ($rd['status']) {
                            'fulfilled' => 'bg-emerald-100 text-emerald-800',
                            'approved'  => 'bg-sky-100 text-sky-800',
                            'rejected'  => 'bg-rose-100 text-rose-800',
                            default     => 'bg-amber-100 text-amber-800',
                        };
                        ?>
                        <tr>
                            <td class="px-6 py-4 font-mono text-xs text-slate-600">
                                RDM-<?= str_pad((string) $rd['id'], 5, '0', STR_PAD_LEFT) ?>
                            </td>
                            <td class="px-4 py-4 font-semibold text-slate-900"><?= e($rd['reward_title']) ?></td>
                            <td class="px-4 py-4 font-medium text-slate-700"><?= number_format((int) $rd['points_spent']) ?> pts</td>
                            <td class="px-4 py-4">
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold <?= $badge ?>">
                                    <?= e(ucfirst($rd['status'])) ?>
                                </span>
                            </td>
                            <td class="px-4 py-4 text-xs text-slate-600">
                                <?php if ($rd['voucher_code']): ?>
                                    <div class="font-mono font-semibold text-indigo-700"><?= e($rd['voucher_code']) ?></div>
                                <?php endif; ?>
                                <?php if ($rd['admin_note']): ?>
                                    <div class="mt-0.5"><?= e($rd['admin_note']) ?></div>
                                <?php elseif (!$rd['voucher_code']): ?>
                                    <span>Awaiting factory review</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 text-xs text-slate-500">
                                <?= e(substr((string) $rd['created_at'], 0, 16)) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<!-- Complete Points Ledger -->
<section class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
        <h2 class="text-lg font-semibold text-slate-900">Complete Points Ledger</h2>
        <span class="text-xs text-slate-500"><?= count($transactions) ?> transaction(s)</span>
    </div>

    <?php if (empty($transactions)): ?>
        <div class="p-8 text-center text-sm text-slate-500">
            No points transactions recorded yet.
        </div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-left text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-6 py-3">Date</th>
                        <th class="px-4 py-3">Type</th>
                        <th class="px-4 py-3">Description</th>
                        <th class="px-4 py-3">Reference</th>
                        <th class="px-6 py-3 text-right">Points</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($transactions as $tx): ?>
                        <?php
                        $pts = (int) $tx['points'];
                        $typeBadge = match ($tx['type']) {
                            'earn'   => 'bg-emerald-50 text-emerald-700',
                            'refund' => 'bg-sky-50 text-sky-700',
                            default  => 'bg-rose-50 text-rose-700',
                        };
                        ?>
                        <tr>
                            <td class="px-6 py-3.5 text-xs text-slate-500">
                                <?= e(substr((string) $tx['created_at'], 0, 16)) ?>
                            </td>
                            <td class="px-4 py-3.5">
                                <span class="px-2 py-0.5 rounded-full text-xs font-semibold <?= $typeBadge ?>">
                                    <?= e(ucfirst($tx['type'])) ?>
                                </span>
                            </td>
                            <td class="px-4 py-3.5 font-medium text-slate-800"><?= e($tx['description']) ?></td>
                            <td class="px-4 py-3.5 font-mono text-xs text-slate-600">
                                <?= $tx['reference_code'] ? e($tx['reference_code']) : '—' ?>
                            </td>
                            <td class="px-6 py-3.5 text-right font-bold <?= $pts >= 0 ? 'text-emerald-600' : 'text-rose-600' ?>">
                                <?= ($pts >= 0 ? '+' : '') . number_format($pts) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>