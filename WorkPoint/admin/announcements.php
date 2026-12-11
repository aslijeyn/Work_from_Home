
<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();

if (!isAdmin()) {
    redirect('user_dashboard.php');
}

$conn = db();

$admin = currentUser();
$adminId = (int) $admin['id'];

$message = '';
$messageType = 'success';

if (empty($_SESSION['announcement_csrf'])) {
    $_SESSION['announcement_csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['announcement_csrf'];

/* =========================================
   REDIRECT
========================================= */

function announcementRedirect(): void
{
    redirect('admin/announcements.php');
}

/* =========================================
   HANDLE POST REQUESTS
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !hash_equals($csrf, $token)) {

        $message = 'Invalid request. Please refresh the page.';
        $messageType = 'error';

    } else {

        $action = $_POST['action'] ?? '';

        /* =====================================
           CREATE / UPDATE ANNOUNCEMENT
        ===================================== */

        if ($action === 'save') {

            $id = (int) ($_POST['id'] ?? 0);
            $title = trim($_POST['title'] ?? '');
            $content = trim($_POST['content'] ?? '');
            $priority = $_POST['priority'] ?? 'Normal';
            $audience = $_POST['audience'] ?? 'All';
            $status = $_POST['status'] ?? 'Draft';
            $publishDate = trim($_POST['publish_date'] ?? '');
            $expiryDate = trim($_POST['expiry_date'] ?? '');

            $validPriorities = ['Normal', 'Important', 'Urgent'];
            $validAudiences = ['All', 'Employees'];
            $validStatuses = ['Published', 'Draft', 'Archived'];

            if ($title === '' || $content === '') {

                $message = 'Please complete the announcement title and content.';
                $messageType = 'error';

            } elseif (
                !in_array($priority, $validPriorities, true) ||
                !in_array($audience, $validAudiences, true) ||
                !in_array($status, $validStatuses, true)
            ) {

                $message = 'Invalid announcement settings.';
                $messageType = 'error';

            } elseif ($publishDate === '' || strtotime($publishDate) === false) {

                $message = 'Please select a valid publish date.';
                $messageType = 'error';

            } elseif (
                $expiryDate !== '' &&
                (
                    strtotime($expiryDate) === false ||
                    strtotime($expiryDate) < strtotime($publishDate)
                )
            ) {

                $message = 'Expiry date cannot be earlier than publish date.';
                $messageType = 'error';

            } else {

                $publishDate = date(
                    'Y-m-d H:i:s',
                    strtotime($publishDate)
                );

                $expiryDate = $expiryDate !== ''
                    ? date('Y-m-d H:i:s', strtotime($expiryDate))
                    : null;

                /* =====================================
                   UPDATE ANNOUNCEMENT
                ===================================== */

                if ($id > 0) {

                    $check = $conn->prepare(
                        "SELECT id FROM announcements WHERE id = ?"
                    );

                    $check->bind_param('i', $id);
                    $check->execute();

                    $exists = $check->get_result()->num_rows > 0;

                    $check->close();

                    if (!$exists) {

                        $message = 'Announcement not found.';
                        $messageType = 'error';

                    } else {

                        $stmt = $conn->prepare(
                            "UPDATE announcements
                             SET title = ?,
                                 content = ?,
                                 priority = ?,
                                 audience = ?,
                                 publish_date = ?,
                                 expiry_date = ?,
                                 status = ?
                             WHERE id = ?"
                        );

                        $stmt->bind_param(
                            'sssssssi',
                            $title,
                            $content,
                            $priority,
                            $audience,
                            $publishDate,
                            $expiryDate,
                            $status,
                            $id
                        );

                        if ($stmt->execute()) {

                            logActivity(
                                'Updated',
                                'Announcements',
                                'Updated announcement: ' . $title
                            );

                            $stmt->close();

                            announcementRedirect();

                        } else {

                            $message = 'Unable to update announcement.';
                            $messageType = 'error';

                        }

                        $stmt->close();
                    }

                } else {

                    /* =====================================
                       CREATE ANNOUNCEMENT
                    ===================================== */

                    $stmt = $conn->prepare(
                        "INSERT INTO announcements
                         (
                            author_id,
                            title,
                            content,
                            priority,
                            audience,
                            publish_date,
                            expiry_date,
                            status
                         )
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                    );

                    $stmt->bind_param(
                        'isssssss',
                        $adminId,
                        $title,
                        $content,
                        $priority,
                        $audience,
                        $publishDate,
                        $expiryDate,
                        $status
                    );

                    if ($stmt->execute()) {

                        logActivity(
                            'Created',
                            'Announcements',
                            'Created a new announcement: ' . $title
                        );

                        $stmt->close();

                        announcementRedirect();

                    } else {

                        $message = 'Unable to create announcement.';
                        $messageType = 'error';

                    }

                    $stmt->close();
                }
            }
        }

        /* =====================================
           CHANGE ANNOUNCEMENT STATUS
        ===================================== */

        elseif ($action === 'change_status') {

            $id = (int) ($_POST['id'] ?? 0);
            $status = $_POST['status'] ?? '';

            if (
                $id > 0 &&
                in_array(
                    $status,
                    ['Published', 'Draft', 'Archived'],
                    true
                )
            ) {

                $stmt = $conn->prepare(
                    "UPDATE announcements
                     SET status = ?
                     WHERE id = ?"
                );

                $stmt->bind_param('si', $status, $id);

                if ($stmt->execute() && $stmt->affected_rows >= 0) {

                    logActivity(
                        'Status Changed',
                        'Announcements',
                        'Changed announcement status to ' . $status .
                        ' for announcement #' . $id
                    );

                    $stmt->close();

                    announcementRedirect();

                } else {

                    $message = 'Unable to change announcement status.';
                    $messageType = 'error';

                }

                $stmt->close();

            } else {

                $message = 'Invalid announcement status.';
                $messageType = 'error';

            }
        }

        /* =====================================
           DELETE ANNOUNCEMENT
        ===================================== */

        elseif ($action === 'delete') {

            $id = (int) ($_POST['id'] ?? 0);

            if ($id > 0) {

                $stmt = $conn->prepare(
                    "DELETE FROM announcements WHERE id = ?"
                );

                $stmt->bind_param('i', $id);

                if ($stmt->execute()) {

                    if ($stmt->affected_rows > 0) {

                        logActivity(
                            'Deleted',
                            'Announcements',
                            'Deleted announcement #' . $id
                        );

                        $stmt->close();

                        announcementRedirect();

                    } else {

                        $message = 'Announcement not found.';
                        $messageType = 'error';

                    }

                } else {

                    $message = 'Unable to delete announcement.';
                    $messageType = 'error';

                }

                $stmt->close();

            } else {

                $message = 'Invalid announcement ID.';
                $messageType = 'error';

            }
        }
    }
}

/* =========================================
   SEARCH AND FILTERS
========================================= */

$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? 'All';
$priorityFilter = $_GET['priority'] ?? 'All';

$sql = "SELECT
            a.*,
            u.name AS author_name
        FROM announcements a
        LEFT JOIN users u ON u.id = a.author_id
        WHERE 1=1";

$params = [];
$types = '';

if ($search !== '') {

    $sql .= " AND (a.title LIKE ? OR a.content LIKE ?)";

    $term = '%' . $search . '%';

    $params[] = $term;
    $params[] = $term;

    $types .= 'ss';
}

if (
    in_array(
        $statusFilter,
        ['Published', 'Draft', 'Archived'],
        true
    )
) {

    $sql .= " AND a.status = ?";

    $params[] = $statusFilter;
    $types .= 's';
}

if (
    in_array(
        $priorityFilter,
        ['Normal', 'Important', 'Urgent'],
        true
    )
) {

    $sql .= " AND a.priority = ?";

    $params[] = $priorityFilter;
    $types .= 's';
}

$sql .= " ORDER BY a.created_at DESC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$announcements = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();

/* =========================================
   ANNOUNCEMENT STATISTICS
========================================= */

$statsResult = $conn->query(
    "SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'Published'), 0) AS published,
        COALESCE(SUM(status = 'Draft'), 0) AS drafts,
        COALESCE(SUM(status = 'Archived'), 0) AS archived
     FROM announcements"
);

$stats = $statsResult->fetch_assoc();

/* =========================================
   EDIT ANNOUNCEMENT
========================================= */

$editAnnouncement = null;

if (isset($_GET['edit'])) {

    $editId = (int) $_GET['edit'];

    if ($editId > 0) {

        $editStmt = $conn->prepare(
            "SELECT * FROM announcements WHERE id = ?"
        );

        $editStmt->bind_param('i', $editId);
        $editStmt->execute();

        $editAnnouncement = $editStmt
            ->get_result()
            ->fetch_assoc();

        $editStmt->close();
    }
}

/* =========================================
   HELPER FUNCTIONS
========================================= */

function announcementDateInput(?string $date): string
{
    if (!$date) {
        return date('Y-m-d\TH:i');
    }

    return date('Y-m-d\TH:i', strtotime($date));
}

function announcementBadge(string $value): string
{
    $classes = [
        'Published' => 'published',
        'Draft' => 'draft',
        'Archived' => 'archived',
        'Normal' => 'normal',
        'Important' => 'important',
        'Urgent' => 'urgent'
    ];

    $class = $classes[$value] ?? 'normal';

    return '<span class="status-badge ' . $class . '">' .
        e($value) . '</span>';
}

$showForm = isset($_GET['create']) || $editAnnouncement !== null;

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Announcements | WorkPoint</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>

        * {
            box-sizing: border-box;
        }

        html,
        body {
            margin: 0;
            padding: 0;
            width: 100%;
            min-height: 100%;
            background: #0B1930;
        }

        body {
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
            gap: 20px;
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

        .primary-btn {
            border: 0;
            background: linear-gradient(135deg, #2563EB, #1D4ED8);
            color: white;
            padding: 12px 18px;
            border-radius: 10px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            font-size: 13px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .primary-btn:hover {
            filter: brightness(1.12);
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: linear-gradient(145deg, #142C4C, #10233F);
            border: 1px solid #254264;
            padding: 20px;
            border-radius: 15px;
        }

        .stat-label {
            font-size: 12px;
            color: #91A8C5;
            margin-bottom: 12px;
        }

        .stat-number {
            font-family: 'Manrope', sans-serif;
            font-size: 27px;
            font-weight: 800;
        }

        .stat-note {
            font-size: 11px;
            color: #7893B5;
            margin-top: 5px;
        }

        .panel {
            background: #10233F;
            border: 1px solid #254264;
            border-radius: 16px;
            overflow: hidden;
            margin-bottom: 22px;
        }

        .panel-header {
            padding: 21px 23px;
            border-bottom: 1px solid #254264;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .panel-title {
            font-family: 'Manrope', sans-serif;
            font-size: 16px;
            font-weight: 800;
            margin: 0;
        }

        .panel-body {
            padding: 22px;
        }

        .filters {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 18px;
        }

        input,
        select,
        textarea {
            width: 100%;
            background: #0B1930;
            border: 1px solid #294566;
            border-radius: 9px;
            padding: 11px 12px;
            color: #EAF1FB;
            font-family: inherit;
            outline: none;
            font-size: 13px;
        }

        input:focus,
        select:focus,
        textarea:focus {
            border-color: #4385F5;
            box-shadow: 0 0 0 3px rgba(37,99,235,.12);
        }

        .filters input {
            flex: 1;
            min-width: 180px;
        }

        .filters select {
            width: auto;
            min-width: 145px;
        }

        .filter-btn {
            border: 1px solid #315477;
            color: #D9E7F9;
            background: #183456;
            padding: 10px 17px;
            border-radius: 9px;
            cursor: pointer;
            font-weight: 700;
        }

        .announcement-list {
            display: grid;
            gap: 13px;
        }

        .announcement-card {
            border: 1px solid #294766;
            background: #142B49;
            border-radius: 13px;
            padding: 19px;
        }

        .announcement-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
        }

        .announcement-title {
            font-family: 'Manrope', sans-serif;
            font-size: 16px;
            font-weight: 800;
            margin: 0 0 9px;
        }

        .badges {
            display: flex;
            flex-wrap: wrap;
            gap: 7px;
        }

        .status-badge {
            display: inline-block;
            font-size: 10px;
            font-weight: 800;
            padding: 5px 9px;
            border-radius: 20px;
        }

        .published {
            color: #86E7B4;
            background: rgba(34,197,94,.13);
        }

        .draft {
            color: #FCD78B;
            background: rgba(245,158,11,.13);
        }

        .archived {
            color: #AAB8CC;
            background: rgba(148,163,184,.13);
        }

        .normal {
            color: #B8D4FF;
            background: rgba(59,130,246,.13);
        }

        .important {
            color: #FFD18B;
            background: rgba(245,158,11,.13);
        }

        .urgent {
            color: #FF9EAA;
            background: rgba(239,68,68,.14);
        }

        .announcement-content {
            color: #B6C7DD;
            font-size: 13px;
            line-height: 1.7;
            margin: 14px 0;
            white-space: pre-line;
            overflow-wrap: anywhere;
        }

        .announcement-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            color: #819AB9;
            font-size: 11px;
        }

        .announcement-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 7px;
            margin-top: 16px;
        }

        .action-btn {
            border: 1px solid #355677;
            background: #1A385B;
            color: #DCEAFF;
            padding: 8px 12px;
            border-radius: 8px;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
        }

        .action-btn:hover {
            background: #244A76;
        }

        .action-danger {
            color: #FF9EAA;
            border-color: #713A4A;
            background: #3B2638;
        }

        .inline-form {
            display: inline;
        }

        .empty-state {
            padding: 45px 20px;
            text-align: center;
            color: #8FA6C4;
        }

        .empty-icon {
            font-size: 35px;
            margin-bottom: 12px;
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

        .form-group label {
            font-size: 12px;
            font-weight: 700;
            color: #B8CBE2;
        }

        textarea {
            min-height: 150px;
            resize: vertical;
            line-height: 1.6;
        }

        .form-actions {
            display: flex;
            gap: 9px;
            margin-top: 20px;
        }

        .cancel-btn {
            background: #1A385B;
            border: 1px solid #355677;
            color: #DCEAFF;
            padding: 12px 18px;
            border-radius: 9px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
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

            .page-header {
                align-items: flex-start;
                flex-direction: column;
            }

            .stats-grid {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }

            .stat-card {
                padding: 15px;
            }

            .stat-number {
                font-size: 23px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-group.full {
                grid-column: auto;
            }

            .announcement-top {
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

    <!-- PAGE HEADER -->

    <div class="page-header">

        <div>
            <h1 class="page-title">Announcements</h1>

            <p class="page-subtitle">
                Create and manage important company announcements.
            </p>
        </div>

        <a href="announcements.php?create=1" class="primary-btn">
            <span>＋</span> Create Announcement
        </a>

    </div>

    <!-- ALERT MESSAGE -->

    <?php if ($message !== ''): ?>

        <div class="alert alert-error">
            <?= e($message) ?>
        </div>

    <?php endif; ?>

    <!-- STATISTICS -->

    <section class="stats-grid">

        <div class="stat-card">

            <div class="stat-label">
                TOTAL ANNOUNCEMENTS
            </div>

            <div class="stat-number">
                <?= (int) $stats['total'] ?>
            </div>

            <div class="stat-note">
                All created announcements
            </div>

        </div>

        <div class="stat-card">

            <div class="stat-label">
                PUBLISHED
            </div>

            <div class="stat-number">
                <?= (int) $stats['published'] ?>
            </div>

            <div class="stat-note">
                Currently published records
            </div>

        </div>

        <div class="stat-card">

            <div class="stat-label">
                DRAFTS
            </div>

            <div class="stat-number">
                <?= (int) $stats['drafts'] ?>
            </div>

            <div class="stat-note">
                Unpublished announcements
            </div>

        </div>

        <div class="stat-card">

            <div class="stat-label">
                ARCHIVED
            </div>

            <div class="stat-number">
                <?= (int) $stats['archived'] ?>
            </div>

            <div class="stat-note">
                Archived records
            </div>

        </div>

    </section>

    <!-- CREATE / EDIT FORM -->

    <?php if ($showForm): ?>

        <section class="panel">

            <div class="panel-header">

                <h2 class="panel-title">

                    <?= $editAnnouncement
                        ? 'Edit Announcement'
                        : 'Create Announcement' ?>

                </h2>

            </div>

            <div class="panel-body">

                <form method="POST" action="announcements.php">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($csrf) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="save"
                    >

                    <input
                        type="hidden"
                        name="id"
                        value="<?= (int) ($editAnnouncement['id'] ?? 0) ?>"
                    >

                    <div class="form-grid">

                        <div class="form-group full">

                            <label>Announcement Title</label>

                            <input
                                type="text"
                                name="title"
                                maxlength="200"
                                required
                                value="<?= e($editAnnouncement['title'] ?? '') ?>"
                                placeholder="Enter announcement title"
                            >

                        </div>

                        <div class="form-group full">

                            <label>Announcement Content</label>

                            <textarea
                                name="content"
                                required
                                placeholder="Write your announcement here..."
                            ><?= e($editAnnouncement['content'] ?? '') ?></textarea>

                        </div>

                        <div class="form-group">

                            <label>Priority</label>

                            <select name="priority">

                                <?php foreach (
                                    ['Normal', 'Important', 'Urgent']
                                    as $priority
                                ): ?>

                                    <option
                                        value="<?= e($priority) ?>"
                                        <?= ($editAnnouncement['priority'] ?? 'Normal') === $priority
                                            ? 'selected'
                                            : '' ?>
                                    >

                                        <?= e($priority) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="form-group">

                            <label>Audience</label>

                            <select name="audience">

                                <?php foreach (
                                    ['All', 'Employees']
                                    as $audience
                                ): ?>

                                    <option
                                        value="<?= e($audience) ?>"
                                        <?= ($editAnnouncement['audience'] ?? 'All') === $audience
                                            ? 'selected'
                                            : '' ?>
                                    >

                                        <?= e($audience) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="form-group">

                            <label>Publish Date</label>

                            <input
                                type="datetime-local"
                                name="publish_date"
                                required
                                value="<?= e(announcementDateInput($editAnnouncement['publish_date'] ?? null)) ?>"
                            >

                        </div>

                        <div class="form-group">

                            <label>
                                Expiry Date
                                <span style="color:#819AB9;">
                                    (Optional)
                                </span>
                            </label>

                            <input
                                type="datetime-local"
                                name="expiry_date"
                                value="<?= !empty($editAnnouncement['expiry_date'])
                                    ? e(announcementDateInput($editAnnouncement['expiry_date']))
                                    : '' ?>"
                            >

                        </div>

                        <div class="form-group full">

                            <label>Announcement Status</label>

                            <select name="status">

                                <?php foreach (
                                    ['Published', 'Draft', 'Archived']
                                    as $status
                                ): ?>

                                    <option
                                        value="<?= e($status) ?>"
                                        <?= ($editAnnouncement['status'] ?? 'Draft') === $status
                                            ? 'selected'
                                            : '' ?>
                                    >

                                        <?= e($status) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                    </div>

                    <div class="form-actions">

                        <button type="submit" class="primary-btn">

                            <?= $editAnnouncement
                                ? 'Save Changes'
                                : 'Create Announcement' ?>

                        </button>

                        <a
                            href="announcements.php"
                            class="cancel-btn"
                        >
                            Cancel
                        </a>

                    </div>

                </form>

            </div>

        </section>

    <?php endif; ?>

    <!-- ANNOUNCEMENT RECORDS -->

    <section class="panel">

        <div class="panel-header">

            <h2 class="panel-title">
                Announcement Records
            </h2>

            <span style="font-size:12px;color:#819AB9;">

                <?= count($announcements) ?> record(s)

            </span>

        </div>

        <div class="panel-body">

            <!-- SEARCH AND FILTERS -->

            <form method="GET" class="filters">

                <input
                    type="text"
                    name="search"
                    placeholder="Search announcements..."
                    value="<?= e($search) ?>"
                >

                <select name="status">

                    <option value="All">
                        All Statuses
                    </option>

                    <?php foreach (
                        ['Published', 'Draft', 'Archived']
                        as $status
                    ): ?>

                        <option
                            value="<?= e($status) ?>"
                            <?= $statusFilter === $status
                                ? 'selected'
                                : '' ?>
                        >

                            <?= e($status) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

                <select name="priority">

                    <option value="All">
                        All Priorities
                    </option>

                    <?php foreach (
                        ['Normal', 'Important', 'Urgent']
                        as $priority
                    ): ?>

                        <option
                            value="<?= e($priority) ?>"
                            <?= $priorityFilter === $priority
                                ? 'selected'
                                : '' ?>
                        >

                            <?= e($priority) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

                <button type="submit" class="filter-btn">
                    Apply Filters
                </button>

                <a
                    href="announcements.php"
                    class="cancel-btn"
                >
                    Reset
                </a>

            </form>

            <!-- ANNOUNCEMENT LIST -->

            <?php if (empty($announcements)): ?>

                <div class="empty-state">

                    <div class="empty-icon">
                        📢
                    </div>

                    <strong>
                        No announcements found
                    </strong>

                    <p>
                        Try changing your filters or create a new announcement.
                    </p>

                </div>

            <?php else: ?>

                <div class="announcement-list">

                    <?php foreach ($announcements as $announcement): ?>

                        <article class="announcement-card">

                            <div class="announcement-top">

                                <div>

                                    <h3 class="announcement-title">

                                        <?= e($announcement['title']) ?>

                                    </h3>

                                    <div class="badges">

                                        <?= announcementBadge($announcement['status']) ?>

                                        <?= announcementBadge($announcement['priority']) ?>

                                        <span class="status-badge normal">

                                            <?= e($announcement['audience']) ?>

                                        </span>

                                    </div>

                                </div>

                            </div>

                            <div class="announcement-content">

                                <?= e($announcement['content']) ?>

                            </div>

                            <div class="announcement-meta">

                                <span>

                                    Author:
                                    <?= e($announcement['author_name'] ?? 'Unknown') ?>

                                </span>

                                <span>

                                    Publish:

                                    <?= !empty($announcement['publish_date'])
                                        ? e(date(
                                            'M d, Y h:i A',
                                            strtotime($announcement['publish_date'])
                                        ))
                                        : 'Not set' ?>

                                </span>

                                <span>

                                    Expiry:

                                    <?= !empty($announcement['expiry_date'])
                                        ? e(date(
                                            'M d, Y h:i A',
                                            strtotime($announcement['expiry_date'])
                                        ))
                                        : 'No expiry date' ?>

                                </span>

                            </div>

                            <!-- ACTION BUTTONS -->

                            <div class="announcement-actions">

                                <!-- EDIT -->

                                <a
                                    href="announcements.php?edit=<?= (int) $announcement['id'] ?>"
                                    class="action-btn"
                                >
                                    Edit
                                </a>

                                <!-- PUBLISH -->

                                <?php if ($announcement['status'] !== 'Published'): ?>

                                    <form
                                        method="POST"
                                        class="inline-form"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($csrf) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="change_status"
                                        >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= (int) $announcement['id'] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="status"
                                            value="Published"
                                        >

                                        <button
                                            class="action-btn"
                                            type="submit"
                                        >
                                            Publish
                                        </button>

                                    </form>

                                <?php endif; ?>

                                <!-- SET DRAFT -->

                                <?php if ($announcement['status'] !== 'Draft'): ?>

                                    <form
                                        method="POST"
                                        class="inline-form"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($csrf) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="change_status"
                                        >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= (int) $announcement['id'] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="status"
                                            value="Draft"
                                        >

                                        <button
                                            class="action-btn"
                                            type="submit"
                                        >
                                            Set Draft
                                        </button>

                                    </form>

                                <?php endif; ?>

                                <!-- ARCHIVE -->

                                <?php if ($announcement['status'] !== 'Archived'): ?>

                                    <form
                                        method="POST"
                                        class="inline-form"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($csrf) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="change_status"
                                        >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= (int) $announcement['id'] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="status"
                                            value="Archived"
                                        >

                                        <button
                                            class="action-btn"
                                            type="submit"
                                        >
                                            Archive
                                        </button>

                                    </form>

                                <?php endif; ?>

                                <!-- DELETE -->

                                <form
                                    method="POST"
                                    class="inline-form"
                                    onsubmit="return confirm('Are you sure you want to delete this announcement?');"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e($csrf) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="delete"
                                    >

                                    <input
                                        type="hidden"
                                        name="id"
                                        value="<?= (int) $announcement['id'] ?>"
                                    >

                                    <button
                                        class="action-btn action-danger"
                                        type="submit"
                                    >
                                        Delete
                                    </button>

                                </form>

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
