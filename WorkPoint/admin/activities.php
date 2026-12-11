
<?php
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

$conn = db();

if (isset($_SESSION['activity_message'])) {
    $message = $_SESSION['activity_message'];
    $messageType = $_SESSION['activity_message_type'] ?? 'success';
    unset($_SESSION['activity_message'], $_SESSION['activity_message_type']);
} else {
    $message = '';
    $messageType = 'success';
}

function activityRedirect(string $message, string $type = 'success'): void
{
    $_SESSION['activity_message'] = $message;
    $_SESSION['activity_message_type'] = $type;
    header('Location: work_activities.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $activityId = (int)($_POST['activity_id'] ?? 0);
    $status = $_POST['status'] ?? '';
    $feedback = trim($_POST['admin_feedback'] ?? '');

    $allowedStatuses = ['Reviewed', 'Needs Revision'];

    if ($activityId <= 0 || !in_array($status, $allowedStatuses, true)) {
        activityRedirect('Invalid review information.', 'error');
    }

    $stmt = $conn->prepare("
        UPDATE work_activities
        SET status = ?,
            admin_feedback = ?,
            reviewed_by = ?,
            reviewed_at = NOW()
        WHERE id = ?
    ");

    $reviewerId = currentUserId();
    $stmt->bind_param('ssii', $status, $feedback, $reviewerId, $activityId);

    if ($stmt->execute() && $stmt->affected_rows >= 0) {
        $stmt->close();
        activityRedirect('Work activity report successfully reviewed.');
    }

    $stmt->close();
    activityRedirect('Unable to review work activity.', 'error');
}

$search = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$dateFilter = trim($_GET['date'] ?? '');

$allowedFilters = ['Submitted', 'Reviewed', 'Needs Revision'];

$sql = "
    SELECT
        wa.id,
        wa.user_id,
        wa.task_id,
        wa.activity_date,
        wa.title,
        wa.description,
        wa.hours_spent,
        wa.progress_percentage,
        wa.status,
        wa.admin_feedback,
        wa.reviewed_at,
        wa.created_at,
        u.name AS employee_name,
        t.title AS task_title
    FROM work_activities wa
    LEFT JOIN users u ON u.id = wa.user_id
    LEFT JOIN tasks t ON t.id = wa.task_id
    WHERE 1 = 1
";

$params = [];
$types = '';

if ($search !== '') {
    $sql .= " AND (wa.title LIKE ? OR u.name LIKE ? OR wa.description LIKE ?)";
    $term = '%' . $search . '%';

    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
    $types .= 'sss';
}

if (in_array($statusFilter, $allowedFilters, true)) {
    $sql .= " AND wa.status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}

if ($dateFilter !== '') {
    $sql .= " AND wa.activity_date = ?";
    $params[] = $dateFilter;
    $types .= 's';
}

$sql .= " ORDER BY wa.activity_date DESC, wa.created_at DESC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

$activities = [];

while ($row = $result->fetch_assoc()) {
    $activities[] = $row;
}

$stmt->close();

$summaryResult = $conn->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'Submitted') AS submitted,
        SUM(status = 'Reviewed') AS reviewed,
        SUM(status = 'Needs Revision') AS revision
    FROM work_activities
");

$summary = $summaryResult->fetch_assoc();

$totalActivities = (int)($summary['total'] ?? 0);
$submittedCount = (int)($summary['submitted'] ?? 0);
$reviewedCount = (int)($summary['reviewed'] ?? 0);
$revisionCount = (int)($summary['revision'] ?? 0);

function activityStatusClass(string $status): string
{
    return match ($status) {
        'Submitted' => 'submitted',
        'Reviewed' => 'reviewed',
        'Needs Revision' => 'revision',
        default => 'submitted'
    };
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Work Activity Monitoring | WorkPoint</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>
:root {
    --background: #0B1930;
    --panel: #10233F;
    --panel-light: #142C4C;
    --blue: #2563EB;
    --border: rgba(148, 163, 184, .15);
    --text: #F1F5F9;
    --muted: #94A3B8;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    background: var(--background);
    color: var(--text);
    font-family: 'DM Sans', sans-serif;
}

.main-content {
    width: calc(100% - 270px);
    margin-left: 270px;
    min-height: 100vh;
    padding: 34px 38px;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 28px;
}

.page-header h1 {
    font-family: 'Manrope', sans-serif;
    font-size: 27px;
    font-weight: 800;
}

.page-header p {
    color: var(--muted);
    font-size: 13px;
    margin-top: 7px;
}

.header-date {
    background: var(--panel);
    border: 1px solid var(--border);
    padding: 11px 16px;
    border-radius: 11px;
    font-size: 12px;
    color: #CBD5E1;
    white-space: nowrap;
}

.alert {
    padding: 13px 16px;
    border-radius: 10px;
    margin-bottom: 20px;
    font-size: 13px;
}

.alert.success {
    background: rgba(34,197,94,.1);
    border: 1px solid rgba(34,197,94,.2);
    color: #86EFAC;
}

.alert.error {
    background: rgba(239,68,68,.1);
    border: 1px solid rgba(239,68,68,.2);
    color: #FCA5A5;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
    margin-bottom: 24px;
}

.stat-card {
    background: linear-gradient(145deg, #142C4C, #10233F);
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 21px;
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.stat-label {
    color: #A9B8CA;
    font-size: 12px;
    font-weight: 600;
}

.stat-icon {
    width: 37px;
    height: 37px;
    border-radius: 11px;
    display: grid;
    place-items: center;
    background: rgba(37,99,235,.17);
    color: #60A5FA;
}

.stat-number {
    font-family: 'Manrope', sans-serif;
    font-size: 29px;
    font-weight: 800;
    margin-top: 13px;
}

.stat-card.reviewed-card .stat-icon {
    background: rgba(34,197,94,.13);
    color: #4ADE80;
}

.stat-card.revision-card .stat-icon {
    background: rgba(239,68,68,.13);
    color: #FCA5A5;
}

.panel {
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: 17px;
    overflow: hidden;
}

.panel-header {
    padding: 21px 23px;
    border-bottom: 1px solid var(--border);
}

.panel-header h2 {
    font-family: 'Manrope', sans-serif;
    font-size: 16px;
    font-weight: 800;
}

.panel-header p {
    color: var(--muted);
    font-size: 12px;
    margin-top: 5px;
}

.panel-body {
    padding: 22px;
}

.filters {
    display: flex;
    gap: 10px;
    margin-bottom: 19px;
}

.search-box {
    position: relative;
    flex: 1;
}

.search-box i {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #71839A;
}

.search-box input,
.filters select {
    width: 100%;
    background: #0B1B32;
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 12px 13px;
    color: #E2E8F0;
    font-family: inherit;
    font-size: 12px;
    outline: none;
}

.search-box input {
    padding-left: 39px;
}

.filters select {
    width: 160px;
}

.search-box input:focus,
.filters select:focus,
textarea:focus {
    border-color: #3B82F6;
}

.filter-button {
    background: #1D4ED8;
    color: white;
    border: none;
    border-radius: 10px;
    padding: 0 17px;
    font-weight: 700;
    cursor: pointer;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 850px;
    border-collapse: collapse;
}

thead {
    background: rgba(7,20,39,.45);
}

th {
    text-align: left;
    padding: 14px;
    color: #8FA2B9;
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: .6px;
    white-space: nowrap;
}

td {
    padding: 15px 14px;
    border-bottom: 1px solid var(--border);
    font-size: 12px;
    color: #DCE6F2;
    vertical-align: middle;
}

tbody tr:last-child td {
    border-bottom: none;
}

tbody tr:hover {
    background: rgba(37,99,235,.045);
}

.employee {
    display: flex;
    align-items: center;
    gap: 9px;
    white-space: nowrap;
}

.avatar {
    width: 30px;
    height: 30px;
    display: grid;
    place-items: center;
    background: rgba(37,99,235,.2);
    color: #93C5FD;
    border-radius: 9px;
    font-weight: 800;
}

.activity-title {
    font-weight: 700;
    color: #F1F5F9;
    max-width: 190px;
}

.activity-subtitle {
    color: #8195AD;
    font-size: 10px;
    margin-top: 5px;
}

.status {
    display: inline-block;
    padding: 6px 9px;
    border-radius: 7px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.status.submitted {
    color: #FBBF24;
    background: rgba(245,158,11,.13);
}

.status.reviewed {
    color: #4ADE80;
    background: rgba(34,197,94,.13);
}

.status.revision {
    color: #FCA5A5;
    background: rgba(239,68,68,.13);
}

.review-button {
    background: rgba(37,99,235,.15);
    color: #93C5FD;
    border: 1px solid rgba(37,99,235,.25);
    padding: 8px 11px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.review-button:hover {
    background: #1D4ED8;
    color: white;
}

.empty-state {
    text-align: center;
    padding: 45px 15px;
    color: var(--muted);
}

.empty-state i {
    font-size: 28px;
    margin-bottom: 12px;
    color: #536B89;
}

.empty-state h3 {
    color: #DCE6F2;
    font-size: 14px;
    margin-bottom: 6px;
}

.empty-state p {
    font-size: 11px;
}

.modal {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 999;
    background: rgba(2,8,23,.78);
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.modal.active {
    display: flex;
}

.modal-content {
    width: 100%;
    max-width: 570px;
    max-height: 90vh;
    overflow-y: auto;
    background: #10233F;
    border: 1px solid var(--border);
    border-radius: 17px;
    padding: 25px;
    box-shadow: 0 25px 70px rgba(0,0,0,.4);
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
}

.modal-header h2 {
    font-family: 'Manrope', sans-serif;
    font-size: 18px;
}

.close-modal {
    border: none;
    background: transparent;
    color: #94A3B8;
    font-size: 21px;
    cursor: pointer;
}

.detail-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    margin-bottom: 18px;
}

.detail-item {
    background: #0B1B32;
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 12px;
}

.detail-label {
    display: block;
    color: #8195AD;
    font-size: 10px;
    margin-bottom: 6px;
}

.detail-value {
    color: #E2E8F0;
    font-size: 12px;
    font-weight: 700;
}

.description-box {
    background: #0B1B32;
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 14px;
    margin-bottom: 18px;
    color: #CBD5E1;
    font-size: 12px;
    line-height: 1.7;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.form-group {
    margin-bottom: 16px;
}

.form-group label {
    display: block;
    font-size: 11px;
    font-weight: 700;
    color: #B8C6D8;
    margin-bottom: 8px;
}

.form-group select,
.form-group textarea {
    width: 100%;
    background: #0B1B32;
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 12px;
    color: white;
    font-family: inherit;
    font-size: 12px;
    outline: none;
}

.form-group textarea {
    resize: vertical;
    min-height: 100px;
}

.modal-actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
}

.cancel-button,
.submit-button {
    border: none;
    border-radius: 9px;
    padding: 11px 17px;
    cursor: pointer;
    font-size: 12px;
    font-weight: 700;
}

.cancel-button {
    background: #263B56;
    color: #CBD5E1;
}

.submit-button {
    background: #1D4ED8;
    color: white;
}

@media(max-width:1100px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width:900px) {
    .main-content {
        width: calc(100% - 78px);
        margin-left: 78px;
        padding: 28px 22px;
    }
}

@media(max-width:650px) {
    .main-content {
        width: 100%;
        margin-left: 0;
        padding: 23px 15px;
    }

    .page-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .page-header h1 {
        font-size: 23px;
    }

    .filters {
        flex-wrap: wrap;
    }

    .search-box {
        flex-basis: 100%;
    }

    .filters select {
        flex: 1;
        width: auto;
    }

    .filter-button {
        min-height: 40px;
    }
}
</style>
</head>

<body>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<main class="main-content">

    <div class="page-header">
        <div>
            <h1>Work Activity Monitoring</h1>
            <p>Review employee work reports, monitor progress, and provide feedback.</p>
        </div>

        <div class="header-date">
            <i class="fa-regular fa-calendar"></i>
            <?= date('F d, Y') ?>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert <?= $messageType === 'error' ? 'error' : 'success' ?>">
            <i class="fa-solid <?= $messageType === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check' ?>"></i>
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <section class="stats-grid">

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">Total Reports</span>
                <span class="stat-icon"><i class="fa-solid fa-chart-line"></i></span>
            </div>
            <div class="stat-number"><?= $totalActivities ?></div>
        </div>

        <div class="stat-card">
            <div class="stat-top">
                <span class="stat-label">For Review</span>
                <span class="stat-icon"><i class="fa-regular fa-clock"></i></span>
            </div>
            <div class="stat-number"><?= $submittedCount ?></div>
        </div>

        <div class="stat-card reviewed-card">
            <div class="stat-top">
                <span class="stat-label">Reviewed</span>
                <span class="stat-icon"><i class="fa-solid fa-circle-check"></i></span>
            </div>
            <div class="stat-number"><?= $reviewedCount ?></div>
        </div>

        <div class="stat-card revision-card">
            <div class="stat-top">
                <span class="stat-label">Needs Revision</span>
                <span class="stat-icon"><i class="fa-solid fa-rotate"></i></span>
            </div>
            <div class="stat-number"><?= $revisionCount ?></div>
        </div>

    </section>

    <section class="panel">

        <div class="panel-header">
            <h2>Employee Work Reports</h2>
            <p>Review submitted work activities and track employee progress.</p>
        </div>

        <div class="panel-body">

            <form method="GET" class="filters">

                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input
                        type="text"
                        name="search"
                        placeholder="Search employee, activity, or description..."
                        value="<?= e($search) ?>"
                    >
                </div>

                <select name="status">
                    <option value="">All Status</option>
                    <option value="Submitted" <?= $statusFilter === 'Submitted' ? 'selected' : '' ?>>Submitted</option>
                    <option value="Reviewed" <?= $statusFilter === 'Reviewed' ? 'selected' : '' ?>>Reviewed</option>
                    <option value="Needs Revision" <?= $statusFilter === 'Needs Revision' ? 'selected' : '' ?>>Needs Revision</option>
                </select>

                <input
                    type="date"
                    name="date"
                    value="<?= e($dateFilter) ?>"
                    style="background:#0B1B32;border:1px solid var(--border);border-radius:10px;padding:10px;color:#CBD5E1;"
                >

                <button type="submit" class="filter-button">
                    <i class="fa-solid fa-filter"></i> Filter
                </button>

            </form>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Employee / Activity</th>
                            <th>Task</th>
                            <th>Date</th>
                            <th>Hours</th>
                            <th>Progress</th>
                            <th>Status</th>
                            <th>Review</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($activities)): ?>
                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    <i class="fa-regular fa-folder-open"></i>
                                    <h3>No work activity reports found</h3>
                                    <p>Employee submissions will appear here.</p>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>

                        <?php foreach ($activities as $activity): ?>
                            <?php
                                $employeeName = $activity['employee_name'] ?? 'Unknown Employee';
                                $initial = strtoupper(substr($employeeName, 0, 1));
                                $progress = (int)$activity['progress_percentage'];
                            ?>

                            <tr>
                                <td>
                                    <div class="employee">
                                        <span class="avatar"><?= e($initial) ?></span>
                                        <div>
                                            <div class="activity-title"><?= e($activity['title']) ?></div>
                                            <div class="activity-subtitle"><?= e($employeeName) ?></div>
                                        </div>
                                    </div>
                                </td>

                                <td><?= e($activity['task_title'] ?? 'No linked task') ?></td>

                                <td><?= date('M d, Y', strtotime($activity['activity_date'])) ?></td>

                                <td><?= number_format((float)$activity['hours_spent'], 2) ?> hrs</td>

                                <td><?= $progress ?>%</td>

                                <td>
                                    <span class="status <?= activityStatusClass($activity['status'] ?? 'Submitted') ?>">
                                        <?= e($activity['status'] ?? 'Submitted') ?>
                                    </span>
                                </td>

                                <td>
                                    <button
                                        type="button"
                                        class="review-button"
                                        onclick="openReview(this)"
                                        data-id="<?= (int)$activity['id'] ?>"
                                        data-title="<?= e($activity['title']) ?>"
                                        data-employee="<?= e($employeeName) ?>"
                                        data-description="<?= e($activity['description']) ?>"
                                        data-date="<?= e($activity['activity_date']) ?>"
                                        data-hours="<?= e((string)$activity['hours_spent']) ?>"
                                        data-progress="<?= $progress ?>"
                                        data-status="<?= e($activity['status'] ?? 'Submitted') ?>"
                                        data-feedback="<?= e($activity['admin_feedback'] ?? '') ?>"
                                    >
                                        <i class="fa-solid fa-clipboard-check"></i> Review
                                    </button>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>
                </table>
            </div>

        </div>
    </section>

</main>

<div class="modal" id="reviewModal">
    <div class="modal-content">

        <div class="modal-header">
            <h2>Review Work Activity</h2>
            <button type="button" class="close-modal" onclick="closeReview()">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="detail-grid">

            <div class="detail-item">
                <span class="detail-label">Employee</span>
                <span class="detail-value" id="modalEmployee"></span>
            </div>

            <div class="detail-item">
                <span class="detail-label">Activity Date</span>
                <span class="detail-value" id="modalDate"></span>
            </div>

            <div class="detail-item">
                <span class="detail-label">Hours Spent</span>
                <span class="detail-value" id="modalHours"></span>
            </div>

            <div class="detail-item">
                <span class="detail-label">Progress</span>
                <span class="detail-value" id="modalProgress"></span>
            </div>

        </div>

        <div class="detail-item" style="margin-bottom:10px;">
            <span class="detail-label">Activity Title</span>
            <span class="detail-value" id="modalTitle"></span>
        </div>

        <div class="detail-label" style="margin-top:17px;">Activity Description</div>
        <div class="description-box" id="modalDescription"></div>

        <form method="POST">
            <input type="hidden" name="activity_id" id="modalActivityId">

            <div class="form-group">
                <label for="reviewStatus">Review Decision</label>
                <select name="status" id="reviewStatus" required>
                    <option value="Reviewed">Reviewed</option>
                    <option value="Needs Revision">Needs Revision</option>
                </select>
            </div>

            <div class="form-group">
                <label for="adminFeedback">Admin Feedback</label>
                <textarea
                    name="admin_feedback"
                    id="adminFeedback"
                    placeholder="Write feedback or instructions for the employee..."
                ></textarea>
            </div>

            <div class="modal-actions">
                <button type="button" class="cancel-button" onclick="closeReview()">Cancel</button>
                <button type="submit" class="submit-button">
                    <i class="fa-solid fa-check"></i> Submit Review
                </button>
            </div>
        </form>

    </div>
</div>

<script>
const reviewModal = document.getElementById('reviewModal');

function openReview(button) {
    document.getElementById('modalActivityId').value = button.dataset.id;
    document.getElementById('modalTitle').textContent = button.dataset.title;
    document.getElementById('modalEmployee').textContent = button.dataset.employee;
    document.getElementById('modalDescription').textContent = button.dataset.description;
    document.getElementById('modalDate').textContent = button.dataset.date;
    document.getElementById('modalHours').textContent = button.dataset.hours + ' hours';
    document.getElementById('modalProgress').textContent = button.dataset.progress + '%';
    document.getElementById('reviewStatus').value =
        button.dataset.status === 'Needs Revision' ? 'Needs Revision' : 'Reviewed';
    document.getElementById('adminFeedback').value = button.dataset.feedback;

    reviewModal.classList.add('active');
}

function closeReview() {
    reviewModal.classList.remove('active');
}

reviewModal.addEventListener('click', function(event) {
    if (event.target === reviewModal) {
        closeReview();
    }
});

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeReview();
    }
});
</script>

</body>
</html>
