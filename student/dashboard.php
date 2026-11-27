
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['user_role'] ?? '') !== 'student'
) {
    header('Location: login.php');
    exit;
}

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$userId = (int)$_SESSION['user_id'];

$stmt = $pdo->prepare(
    "SELECT id, ticket_number, category, subject, priority, status,
            created_at, updated_at
     FROM tickets
     WHERE user_id = ?
     AND requester_type = 'student'
     ORDER BY created_at DESC"
);

$stmt->execute([$userId]);
$tickets = $stmt->fetchAll();

$totalTickets = count($tickets);
$openTickets = 0;
$resolvedTickets = 0;

foreach ($tickets as $ticket) {
    if (in_array($ticket['status'], ['submitted', 'open', 'assigned', 'in_progress'], true)) {
        $openTickets++;
    }

    if (in_array($ticket['status'], ['resolved', 'closed'], true)) {
        $resolvedTickets++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Student Dashboard | MKU ICT Support</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f3f5f8;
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

        h2 { color: #123b70; }

        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 15px;
            margin: 25px 0;
        }

        .stat {
            background: #eef3f9;
            padding: 18px;
            border-radius: 6px;
        }

        .stat strong {
            display: block;
            font-size: 25px;
            color: #123b70;
            margin-top: 8px;
        }

        .actions {
            margin: 20px 0;
        }

        .actions a {
            display: inline-block;
            background: #123b70;
            color: white;
            padding: 11px 16px;
            text-decoration: none;
            border-radius: 4px;
            margin: 4px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }

        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }

        th {
            background: #123b70;
            color: white;
        }

        td a {
            color: #123b70;
            font-weight: bold;
            text-decoration: none;
        }

        td a:hover {
            text-decoration: underline;
        }

        .table-wrap { overflow-x: auto; }

        .status { text-transform: capitalize; }

        @media(max-width: 650px) {
            body { padding: 10px; }
            .container { padding: 15px; }
        }
    </style>
</head>
<body>

<div class="container">

    <h2>Welcome, <?= e($_SESSION['user_name']) ?></h2>
    <p>This is your personal MKU Embu ICT Support dashboard.</p>

    <div class="actions">
        <a href="submit_ticket.php">Submit a Ticket</a>
        <a href="track_ticket.php">Track a Ticket</a>
        <a href="logout.php">Log Out</a>
    </div>

    <div class="stats">
        <div class="stat">
            Total Tickets
            <strong><?= $totalTickets ?></strong>
        </div>

        <div class="stat">
            Active Tickets
            <strong><?= $openTickets ?></strong>
        </div>

        <div class="stat">
            Resolved / Closed
            <strong><?= $resolvedTickets ?></strong>
        </div>
    </div>

    <h3>My Support Tickets</h3>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Ticket Number</th>
                    <th>Category</th>
                    <th>Subject</th>
                    <th>Priority</th>
                    <th>Status</th>
                    <th>Date Submitted</th>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($tickets as $ticket): ?>
                    <tr>
                        <td>
                            <a href="ticket_details.php?id=<?= (int)$ticket['id'] ?>">
                                <?= e($ticket['ticket_number']) ?>
                            </a>
                        </td>

                        <td><?= e($ticket['category']) ?></td>
                        <td><?= e($ticket['subject']) ?></td>
                        <td><?= e($ticket['priority']) ?></td>
                        <td class="status"><?= e($ticket['status']) ?></td>
                        <td><?= e($ticket['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$tickets): ?>
                    <tr>
                        <td colspan="6">
                            You have not submitted any tickets through your account yet.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</div>

</body>
</html>
