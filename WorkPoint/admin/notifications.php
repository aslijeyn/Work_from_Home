
<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();

if (!isAdmin()) {
    redirect('user_dashboard.php');
}

$conn = db();
$admin = currentUser();
$adminId = (int) $admin['id'];

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['notifications_csrf'])) {
    $_SESSION['notifications_csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['notifications_csrf'];
$message = '';
$messageType = 'success';

$validTypes = [
    'General',
    'Task',
    'Attendance',
    'Leave',
    'Announcement',
    'System'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrf, $token)) {
        $message = 'Invalid request. Please refresh the page.';
        $messageType = 'error';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'send') {
            $title = trim($_POST['title'] ?? '');
            $notificationMessage = trim($_POST['message'] ?? '');
            $type = $_POST['notification_type'] ?? 'General';
            $recipient = $_POST['recipient'] ?? 'all';

            if ($title === '' || $notificationMessage === '') {
                $message = 'Please complete the title and message.';
                $messageType = 'error';
            } elseif (!in_array($type, $validTypes, true)) {
                $message = 'Invalid notification type.';
                $messageType = 'error';
            } else {
                if ($recipient === 'all') {
                    $employeeResult = $conn->query(
                        "SELECT id FROM users WHERE role = 'employee'"
                    );

                    $employeeIds = [];

                    while ($employee = $employeeResult->fetch_assoc()) {
                        $employeeIds[] = (int) $employee['id'];
                    }
                } else {
                    $employeeId = (int) $recipient;

                    $employeeStmt = $conn->prepare(
                        "SELECT id FROM users
                         WHERE id = ? AND role = 'employee'"
                    );
                    $employeeStmt->bind_param('i', $employeeId);
                    $employeeStmt->execute();

                    $employee = $employeeStmt->get_result()->fetch_assoc();
                    $employeeStmt->close();

                    $employeeIds = $employee ? [(int) $employee['id']] : [];
                }

                if (empty($employeeIds)) {
                    $message = 'No valid employee recipient was found.';
                    $messageType = 'error';
                } else {
                    $conn->begin_transaction();

                    try {
                        $stmt = $conn->prepare(
                            "INSERT INTO notifications
                             (user_id, sender_id, title, message,
                              notification_type, is_read)
                             VALUES (?, ?, ?, ?, ?, 0)"
                        );

                        foreach ($employeeIds as $employeeId) {
                            $stmt->bind_param(
                                'iisss',
                                $employeeId,
                                $adminId,
                                $title,
                                $notificationMessage,
                                $type
                            );

                            if (!$stmt->execute()) {
                                throw new Exception(
                                    'Unable to send notification.'
                                );
                            }
                        }

                        $stmt->close();
                        $conn->commit();

                        logActivity(
                            'Sent notification: ' . $title
                        );

                        redirect('admin/notifications.php');
                    } catch (Throwable $e) {
                        $conn->rollback();
                        $message = 'Notification sending failed. Please try again.';
                        $messageType = 'error';
                    }
                }
            }
        }

        if ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);

            if ($id > 0) {
                $stmt = $conn->prepare(
                    "DELETE FROM notifications WHERE id = ?"
                );
                $stmt->bind_param('i', $id);

                if ($stmt->execute()) {
                    logActivity('Deleted notification #' . $id);
                    redirect('admin/notifications.php');
                } else {
                    $message = 'Unable to delete notification.';
                    $messageType = 'error';
                }

                $stmt->close();
            }
        }
    }
}

$employees = [];

$employeeResult = $conn->query(
    "SELECT id, name, email
     FROM users
     WHERE role = 'employee'
     ORDER BY name ASC"
);

while ($employee = $employeeResult->fetch_assoc()) {
    $employees[] = $employee;
}

$search = trim($_GET['search'] ?? '');
$typeFilter = $_GET['type'] ?? 'All';
$readFilter = $_GET['read'] ?? 'All';

$sql = "SELECT
            n.*,
            recipient.name AS recipient_name,
            recipient.email AS recipient_email,
            sender.name AS sender_name
        FROM notifications n
        LEFT JOIN users recipient ON recipient.id = n.user_id
        LEFT JOIN users sender ON sender.id = n.sender_id
        WHERE 1=1";

$params = [];
$types = '';

if ($search !== '') {
    $sql .= " AND (
        n.title LIKE ?
        OR n.message LIKE ?
        OR recipient.name LIKE ?
    )";

    $term = '%' . $search . '%';

    $params[] = $term;
    $params[] = $term;
    $params[] = $term;

    $types .= 'sss';
}

if (in_array($typeFilter, $validTypes, true)) {
    $sql .= " AND n.notification_type = ?";
    $params[] = $typeFilter;
    $types .= 's';
}

if ($readFilter === 'Read') {
    $sql .= " AND n.is_read = 1";
} elseif ($readFilter === 'Unread') {
    $sql .= " AND n.is_read = 0";
}

$sql .= " ORDER BY n.created_at DESC LIMIT 300";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$notifications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$statsResult = $conn->query(
    "SELECT
        COUNT(*) AS total,
        SUM(is_read = 1) AS read_count,
        SUM(is_read = 0) AS unread_count,
        COUNT(DISTINCT user_id) AS recipients
     FROM notifications"
);

$stats = $statsResult->fetch_assoc();

function notificationTypeClass(string $type): string
{
    $classes = [
        'General' => 'general',
        'Task' => 'task',
        'Attendance' => 'attendance',
        'Leave' => 'leave',
        'Announcement' => 'announcement',
        'System' => 'system'
    ];

    return $classes[$type] ?? 'general';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications | WorkPoint</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #0B1930;
            color: #EAF1FB;
            font-family: 'DM Sans', sans-serif;
        }

        .main-content {
            width: calc(100% - 270px);
            margin-left: 270px;
            min-height: 100vh;
            padding: 34px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 28px;
        }

        .page-title {
            font-family: 'Manrope', sans-serif;
            font-size: 27px;
            font-weight: 800;
            margin: 0 0 7px;
        }

        .page-subtitle {
            color: #8FA6C4;
            font-size: 13px;
            margin: 0;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 24px;
        }

        .stat-card {
            background: linear-gradient(145deg, #142C4C, #10233F);
            border: 1px solid #254264;
            border-radius: 15px;
            padding: 20px;
        }

        .stat-label {
            color: #91A8C5;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .7px;
        }

        .stat-number {
            margin-top: 12px;
            font-family: 'Manrope', sans-serif;
            font-size: 27px;
            font-weight: 800;
        }

        .panel {
            background: #10233F;
            border: 1px solid #254264;
            border-radius: 16px;
            overflow: hidden;
            margin-bottom: 23px;
        }

        .panel-header {
            padding: 21px 23px;
            border-bottom: 1px solid #254264;
        }

        .panel-title {
            margin: 0;
            font-family: 'Manrope', sans-serif;
            font-size: 16px;
            font-weight: 800;
        }

        .panel-body {
            padding: 23px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 17px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .form-group.full {
            grid-column: 1 / -1;
        }

        label {
            color: #B8CBE2;
            font-size: 12px;
            font-weight: 700;
        }

        input, select, textarea {
            width: 100%;
            background: #0B1930;
            border: 1px solid #294566;
            border-radius: 9px;
            padding: 12px;
            color: #EAF1FB;
            font-family: inherit;
            font-size: 13px;
            outline: none;
        }

        input:focus, select:focus, textarea:focus {
            border-color: #4385F5;
            box-shadow: 0 0 0 3px rgba(37,99,235,.12);
        }

        textarea {
            min-height: 125px;
            resize: vertical;
            line-height: 1.6;
        }

        .primary-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            border: 0;
            background: linear-gradient(135deg, #2563EB, #1D4ED8);
            color: white;
            padding: 12px 19px;
            border-radius: 9px;
            font-size: 13px;
            font-weight: 800;
            cursor: pointer;
        }

        .primary-btn:hover {
            filter: brightness(1.12);
        }

        .form-actions {
            margin-top: 19px;
        }

        .alert {
            padding: 13px 16px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .alert-error {
            color: #FFB3BD;
            background: #3D2534;
            border: 1px solid #754052;
        }

        .filters {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 18px;
        }

        .filters input {
            flex: 1;
            min-width: 180px;
        }

        .filters select {
            width: auto;
            min-width: 145px;
        }

        .filter-btn, .reset-btn {
            border: 1px solid #355677;
            background: #1A385B;
            color: #DCEAFF;
            padding: 10px 15px;
            border-radius: 9px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
        }

        .notification-list {
            display: grid;
            gap: 12px;
        }

        .notification-card {
            background: #142B49;
            border: 1px solid #294766;
            border-radius: 12px;
            padding: 18px;
        }

        .notification-top {
            display: flex;
            justify-content: space-between;
            gap: 12px;
        }

        .notification-title {
            margin: 0 0 9px;
            font-family: 'Manrope', sans-serif;
            font-size: 15px;
            font-weight: 800;
        }

        .notification-message {
            color: #B6C7DD;
            font-size: 13px;
            line-height: 1.7;
            margin: 12px 0;
            white-space: pre-line;
            overflow-wrap: anywhere;
        }

        .notification-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 13px;
            color: #819AB9;
            font-size: 11px;
        }

        .type-badge, .read-badge {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 800;
        }

        .general {
            color: #B8D4FF;
            background: rgba(59,130,246,.13);
        }

        .task {
            color: #A5E4FF;
            background: rgba(14,165,233,.13);
        }

        .attendance {
            color: #C4B5FD;
            background: rgba(139,92,246,.13);
        }

        .leave {
            color: #FCD78B;
            background: rgba(245,158,11,.13);
        }

        .announcement {
            color: #86E7B4;
            background: rgba(34,197,94,.13);
        }

        .system {
            color: #CBD5E1;
            background: rgba(148,163,184,.13);
        }

        .read-badge {
            color: #86E7B4;
            background: rgba(34,197,94,.13);
        }

        .unread-badge {
            color: #FFD18B;
            background: rgba(245,158,11,.13);
        }

        .delete-btn {
            border: 1px solid #713A4A;
            background: #3B2638;
            color: #FF9EAA;
            padding: 8px 12px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 11px;
            font-weight: 700;
        }

        .empty-state {
            padding: 45px 20px;
            text-align: center;
            color: #8FA6C4;
        }

        @media(max-width: 1100px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media(max-width: 900px) {
            .main-content {
                width: calc(100% - 78px);
                margin-left: 78px;
                padding: 25px 18px;
            }
        }

        @media(max-width: 650px) {
            .main-content {
                width: 100%;
                margin-left: 0;
                padding: 20px 14px;
            }

            .stats-grid {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-group.full {
                grid-column: auto;
            }

            .notification-top {
                flex-direction: column;
            }

            .filters select {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<main class="main-content">

    <div class="page-header">
        <div>
            <h1 class="page-title">Notifications</h1>
            <p class="page-subtitle">
                Send messages and important updates to your employees.
            </p>
        </div>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alert alert-error">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <section class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">TOTAL NOTIFICATIONS</div>
            <div class="stat-number"><?= (int) $stats['total'] ?></div>
        </div>

        <div class="stat-card">
            <div class="stat-label">READ</div>
            <div class="stat-number"><?= (int) $stats['read_count'] ?></div>
        </div>

        <div class="stat-card">
            <div class="stat-label">UNREAD</div>
            <div class="stat-number"><?= (int) $stats['unread_count'] ?></div>
        </div>

        <div class="stat-card">
            <div class="stat-label">RECIPIENTS</div>
            <div class="stat-number"><?= (int) $stats['recipients'] ?></div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-header">
            <h2 class="panel-title">Send New Notification</h2>
        </div>

        <div class="panel-body">
            <form method="POST" action="notifications.php">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="send">

                <div class="form-grid">

                    <div class="form-group full">
                        <label>Notification Title</label>
                        <input
                            type="text"
                            name="title"
                            maxlength="200"
                            placeholder="Enter notification title"
                            required
                        >
                    </div>

                    <div class="form-group full">
                        <label>Message</label>
                        <textarea
                            name="message"
                            placeholder="Write your notification message..."
                            required
                        ></textarea>
                    </div>

                    <div class="form-group">
                        <label>Recipient</label>
                        <select name="recipient" required>
                            <option value="all">All Employees</option>

                            <?php foreach ($employees as $employee): ?>
                                <option value="<?= (int) $employee['id'] ?>">
                                    <?= e($employee['name']) ?> - <?= e($employee['email']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Notification Type</label>
                        <select name="notification_type" required>
                            <?php foreach ($validTypes as $type): ?>
                                <option value="<?= e($type) ?>">
                                    <?= e($type) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                </div>

                <div class="form-actions">
                    <button type="submit" class="primary-btn">
                        Send Notification
                    </button>
                </div>
            </form>
        </div>
    </section>

    <section class="panel">
        <div class="panel-header">
            <h2 class="panel-title">Notification History</h2>
        </div>

        <div class="panel-body">

            <form method="GET" class="filters">
                <input
                    type="text"
                    name="search"
                    placeholder="Search title, message, or employee..."
                    value="<?= e($search) ?>"
                >

                <select name="type">
                    <option value="All">All Types</option>

                    <?php foreach ($validTypes as $type): ?>
                        <option
                            value="<?= e($type) ?>"
                            <?= $typeFilter === $type ? 'selected' : '' ?>
                        >
                            <?= e($type) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="read">
                    <option value="All">All Read Status</option>
                    <option value="Read" <?= $readFilter === 'Read' ? 'selected' : '' ?>>
                        Read
                    </option>
                    <option value="Unread" <?= $readFilter === 'Unread' ? 'selected' : '' ?>>
                        Unread
                    </option>
                </select>

                <button type="submit" class="filter-btn">Filter</button>
                <a href="notifications.php" class="reset-btn">Reset</a>
            </form>

            <?php if (empty($notifications)): ?>
                <div class="empty-state">
                    <div style="font-size:35px;margin-bottom:12px;">🔔</div>
                    <strong>No notifications found</strong>
                    <p>Notifications sent to employees will appear here.</p>
                </div>
            <?php else: ?>

                <div class="notification-list">

                    <?php foreach ($notifications as $notification): ?>
                        <article class="notification-card">

                            <div class="notification-top">
                                <div>
                                    <h3 class="notification-title">
                                        <?= e($notification['title']) ?>
                                    </h3>

                                    <div style="display:flex;gap:7px;flex-wrap:wrap;">
                                        <span class="type-badge <?= e(notificationTypeClass($notification['notification_type'] ?? 'General')) ?>">
                                            <?= e($notification['notification_type'] ?? 'General') ?>
                                        </span>

                                        <?php if ((int) $notification['is_read'] === 1): ?>
                                            <span class="read-badge">Read</span>
                                        <?php else: ?>
                                            <span class="type-badge unread-badge">Unread</span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <form
                                    method="POST"
                                    action="notifications.php"
                                    onsubmit="return confirm('Delete this notification?');"
                                >
                                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $notification['id'] ?>">

                                    <button type="submit" class="delete-btn">
                                        Delete
                                    </button>
                                </form>
                            </div>

                            <div class="notification-message">
                                <?= e($notification['message']) ?>
                            </div>

                            <div class="notification-meta">
                                <span>
                                    Recipient:
                                    <?= e($notification['recipient_name'] ?? 'Unknown') ?>
                                </span>

                                <span>
                                    Sender:
                                    <?= e($notification['sender_name'] ?? 'System') ?>
                                </span>

                                <span>
                                    <?= e(date('M d, Y h:i A', strtotime($notification['created_at']))) ?>
                                </span>
                            </div>

                        </article>
                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </div>
    </section>

</main>

</body>
</html>
