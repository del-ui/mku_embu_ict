
<?php
require_once __DIR__ . '/../config/database.php';

$ticket = null;
$error = '';

$ticketNumber = trim($_POST['ticket_number'] ?? '');
$registrationNumber = trim($_POST['registration_number'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($ticketNumber !== '' || $registrationNumber !== '')) {

    if ($ticketNumber === '' || $registrationNumber === '') {
        $error = 'Please enter both your ticket number and registration number.';
    } else {
        try {
            $sql = "SELECT
                        ticket_number,
                        requester_name,
                        registration_number,
                        category,
                        subject,
                        description,
                        priority,
                        status,
                        created_at,
                        updated_at
                    FROM tickets
                    WHERE ticket_number = :ticket_number
                    AND registration_number = :registration_number
                    AND requester_type = 'student'
                    LIMIT 1";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':ticket_number' => $ticketNumber,
                ':registration_number' => $registrationNumber
            ]);

            $ticket = $stmt->fetch();

            if (!$ticket) {
                $error = 'No ticket was found using those details. Check your ticket number and registration number.';
            }

        } catch (PDOException $e) {
            error_log('Ticket tracking error: ' . $e->getMessage());
            $error = 'We could not retrieve your ticket. Please try again later.';
        }
    }
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function statusLabel($status) {
    $labels = [
        'submitted' => 'Submitted',
        'open' => 'Open',
        'assigned' => 'Assigned',
        'in_progress' => 'In Progress',
        'resolved' => 'Resolved',
        'closed' => 'Closed'
    ];

    return $labels[$status] ?? 'Unknown';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Track ICT Ticket | MKU Embu</title>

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
            max-width: 760px;
            margin: 40px auto;
            padding: 0 18px;
        }

        .card {
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.07);
        }

        h1 {
            color: #102f57;
            margin-top: 0;
        }

        .intro {
            color: #64748b;
            line-height: 1.6;
        }

        .form-group {
            margin-bottom: 18px;
        }

        label {
            display: block;
            font-weight: bold;
            margin-bottom: 7px;
        }

        input {
            width: 100%;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 15px;
        }

        button {
            background: #102f57;
            color: white;
            border: none;
            padding: 14px 22px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 16px;
        }

        button:hover {
            background: #1d4b80;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
            padding: 14px;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        .ticket-result {
            margin-top: 25px;
            border-top: 1px solid #e2e8f0;
            padding-top: 20px;
        }

        .ticket-result h2 {
            color: #102f57;
            overflow-wrap: anywhere;
        }

        .ticket-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .detail {
            background: #f8fafc;
            padding: 14px;
            border-radius: 6px;
            overflow-wrap: anywhere;
        }

        .detail small {
            color: #64748b;
            display: block;
            margin-bottom: 7px;
        }

        .detail strong {
            color: #102f57;
        }

        .description {
            margin-top: 18px;
            background: #f8fafc;
            padding: 15px;
            border-radius: 6px;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .status {
            display: inline-block;
            padding: 7px 12px;
            background: #dbeafe;
            color: #1e40af;
            border-radius: 20px;
        }

        .back-link {
            display: inline-block;
            margin-top: 22px;
            color: #102f57;
            text-decoration: none;
        }

        footer {
            text-align: center;
            padding: 25px;
            color: #64748b;
        }

        @media(max-width: 600px) {
            .ticket-details {
                grid-template-columns: 1fr;
            }

            .card {
                padding: 20px;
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
    <div class="card">

        <h1>Track Your Support Ticket</h1>

        <p class="intro">
            Enter your ticket number and registration number
            to check the progress of your ICT support request.
        </p>

        <?php if ($error !== ''): ?>
            <div class="error">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">

            <div class="form-group">
                <label for="ticket_number">Ticket Number</label>
                <input type="text"
                       id="ticket_number"
                       name="ticket_number"
                       required
                       maxlength="30"
                       value="<?= e($ticketNumber) ?>"
                       placeholder="e.g. MKU-ICT-20261111-A1B2C3D4">
            </div>

            <div class="form-group">
                <label for="registration_number">Registration Number</label>
                <input type="text"
                       id="registration_number"
                       name="registration_number"
                       required
                       maxlength="50"
                       value="<?= e($registrationNumber) ?>"
                       placeholder="Enter your registration number">
            </div>

            <button type="submit">Track My Ticket</button>

        </form>

        <?php if ($ticket): ?>

            <div class="ticket-result">

                <h2><?= e($ticket['ticket_number']) ?></h2>

                <p>
                    Current status:
                    <span class="status">
                        <?= e(statusLabel($ticket['status'])) ?>
                    </span>
                </p>

                <div class="ticket-details">

                    <div class="detail">
                        <small>Student Name</small>
                        <strong><?= e($ticket['requester_name']) ?></strong>
                    </div>

                    <div class="detail">
                        <small>Support Category</small>
                        <strong><?= e($ticket['category']) ?></strong>
                    </div>

                    <div class="detail">
                        <small>Subject</small>
                        <strong><?= e($ticket['subject']) ?></strong>
                    </div>

                    <div class="detail">
                        <small>Priority</small>
                        <strong><?= e(ucfirst($ticket['priority'])) ?></strong>
                    </div>

                    <div class="detail">
                        <small>Date Submitted</small>
                        <strong><?= e($ticket['created_at']) ?></strong>
                    </div>

                    <div class="detail">
                        <small>Last Updated</small>
                        <strong><?= e($ticket['updated_at']) ?></strong>
                    </div>

                </div>

                <div class="description">
                    <strong>Problem Description</strong>
                    <p><?= e($ticket['description']) ?></p>
                </div>

            </div>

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
