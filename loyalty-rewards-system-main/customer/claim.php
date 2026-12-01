<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/security.php';

// Preserve scanned QR ?code=... when redirecting logged-out customers to login
if (!current_user()) {
    $incomingCode = normalize_code((string) ($_GET['code'] ?? ''));
    $nextPath = $incomingCode !== ''
        ? 'customer/claim.php?code=' . rawurlencode($incomingCode)
        : 'customer/claim.php';

    flash_set('info', 'Please sign in to claim your box reward code.');
    header('Location: ' . app_url('login.php?next=' . rawurlencode($nextPath)));
    exit;
}

$user = require_role('customer');
$pdo = get_db();

$prefillCode = normalize_code((string) ($_GET['code'] ?? ''));
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCode = normalize_code((string) ($_POST['code'] ?? ''));
    $prefillCode = $submittedCode;

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $result = redeem_product_code($pdo, (int) $user['id'], $submittedCode);

        if ($result['ok']) {
            flash_set('success', $result['message']);
            header('Location: ' . app_url('customer/dashboard.php'));
            exit;
        }

        $error = $result['message'];
    }
}

$pageTitle = 'Claim Box Code';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="max-w-lg mx-auto">
    <div class="bg-white border border-slate-200 rounded-2xl p-8 shadow-sm">
        <span class="inline-block px-2.5 py-1 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 mb-3">
            Proof of Purchase
        </span>
        <h1 class="text-2xl font-bold text-slate-900">Claim Your Product Box Code</h1>
        <p class="mt-1 text-sm text-slate-600">
            Enter the single-use code printed inside your box lid or scan the QR label to auto-fill it below.
        </p>

        <?php if ($prefillCode !== '' && $_SERVER['REQUEST_METHOD'] === 'GET'): ?>
            <div class="mt-4 p-3 rounded-lg bg-indigo-50 border border-indigo-200 text-indigo-800 text-sm">
                Code detected from QR link. Click <strong>Verify &amp; Claim Points</strong> to credit your account.
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="mt-4 p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm" role="alert">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?= e(app_url('customer/claim.php')) ?>" class="mt-6 space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div>
                <label for="code" class="block text-sm font-medium text-slate-700 mb-1">Box Reward Code</label>
                <input
                    type="text"
                    id="code"
                    name="code"
                    value="<?= e($prefillCode) ?>"
                    required
                    autocomplete="off"
                    placeholder="e.g. BOX-9K4M-7P2X-8Q1Z"
                    class="w-full rounded-lg border border-slate-300 px-4 py-3 text-base font-mono uppercase tracking-wider focus:outline-none focus:ring-2 focus:ring-indigo-500"
                >
            </div>

            <button
                type="submit"
                <?= (int) $user['is_flagged'] === 1 ? 'disabled' : '' ?>
                class="w-full py-3 px-4 rounded-lg bg-indigo-600 text-white font-semibold text-sm hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed transition"
            >
                Verify &amp; Claim Points
            </button>
        </form>

        <div class="mt-6 pt-5 border-t border-slate-100 text-xs text-slate-500 space-y-1.5">
            <p><strong>One-time use:</strong> Each box code locks permanently after its first successful claim.</p>
            <p><strong>Anti-fraud notice:</strong> More than 5 invalid attempts within 15 minutes will temporarily pause submissions.</p>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>