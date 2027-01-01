<?php
/**
 * User Login (Customer, Provider, Admin)
 * Pixel-Perfect Implementation matching Reference Image
 * HomeServices Booking Marketplace
 */

require_once __DIR__ . '/config/config.php';

// If already logged in, redirect to respective dashboard
if (isLoggedIn()) {
    $role = currentUserRole();
    if ($role === ROLE_ADMIN) {
        redirect('admin/dashboard.php');
    } elseif ($role === ROLE_PROVIDER) {
        redirect('provider/dashboard.php');
    } else {
        redirect('customer/dashboard.php');
    }
}

$pageTitle = 'Login - HomeServices';
$errors = [];
$email = '';

// Handle POST Login Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfOrDie();

    $email = sanitizeInput($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Validation
    if (empty($email)) {
        $errors['email'] = 'Please enter your email address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    if (empty($password)) {
        $errors['password'] = 'Please enter your password.';
    }

    // Authenticate with Database
    if (empty($errors)) {
        try {
            $db = getDB();
            $stmt = $db->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                if ($user['status'] === 'suspended') {
                    $errors['general'] = 'Your account has been suspended by administration. Please contact support.';
                } else {
                    loginUser($user);

                    $redirectUrl = $_SESSION['redirect_after_login'] ?? null;
                    unset($_SESSION['redirect_after_login']);

                    setFlash('success', 'Welcome back, ' . $user['name'] . '!');

                    if ($redirectUrl) {
                        redirect($redirectUrl);
                    }

                    if ($user['role'] === ROLE_ADMIN) {
                        redirect('admin/dashboard.php');
                    } elseif ($user['role'] === ROLE_PROVIDER) {
                        redirect('provider/dashboard.php');
                    } else {
                        redirect('customer/dashboard.php');
                    }
                }
            } else {
                $errors['general'] = 'Invalid email or password. Please try again.';
            }
        } catch (Throwable $e) {
            $errors['general'] = 'Database connection error. Please run the installer.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <!-- Google Fonts: Playfair Display, Inter & Caveat -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Caveat:wght@600;700&family=Inter:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,600;0,700;1,600&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- Custom Design System CSS -->
    <link rel="stylesheet" href="<?= asset('css/style.css') ?>">
</head>
<body class="login-screen-wrapper">

<div class="container py-3">
    <div class="row align-items-center g-4 justify-content-between">
        
        <!-- ============================================================
             LEFT COLUMN: BRANDING, HEADLINE, BADGES & TECHNICIAN VISUAL
             ============================================================ -->
        <div class="col-lg-6 login-left-brand-col">
            <!-- Brand Logo matching Reference -->
            <a href="<?= url('') ?>" class="brand-logo-container text-decoration-none mb-4 d-inline-flex">
                <div class="brand-house-icon">
                    <i class="bi bi-house-door-fill"></i>
                </div>
                <div class="brand-text-block">
                    <span class="brand-main-name">HomeServices</span>
                    <span class="brand-main-tagline">Book &bull; Relax &bull; Get It Done</span>
                </div>
            </a>

            <!-- Main Heading matching Reference -->
            <h1 class="login-main-headline">
                Welcome to<br>
                Hassle-Free<br>
                <span class="teal-text">Home Services</span>
            </h1>

            <!-- Description -->
            <p class="login-lead-text">
                Connect with trusted professionals and get your home services done effortlessly.
            </p>

            <!-- 3 Circular Trust Badges matching Reference -->
            <div class="d-flex align-items-center gap-4 mb-4">
                <!-- Badge 1: Verified Professionals -->
                <div class="login-badge-item">
                    <div class="login-badge-circle">
                        <i class="bi bi-shield-check"></i>
                    </div>
                    <span class="login-badge-caption">Verified Professionals</span>
                </div>

                <!-- Badge 2: Easy Online Booking -->
                <div class="login-badge-item">
                    <div class="login-badge-circle">
                        <i class="bi bi-lightning-charge-fill"></i>
                    </div>
                    <span class="login-badge-caption">Easy Online Booking</span>
                </div>

                <!-- Badge 3: Trusted Local Services -->
                <div class="login-badge-item">
                    <div class="login-badge-circle">
                        <i class="bi bi-headset"></i>
                    </div>
                    <span class="login-badge-caption">Trusted Local Services</span>
                </div>
            </div>

            <!-- Bottom Note: Better Home. Happier You. -->
            <div class="login-bottom-wave-note">
                <i class="bi bi-houses fs-2 text-teal" style="color: var(--hs-primary);"></i>
                <span class="login-handwritten-script">Better Home. Happier You.</span>
            </div>
        </div>

        <!-- ============================================================
             RIGHT COLUMN: FLOATING LOGIN CARD
             ============================================================ -->
        <div class="col-lg-5">
            <div class="login-card-floating">
                <!-- Top Center Green House Icon -->
                <div class="login-card-top-icon">
                    <i class="bi bi-house-fill"></i>
                </div>

                <!-- Heading & Subtitle -->
                <h2 class="login-card-title">Welcome Back</h2>
                <p class="login-card-subtitle">Sign in to your HomeServices account</p>

                <!-- Flash / General Errors -->
                <?php if (!empty($errors['general'])): ?>
                    <div class="alert alert-danger small py-2 px-3 mb-3 rounded-3" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= e($errors['general']) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?= url('login.php') ?>" novalidate>
                    <?= csrfField() ?>

                    <!-- Email Address Field -->
                    <div class="mb-3">
                        <label class="login-form-label" for="loginEmail">
                            <i class="bi bi-envelope"></i> Email Address
                        </label>
                        <input type="email" name="email" id="loginEmail" 
                               class="form-control login-input-box <?= isset($errors['email']) ? 'is-invalid' : '' ?>" 
                               placeholder="Enter your email address" 
                               value="<?= e($email) ?>" required autofocus>
                        <?php if (isset($errors['email'])): ?>
                            <div class="invalid-feedback"><?= e($errors['email']) ?></div>
                        <?php endif; ?>
                    </div>

                    <!-- Password Field -->
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="login-form-label mb-0" for="loginPassword">
                                <i class="bi bi-lock"></i> Password
                            </label>
                            <a href="#" class="small fw-semibold" style="color: var(--hs-primary); font-size: 0.82rem;">Forgot Password?</a>
                        </div>
                        <div class="input-group">
                            <input type="password" name="password" id="loginPassword" 
                                   class="form-control login-input-box border-end-0 <?= isset($errors['password']) ? 'is-invalid' : '' ?>" 
                                   placeholder="Enter your password" required>
                            <button class="btn btn-outline-secondary border border-start-0 text-muted toggle-password-btn" 
                                    type="button" data-target="loginPassword" style="border-radius: 0 12px 12px 0;">
                                <i class="bi bi-eye-slash"></i>
                            </button>
                            <?php if (isset($errors['password'])): ?>
                                <div class="invalid-feedback"><?= e($errors['password']) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Remember Me Checkbox -->
                    <div class="form-check mb-4">
                        <input class="form-check-input" type="checkbox" name="remember" id="rememberMe">
                        <label class="form-check-label small fw-semibold text-muted" for="rememberMe">
                            Remember Me
                        </label>
                    </div>

                    <!-- Submit Button with Arrow -->
                    <button type="submit" class="btn btn-login-submit-pill">
                        <i class="bi bi-box-arrow-in-right"></i> Sign In to Account
                    </button>
                </form>

                <!-- OR Divider -->
                <div class="login-or-divider">OR</div>

                <!-- Sign Up Link -->
                <div class="text-center small">
                    <span class="text-muted">Don't have an account yet?</span>
                    <a href="<?= url('register.php') ?>" class="fw-bold ms-1" style="color: var(--hs-primary);">Sign Up</a>
                </div>

                <!-- Security Guarantee Banner -->
                <div class="login-protected-banner">
                    <i class="bi bi-shield-check fs-5 text-teal" style="color: var(--hs-primary);"></i>
                    <span>Your account and personal information are protected.</span>
                </div>

                <!-- Quick Test Autofill Bar (For Local Laragon Testing) -->
                <div class="quick-test-bar">
                    <div class="d-flex align-items-center justify-content-between mb-1">
                        <span class="fw-bold text-dark" style="font-size: 0.75rem;"><i class="bi bi-lightning-fill text-warning me-1"></i> Quick Test Autofill</span>
                        <span class="badge bg-secondary-subtle text-secondary" style="font-size: 0.65rem;">Demo</span>
                    </div>
                    <div class="d-flex gap-1 flex-wrap">
                        <button type="button" class="btn btn-light border btn-sm py-0 px-2 text-dark small demo-fill-btn" 
                                data-email="admin@homeservices.test" data-pass="Admin@123" style="font-size: 0.72rem;">
                            👑 Admin
                        </button>
                        <button type="button" class="btn btn-light border btn-sm py-0 px-2 text-dark small demo-fill-btn" 
                                data-email="rajesh.electric@example.com" data-pass="Provider@123" style="font-size: 0.72rem;">
                            🛠️ Provider
                        </button>
                        <button type="button" class="btn btn-light border btn-sm py-0 px-2 text-dark small demo-fill-btn" 
                                data-email="rahul.customer@example.com" data-pass="Customer@123" style="font-size: 0.72rem;">
                            👤 Customer
                        </button>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<!-- Bootstrap 5 JavaScript Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<!-- Client Interactive Script -->
<script src="<?= asset('js/script.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Quick Demo Autofill Handler
    document.querySelectorAll('.demo-fill-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('loginEmail').value = this.getAttribute('data-email');
            document.getElementById('loginPassword').value = this.getAttribute('data-pass');
        });
    });
});
</script>
</body>
</html>
