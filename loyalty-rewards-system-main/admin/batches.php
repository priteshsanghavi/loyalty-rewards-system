<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/security.php';

$admin = require_role('admin');
$pdo = get_db();

/**
 * Prevents spreadsheet formula injection (Excel/Sheets executing =, +, -, @).
 */
function csv_safe(string $value): string
{
    if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $value;
    }
    return $value;
}

// -------------------------------------------------------------------------
// 1. Handle CSV Export (must run BEFORE any HTML output)
// -------------------------------------------------------------------------
if (isset($_GET['export_batch'])) {
    $exportId = (int) $_GET['export_batch'];

    $batchStmt = $pdo->prepare(
        'SELECT id, batch_code, product_name, points_value, status, expires_at
         FROM batches WHERE id = ?'
    );
    $batchStmt->execute([$exportId]);
    $batch = $batchStmt->fetch();

    if (!$batch) {
        flash_set('error', 'Batch not found for export.');
        header('Location: ' . app_url('admin/batches.php'));
        exit;
    }

    $codesStmt = $pdo->prepare(
        'SELECT code, status, redeemed_at FROM product_codes WHERE batch_id = ? ORDER BY id ASC'
    );
    $codesStmt->execute([$exportId]);

    log_audit(
        $pdo,
        (int) $admin['id'],
        get_client_ip(),
        null,
        'export_batch_csv',
        'success',
        'Exported CSV for ' . $batch['batch_code']
    );

    $safeFilename = preg_replace('/[^A-Za-z0-9_\-]/', '_', $batch['batch_code']) . '_codes.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $safeFilename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'wb');
    fputcsv($out, [
        'batch_code',
        'product_name',
        'box_code',
        'points_value',
        'code_status',
        'batch_status',
        'expires_at',
        'qr_claim_url',
        'redeemed_at',
    ]);

    while ($row = $codesStmt->fetch()) {
        $claimUrl = app_url('customer/claim.php?code=' . rawurlencode($row['code']));
        fputcsv($out, [
            csv_safe($batch['batch_code']),
            csv_safe($batch['product_name']),
            csv_safe($row['code']),
            (string) $batch['points_value'],
            $row['status'],
            $batch['status'],
            $batch['expires_at'] ?? 'Never',
            $claimUrl,
            $row['redeemed_at'] ?? '',
        ]);
    }

    fclose($out);
    exit;
}

// -------------------------------------------------------------------------
// 2. Handle POST Actions (Create / Activate / Revoke Batch)
// -------------------------------------------------------------------------
$errors = [];
$formProduct = '';
$formPrefix = 'BOX';
$formQty = '25';
$formPoints = '100';
$formExpires = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        flash_set('error', 'Invalid security token. Please try again.');
        header('Location: ' . app_url('admin/batches.php'));
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_batch') {
        $formProduct = trim((string) ($_POST['product_name'] ?? ''));
        $formPrefix = strtoupper(trim((string) ($_POST['prefix'] ?? 'BOX')));
        $formQty = (string) ($_POST['quantity'] ?? '0');
        $formPoints = (string) ($_POST['points_value'] ?? '0');
        $formExpires = trim((string) ($_POST['expires_at'] ?? ''));

        $quantity = filter_var($formQty, FILTER_VALIDATE_INT);
        $points = filter_var($formPoints, FILTER_VALIDATE_INT);

        if (strlen($formProduct) < 2 || strlen($formProduct) > 150) {
            $errors[] = 'Product name must be between 2 and 150 characters.';
        }

        if (!preg_match('/^[A-Z0-9]{2,6}$/', $formPrefix)) {
            $errors[] = 'Code prefix must be 2 to 6 uppercase letters or digits (e.g. BOX, FCT).';
        }

        if ($quantity === false || $quantity < 1 || $quantity > 5000) {
            $errors[] = 'Quantity must be a whole number between 1 and 5,000 codes per batch.';
        }

        if ($points === false || $points < 1 || $points > 100000) {
            $errors[] = 'Points per box must be between 1 and 100,000.';
        }

        $expiresAtSql = null;
        if ($formExpires !== '') {
            $dt = DateTime::createFromFormat('Y-m-d', $formExpires);
            if (!$dt || $dt->format('Y-m-d') !== $formExpires) {
                $errors[] = 'Expiry date must be a valid YYYY-MM-DD date.';
            } elseif ($dt < new DateTime('today')) {
                $errors[] = 'Expiry date cannot be in the past.';
            } else {
                $expiresAtSql = $dt->format('Y-m-d') . ' 23:59:59';
            }
        }

        if (empty($errors)) {
            $batchCode = 'BATCH-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

            try {
                $pdo->beginTransaction();

                $insertBatch = $pdo->prepare(
                    "INSERT INTO batches (batch_code, product_name, quantity, points_value, status, expires_at, created_by)
                     VALUES (?, ?, ?, ?, 'draft', ?, ?)"
                );
                $insertBatch->execute([
                    $batchCode,
                    $formProduct,
                    $quantity,
                    $points,
                    $expiresAtSql,
                    (int) $admin['id'],
                ]);
                $batchId = (int) $pdo->lastInsertId();

                // INSERT IGNORE guarantees uniqueness even if a random collision occurs
                $insertCode = $pdo->prepare(
                    "INSERT IGNORE INTO product_codes (batch_id, code, status) VALUES (?, ?, 'unused')"
                );

                $created = 0;
                $attempts = 0;
                $maxAttempts = $quantity * 5;

                while ($created < $quantity && $attempts < $maxAttempts) {
                    $attempts++;
                    $code = generate_product_code($formPrefix);
                    $insertCode->execute([$batchId, $code]);
                    if ($insertCode->rowCount() === 1) {
                        $created++;
                    }
                }

                if ($created !== $quantity) {
                    throw new RuntimeException('Could not generate the requested number of unique codes.');
                }

                $pdo->commit();

                log_audit(
                    $pdo,
                    (int) $admin['id'],
                    get_client_ip(),
                    null,
                    'create_batch',
                    'success',
                    "Created {$batchCode} ({$quantity} codes, {$points} pts each)"
                );

                flash_set(
                    'success',
                    "Batch {$batchCode} created in DRAFT status with {$quantity} unique codes. Export the CSV and activate it when shipped."
                );
                header('Location: ' . app_url('admin/batches.php?view_batch=' . $batchId));
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Failed to create batch. Please try again.';
            }
        }
    } elseif ($action === 'activate_batch') {
        $batchId = (int) ($_POST['batch_id'] ?? 0);
        $stmt = $pdo->prepare(
            "UPDATE batches SET status = 'active' WHERE id = ? AND status = 'draft'"
        );
        $stmt->execute([$batchId]);

        if ($stmt->rowCount() === 1) {
            log_audit($pdo, (int) $admin['id'], get_client_ip(), null, 'activate_batch', 'success', "Activated batch #{$batchId}");
            flash_set('success', 'Batch activated! Customers can now redeem codes from this batch.');
        } else {
            flash_set('error', 'Only DRAFT batches can be activated (revoked batches remain permanently locked).');
        }
        header('Location: ' . app_url('admin/batches.php'));
        exit;
    } elseif ($action === 'revoke_batch') {
        $batchId = (int) ($_POST['batch_id'] ?? 0);

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "UPDATE batches SET status = 'revoked' WHERE id = ? AND status IN ('draft', 'active')"
            );
            $stmt->execute([$batchId]);

            if ($stmt->rowCount() === 1) {
                // Revoke only UNUSED codes so redeemed history stays intact
                $revokeCodes = $pdo->prepare(
                    "UPDATE product_codes SET status = 'revoked' WHERE batch_id = ? AND status = 'unused'"
                );
                $revokeCodes->execute([$batchId]);
                $revokedCount = $revokeCodes->rowCount();

                $pdo->commit();
                log_audit(
                    $pdo,
                    (int) $admin['id'],
                    get_client_ip(),
                    null,
                    'revoke_batch',
                    'success',
                    "Revoked batch #{$batchId} ({$revokedCount} unused codes invalidated)"
                );
                flash_set('success', "Batch revoked. {$revokedCount} unused codes were permanently invalidated.");
            } else {
                $pdo->rollBack();
                flash_set('error', 'Batch is already revoked or does not exist.');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash_set('error', 'Could not revoke batch. Please try again.');
        }

        header('Location: ' . app_url('admin/batches.php'));
        exit;
    }
}

// -------------------------------------------------------------------------
// 3. Load All Batches + Optional Sample Code Preview
// -------------------------------------------------------------------------
$batchesStmt = $pdo->query(
    "SELECT b.*,
            u.name AS creator_name,
            SUM(CASE WHEN pc.status = 'redeemed' THEN 1 ELSE 0 END) AS redeemed_count,
            SUM(CASE WHEN pc.status = 'unused' THEN 1 ELSE 0 END) AS unused_count
     FROM batches b
     LEFT JOIN users u ON u.id = b.created_by
     LEFT JOIN product_codes pc ON pc.batch_id = b.id
     GROUP BY b.id
     ORDER BY b.created_at DESC"
);
$batches = $batchesStmt->fetchAll();

$previewBatch = null;
$previewCodes = [];
if (isset($_GET['view_batch'])) {
    $viewId = (int) $_GET['view_batch'];
    $bStmt = $pdo->prepare('SELECT * FROM batches WHERE id = ?');
    $bStmt->execute([$viewId]);
    $previewBatch = $bStmt->fetch();

    if ($previewBatch) {
        $cStmt = $pdo->prepare(
            'SELECT pc.code, pc.status, pc.redeemed_at, u.email AS redeemed_by_email
             FROM product_codes pc
             LEFT JOIN users u ON u.id = pc.redeemed_by
             WHERE pc.batch_id = ?
             ORDER BY pc.id ASC
             LIMIT 30'
        );
        $cStmt->execute([$viewId]);
        $previewCodes = $cStmt->fetchAll();
    }
}

$pageTitle = 'Manage Box Batches';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">Factory Box Code Batches</h1>
        <p class="text-sm text-slate-600">
            Generate single-use box codes in <strong>Draft</strong>, export CSV for factory printing, activate upon shipping, or revoke if compromised.
        </p>
    </div>
</div>

<!-- Create Batch Form -->
<section class="bg-white border border-slate-200 rounded-2xl p-6 shadow-sm mb-8">
    <h2 class="text-lg font-semibold text-slate-900 mb-4">Generate New Code Batch</h2>

    <?php if (!empty($errors)): ?>
        <div class="mb-4 p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm">
            <ul class="list-disc pl-5 space-y-1">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="" class="grid grid-cols-1 md:grid-cols-5 gap-4 items-end">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="create_batch">

        <div class="md:col-span-2">
            <label for="product_name" class="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1">
                Product Name
            </label>
            <input
                type="text"
                id="product_name"
                name="product_name"
                value="<?= e($formProduct) ?>"
                required
                placeholder="e.g. Premium Masala Tea 500g Box"
                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
            >
        </div>

        <div>
            <label for="prefix" class="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1">
                Code Prefix
            </label>
            <input
                type="text"
                id="prefix"
                name="prefix"
                value="<?= e($formPrefix) ?>"
                required
                maxlength="6"
                placeholder="BOX"
                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm uppercase focus:outline-none focus:ring-2 focus:ring-indigo-500"
            >
        </div>

        <div>
            <label for="quantity" class="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1">
                Box Count (1-5000)
            </label>
            <input
                type="number"
                id="quantity"
                name="quantity"
                value="<?= e($formQty) ?>"
                min="1"
                max="5000"
                required
                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
            >
        </div>

        <div>
            <label for="points_value" class="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1">
                Points / Box
            </label>
            <input
                type="number"
                id="points_value"
                name="points_value"
                value="<?= e($formPoints) ?>"
                min="1"
                max="100000"
                required
                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
            >
        </div>

        <div class="md:col-span-2">
            <label for="expires_at" class="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1">
                Expiry Date (Optional)
            </label>
            <input
                type="date"
                id="expires_at"
                name="expires_at"
                value="<?= e($formExpires) ?>"
                min="<?= date('Y-m-d') ?>"
                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
            >
        </div>

        <div class="md:col-span-3 flex justify-end">
            <button type="submit" class="px-5 py-2.5 rounded-lg bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700 transition">
                Generate Draft Batch
            </button>
        </div>
    </form>
</section>

<!-- Optional Batch Code Preview Drawer -->
<?php if ($previewBatch): ?>
<section class="bg-white border border-indigo-200 rounded-2xl p-6 shadow-sm mb-8">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <div>
            <h2 class="text-lg font-semibold text-slate-900">
                Codes Preview: <?= e($previewBatch['batch_code']) ?>
            </h2>
            <p class="text-xs text-slate-600">
                Showing up to 30 codes for <strong><?= e($previewBatch['product_name']) ?></strong>. Download the CSV for the complete print file.
            </p>
        </div>
        <div class="flex items-center gap-2">
            <a href="<?= e(app_url('admin/batches.php?export_batch=' . (int) $previewBatch['id'])) ?>" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800 transition">
                Download Full CSV
            </a>
            <a href="<?= e(app_url('admin/batches.php')) ?>" class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-600 text-xs font-semibold hover:bg-slate-50 transition">
                Close Preview
            </a>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead>
                <tr class="border-b border-slate-200 text-left text-xs uppercase text-slate-500">
                    <th class="py-2 pr-4">Box Code</th>
                    <th class="py-2 pr-4">Status</th>
                    <th class="py-2 pr-4">QR Claim URL</th>
                    <th class="py-2">Redeemed By</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($previewCodes as $c): ?>
                    <?php
                    $qrLink = app_url('customer/claim.php?code=' . rawurlencode($c['code']));
                    $codeBadge = match ($c['status']) {
                        'unused'   => 'bg-emerald-50 text-emerald-700',
                        'redeemed' => 'bg-indigo-50 text-indigo-700',
                        default    => 'bg-rose-50 text-rose-700',
                    };
                    ?>
                    <tr>
                        <td class="py-2.5 pr-4 font-mono font-semibold text-slate-900"><?= e($c['code']) ?></td>
                        <td class="py-2.5 pr-4">
                            <span class="px-2 py-0.5 rounded-full text-xs font-semibold <?= $codeBadge ?>">
                                <?= e(ucfirst($c['status'])) ?>
                            </span>
                        </td>
                        <td class="py-2.5 pr-4 text-xs text-slate-600 font-mono">
                            <button
                                type="button"
                                onclick="navigator.clipboard.writeText('<?= e($qrLink) ?>'); this.textContent='Copied!'; setTimeout(() => this.textContent='Copy QR Link', 1500);"
                                class="px-2.5 py-1 rounded border border-slate-300 hover:bg-slate-100 text-slate-700 font-sans font-medium"
                            >
                                Copy QR Link
                            </button>
                        </td>
                        <td class="py-2.5 text-xs text-slate-600">
                            <?= $c['redeemed_by_email'] ? e($c['redeemed_by_email']) . ' (' . e($c['redeemed_at']) . ')' : '—' ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<!-- Batches Table -->
<section class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
        <h2 class="text-lg font-semibold text-slate-900">All Printed Batches</h2>
        <span class="text-xs text-slate-500"><?= count($batches) ?> batch(es)</span>
    </div>

    <?php if (empty($batches)): ?>
        <div class="p-8 text-center text-sm text-slate-500">
            No code batches generated yet. Create your first batch above.
        </div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-left text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-6 py-3">Batch / Product</th>
                        <th class="px-4 py-3">Points</th>
                        <th class="px-4 py-3">Redeemed</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Expires</th>
                        <th class="px-6 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($batches as $b): ?>
                        <?php
                        $badge = match ($b['status']) {
                            'active'  => 'bg-emerald-100 text-emerald-800',
                            'draft'   => 'bg-amber-100 text-amber-800',
                            default   => 'bg-rose-100 text-rose-800',
                        };
                        $redeemed = (int) $b['redeemed_count'];
                        $total = (int) $b['quantity'];
                        $pct = $total > 0 ? round(($redeemed / $total) * 100, 1) : 0;
                        ?>
                        <tr class="hover:bg-slate-50">
                            <td class="px-6 py-4">
                                <div class="font-mono font-semibold text-slate-900"><?= e($b['batch_code']) ?></div>
                                <div class="text-xs text-slate-600"><?= e($b['product_name']) ?></div>
                            </td>
                            <td class="px-4 py-4 font-semibold text-slate-800">
                                <?= number_format((int) $b['points_value']) ?> pts
                            </td>
                            <td class="px-4 py-4">
                                <div class="font-medium text-slate-800"><?= $redeemed ?> / <?= $total ?></div>
                                <div class="text-xs text-slate-500"><?= $pct ?>% claimed</div>
                            </td>
                            <td class="px-4 py-4">
                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold <?= $badge ?>">
                                    <?= e(ucfirst($b['status'])) ?>
                                </span>
                            </td>
                            <td class="px-4 py-4 text-xs text-slate-600">
                                <?= $b['expires_at'] ? e(substr((string) $b['expires_at'], 0, 10)) : 'No expiry' ?>
                            </td>
                            <td class="px-6 py-4 text-right">
                                <div class="inline-flex flex-wrap justify-end gap-2">
                                    <a href="<?= e(app_url('admin/batches.php?view_batch=' . (int) $b['id'])) ?>" class="px-2.5 py-1 rounded-md border border-slate-300 text-xs font-medium text-slate-700 hover:bg-slate-100">
                                        View
                                    </a>
                                    <a href="<?= e(app_url('admin/batches.php?export_batch=' . (int) $b['id'])) ?>" class="px-2.5 py-1 rounded-md border border-slate-300 text-xs font-medium text-slate-700 hover:bg-slate-100">
                                        CSV
                                    </a>

                                    <?php if ($b['status'] === 'draft'): ?>
                                        <form method="POST" action="" class="inline">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="activate_batch">
                                            <input type="hidden" name="batch_id" value="<?= (int) $b['id'] ?>">
                                            <button type="submit" class="px-2.5 py-1 rounded-md bg-emerald-600 text-white text-xs font-semibold hover:bg-emerald-700">
                                                Activate
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($b['status'] !== 'revoked'): ?>
                                        <form method="POST" action="" class="inline" onsubmit="return confirm('Revoke this entire batch? All unused codes will be permanently invalidated.');">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="revoke_batch">
                                            <input type="hidden" name="batch_id" value="<?= (int) $b['id'] ?>">
                                            <button type="submit" class="px-2.5 py-1 rounded-md bg-rose-600 text-white text-xs font-semibold hover:bg-rose-700">
                                                Revoke
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>