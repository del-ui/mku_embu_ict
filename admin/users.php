
<?php
require_once __DIR__ . '/../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['users_csrf'])) {
    $_SESSION['users_csrf'] = bin2hex(random_bytes(32));
}

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['users_csrf'], $token)) {
        $error = 'Invalid request. Please refresh and try again.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'create_user') {
            $name = trim($_POST['full_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';
            $role = $_POST['role'] ?? '';

            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Enter a valid name and email address.';
            } elseif (!in_array($role, ['ict_officer', 'admin'], true)) {
                $error = 'Select a valid account role.';
            } elseif (strlen($password) < 12) {
                $error = 'Password must contain at least 12 characters.';
            } else {
                try {
                    $hash = password_hash($password, PASSWORD_DEFAULT);

                    $stmt = $pdo->prepare(
                        "INSERT INTO users
                        (full_name, email, password_hash, role, account_status)
                        VALUES (?, ?, ?, ?, 'active')"
                    );

                    $stmt->execute([$name, $email, $hash, $role]);
                    $message = 'User account created successfully.';
                } catch (PDOException $ex) {
                    if ($ex->getCode() === '23000') {
                        $error = 'This email address is already registered.';
                    } else {
                        error_log($ex->getMessage());
                        $error = 'Unable to create the account.';
                    }
                }
            }
        }

        if ($action === 'toggle_status') {
            $userId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);

            if (!$userId) {
                $error = 'Invalid user account.';
            } elseif ($userId === (int)$_SESSION['user_id']) {
                $error = 'You cannot deactivate your own account.';
            } else {
                $stmt = $pdo->prepare(
                    "UPDATE users
                     SET account_status =
                     CASE
                         WHEN account_status = 'active' THEN 'inactive'
                         ELSE 'active'
                     END
                     WHERE id = ?
                     AND role IN ('ict_officer', 'admin')"
                );

                $stmt->execute([$userId]);

                $message = $stmt->rowCount() > 0
                    ? 'Account status updated.'
                    : 'No account was changed.';
            }
        }
    }
}

$stmt = $pdo->query(
    "SELECT id, full_name, email, role, account_status, created_at
     FROM users
     WHERE role IN ('ict_officer', 'admin')
     ORDER BY created_at DESC"
);

$users = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>ICT User Management</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            margin: 0;
            padding: 25px;
            color: #333;
        }

        .container {
            max-width: 1100px;
            margin: auto;
            background: white;
            padding: 25px;
            border-radius: 8px;
        }

        h2 {
            color: #123b70;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }

        input, select, button {
            padding: 11px;
            width: 100%;
            box-sizing: border-box;
            margin-top: 7px;
        }

        button {
            background: #123b70;
            color: white;
            border: none;
            cursor: pointer;
            border-radius: 4px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        th, td {
            padding: 12px;
            border-bottom: 1px solid #ddd;
            text-align: left;
        }

        th {
            background: #123b70;
            color: white;
        }

        .message {
            padding: 12px;
            background: #e4f5e9;
            margin: 15px 0;
        }

        .error {
            padding: 12px;
            background: #ffe5e5;
            margin: 15px 0;
        }

        .status {
            font-weight: bold;
        }

        .action-button {
            width: auto;
            padding: 8px 12px;
        }

        .back {
            display: inline-block;
            margin-bottom: 20px;
        }

        @media(max-width: 650px) {
            .table-wrap {
                overflow-x: auto;
            }
        }
    </style>
</head>
<body>

<div class="container">

    <a class="back" href="dashboard.php">← Back to Dashboard</a>

    <h2>ICT User Management</h2>
    <p>Create and manage ICT officer and administrator accounts.</p>

    <?php if ($message): ?>
        <div class="message"><?= e($message) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endif; ?>

    <h3>Create New ICT Account</h3>

    <form method="POST">
        <input type="hidden" name="csrf_token"
               value="<?= e($_SESSION['users_csrf']) ?>">
        <input type="hidden" name="action" value="create_user">

        <div class="form-grid">
            <div>
                <label>Full Name</label>
                <input type="text" name="full_name" required>
            </div>

            <div>
                <label>Email Address</label>
                <input type="email" name="email" required>
            </div>

            <div>
                <label>Temporary Password</label>
                <input type="password" name="password"
                       minlength="12" required>
            </div>

            <div>
                <label>Account Role</label>
                <select name="role" required>
                    <option value="ict_officer">ICT Officer</option>
                    <option value="admin">Administrator</option>
                </select>
            </div>
        </div>

        <button type="submit">Create Account</button>
    </form>

    <hr>

    <h3>Existing ICT Accounts</h3>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>
            <?php foreach ($users as $user): ?>
                <tr>
                    <td><?= e($user['full_name']) ?></td>
                    <td><?= e($user['email']) ?></td>
                    <td><?= e($user['role']) ?></td>
                    <td class="status">
                        <?= e($user['account_status']) ?>
                    </td>
                    <td><?= e($user['created_at']) ?></td>
                    <td>
                        <?php if ((int)$user['id'] !== (int)$_SESSION['user_id']): ?>
                            <form method="POST">
                                <input type="hidden" name="csrf_token"
                                       value="<?= e($_SESSION['users_csrf']) ?>">
                                <input type="hidden" name="action"
                                       value="toggle_status">
                                <input type="hidden" name="user_id"
                                       value="<?= (int)$user['id'] ?>">

                                <button class="action-button" type="submit">
                                    <?= $user['account_status'] === 'active'
                                        ? 'Deactivate'
                                        : 'Activate' ?>
                                </button>
                            </form>
                        <?php else: ?>
                            Current Account
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>

            <?php if (!$users): ?>
                <tr>
                    <td colspan="6">No ICT accounts found.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

</div>

</body>
</html>
