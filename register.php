<?php
/**
 * User Registration (Customer & Service Partner)
 * Pixel-Perfect Premium Implementation matching Design System
 * HomeServices Booking Marketplace
 */

require_once __DIR__ . '/config/config.php';
require_once INCLUDES_PATH . '/location_db_setup.php';

if (isLoggedIn()) {
    redirect('');
}

ensureLocationsTableExists();

$pageTitle = 'Sign Up - HomeServices';
$selectedRole = ($_GET['role'] ?? 'customer') === 'provider' ? 'provider' : 'customer';

$errors = [];
$formData = [
    'name' => '',
    'email' => '',
    'phone' => '',
    'role' => $selectedRole,
    'business_name' => '',
    'category_id' => '',
    'experience_years' => '2',
    'city' => 'Delhi',
    'service_areas' => ''
];

// Fetch categories for Partner onboarding dropdown
$categories = [];
try {
    $db = getDB();
    $stmtCats = $db->query("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY sort_order ASC");
    $categories = $stmtCats->fetchAll();
} catch (Throwable $e) {
    $categories = [];
}

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfOrDie();

    $role = ($_POST['role'] ?? 'customer') === 'provider' ? 'provider' : 'customer';
    $formData['role'] = $role;
    $formData['name'] = sanitizeInput($_POST['name'] ?? '');
    $formData['email'] = sanitizeInput($_POST['email'] ?? '');
    $formData['phone'] = sanitizeInput($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $passwordConfirm = $_POST['password_confirm'] ?? '';

    if ($role === 'provider') {
        $formData['business_name'] = sanitizeInput($_POST['business_name'] ?? '');
        $formData['category_id'] = sanitizeInput($_POST['category_id'] ?? '');
        $formData['experience_years'] = sanitizeInput($_POST['experience_years'] ?? '1');
        $formData['city'] = sanitizeInput($_POST['city'] ?? 'Delhi');
        $formData['service_areas'] = sanitizeInput($_POST['service_areas'] ?? '');
    }

    // Validations
    if (empty($formData['name'])) {
        $errors['name'] = 'Full name is required.';
    }

    if (empty($formData['email'])) {
        $errors['email'] = 'Email address is required.';
    } elseif (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    if (empty($formData['phone'])) {
        $errors['phone'] = 'Phone number is required.';
    } elseif (!preg_match('/^[0-9+\s()-]{7,20}$/', $formData['phone'])) {
        $errors['phone'] = 'Please enter a valid phone number.';
    }

    if (strlen($password) < 6) {
        $errors['password'] = 'Password must be at least 6 characters.';
    }

    if ($password !== $passwordConfirm) {
        $errors['password_confirm'] = 'Passwords do not match.';
    }

    if ($role === 'provider') {
        $expVal = (int)$formData['experience_years'];
        if ($expVal < 0 || $expVal > 60) {
            $formData['experience_years'] = '1';
        }
        if (empty($formData['business_name'])) {
            $errors['business_name'] = 'Business or trade name is required.';
        }
        if (empty($formData['category_id'])) {
            $errors['category_id'] = 'Please choose your primary skill category.';
        }
    }

    // Database check and insertion
    if (empty($errors)) {
        try {
            $db = getDB();

            // Check if email already registered
            $stmtCheck = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
            $stmtCheck->execute([$formData['email']]);
            if ($stmtCheck->fetch()) {
                $errors['email'] = 'This email is already registered. Please sign in instead.';
            } else {
                $db->beginTransaction();

                $passwordHash = password_hash($password, PASSWORD_BCRYPT);
                $status = ($role === 'provider') ? 'pending' : 'active';

                // Insert User Record
                $stmtUser = $db->prepare("
                    INSERT INTO users (name, email, password, phone, role, status, email_verified_at, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
                ");
                $stmtUser->execute([
                    $formData['name'],
                    $formData['email'],
                    $passwordHash,
                    $formData['phone'],
                    $role,
                    $status
                ]);
                $newUserId = (int)$db->lastInsertId();

                // If Provider, insert profile with resolved coordinates & starter service listing
                if ($role === 'provider') {
                    $provCity = $formData['city'] ?: 'Delhi';
                    $provAreas = $formData['service_areas'] ?: $provCity;
                    $coords = resolveProviderCoordinates($db, $provCity, $provAreas);

                    $stmtProfile = $db->prepare("
                        INSERT INTO provider_profiles (
                            user_id, category_id, business_name, experience_years, 
                            city, postal_code, latitude, longitude, service_areas, is_approved, created_at
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, NOW())
                    ");
                    $stmtProfile->execute([
                        $newUserId,
                        !empty($formData['category_id']) ? (int)$formData['category_id'] : null,
                        $formData['business_name'],
                        (int)$formData['experience_years'],
                        $provCity,
                        $coords['pincode'],
                        $coords['lat'],
                        $coords['lng'],
                        $provAreas
                    ]);

                    // Create starter active service package so it is live as soon as Admin approves
                    ensureProviderStarterService($db, $newUserId);

                    // Alert all Admins of new pending partner application
                    $adminIds = $db->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll(PDO::FETCH_COLUMN);
                    foreach ($adminIds as $adminId) {
                        createNotification(
                            $db,
                            (int)$adminId,
                            'New Partner Application',
                            "Partner {$formData['business_name']} ({$formData['name']}) has registered and is pending approval.",
                            'admin/providers.php'
                        );
                    }
                }

                $db->commit();

                // Auto-login customer, redirect provider to login with message
                if ($role === 'customer') {
                    $stmtFetch = $db->prepare("SELECT * FROM users WHERE id = ?");
                    $stmtFetch->execute([$newUserId]);
                    $newUser = $stmtFetch->fetch();
                    loginUser($newUser);

                    setFlash('success', 'Welcome to HomeServices! Your account has been created successfully.');
                    redirect('customer/dashboard.php');
                } else {
                    setFlash('success', 'Partner application submitted! Once an Admin approves your account in the Admin Panel, your service will appear live to customers.');
                    redirect('login.php');
                }
            }
        } catch (Throwable $e) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            $errors['general'] = safeExceptionMessage($e, 'Register', 'Registration could not be completed. Please try again.');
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
<body class="register-screen-wrapper">

<div class="container py-3 py-lg-4">
    <div class="row align-items-lg-start align-items-center g-4 justify-content-between">
        
        <!-- ============================================================
             LEFT COLUMN: BRANDING, HEADLINE, VALUE PROPOSITION
             ============================================================ -->
        <div class="col-lg-5 register-left-brand-col sticky-lg-top pt-lg-3" style="top: 2rem;">
            <!-- Brand Logo -->
            <a href="<?= url('') ?>" class="brand-logo-container text-decoration-none mb-4 d-inline-flex">
                <div class="brand-house-icon">
                    <i class="bi bi-house-door-fill"></i>
                </div>
                <div class="brand-text-block">
                    <span class="brand-main-name">HomeServices</span>
                    <span class="brand-main-tagline">Book &bull; Relax &bull; Get It Done</span>
                </div>
            </a>

            <!-- Main Heading matching Login Style -->
            <h1 class="register-main-headline">
                Join India's Most<br>
                Trusted Platform for<br>
                <span class="teal-text">Home Services</span>
            </h1>

            <!-- Description -->
            <p class="register-lead-text">
                Create an account in 60 seconds to book background-verified experts or register your business as a certified service partner.
            </p>

            <!-- 3 Circular Trust Badges matching Login -->
            <div class="d-flex align-items-center gap-4 mb-4">
                <div class="register-badge-item">
                    <div class="register-badge-circle">
                        <i class="bi bi-shield-check"></i>
                    </div>
                    <span class="register-badge-caption">100% Free Signup</span>
                </div>

                <div class="register-badge-item">
                    <div class="register-badge-circle">
                        <i class="bi bi-stars"></i>
                    </div>
                    <span class="register-badge-caption">Verified Pros</span>
                </div>

                <div class="register-badge-item">
                    <div class="register-badge-circle">
                        <i class="bi bi-lock-fill"></i>
                    </div>
                    <span class="register-badge-caption">Data Protected</span>
                </div>
            </div>

            <!-- Bottom Note: Better Home. Happier You. -->
            <div class="register-bottom-wave-note">
                <i class="bi bi-houses fs-2 text-teal" style="color: var(--hs-primary);"></i>
                <span class="register-handwritten-script">Better Home. Happier You.</span>
            </div>
        </div>

        <!-- ============================================================
             RIGHT COLUMN: FLOATING SIGN UP CARD
             ============================================================ -->
        <div class="col-lg-6 col-xl-6">
            <div class="register-card-floating">
                <!-- Top Center Green Icon -->
                <div class="register-card-top-icon">
                    <i class="bi bi-person-plus-fill"></i>
                </div>

                <!-- Heading & Subtitle -->
                <h2 class="register-card-title">Create Account</h2>
                <p class="register-card-subtitle">Sign up as a customer or service partner</p>

                <!-- Interactive Role Switcher Pill Bar -->
                <div class="role-pill-switch-box">
                    <button type="button" class="role-pill-btn <?= ($formData['role'] === 'customer') ? 'active' : '' ?>" id="roleBtnCustomer">
                        <i class="bi bi-person-fill"></i> I'm a Customer
                    </button>
                    <button type="button" class="role-pill-btn <?= ($formData['role'] === 'provider') ? 'active' : '' ?>" id="roleBtnProvider">
                        <i class="bi bi-briefcase-fill"></i> Service Partner
                    </button>
                </div>

                <!-- General Errors -->
                <?php if (!empty($errors['general'])): ?>
                    <div class="alert alert-danger small py-2 px-3 mb-3 rounded-3" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= e($errors['general']) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?= url('register.php') ?>" id="registrationForm" novalidate>
                    <?= csrfField() ?>
                    <input type="hidden" name="role" id="roleInput" value="<?= e($formData['role']) ?>">

                    <!-- Full Name Field -->
                    <div class="mb-3">
                        <label class="register-form-label" for="regName">
                            <i class="bi bi-person"></i> Full Name *
                        </label>
                        <input type="text" name="name" id="regName" 
                               class="form-control register-input-box <?= isset($errors['name']) ? 'is-invalid' : '' ?>" 
                               placeholder="e.g. Rahul Sharma" 
                               value="<?= e($formData['name']) ?>" required autofocus>
                        <?php if (isset($errors['name'])): ?>
                            <div class="invalid-feedback"><?= e($errors['name']) ?></div>
                        <?php endif; ?>
                    </div>

                    <!-- Email & Phone Fields Row -->
                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="register-form-label" for="regEmail">
                                <i class="bi bi-envelope"></i> Email Address *
                            </label>
                            <input type="email" name="email" id="regEmail" 
                                   class="form-control register-input-box <?= isset($errors['email']) ? 'is-invalid' : '' ?>" 
                                   placeholder="name@example.com" 
                                   value="<?= e($formData['email']) ?>" required>
                            <?php if (isset($errors['email'])): ?>
                                <div class="invalid-feedback"><?= e($errors['email']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="col-sm-6">
                            <label class="register-form-label" for="regPhone">
                                <i class="bi bi-telephone"></i> Phone Number *
                            </label>
                            <input type="tel" name="phone" id="regPhone" 
                                   class="form-control register-input-box <?= isset($errors['phone']) ? 'is-invalid' : '' ?>" 
                                   placeholder="+91 98765 43210" 
                                   value="<?= e($formData['phone']) ?>" required>
                            <?php if (isset($errors['phone'])): ?>
                                <div class="invalid-feedback"><?= e($errors['phone']) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Dynamic Service Partner Onboarding Fields -->
                    <div id="providerFieldsBox" class="provider-box-highlight <?= ($formData['role'] === 'provider') ? '' : 'd-none' ?>">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <i class="bi bi-briefcase-fill text-teal" style="color: var(--hs-primary);"></i>
                            <span class="fw-bold small text-dark">Business Profile Details</span>
                        </div>

                        <div class="mb-2">
                            <label class="register-form-label mb-1" for="businessName">
                                Business / Trade Name *
                            </label>
                            <input type="text" name="business_name" id="businessName" 
                                   class="form-control register-input-box <?= isset($errors['business_name']) ? 'is-invalid' : '' ?>" 
                                   placeholder="e.g. SparkPro Electricals & Repair" 
                                   value="<?= e($formData['business_name']) ?>">
                            <?php if (isset($errors['business_name'])): ?>
                                <div class="invalid-feedback"><?= e($errors['business_name']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="row g-2">
                            <div class="col-sm-7">
                                <label class="register-form-label mb-1" for="categorySelect">
                                    Primary Category *
                                </label>
                                <select name="category_id" id="categorySelect" class="form-select register-input-box <?= isset($errors['category_id']) ? 'is-invalid' : '' ?>">
                                    <option value="">Choose Skill Category...</option>
                                    <?php foreach ($categories as $c): ?>
                                        <option value="<?= $c['id'] ?>" <?= ($formData['category_id'] == $c['id']) ? 'selected' : '' ?>>
                                            <?= e($c['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($errors['category_id'])): ?>
                                    <div class="invalid-feedback"><?= e($errors['category_id']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="col-sm-5">
                                <label class="register-form-label mb-1" for="expYears">
                                    Experience (Yrs)
                                </label>
                                <input type="number" name="experience_years" id="expYears" 
                                       class="form-control register-input-box" min="1" max="50" 
                                       value="<?= e($formData['experience_years']) ?>">
                            </div>
                        </div>

                        <div class="row g-2 mt-2">
                            <div class="col-sm-5">
                                <label class="register-form-label mb-1" for="provCity">Operating City *</label>
                                <input type="text" name="city" id="provCity" 
                                       class="form-control register-input-box" 
                                       placeholder="e.g. Delhi, Mumbai" 
                                       value="<?= e($formData['city'] ?? 'Delhi') ?>">
                            </div>
                            <div class="col-sm-7">
                                <label class="register-form-label mb-1" for="serviceAreas">Service Localities / PIN Codes</label>
                                <input type="text" name="service_areas" id="serviceAreas" 
                                       class="form-control register-input-box" 
                                       placeholder="e.g. Connaught Place, South Delhi, 110001" 
                                       value="<?= e($formData['service_areas'] ?? '') ?>">
                            </div>
                        </div>
                    </div>

                    <!-- Passwords Row -->
                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label class="register-form-label" for="regPassword">
                                <i class="bi bi-lock"></i> Password *
                            </label>
                            <input type="password" name="password" id="regPassword" 
                                   class="form-control register-input-box <?= isset($errors['password']) ? 'is-invalid' : '' ?>" 
                                   placeholder="Min. 6 chars" required>
                            <?php if (isset($errors['password'])): ?>
                                <div class="invalid-feedback"><?= e($errors['password']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="col-sm-6">
                            <label class="register-form-label" for="regPasswordConfirm">
                                <i class="bi bi-lock-fill"></i> Confirm *
                            </label>
                            <input type="password" name="password_confirm" id="regPasswordConfirm" 
                                   class="form-control register-input-box <?= isset($errors['password_confirm']) ? 'is-invalid' : '' ?>" 
                                   placeholder="Repeat password" required>
                            <?php if (isset($errors['password_confirm'])): ?>
                                <div class="invalid-feedback"><?= e($errors['password_confirm']) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Terms Agreement -->
                    <div class="form-check mb-4">
                        <input class="form-check-input" type="checkbox" id="termsAgree" required checked>
                        <label class="form-check-label small fw-semibold text-muted" for="termsAgree">
                            I agree to the <a href="#" class="text-teal" style="color: var(--hs-primary);">Terms of Service</a> and <a href="#" class="text-teal" style="color: var(--hs-primary);">Privacy Policy</a>.
                        </label>
                    </div>

                    <!-- Submit Button -->
                    <button type="submit" class="btn btn-register-submit-pill" id="submitBtnText">
                        <i class="bi bi-arrow-right"></i> 
                        <?= ($formData['role'] === 'provider') ? 'Submit Partner Application' : 'Create Customer Account' ?>
                    </button>
                </form>

                <!-- OR Divider -->
                <div class="register-or-divider">OR</div>

                <!-- Sign In Link -->
                <div class="text-center small">
                    <span class="text-muted">Already have an account?</span>
                    <a href="<?= url('login.php') ?>" class="fw-bold ms-1" style="color: var(--hs-primary);">Sign In</a>
                </div>

                <!-- Security Protection Banner -->
                <div class="register-protected-banner">
                    <i class="bi bi-shield-check fs-5 text-teal" style="color: var(--hs-primary);"></i>
                    <span>Your account and personal information are strictly protected.</span>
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
    const roleInput = document.getElementById('roleInput');
    const btnCustomer = document.getElementById('roleBtnCustomer');
    const btnProvider = document.getElementById('roleBtnProvider');
    const providerFieldsBox = document.getElementById('providerFieldsBox');
    const submitBtn = document.getElementById('submitBtnText');

    function setRole(role) {
        roleInput.value = role;
        if (role === 'provider') {
            btnProvider.classList.add('active');
            btnCustomer.classList.remove('active');
            providerFieldsBox.classList.remove('d-none');
            submitBtn.innerHTML = '<i class="bi bi-arrow-right"></i> Submit Partner Application';
        } else {
            btnCustomer.classList.add('active');
            btnProvider.classList.remove('active');
            providerFieldsBox.classList.add('d-none');
            submitBtn.innerHTML = '<i class="bi bi-arrow-right"></i> Create Customer Account';
        }
    }

    btnCustomer.addEventListener('click', function() { setRole('customer'); });
    btnProvider.addEventListener('click', function() { setRole('provider'); });
});
</script>
</body>
</html>
