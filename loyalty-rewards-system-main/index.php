<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';

$user = current_user();
if ($user) {
    $target = $user['role'] === 'admin' ? 'admin/dashboard.php' : 'customer/dashboard.php';
    header('Location: ' . app_url($target));
    exit;
}

$pageTitle = 'Welcome';
require_once __DIR__ . '/includes/header.php';
?>

<section class="bg-white rounded-2xl border border-slate-200 p-8 sm:p-12 shadow-sm">
    <div class="max-w-2xl">
        <span class="inline-block px-3 py-1 text-xs font-semibold rounded-full bg-indigo-50 text-indigo-700 mb-4">
            Official Factory Loyalty Program
        </span>
        <h1 class="text-3xl sm:text-4xl font-extrabold text-slate-900 tracking-tight">
            Turn Every Product Box Into Real Rewards
        </h1>
        <p class="mt-4 text-slate-600 text-base leading-relaxed">
            Find the unique single-use reward code printed inside your sealed product box, claim your points instantly, and redeem them for vouchers, free boxes, or VIP gift hampers.
        </p>

        <div class="mt-7 flex flex-wrap gap-3">
            <a href="<?= e(app_url('register.php')) ?>" class="px-5 py-2.5 rounded-lg bg-indigo-600 text-white font-semibold hover:bg-indigo-700 transition">
                Join &amp; Claim a Box
            </a>
            <a href="<?= e(app_url('login.php')) ?>" class="px-5 py-2.5 rounded-lg border border-slate-300 bg-white text-slate-700 font-semibold hover:bg-slate-50 transition">
                Sign In (Customer / Admin)
            </a>
        </div>
    </div>

    <div class="mt-10 grid grid-cols-1 md:grid-cols-3 gap-6 pt-8 border-t border-slate-100">
        <div>
            <div class="text-xs font-bold uppercase tracking-wider text-indigo-600">Step 1</div>
            <h2 class="mt-1 font-semibold text-slate-900">Unbox Your Purchase</h2>
            <p class="mt-1 text-sm text-slate-600">
                Each sealed box carries a randomized, tamper-evident QR &amp; text code printed inside the lid.
            </p>
        </div>
        <div>
            <div class="text-xs font-bold uppercase tracking-wider text-indigo-600">Step 2</div>
            <h2 class="mt-1 font-semibold text-slate-900">Scan or Enter the Code</h2>
            <p class="mt-1 text-sm text-slate-600">
                Our server verifies the batch status and locks the code atomically so every genuine box pays out once.
            </p>
        </div>
        <div>
            <div class="text-xs font-bold uppercase tracking-wider text-indigo-600">Step 3</div>
            <h2 class="mt-1 font-semibold text-slate-900">Redeem Your Points</h2>
            <p class="mt-1 text-sm text-slate-600">
                Exchange your earned points for cashback vouchers, complimentary product boxes, or limited hampers.
            </p>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>