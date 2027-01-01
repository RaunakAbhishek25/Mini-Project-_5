<?php
/**
 * Automated Database Installer & Seeder
 * HomeServices Booking Marketplace
 * 
 * Can be run via Web Browser or Command Line:
 * Web: http://homeservices.test/database/install.php
 * CLI: php database/install.php
 */

require_once __DIR__ . '/../config/config.php';

$isCli = (php_sapi_name() === 'cli');
$isLocalRequest = $isCli || in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
$alreadyInstalled = false;

if (!$isCli) {
    if (!$isLocalRequest) {
        http_response_code(403);
        die('Database installer can only be run from localhost or CLI.');
    }
    try {
        $chkDb = getDB();
        $alreadyInstalled = ((int)$chkDb->query("SELECT COUNT(*) FROM users")->fetchColumn()) > 0;
    } catch (Throwable $ignored) {
        $alreadyInstalled = false;
    }
}

$action = ($_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['action'] ?? null) : null) ?? ($isCli ? 'install' : null);
$results = [];
$installed = false;
$error = null;

// Handle Installation Execution
if ($action === 'install') {
    if (!$isCli) {
        verifyCsrfOrDie();
        if ($alreadyInstalled && !hasRole(ROLE_ADMIN)) {
            http_response_code(403);
            die('Database is already installed. Only an authenticated Super Admin can re-run the installer.');
        }
    }
    try {
        // Step 1: Connect to MySQL Server without DB
        $results[] = ['step' => 'MySQL Connection', 'status' => 'Testing connection to ' . DB_HOST . ':' . DB_PORT];
        $serverPdo = Database::getServerConnection();
        $results[count($results) - 1]['status'] = 'Connected successfully to MySQL server.';
        $results[count($results) - 1]['success'] = true;

        // Step 2: Create Database if not exists
        $results[] = ['step' => 'Database Creation', 'status' => 'Creating `' . DB_NAME . '` database...'];
        $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET " . DB_CHARSET . " COLLATE " . DB_CHARSET . "_unicode_ci;");
        $results[count($results) - 1]['status'] = 'Database `' . DB_NAME . '` ready.';
        $results[count($results) - 1]['success'] = true;

        // Step 3: Connect to specific Database
        $pdo = Database::getConnection();

        // Step 4: Read schema.sql
        $schemaFile = __DIR__ . '/schema.sql';
        if (!file_exists($schemaFile)) {
            throw new Exception("Schema file not found at " . $schemaFile);
        }
        $sql = file_get_contents($schemaFile);

        // Step 5: Execute SQL schema
        $results[] = ['step' => 'Table Creation & Seeding', 'status' => 'Importing tables and demo records...'];
        $pdo->exec($sql);

        // Also run locations_seed.sql if exists
        $locationsSeed = __DIR__ . '/locations_seed.sql';
        if (file_exists($locationsSeed)) {
            $locSql = file_get_contents($locationsSeed);
            $pdo->exec($locSql);
        }

        $results[count($results) - 1]['status'] = 'Tables, foreign keys, Indian locations and demo data imported successfully.';
        $results[count($results) - 1]['success'] = true;

        // Step 6: Verify Record Counts
        $counts = [
            'users' => $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn(),
            'categories' => $pdo->query("SELECT COUNT(*) FROM categories")->fetchColumn(),
            'services' => $pdo->query("SELECT COUNT(*) FROM services")->fetchColumn(),
            'bookings' => $pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn(),
            'reviews' => $pdo->query("SELECT COUNT(*) FROM reviews")->fetchColumn(),
            'locations' => $pdo->query("SELECT COUNT(*) FROM locations")->fetchColumn(),
        ];

        $results[] = [
            'step' => 'Data Verification',
            'status' => sprintf(
                "Verified: %d Users, %d Categories, %d Services, %d Locations, %d Bookings, %d Reviews.",
                $counts['users'],
                $counts['categories'],
                $counts['services'],
                $counts['locations'],
                $counts['bookings'],
                $counts['reviews']
            ),
            'success' => true
        ];

        $installed = true;

    } catch (Throwable $e) {
        $error = $e->getMessage();
        $results[] = [
            'step' => 'Installation Failed',
            'status' => $e->getMessage(),
            'success' => false
        ];
    }
}

// If CLI execution, output and exit
if ($isCli) {
    echo "==========================================\n";
    echo " HomeServices - Local Database Installer\n";
    echo "==========================================\n\n";
    foreach ($results as $res) {
        $statusMark = $res['success'] ? '[OK] ' : '[FAIL] ';
        echo $statusMark . $res['step'] . ": " . $res['status'] . "\n";
    }
    if ($installed) {
        echo "\nDatabase installed and seeded successfully!\n";
        echo "Default Admin: admin@homeservices.test | Password: Admin@123\n";
        echo "Customer:      rahul.customer@example.com | Password: Customer@123\n";
        echo "Provider:      rajesh.electric@example.com | Password: Provider@123\n";
        exit(0);
    } else {
        echo "\nInstallation failed. Check your MySQL server in Laragon.\n";
        exit(1);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Setup & Seeder - HomeServices</title>
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        :root {
            --hs-primary: #0f766e;
            --hs-primary-dark: #134e4a;
            --hs-primary-light: #ccfbf1;
            --hs-accent: #0d9488;
        }
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: #f8fafc;
            color: #1e293b;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 1rem;
        }
        .setup-card {
            background: #ffffff;
            border-radius: 1.25rem;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.05), 0 8px 10px -6px rgba(0, 0, 0, 0.03);
            border: 1px solid #e2e8f0;
            max-width: 760px;
            width: 100%;
            overflow: hidden;
        }
        .setup-header {
            background: linear-gradient(135deg, var(--hs-primary-dark) 0%, var(--hs-primary) 100%);
            padding: 2.25rem 2rem;
            color: #ffffff;
        }
        .step-pill {
            display: inline-flex;
            align-items: center;
            padding: 0.35rem 0.85rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            background: rgba(255, 255, 255, 0.15);
            margin-bottom: 0.75rem;
        }
        .btn-brand {
            background-color: var(--hs-primary);
            color: #ffffff;
            font-weight: 600;
            padding: 0.75rem 1.75rem;
            border-radius: 0.75rem;
            border: none;
            transition: all 0.2s ease;
        }
        .btn-brand:hover {
            background-color: var(--hs-primary-dark);
            color: #ffffff;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(15, 118, 110, 0.25);
        }
        .cred-box {
            background: #f1f5f9;
            border-radius: 0.75rem;
            padding: 1rem;
            border-left: 4px solid var(--hs-accent);
        }
    </style>
</head>
<body>

<div class="setup-card">
    <div class="setup-header text-center">
        <span class="step-pill"><i class="bi bi-database me-1"></i> System Installation</span>
        <h2 class="fw-bold mb-1">HomeServices Marketplace</h2>
        <p class="mb-0 text-white-50">Database Schema & Demo Data Setup for Laragon</p>
    </div>

    <div class="p-4 p-md-5">
        <?php if (!$action): ?>
            <div class="mb-4">
                <h5 class="fw-bold text-dark mb-2">Ready to Install Database</h5>
                <p class="text-secondary small">
                    This setup script will automatically connect to your Laragon MySQL server, create the 
                    <code><?= e(DB_NAME) ?></code> database, generate all 10 relational tables, and seed ready-to-test 
                    demo data (Admin, Providers, Customers, Categories, Services, and Bookings).
                </p>

                <div class="bg-light rounded-3 p-3 mb-4 border">
                    <div class="row g-2 small">
                        <div class="col-sm-6">
                            <span class="text-muted">Target Host:</span>
                            <span class="fw-semibold text-dark"><?= e(DB_HOST) ?>:<?= e(DB_PORT) ?></span>
                        </div>
                        <div class="col-sm-6">
                            <span class="text-muted">Target DB:</span>
                            <span class="fw-semibold text-dark"><?= e(DB_NAME) ?></span>
                        </div>
                        <div class="col-sm-6">
                            <span class="text-muted">Target User:</span>
                            <span class="fw-semibold text-dark"><?= e(DB_USER) ?></span>
                        </div>
                        <div class="col-sm-6">
                            <span class="text-muted">PHP Version:</span>
                            <span class="fw-semibold text-dark"><?= phpversion() ?></span>
                        </div>
                    </div>
                </div>

                <div class="alert alert-info d-flex align-items-center small" role="alert">
                    <i class="bi bi-info-circle-fill me-2 fs-5 flex-shrink-0"></i>
                    <div>
                        <strong>Laragon Notice:</strong> Make sure MySQL service is started in your Laragon control panel before proceeding.
                    </div>
                </div>

                <form method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="install">
                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-brand py-3 fs-6">
                            <i class="bi bi-play-circle-fill me-2"></i> Run Database Setup & Seed Demo Data
                        </button>
                    </div>
                </form>
            </div>
        <?php else: ?>
            <?php if ($installed): ?>
                <div class="text-center mb-4">
                    <div class="rounded-circle bg-success-subtle text-success d-inline-flex p-3 mb-3">
                        <i class="bi bi-check-circle-fill fs-1"></i>
                    </div>
                    <h4 class="fw-bold text-success mb-1">Database Configured Successfully!</h4>
                    <p class="text-muted small">All tables, constraints and initial demo records have been populated.</p>
                </div>

                <div class="mb-4">
                    <h6 class="fw-bold mb-3 text-dark"><i class="bi bi-key-fill text-primary me-2"></i> Ready-to-Test Credentials</h6>
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm align-middle small mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Role</th>
                                    <th>Email</th>
                                    <th>Password</th>
                                    <th>Details</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><span class="badge bg-danger">Admin</span></td>
                                    <td><code>admin@homeservices.test</code></td>
                                    <td><code>Admin@123</code></td>
                                    <td>Full marketplace dashboard & provider approvals</td>
                                </tr>
                                <tr>
                                    <td><span class="badge bg-success">Provider</span></td>
                                    <td><code>rajesh.electric@example.com</code></td>
                                    <td><code>Provider@123</code></td>
                                    <td>SparkPro Electricians (Approved)</td>
                                </tr>
                                <tr>
                                    <td><span class="badge bg-warning text-dark">Provider</span></td>
                                    <td><code>vikram.carpenter@example.com</code></td>
                                    <td><code>Provider@123</code></td>
                                    <td>Urban Woodcraft (Pending Approval test)</td>
                                </tr>
                                <tr>
                                    <td><span class="badge bg-primary">Customer</span></td>
                                    <td><code>rahul.customer@example.com</code></td>
                                    <td><code>Customer@123</code></td>
                                    <td>Rahul Mehta (Has active & past bookings)</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="d-flex flex-wrap gap-2 justify-content-center pt-2">
                    <a href="<?= url('') ?>" class="btn btn-brand">
                        <i class="bi bi-house-door me-1"></i> Visit Homepage
                    </a>
                    <a href="<?= url('login.php') ?>" class="btn btn-outline-secondary">
                        <i class="bi bi-box-arrow-in-right me-1"></i> Go to Sign In
                    </a>
                </div>

            <?php else: ?>
                <div class="text-center mb-4">
                    <div class="rounded-circle bg-danger-subtle text-danger d-inline-flex p-3 mb-3">
                        <i class="bi bi-exclamation-triangle-fill fs-1"></i>
                    </div>
                    <h4 class="fw-bold text-danger mb-1">Database Setup Error</h4>
                    <p class="text-muted small"><?= e($error) ?></p>
                </div>

                <div class="alert alert-warning small">
                    <strong>Troubleshooting Checklist:</strong>
                    <ul class="mb-0 mt-2 ps-3">
                        <li>Ensure <strong>Laragon</strong> is running and the <strong>MySQL</strong> service is started (green icon).</li>
                        <li>Check if your MySQL port is default <code>3306</code>. If changed in Laragon, edit <code>config/database.php</code>.</li>
                        <li>Verify that user <code>root</code> has access without a password or set <code>DB_PASS</code> in <code>config/database.php</code>.</li>
                    </ul>
                </div>

                <div class="text-center pt-2">
                    <a href="install.php" class="btn btn-outline-dark">
                        <i class="bi bi-arrow-clockwise me-1"></i> Try Again
                    </a>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
