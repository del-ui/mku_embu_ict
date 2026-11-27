
<?php
require_once __DIR__ . '/../includes/auth_check.php';
requireRole(['ict_officer', 'admin']);

require_once __DIR__ . '/../config/database.php';

try {
    $totalTickets = (int)$pdo->query(
        "SELECT COUNT(*) FROM tickets"
    )->fetchColumn();

    $pendingTickets = (int)$pdo->query(
        "SELECT COUNT(*) FROM tickets
         WHERE status IN ('submitted', 'open')"
    )->fetchColumn();

    $inProgressTickets = (int)$pdo->query(
        "SELECT COUNT(*) FROM tickets
         WHERE status IN ('assigned', 'in_progress')"
    )->fetchColumn();

    $resolvedTickets = (int)$pdo->query(
        "SELECT COUNT(*) FROM tickets
         WHERE status IN ('resolved', 'closed')"
    )->fetchColumn();

    $recentTickets = $pdo->query(
        "SELECT id, ticket_number, requester_name, registration_number,
                category, subject, priority, status, created_at
         FROM tickets
         ORDER BY created_at DESC
         LIMIT 10"
    )->fetchAll();

} catch (PDOException $e) {
    error_log('Dashboard query error: ' . $e->getMessage());
    exit('The dashboard could not load its data. Please try again later.');
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function displayStatus($status) {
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
    <title>ICT Dashboard | MKU Embu</title>

    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            color: #263238;
        }

        .topbar {
            background: #102f57;
            color: white;
            padding: 20px 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }

        .topbar h2 { margin: 0; }
        .topbar p { margin: 6px 0 0; color: #dce6f2; }

        .logout {
            color: white;
            text-decoration: none;
            border: 1px solid white;
            padding: 9px 14px;
            border-radius: 5px;
        }

        .container {
            max-width: 1250px;
            margin: 30px auto;
            padding: 0 20px;
        }

        .welcome { margin-bottom: 25px; }
        .welcome h1 { color: #102f57; margin-bottom: 7px; }

        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 22px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,.05);
        }

        .stat-card p {
            color: #64748b;
            margin: 0 0 12px;
        }

        .stat-card h2 {
            color: #102f57;
            font-size: 30px;
            margin: 0;
        }

        .table-card {
            background: white;
            padding: 22px;
            border-radius: 8px;
            overflow-x: auto;
            box-shadow: 0 2px 10px rgba(0,0,0,.05);
        }

        .table-card h2 { color: #102f57; }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }

        th, td {
            padding: 13px 10px;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
            font-size: 14px;
        }

        th {
            background: #f8fafc;
            color: #475569;
        }

        .status {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            background: #dbeafe;
            color: #1e40af;
            font-size: 12px;
        }

        .empty {
            text-align: center;
            color: #64748b;
            padding: 25px;
        }

        footer {
            text-align: center;
            color: #64748b;
            padding: 25px;
        }

        @media(max-width: 850px) {
            .stats { grid-template-columns: repeat(2, 1fr); }
        }

        @media(max-width: 480px) {
            .stats { grid-template-columns: 1fr; }
        }
    </style>
</head>

<body>

<header class="topbar">
    <div>
        <h2>MKU ICT SUPPORT</h2>
        <p>Embu Centre — ICT Management</p>
    </div>
    <a class ="logout" href="users.php">Manage ICT Users</a>
    <a class="logout" href="../auth/logout.php">Sign Out</a>
    
</header>

<main class="container">

    <section class="welcome">
        <h1>ICT Dashboard</h1>
        <p>
            Welcome, <?= e($_SESSION['user_name'] ?? 'ICT Officer') ?>.
            You are signed in as <?= e(ucwords(str_replace('_', ' ', $_SESSION['user_role']))) ?>.
        </p>
    </section>

    <section class="stats">

        <div class="stat-card">
            <p>Total Tickets</p>
            <h2><?= $totalTickets ?></h2>
        </div>

        <div class="stat-card">
            <p>Awaiting Attention</p>
            <h2><?= $pendingTickets ?></h2>
        </div>

        <div class="stat-card">
            <p>Being Handled</p>
            <h2><?= $inProgressTickets ?></h2>
        </div>

        <div class="stat-card">
            <p>Resolved / Closed</p>
            <h2><?= $resolvedTickets ?></h2>
        </div>

    </section>

    <section class="table-card">
        <h2>Recent Support Requests</h2>

        <?php if (empty($recentTickets)): ?>
            <p class="empty">No support tickets have been submitted yet.</p>
        <?php else: ?>

            <table>
                <thead>
                    <tr>
                        <th>Ticket Number</th>
                        <th>Student</th>
                        <th>Registration No.</th>
                        <th>Category</th>
                        <th>Subject</th>
                        <th>Priority</th>
                        <th>Status</th>
                        <th>Date Submitted</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($recentTickets as $ticket): ?>
                        <tr>
                            <td>
                                <a href="ticket_details.php?id=<?= (int)$ticket['id'] ?>">
                                    <?= e($ticket['ticket_number']) ?>
                                </a>
                            </td>
                            <td><?= e($ticket['requester_name']) ?></td>
                            <td><?= e($ticket['registration_number']) ?></td>
                            <td><?= e($ticket['category']) ?></td>
                            <td><?= e($ticket['subject']) ?></td>
                            <td><?= e(ucfirst($ticket['priority'])) ?></td>
                            <td>
                                <span class="status">
                                    <?= e(displayStatus($ticket['status'])) ?>
                                </span>
                            </td>
                            <td><?= e($ticket['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

        <?php endif; ?>
    </section>

</main>

<footer>
    &copy; <?= date('Y') ?> Mount Kenya University — Embu Centre
</footer>

</body>
</html>
