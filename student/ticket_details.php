
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

// Only logged-in students can access this page.
if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['user_role'] ?? '') !== 'student'
) {
    header('Location: login.php');
    exit;
}

$studentId = (int) $_SESSION['user_id'];

// Escape output before displaying it.
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Get the ticket ID from the URL or submitted form.
$ticketId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$ticketId && isset($_POST['ticket_id'])) {
    $ticketId = filter_var($_POST['ticket_id'], FILTER_VALIDATE_INT);
}

if (!$ticketId || $ticketId < 1) {
    http_response_code(400);
    exit('Invalid ticket reference.');
}

// Create a CSRF token.
if (empty($_SESSION['student_ticket_csrf'])) {
    $_SESSION['student_ticket_csrf'] = bin2hex(random_bytes(32));
}

// Confirm that this ticket belongs to the logged-in student.
$ticketStmt = $pdo->prepare("
    SELECT *
    FROM tickets
    WHERE id = ?
      AND user_id = ?
      AND requester_type = 'student'
    LIMIT 1
");

$ticketStmt->execute([$ticketId, $studentId]);
$ticket = $ticketStmt->fetch();

if (!$ticket) {
    http_response_code(404);
    exit('Ticket not found or you do not have permission to view it.');
}

// Handle a student's reply.
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    $comment = trim($_POST['comment'] ?? '');

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION['student_ticket_csrf'], $csrfToken)
    ) {
        $error = 'Your session token is invalid. Please refresh the page and try again.';
    } elseif ($comment === '') {
        $error = 'Please enter your message before submitting.';
    } elseif (mb_strlen($comment) > 5000) {
        $error = 'Your message is too long. Please keep it below 5,000 characters.';
    } else {
        try {
            $pdo->beginTransaction();

            // Save the student's message as a public comment.
            // is_internal = 0 means the student and ICT team can see it.
            $commentStmt = $pdo->prepare("
                INSERT INTO ticket_comments
                    (ticket_id, user_id, comment, is_internal)
                VALUES
                    (?, ?, ?, 0)
            ");

            $commentStmt->execute([
                $ticketId,
                $studentId,
                $comment
            ]);

            // Record the reply in the ticket history.
            $historyStmt = $pdo->prepare("
                INSERT INTO ticket_history
                    (ticket_id, changed_by, action, old_value, new_value)
                VALUES
                    (?, ?, 'Student reply added', NULL, NULL)
            ");

            $historyStmt->execute([
                $ticketId,
                $studentId
            ]);

            $pdo->commit();

            // Prevent the message from being submitted again on refresh.
            header('Location: ticket_details.php?id=' . $ticketId);
            exit;

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Student ticket reply error: ' . $e->getMessage());
            $error = 'Your reply could not be submitted. Please try again.';
        }
    }
}

// Retrieve only public comments.
// Internal ICT notes are deliberately excluded.
$commentsStmt = $pdo->prepare("
    SELECT
        tc.comment,
        tc.created_at,
        u.full_name
    FROM ticket_comments tc
    LEFT JOIN users u ON tc.user_id = u.id
    WHERE tc.ticket_id = ?
      AND tc.is_internal = 0
    ORDER BY tc.created_at ASC
");

$commentsStmt->execute([$ticketId]);
$comments = $commentsStmt->fetchAll();

$status = ucwords(str_replace('_', ' ', $ticket['status']));
$priority = ucfirst($ticket['priority']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Ticket Details | MKU ICT Support</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 25px;
            background: #f4f6f9;
            font-family: Arial, sans-serif;
            color: #333;
        }

        .container {
            max-width: 900px;
            margin: 0 auto;
        }

        .header {
            background: #800000;
            color: white;
            padding: 22px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .header h2 {
            margin: 0 0 8px;
        }

        .card {
            background: white;
            padding: 22px;
            margin-bottom: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        }

        .details-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px;
        }

        .detail-label {
            font-size: 13px;
            color: #777;
            margin-bottom: 5px;
        }

        .detail-value {
            font-weight: bold;
        }

        .description {
            background: #f8f8f8;
            padding: 15px;
            border-radius: 6px;
            line-height: 1.6;
            white-space: pre-wrap;
        }

        .status {
            display: inline-block;
            padding: 6px 12px;
            background: #eee;
            border-radius: 20px;
            font-size: 13px;
        }

        .comment {
            border-left: 4px solid #800000;
            background: #f8f8f8;
            padding: 15px;
            margin-bottom: 15px;
            border-radius: 5px;
        }

        .comment-author {
            font-weight: bold;
            margin-bottom: 5px;
        }

        .comment-date {
            font-size: 12px;
            color: #777;
            margin-bottom: 10px;
        }

        .comment-message {
            line-height: 1.6;
            overflow-wrap: anywhere;
        }

        textarea {
            width: 100%;
            min-height: 120px;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 6px;
            font-family: Arial, sans-serif;
            font-size: 15px;
            resize: vertical;
        }

        button {
            background: #800000;
            color: white;
            padding: 12px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            margin-top: 12px;
            font-size: 15px;
        }

        button:hover {
            background: #600000;
        }

        .error {
            background: #ffe5e5;
            color: #a00000;
            padding: 12px;
            border-radius: 5px;
            margin-bottom: 15px;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 18px;
            color: #800000;
            text-decoration: none;
            font-weight: bold;
        }

        .empty {
            color: #777;
            padding: 15px 0;
        }

        @media (max-width: 600px) {
            body {
                padding: 12px;
            }

            .details-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <a href="dashboard.php" class="back-link">
        &larr; Back to Student Dashboard
    </a>

    <div class="header">
        <h2>Ticket Details</h2>
        <div>MKU Embu Centre - ICT Support</div>
    </div>

    <div class="card">
        <h3><?= e($ticket['ticket_number']) ?></h3>

        <div class="details-grid">

            <div>
                <div class="detail-label">Category</div>
                <div class="detail-value"><?= e($ticket['category']) ?></div>
            </div>

            <div>
                <div class="detail-label">Priority</div>
                <div class="detail-value"><?= e($priority) ?></div>
            </div>

            <div>
                <div class="detail-label">Status</div>
                <div class="detail-value">
                    <span class="status"><?= e($status) ?></span>
                </div>
            </div>

            <div>
                <div class="detail-label">Date Submitted</div>
                <div class="detail-value">
                    <?= e($ticket['created_at']) ?>
                </div>
            </div>

            <div>
                <div class="detail-label">Last Updated</div>
                <div class="detail-value">
                    <?= e($ticket['updated_at']) ?>
                </div>
            </div>

        </div>

        <hr>

        <h3><?= e($ticket['subject']) ?></h3>

        <div class="description"><?= e($ticket['description']) ?></div>
    </div>

    <div class="card">
        <h3>Communication History</h3>
        <p>Messages shared between you and the ICT Support Team appear below.</p>

        <?php if (empty($comments)): ?>

            <div class="empty">
                No messages have been shared on this ticket yet.
            </div>

        <?php else: ?>

            <?php foreach ($comments as $comment): ?>

                <div class="comment">

                    <div class="comment-author">
                        <?= e($comment['full_name'] ?: 'ICT Support Team') ?>
                    </div>

                    <div class="comment-date">
                        <?= e($comment['created_at']) ?>
                    </div>

                    <div class="comment-message">
                        <?= nl2br(e($comment['comment'])) ?>
                    </div>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>
    </div>

    <div class="card">
        <h3>Send a Reply</h3>

        <p>
            Use this section to provide additional information or respond
            to the ICT Support Team.
        </p>

        <?php if ($error !== ''): ?>
            <div class="error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="ticket_details.php?id=<?= (int) $ticketId ?>">

            <input
                type="hidden"
                name="ticket_id"
                value="<?= (int) $ticketId ?>"
            >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['student_ticket_csrf']) ?>"
            >

            <label for="comment">Your Message</label>

            <textarea
                name="comment"
                id="comment"
                maxlength="5000"
                required
                placeholder="Type your message or provide additional information..."
            ><?= e($_POST['comment'] ?? '') ?></textarea>

            <button type="submit">Send Reply</button>

        </form>
    </div>

</div>

</body>
</html>
