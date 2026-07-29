<?php
session_start();

// If already logged in, go straight to dashboard
if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    header('Location: dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    // TODO: Replace with real DB authentication
    if ($username === 'admin' && $password === 'admin') {
        $_SESSION['logged_in'] = true;
        $_SESSION['username'] = $username;

        if (!empty($_POST['remember'])) {
            setcookie('ftm_remember', $username, time() + (7 * 24 * 60 * 60), '/');
        }

        header('Location: dashboard.php');
        exit;
    } else {
        $error = 'Invalid username or password.';
    }
}

// Pre-fill username from remember-me cookie
$remembered = $_COOKIE['ftm_remember'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - RAM-YUM Fleet Management</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Arial', sans-serif;
            background: url('assets/images/bg.png') center/cover no-repeat fixed;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .login-container {
            width: 100%;
            max-width: 450px;
            padding: 20px;
        }

        .login-box {
            background: rgba(255, 255, 255, 0.95);
            padding: 40px;
            border-radius: 20px;
            border: 4px solid #8B4513;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
            text-align: center;
        }

        .logo {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            border: 4px solid #8B4513;
            margin-bottom: 20px;
            object-fit: cover;
        }

        h2 {
            font-size: 28px;
            font-weight: 900;
            color: #ff3333;
            margin-bottom: 10px;
            text-shadow: 2px 2px 0px #000, -1px -1px 0px #000, 1px -1px 0px #000, -1px 1px 0px #000;
        }

        .subtitle {
            font-size: 14px;
            color: #666;
            margin-bottom: 30px;
        }

        .error-msg {
            background: #ffe0e0;
            color: #c0392b;
            border: 1px solid #e74c3c;
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 14px;
            margin-bottom: 20px;
            text-align: left;
        }

        .input-group {
            margin-bottom: 20px;
            text-align: left;
        }

        .input-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 700;
            color: #333;
            font-size: 14px;
        }

        .input-group input {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #8B4513;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.3s ease;
        }

        .input-group input:focus {
            outline: none;
            border-color: #ff3333;
            box-shadow: 0 0 0 3px rgba(255, 51, 51, 0.1);
        }

        .remember-forgot {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            font-size: 13px;
        }

        .remember {
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            color: #666;
        }

        .forgot {
            color: #ff3333;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .forgot:hover {
            text-decoration: underline;
        }

        .login-btn {
            width: 100%;
            position: relative;
            border: none;
            padding: 0;
            cursor: pointer;
            overflow: hidden;
            border-radius: 10px;
            transition: all 0.3s ease;
        }

        .login-btn img {
            width: 100%;
            height: auto;
            display: block;
        }

        .login-text {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            color: white;
            font-size: 22px;
            font-weight: 900;
            letter-spacing: 3px;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.8), -1px -1px 2px rgba(0,0,0,0.8),
                         1px -1px 2px rgba(0,0,0,0.8), -1px 1px 2px rgba(0,0,0,0.8),
                         0 0 10px rgba(255, 51, 51, 0.8);
            pointer-events: none;
        }

        .login-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(255, 51, 51, 0.4);
        }

        .login-btn:active {
            transform: translateY(0);
        }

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
            <p class="subtitle">Please login to continue</p>

            <?php if ($error): ?>
                <div class="error-msg"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="index.php">
                <div class="input-group">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" required
                           placeholder="Enter your username"
                           value="<?= htmlspecialchars($remembered) ?>">
                </div>

                <div class="input-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required
                           placeholder="Enter your password">
                </div>

                <div class="remember-forgot">
                    <label class="remember">
                        <input type="checkbox" name="remember" id="remember"
                               <?= $remembered ? 'checked' : '' ?>>
                        <span>Remember me</span>
                    </label>
                    <a href="#" class="forgot">Forgot Password?</a>
                </div>

                <button type="submit" class="login-btn">
                    <img src="assets/images/login_button.png" alt="Login">
                    <span class="login-text">LOGIN</span>
                </button>
            </form>
        </div>
    </div>
</body>
</html>
