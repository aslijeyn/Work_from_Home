
<?php
require_once __DIR__ . '/../includes/config.php';
requireAdmin();

$conn = db();
$adminId = currentUserId();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['reports_csrf'])) {
    $_SESSION['reports_csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['reports_csrf'];

$today = date('Y-m-d');
$firstDay = date('Y-m-01');

$startDate = $_GET['start_date'] ?? $firstDay;
$endDate = $_GET['end_date'] ?? $today;

$datePattern = '/^\d{4}-\d{2}-\d{2}$/';

if (
    !is_string($startDate) ||
    !is_string($endDate) ||
    !preg_match($datePattern, $startDate) ||
    !preg_match($datePattern, $endDate) ||
    !checkdate((int)substr($startDate, 5, 2), (int)substr($startDate, 8, 2), (int)substr($startDate, 0, 4)) ||
    !checkdate((int)substr($endDate, 5, 2), (int)substr($endDate, 8, 2), (int)substr($endDate, 0, 4))
) {
    $startDate = $firstDay;
    $endDate = $today;
}

if ($startDate > $endDate) {
    [$startDate, $endDate] = [$endDate, $startDate];
}

$message = '';
$messageType = 'success';

/*
|--------------------------------------------------------------------------
| REPORT QUERY HELPER
|--------------------------------------------------------------------------
| Supports any number of prepared statement parameters.
*/

function reportRows($conn, $sql, ...$params)
{
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        throw new RuntimeException(
            'Report query preparation failed: ' . $conn->error
        );
    }

    if (!empty($params)) {
        $types = str_repeat('s', count($params));
        $bindValues = [$types];

        foreach ($params as $key => $value) {
            $bindValues[] = &$params[$key];
        }

        if (!call_user_func_array([$stmt, 'bind_param'], $bindValues)) {
            $error = $stmt->error;
            $stmt->close();

            throw new RuntimeException(
                'Report parameter binding failed: ' . $error
            );
        }
    }

    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();

        throw new RuntimeException(
            'Report query execution failed: ' . $error
        );
    }

    $result = $stmt->get_result();

    $rows = $result
        ? $result->fetch_all(MYSQLI_ASSOC)
        : [];

    $stmt->close();

    return $rows;
}

function reportNumber($value, $decimals = 0)
{
    return number_format((float)($value ?? 0), $decimals);
}

function reportPercent($part, $total)
{
    if ((float)$total <= 0) {
        return 0;
    }

    return round(((float)$part / (float)$total) * 100, 1);
}

function reportDate($date)
{
    if (!$date) {
        return '—';
    }

    return date('M d, Y', strtotime($date));
}

function reportInitials($name)
{
    $parts = preg_split('/\s+/', trim((string)$name));
    $initials = '';

    foreach (array_slice($parts, 0, 2) as $part) {
        if ($part !== '') {
            $initials .= strtoupper(substr($part, 0, 1));
        }
    }

    return $initials ?: 'U';
}

/*
|--------------------------------------------------------------------------
| CSV EXPORT
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'export_report'
) {
    if (!hash_equals($csrf, $_POST['csrf_token'] ?? '')) {
        die('Invalid security token. Please refresh the page.');
    }

    $exportStart = $_POST['start_date'] ?? $startDate;
    $exportEnd = $_POST['end_date'] ?? $endDate;

    if (
        !is_string($exportStart) ||
        !is_string($exportEnd) ||
        !preg_match($datePattern, $exportStart) ||
        !preg_match($datePattern, $exportEnd)
    ) {
        die('Invalid report date range.');
    }

    if ($exportStart > $exportEnd) {
        [$exportStart, $exportEnd] = [$exportEnd, $exportStart];
    }

    $attendanceExport = reportRows(
        $conn,
        "SELECT u.name, a.attendance_date, a.time_in, a.time_out, a.status
         FROM attendance a
         LEFT JOIN users u ON u.id = a.user_id
         WHERE a.attendance_date BETWEEN ? AND ?
         ORDER BY a.attendance_date DESC, u.name ASC",
        $exportStart,
        $exportEnd
    );

    $taskExport = reportRows(
        $conn,
        "SELECT u.name, t.title, t.priority, t.status,
                t.start_date, t.due_date, t.completed_at
         FROM tasks t
         LEFT JOIN users u ON u.id = t.assigned_to
         WHERE DATE(t.created_at) BETWEEN ? AND ?
         ORDER BY t.created_at DESC",
        $exportStart,
        $exportEnd
    );

    $activityExport = reportRows(
        $conn,
        "SELECT u.name, wa.activity_date, wa.title,
                wa.hours_spent, wa.progress_percentage, wa.status
         FROM work_activities wa
         LEFT JOIN users u ON u.id = wa.user_id
         WHERE wa.activity_date BETWEEN ? AND ?
         ORDER BY wa.activity_date DESC",
        $exportStart,
        $exportEnd
    );

    $leaveExport = reportRows(
        $conn,
        "SELECT u.name, l.leave_type, l.start_date, l.end_date,
                l.total_days, l.status
         FROM leave_requests l
         LEFT JOIN users u ON u.id = l.user_id
         WHERE l.start_date BETWEEN ? AND ?
         ORDER BY l.start_date DESC",
        $exportStart,
        $exportEnd
    );

    header('Content-Type: text/csv; charset=utf-8');
    header(
        'Content-Disposition: attachment; filename=workpoint-analytics-' .
        date('Y-m-d') . '.csv'
    );

    $output = fopen('php://output', 'w');

    fputcsv($output, ['WORKPOINT ANALYTICS AND REPORTS']);
    fputcsv($output, ['Report Period', $exportStart . ' to ' . $exportEnd]);
    fputcsv($output, []);

    fputcsv($output, ['ATTENDANCE REPORT']);
    fputcsv($output, ['Employee', 'Date', 'Time In', 'Time Out', 'Status']);

    foreach ($attendanceExport as $row) {
        fputcsv($output, [
            $row['name'] ?? 'Unknown',
            $row['attendance_date'],
            $row['time_in'],
            $row['time_out'],
            $row['status']
        ]);
    }

    fputcsv($output, []);
    fputcsv($output, ['TASK REPORT']);
    fputcsv($output, [
        'Employee', 'Task', 'Priority', 'Status',
        'Start Date', 'Due Date', 'Completed At'
    ]);

    foreach ($taskExport as $row) {
        fputcsv($output, [
            $row['name'] ?? 'Unassigned',
            $row['title'],
            $row['priority'],
            $row['status'],
            $row['start_date'],
            $row['due_date'],
            $row['completed_at']
        ]);
    }

    fputcsv($output, []);
    fputcsv($output, ['WORK ACTIVITY REPORT']);
    fputcsv($output, [
        'Employee', 'Date', 'Activity',
        'Hours Spent', 'Progress', 'Status'
    ]);

    foreach ($activityExport as $row) {
        fputcsv($output, [
            $row['name'] ?? 'Unknown',
            $row['activity_date'],
            $row['title'],
            $row['hours_spent'],
            $row['progress_percentage'],
            $row['status']
        ]);
    }

    fputcsv($output, []);
    fputcsv($output, ['LEAVE REQUEST REPORT']);
    fputcsv($output, [
        'Employee', 'Leave Type', 'Start Date',
        'End Date', 'Total Days', 'Status'
    ]);

    foreach ($leaveExport as $row) {
        fputcsv($output, [
            $row['name'] ?? 'Unknown',
            $row['leave_type'],
            $row['start_date'],
            $row['end_date'],
            $row['total_days'],
            $row['status']
        ]);
    }

    fclose($output);
    exit;
}

/*
|--------------------------------------------------------------------------
| ATTENDANCE ANALYTICS
|--------------------------------------------------------------------------
*/

$attendanceStats = reportRows(
    $conn,
    "SELECT
        COUNT(*) AS total_records,
        SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) AS present_count,
        SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) AS late_count,
        SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) AS absent_count,
        SUM(CASE WHEN status = 'Half Day' THEN 1 ELSE 0 END) AS half_day_count
     FROM attendance
     WHERE attendance_date BETWEEN ? AND ?",
    $startDate,
    $endDate
);

$attendanceStats = $attendanceStats[0] ?? [];

$dailyAttendance = reportRows(
    $conn,
    "SELECT attendance_date,
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) AS present_count,
        SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) AS late_count,
        SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) AS absent_count
     FROM attendance
     WHERE attendance_date BETWEEN ? AND ?
     GROUP BY attendance_date
     ORDER BY attendance_date ASC",
    $startDate,
    $endDate
);

/*
|--------------------------------------------------------------------------
| TASK ANALYTICS
|--------------------------------------------------------------------------
*/

$taskStats = reportRows(
    $conn,
    "SELECT
        COUNT(*) AS total_tasks,
        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_count,
        SUM(CASE WHEN status = 'In Progress' THEN 1 ELSE 0 END) AS in_progress_count,
        SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS completed_count,
        SUM(CASE WHEN status = 'On Hold' THEN 1 ELSE 0 END) AS on_hold_count,
        SUM(CASE WHEN status = 'Cancelled' THEN 1 ELSE 0 END) AS cancelled_count
     FROM tasks
     WHERE DATE(created_at) BETWEEN ? AND ?",
    $startDate,
    $endDate
);

$taskStats = $taskStats[0] ?? [];

$taskPriorities = reportRows(
    $conn,
    "SELECT priority, COUNT(*) AS total
     FROM tasks
     WHERE DATE(created_at) BETWEEN ? AND ?
     GROUP BY priority
     ORDER BY FIELD(priority, 'Urgent', 'High', 'Medium', 'Low')",
    $startDate,
    $endDate
);

/*
|--------------------------------------------------------------------------
| WORK ACTIVITY ANALYTICS
|--------------------------------------------------------------------------
*/

$activityStats = reportRows(
    $conn,
    "SELECT
        COUNT(*) AS total_activities,
        COALESCE(SUM(hours_spent), 0) AS total_hours,
        COALESCE(AVG(progress_percentage), 0) AS average_progress,
        SUM(CASE WHEN status = 'Submitted' THEN 1 ELSE 0 END) AS submitted_count,
        SUM(CASE WHEN status = 'Reviewed' THEN 1 ELSE 0 END) AS reviewed_count,
        SUM(CASE WHEN status = 'Needs Revision' THEN 1 ELSE 0 END) AS revision_count
     FROM work_activities
     WHERE activity_date BETWEEN ? AND ?",
    $startDate,
    $endDate
);

$activityStats = $activityStats[0] ?? [];

$activityByDate = reportRows(
    $conn,
    "SELECT activity_date,
        COUNT(*) AS total_activities,
        COALESCE(SUM(hours_spent), 0) AS total_hours
     FROM work_activities
     WHERE activity_date BETWEEN ? AND ?
     GROUP BY activity_date
     ORDER BY activity_date ASC",
    $startDate,
    $endDate
);

/*
|--------------------------------------------------------------------------
| LEAVE ANALYTICS
|--------------------------------------------------------------------------
*/

$leaveStats = reportRows(
    $conn,
    "SELECT
        COUNT(*) AS total_requests,
        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_count,
        SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) AS approved_count,
        SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) AS rejected_count,
        SUM(CASE WHEN status = 'Cancelled' THEN 1 ELSE 0 END) AS cancelled_count,
        COALESCE(SUM(CASE WHEN status = 'Approved' THEN total_days ELSE 0 END), 0) AS approved_days
     FROM leave_requests
     WHERE start_date BETWEEN ? AND ?",
    $startDate,
    $endDate
);

$leaveStats = $leaveStats[0] ?? [];

$leaveTypes = reportRows(
    $conn,
    "SELECT leave_type, COUNT(*) AS total
     FROM leave_requests
     WHERE start_date BETWEEN ? AND ?
     GROUP BY leave_type
     ORDER BY total DESC",
    $startDate,
    $endDate
);

/*
|--------------------------------------------------------------------------
| EMPLOYEE PERFORMANCE
|--------------------------------------------------------------------------
| This query has 12 placeholders.
| Six date pairs are supplied below.
*/

$employeePerformance = reportRows(
    $conn,
    "SELECT
        u.id,
        u.name,
        u.email,

        (SELECT COUNT(*)
         FROM attendance a
         WHERE a.user_id = u.id
         AND a.attendance_date BETWEEN ? AND ?) AS attendance_count,

        (SELECT COUNT(*)
         FROM tasks t
         WHERE t.assigned_to = u.id
         AND DATE(t.created_at) BETWEEN ? AND ?) AS total_tasks,

        (SELECT COUNT(*)
         FROM tasks t
         WHERE t.assigned_to = u.id
         AND t.status = 'Completed'
         AND DATE(t.created_at) BETWEEN ? AND ?) AS completed_tasks,

        (SELECT COUNT(*)
         FROM tasks t
         WHERE t.assigned_to = u.id
         AND t.status IN ('Pending', 'In Progress', 'On Hold')
         AND DATE(t.created_at) BETWEEN ? AND ?) AS active_tasks,

        (SELECT COALESCE(SUM(wa.hours_spent), 0)
         FROM work_activities wa
         WHERE wa.user_id = u.id
         AND wa.activity_date BETWEEN ? AND ?) AS total_hours,

        (SELECT COALESCE(AVG(wa.progress_percentage), 0)
         FROM work_activities wa
         WHERE wa.user_id = u.id
         AND wa.activity_date BETWEEN ? AND ?) AS average_progress

     FROM users u
     WHERE u.role = 'employee'
     ORDER BY u.name ASC",

    $startDate,
    $endDate,

    $startDate,
    $endDate,

    $startDate,
    $endDate,

    $startDate,
    $endDate,

    $startDate,
    $endDate,

    $startDate,
    $endDate
);

/*
|--------------------------------------------------------------------------
| RECENT REPORT RECORDS
|--------------------------------------------------------------------------
*/

$recentTasks = reportRows(
    $conn,
    "SELECT t.title, t.status, t.priority, t.due_date,
            u.name AS employee_name
     FROM tasks t
     LEFT JOIN users u ON u.id = t.assigned_to
     WHERE DATE(t.created_at) BETWEEN ? AND ?
     ORDER BY t.created_at DESC
     LIMIT 8",
    $startDate,
    $endDate
);

$recentLeaves = reportRows(
    $conn,
    "SELECT l.leave_type, l.start_date, l.end_date,
            l.total_days, l.status,
            u.name AS employee_name
     FROM leave_requests l
     LEFT JOIN users u ON u.id = l.user_id
     WHERE l.start_date BETWEEN ? AND ?
     ORDER BY l.created_at DESC
     LIMIT 8",
    $startDate,
    $endDate
);

/*
|--------------------------------------------------------------------------
| SUMMARY VALUES
|--------------------------------------------------------------------------
*/

$totalEmployeesResult = $conn->query(
    "SELECT COUNT(*) AS total FROM users WHERE role = 'employee'"
);

$totalEmployees = $totalEmployeesResult
    ? (int)$totalEmployeesResult->fetch_assoc()['total']
    : 0;

$totalTasks = (int)($taskStats['total_tasks'] ?? 0);
$completedTasks = (int)($taskStats['completed_count'] ?? 0);
$taskCompletionRate = reportPercent($completedTasks, $totalTasks);

$totalAttendance = (int)($attendanceStats['total_records'] ?? 0);
$presentCount = (int)($attendanceStats['present_count'] ?? 0);
$attendanceRate = reportPercent($presentCount, $totalAttendance);

$totalActivities = (int)($activityStats['total_activities'] ?? 0);
$totalHours = (float)($activityStats['total_hours'] ?? 0);

$leaveTotal = (int)($leaveStats['total_requests'] ?? 0);
$pendingLeaves = (int)($leaveStats['pending_count'] ?? 0);

$taskChartLabels = array_column($taskPriorities, 'priority');
$taskChartValues = array_map('intval', array_column($taskPriorities, 'total'));

$dailyLabels = array_map(
    fn($row) => date('M d', strtotime($row['attendance_date'])),
    $dailyAttendance
);

$dailyPresent = array_map('intval', array_column($dailyAttendance, 'present_count'));
$dailyLate = array_map('intval', array_column($dailyAttendance, 'late_count'));
$dailyAbsent = array_map('intval', array_column($dailyAttendance, 'absent_count'));

$activityLabels = array_map(
    fn($row) => date('M d', strtotime($row['activity_date'])),
    $activityByDate
);

$activityHours = array_map(
    'floatval',
    array_column($activityByDate, 'total_hours')
);

$taskStatusLabels = [
    'Pending',
    'In Progress',
    'Completed',
    'On Hold',
    'Cancelled'
];

$taskStatusValues = [
    (int)($taskStats['pending_count'] ?? 0),
    (int)($taskStats['in_progress_count'] ?? 0),
    (int)($taskStats['completed_count'] ?? 0),
    (int)($taskStats['on_hold_count'] ?? 0),
    (int)($taskStats['cancelled_count'] ?? 0)
];

$leaveStatusLabels = [
    'Pending',
    'Approved',
    'Rejected',
    'Cancelled'
];

$leaveStatusValues = [
    (int)($leaveStats['pending_count'] ?? 0),
    (int)($leaveStats['approved_count'] ?? 0),
    (int)($leaveStats['rejected_count'] ?? 0),
    (int)($leaveStats['cancelled_count'] ?? 0)
];

include __DIR__ . '/../includes/sidebar.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Analytics & Reports | WorkPoint</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
:root {
    --navy: #0B1930;
    --navy2: #102746;
    --navy3: #16365D;
    --panel: #10233F;
    --panel2: #142C4C;
    --blue: #2563EB;
    --blue2: #1D4ED8;
    --blue-light: #60A5FA;
    --text: #F8FAFC;
    --muted: #94A3B8;
    --border: #1E3A5F;
    --green: #34D399;
    --yellow: #FBBF24;
    --red: #F87171;
    --purple: #A78BFA;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: var(--navy);
    color: var(--text);
    font-family: 'DM Sans', sans-serif;
}

.reports-main {
    width: calc(100% - 270px);
    margin-left: 270px;
    min-height: 100vh;
    padding: 34px 38px 55px;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 20px;
    margin-bottom: 26px;
}

.eyebrow {
    color: var(--blue-light);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.6px;
    margin-bottom: 8px;
}

.page-header h1 {
    font: 800 29px 'Manrope', sans-serif;
    margin: 0 0 7px;
    color: #FFFFFF;
}

.page-header p {
    color: var(--muted);
    font-size: 13px;
    margin: 0;
}

.header-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
}

.btn {
    border: 0;
    border-radius: 9px;
    padding: 11px 15px;
    font: 700 12px 'DM Sans', sans-serif;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    cursor: pointer;
    text-decoration: none;
    transition: .2s ease;
}

.btn svg {
    width: 15px;
    height: 15px;
}

.btn-primary {
    background: var(--blue);
    color: #FFFFFF;
}

.btn-primary:hover {
    background: #3B82F6;
    transform: translateY(-1px);
}

.btn-secondary {
    background: #1B3657;
    border: 1px solid #294768;
    color: #DCE6F2;
}

.btn-secondary:hover {
    background: #24466F;
}

.filter-panel {
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 19px;
    margin-bottom: 23px;
}

.filter-title {
    font: 800 13px 'Manrope', sans-serif;
    margin-bottom: 14px;
    color: #FFFFFF;
}

.filter-form {
    display: flex;
    align-items: flex-end;
    gap: 13px;
    flex-wrap: wrap;
}

.filter-field {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.filter-field label {
    color: #A8B8CC;
    font-size: 11px;
    font-weight: 700;
}

.filter-field input {
    min-width: 175px;
    padding: 10px 12px;
    background: #0B1D35;
    border: 1px solid #294768;
    border-radius: 8px;
    color: #FFFFFF;
    font: 500 12px 'DM Sans', sans-serif;
    outline: none;
}

.filter-field input:focus {
    border-color: var(--blue-light);
    box-shadow: 0 0 0 3px rgba(37,99,235,.15);
}

.filter-hint {
    color: #647D9D;
    font-size: 11px;
    margin-left: auto;
    align-self: center;
}

.section-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin: 29px 0 15px;
}

.section-heading h2 {
    font: 800 16px 'Manrope', sans-serif;
    margin: 0;
    color: #FFFFFF;
}

.section-heading p {
    margin: 4px 0 0;
    color: var(--muted);
    font-size: 11px;
}

.section-tag {
    color: #93C5FD;
    background: #1B3D68;
    border: 1px solid #294768;
    border-radius: 30px;
    padding: 6px 10px;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
}

.kpi-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
}

.kpi-card {
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 18px;
    min-width: 0;
    position: relative;
    overflow: hidden;
}

.kpi-card::after {
    content: '';
    position: absolute;
    width: 90px;
    height: 90px;
    border-radius: 50%;
    right: -35px;
    top: -38px;
    background: rgba(96,165,250,.07);
}

.kpi-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 17px;
}

.kpi-label {
    color: #A8B8CC;
    font-size: 11px;
    font-weight: 700;
}

.kpi-icon {
    width: 35px;
    height: 35px;
    border-radius: 10px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.kpi-icon svg {
    width: 18px;
    height: 18px;
}

.kpi-icon.blue {
    background: #1B3D68;
    color: #93C5FD;
}

.kpi-icon.green {
    background: #123B35;
    color: #6EE7B7;
}

.kpi-icon.yellow {
    background: #49391B;
    color: #FCD34D;
}

.kpi-icon.purple {
    background: #342957;
    color: #C4B5FD;
}

.kpi-value {
    font: 800 27px 'Manrope', sans-serif;
    color: #FFFFFF;
    line-height: 1.1;
}

.kpi-sub {
    color: #7189A7;
    font-size: 10px;
    margin-top: 8px;
}

.chart-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 17px;
}

.chart-card {
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 19px;
    min-width: 0;
}

.chart-card.full {
    grid-column: 1 / -1;
}

.chart-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 16px;
}

.chart-header h3 {
    font: 800 13px 'Manrope', sans-serif;
    margin: 0 0 5px;
    color: #FFFFFF;
}

.chart-header p {
    margin: 0;
    font-size: 10px;
    color: var(--muted);
}

.chart-container {
    position: relative;
    height: 260px;
    width: 100%;
}

.chart-card.full .chart-container {
    height: 290px;
}

.chart-empty {
    height: 100%;
    display: grid;
    place-items: center;
    color: #7189A7;
    font-size: 12px;
    text-align: center;
}

.performance-table,
.data-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

.table-wrap {
    overflow-x: auto;
}

.performance-table th,
.data-table th {
    text-align: left;
    padding: 12px;
    background: #142C4C;
    color: #8FA5C0;
    font-size: 10px;
    letter-spacing: .6px;
    text-transform: uppercase;
    white-space: nowrap;
}

.performance-table td,
.data-table td {
    padding: 13px 12px;
    border-bottom: 1px solid var(--border);
    font-size: 11px;
    color: #B8C7D9;
    white-space: nowrap;
}

.performance-table tbody tr:hover,
.data-table tbody tr:hover {
    background: #142C4C;
}

.employee-cell {
    display: flex;
    align-items: center;
    gap: 10px;
}

.employee-avatar {
    width: 32px;
    height: 32px;
    border-radius: 9px;
    background: linear-gradient(135deg, #16365D, #2563EB);
    display: grid;
    place-items: center;
    color: #FFFFFF;
    font-size: 10px;
    font-weight: 800;
    flex-shrink: 0;
}

.employee-info strong {
    display: block;
    color: #FFFFFF;
    font-size: 11px;
}

.employee-info span {
    display: block;
    color: #7189A7;
    font-size: 10px;
    margin-top: 3px;
}

.progress-track {
    width: 85px;
    height: 6px;
    border-radius: 20px;
    background: #243F60;
    overflow: hidden;
}

.progress-fill {
    height: 100%;
    background: linear-gradient(90deg, #2563EB, #60A5FA);
    border-radius: 20px;
}

.progress-value {
    color: #93C5FD;
    font-weight: 800;
    font-size: 10px;
    margin-top: 5px;
}

.status {
    display: inline-block;
    padding: 5px 8px;
    border-radius: 30px;
    font-size: 9px;
    font-weight: 800;
}

.status.completed,
.status.approved,
.status.reviewed {
    background: #123B35;
    color: #6EE7B7;
}

.status.pending,
.status.submitted {
    background: #49391B;
    color: #FCD34D;
}

.status.progress,
.status.in-progress {
    background: #1B3D68;
    color: #93C5FD;
}

.status.rejected,
.status.cancelled,
.status.revision {
    background: #451F2A;
    color: #FDA4AF;
}

.status.hold {
    background: #342957;
    color: #C4B5FD;
}

.metric-strip {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
    margin-top: 17px;
}

.metric-item {
    background: #142C4C;
    border: 1px solid var(--border);
    border-radius: 11px;
    padding: 13px;
}

.metric-item span {
    display: block;
    color: var(--muted);
    font-size: 10px;
    margin-bottom: 7px;
}

.metric-item strong {
    font: 800 18px 'Manrope', sans-serif;
    color: #FFFFFF;
}

.empty-row {
    text-align: center;
    padding: 25px !important;
    color: #7189A7 !important;
}

.report-footer {
    margin-top: 28px;
    padding: 17px 0 0;
    border-top: 1px solid var(--border);
    display: flex;
    justify-content: space-between;
    gap: 12px;
    color: #647D9D;
    font-size: 10px;
}

@media(max-width:1200px) {
    .kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width:1000px) {
    .reports-main {
        padding: 27px 24px 45px;
    }

    .chart-grid {
        grid-template-columns: 1fr;
    }

    .chart-card.full {
        grid-column: auto;
    }
}

@media(max-width:900px) {
    .reports-main {
        width: calc(100% - 78px);
        margin-left: 78px;
        padding: 25px 20px 40px;
    }
}

@media(max-width:650px) {
    .reports-main {
        width: 100%;
        margin-left: 0;
        padding: 20px 14px 35px;
    }

    .page-header {
        flex-direction: column;
    }

    .page-header h1 {
        font-size: 24px;
    }

    .header-actions {
        width: 100%;
    }

    .header-actions .btn {
        flex: 1;
    }

    .kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .kpi-card {
        padding: 14px;
    }

    .kpi-value {
        font-size: 22px;
    }

    .filter-form {
        align-items: stretch;
    }

    .filter-field {
        width: 100%;
    }

    .filter-field input {
        width: 100%;
    }

    .filter-form .btn {
        width: 100%;
    }

    .filter-hint {
        margin-left: 0;
    }

    .metric-strip {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .chart-container {
        height: 230px;
    }

    .report-footer {
        flex-direction: column;
    }
}

@media print {
    body {
        background: #FFFFFF !important;
        color: #111827 !important;
    }

    .reports-main {
        width: 100% !important;
        margin: 0 !important;
        padding: 15px !important;
    }

    .filter-panel,
    .header-actions,
    .settings-nav,
    .btn {
        display: none !important;
    }

    .kpi-card,
    .chart-card,
    .filter-panel {
        background: #FFFFFF !important;
        border: 1px solid #D1D5DB !important;
        box-shadow: none !important;
        break-inside: avoid;
    }

    .kpi-value,
    .page-header h1,
    .section-heading h2,
    .chart-header h3,
    .employee-info strong,
    .metric-item strong {
        color: #111827 !important;
    }

    .kpi-label,
    .kpi-sub,
    .page-header p,
    .chart-header p,
    .performance-table td,
    .data-table td {
        color: #374151 !important;
    }

    .chart-grid,
    .kpi-grid {
        break-inside: avoid;
    }

    .performance-table th,
    .data-table th {
        background: #E5E7EB !important;
        color: #111827 !important;
    }

    .performance-table td,
    .data-table td {
        border-color: #D1D5DB !important;
    }
}
</style>
</head>

<body>

<main class="reports-main">

    <header class="page-header">
        <div>
            <div class="eyebrow">WORKFORCE INTELLIGENCE</div>
            <h1>Analytics & Reports</h1>
            <p>Monitor employee performance, attendance, tasks, work activities, and leave records.</p>
        </div>

        <div class="header-actions">
            <button type="button" class="btn btn-secondary" onclick="window.print()">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>
                    <path d="M6 14h12v8H6z"/>
                </svg>
                Print Report
            </button>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="export_report">
                <input type="hidden" name="start_date" value="<?= e($startDate) ?>">
                <input type="hidden" name="end_date" value="<?= e($endDate) ?>">
                <button type="submit" class="btn btn-primary">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                        <path d="m7 10 5 5 5-5M12 15V3"/>
                    </svg>
                    Export CSV
                </button>
            </form>
        </div>
    </header>

    <section class="filter-panel">
        <div class="filter-title">Report Date Range</div>

        <form method="GET" class="filter-form">
            <div class="filter-field">
                <label for="start_date">Start Date</label>
                <input type="date" id="start_date" name="start_date" value="<?= e($startDate) ?>" required>
            </div>

            <div class="filter-field">
                <label for="end_date">End Date</label>
                <input type="date" id="end_date" name="end_date" value="<?= e($endDate) ?>" required>
            </div>

            <button type="submit" class="btn btn-primary">Apply Filter</button>
            <a href="reports.php" class="btn btn-secondary">Reset</a>

            <span class="filter-hint">
                Showing reports from <?= e(reportDate($startDate)) ?> to <?= e(reportDate($endDate)) ?>
            </span>
        </form>
    </section>

    <div class="section-heading">
        <div>
            <h2>System Overview</h2>
            <p>Key workforce metrics for the selected reporting period.</p>
        </div>
        <span class="section-tag">OVERVIEW</span>
    </div>

    <section class="kpi-grid">

        <div class="kpi-card">
            <div class="kpi-top">
                <span class="kpi-label">Total Employees</span>
                <div class="kpi-icon blue">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                        <circle cx="10" cy="7" r="4"/>
                        <path d="M20 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>
                    </svg>
                </div>
            </div>
            <div class="kpi-value"><?= reportNumber($totalEmployees) ?></div>
            <div class="kpi-sub">Registered employee accounts</div>
        </div>

        <div class="kpi-card">
            <div class="kpi-top">
                <span class="kpi-label">Attendance Rate</span>
                <div class="kpi-icon green">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M9 11l3 3L22 4"/>
                        <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
                    </svg>
                </div>
            </div>
            <div class="kpi-value"><?= reportNumber($attendanceRate, 1) ?>%</div>
            <div class="kpi-sub"><?= reportNumber($presentCount) ?> present records out of <?= reportNumber($totalAttendance) ?></div>
        </div>

        <div class="kpi-card">
            <div class="kpi-top">
                <span class="kpi-label">Task Completion</span>
                <div class="kpi-icon yellow">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <rect x="4" y="4" width="16" height="18" rx="2"/>
                        <path d="M9 4V2h6v2M8 11h8M8 15h5"/>
                    </svg>
                </div>
            </div>
            <div class="kpi-value"><?= reportNumber($taskCompletionRate, 1) ?>%</div>
            <div class="kpi-sub"><?= reportNumber($completedTasks) ?> completed out of <?= reportNumber($totalTasks) ?> tasks</div>
        </div>

        <div class="kpi-card">
            <div class="kpi-top">
                <span class="kpi-label">Work Hours Logged</span>
                <div class="kpi-icon purple">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <circle cx="12" cy="12" r="9"/>
                        <path d="M12 7v5l3 2"/>
                    </svg>
                </div>
            </div>
            <div class="kpi-value"><?= reportNumber($totalHours, 1) ?></div>
            <div class="kpi-sub"><?= reportNumber($totalActivities) ?> submitted work activities</div>
        </div>

    </section>

    <div class="section-heading">
        <div>
            <h2>Attendance Analytics</h2>
            <p>Attendance records and daily attendance trends.</p>
        </div>
        <span class="section-tag">ATTENDANCE</span>
    </div>

    <section class="chart-grid">

        <div class="chart-card full">
            <div class="chart-header">
                <div>
                    <h3>Daily Attendance Trend</h3>
                    <p>Present, late, and absent records per day.</p>
                </div>
            </div>
            <div class="chart-container">
                <?php if (!$dailyAttendance): ?>
                    <div class="chart-empty">No attendance records found for this period.</div>
                <?php else: ?>
                    <canvas id="attendanceTrendChart"></canvas>
                <?php endif; ?>
            </div>
        </div>

        <div class="chart-card">
            <div class="chart-header">
                <div>
                    <h3>Attendance Summary</h3>
                    <p>Distribution of recorded attendance statuses.</p>
                </div>
            </div>
            <div class="chart-container">
                <?php if ($totalAttendance === 0): ?>
                    <div class="chart-empty">No attendance data available.</div>
                <?php else: ?>
                    <canvas id="attendanceSummaryChart"></canvas>
                <?php endif; ?>
            </div>
        </div>

        <div class="chart-card">
            <div class="chart-header">
                <div>
                    <h3>Attendance Metrics</h3>
                    <p>Summary of attendance records.</p>
                </div>
            </div>

            <div class="metric-strip" style="grid-template-columns:repeat(2,minmax(0,1fr));">
                <div class="metric-item">
                    <span>Present</span>
                    <strong><?= reportNumber($attendanceStats['present_count'] ?? 0) ?></strong>
                </div>
                <div class="metric-item">
                    <span>Late</span>
                    <strong><?= reportNumber($attendanceStats['late_count'] ?? 0) ?></strong>
                </div>
                <div class="metric-item">
                    <span>Absent</span>
                    <strong><?= reportNumber($attendanceStats['absent_count'] ?? 0) ?></strong>
                </div>
                <div class="metric-item">
                    <span>Half Day</span>
                    <strong><?= reportNumber($attendanceStats['half_day_count'] ?? 0) ?></strong>
                </div>
            </div>
        </div>

    </section>

    <div class="section-heading">
        <div>
            <h2>Task Analytics</h2>
            <p>Task status distribution and assigned task priorities.</p>
        </div>
        <span class="section-tag">TASK MANAGEMENT</span>
    </div>

    <section class="chart-grid">

        <div class="chart-card">
            <div class="chart-header">
                <div>
                    <h3>Task Status Distribution</h3>
                    <p>Number of tasks per status.</p>
                </div>
            </div>
            <div class="chart-container">
                <?php if ($totalTasks === 0): ?>
                    <div class="chart-empty">No task records found for this period.</div>
                <?php else: ?>
                    <canvas id="taskStatusChart"></canvas>
                <?php endif; ?>
            </div>
        </div>

        <div class="chart-card">
            <div class="chart-header">
                <div>
                    <h3>Task Priority Distribution</h3>
                    <p>Tasks grouped according to priority.</p>
                </div>
            </div>
            <div class="chart-container">
                <?php if (!$taskPriorities): ?>
                    <div class="chart-empty">No task priority data available.</div>
                <?php else: ?>
                    <canvas id="taskPriorityChart"></canvas>
                <?php endif; ?>
            </div>
        </div>

    </section>

    <div class="metric-strip">
        <div class="metric-item">
            <span>Total Tasks</span>
            <strong><?= reportNumber($totalTasks) ?></strong>
        </div>
        <div class="metric-item">
            <span>Completed</span>
            <strong><?= reportNumber($taskStats['completed_count'] ?? 0) ?></strong>
        </div>
        <div class="metric-item">
            <span>In Progress</span>
            <strong><?= reportNumber($taskStats['in_progress_count'] ?? 0) ?></strong>
        </div>
        <div class="metric-item">
            <span>Pending</span>
            <strong><?= reportNumber($taskStats['pending_count'] ?? 0) ?></strong>
        </div>
    </div>

    <div class="section-heading">
        <div>
            <h2>Work Activity Analytics</h2>
            <p>Employee work submissions, hours logged, and reported progress.</p>
        </div>
        <span class="section-tag">WORK ACTIVITY</span>
    </div>

    <section class="chart-grid">

        <div class="chart-card full">
            <div class="chart-header">
                <div>
                    <h3>Daily Work Hours</h3>
                    <p>Total hours recorded through employee work activity submissions.</p>
                </div>
            </div>
            <div class="chart-container">
                <?php if (!$activityByDate): ?>
                    <div class="chart-empty">No work activity records found for this period.</div>
                <?php else: ?>
                    <canvas id="activityHoursChart"></canvas>
                <?php endif; ?>
            </div>
        </div>

        <div class="chart-card">
            <div class="chart-header">
                <div>
                    <h3>Work Activity Status</h3>
                    <p>Submission and review status distribution.</p>
                </div>
            </div>
            <div class="chart-container">
                <?php if ($totalActivities === 0): ?>
                    <div class="chart-empty">No work activity data available.</div>
                <?php else: ?>
                    <canvas id="activityStatusChart"></canvas>
                <?php endif; ?>
            </div>
        </div>

        <div class="chart-card">
            <div class="chart-header">
                <div>
                    <h3>Work Activity Summary</h3>
                    <p>Overall employee work activity metrics.</p>
                </div>
            </div>

            <div class="metric-strip" style="grid-template-columns:repeat(2,minmax(0,1fr));">
                <div class="metric-item">
                    <span>Total Activities</span>
                    <strong><?= reportNumber($totalActivities) ?></strong>
                </div>
                <div class="metric-item">
                    <span>Total Hours</span>
                    <strong><?= reportNumber($totalHours, 1) ?></strong>
                </div>
                <div class="metric-item">
                    <span>Average Progress</span>
                    <strong><?= reportNumber($activityStats['average_progress'] ?? 0, 1) ?>%</strong>
                </div>
                <div class="metric-item">
                    <span>Needs Revision</span>
                    <strong><?= reportNumber($activityStats['revision_count'] ?? 0) ?></strong>
                </div>
            </div>
        </div>

    </section>

    <div class="section-heading">
        <div>
            <h2>Leave Request Analytics</h2>
            <p>Employee leave requests, approval status, and leave categories.</p>
        </div>
        <span class="section-tag">LEAVE MANAGEMENT</span>
    </div>

    <section class="chart-grid">

        <div class="chart-card">
            <div class="chart-header">
                <div>
                    <h3>Leave Request Status</h3>
                    <p>Distribution of leave request decisions.</p>
                </div>
            </div>
            <div class="chart-container">
                <?php if ($leaveTotal === 0): ?>
                    <div class="chart-empty">No leave requests found for this period.</div>
                <?php else: ?>
                    <canvas id="leaveStatusChart"></canvas>
                <?php endif; ?>
            </div>
        </div>

        <div class="chart-card">
            <div class="chart-header">
                <div>
                    <h3>Leave Type Distribution</h3>
                    <p>Number of requests per leave category.</p>
                </div>
            </div>
            <div class="chart-container">
                <?php if (!$leaveTypes): ?>
                    <div class="chart-empty">No leave category data available.</div>
                <?php else: ?>
                    <canvas id="leaveTypeChart"></canvas>
                <?php endif; ?>
            </div>
        </div>

    </section>

    <div class="metric-strip">
        <div class="metric-item">
            <span>Total Requests</span>
            <strong><?= reportNumber($leaveTotal) ?></strong>
        </div>
        <div class="metric-item">
            <span>Pending Requests</span>
            <strong><?= reportNumber($pendingLeaves) ?></strong>
        </div>
        <div class="metric-item">
            <span>Approved Requests</span>
            <strong><?= reportNumber($leaveStats['approved_count'] ?? 0) ?></strong>
        </div>
        <div class="metric-item">
            <span>Approved Leave Days</span>
            <strong><?= reportNumber($leaveStats['approved_days'] ?? 0) ?></strong>
        </div>
    </div>

    <div class="section-heading">
        <div>
            <h2>Employee Performance</h2>
            <p>Individual employee attendance, task completion, and work activity summary.</p>
        </div>
        <span class="section-tag">PERFORMANCE</span>
    </div>

    <section class="chart-card">
        <div class="chart-header">
            <div>
                <h3>Employee Performance Report</h3>
                <p>Performance data based on records within the selected date range.</p>
            </div>
        </div>

        <div class="table-wrap">
            <table class="performance-table">
                <thead>
                    <tr>
                        <th>Employee</th>
                        <th>Attendance Records</th>
                        <th>Total Tasks</th>
                        <th>Completed</th>
                        <th>Active Tasks</th>
                        <th>Completion Rate</th>
                        <th>Work Hours</th>
                        <th>Avg. Progress</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$employeePerformance): ?>
                        <tr>
                            <td colspan="8" class="empty-row">No employee records available.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($employeePerformance as $employee): ?>
                            <?php
                                $employeeTaskRate = reportPercent(
                                    $employee['completed_tasks'],
                                    $employee['total_tasks']
                                );
                            ?>
                            <tr>
                                <td>
                                    <div class="employee-cell">
                                        <div class="employee-avatar">
                                            <?= e(reportInitials($employee['name'])) ?>
                                        </div>
                                        <div class="employee-info">
                                            <strong><?= e($employee['name']) ?></strong>
                                            <span><?= e($employee['email']) ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td><?= reportNumber($employee['attendance_count']) ?></td>
                                <td><?= reportNumber($employee['total_tasks']) ?></td>
                                <td><?= reportNumber($employee['completed_tasks']) ?></td>
                                <td><?= reportNumber($employee['active_tasks']) ?></td>
                                <td>
                                    <div class="progress-track">
                                        <div class="progress-fill" style="width:<?= min(100, $employeeTaskRate) ?>%"></div>
                                    </div>
                                    <div class="progress-value"><?= reportNumber($employeeTaskRate, 1) ?>%</div>
                                </td>
                                <td><?= reportNumber($employee['total_hours'], 1) ?> hrs</td>
                                <td><?= reportNumber($employee['average_progress'], 1) ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <div class="section-heading">
        <div>
            <h2>Recent Task Records</h2>
            <p>Latest tasks created within the selected reporting period.</p>
        </div>
    </div>

    <section class="chart-card">
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Task</th>
                        <th>Assigned Employee</th>
                        <th>Priority</th>
                        <th>Status</th>
                        <th>Due Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$recentTasks): ?>
                        <tr><td colspan="5" class="empty-row">No task records found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentTasks as $task): ?>
                            <?php
                                $taskStatusClass = match ($task['status']) {
                                    'Completed' => 'completed',
                                    'In Progress' => 'in-progress',
                                    'Pending' => 'pending',
                                    'On Hold' => 'hold',
                                    'Cancelled' => 'cancelled',
                                    default => ''
                                };
                            ?>
                            <tr>
                                <td><strong><?= e($task['title']) ?></strong></td>
                                <td><?= e($task['employee_name'] ?? 'Unassigned') ?></td>
                                <td><?= e($task['priority']) ?></td>
                                <td>
                                    <span class="status <?= e($taskStatusClass) ?>">
                                        <?= e($task['status']) ?>
                                    </span>
                                </td>
                                <td><?= e(reportDate($task['due_date'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <div class="section-heading">
        <div>
            <h2>Recent Leave Requests</h2>
            <p>Latest leave requests submitted within the selected reporting period.</p>
        </div>
    </div>

    <section class="chart-card">
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Employee</th>
                        <th>Leave Type</th>
                        <th>Start Date</th>
                        <th>End Date</th>
                        <th>Total Days</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$recentLeaves): ?>
                        <tr><td colspan="6" class="empty-row">No leave requests found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentLeaves as $leave): ?>
                            <?php
                                $leaveStatusClass = match ($leave['status']) {
                                    'Approved' => 'approved',
                                    'Pending' => 'pending',
                                    'Rejected' => 'rejected',
                                    'Cancelled' => 'cancelled',
                                    default => ''
                                };
                            ?>
                            <tr>
                                <td><strong><?= e($leave['employee_name'] ?? 'Unknown') ?></strong></td>
                                <td><?= e($leave['leave_type']) ?></td>
                                <td><?= e(reportDate($leave['start_date'])) ?></td>
                                <td><?= e(reportDate($leave['end_date'])) ?></td>
                                <td><?= reportNumber($leave['total_days']) ?></td>
                                <td>
                                    <span class="status <?= e($leaveStatusClass) ?>">
                                        <?= e($leave['status']) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <footer class="report-footer">
        <span>WorkPoint Workforce Intelligence</span>
        <span>Reporting Period: <?= e(reportDate($startDate)) ?> – <?= e(reportDate($endDate)) ?></span>
        <span>Generated: <?= e(date('M d, Y h:i A')) ?></span>
    </footer>

</main>

<script>
Chart.defaults.color = '#94A3B8';
Chart.defaults.font.family = 'DM Sans';
Chart.defaults.font.size = 11;

const chartColors = {
    blue: '#60A5FA',
    green: '#34D399',
    yellow: '#FBBF24',
    red: '#F87171',
    purple: '#A78BFA',
    muted: '#64748B'
};

const commonOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: {
            position: 'bottom',
            labels: {
                usePointStyle: true,
                pointStyle: 'circle',
                padding: 17,
                color: '#A8B8CC'
            }
        }
    }
};

<?php if ($dailyAttendance): ?>
new Chart(document.getElementById('attendanceTrendChart'), {
    type: 'line',
    data: {
        labels: <?= json_encode($dailyLabels) ?>,
        datasets: [
            {
                label: 'Present',
                data: <?= json_encode($dailyPresent) ?>,
                borderColor: chartColors.green,
                backgroundColor: 'rgba(52,211,153,.10)',
                tension: .35,
                fill: true
            },
            {
                label: 'Late',
                data: <?= json_encode($dailyLate) ?>,
                borderColor: chartColors.yellow,
                backgroundColor: 'rgba(251,191,36,.06)',
                tension: .35,
                fill: true
            },
            {
                label: 'Absent',
                data: <?= json_encode($dailyAbsent) ?>,
                borderColor: chartColors.red,
                backgroundColor: 'rgba(248,113,113,.06)',
                tension: .35,
                fill: true
            }
        ]
    },
    options: {
        ...commonOptions,
        scales: {
            x: {
                grid: { color: 'rgba(148,163,184,.08)' },
                ticks: { color: '#94A3B8' }
            },
            y: {
                beginAtZero: true,
                grid: { color: 'rgba(148,163,184,.08)' },
                ticks: { precision: 0, color: '#94A3B8' }
            }
        }
    }
});
<?php endif; ?>

<?php if ($totalAttendance > 0): ?>
new Chart(document.getElementById('attendanceSummaryChart'), {
    type: 'doughnut',
    data: {
        labels: ['Present', 'Late', 'Absent', 'Half Day'],
        datasets: [{
            data: [
                <?= (int)($attendanceStats['present_count'] ?? 0) ?>,
                <?= (int)($attendanceStats['late_count'] ?? 0) ?>,
                <?= (int)($attendanceStats['absent_count'] ?? 0) ?>,
                <?= (int)($attendanceStats['half_day_count'] ?? 0) ?>
            ],
            backgroundColor: [
                chartColors.green,
                chartColors.yellow,
                chartColors.red,
                chartColors.purple
            ],
            borderColor: '#10233F',
            borderWidth: 4,
            hoverOffset: 5
        }]
    },
    options: {
        ...commonOptions,
        cutout: '68%'
    }
});
<?php endif; ?>

<?php if ($totalTasks > 0): ?>
new Chart(document.getElementById('taskStatusChart'), {
    type: 'doughnut',
    data: {
        labels: <?= json_encode($taskStatusLabels) ?>,
        datasets: [{
            data: <?= json_encode($taskStatusValues) ?>,
            backgroundColor: [
                chartColors.yellow,
                chartColors.blue,
                chartColors.green,
                chartColors.purple,
                chartColors.red
            ],
            borderColor: '#10233F',
            borderWidth: 4,
            hoverOffset: 5
        }]
    },
    options: {
        ...commonOptions,
        cutout: '65%'
    }
});
<?php endif; ?>

<?php if ($taskPriorities): ?>
new Chart(document.getElementById('taskPriorityChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($taskChartLabels) ?>,
        datasets: [{
            label: 'Tasks',
            data: <?= json_encode($taskChartValues) ?>,
            backgroundColor: [
                chartColors.red,
                chartColors.yellow,
                chartColors.blue,
                chartColors.green
            ],
            borderRadius: 7,
            maxBarThickness: 48
        }]
    },
    options: {
        ...commonOptions,
        plugins: {
            legend: { display: false }
        },
        scales: {
            x: {
                grid: { display: false },
                ticks: { color: '#A8B8CC' }
            },
            y: {
                beginAtZero: true,
                grid: { color: 'rgba(148,163,184,.08)' },
                ticks: { precision: 0, color: '#94A3B8' }
            }
        }
    }
});
<?php endif; ?>

<?php if ($activityByDate): ?>
new Chart(document.getElementById('activityHoursChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($activityLabels) ?>,
        datasets: [{
            label: 'Hours Logged',
            data: <?= json_encode($activityHours) ?>,
            backgroundColor: 'rgba(96,165,250,.75)',
            borderColor: chartColors.blue,
            borderWidth: 1,
            borderRadius: 7,
            maxBarThickness: 45
        }]
    },
    options: {
        ...commonOptions,
        plugins: {
            legend: { display: false }
        },
        scales: {
            x: {
                grid: { display: false },
                ticks: { color: '#A8B8CC' }
            },
            y: {
                beginAtZero: true,
                grid: { color: 'rgba(148,163,184,.08)' },
                ticks: { color: '#94A3B8' }
            }
        }
    }
});
<?php endif; ?>

<?php if ($totalActivities > 0): ?>
new Chart(document.getElementById('activityStatusChart'), {
    type: 'doughnut',
    data: {
        labels: ['Submitted', 'Reviewed', 'Needs Revision'],
        datasets: [{
            data: [
                <?= (int)($activityStats['submitted_count'] ?? 0) ?>,
                <?= (int)($activityStats['reviewed_count'] ?? 0) ?>,
                <?= (int)($activityStats['revision_count'] ?? 0) ?>
            ],
            backgroundColor: [
                chartColors.yellow,
                chartColors.green,
                chartColors.red
            ],
            borderColor: '#10233F',
            borderWidth: 4,
            hoverOffset: 5
        }]
    },
    options: {
        ...commonOptions,
        cutout: '65%'
    }
});
<?php endif; ?>

<?php if ($leaveTotal > 0): ?>
new Chart(document.getElementById('leaveStatusChart'), {
    type: 'doughnut',
    data: {
        labels: <?= json_encode($leaveStatusLabels) ?>,
        datasets: [{
            data: <?= json_encode($leaveStatusValues) ?>,
            backgroundColor: [
                chartColors.yellow,
                chartColors.green,
                chartColors.red,
                chartColors.purple
            ],
            borderColor: '#10233F',
            borderWidth: 4,
            hoverOffset: 5
        }]
    },
    options: {
        ...commonOptions,
        cutout: '65%'
    }
});
<?php endif; ?>

<?php if ($leaveTypes): ?>
new Chart(document.getElementById('leaveTypeChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode(array_column($leaveTypes, 'leave_type')) ?>,
        datasets: [{
            label: 'Requests',
            data: <?= json_encode(array_map('intval', array_column($leaveTypes, 'total'))) ?>,
            backgroundColor: 'rgba(167,139,250,.75)',
            borderColor: chartColors.purple,
            borderWidth: 1,
            borderRadius: 7,
            maxBarThickness: 42
        }]
    },
    options: {
        ...commonOptions,
        indexAxis: 'y',
        plugins: {
            legend: { display: false }
        },
        scales: {
            x: {
                beginAtZero: true,
                grid: { color: 'rgba(148,163,184,.08)' },
                ticks: { precision: 0, color: '#94A3B8' }
            },
            y: {
                grid: { display: false },
                ticks: { color: '#A8B8CC' }
            }
        }
    }
});
<?php endif; ?>
</script>

</body>
</html>
