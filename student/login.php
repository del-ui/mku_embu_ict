
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['student_login_csrf'])) {
    $_SESSION['student_login_csrf'] = bin2hex(random_bytes(32));
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['student_login_csrf'], $token)) {
        $error = 'Invalid request. Please refresh the page.';
    } else {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        $stmt = $pdo->prepare(
            "SELECT id, full_name, email, password_hash, role, account_status
             FROM users
             WHERE email = ?
             AND role = 'student'
             LIMIT 1"
        );

        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = 'Incorrect email or password.';
        } elseif ($user['account_status'] !== 'active') {
            $error = 'Your account is inactive. Please contact ICT support.';
        } else {
            session_regenerate_id(true);

            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['user_name'] = $user['full_name'];
            $_SESSION['user_role'] = 'student';

            header('Location: dashboard.php');
            exit;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Student Login | MKU ICT Support</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f3f5f8;
            padding: 25px;
        }

        .container {
            max-width: 430px;
            margin: 60px auto;
            background: white;
            padding: 25px;
            border-radius: 8px;
        }

        h2 { color: #123b70; }

        label {
            display: block;
            margin-top: 15px;
        }

        input {
            width: 100%;
            padding: 12px;
            margin-top: 6px;
            box-sizing: border-box;
        }

        button {
            width: 100%;
            padding: 12px;
            margin-top: 20px;
            background: #123b70;
            color: white;
            border: 0;
            cursor: pointer;
        }

        .error {
            padding: 12px;
            background: #ffe5e5;
            margin: 15px 0;
        }
    </style>
</head>
<body>

<div class="container">
    <h2>Student Login</h2>
    <p>Log in to view and follow up on your ICT support requests.</p>

    <?php if ($error): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST">
        <input type="hidden" name="csrf_token"
               value="<?= e($_SESSION['student_login_csrf']) ?>">

        <label>Email Address</label>
        <input type="email" name="email" required>

        <label>Password</label>
        <input type="password" name="password" required>

        <button type="submit">Log In</button>
    </form>

    <p>Don't have an account? <a href="register.php">Register here</a></p>
    <p><a href="../index.php">Back to home</a></p>
</div>

</body>
</html>
