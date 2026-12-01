<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/security.php';

$admin = require_role('admin');
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_redemption') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        flash_set('error', 'Invalid security token. Please try again.');
        header('Location: ' . app_url('admin/redemptions.php'));
        exit;
    }

    $redemptionId = (int) ($_POST['redemption_id'] ?? 0);
    $newStatus = (string) ($_POST['new_status'] ?? '');
    $voucherCode = trim((string) ($_POST['voucher_code'] ?? ''));
    $adminNote = trim((string) ($_POST['admin_note'] ?? ''));

    if (!in_array($newStatus, ['approved', 'fulfilled', 'rejected'], true)) {
        flash_set('error', 'Invalid status transition requested.');
        header('Location: ' . app_url('admin/redemptions.php'));
        exit;
    }

    try {
        $pdo->beginTransaction();

        // Lock redemption row first to prevent concurrent double-fulfillment or double-refund
        $stmt = $pdo->prepare(
            'SELECT r.id, r.user_id, r.reward_id, r.points_spent, r.status, rw.title AS reward_title
             FROM redemptions r
             INNER JOIN rewards rw ON rw.id = r.reward_id
             WHERE r.id = ?
             FOR UPDATE'
        );
        $stmt->execute([$redemptionId]);
        $rd = $stmt->fetch();

        if (!$rd) {
            $pdo->rollBack();
            flash_set('error', 'Redemption request not found.');
            header('Location: ' . app_url('admin/redemptions.php'));
            exit;
        }

        // Terminal states cannot be modified again
        if (in_array($rd['status'], ['fulfilled', 'rejected'], true)) {
            $pdo->rollBack();
            flash_set('error', 'This redemption is already finalized and cannot be changed.');
            header('Location: ' . app_url('admin/redemptions.php'));
            exit;
        }

        $refCode = 'RDM-' . str_pad((string) $rd['id'], 5, '0', STR_PAD_LEFT);

        if ($newStatus === 'approved') {
            if ($rd['status'] !== 'pending') {
                $pdo->rollBack();
                flash_set('error', 'Only pending requests can be marked approved.');
                header('Location: ' . app_url('admin/redemptions.php'));
                exit;
            }

            $upd = $pdo->prepare(
                "UPDATE redemptions SET status = 'approved', admin_note = ? WHERE id = ?"
            );
            $upd->execute([$adminNote !== '' ? $adminNote : 'Approved by factory team', $redemptionId]);
        } elseif ($newStatus === 'fulfilled') {
            if ($voucherCode === '') {
                $voucherCode = 'VCH-' . strtoupper(bin2hex(random_bytes(4)));
            }

            $upd = $pdo->prepare(
                "UPDATE redemptions
                 SET status = 'fulfilled', voucher_code = ?, admin_note = ?
                 WHERE id = ?"
            );
            $upd->execute([
                substr($voucherCode, 0, 64),
                $adminNote !== '' ? $adminNote : 'Fulfilled and issued to customer',
                $redemptionId,
            ]);
        } elseif ($newStatus === 'rejected') {
            // Lock users row before rewards row (matches customer/rewards.php deadlock-safe order)
            $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([(int) $rd['user_id']]);
            $pdo->prepare('SELECT id FROM rewards WHERE id = ? FOR UPDATE')->execute([(int) $rd['reward_id']]);

            // 1. Refund points back to customer wallet
            $refundUser = $pdo->prepare('UPDATE users SET points_balance = points_balance + ? WHERE id = ?');
            $refundUser->execute([(int) $rd['points_spent'], (int) $rd['user_id']]);

            // 2. Restore 1 unit back to reward inventory
            $restoreStock = $pdo->prepare('UPDATE rewards SET stock_qty = stock_qty + 1 WHERE id = ?');
            $restoreStock->execute([(int) $rd['reward_id']]);

            // 3. Record immutable refund transaction
            $insLedger = $pdo->prepare(
                "INSERT INTO point_transactions (user_id, type, points, reference_code, description)
                 VALUES (?, 'refund', ?, ?, ?)"
            );
            $insLedger->execute([
                (int) $rd['user_id'],
                (int) $rd['points_spent'],
                $refCode,
                'Refund for rejected reward: ' . $rd['reward_title'],
            ]);

            // 4. Mark redemption rejected
            $upd = $pdo->prepare(
                "UPDATE redemptions SET status = 'rejected', admin_note = ? WHERE id = ?"
            );
            $upd->execute([
                $adminNote !== '' ? $adminNote : 'Rejected by admin (points refunded)',
                $redemptionId,
            ]);
        }

        $pdo->commit();

        log_audit(
            $pdo,
            (int) $admin['id'],
            get_client_ip(),
            $refCode,
            'update_redemption',
            'success',
            "Changed {$refCode} to {$newStatus}"
        );

        flash_set('success', "{$refCode} updated to " . strtoupper($newStatus) . '.');
        header('Location: ' . app_url('admin/redemptions.php'));
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash_set('error', 'Failed to update redemption status. Please try again.');
        header('Location: ' . app_url('admin/redemptions.php'));
        exit;
    }
}

// Filter by status tab
$allowedFilters = ['all', 'pending', 'approved', 'fulfilled', 'rejected'];
$filter = (string) ($_GET['status'] ?? 'all');
if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'all';
}

$sql = "SELECT rd.*, u.name AS user_name, u.email AS user_email, u.is_flagged AS user_flagged,
               rw.title AS reward_title
        FROM redemptions rd
        INNER JOIN users u ON u.id = rd.user_id
        INNER JOIN rewards rw ON rw.id = rd.reward_id";
$params = [];

if ($filter !== 'all') {
    $sql .= ' WHERE rd.status = ?';
    $params[] = $filter;
}

$sql .= ' ORDER BY FIELD(rd.status, "pending", "approved", "fulfilled", "rejected"), rd.created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$redemptions = $stmt->fetchAll();

$pageTitle = 'Fulfill Reward Redemptions';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">Customer Reward Redemptions</h1>
        <p class="text-sm text-slate-600">Approve claims, issue voucher codes or shipment notes, or reject to auto-refund points.</p>
    </div>

    <!-- Filter Pills -->
    <div class="flex flex-wrap gap-1.5 text-xs font-semibold">
        <?php foreach ($allowedFilters as $tab): ?>
            <a
                href="<?= e(app_url('admin/redemptions.php' . ($tab === 'all' ? '' : '?status=' . $tab))) ?>"
                class="px-3 py-1.5 rounded-full transition <?= $filter === $tab
                    ? 'bg-indigo-600 text-white'
                    : 'bg-white border border-slate-300 text-slate-700 hover:bg-slate-100' ?>"
            >
                <?= e(ucfirst($tab)) ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<section class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
    <?php if (empty($redemptions)): ?>
        <div class="p-10 text-center text-sm text-slate-500">
            No redemption requests match this filter.
        </div>
    <?php else: ?>
        <div class="divide-y divide-slate-200">
            <?php foreach ($redemptions as $rd): ?>
                <?php
                $refCode = 'RDM-' . str_pad((string) $rd['id'], 5, '0', STR_PAD_LEFT);
                $badge = match ($rd['status']) {
                    'fulfilled' => 'bg-emerald-100 text-emerald-800',
                    'approved'  => 'bg-sky-100 text-sky-800',
                    'rejected'  => 'bg-rose-100 text-rose-800',
                    default     => 'bg-amber-100 text-amber-800',
                };
                $isOpen = in_array($rd['status'], ['pending', 'approved'], true);
                ?>
                <div class="p-6 flex flex-col lg:flex-row lg:items-center justify-between gap-5">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs font-bold text-slate-500"><?= e($refCode) ?></span>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold <?= $badge ?>">
                                <?= e(ucfirst($rd['status'])) ?>
                            </span>
                            <?php if ((int) $rd['user_flagged'] === 1): ?>
                                <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-rose-600 text-white">
                                    Flagged Customer
                                </span>
                            <?php endif; ?>
                        </div>

                        <h2 class="text-base font-bold text-slate-900">
                            <?= e($rd['reward_title']) ?>
                            <span class="text-indigo-600 font-semibold">(<?= number_format((int) $rd['points_spent']) ?> pts)</span>
                        </h2>

                        <p class="text-xs text-slate-600">
                            Customer: <strong><?= e($rd['user_name']) ?></strong> (<?= e($rd['user_email']) ?>)
                            &middot; Requested <?= e(substr((string) $rd['created_at'], 0, 16)) ?>
                        </p>

                        <?php if ($rd['voucher_code'] || $rd['admin_note']): ?>
                            <div class="pt-1 text-xs text-slate-700">
                                <?php if ($rd['voucher_code']): ?>
                                    <span class="font-mono font-semibold text-indigo-700">Voucher: <?= e($rd['voucher_code']) ?></span> &middot;
                                <?php endif; ?>
                                <?php if ($rd['admin_note']): ?>
                                    <span>Note: <?= e($rd['admin_note']) ?></span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($isOpen): ?>
                        <form method="POST" action="" class="flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center gap-2 lg:max-w-xl">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="update_redemption">
                            <input type="hidden" name="redemption_id" value="<?= (int) $rd['id'] ?>">

                            <input
                                type="text"
                                name="voucher_code"
                                placeholder="Voucher / Tracking # (auto if blank)"
                                class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-mono focus:outline-none focus:ring-2 focus:ring-indigo-500"
                            >
                            <input
                                type="text"
                                name="admin_note"
                                placeholder="Admin note (optional)"
                                class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs focus:outline-none focus:ring-2 focus:ring-indigo-500"
                            >

                            <div class="flex gap-1.5">
                                <?php if ($rd['status'] === 'pending'): ?>
                                    <button type="submit" name="new_status" value="approved" class="px-3 py-1.5 rounded-lg bg-sky-600 text-white text-xs font-semibold hover:bg-sky-700">
                                        Approve
                                    </button>
                                <?php endif; ?>

                                <button type="submit" name="new_status" value="fulfilled" class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white text-xs font-semibold hover:bg-emerald-700">
                                    Fulfill
                                </button>

                                <button
                                    type="submit"
                                    name="new_status"
                                    value="rejected"
                                    onclick="return confirm('Reject this request and automatically refund <?= (int) $rd['points_spent'] ?> points to the customer?');"
                                    class="px-3 py-1.5 rounded-lg bg-rose-600 text-white text-xs font-semibold hover:bg-rose-700"
                                >
                                    Reject &amp; Refund
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>