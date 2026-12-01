<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

$appName = (string) env('APP_NAME', 'BoxRewards Loyalty');$pageTitle = $pageTitle ?? $appName;
$user = current_user();$flash = flash_get();
$currentScript =$_SERVER['SCRIPT_NAME'] ?? '';

$navClass = static function (string$suffix) use ($currentScript): string {$active = str_ends_with($currentScript,$suffix);
    return $active
        ? 'text-indigo-600 font-semibold border-b-2 border-indigo-600 pb-1'
        : 'text-slate-600 hover:text-indigo-600 font-medium pb-1 transition';
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> \vert{} <?= e($appName) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen flex flex-col">

<nav class="bg-white border-b border-slate-200 sticky top-0 z-30">
    <div class="max-w-6xl mx-auto px-4 sm:px-6">
        <div class="flex items-center justify-between h-16">
            <a href="<?= e(app_url('index.php')) ?>" class="flex items-center gap-2 font-bold text-lg text-slate-900">
                <span class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-indigo-600 text-white text-sm">BR</span>
                <span><?= e($appName) ?></span>
            </a>

            <div class="flex items-center gap-5 text-sm">
                <?php if (!$user): ?>
                    <a href="<?= e(app_url('login.php')) ?>" class="<?= $navClass('/login.php') ?>">Sign In</a>
                    <a href="<?= e(app_url('register.php')) ?>" class="px-4 py-2 rounded-lg bg-indigo-600 text-white font-medium hover:bg-indigo-700 transition">
                        Create Account
                    </a>
                <?php elseif ($user['role'] === 'admin'): ?>
                    <a href="<?= e(app_url('admin/dashboard.php')) ?>" class="<?= $navClass('/admin/dashboard.php') ?>">Dashboard</a>
                    <a href="<?= e(app_url('admin/batches.php')) ?>" class="<?= $navClass('/admin/batches.php') ?>">Batches</a>
                    <a href="<?= e(app_url('admin/rewards.php')) ?>" class="<?= $navClass('/admin/rewards.php') ?>">Rewards</a>
                    <a href="<?= e(app_url('admin/redemptions.php')) ?>" class="<?= $navClass('/admin/redemptions.php') ?>">Redemptions</a>
                    <a href="<?= e(app_url('admin/fraud_logs.php')) ?>" class="<?= $navClass('/admin/fraud_logs.php') ?>">Fraud Logs</a>

                    <span class="hidden md:inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">
                        Admin
                    </span>

                    <form method="POST" action="<?= e(app_url('logout.php')) ?>" class="inline">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <button type="submit" class="text-slate-500 hover:text-rose-600 font-medium transition">
                            Logout
                        </button>
                    </form>
                <?php else: ?>
                    <a href="<?= e(app_url('customer/dashboard.php')) ?>" class="<?= $navClass('/customer/dashboard.php') ?>">Dashboard</a>
                    <a href="<?= e(app_url('customer/claim.php')) ?>" class="<?= $navClass('/customer/claim.php') ?>">Claim Code</a>
                    <a href="<?= e(app_url('customer/rewards.php')) ?>" class="<?= $navClass('/customer/rewards.php') ?>">Rewards</a>
                    <a href="<?= e(app_url('customer/history.php')) ?>" class="<?= $navClass('/customer/history.php') ?>">History</a>

                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-indigo-100 text-indigo-800">
                        <?= number_format((int) $user['points_balance']) ?> pts
                    </span>

                    <form method="POST" action="<?= e(app_url('logout.php')) ?>" class="inline">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <button type="submit" class="text-slate-500 hover:text-rose-600 font-medium transition">
                            Logout
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<main class="max-w-6xl mx-auto px-4 sm:px-6 py-8 flex-grow w-full">
    <?php if ($flash): ?>
        <?php
        $alertColors = match ($flash['type']) {
            'success' => 'bg-emerald-50 border-emerald-200 text-emerald-800',
            'error'   => 'bg-rose-50 border-rose-200 text-rose-800',
            default   => 'bg-sky-50 border-sky-200 text-sky-800',
        };
        ?>
        <div class="mb-6 px-4 py-3 rounded-lg border text-sm font-medium <?= $alertColors ?>" role="alert">
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>