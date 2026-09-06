<?php
/* ============================================================
   RAM-YUM FLEET MANAGEMENT — ADMIN LOGIN
   Security additions:
   - CSRF protection
   - Password verification with password_hash/password_verify
   - Failed-login tracking and temporary lockout
   - CAPTCHA after repeated failures
   - Secure session cookie settings
   - Session ID regeneration after successful login
   - Safe Remember Me (remembers username only, NOT password/session)
   ============================================================ */

$secureCookie = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $secureCookie,
    'httponly' => true,
    'samesite' => 'Lax'
]);
session_start();

// If already logged in, go straight to dashboard
if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$success = '';

// Login protection settings
$maxAttempts = 5;
$lockoutSeconds = 5 * 60; // 5 minutes
$captchaAfter = 3;

if (!isset($_SESSION['login_attempts'])) {
    $_SESSION['login_attempts'] = 0;
}
if (!isset($_SESSION['login_locked_until'])) {
    $_SESSION['login_locked_until'] = 0;
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Create CAPTCHA only after repeated failed attempts
if ($_SESSION['login_attempts'] >= $captchaAfter && empty($_SESSION['captcha_answer'])) {
    $a = random_int(1, 9);
    $b = random_int(1, 9);
    $_SESSION['captcha_question'] = "$a + $b";
    $_SESSION['captcha_answer'] = (string)($a + $b);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF validation
    $csrf = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $csrf)) {
        $error = 'Security verification failed. Please refresh the page and try again.';
    } elseif (time() < (int)$_SESSION['login_locked_until']) {
        $remaining = ceil(((int)$_SESSION['login_locked_until'] - time()) / 60);
        $error = "Too many failed login attempts. Please try again in {$remaining} minute(s).";
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $captcha = trim($_POST['captcha'] ?? '');

        // CAPTCHA is required after repeated failures
        if ($_SESSION['login_attempts'] >= $captchaAfter) {
            if (!isset($_SESSION['captcha_answer']) || !hash_equals((string)$_SESSION['captcha_answer'], $captcha)) {
                $error = 'Incorrect security verification. Please try again.';
            }
        }

        if ($error === '') {
            /*
             * Demo admin credential for the school/localhost project.
             * Password is stored as a one-way hash instead of plain text.
             * Current demo password remains: admin
             * For production, move the username/hash to a database.
             */
            $adminUsername = 'admin';
            $adminPasswordHash = '$2y$12$JS.stBJuJxUk9thIbx0D0uJDFh2Lop5n0TPWvTDa9s/Kslqm2bG8K';

            if (hash_equals($adminUsername, $username) && password_verify($password, $adminPasswordHash)) {
                // Prevent session fixation
                session_regenerate_id(true);

                $_SESSION['logged_in'] = true;
                $_SESSION['username'] = $username;
                $_SESSION['login_time'] = time();
                $_SESSION['last_activity'] = time();
                $_SESSION['login_attempts'] = 0;
                $_SESSION['login_locked_until'] = 0;
                unset($_SESSION['captcha_question'], $_SESSION['captcha_answer']);

                // Safe Remember Me: stores username only, never password/session ID.
                if (!empty($_POST['remember'])) {
                    setcookie('ftm_remember', $username, [
                        'expires' => time() + (7 * 24 * 60 * 60),
                        'path' => '/',
                        'secure' => $secureCookie,
                        'httponly' => true,
                        'samesite' => 'Lax'
                    ]);
                } else {
                    setcookie('ftm_remember', '', [
                        'expires' => time() - 3600,
                        'path' => '/',
                        'secure' => $secureCookie,
                        'httponly' => true,
                        'samesite' => 'Lax'
                    ]);
                }

                header('Location: dashboard.php');
                exit;
            }

            // Generic error prevents username enumeration
            $_SESSION['login_attempts']++;
            $attemptsLeft = max(0, $maxAttempts - $_SESSION['login_attempts']);

            if ($_SESSION['login_attempts'] >= $maxAttempts) {
                $_SESSION['login_locked_until'] = time() + $lockoutSeconds;
                $error = 'Too many failed login attempts. Your login is temporarily locked for 5 minutes.';
            } else {
                $error = 'Invalid username or password.';
                if ($attemptsLeft <= 2) {
                    $error .= " {$attemptsLeft} attempt(s) remaining.";
                }
            }

            // Refresh CAPTCHA after a failed attempt once threshold is reached
            if ($_SESSION['login_attempts'] >= $captchaAfter) {
                $a = random_int(1, 9);
                $b = random_int(1, 9);
                $_SESSION['captcha_question'] = "$a + $b";
                $_SESSION['captcha_answer'] = (string)($a + $b);
            }
        }
    }
}

// Pre-fill username from remember-me cookie
$remembered = $_COOKIE['ftm_remember'] ?? '';
$showCaptcha = $_SESSION['login_attempts'] >= $captchaAfter;
$captchaQuestion = $_SESSION['captcha_question'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Admin Login - RAM-YUM Fleet Management</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Arial', sans-serif;
            background: url('assets/images/bg.png') center/cover no-repeat fixed;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .login-container { width: 100%; max-width: 450px; padding: 20px; }
        .login-box {
            background: rgba(255, 255, 255, 0.96);
            padding: 40px;
            border-radius: 20px;
            border: 4px solid #8B4513;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
            text-align: center;
        }
        .logo {
            width: 120px; height: 120px; border-radius: 50%;
            border: 4px solid #8B4513; margin-bottom: 20px; object-fit: cover;
        }
        h2 {
            font-size: 28px; font-weight: 900; color: #ff3333; margin-bottom: 8px;
            text-shadow: 2px 2px 0 #000, -1px -1px 0 #000, 1px -1px 0 #000, -1px 1px 0 #000;
        }
        .admin-badge {
            display: inline-flex; align-items: center; gap: 6px;
            background: #fff3cd; color: #7a5200; border: 1px solid #f0c36d;
            border-radius: 999px; padding: 5px 10px; font-size: 11px; font-weight: 800;
            margin-bottom: 10px;
        }
        .subtitle { font-size: 14px; color: #666; margin-bottom: 25px; }
        .security-note {
            font-size: 11px; color: #777; margin-top: 16px;
            display: flex; justify-content: center; gap: 6px; align-items: center;
        }
        .error-msg {
            background: #ffe0e0; color: #c0392b; border: 1px solid #e74c3c;
            border-radius: 8px; padding: 10px 14px; font-size: 13px;
            margin-bottom: 20px; text-align: left;
        }
        .input-group { margin-bottom: 20px; text-align: left; }
        .input-group label {
            display: block; margin-bottom: 8px; font-weight: 700;
            color: #333; font-size: 14px;
        }
        .password-wrap { position: relative; }
        .input-group input {
            width: 100%; padding: 12px 15px; border: 2px solid #8B4513;
            border-radius: 10px; font-size: 14px; transition: all .3s ease;
        }
        .password-wrap input { padding-right: 48px; }
        .input-group input:focus {
            outline: none; border-color: #ff3333;
            box-shadow: 0 0 0 3px rgba(255, 51, 51, .1);
        }
        .show-password {
            position: absolute; right: 10px; top: 50%; transform: translateY(-50%);
            border: 0; background: transparent; cursor: pointer; font-size: 18px;
            padding: 5px; color: #8B4513;
        }
        .remember-forgot {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 25px; font-size: 13px;
        }
        .remember { display: flex; align-items: center; gap: 8px; cursor: pointer; color: #666; }
        .forgot { color: #ff3333; text-decoration: none; font-weight: 600; }
        .forgot:hover { text-decoration: underline; }
        .captcha-box {
            background: #fff8e7; border: 1px solid #e0b94f; border-radius: 10px;
            padding: 12px; margin-bottom: 20px; text-align: left;
        }
        .captcha-title { font-weight: 800; color: #7a5200; font-size: 13px; margin-bottom: 7px; }
        .captcha-question { font-weight: 900; font-size: 18px; margin-bottom: 8px; color: #333; }
        .login-btn {
            width: 100%; position: relative; border: none; padding: 0; cursor: pointer;
            overflow: hidden; border-radius: 10px; transition: all .3s ease;
        }
        .login-btn img { width: 100%; height: auto; display: block; }
        .login-text {
            position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%);
            color: white; font-size: 22px; font-weight: 900; letter-spacing: 3px;
            text-shadow: 2px 2px 4px rgba(0,0,0,.8), -1px -1px 2px rgba(0,0,0,.8),
                         1px -1px 2px rgba(0,0,0,.8), -1px 1px 2px rgba(0,0,0,.8);
            pointer-events: none;
        }
        .login-btn:hover { transform: translateY(-2px); box-shadow: 0 5px 20px rgba(255,51,51,.4); }
        .login-btn:active { transform: translateY(0); }
        @media (max-width: 480px) {
            .login-box { padding: 30px 20px; }
            .logo { width: 100px; height: 100px; }
            h2 { font-size: 24px; }
            .login-text { font-size: 18px; }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-box">
            <img src="assets/images/ramyumlogo.jpg" alt="RAM-YUM Logo" class="logo">
            <h2>RAM-YUM Fleet</h2>
            <p class="subtitle">Authorized personnel only</p>

            <?php if ($error): ?>
                <div class="error-msg">⚠️ <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <form method="POST" action="index.php" autocomplete="on">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

                <div class="input-group">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" required autocomplete="username"
                           placeholder="Enter your username" value="<?= htmlspecialchars($remembered, ENT_QUOTES, 'UTF-8') ?>">
                </div>

                <div class="input-group">
                    <label for="password">Password</label>
                    <div class="password-wrap">
                        <input type="password" id="password" name="password" required autocomplete="current-password"
                               placeholder="Enter your password">
                        <button type="button" class="show-password" id="togglePassword" aria-label="Show password">👁️</button>
                    </div>
                </div>

                <?php if ($showCaptcha): ?>
                    <div class="captcha-box">
                        <div class="captcha-title">🛡️ Security Verification</div>
                        <div class="captcha-question">What is <?= htmlspecialchars($captchaQuestion, ENT_QUOTES, 'UTF-8') ?>?</div>
                        <input type="number" name="captcha" required min="0" max="100" placeholder="Enter the answer" autocomplete="off">
                    </div>
                <?php endif; ?>

                <div class="remember-forgot">
                    <label class="remember">
                        <input type="checkbox" name="remember" id="remember" <?= $remembered ? 'checked' : '' ?>>
                        <span>Remember username</span>
                    </label>
                    <a href="#" class="forgot" id="forgotPassword">Forgot Password?</a>
                </div>

                <button type="submit" class="login-btn">
                    <img src="assets/images/login_button.png" alt="Login">
                    <span class="login-text">LOGIN</span>
                </button>
            </form>

            <div class="security-note">🔐 Protected admin area • Failed attempts are monitored</div>
        </div>
    </div>

    <script>
        // Show / hide password
        document.getElementById('togglePassword').addEventListener('click', function () {
            const input = document.getElementById('password');
            const visible = input.type === 'text';
            input.type = visible ? 'password' : 'text';
            this.setAttribute('aria-label', visible ? 'Show password' : 'Hide password');
        });

        // Forgot password placeholder — prevents a dead link
        document.getElementById('forgotPassword').addEventListener('click', function (e) {
            e.preventDefault();
            alert('For this localhost admin system, please contact the system administrator to reset the admin password.');
        });
    </script>
</body>
</html>
