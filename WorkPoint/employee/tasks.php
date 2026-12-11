<?php
require_once __DIR__ . '/../includes/config.php';

requireEmployee();

$conn = db();
$userId = currentUserId();

date_default_timezone_set('Asia/Manila');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['employee_tasks_csrf'])) {
    $_SESSION['employee_tasks_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['employee_tasks_csrf'];

$message = $_SESSION['employee_tasks_message'] ?? '';
$messageType = $_SESSION['employee_tasks_message_type'] ?? 'success';

unset(
    $_SESSION['employee_tasks_message'],
    $_SESSION['employee_tasks_message_type']
);

function taskEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function taskStatusClass($status): string
{
    return match (strtolower(trim((string)$status))) {
        'completed' => 'completed',
        'in progress' => 'in-progress',
        'on hold' => 'on-hold',
        'cancelled' => 'cancelled',
        default => 'pending',
    };
}

function taskFormatDate($date): string
{
    if (empty($date)) {
        return 'No due date';
    }

    $timestamp = strtotime($date);

    if (!$timestamp) {
        return 'No due date';
    }

    return date('M d, Y', $timestamp);
}

function taskIsOverdue($dueDate, $status): bool
{
    if (empty($dueDate)) {
        return false;
    }

    if (strtolower((string)$status) === 'completed') {
        return false;
    }

    return strtotime($dueDate) < strtotime(date('Y-m-d'));
}

/*
|--------------------------------------------------------------------------
| UPDATE TASK STATUS
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_task'])) {
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrfToken, $submittedToken)) {
        $_SESSION['employee_tasks_message'] = 'Invalid request. Please try again.';
        $_SESSION['employee_tasks_message_type'] = 'error';

        header('Location: tasks.php');
        exit;
    }

    $taskId = filter_var($_POST['task_id'] ?? '', FILTER_VALIDATE_INT);
    $newStatus = trim($_POST['status'] ?? '');

    $allowedStatuses = [
        'Pending',
        'In Progress',
        'Completed'
    ];

    if (!$taskId || !in_array($newStatus, $allowedStatuses, true)) {
        $_SESSION['employee_tasks_message'] = 'Invalid task information.';
        $_SESSION['employee_tasks_message_type'] = 'error';

        header('Location: tasks.php');
        exit;
    }

    $check = $conn->prepare(
        "SELECT id, status
         FROM tasks
         WHERE id = ? AND assigned_to = ?
         LIMIT 1"
    );

    if (!$check) {
        $_SESSION['employee_tasks_message'] = 'Unable to process your request.';
        $_SESSION['employee_tasks_message_type'] = 'error';

        header('Location: tasks.php');
        exit;
    }

    $check->bind_param('ii', $taskId, $userId);
    $check->execute();

    $result = $check->get_result();
    $task = $result->fetch_assoc();

    $check->close();

    if (!$task) {
        $_SESSION['employee_tasks_message'] = 'Task not found.';
        $_SESSION['employee_tasks_message_type'] = 'error';

        header('Location: tasks.php');
        exit;
    }

    if (strtolower($task['status']) === 'cancelled') {
        $_SESSION['employee_tasks_message'] = 'Cancelled tasks cannot be updated.';
        $_SESSION['employee_tasks_message_type'] = 'error';

        header('Location: tasks.php');
        exit;
    }

    $update = $conn->prepare(
        "UPDATE tasks
         SET status = ?
         WHERE id = ? AND assigned_to = ?"
    );

    if ($update) {
        $update->bind_param('sii', $newStatus, $taskId, $userId);

        if ($update->execute()) {
            $_SESSION['employee_tasks_message'] = 'Task status successfully updated.';
            $_SESSION['employee_tasks_message_type'] = 'success';
        } else {
            $_SESSION['employee_tasks_message'] = 'Unable to update task status.';
            $_SESSION['employee_tasks_message_type'] = 'error';
        }

        $update->close();
    } else {
        $_SESSION['employee_tasks_message'] = 'Unable to process your request.';
        $_SESSION['employee_tasks_message_type'] = 'error';
    }

    header('Location: tasks.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| SEARCH AND FILTER
|--------------------------------------------------------------------------
*/

$search = trim($_GET['search'] ?? '');
$filter = trim($_GET['status'] ?? 'All');

$validFilters = [
    'All',
    'Pending',
    'In Progress',
    'Completed',
    'On Hold',
    'Cancelled'
];

if (!in_array($filter, $validFilters, true)) {
    $filter = 'All';
}

/*
|--------------------------------------------------------------------------
| TASK STATISTICS
|--------------------------------------------------------------------------
*/

$statsQuery = $conn->prepare(
    "SELECT
        COUNT(*) AS total_tasks,
        SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS completed_tasks,
        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_tasks,
        SUM(CASE WHEN status = 'In Progress' THEN 1 ELSE 0 END) AS progress_tasks,
        SUM(
            CASE
                WHEN due_date < CURDATE()
                AND status NOT IN ('Completed', 'Cancelled')
                THEN 1
                ELSE 0
            END
        ) AS overdue_tasks
     FROM tasks
     WHERE assigned_to = ?"
);

$totalTasks = 0;
$completedTasks = 0;
$pendingTasks = 0;
$progressTasks = 0;
$overdueTasks = 0;

if ($statsQuery) {
    $statsQuery->bind_param('i', $userId);
    $statsQuery->execute();

    $statsResult = $statsQuery->get_result();
    $stats = $statsResult->fetch_assoc();

    if ($stats) {
        $totalTasks = (int)($stats['total_tasks'] ?? 0);
        $completedTasks = (int)($stats['completed_tasks'] ?? 0);
        $pendingTasks = (int)($stats['pending_tasks'] ?? 0);
        $progressTasks = (int)($stats['progress_tasks'] ?? 0);
        $overdueTasks = (int)($stats['overdue_tasks'] ?? 0);
    }

    $statsQuery->close();
}

$completionRate = $totalTasks > 0
    ? round(($completedTasks / $totalTasks) * 100)
    : 0;

/*
|--------------------------------------------------------------------------
| FETCH TASKS
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        id,
        title,
        description,
        due_date,
        status
    FROM tasks
    WHERE assigned_to = ?
";

$types = 'i';
$params = [$userId];

if ($filter !== 'All') {
    $sql .= " AND status = ?";
    $types .= 's';
    $params[] = $filter;
}

if ($search !== '') {
    $sql .= " AND (title LIKE ? OR description LIKE ?)";
    $types .= 'ss';

    $searchTerm = '%' . $search . '%';

    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

$sql .= "
    ORDER BY
        CASE
            WHEN status = 'In Progress' THEN 1
            WHEN status = 'Pending' THEN 2
            WHEN status = 'Completed' THEN 3
            ELSE 4
        END,
        due_date ASC,
        id DESC
";

$tasks = [];

$taskQuery = $conn->prepare($sql);

if ($taskQuery) {
    $taskQuery->bind_param($types, ...$params);
    $taskQuery->execute();

    $taskResult = $taskQuery->get_result();

    while ($row = $taskResult->fetch_assoc()) {
        $tasks[] = $row;
    }

    $taskQuery->close();
}

/*
|--------------------------------------------------------------------------
| EMPLOYEE INFORMATION
|--------------------------------------------------------------------------
*/

$currentUser = currentUser();
$employeeName = $currentUser['name'] ?? 'Employee';

$initials = '';

foreach (preg_split('/\s+/', trim($employeeName)) as $part) {
    if ($part !== '') {
        $initials .= strtoupper(substr($part, 0, 1));
    }
}

$initials = substr($initials, 0, 2);

$today = date('l, F d, Y');

$activePage = 'tasks';
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>My Tasks | WorkPoint</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

html,
body {
    min-height: 100%;
    background: #0B1930;
    color: #EAF2FF;
    font-family: 'DM Sans', sans-serif;
}

body {
    overflow-x: hidden;
}

#wpEmployeeTasks {
    min-height: 100vh;
    background: #0B1930;
}

#wpEmployeeTasks .main-content {
    width: calc(100% - 270px);
    margin-left: 270px;
    min-height: 100vh;
    padding: 34px 38px;
}

#wpEmployeeTasks .topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 30px;
}

#wpEmployeeTasks .breadcrumb {
    color: #94A3B8;
    font-size: 13px;
    margin-bottom: 7px;
}

#wpEmployeeTasks .breadcrumb span {
    color: #60A5FA;
}

#wpEmployeeTasks .page-heading {
    font-family: 'Manrope', sans-serif;
    font-size: 25px;
    font-weight: 800;
    color: #F8FAFC;
}

#wpEmployeeTasks .topbar-right {
    display: flex;
    align-items: center;
    gap: 18px;
}

#wpEmployeeTasks .today-date {
    color: #94A3B8;
    font-size: 13px;
}

#wpEmployeeTasks .profile {
    display: flex;
    align-items: center;
    gap: 11px;
    padding-left: 18px;
    border-left: 1px solid #1E3A5F;
}

#wpEmployeeTasks .avatar {
    width: 40px;
    height: 40px;
    border-radius: 13px;
    display: flex;
    justify-content: center;
    align-items: center;
    background: linear-gradient(135deg, #2563EB, #60A5FA);
    color: white;
    font-weight: 800;
    font-size: 13px;
}

#wpEmployeeTasks .profile-name {
    font-size: 13px;
    font-weight: 700;
    color: #F1F5F9;
}

#wpEmployeeTasks .profile-role {
    color: #94A3B8;
    font-size: 11px;
    margin-top: 3px;
}

#wpEmployeeTasks .hero {
    position: relative;
    overflow: hidden;
    padding: 30px 34px;
    min-height: 190px;
    border: 1px solid #24466F;
    border-radius: 22px;
    background:
        radial-gradient(circle at 85% 20%, rgba(59,130,246,.22), transparent 28%),
        linear-gradient(115deg, #122B4B, #102440 65%, #16365E);
    margin-bottom: 26px;
}

#wpEmployeeTasks .hero-content {
    position: relative;
    z-index: 2;
    max-width: 620px;
}

#wpEmployeeTasks .hero-label {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 7px 12px;
    border-radius: 30px;
    background: rgba(96,165,250,.12);
    border: 1px solid rgba(96,165,250,.25);
    color: #93C5FD;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: .8px;
    text-transform: uppercase;
    margin-bottom: 15px;
}

#wpEmployeeTasks .hero h2 {
    font-family: 'Manrope', sans-serif;
    font-size: 27px;
    font-weight: 800;
    margin-bottom: 9px;
    color: #FFFFFF;
}

#wpEmployeeTasks .hero p {
    color: #B7C8DD;
    font-size: 13px;
    line-height: 1.8;
    max-width: 530px;
}

#wpEmployeeTasks .hero-decoration {
    position: absolute;
    right: 75px;
    top: 50%;
    transform: translateY(-50%);
    width: 135px;
    height: 135px;
    border-radius: 50%;
    border: 1px solid rgba(147,197,253,.25);
    display: flex;
    align-items: center;
    justify-content: center;
    color: #93C5FD;
    font-size: 48px;
    background: rgba(37,99,235,.10);
    box-shadow: 0 0 0 17px rgba(96,165,250,.035),
                0 0 0 34px rgba(96,165,250,.025);
}

#wpEmployeeTasks .stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 17px;
    margin-bottom: 25px;
}

#wpEmployeeTasks .stat-card {
    padding: 21px;
    border-radius: 17px;
    border: 1px solid #1E3A5F;
    background: #122B4B;
    min-width: 0;
}

#wpEmployeeTasks .stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 18px;
}

#wpEmployeeTasks .stat-icon {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
}

#wpEmployeeTasks .icon-blue {
    background: rgba(37,99,235,.16);
    color: #60A5FA;
}

#wpEmployeeTasks .icon-green {
    background: rgba(34,197,94,.13);
    color: #4ADE80;
}

#wpEmployeeTasks .icon-yellow {
    background: rgba(245,158,11,.13);
    color: #FBBF24;
}

#wpEmployeeTasks .icon-red {
    background: rgba(239,68,68,.13);
    color: #F87171;
}

#wpEmployeeTasks .stat-value {
    font-family: 'Manrope', sans-serif;
    font-size: 29px;
    font-weight: 800;
    color: #F8FAFC;
    line-height: 1;
}

#wpEmployeeTasks .stat-label {
    color: #94A3B8;
    font-size: 12px;
    margin-top: 9px;
}

#wpEmployeeTasks .progress-panel {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 25px;
    padding: 22px 25px;
    border-radius: 17px;
    border: 1px solid #1E3A5F;
    background: #122B4B;
    margin-bottom: 27px;
}

#wpEmployeeTasks .progress-info h3 {
    font-family: 'Manrope', sans-serif;
    font-size: 15px;
    font-weight: 800;
    margin-bottom: 7px;
}

#wpEmployeeTasks .progress-info p {
    color: #94A3B8;
    font-size: 12px;
}

#wpEmployeeTasks .progress-number {
    font-size: 25px;
    font-weight: 800;
    color: #60A5FA;
    white-space: nowrap;
}

#wpEmployeeTasks .progress-track {
    height: 8px;
    border-radius: 20px;
    background: #263D59;
    overflow: hidden;
    margin-top: 15px;
}

#wpEmployeeTasks .progress-fill {
    height: 100%;
    width: <?= (int)$completionRate ?>%;
    border-radius: 20px;
    background: linear-gradient(90deg, #2563EB, #60A5FA);
}

#wpEmployeeTasks .tasks-panel {
    background: #122B4B;
    border: 1px solid #1E3A5F;
    border-radius: 19px;
    overflow: hidden;
}

#wpEmployeeTasks .panel-header {
    padding: 23px 25px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    border-bottom: 1px solid #1E3A5F;
}

#wpEmployeeTasks .panel-title {
    font-family: 'Manrope', sans-serif;
    font-size: 17px;
    font-weight: 800;
}

#wpEmployeeTasks .panel-subtitle {
    color: #94A3B8;
    font-size: 12px;
    margin-top: 5px;
}

#wpEmployeeTasks .task-count {
    color: #93C5FD;
    background: rgba(37,99,235,.14);
    border: 1px solid rgba(96,165,250,.20);
    border-radius: 30px;
    padding: 7px 12px;
    font-size: 11px;
    font-weight: 700;
}

#wpEmployeeTasks .toolbar {
    padding: 19px 25px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 13px;
    border-bottom: 1px solid #1E3A5F;
}

#wpEmployeeTasks .search-form {
    display: flex;
    align-items: center;
    gap: 9px;
    flex: 1;
    max-width: 350px;
}

#wpEmployeeTasks .search-box {
    position: relative;
    width: 100%;
}

#wpEmployeeTasks .search-box i {
    position: absolute;
    left: 13px;
    top: 50%;
    transform: translateY(-50%);
    color: #64748B;
    font-size: 13px;
}

#wpEmployeeTasks .search-box input {
    width: 100%;
    height: 41px;
    padding: 0 13px 0 38px;
    border-radius: 10px;
    outline: none;
    border: 1px solid #294664;
    background: #0F2340;
    color: #EAF2FF;
    font-family: inherit;
    font-size: 12px;
}

#wpEmployeeTasks .search-box input:focus {
    border-color: #3B82F6;
}

#wpEmployeeTasks .search-box input::placeholder {
    color: #71839A;
}

#wpEmployeeTasks .search-button {
    height: 41px;
    padding: 0 15px;
    border: 0;
    border-radius: 10px;
    background: #2563EB;
    color: white;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
}

#wpEmployeeTasks .filter-tabs {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 7px;
}

#wpEmployeeTasks .filter-tabs a {
    text-decoration: none;
    color: #94A3B8;
    background: #0F2340;
    border: 1px solid #294664;
    padding: 8px 12px;
    border-radius: 9px;
    font-size: 11px;
    font-weight: 700;
    transition: .2s;
}

#wpEmployeeTasks .filter-tabs a:hover,
#wpEmployeeTasks .filter-tabs a.active {
    color: #FFFFFF;
    background: #1D4ED8;
    border-color: #2563EB;
}

#wpEmployeeTasks .alert {
    margin: 18px 25px 0;
    padding: 12px 15px;
    border-radius: 10px;
    font-size: 12px;
    display: flex;
    align-items: center;
    gap: 9px;
}

#wpEmployeeTasks .alert.success {
    color: #86EFAC;
    background: rgba(34,197,94,.10);
    border: 1px solid rgba(34,197,94,.25);
}

#wpEmployeeTasks .alert.error {
    color: #FCA5A5;
    background: rgba(239,68,68,.10);
    border: 1px solid rgba(239,68,68,.25);
}

#wpEmployeeTasks .table-wrapper {
    width: 100%;
    overflow-x: auto;
}

#wpEmployeeTasks table {
    width: 100%;
    border-collapse: collapse;
    min-width: 760px;
}

#wpEmployeeTasks thead {
    background: #102440;
}

#wpEmployeeTasks th {
    padding: 15px 20px;
    color: #8FA7C3;
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: .7px;
    text-align: left;
    font-weight: 800;
    white-space: nowrap;
}

#wpEmployeeTasks td {
    padding: 17px 20px;
    border-top: 1px solid #1E3A5F;
    color: #DCE8F8;
    font-size: 12px;
    vertical-align: middle;
}

#wpEmployeeTasks tbody tr {
    transition: .2s;
}

#wpEmployeeTasks tbody tr:hover {
    background: rgba(37,99,235,.055);
}

#wpEmployeeTasks .task-title {
    color: #F1F5F9;
    font-weight: 700;
    font-size: 13px;
    margin-bottom: 5px;
}

#wpEmployeeTasks .task-description {
    color: #8FA3BD;
    font-size: 11px;
    line-height: 1.5;
    max-width: 260px;
    overflow-wrap: anywhere;
}

#wpEmployeeTasks .status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 10px;
    border-radius: 30px;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
}

#wpEmployeeTasks .status-badge::before {
    content: '';
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}

#wpEmployeeTasks .status-badge.pending {
    color: #FBBF24;
    background: rgba(245,158,11,.12);
}

#wpEmployeeTasks .status-badge.in-progress {
    color: #60A5FA;
    background: rgba(37,99,235,.15);
}

#wpEmployeeTasks .status-badge.completed {
    color: #4ADE80;
    background: rgba(34,197,94,.12);
}

#wpEmployeeTasks .status-badge.on-hold {
    color: #C4B5FD;
    background: rgba(139,92,246,.13);
}

#wpEmployeeTasks .status-badge.cancelled {
    color: #FCA5A5;
    background: rgba(239,68,68,.12);
}

#wpEmployeeTasks .due-date {
    color: #B9C9DD;
    font-size: 11px;
    white-space: nowrap;
}

#wpEmployeeTasks .due-date.overdue {
    color: #F87171;
    font-weight: 700;
}

#wpEmployeeTasks .overdue-label {
    display: block;
    color: #F87171;
    font-size: 10px;
    margin-top: 5px;
}

#wpEmployeeTasks .status-form {
    display: flex;
    align-items: center;
    gap: 7px;
}

#wpEmployeeTasks .status-select {
    background: #0F2340;
    color: #DCE8F8;
    border: 1px solid #294664;
    border-radius: 8px;
    padding: 8px 9px;
    font-family: inherit;
    font-size: 10px;
    outline: none;
    max-width: 125px;
}

#wpEmployeeTasks .update-button {
    border: 0;
    background: #2563EB;
    color: white;
    border-radius: 8px;
    padding: 9px 11px;
    font-size: 10px;
    font-weight: 800;
    cursor: pointer;
}

#wpEmployeeTasks .update-button:hover,
#wpEmployeeTasks .search-button:hover {
    background: #1D4ED8;
}

#wpEmployeeTasks .locked-status {
    color: #64748B;
    font-size: 11px;
}

#wpEmployeeTasks .empty-state {
    padding: 65px 20px;
    text-align: center;
}

#wpEmployeeTasks .empty-icon {
    width: 62px;
    height: 62px;
    border-radius: 18px;
    background: rgba(37,99,235,.13);
    color: #60A5FA;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 23px;
    margin: 0 auto 17px;
}

#wpEmployeeTasks .empty-state h3 {
    font-family: 'Manrope', sans-serif;
    font-size: 16px;
    margin-bottom: 8px;
}

#wpEmployeeTasks .empty-state p {
    color: #94A3B8;
    font-size: 12px;
}

#wpEmployeeTasks .panel-footer {
    padding: 15px 25px;
    border-top: 1px solid #1E3A5F;
    color: #71839A;
    font-size: 11px;
}

#wpEmployeeTasks .footer-note {
    margin-top: 22px;
    text-align: center;
    color: #64748B;
    font-size: 11px;
}

/* TABLET */

@media (max-width: 1100px) {
    #wpEmployeeTasks .stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    #wpEmployeeTasks .hero-decoration {
        right: 45px;
    }
}

@media (max-width: 900px) {
    #wpEmployeeTasks .main-content {
        width: calc(100% - 78px);
        margin-left: 78px;
        padding: 28px 22px;
    }

    #wpEmployeeTasks .hero-decoration {
        right: 30px;
        width: 110px;
        height: 110px;
        font-size: 38px;
    }
}

/* MOBILE */

@media (max-width: 650px) {
    #wpEmployeeTasks .main-content {
        width: 100%;
        margin-left: 0;
        padding: 23px 15px;
    }

    #wpEmployeeTasks .topbar {
        align-items: flex-start;
    }

    #wpEmployeeTasks .topbar-right {
        gap: 0;
    }

    #wpEmployeeTasks .today-date {
        display: none;
    }

    #wpEmployeeTasks .profile {
        padding-left: 0;
        border-left: 0;
    }

    #wpEmployeeTasks .profile-details {
        display: none;
    }

    #wpEmployeeTasks .page-heading {
        font-size: 21px;
    }

    #wpEmployeeTasks .hero {
        padding: 25px 22px;
        min-height: 180px;
    }

    #wpEmployeeTasks .hero h2 {
        font-size: 22px;
    }

    #wpEmployeeTasks .hero p {
        max-width: 100%;
        font-size: 12px;
    }

    #wpEmployeeTasks .hero-decoration {
        opacity: .15;
        right: -20px;
        width: 130px;
        height: 130px;
    }

    #wpEmployeeTasks .stats-grid {
        gap: 11px;
    }

    #wpEmployeeTasks .stat-card {
        padding: 16px;
    }

    #wpEmployeeTasks .stat-value {
        font-size: 24px;
    }

    #wpEmployeeTasks .progress-panel {
        padding: 18px;
    }

    #wpEmployeeTasks .panel-header {
        padding: 19px;
    }

    #wpEmployeeTasks .toolbar {
        padding: 17px;
    }

    #wpEmployeeTasks .search-form {
        max-width: 100%;
    }

    #wpEmployeeTasks .filter-tabs {
        width: 100%;
    }

    #wpEmployeeTasks .filter-tabs a {
        font-size: 10px;
        padding: 7px 9px;
    }
}

@media (max-width: 380px) {
    #wpEmployeeTasks .stats-grid {
        grid-template-columns: 1fr 1fr;
    }

    #wpEmployeeTasks .stat-card {
        padding: 13px;
    }

    #wpEmployeeTasks .stat-value {
        font-size: 22px;
    }
}
</style>
</head>

<body>

<div id="wpEmployeeTasks">

    <?php
    $sidebarPath = __DIR__ . '/../includes/sidebar.php';

    if (file_exists($sidebarPath)) {
        require $sidebarPath;
    }
    ?>

    <main class="main-content">

        <header class="topbar">

            <div>
                <div class="breadcrumb">
                    Employee Portal / <span>My Tasks</span>
                </div>

                <h1 class="page-heading">My Tasks</h1>
            </div>

            <div class="topbar-right">

                <div class="today-date">
                    <i class="far fa-calendar"></i>
                    <?= taskEscape($today) ?>
                </div>

                <div class="profile">

                    <div class="avatar">
                        <?= taskEscape($initials ?: 'EM') ?>
                    </div>

                    <div class="profile-details">
                        <div class="profile-name">
                            <?= taskEscape($employeeName) ?>
                        </div>

                        <div class="profile-role">
                            Employee Account
                        </div>
                    </div>

                </div>

            </div>

        </header>

        <section class="hero">

            <div class="hero-content">

                <div class="hero-label">
                    <i class="fas fa-clipboard-check"></i>
                    TASK MANAGEMENT
                </div>

                <h2>Stay focused. Get things done.</h2>

                <p>
                    View your assigned tasks, monitor your progress,
                    and keep your work updated. Complete your tasks
                    on time and stay productive throughout your workday.
                </p>

            </div>

            <div class="hero-decoration">
                <i class="fas fa-list-check"></i>
            </div>

        </section>

        <section class="stats-grid">

            <div class="stat-card">

                <div class="stat-top">
                    <div class="stat-icon icon-blue">
                        <i class="fas fa-layer-group"></i>
                    </div>
                </div>

                <div class="stat-value">
                    <?= number_format($totalTasks) ?>
                </div>

                <div class="stat-label">
                    Total Assigned Tasks
                </div>

            </div>

            <div class="stat-card">

                <div class="stat-top">
                    <div class="stat-icon icon-green">
                        <i class="fas fa-circle-check"></i>
                    </div>
                </div>

                <div class="stat-value">
                    <?= number_format($completedTasks) ?>
                </div>

                <div class="stat-label">
                    Completed Tasks
                </div>

            </div>

            <div class="stat-card">

                <div class="stat-top">
                    <div class="stat-icon icon-yellow">
                        <i class="fas fa-hourglass-half"></i>
                    </div>
                </div>

                <div class="stat-value">
                    <?= number_format($pendingTasks) ?>
                </div>

                <div class="stat-label">
                    Pending Tasks
                </div>

            </div>

            <div class="stat-card">

                <div class="stat-top">
                    <div class="stat-icon icon-red">
                        <i class="fas fa-calendar-xmark"></i>
                    </div>
                </div>

                <div class="stat-value">
                    <?= number_format($overdueTasks) ?>
                </div>

                <div class="stat-label">
                    Overdue Tasks
                </div>

            </div>

        </section>

        <section class="progress-panel">

            <div style="flex:1;">

                <div class="progress-info">
                    <h3>Overall Task Progress</h3>

                    <p>
                        You have completed
                        <?= number_format($completedTasks) ?>
                        out of
                        <?= number_format($totalTasks) ?>
                        assigned tasks.
                    </p>
                </div>

                <div class="progress-track">
                    <div class="progress-fill"></div>
                </div>

            </div>

            <div class="progress-number">
                <?= (int)$completionRate ?>%
            </div>

        </section>

        <section class="tasks-panel">

            <div class="panel-header">

                <div>
                    <h2 class="panel-title">Task List</h2>

                    <p class="panel-subtitle">
                        Manage and monitor your assigned work.
                    </p>
                </div>

                <div class="task-count">
                    <?= count($tasks) ?> TASKS FOUND
                </div>

            </div>

            <?php if ($message !== ''): ?>

                <div class="alert <?= $messageType === 'error' ? 'error' : 'success' ?>">

                    <i class="fas <?= $messageType === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check' ?>"></i>

                    <?= taskEscape($message) ?>

                </div>

            <?php endif; ?>

            <div class="toolbar">

                <form method="GET" class="search-form">

                    <div class="search-box">

                        <i class="fas fa-search"></i>

                        <input
                            type="text"
                            name="search"
                            placeholder="Search task title or description..."
                            value="<?= taskEscape($search) ?>"
                        >

                    </div>

                    <input
                        type="hidden"
                        name="status"
                        value="<?= taskEscape($filter) ?>"
                    >

                    <button type="submit" class="search-button">
                        Search
                    </button>

                </form>

                <div class="filter-tabs">

                    <?php foreach ($validFilters as $statusFilter): ?>

                        <a
                            href="?status=<?= urlencode($statusFilter) ?>&search=<?= urlencode($search) ?>"
                            class="<?= $filter === $statusFilter ? 'active' : '' ?>"
                        >
                            <?= taskEscape($statusFilter) ?>
                        </a>

                    <?php endforeach; ?>

                </div>

            </div>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>Task Details</th>
                            <th>Due Date</th>
                            <th>Status</th>
                            <th>Update Status</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($tasks) > 0): ?>

                        <?php foreach ($tasks as $task): ?>

                            <?php
                            $status = $task['status'] ?? 'Pending';
                            $isOverdue = taskIsOverdue(
                                $task['due_date'] ?? null,
                                $status
                            );
                            ?>

                            <tr>

                                <td>

                                    <div class="task-title">
                                        <?= taskEscape($task['title']) ?>
                                    </div>

                                    <div class="task-description">
                                        <?= taskEscape($task['description'] ?: 'No description provided.') ?>
                                    </div>

                                </td>

                                <td>

                                    <div class="due-date <?= $isOverdue ? 'overdue' : '' ?>">
                                        <?= taskEscape(taskFormatDate($task['due_date'])) ?>
                                    </div>

                                    <?php if ($isOverdue): ?>
                                        <span class="overdue-label">
                                            <i class="fas fa-triangle-exclamation"></i>
                                            Overdue
                                        </span>
                                    <?php endif; ?>

                                </td>

                                <td>

                                    <span class="status-badge <?= taskStatusClass($status) ?>">
                                        <?= taskEscape($status) ?>
                                    </span>

                                </td>

                                <td>

                                    <?php if (strtolower($status) === 'cancelled'): ?>

                                        <span class="locked-status">
                                            <i class="fas fa-lock"></i>
                                            Locked
                                        </span>

                                    <?php else: ?>

                                        <form method="POST" class="status-form">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= taskEscape($csrfToken) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="task_id"
                                                value="<?= (int)$task['id'] ?>"
                                            >

                                            <select
                                                name="status"
                                                class="status-select"
                                                required
                                            >

                                                <option
                                                    value="Pending"
                                                    <?= $status === 'Pending' ? 'selected' : '' ?>
                                                >
                                                    Pending
                                                </option>

                                                <option
                                                    value="In Progress"
                                                    <?= $status === 'In Progress' ? 'selected' : '' ?>
                                                >
                                                    In Progress
                                                </option>

                                                <option
                                                    value="Completed"
                                                    <?= $status === 'Completed' ? 'selected' : '' ?>
                                                >
                                                    Completed
                                                </option>

                                            </select>

                                            <button
                                                type="submit"
                                                name="update_task"
                                                class="update-button"
                                                title="Update task status"
                                            >
                                                <i class="fas fa-check"></i>
                                            </button>

                                        </form>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="4">

                                <div class="empty-state">

                                    <div class="empty-icon">
                                        <i class="fas fa-clipboard-list"></i>
                                    </div>

                                    <h3>No Tasks Found</h3>

                                    <p>
                                        <?php if ($search !== '' || $filter !== 'All'): ?>
                                            No tasks match your current search or filter.
                                        <?php else: ?>
                                            You don't have any assigned tasks yet.
                                        <?php endif; ?>
                                    </p>

                                </div>

                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <div class="panel-footer">
                Showing <?= count($tasks) ?> task(s) assigned to your account.
            </div>

        </section>

        <div class="footer-note">
            WorkPoint Work-from-Home Monitoring System
            &copy; <?= date('Y') ?>
        </div>

    </main>

</div>

</body>
</html>