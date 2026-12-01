<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/security.php';

$user = require_role('customer');
$pdo = get_db();
$userId = (int) $user['id'];

// Handle atomic reward redemption
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'redeem_reward') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        flash_set('error', 'Invalid security token. Please try again.');
        header('Location: ' . app_url('customer/rewards.php'));
        exit;
    }

    $rewardId = (int) ($_POST['reward_id'] ?? 0);
    $clientIp = get_client_ip();

    try {
        $pdo->beginTransaction();

        // Always lock users row first, then rewards row (consistent order prevents deadlocks)
        $uStmt = $pdo->prepare('SELECT points_balance, is_flagged FROM users WHERE id = ? FOR UPDATE');
        $uStmt->execute([$userId]);
        $lockedUser = $uStmt->fetch();

        if (!$lockedUser || (int) $lockedUser['is_flagged'] === 1) {
            $pdo->rollBack();
            log_audit($pdo, $userId, $clientIp, null, 'redeem_reward', 'blocked', 'Flagged account attempted reward redemption');
            flash_set('error', 'Your account is currently under review and cannot redeem rewards.');
            header('Location: ' . app_url('customer/rewards.php'));
            exit;
        }

        $rStmt = $pdo->prepare(
            'SELECT id, title, points_cost, stock_qty, is_active FROM rewards WHERE id = ? FOR UPDATE'
        );
        $rStmt->execute([$rewardId]);
        $reward = $rStmt->fetch();

        if (!$reward || (int) $reward['is_active'] !== 1) {
            $pdo->rollBack();
            flash_set('error', 'This reward is no longer available.');
            header('Location: ' . app_url('customer/rewards.php'));
            exit;
        }

        if ((int) $reward['stock_qty'] < 1) {
            $pdo->rollBack();
            flash_set('error', 'Sorry, this reward is currently out of stock.');
            header('Location: ' . app_url('customer/rewards.php'));
            exit;
        }

        $cost = (int) $reward['points_cost'];
        if ((int) $lockedUser['points_balance'] < $cost) {
            $pdo->rollBack();
            flash_set('error', 'You do not have enough points to redeem this reward.');
            header('Location: ' . app_url('customer/rewards.php'));
            exit;
        }

        // 1. Deduct customer points
        $deduct = $pdo->prepare('UPDATE users SET points_balance = points_balance - ? WHERE id = ?');
        $deduct->execute([$cost, $userId]);

        // 2. Decrement reward stock
        $stock = $pdo->prepare('UPDATE rewards SET stock_qty = stock_qty - 1 WHERE id = ?');
        $stock->execute([$rewardId]);

        // 3. Create pending redemption request (Admin fulfills & issues voucher/shipment)
        $insRedeem = $pdo->prepare(
            "INSERT INTO redemptions (user_id, reward_id, points_spent, status)
             VALUES (?, ?, ?, 'pending')"
        );
        $insRedeem->execute([$userId, $rewardId, $cost]);
        $redemptionId = (int) $pdo->lastInsertId();
        $refCode = 'RDM-' . str_pad((string) $redemptionId, 5, '0', STR_PAD_LEFT);

        // 4. Write negative entry to immutable points ledger
        $insLedger = $pdo->prepare(
            "INSERT INTO point_transactions (user_id, type, points, reference_code, description)
             VALUES (?, 'spend', ?, ?, ?)"
        );
        $insLedger->execute([
            $userId,
            -$cost,
            $refCode,
            'Redeemed reward: ' . $reward['title'],
        ]);

        $pdo->commit();

        log_audit(
            $pdo,
            $userId,
            $clientIp,
            $refCode,
            'redeem_reward',
            'success',
            "Redeemed {$reward['title']} for {$cost} pts"
        );

        flash_set(
            'success',
            "Reward requested! {$cost} points were deducted for \"{$reward['title']}\". Track fulfillment status below."
        );
        header('Location: ' . app_url('customer/history.php#redemptions'));
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash_set('error', 'Could not complete your redemption right now. Please try again.');
        header('Location: ' . app_url('customer/rewards.php'));
        exit;
    }
}

// Fetch active rewards
$rewards = $pdo->query(
    'SELECT id, title, description, points_cost, stock_qty
     FROM rewards
     WHERE is_active = 1
     ORDER BY points_cost ASC'
)->fetchAll();

$balance = (int) $user['points_balance'];
$isFlagged = (int) $user['is_flagged'] === 1;

$pageTitle = 'Rewards Catalog';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">Rewards Catalog</h1>
        <p class="text-sm text-slate-600">Redeem your verified box points for vouchers, free product boxes, and gift hampers.</p>
    </div>
    <div class="px-4 py-2 rounded-xl bg-indigo-50 border border-indigo-200 text-sm font-semibold text-indigo-800">
        Your Balance: <?= number_format($balance) ?> pts
    </div>
</div>

<?php if (empty($rewards)): ?>
    <div class="bg-white border border-slate-200 rounded-2xl p-10 text-center text-sm text-slate-500">
        No rewards are active right now. Check back soon!
    </div>
<?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <?php foreach ($rewards as $rw): ?>
            <?php
            $cost = (int) $rw['points_cost'];
            $stock = (int) $rw['stock_qty'];
            $hasStock = $stock > 0;
            $hasPoints = $balance >= $cost;
            $progress = $cost > 0 ? min(100, (int) round(($balance / $cost) * 100)) : 100;
            $canRedeem = !$isFlagged && $hasStock && $hasPoints;
            ?>
            <article class="bg-white border border-slate-200 rounded-2xl p-6 shadow-sm flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between gap-2 mb-3">
                        <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-indigo-100 text-indigo-800">
                            <?= number_format($cost) ?> pts
                        </span>
                        <span class="text-xs font-semibold <?= $hasStock ? 'text-emerald-700' : 'text-rose-600' ?>">
                            <?= $hasStock ? "{$stock} left" : 'Out of stock' ?>
                        </span>
                    </div>

                    <h2 class="text-lg font-bold text-slate-900"><?= e($rw['title']) ?></h2>
                    <p class="mt-2 text-sm text-slate-600 leading-relaxed"><?= e($rw['description']) ?></p>

                    <?php if (!$hasPoints): ?>
                        <div class="mt-4">
                            <div class="flex justify-between text-xs text-slate-500 mb-1">
                                <span>Progress</span>
                                <span><?= number_format($cost - $balance) ?> pts needed</span>
                            </div>
                            <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                                <div class="h-full bg-indigo-500 rounded-full" style="width: <?= $progress ?>%"></div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <form
                    method="POST"
                    action=""
                    class="mt-6"
                    onsubmit="return confirm('Redeem <?= e($rw['title']) ?> for <?= $cost ?> points?');"
                >
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="redeem_reward">
                    <input type="hidden" name="reward_id" value="<?= (int) $rw['id'] ?>">

                    <button
                        type="submit"
                        <?= $canRedeem ? '' : 'disabled' ?>
                        class="w-full py-2.5 px-4 rounded-lg text-sm font-semibold transition <?= $canRedeem
                            ? 'bg-indigo-600 text-white hover:bg-indigo-700'
                            : 'bg-slate-100 text-slate-400 cursor-not-allowed' ?>"
                    >
                        <?php if ($isFlagged): ?>
                            Account Under Review
                        <?php elseif (!$hasStock): ?>
                            Out of Stock
                        <?php elseif (!$hasPoints): ?>
                            Need <?= number_format($cost - $balance) ?> More Pts
                        <?php else: ?>
                            Redeem Now
                        <?php endif; ?>
                    </button>
                </form>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>