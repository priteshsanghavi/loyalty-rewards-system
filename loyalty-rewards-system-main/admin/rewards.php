<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/security.php';

$admin = require_role('admin');
$pdo = get_db();

$errors = [];
$editReward = null;

if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    $stmt = $pdo->prepare('SELECT * FROM rewards WHERE id = ?');
    $stmt->execute([$editId]);
    $editReward = $stmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        flash_set('error', 'Invalid security token. Please try again.');
        header('Location: ' . app_url('admin/rewards.php'));
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_reward') {
        $rewardId = (int) ($_POST['reward_id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $pointsCost = filter_var($_POST['points_cost'] ?? '', FILTER_VALIDATE_INT);
        $stockQty = filter_var($_POST['stock_qty'] ?? '', FILTER_VALIDATE_INT);
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if (strlen($title) < 2 || strlen($title) > 150) {
            $errors[] = 'Reward title must be between 2 and 150 characters.';
        }
        if (strlen($description) < 5) {
            $errors[] = 'Please provide a brief reward description.';
        }
        if ($pointsCost === false || $pointsCost < 1 || $pointsCost > 1000000) {
            $errors[] = 'Points cost must be a positive whole number.';
        }
        if ($stockQty === false || $stockQty < 0 || $stockQty > 1000000) {
            $errors[] = 'Stock quantity must be 0 or greater.';
        }

        if (empty($errors)) {
            if ($rewardId > 0) {
                $stmt = $pdo->prepare(
                    'UPDATE rewards
                     SET title = ?, description = ?, points_cost = ?, stock_qty = ?, is_active = ?
                     WHERE id = ?'
                );
                $stmt->execute([$title, $description, $pointsCost, $stockQty, $isActive, $rewardId]);
                log_audit($pdo, (int) $admin['id'], get_client_ip(), null, 'update_reward', 'success', "Updated reward #{$rewardId}: {$title}");
                flash_set('success', "Reward \"{$title}\" updated.");
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO rewards (title, description, points_cost, stock_qty, is_active)
                     VALUES (?, ?, ?, ?, ?)'
                );
                $stmt->execute([$title, $description, $pointsCost, $stockQty, $isActive]);
                log_audit($pdo, (int) $admin['id'], get_client_ip(), null, 'create_reward', 'success', "Created reward: {$title} ({$pointsCost} pts)");
                flash_set('success', "Reward \"{$title}\" added to catalog.");
            }

            header('Location: ' . app_url('admin/rewards.php'));
            exit;
        }
    } elseif ($action === 'toggle_reward') {
        $rewardId = (int) ($_POST['reward_id'] ?? 0);
        $stmt = $pdo->prepare('UPDATE rewards SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?');
        $stmt->execute([$rewardId]);
        log_audit($pdo, (int) $admin['id'], get_client_ip(), null, 'toggle_reward', 'success', "Toggled visibility for reward #{$rewardId}");
        flash_set('success', 'Reward visibility updated.');
        header('Location: ' . app_url('admin/rewards.php'));
        exit;
    }
}

$rewards = $pdo->query(
    "SELECT r.*,
            COUNT(rd.id) AS total_claims
     FROM rewards r
     LEFT JOIN redemptions rd ON rd.reward_id = r.id AND rd.status != 'rejected'
     GROUP BY r.id
     ORDER BY r.is_active DESC, r.points_cost ASC"
)->fetchAll();

$formId = $editReward ? (int) $editReward['id'] : (int) ($_POST['reward_id'] ?? 0);
$formTitle = $editReward['title'] ?? (string) ($_POST['title'] ?? '');
$formDesc = $editReward['description'] ?? (string) ($_POST['description'] ?? '');
$formCost = $editReward ? (string) $editReward['points_cost'] : (string) ($_POST['points_cost'] ?? '250');
$formStock = $editReward ? (string) $editReward['stock_qty'] : (string) ($_POST['stock_qty'] ?? '50');
$formActive = $editReward ? ((int) $editReward['is_active'] === 1) : true;

$pageTitle = 'Manage Rewards Catalog';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mb-6">
    <h1 class="text-2xl font-bold text-slate-900">Rewards Catalog Management</h1>
    <p class="text-sm text-slate-600">Configure point prices, inventory stock, and availability for customer prizes.</p>
</div>

<!-- Create / Edit Reward Form -->
<section class="bg-white border <?= $formId > 0 ? 'border-indigo-300' : 'border-slate-200' ?> rounded-2xl p-6 shadow-sm mb-8">
    <div class="flex items-center justify-between mb-4">
        <h2 class="text-lg font-semibold text-slate-900">
            <?= $formId > 0 ? "Edit Reward #{$formId}" : 'Add New Reward' ?>
        </h2>
        <?php if ($formId > 0): ?>
            <a href="<?= e(app_url('admin/rewards.php')) ?>" class="text-xs font-semibold text-slate-500 hover:text-slate-800">
                Cancel Edit
            </a>
        <?php endif; ?>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="mb-4 p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm">
            <ul class="list-disc pl-5 space-y-1">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="" class="grid grid-cols-1 md:grid-cols-6 gap-4">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="save_reward">
        <input type="hidden" name="reward_id" value="<?= $formId ?>">

        <div class="md:col-span-3">
            <label for="title" class="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1">Reward Title</label>
            <input
                type="text"
                id="title"
                name="title"
                value="<?= e($formTitle) ?>"
                required
                placeholder="e.g. Rs. 250 Retail Store Voucher"
                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
            >
        </div>

        <div class="md:col-span-1">
            <label for="points_cost" class="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1">Points Cost</label>
            <input
                type="number"
                id="points_cost"
                name="points_cost"
                value="<?= e($formCost) ?>"
                min="1"
                required
                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
            >
        </div>

        <div class="md:col-span-2">
            <label for="stock_qty" class="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1">Available Stock</label>
            <input
                type="number"
                id="stock_qty"
                name="stock_qty"
                value="<?= e($formStock) ?>"
                min="0"
                required
                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
            >
        </div>

        <div class="md:col-span-6">
            <label for="description" class="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1">Description</label>
            <textarea
                id="description"
                name="description"
                rows="2"
                required
                placeholder="Explain what the customer receives and how it is delivered..."
                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
            ><?= e($formDesc) ?></textarea>
        </div>

        <div class="md:col-span-6 flex items-center justify-between pt-1">
            <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
                <input type="checkbox" name="is_active" value="1" <?= $formActive ? 'checked' : '' ?> class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                <span>Visible &amp; redeemable by customers</span>
            </label>

            <button type="submit" class="px-5 py-2.5 rounded-lg bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700 transition">
                <?= $formId > 0 ? 'Save Changes' : 'Add Reward' ?>
            </button>
        </div>
    </form>
</section>

<!-- Rewards Inventory Table -->
<section class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
        <h2 class="text-lg font-semibold text-slate-900">Catalog Items</h2>
        <span class="text-xs text-slate-500"><?= count($rewards) ?> reward(s)</span>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200 text-left text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-6 py-3">Reward</th>
                    <th class="px-4 py-3">Cost</th>
                    <th class="px-4 py-3">Stock</th>
                    <th class="px-4 py-3">Claimed</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-6 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($rewards as $rw): ?>
                    <tr class="hover:bg-slate-50">
                        <td class="px-6 py-4 max-w-md">
                            <div class="font-semibold text-slate-900"><?= e($rw['title']) ?></div>
                            <div class="text-xs text-slate-500 mt-0.5"><?= e($rw['description']) ?></div>
                        </td>
                        <td class="px-4 py-4 font-semibold text-indigo-700 whitespace-nowrap">
                            <?= number_format((int) $rw['points_cost']) ?> pts
                        </td>
                        <td class="px-4 py-4 font-medium <?= (int) $rw['stock_qty'] > 0 ? 'text-slate-800' : 'text-rose-600' ?>">
                            <?= number_format((int) $rw['stock_qty']) ?>
                        </td>
                        <td class="px-4 py-4 text-slate-600">
                            <?= number_format((int) $rw['total_claims']) ?>
                        </td>
                        <td class="px-4 py-4">
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold <?= (int) $rw['is_active'] === 1 ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' ?>">
                                <?= (int) $rw['is_active'] === 1 ? 'Active' : 'Paused' ?>
                            </span>
                        </td>
                        <td class="px-6 py-4 text-right whitespace-nowrap">
                            <div class="inline-flex gap-2">
                                <a href="<?= e(app_url('admin/rewards.php?edit=' . (int) $rw['id'])) ?>" class="px-2.5 py-1 rounded-md border border-slate-300 text-xs font-medium text-slate-700 hover:bg-slate-100">
                                    Edit
                                </a>
                                <form method="POST" action="" class="inline">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="toggle_reward">
                                    <input type="hidden" name="reward_id" value="<?= (int) $rw['id'] ?>">
                                    <button type="submit" class="px-2.5 py-1 rounded-md border border-slate-300 text-xs font-medium text-slate-700 hover:bg-slate-100">
                                        <?= (int) $rw['is_active'] === 1 ? 'Pause' : 'Activate' ?>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>