<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/security.php';

if (current_user()) {
    header('Location: ' . app_url('index.php'));
    exit;
}

$error = null;
$email = '';
$next = (string) ($_GET['next'] ?? $_POST['next'] ?? '');

// Only allow safe internal relative redirects (blocks open-redirect phishing)
$isSafeNext = static function (string $path): bool {
    return $path !== ''
        && !str_contains($path, '://')
        && !str_starts_with($path, '//')
        && preg_match('/^(customer|admin)\/[a-zA-Z0-9_\-\/\.\?=&%]+$/', $path) === 1;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid security token. Please refresh and try again.';
    } else {
        $pdo = get_db();
        $stmt = $pdo->prepare(
            'SELECT id, name, email, password_hash, role FROM users WHERE email = ?'
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            log_audit(
                $pdo,
                $user ? (int) $user['id'] : null,
                get_client_ip(),
                null,
                'login',
                'failed',
                'Invalid credentials for ' . $email
            );
            $error = 'Invalid email or password.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];

            log_audit($pdo, (int) $user['id'], get_client_ip(), null, 'login', 'success', 'User signed in');
            flash_set('success', 'Welcome back, ' . $user['name'] . '!');

            if ($isSafeNext($next)) {
                header('Location: ' . app_url($next));
                exit;
            }

            $target = $user['role'] === 'admin' ? 'admin/dashboard.php' : 'customer/dashboard.php';
            header('Location: ' . app_url($target));
            exit;
        }
    }
}

$pageTitle = 'Sign In';
require_once __DIR__ . '/includes/header.php';
?>

<div class="max-w-md mx-auto bg-white border border-slate-200 rounded-2xl p-8 shadow-sm">
    <h1 class="text-2xl font-bold text-slate-900">Sign In</h1>
    <p class="mt-1 text-sm text-slate-600">Access your customer wallet or factory admin portal.</p>

    <?php if ($error): ?>
        <div class="mt-4 p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="" class="mt-6 space-y-4">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <?php if ($isSafeNext($next)): ?>
            <input type="hidden" name="next" value="<?= e($next) ?>">
        <?php endif; ?>

        <div>
            <label for="email" class="block text-sm font-medium text-slate-700 mb-1">Email Address</label>
            <input
                type="email"
                id="email"
                name="email"
                value="<?= e($email) ?>"
                required
                class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                placeholder="you@example.com"
            >
        </div>

        <div>
            <label for="password" class="block text-sm font-medium text-slate-700 mb-1">Password</label>
            <input
                type="password"
                id="password"
                name="password"
                required
                class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
                placeholder="••••••••"
            >
        </div>

        <button type="submit" class="w-full py-2.5 px-4 rounded-lg bg-indigo-600 text-white font-semibold text-sm hover:bg-indigo-700 transition">
            Sign In
        </button>
    </form>

    <p class="mt-6 text-center text-sm text-slate-600">
        New customer?
        <a href="<?= e(app_url('register.php')) ?>" class="text-indigo-600 font-semibold hover:underline">Create an account</a>
    </p>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>