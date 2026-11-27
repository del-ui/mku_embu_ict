
<?php
require_once __DIR__ . '/../includes/auth_check.php';
requireRole(['ict_officer', 'admin']);

require_once __DIR__ . '/../config/database.php';

// Start a CSRF-protected session token.
if (empty($_SESSION['ticket_csrf'])) {
    $_SESSION['ticket_csrf'] = bin2hex(random_bytes(32));
}

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$ticketId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$ticketId || $ticketId < 1) {
    http_response_code(400);
    exit('Invalid ticket reference.');
}

$errors = [];
$success = '';

$allowedStatuses = [
    'submitted',
    'open',
    'assigned',
    'in_progress',
    'resolved',
    'closed'
];

$allowedPriorities = [
    'low',
    'medium',
    'high',
    'urgent'
];

// Load active ICT officers and administrators for assignment.
$officers = $pdo->query(
    "SELECT id, full_name, role
     FROM users
     WHERE role IN ('ict_officer', 'admin')
     AND account_status = 'active'
     ORDER BY full_name"
)->fetchAll();

// Process management actions.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['ticket_csrf'], $submittedToken)) {
        $errors[] = 'Your session has expired. Refresh the page and try again.';
    } else {

        $action = $_POST['action'] ?? '';

        try {
            if ($action === 'update_ticket') {

                $newStatus = $_POST['status'] ?? '';
                $newPriority = $_POST['priority'] ?? '';
                $assignedValue = $_POST['assigned_to'] ?? '';

                if (!in_array($newStatus, $allowedStatuses, true)) {
                    $errors[] = 'Please select a valid ticket status.';
                }

                if (!in_array($newPriority, $allowedPriorities, true)) {
                    $errors[] = 'Please select a valid priority.';
                }

                $assignedTo = null;

                if ($assignedValue !== '') {
                    $assignedTo = filter_var(
                        $assignedValue,
                        FILTER_VALIDATE_INT
                    );

                    if (!$assignedTo || $assignedTo < 1) {
                        $errors[] = 'Invalid officer selection.';
                    } else {
                        $checkOfficer = $pdo->prepare(
                            "SELECT id FROM users
                             WHERE id = :id
                             AND role IN ('ict_officer', 'admin')
                             AND account_status = 'active'
                             LIMIT 1"
                        );

                        $checkOfficer->execute([':id' => $assignedTo]);

                        if (!$checkOfficer->fetch()) {
                            $errors[] = 'The selected officer is not active or authorised.';
                        }
                    }
                }

                if (empty($errors)) {
                    $pdo->beginTransaction();

                    $currentStmt = $pdo->prepare(
                        "SELECT status, priority, assigned_to
                         FROM tickets
                         WHERE id = :id
                         FOR UPDATE"
                    );

                    $currentStmt->execute([':id' => $ticketId]);
                    $current = $currentStmt->fetch();

                    if (!$current) {
                        throw new RuntimeException('Ticket not found.');
                    }

                    $updateStmt = $pdo->prepare(
                        "UPDATE tickets
                         SET status = :status,
                             priority = :priority,
                             assigned_to = :assigned_to
                         WHERE id = :id"
                    );

                    $updateStmt->execute([
                        ':status' => $newStatus,
                        ':priority' => $newPriority,
                        ':assigned_to' => $assignedTo,
                        ':id' => $ticketId
                    ]);

                    $historyStmt = $pdo->prepare(
                        "INSERT INTO ticket_history
                         (ticket_id, changed_by, action, old_value, new_value)
                         VALUES (:ticket_id, :changed_by, :action, :old_value, :new_value)"
                    );

                    // Record status change.
                    if ($current['status'] !== $newStatus) {
                        $historyStmt->execute([
                            ':ticket_id' => $ticketId,
                            ':changed_by' => $_SESSION['user_id'],
                            ':action' => 'Status changed',
                            ':old_value' => $current['status'],
                            ':new_value' => $newStatus
                        ]);
                    }

                    // Record priority change.
                    if ($current['priority'] !== $newPriority) {
                        $historyStmt->execute([
                            ':ticket_id' => $ticketId,
                            ':changed_by' => $_SESSION['user_id'],
                            ':action' => 'Priority changed',
                            ':old_value' => $current['priority'],
                            ':new_value' => $newPriority
                        ]);
                    }

                    // Record assignment change.
                    $oldAssignee = $current['assigned_to'] === null
                        ? null
                        : (string)$current['assigned_to'];

                    $newAssignee = $assignedTo === null
                        ? null
                        : (string)$assignedTo;

                    if ($oldAssignee !== $newAssignee) {
                        $historyStmt->execute([
                            ':ticket_id' => $ticketId,
                            ':changed_by' => $_SESSION['user_id'],
                            ':action' => 'Ticket assignment changed',
                            ':old_value' => $oldAssignee,
                            ':new_value' => $newAssignee
                        ]);
                    }

                    $pdo->commit();

                    $success = 'Ticket details updated successfully.';
                }

            } elseif ($action === 'add_note') {

                $note = trim($_POST['note'] ?? '');

                if ($note === '') {
                    $errors[] = 'Please enter a note before saving.';
                } elseif (strlen($note) > 5000) {
                    $errors[] = 'The note must not exceed 5,000 characters.';
                }

                if (empty($errors)) {
                    $pdo->beginTransaction();

                    $checkTicket = $pdo->prepare(
                        "SELECT id FROM tickets WHERE id = :id FOR UPDATE"
                    );
                    $checkTicket->execute([':id' => $ticketId]);

                    if (!$checkTicket->fetch()) {
                        throw new RuntimeException('Ticket not found.');
                    }

                    $noteStmt = $pdo->prepare(
                        "INSERT INTO ticket_comments
                         (ticket_id, user_id, comment, is_internal)
                         VALUES (:ticket_id, :user_id, :comment, TRUE)"
                    );

                    $noteStmt->execute([
                        ':ticket_id' => $ticketId,
                        ':user_id' => $_SESSION['user_id'],
                        ':comment' => $note
                    ]);

                    $historyStmt = $pdo->prepare(
                        "INSERT INTO ticket_history
                         (ticket_id, changed_by, action, new_value)
                         VALUES (:ticket_id, :changed_by, 'Internal note added', 'Internal note recorded')"
                    );

                    $historyStmt->execute([
                        ':ticket_id' => $ticketId,
                        ':changed_by' => $_SESSION['user_id']
                    ]);

                    $pdo->commit();

                    $success = 'Internal note added successfully.';
                }

            } elseif ($action === 'add_public_reply') {

                $reply = trim($_POST['public_reply'] ?? '');

                if ($reply === '') {
                    $errors[] = 'Please enter a message before sending.';
                } elseif (strlen($reply) > 5000) {
                    $errors[] = 'The public reply must not exceed 5,000 characters.';
                }

                if (empty($errors)) {
                    $pdo->beginTransaction();

                    $checkTicket = $pdo->prepare(
                        "SELECT id FROM tickets WHERE id = :id FOR UPDATE"
                    );
                    $checkTicket->execute([':id' => $ticketId]);

                    if (!$checkTicket->fetch()) {
                        throw new RuntimeException('Ticket not found.');
                    }

                    $replyStmt = $pdo->prepare(
                        "INSERT INTO ticket_comments
                         (ticket_id, user_id, comment, is_internal)
                         VALUES (:ticket_id, :user_id, :comment, FALSE)"
                    );

                    $replyStmt->execute([
                        ':ticket_id' => $ticketId,
                        ':user_id' => $_SESSION['user_id'],
                        ':comment' => $reply
                    ]);

                    $historyStmt = $pdo->prepare(
                        "INSERT INTO ticket_history
                         (ticket_id, changed_by, action, new_value)
                         VALUES (:ticket_id, :changed_by, 'Public reply sent', 'Public reply recorded')"
                    );

                    $historyStmt->execute([
                        ':ticket_id' => $ticketId,
                        ':changed_by' => $_SESSION['user_id']
                    ]);

                    $pdo->commit();

                    $success = 'Public reply sent successfully. The student can now view it.';
                }

            } else {
                $errors[] = 'Invalid action.';
            }

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Ticket management error: ' . $e->getMessage());

            if ($e instanceof RuntimeException) {
                $errors[] = $e->getMessage();
            } else {
                $errors[] = 'The operation could not be completed. Please try again.';
            }
        }
    }
}

// Reload ticket information after any update.
$ticketStmt = $pdo->prepare(
    "SELECT t.*, u.full_name AS assigned_name
     FROM tickets t
     LEFT JOIN users u ON t.assigned_to = u.id
     WHERE t.id = :id
     LIMIT 1"
);

$ticketStmt->execute([':id' => $ticketId]);
$ticket = $ticketStmt->fetch();

if (!$ticket) {
    http_response_code(404);
    exit('Ticket not found.');
}

// Load internal notes only.
$notesStmt = $pdo->prepare(
    "SELECT c.comment, c.created_at, u.full_name
     FROM ticket_comments c
     LEFT JOIN users u ON c.user_id = u.id
     WHERE c.ticket_id = :ticket_id
     AND c.is_internal = TRUE
     ORDER BY c.created_at DESC"
);

$notesStmt->execute([':ticket_id' => $ticketId]);
$notes = $notesStmt->fetchAll();

// Load public replies only. These are visible to the student as well as ICT staff.
$publicRepliesStmt = $pdo->prepare(
    "SELECT c.comment, c.created_at, u.full_name
     FROM ticket_comments c
     LEFT JOIN users u ON c.user_id = u.id
     WHERE c.ticket_id = :ticket_id
     AND c.is_internal = FALSE
     ORDER BY c.created_at ASC"
);

$publicRepliesStmt->execute([':ticket_id' => $ticketId]);
$publicReplies = $publicRepliesStmt->fetchAll();

// Load ticket history.
$historyStmt = $pdo->prepare(
    "SELECT h.action, h.old_value, h.new_value,
            h.created_at, u.full_name
     FROM ticket_history h
     LEFT JOIN users u ON h.changed_by = u.id
     WHERE h.ticket_id = :ticket_id
     ORDER BY h.created_at DESC"
);

$historyStmt->execute([':ticket_id' => $ticketId]);
$history = $historyStmt->fetchAll();

$statusLabels = [
    'submitted' => 'Submitted',
    'open' => 'Open',
    'assigned' => 'Assigned',
    'in_progress' => 'In Progress',
    'resolved' => 'Resolved',
    'closed' => 'Closed'
];

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Ticket | MKU Embu ICT</title>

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
            padding: 20px 25px;
        }

        header h2 { margin: 0; }

        .container {
            max-width: 1100px;
            margin: 30px auto;
            padding: 0 18px;
        }

        .card {
            background: white;
            padding: 25px;
            border-radius: 9px;
            margin-bottom: 22px;
            box-shadow: 0 2px 10px rgba(0,0,0,.05);
        }

        h1, h2 { color: #102f57; }

        .details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        .detail {
            padding: 13px;
            background: #f8fafc;
            border-radius: 6px;
            overflow-wrap: anywhere;
        }

        .detail small {
            display: block;
            color: #64748b;
            margin-bottom: 6px;
        }

        label {
            display: block;
            font-weight: bold;
            margin: 15px 0 7px;
        }

        select, textarea {
            width: 100%;
            padding: 11px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 15px;
        }

        textarea {
            min-height: 110px;
            resize: vertical;
        }

        button {
            margin-top: 18px;
            padding: 12px 20px;
            background: #102f57;
            color: white;
            border: 0;
            border-radius: 6px;
            cursor: pointer;
        }

        button:hover { background: #1d4b80; }

        .message {
            padding: 13px;
            border-radius: 6px;
            margin-bottom: 18px;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        .note, .history-item, .public-reply {
            padding: 14px;
            background: #f8fafc;
            border-left: 4px solid #64748b;
            margin-bottom: 12px;
            border-radius: 4px;
        }

        .public-reply {
            background: #eff6ff;
            border-left-color: #2563eb;
        }

        .muted {
            color: #64748b;
            font-size: 13px;
        }

        .back {
            display: inline-block;
            margin-bottom: 18px;
            color: #102f57;
            text-decoration: none;
        }

        @media(max-width: 650px) {
            .details { grid-template-columns: 1fr; }
        }
    </style>
</head>

<body>

<header>
    <h2>MKU ICT SUPPORT — EMBU CENTRE</h2>
    <p>Ticket Management</p>
</header>

<main class="container">

    <a class="back" href="dashboard.php">&larr; Back to Dashboard</a>

    <?php if ($success !== ''): ?>
        <div class="message success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="message error">
            <strong>Please check the following:</strong>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <section class="card">
        <h1>Ticket: <?= e($ticket['ticket_number']) ?></h1>

        <div class="details">
            <div class="detail">
                <small>Student Name</small>
                <strong><?= e($ticket['requester_name']) ?></strong>
            </div>

            <div class="detail">
                <small>Registration Number</small>
                <strong><?= e($ticket['registration_number']) ?></strong>
            </div>

            <div class="detail">
                <small>Email</small>
                <strong><?= e($ticket['requester_email']) ?></strong>
            </div>

            <div class="detail">
                <small>Phone</small>
                <strong><?= e($ticket['requester_phone'] ?: 'Not provided') ?></strong>
            </div>

            <div class="detail">
                <small>Programme</small>
                <strong><?= e($ticket['programme'] ?: 'Not provided') ?></strong>
            </div>

            <div class="detail">
                <small>School / Faculty</small>
                <strong><?= e($ticket['school'] ?: 'Not provided') ?></strong>
            </div>

            <div class="detail">
                <small>Study Mode</small>
                <strong><?= e($ticket['study_mode'] ?: 'Not provided') ?></strong>
            </div>

            <div class="detail">
                <small>Category</small>
                <strong><?= e($ticket['category']) ?></strong>
            </div>

            <div class="detail">
                <small>Subject</small>
                <strong><?= e($ticket['subject']) ?></strong>
            </div>

            <div class="detail">
                <small>Current Status</small>
                <strong><?= e($statusLabels[$ticket['status']] ?? $ticket['status']) ?></strong>
            </div>

            <div class="detail">
                <small>Priority</small>
                <strong><?= e(ucfirst($ticket['priority'])) ?></strong>
            </div>

            <div class="detail">
                <small>Assigned Officer</small>
                <strong><?= e($ticket['assigned_name'] ?: 'Not assigned') ?></strong>
            </div>
        </div>

        <h3>Problem Description</h3>
        <p><?= nl2br(e($ticket['description'])) ?></p>

        <p class="muted">
            Submitted: <?= e($ticket['created_at']) ?>
            | Last updated: <?= e($ticket['updated_at']) ?>
        </p>
    </section>

    <section class="card">
        <h2>Update Ticket</h2>

        <form method="POST">
            <input type="hidden" name="csrf_token"
                   value="<?= e($_SESSION['ticket_csrf']) ?>">
            <input type="hidden" name="action" value="update_ticket">

            <label for="status">Ticket Status</label>
            <select name="status" id="status" required>
                <?php foreach ($statusLabels as $value => $label): ?>
                    <option value="<?= e($value) ?>"
                        <?= $ticket['status'] === $value ? 'selected' : '' ?>>
                        <?= e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="priority">Priority</label>
            <select name="priority" id="priority" required>
                <?php foreach ($allowedPriorities as $priority): ?>
                    <option value="<?= e($priority) ?>"
                        <?= $ticket['priority'] === $priority ? 'selected' : '' ?>>
                        <?= e(ucfirst($priority)) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="assigned_to">Assign to ICT Officer</label>
            <select name="assigned_to" id="assigned_to">
                <option value="">Not assigned</option>

                <?php foreach ($officers as $officer): ?>
                    <option value="<?= (int)$officer['id'] ?>"
                        <?= (int)$ticket['assigned_to'] === (int)$officer['id'] ? 'selected' : '' ?>>
                        <?= e($officer['full_name']) ?>
                        (<?= e(str_replace('_', ' ', $officer['role'])) ?>)
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit">Save Ticket Changes</button>
        </form>
    </section>

    <section class="card">
        <h2>Public Reply to Student</h2>
        <p class="muted">
            Messages sent here are visible to the student in their ticket details page.
            Do not include confidential internal information.
        </p>

        <form method="POST">
            <input type="hidden" name="csrf_token"
                   value="<?= e($_SESSION['ticket_csrf']) ?>">
            <input type="hidden" name="action" value="add_public_reply">

            <label for="public_reply">Message to Student</label>
            <textarea name="public_reply" id="public_reply" maxlength="5000"
                      placeholder="Write an update, request more information, or explain the action taken..."
                      required></textarea>

            <button type="submit">Send Public Reply</button>
        </form>

        <h3>Public Conversation</h3>

        <?php if (empty($publicReplies)): ?>
            <p class="muted">No public replies have been sent yet.</p>
        <?php else: ?>
            <?php foreach ($publicReplies as $reply): ?>
                <div class="public-reply">
                    <p><?= nl2br(e($reply['comment'])) ?></p>
                    <div class="muted">
                        <?= e($reply['full_name'] ?: 'Former user') ?>
                        | <?= e($reply['created_at']) ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Internal ICT Notes</h2>
        <p class="muted">
            These notes are for ICT staff only and are not visible to students.
        </p>

        <form method="POST">
            <input type="hidden" name="csrf_token"
                   value="<?= e($_SESSION['ticket_csrf']) ?>">
            <input type="hidden" name="action" value="add_note">

            <label for="note">Add Progress Note</label>
            <textarea name="note" id="note" maxlength="5000"
                      placeholder="Record troubleshooting steps, findings or actions taken..."></textarea>

            <button type="submit">Save Internal Note</button>
        </form>

        <h3>Previous Notes</h3>

        <?php if (empty($notes)): ?>
            <p class="muted">No internal notes have been added.</p>
        <?php else: ?>
            <?php foreach ($notes as $note): ?>
                <div class="note">
                    <p><?= nl2br(e($note['comment'])) ?></p>
                    <div class="muted">
                        <?= e($note['full_name'] ?: 'Former user') ?>
                        | <?= e($note['created_at']) ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Ticket History</h2>

        <?php if (empty($history)): ?>
            <p class="muted">No history has been recorded yet.</p>
        <?php else: ?>
            <?php foreach ($history as $item): ?>
                <div class="history-item">
                    <strong><?= e($item['action']) ?></strong>

                    <?php if ($item['old_value'] !== null): ?>
                        <p class="muted">
                            Previous value: <?= e($item['old_value']) ?>
                        </p>
                    <?php endif; ?>

                    <?php if ($item['new_value'] !== null): ?>
                        <p class="muted">
                            New value: <?= e($item['new_value']) ?>
                        </p>
                    <?php endif; ?>

                    <div class="muted">
                        <?= e($item['full_name'] ?: 'Former user') ?>
                        | <?= e($item['created_at']) ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

</main>

</body>
</html>
