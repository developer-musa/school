<?php
require_once __DIR__ . '/config.php';

// If already authenticated, redirect to appropriate portal
if (is_admin()) {
    header('Location: ' . BASE_URL . '/dashboard.php');
    exit;
} elseif (is_teacher()) {
    header('Location: ' . BASE_URL . '/attendance/index.php');
    exit;
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    // Validations
    if ($username === '' && $password === '') {
        $error = 'Please enter your username/email and password.';
    } elseif ($username === '') {
        $error = 'Username or Email is required.';
    } elseif ($password === '') {
        $error = 'Password is required.';
    } else {
        try {
            // 1. Check Admin Credentials
            $stmt = $pdo->prepare("SELECT id, username, password_hash, full_name FROM admins WHERE username = :username LIMIT 1");
            $stmt->execute([':username' => $username]);
            $admin = $stmt->fetch();

            if ($admin && password_verify($password, $admin['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['admin_logged_in'] = true;
                $_SESSION['admin_id']        = (int)$admin['id'];
                $_SESSION['admin_username']  = $admin['username'];
                $_SESSION['admin_name']      = $admin['full_name'];
                $_SESSION['user_role']       = 'admin';

                set_flash('success', 'Welcome back, <strong>' . e($admin['full_name']) . '</strong>!');
                header('Location: ' . BASE_URL . '/dashboard.php');
                exit;
            }

            // 2. Check Teacher Credentials (by username or email)
            $tStmt = $pdo->prepare("
                SELECT id, teacher_name, email, username, password_hash, subject, status 
                FROM teachers 
                WHERE (username = :u1 OR email = :u2) 
                LIMIT 1
            ");
            $tStmt->execute([':u1' => $username, ':u2' => $username]);
            $teacher = $tStmt->fetch();

            if ($teacher && !empty($teacher['password_hash']) && password_verify($password, $teacher['password_hash'])) {
                if ($teacher['status'] !== 'Active') {
                    $error = 'Your teacher account is currently inactive. Please contact the administration.';
                } else {
                    session_regenerate_id(true);
                    $_SESSION['teacher_logged_in'] = true;
                    $_SESSION['teacher_id']        = (int)$teacher['id'];
                    $_SESSION['teacher_name']      = $teacher['teacher_name'];
                    $_SESSION['teacher_username']  = $teacher['username'];
                    $_SESSION['teacher_email']     = $teacher['email'];
                    $_SESSION['teacher_subject']   = $teacher['subject'];
                    $_SESSION['user_role']         = 'teacher';

                    set_flash('success', 'Welcome back, <strong>' . e($teacher['teacher_name']) . '</strong>!');
                    header('Location: ' . BASE_URL . '/attendance/index.php');
                    exit;
                }
            } else {
                $error = 'Invalid username/email or password. Please verify your credentials and try again.';
            }
        } catch (PDOException $e) {
            $error = 'Authentication service error. Please try again later.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - School Management System</title>
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="<?= BASE_URL; ?>/assets/fontawesome/css/all.min.css">
    <!-- Custom Style -->
    <link rel="stylesheet" href="<?= BASE_URL; ?>/assets/css/style.css">
    <style>
        body {
            background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 50%, #312e81 100%);
            min-height: 100vh;
            height: 100%;
            overflow-y: auto;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            font-family: sans-serif;
            margin: 0;
            box-sizing: border-box;
        }

        .login-wrapper {
            width: 100%;
            max-width: 440px;
        }

        .login-card {
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.4);
            padding: 36px 32px;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        .login-header {
            text-align: center;
            margin-bottom: 28px;
        }

        .login-logo {
            width: 64px;
            height: 64px;
            background: linear-gradient(135deg, #4f46e5 0%, #3730a3 100%);
            color: #ffffff;
            border-radius: 16px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-bottom: 14px;
            box-shadow: 0 10px 15px -3px rgba(79, 70, 229, 0.3);
        }

        .login-title {
            font-size: 1.35rem;
            font-weight: 800;
            color: #0f172a;
            margin: 0 0 4px 0;
            letter-spacing: -0.01em;
        }

        .login-subtitle {
            font-size: 0.88rem;
            color: #64748b;
            margin: 0;
        }

        .login-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #eef2ff;
            color: #4f46e5;
            padding: 4px 12px;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-top: 10px;
        }

        .form-group-login {
            margin-bottom: 20px;
        }

        .input-icon-wrapper {
            position: relative;
        }

        .input-icon {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 0.95rem;
            pointer-events: none;
            transition: color 0.2s;
        }

        .login-input {
            width: 100%;
            height: 46px;
            padding: 10px 14px 10px 42px;
            border: 1.5px solid #e2e8f0;
            border-radius: 10px;
            font-size: 0.95rem;
            font-family: sans-serif;
            color: #0f172a;
            background: #f8fafc;
            transition: all 0.2s ease-in-out;
            box-sizing: border-box;
        }

        .login-input:focus {
            outline: none;
            border-color: #4f46e5;
            background: #ffffff;
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.12);
        }

        .btn-login {
            width: 100%;
            height: 48px;
            background: linear-gradient(135deg, #4f46e5 0%, #4338ca 100%);
            color: #ffffff;
            border: none;
            border-radius: 10px;
            font-size: 1rem;
            font-weight: 700;
            font-family: sans-serif;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.35);
            transition: all 0.2s ease-in-out;
            margin-top: 24px;
        }

        .btn-login:hover {
            background: linear-gradient(135deg, #4338ca 0%, #3730a3 100%);
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(79, 70, 229, 0.45);
        }

        .btn-login:active {
            transform: translateY(0);
        }

        .login-footer {
            text-align: center;
            margin-top: 24px;
            font-size: 0.8rem;
            color: #94a3b8;
        }
    </style>
</head>
<body>

<div class="login-wrapper">
    <div class="login-card">
        <div class="login-header">
            <div class="login-logo">
                <i class="fa-solid fa-graduation-cap"></i>
            </div>
            <h1 class="login-title">MADINA PUBLIC SCHOOL</h1>
            <p class="login-subtitle">School Management System</p>
            <div class="login-badge">
                <i class="fa-solid fa-shield-halved"></i> Admin & Teacher Portal
            </div>
        </div>

        <!-- Render Flash Messages -->
        <?= render_flash(); ?>

        <!-- Error Message Alert -->
        <?php if (!empty($error)): ?>
            <div class="alert alert-danger" role="alert" style="margin-bottom: 20px;">
                <i class="fa-solid fa-circle-exclamation alert-icon"></i>
                <div class="alert-text"><?= e($error); ?></div>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?= BASE_URL; ?>/login.php" autocomplete="off">
            <!-- Username / Email Input -->
            <div class="form-group-login">
                <label class="form-label" for="username" style="font-weight: 600; font-size: 0.88rem; color: #334155; margin-bottom: 6px; display: block;">
                    Username or Email <span class="required" style="color: #ef4444;">*</span>
                </label>
                <div class="input-icon-wrapper">
                    <i class="fa-solid fa-user input-icon"></i>
                    <input 
                        type="text" 
                        name="username" 
                        id="username" 
                        class="login-input" 
                        placeholder="e.g. madina or tariq.math" 
                        value="<?= e($username); ?>" 
                        autocomplete="off"
                        required 
                        autofocus
                    >
                </div>
            </div>

            <!-- Password Input -->
            <div class="form-group-login">
                <label class="form-label" for="password" style="font-weight: 600; font-size: 0.88rem; color: #334155; margin-bottom: 6px; display: block;">
                    Password <span class="required" style="color: #ef4444;">*</span>
                </label>
                <div class="input-icon-wrapper">
                    <i class="fa-solid fa-lock input-icon"></i>
                    <input 
                        type="password" 
                        name="password" 
                        id="password" 
                        class="login-input" 
                        placeholder="Enter password" 
                        value="" 
                        autocomplete="new-password"
                        required
                    >
                </div>
            </div>

            <!-- Submit Button -->
            <button type="submit" class="btn-login" id="btnLogin">
                <i class="fa-solid fa-right-to-bracket"></i> Login to Portal
            </button>
        </form>

        <div style="margin-top: 18px; padding: 10px 12px; background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 8px; font-size: 0.78rem; color: #475569;">
            <div style="font-weight: 700; color: #1e293b; margin-bottom: 3px; display: flex; align-items: center; gap: 6px;">
                <i class="fa-solid fa-key" style="color: #4f46e5;"></i> Portal Login Credentials:
            </div>
            <div><strong>Administrator:</strong> <code>madina</code> &bull; Pass: <code>saww</code></div>
            <div style="margin-top: 2px;"><strong>Teachers:</strong> <code>tariq.math</code>, <code>ayesha.sci</code> &bull; Pass: <code>teacher123</code></div>
        </div>

        <div class="login-footer">
            <p style="margin: 0;"><i class="fa-solid fa-lock"></i> Protected & Encrypted System &bull; Version 1.0.0</p>
        </div>
    </div>
</div>

</body>
</html>
