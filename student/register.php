
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['student_register_csrf'])) {
    $_SESSION['student_register_csrf'] = bin2hex(random_bytes(32));
}

$error = '';
$success = '';

$studyModes = ['Regular', 'Part-time', 'Online', 'DIBEL', 'Other'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['student_register_csrf'], $token)) {
        $error = 'Invalid request. Please refresh the page.';
    } else {
        $name = trim($_POST['full_name'] ?? '');
        $regNo = trim($_POST['registration_number'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $programme = trim($_POST['programme'] ?? '');
        $school = trim($_POST['school'] ?? '');
        $studyMode = $_POST['study_mode'] ?? '';
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($name === '' || $regNo === '' || $programme === '' || $school === '') {
            $error = 'Please complete all required student details.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address.';
        } elseif (!in_array($studyMode, $studyModes, true)) {
            $error = 'Select a valid study mode.';
        } elseif (strlen($password) < 12) {
            $error = 'Your password must have at least 12 characters.';
        } elseif ($password !== $confirmPassword) {
            $error = 'The passwords do not match.';
        } else {
            try {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                $stmt = $pdo->prepare(
                    "INSERT INTO users
                    (full_name, email, password_hash, registration_number,
                     phone, programme, school, study_mode, role, account_status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'student', 'active')"
                );

                $stmt->execute([
                    $name,
                    $email,
                    $passwordHash,
                    $regNo,
                    $phone !== '' ? $phone : null,
                    $programme,
                    $school,
                    $studyMode
                ]);

                $success = 'Registration successful. You can now log in.';
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') {
                    $error = 'This email address or registration number is already registered.';
                } else {
                    error_log($ex->getMessage());
                    $error = 'Registration could not be completed. Please try again.';
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Student Registration | MKU ICT Support</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f3f5f8;
            margin: 0;
            padding: 25px;
        }

        .container {
            max-width: 700px;
            margin: 20px auto;
            background: white;
            padding: 25px;
            border-radius: 8px;
        }

        h2 { color: #123b70; }

        .grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        label {
            display: block;
            margin-top: 12px;
            font-weight: bold;
        }

        input, select {
            width: 100%;
            padding: 11px;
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

        @media(max-width: 600px) {
            .grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

<div class="container">
    <h2>Student Account Registration</h2>
    <p>Register to access the MKU Embu ICT Support System.</p>

    <?php if ($success): ?>
        <div class="message">
            <?= e($success) ?>
            <a href="login.php">Proceed to student login</a>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST">
        <input type="hidden" name="csrf_token"
               value="<?= e($_SESSION['student_register_csrf']) ?>">

        <div class="grid">
            <div>
                <label>Full Name *</label>
                <input type="text" name="full_name" required>
            </div>

            <div>
                <label>Registration Number *</label>
                <input type="text" name="registration_number" required>
            </div>

            <div>
                <label>Email Address *</label>
                <input type="email" name="email" required>
            </div>

            <div>
                <label>Phone Number</label>
                <input type="text" name="phone">
            </div>

            <div>
                <label>Programme / Course *</label>
                <input type="text" name="programme" required>
            </div>

            <div>
                <label>School / Faculty *</label>
                <input type="text" name="school" required>
            </div>

            <div>
                <label>Study Mode *</label>
                <select name="study_mode" required>
                    <option value="">Select study mode</option>
                    <?php foreach ($studyModes as $mode): ?>
                        <option value="<?= e($mode) ?>"><?= e($mode) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label>Password *</label>
                <input type="password" name="password"
                       minlength="12" required>
            </div>

            <div>
                <label>Confirm Password *</label>
                <input type="password" name="confirm_password"
                       minlength="12" required>
            </div>
        </div>

        <button type="submit">Create Student Account</button>
    </form>

    <p>Already registered? <a href="login.php">Log in here</a></p>
    <p><a href="../index.php">Back to home</a></p>
</div>

</body>
</html>
