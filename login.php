<?php
require_once 'config/session.php'; // Include session config FIRST
require_once 'config/database.php';

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    switch ($_SESSION['user_role']) {
        case 'superadmin':
        case 'admin':
            header('Location: admin/dashboard.php');
            exit;
        case 'department_admin':
            header('Location: department/dashboard.php');
            exit;
        case 'staff':
            header('Location: staff/dashboard.php');
            exit;
            // Any non-employee roles (e.g. legacy 'user' / student accounts)
            // are not allowed to stay logged in.
        default:
            session_unset();
            session_destroy();
            break;
    }
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if (empty($email) || empty($password)) {
        $error = 'Please fill in all fields.';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT id, first_name, last_name, email, password_hash, role, department_id, is_active FROM users WHERE email = ? AND is_active = 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                // Block student / non-employee roles from logging in
                if (!in_array($user['role'], ['superadmin', 'admin', 'department_admin', 'staff'], true)) {
                    $error = 'Access denied. This system is only for employees. Please contact your administrator if you believe this is an error.';
                } else {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_name'] = $user['first_name'] . ' ' . $user['last_name'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['user_role'] = $user['role'];
                    $_SESSION['department_id'] = $user['department_id'];

                    // Update last login
                    $stmt = $pdo->prepare("UPDATE users SET updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$user['id']]);

                    // Redirect to role-specific dashboard
                    switch ($user['role']) {
                        case 'superadmin':
                        case 'admin':
                            header('Location: admin/dashboard.php');
                            break;
                        case 'department_admin':
                            header('Location: department/dashboard.php');
                            break;
                        case 'staff':
                            header('Location: staff/dashboard.php');
                            break;
                    }
                    exit;
                }
            } else {
                $error = 'Invalid email or password.';
            }
        } catch (PDOException $e) {
            $error = 'Login failed. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - ServiceLink</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">

    <style>
        :root {
            /* Theme Colors based on your image */
            --brand-purple: #5a4ad1;
            /* The deep purple button color */
            --brand-purple-hover: #4839b0;
            --brand-bg-right: #a594f9;
            /* The lighter purple background */
            --text-main: #101828;
            --text-muted: #667085;
            --border-color: #d0d5dd;
        }

        body,
        html {
            height: 100%;
            font-family: 'Inter', sans-serif;
            background-color: #ffffff;
            overflow-x: hidden;
        }

        /* Full Height Split Layout */
        .split-screen {
            min-height: 100vh;
            display: flex;
        }

        /* Left Side */
        .login-panel {
            background: #ffffff;
            display: flex;
            flex-direction: column;
            justify-content: center;
            position: relative;
            padding: 4rem;
        }

        /* Logo positioning */
        .brand-logo {
            position: absolute;
            top: 2rem;
            left: 4rem;
            font-weight: 700;
            font-size: 1.25rem;
            color: var(--text-main);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .brand-logo i {
            color: var(--brand-purple);
        }

        /* Form Styling */
        .login-header h1 {
            font-weight: 600;
            color: var(--text-main);
            font-size: 2rem;
            margin-bottom: 0.5rem;
        }

        .login-header p {
            color: var(--text-muted);
            margin-bottom: 2rem;
        }

        .form-label {
            font-weight: 500;
            font-size: 0.875rem;
            color: #344054;
            margin-bottom: 6px;
        }

        .form-control {
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 0.75rem 1rem;
            box-shadow: 0 1px 2px rgba(16, 24, 40, 0.05);
            font-size: 1rem;
            transition: all 0.2s;
        }

        .form-control:focus {
            border-color: var(--brand-purple);
            box-shadow: 0 0 0 4px rgba(90, 74, 209, 0.15);
        }

        /* Main Action Button */
        .btn-primary-purple {
            background-color: var(--brand-purple);
            border: 1px solid var(--brand-purple);
            color: white;
            font-weight: 600;
            padding: 0.75rem;
            border-radius: 8px;
            width: 100%;
            box-shadow: 0 1px 2px rgba(16, 24, 40, 0.05);
            transition: all 0.2s;
        }

        .btn-primary-purple:hover {
            background-color: var(--brand-purple-hover);
            border-color: var(--brand-purple-hover);
        }

        /* Google Button */
        .btn-google {
            background-color: #ffffff;
            border: 1px solid var(--border-color);
            color: #344054;
            font-weight: 600;
            padding: 0.75rem;
            border-radius: 8px;
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-top: 1rem;
            transition: background-color 0.2s;
        }

        .btn-google:hover {
            background-color: #f9fafb;
            color: #1d2939;
        }

        /* Links */
        .forgot-link {
            color: var(--brand-purple);
            font-weight: 600;
            font-size: 0.875rem;
            text-decoration: none;
        }

        .forgot-link:hover {
            text-decoration: underline;
        }

        .signup-text {
            text-align: center;
            margin-top: 2rem;
            color: var(--text-muted);
            font-size: 0.875rem;
        }

        .signup-text a {
            color: var(--brand-purple);
            font-weight: 600;
            text-decoration: none;
        }

        /* Right Side (Illustration) */
        .illustration-panel {
            background-color: #b0a4f5;
            /* Fallback */
            background: linear-gradient(135deg, #b0a4f5 0%, #9084e5 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }

        /* Simulating the illustration vibe using CSS/Icons */
        .illustration-content {
            text-align: center;
            color: white;
            z-index: 2;
        }

        .illustration-circle {
            width: 400px;
            height: 400px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            position: absolute;
            z-index: 1;
        }

        .c-1 {
            top: 10%;
            right: -50px;
        }

        .c-2 {
            bottom: 10%;
            left: -50px;
            width: 200px;
            height: 200px;
        }

        .c-3 {
            top: 40%;
            left: 40%;
            width: 50px;
            height: 50px;
            opacity: 0.5;
        }

        /* Responsive Adjustments */
        @media (max-width: 992px) {
            .brand-logo {
                left: 2rem;
            }

            .login-panel {
                padding: 2rem;
            }
        }
    </style>
</head>

<body>

    <div class="container-fluid p-0">
        <div class="row g-0 split-screen">

            <!-- LEFT SIDE: Login Form -->
            <div class="col-lg-6 login-panel">

                <!-- Logo Area -->
                <div class="brand-logo">
                    <i class="fas fa-cubes fa-lg"></i> <!-- Placeholder Icon like the cubes in your image -->
                    <span>ServiceLink</span>
                </div>

                <div class="row justify-content-center w-100">
                    <div class="col-md-10 col-lg-8">

                        <div class="login-header">
                            <h1>Welcome back</h1>
                            <p>Please enter your details</p>
                        </div>

                        <?php if ($error): ?>
                            <div class="alert alert-danger">
                                <?php echo htmlspecialchars($error); ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($success): ?>
                            <div class="alert alert-success">
                                <?php echo htmlspecialchars($success); ?>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="">
                            <div class="mb-3">
                                <label for="email" class="form-label">Email address</label>
                                <input type="email" class="form-control" id="email" name="email"
                                    value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
                            </div>

                            <div class="mb-3">
                                <label for="password" class="form-label">Password</label>
                                <div class="input-group">
                                    <input type="password" class="form-control" id="password" name="password" required style="border-right: none; border-top-right-radius: 0; border-bottom-right-radius: 0;">
                                    <button class="btn btn-outline-secondary" type="button" id="togglePassword" style="border-left: none; border-color: var(--border-color); border-top-left-radius: 0; border-bottom-left-radius: 0;">
                                        <i class="fas fa-eye text-muted"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="remember">
                                    <label class="form-check-label text-muted small" for="remember">
                                        Remember for 30 days
                                    </label>
                                </div>
                                <a href="forgot-password.php" class="forgot-link">Forgot password</a>
                            </div>

                            <button type="submit" class="btn btn-primary-purple mb-3">
                                Sign in
                            </button>

                            <a href="auth/google-login.php" class="btn btn-google">
                                <i class="fab fa-google"></i>
                                Sign in with Google
                            </a>

                            <div class="signup-text">
                                Don't have an account? Contact the administrator to create an account.
                            </div>
                        </form>

                    </div>
                </div>
            </div>

            <!-- RIGHT SIDE: Illustration -->
            <div class="col-lg-6 d-none d-lg-flex illustration-panel">
                <!-- Decorative Circles -->
                <div class="illustration-circle c-1"></div>
                <div class="illustration-circle c-2"></div>
                <div class="illustration-circle c-3"></div>

                <div class="illustration-content">
                    <!-- Large Icon to mimic the Support Agent illustration -->
                    <i class="fas fa-headset fa-8x mb-4" style="opacity: 0.9;"></i>
                    <h3 class="mt-3">We are here to help</h3>
                    <p class="opacity-75">Connect with your team and manage services efficiently.</p>
                </div>
            </div>

        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle password visibility logic
        document.getElementById('togglePassword').addEventListener('click', function() {
            const password = document.getElementById('password');
            const icon = this.querySelector('i');

            if (password.type === 'password') {
                password.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                password.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        });

        // Auto-focus logic
        document.getElementById('email').focus();
    </script>
</body>

</html>