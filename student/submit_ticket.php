
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

// Generate a security token for the form.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Identify and retrieve the logged-in student.
$loggedInStudent = false;
$studentProfile = null;

if (
    !empty($_SESSION['user_id']) &&
    ($_SESSION['user_role'] ?? '') === 'student'
) {
    $stmt = $pdo->prepare(
        "SELECT id, full_name, registration_number, email,
                phone, programme, school, study_mode
         FROM users
         WHERE id = ?
         AND role = 'student'
         AND account_status = 'active'
         LIMIT 1"
    );

    $stmt->execute([(int) $_SESSION['user_id']]);
    $studentProfile = $stmt->fetch();

    if (!$studentProfile) {
        $_SESSION = [];
        session_destroy();

        header('Location: login.php');
        exit;
    }

    $loggedInStudent = true;
}

$categories = [
    'Internet & Wi-Fi',
    'Student Portal',
    'E-learning / LMS',
    'Student Email',
    'Computer Support',
    'Printing & Scanning',
    'Account Access',
    'Other Issues'
];

$studyModes = [
    'Regular',
    'Part-time',
    'Online',
    'DIBEL',
    'Other'
];

$errors = [];
$success = false;
$ticketNumber = '';

$values = [
    'requester_name' => '',
    'registration_number' => '',
    'programme' => '',
    'school' => '',
    'study_mode' => '',
    'requester_email' => '',
    'requester_phone' => '',
    'category' => '',
    'subject' => '',
    'description' => ''
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Collect submitted information.
    if ($loggedInStudent) {

        // Use the student's registered account details.
        // Do not trust identity details submitted through the browser.
        $values['requester_name'] = $studentProfile['full_name'];
        $values['registration_number'] = $studentProfile['registration_number'];
        $values['programme'] = $studentProfile['programme'] ?? '';
        $values['school'] = $studentProfile['school'] ?? '';
        $values['study_mode'] = $studentProfile['study_mode'] ?? '';
        $values['requester_email'] = $studentProfile['email'];
        $values['requester_phone'] = $studentProfile['phone'] ?? '';

        // Collect only the ticket information from the form.
        $values['category'] = trim($_POST['category'] ?? '');
        $values['subject'] = trim($_POST['subject'] ?? '');
        $values['description'] = trim($_POST['description'] ?? '');

    } else {

        // Guest students must provide their own contact details.
        foreach ($values as $field => $default) {
            $values[$field] = trim($_POST[$field] ?? '');
        }
    }

    // Check the security token.
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION['csrf_token'], $submittedToken)
    ) {
        $errors[] = 'Your form session has expired. Please refresh the page and try again.';
    }

    // Validate required fields.
    $requiredFields = [
        'requester_name' => 'Full name',
        'registration_number' => 'Registration number',
        'requester_email' => 'Email address',
        'category' => 'Support category',
        'subject' => 'Subject',
        'description' => 'Problem description'
    ];

    foreach ($requiredFields as $field => $label) {
        if ($values[$field] === '') {
            $errors[] = $label . ' is required.';
        }
    }

    // Validate email.
    if (
        $values['requester_email'] !== '' &&
        !filter_var($values['requester_email'], FILTER_VALIDATE_EMAIL)
    ) {
        $errors[] = 'Please enter a valid email address.';
    }

    // Validate category and study mode against allowed options.
    if (
        $values['category'] !== '' &&
        !in_array($values['category'], $categories, true)
    ) {
        $errors[] = 'Please select a valid support category.';
    }

    if (
        $values['study_mode'] !== '' &&
        !in_array($values['study_mode'], $studyModes, true)
    ) {
        $errors[] = 'Please select a valid study mode.';
    }

    // Check field lengths.
    if (strlen($values['requester_name']) > 150) {
        $errors[] = 'The name is too long.';
    }

    if (strlen($values['registration_number']) > 50) {
        $errors[] = 'The registration number is too long.';
    }

    if (strlen($values['requester_email']) > 150) {
        $errors[] = 'The email address is too long.';
    }

    if (strlen($values['subject']) > 200) {
        $errors[] = 'The subject must not exceed 200 characters.';
    }

    if (strlen($values['description']) > 10000) {
        $errors[] = 'The description must not exceed 10,000 characters.';
    }

    // Save the ticket if validation passes.
    if (empty($errors)) {
        try {
            // Generate a unique ticket number.
            $ticketNumber = 'MKU-ICT-' . date('Ymd') . '-' .
                strtoupper(bin2hex(random_bytes(4)));

            $sql = "INSERT INTO tickets (
                        ticket_number,
                        user_id,
                        requester_type,
                        requester_name,
                        registration_number,
                        programme,
                        school,
                        study_mode,
                        requester_email,
                        requester_phone,
                        category,
                        subject,
                        description,
                        priority,
                        status,
                        source
                    ) VALUES (
                        :ticket_number,
                        :user_id,
                        'student',
                        :requester_name,
                        :registration_number,
                        :programme,
                        :school,
                        :study_mode,
                        :requester_email,
                        :requester_phone,
                        :category,
                        :subject,
                        :description,
                        'medium',
                        'submitted',
                        'student_portal'
                    )";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                ':ticket_number' => $ticketNumber,
                ':user_id' => $loggedInStudent
                    ? (int) $studentProfile['id']
                    : null,
                ':requester_name' => $values['requester_name'],
                ':registration_number' => $values['registration_number'],
                ':programme' => $values['programme'] ?: null,
                ':school' => $values['school'] ?: null,
                ':study_mode' => $values['study_mode'] ?: null,
                ':requester_email' => $values['requester_email'],
                ':requester_phone' => $values['requester_phone'] ?: null,
                ':category' => $values['category'],
                ':subject' => $values['subject'],
                ':description' => $values['description']
            ]);

            $success = true;

            // Clear submitted details after successful submission.
            foreach ($values as $field => $default) {
                $values[$field] = '';
            }

            // Generate a fresh token for the next submission.
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        } catch (PDOException $e) {
            error_log('Ticket submission error: ' . $e->getMessage());
            $errors[] = 'We could not submit your ticket at this time. Please try again.';
        }
    }
}

// Escape output before displaying it in HTML.
function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Submit ICT Support Ticket | MKU Embu</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            color: #263238;
        }

        header {
            background: #102f57;
            color: white;
            padding: 20px;
        }

        header h2 {
            margin: 0 0 5px;
        }

        header p {
            margin: 0;
            color: #dce6f2;
        }

        .container {
            max-width: 850px;
            margin: 35px auto;
            padding: 0 18px;
        }

        .form-card {
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.07);
        }

        h1 {
            margin-top: 0;
            color: #102f57;
        }

        .intro {
            color: #64748b;
            line-height: 1.6;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .form-group {
            margin-bottom: 18px;
        }

        .full-width {
            grid-column: 1 / -1;
        }

        label {
            display: block;
            margin-bottom: 7px;
            font-weight: bold;
        }

        input, select, textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 15px;
            background: white;
        }

        textarea {
            min-height: 130px;
            resize: vertical;
        }

        input:focus, select:focus, textarea:focus {
            outline: 2px solid #93c5fd;
            border-color: #2563eb;
        }

        button {
            background: #102f57;
            color: white;
            border: none;
            padding: 14px 24px;
            border-radius: 6px;
            font-size: 16px;
            cursor: pointer;
        }

        button:hover {
            background: #1d4b80;
        }

        .error-box {
            background: #fee2e2;
            color: #991b1b;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        .success-box {
            background: #dcfce7;
            color: #166534;
            padding: 20px;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        .success-box strong {
            font-size: 20px;
        }

        .student-details {
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            padding: 18px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .student-details h3 {
            margin-top: 0;
            color: #102f57;
        }

        .student-details p {
            margin: 9px 0;
            line-height: 1.5;
        }

        .student-details .notice {
            color: #64748b;
            font-size: 14px;
            margin-bottom: 0;
        }

        .back-link {
            display: inline-block;
            margin-top: 20px;
            color: #102f57;
            text-decoration: none;
        }

        footer {
            text-align: center;
            padding: 25px;
            color: #64748b;
        }

        @media (max-width: 650px) {
            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-card {
                padding: 20px;
            }

            .full-width {
                grid-column: auto;
            }
        }
    </style>
</head>

<body>

<header>
    <h2>MKU ICT SUPPORT</h2>
    <p>Mount Kenya University — Embu Centre</p>
</header>

<div class="container">
    <div class="form-card">

        <h1>Submit an ICT Support Request</h1>

        <p class="intro">
            Experiencing an ICT problem? Complete this form and the
            ICT team will review your request. Fields marked with *
            are compulsory.
        </p>

        <?php if ($success): ?>

            <div class="success-box">
                <strong>Ticket submitted successfully!</strong>
                <p>Your ticket number is:</p>
                <h2><?= e($ticketNumber) ?></h2>
                <p>
                    Keep this number safe. You will use it to track
                    your support request.
                </p>
            </div>

            <a href="submit_ticket.php" class="back-link">
                Submit another request
            </a>

        <?php else: ?>

            <?php if (!empty($errors)): ?>
                <div class="error-box">
                    <strong>Please correct the following:</strong>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']) ?>"
                >

                <div class="form-grid">

                    <?php if (!$loggedInStudent): ?>

                        <div class="form-group">
                            <label for="requester_name">Full Name *</label>
                            <input type="text" id="requester_name"
                                   name="requester_name" maxlength="150"
                                   required value="<?= e($values['requester_name']) ?>">
                        </div>

                        <div class="form-group">
                            <label for="registration_number">Registration Number *</label>
                            <input type="text" id="registration_number"
                                   name="registration_number" maxlength="50"
                                   required value="<?= e($values['registration_number']) ?>">
                        </div>

                        <div class="form-group">
                            <label for="programme">Programme / Course</label>
                            <input type="text" id="programme" name="programme"
                                   maxlength="150" value="<?= e($values['programme']) ?>">
                        </div>

                        <div class="form-group">
                            <label for="school">School / Faculty</label>
                            <input type="text" id="school" name="school"
                                   maxlength="150" value="<?= e($values['school']) ?>">
                        </div>

                        <div class="form-group">
                            <label for="study_mode">Study Mode</label>
                            <select id="study_mode" name="study_mode">
                                <option value="">Select study mode</option>
                                <?php foreach ($studyModes as $mode): ?>
                                    <option value="<?= e($mode) ?>"
                                        <?= $values['study_mode'] === $mode ? 'selected' : '' ?>>
                                        <?= e($mode) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="requester_phone">Phone Number</label>
                            <input type="tel" id="requester_phone"
                                   name="requester_phone" maxlength="30"
                                   value="<?= e($values['requester_phone']) ?>">
                        </div>

                        <div class="form-group full-width">
                            <label for="requester_email">Email Address *</label>
                            <input type="email" id="requester_email"
                                   name="requester_email" maxlength="150"
                                   required value="<?= e($values['requester_email']) ?>">
                        </div>

                    <?php else: ?>

                        <div class="form-group full-width student-details">
                            <h3>Student Account Details</h3>

                            <p>
                                <strong>Name:</strong>
                                <?= e($studentProfile['full_name']) ?>
                            </p>

                            <p>
                                <strong>Registration Number:</strong>
                                <?= e($studentProfile['registration_number']) ?>
                            </p>

                            <p>
                                <strong>Programme:</strong>
                                <?= e($studentProfile['programme']) ?>
                            </p>

                            <p>
                                <strong>School:</strong>
                                <?= e($studentProfile['school']) ?>
                            </p>

                            <p>
                                <strong>Study Mode:</strong>
                                <?= e($studentProfile['study_mode']) ?>
                            </p>

                            <p>
                                <strong>Email:</strong>
                                <?= e($studentProfile['email']) ?>
                            </p>

                            <p>
                                <strong>Phone:</strong>
                                <?= e($studentProfile['phone']) ?>
                            </p>

                            <p class="notice">
                                These details are retrieved from your
                                registered student account.
                            </p>
                        </div>

                    <?php endif; ?>

                    <div class="form-group full-width">
                        <label for="category">ICT Support Category *</label>
                        <select id="category" name="category" required>
                            <option value="">Select the problem category</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?= e($category) ?>"
                                    <?= $values['category'] === $category ? 'selected' : '' ?>>
                                    <?= e($category) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group full-width">
                        <label for="subject">Subject / Problem Title *</label>
                        <input type="text" id="subject" name="subject"
                               maxlength="200" required
                               placeholder="e.g. Unable to connect to campus Wi-Fi"
                               value="<?= e($values['subject']) ?>">
                    </div>

                    <div class="form-group full-width">
                        <label for="description">Describe the Problem *</label>
                        <textarea id="description" name="description"
                                  maxlength="10000" required
                                  placeholder="Explain what happened and any error message you received..."><?= e($values['description']) ?></textarea>
                    </div>

                </div>

                <button type="submit">Submit Support Ticket</button>

            </form>

        <?php endif; ?>

        <a href="../index.php" class="back-link">
            &larr; Back to Home
        </a>

    </div>
</div>

<footer>
    &copy; <?= date('Y') ?> Mount Kenya University — Embu Centre
</footer>

</body>
</html>
