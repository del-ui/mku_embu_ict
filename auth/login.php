
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

if (!empty($_SESSION['user_id'])) {
    if (in_array($_SESSION['user_role'], ['ict_officer', 'admin'], true)) {
        header('Location: ../admin/dashboard.php');
        exit;
    }

    header('Location: ../index.php');
    exit;
}

$error = '';

if (empty($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['login_csrf'], $token)) {
        $error = 'Your session has expired. Refresh the page and try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Enter a valid email address and password.';
    } else {
        try {
            $stmt = $pdo->prepare(
                "SELECT id, full_name, email, password_hash, role
                 FROM users
                 WHERE email = :email
                 AND account_status = 'active'
                 LIMIT 1"
            );

            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if (
                $user &&
                password_verify($password, $user['password_hash']) &&
                in_array($user['role'], ['ict_officer', 'admin'], true)
            ) {
                session_regenerate_id(true);

                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['full_name'];
                $_SESSION['user_role'] = $user['role'];

                unset($_SESSION['login_csrf']);

                header('Location: ../admin/dashboard.php');
                exit;
            }

            $error = 'Invalid login details or you do not have ICT access.';

        } catch (PDOException $e) {
            error_log('Login error: ' . $e->getMessage());
            $error = 'Login is temporarily unavailable. Please try again.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ICT Staff Login | MKU Embu</title>
    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            color: #263238;
        }

        header {
            background: #102f57;
            color: white;
            padding: 22px;
        }

        .login-card {
            max-width: 430px;
            margin: 65px auto;
            padding: 30px;
            background: white;
            border-radius: 10px;
            box-shadow: 0 3px 15px rgba(0,0,0,.07);
        }

        h1 { color: #102f57; }

        label {
            display: block;
            margin: 17px 0 7px;
            font-weight: bold;
        }

        input {
            width: 100%;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
        }

        button {
            width: 100%;
            margin-top: 22px;
            padding: 13px;
            border: 0;
            border-radius: 6px;
            background: #102f57;
            color: white;
            cursor: pointer;
        }

        .error {
            padding: 12px;
            background: #fee2e2;
            color: #991b1b;
            border-radius: 6px;
        }

        a { color: #102f57; }
    </style>
</head>
<body>

<header>
    <strong>MKU ICT SUPPORT — EMBU CENTRE</strong>
</header>

<div class="login-card">
    <h1>ICT Staff Login</h1>
    <p>Sign in to manage support requests.</p>

    <?php if ($error !== ''): ?>
        <div class="error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <form method="POST">
        <input type="hidden" name="csrf_token"
               value="<?= htmlspecialchars($_SESSION['login_csrf'], ENT_QUOTES, 'UTF-8') ?>">

        <label for="email">Email Address</label>
        <input type="email" id="email" name="email"
               required maxlength="150" autocomplete="username">

        <label for="password">Password</label>
        <input type="password" id="password" name="password"
               required autocomplete="current-password">

        <button type="submit">Sign In</button>
    </form>

    <p><a href="../index.php">Back to student portal</a></p>
</div>

</body>
</html>
