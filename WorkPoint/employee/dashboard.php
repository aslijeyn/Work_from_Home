
<?php
require_once __DIR__ . '/../includes/config.php';

requireEmployee();

$conn = db();
$userId = currentUserId();
$user = currentUser();

date_default_timezone_set('Asia/Manila');

function employeeDashboardCount($conn, $sql, $types = '', ...$params)
{
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return 0;
    }

    if ($types !== '' && !empty($params)) {
        $bindValues = [$types];

        foreach ($params as $key => $value) {
            $bindValues[] = &$params[$key];
        }

        call_user_func_array([$stmt, 'bind_param'], $bindValues);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    return (int)($row['total'] ?? 0);
}

function employeeDashboardRows($conn, $sql, $types = '', ...$params)
{
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return [];
    }

    if ($types !== '' && !empty($params)) {
        $bindValues = [$types];

        foreach ($params as $key => $value) {
            $bindValues[] = &$params[$key];
        }

        call_user_func_array([$stmt, 'bind_param'], $bindValues);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();

    return $rows;
}

function employeeDashboardInitials($name)
{
    $parts = preg_split('/\s+/', trim($name));
    $initials = '';

    foreach (array_slice($parts, 0, 2) as $part) {
        if ($part !== '') {
            $initials .= strtoupper(substr($part, 0, 1));
        }
    }

    return $initials ?: 'EM';
}

function employeeDashboardStatusClass($status)
{
    return strtolower(str_replace(' ', '-', trim((string)$status)));
}

$employeeName = $user['name'] ?? 'Employee';
$employeeEmail = $user['email'] ?? '';

$today = date('Y-m-d');
$greeting = date('H') < 12
    ? 'Good morning'
    : (date('H') < 18 ? 'Good afternoon' : 'Good evening');

$totalTasks = employeeDashboardCount(
    $conn,
    "SELECT COUNT(*) AS total FROM tasks WHERE assigned_to = ?",
    'i',
    $userId
);

$completedTasks = employeeDashboardCount(
    $conn,
    "SELECT COUNT(*) AS total FROM tasks WHERE assigned_to = ? AND status = 'Completed'",
    'i',
    $userId
);

$pendingTasks = employeeDashboardCount(
    $conn,
    "SELECT COUNT(*) AS total FROM tasks WHERE assigned_to = ? AND status IN ('Pending', 'In Progress')",
    'i',
    $userId
);

$todayAttendance = employeeDashboardRows(
    $conn,
    "SELECT * FROM attendance WHERE user_id = ? AND attendance_date = ? LIMIT 1",
    'is',
    $userId,
    $today
);

$attendanceRecord = $todayAttendance[0] ?? null;

$attendanceStatus = $attendanceRecord['status'] ?? 'Not Recorded';

$timeIn = !empty($attendanceRecord['time_in'])
    ? date('h:i A', strtotime($attendanceRecord['time_in']))
    : '--:--';

$timeOut = !empty($attendanceRecord['time_out'])
    ? date('h:i A', strtotime($attendanceRecord['time_out']))
    : '--:--';

$attendanceDays = employeeDashboardCount(
    $conn,
    "SELECT COUNT(*) AS total
     FROM attendance
     WHERE user_id = ?
     AND MONTH(attendance_date) = MONTH(CURDATE())
     AND YEAR(attendance_date) = YEAR(CURDATE())",
    'i',
    $userId
);

$pendingLeaves = employeeDashboardCount(
    $conn,
    "SELECT COUNT(*) AS total FROM leave_requests WHERE user_id = ? AND status = 'Pending'",
    'i',
    $userId
);

$unreadNotifications = employeeDashboardCount(
    $conn,
    "SELECT COUNT(*) AS total FROM notifications WHERE user_id = ? AND is_read = 0",
    'i',
    $userId
);

$totalActivities = employeeDashboardCount(
    $conn,
    "SELECT COUNT(*) AS total FROM work_activities WHERE user_id = ?",
    'i',
    $userId
);

$recentTasks = employeeDashboardRows(
    $conn,
    "SELECT id, title, priority, status, due_date, created_at
     FROM tasks
     WHERE assigned_to = ?
     ORDER BY created_at DESC
     LIMIT 5",
    'i',
    $userId
);

$recentActivities = employeeDashboardRows(
    $conn,
    "SELECT title, activity_date, hours_spent, progress_percentage, status
     FROM work_activities
     WHERE user_id = ?
     ORDER BY created_at DESC
     LIMIT 5",
    'i',
    $userId
);

$announcements = employeeDashboardRows(
    $conn,
    "SELECT title, content, priority, publish_date
     FROM announcements
     WHERE status = 'Published'
       AND audience IN ('All', 'Employees')
       AND publish_date <= CURDATE()
       AND (expiry_date IS NULL OR expiry_date >= CURDATE())
     ORDER BY
       CASE priority
           WHEN 'Urgent' THEN 1
           WHEN 'Important' THEN 2
           ELSE 3
       END,
       publish_date DESC
     LIMIT 3"
);

$taskCompletion = $totalTasks > 0
    ? round(($completedTasks / $totalTasks) * 100)
    : 0;

require_once __DIR__ . '/../includes/sidebar.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Employee Dashboard | WorkPoint</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        :root {
            --navy: #101E33;
            --navy-deep: #0B1930;
            --navy-light: #142944;
            --navy-card: #172F4D;
            --navy-hover: #1C3B61;
            --blue: #2563EB;
            --blue-light: #60A5FA;
            --white: #FFFFFF;
            --text: #EAF2FF;
            --muted: #94A3B8;
            --border: rgba(148, 180, 220, .14);
            --green: #22C55E;
            --yellow: #F59E0B;
            --red: #EF4444;
        }

        /* GLOBAL LAYOUT */

        html,
        body {
            margin: 0 !important;
            padding: 0 !important;
            min-height: 100%;
            background: var(--navy) !important;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            color: var(--text);
            overflow-x: hidden;
        }

        * {
            box-sizing: border-box;
        }

        .main-content {
            position: relative;
            display: block;
            width: calc(100% - 270px);
            margin: 0 0 0 270px;
            padding: 34px 38px 25px;
            min-height: 100vh;
            background: var(--navy);
            overflow-x: hidden;
        }

        /* PAGE HEADER */

        .page-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            margin-bottom: 25px;
        }

        .page-heading {
            min-width: 0;
        }

        .page-eyebrow {
            color: #8EACD1;
            font-size: 9px;
            font-weight: 800;
            letter-spacing: 1.5px;
            margin-bottom: 8px;
        }

        .page-heading h1 {
            color: white;
            font: 800 26px 'Manrope', sans-serif;
            letter-spacing: -.8px;
            margin: 0 0 5px;
        }

        .page-heading p {
            color: var(--muted);
            font-size: 11px;
            margin: 0;
        }

        .header-date {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 11px 14px;
            border: 1px solid var(--border);
            border-radius: 9px;
            background: #142944;
            color: #C9D9EF;
            font-size: 9px;
            font-weight: 700;
            white-space: nowrap;
        }

        .header-date i {
            color: var(--blue-light);
            font-size: 12px;
        }

        /* WELCOME BANNER */

        .welcome-card {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            min-height: 190px;
            padding: 29px 34px;
            margin-bottom: 25px;
            overflow: hidden;
            border: 1px solid rgba(130,180,240,.2);
            border-radius: 15px;
            background: linear-gradient(110deg, #09172B 0%, #102D50 48%, #174A94 100%);
        }

        .welcome-card::before {
            content: '';
            position: absolute;
            width: 250px;
            height: 250px;
            right: 7%;
            top: -155px;
            border: 1px solid rgba(255,255,255,.13);
            border-radius: 50%;
            box-shadow:
                0 0 0 35px rgba(255,255,255,.035),
                0 0 0 70px rgba(255,255,255,.025);
        }

        .welcome-card::after {
            content: '';
            position: absolute;
            width: 130px;
            height: 130px;
            right: 25%;
            bottom: -105px;
            border: 1px solid rgba(255,255,255,.1);
            border-radius: 50%;
        }

        .welcome-text {
            position: relative;
            z-index: 2;
            max-width: 580px;
        }

        .welcome-label {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #A9CCF6;
            font-size: 8px;
            font-weight: 800;
            letter-spacing: 1.5px;
        }

        .welcome-label span {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #60A5FA;
            box-shadow: 0 0 0 5px rgba(96,165,250,.13);
        }

        .welcome-text h2 {
            color: white;
            font: 800 27px 'Manrope', sans-serif;
            letter-spacing: -.8px;
            margin: 14px 0 7px;
        }

        .welcome-text p {
            color: #BDD0E8;
            font-size: 10px;
            line-height: 1.8;
            margin: 0;
        }

        .welcome-date {
            margin-top: 15px;
            color: #93C5FD;
            font-size: 9px;
            font-weight: 700;
        }

        .welcome-avatar {
            position: relative;
            z-index: 2;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 76px;
            height: 76px;
            min-width: 76px;
            border: 1px solid rgba(255,255,255,.25);
            border-radius: 20px;
            background: rgba(255,255,255,.13);
            color: white;
            font: 800 24px 'Manrope';
            box-shadow: 0 12px 30px rgba(0,0,0,.12);
        }

        /* SECTION HEADINGS */

        .section-title {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin: 27px 0 14px;
        }

        .section-title h3 {
            color: #F1F6FF;
            font: 800 14px 'Manrope';
            margin: 0;
        }

        .section-title span {
            color: #829AB8;
            font-size: 8px;
        }

        /* STATISTICS */

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
        }

        .stat-card {
            position: relative;
            min-width: 0;
            padding: 17px;
            overflow: hidden;
            border: 1px solid var(--border);
            border-radius: 11px;
            background: linear-gradient(145deg, #172F4D, #12243B);
            transition: .2s ease;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            border-color: rgba(96,165,250,.4);
            background: #193554;
        }

        .stat-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 13px;
        }

        .stat-label-top {
            color: #8FA6C2;
            font-size: 7px;
            font-weight: 800;
            letter-spacing: 1px;
        }

        .stat-icon {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
            border-radius: 9px;
            font-size: 13px;
        }

        .icon-blue {
            color: #93C5FD;
            background: rgba(37,99,235,.17);
        }

        .icon-green {
            color: #6EE7B7;
            background: rgba(34,197,94,.14);
        }

        .icon-yellow {
            color: #FCD34D;
            background: rgba(245,158,11,.14);
        }

        .icon-purple {
            color: #C4B5FD;
            background: rgba(139,92,246,.16);
        }

        .stat-number {
            color: white;
            font: 800 26px 'Manrope';
            margin-bottom: 4px;
        }

        .stat-label {
            color: #94A3B8;
            font-size: 8px;
        }

        /* MAIN CONTENT GRID */

        .content-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.5fr) minmax(260px, .9fr);
            gap: 15px;
            align-items: start;
        }

        .content-column {
            display: flex;
            flex-direction: column;
            gap: 15px;
            min-width: 0;
        }

        /* PANELS */

        .panel {
            min-width: 0;
            padding: 18px;
            border: 1px solid var(--border);
            border-radius: 12px;
            background: linear-gradient(145deg, #172F4D, #12243B);
        }

        .panel-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 15px;
        }

        .panel-heading {
            display: flex;
            align-items: center;
            gap: 9px;
            min-width: 0;
        }

        .panel-heading > i {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 29px;
            height: 29px;
            min-width: 29px;
            border-radius: 8px;
            background: rgba(37,99,235,.14);
            color: #60A5FA;
            font-size: 11px;
        }

        .panel-header h3 {
            color: #F1F6FF;
            font: 800 11px 'Manrope';
            margin: 0;
        }

        .panel-header a {
            color: #93C5FD;
            font-size: 8px;
            font-weight: 800;
            text-decoration: none;
            white-space: nowrap;
        }

        .panel-header a:hover {
            color: white;
        }

        /* TASK TABLE */

        .table-wrap {
            width: 100%;
            overflow-x: auto;
        }

        .dashboard-table {
            width: 100%;
            min-width: 500px;
            border-collapse: collapse;
        }

        .dashboard-table th {
            padding: 11px 9px;
            background: rgba(7,22,43,.35);
            color: #819AB8;
            font-size: 7px;
            font-weight: 800;
            letter-spacing: .8px;
            text-align: left;
            white-space: nowrap;
        }

        .dashboard-table td {
            padding: 12px 9px;
            border-bottom: 1px solid rgba(148,180,220,.1);
            color: #B8C9DE;
            font-size: 8px;
            white-space: nowrap;
        }

        .dashboard-table tr:last-child td {
            border-bottom: none;
        }

        .task-name {
            max-width: 180px;
            overflow: hidden;
            color: #F1F6FF !important;
            font-weight: 700;
            text-overflow: ellipsis;
        }

        /* STATUS LABELS */

        .status {
            display: inline-flex;
            align-items: center;
            padding: 5px 8px;
            border-radius: 20px;
            background: rgba(148,163,184,.13);
            color: #CBD5E1;
            font-size: 7px;
            font-weight: 800;
            white-space: nowrap;
        }

        .status.completed,
        .status.approved,
        .status.reviewed {
            background: rgba(34,197,94,.13);
            color: #6EE7B7;
        }

        .status.pending,
        .status.submitted {
            background: rgba(245,158,11,.13);
            color: #FCD34D;
        }

        .status.in-progress,
        .status.published {
            background: rgba(59,130,246,.15);
            color: #93C5FD;
        }

        .status.rejected,
        .status.needs-revision,
        .status.cancelled {
            background: rgba(239,68,68,.13);
            color: #FCA5A5;
        }

        .priority {
            font-size: 8px;
            font-weight: 800;
        }

        .priority.urgent,
        .priority.high {
            color: #F87171;
        }

        .priority.medium {
            color: #FCD34D;
        }

        .priority.low {
            color: #6EE7B7;
        }

        /* EMPTY STATE */

        .empty-state {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 30px 15px;
            text-align: center;
            color: var(--muted);
        }

        .empty-state i {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 43px;
            height: 43px;
            margin-bottom: 11px;
            border-radius: 13px;
            background: rgba(59,130,246,.1);
            color: #6D91BE;
            font-size: 17px;
        }

        .empty-state p {
            color: #94A3B8;
            font-size: 9px;
            margin: 0;
        }

        /* ATTENDANCE CARD */

        .attendance-card {
            padding: 18px;
            border: 1px solid rgba(96,165,250,.2);
            border-radius: 12px;
            background: linear-gradient(145deg, #173B64, #102846);
        }

        .attendance-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 18px;
        }

        .attendance-heading h3 {
            color: white;
            font: 800 11px 'Manrope';
            margin: 0;
        }

        .attendance-heading i {
            display: grid;
            place-items: center;
            width: 30px;
            height: 30px;
            border-radius: 9px;
            background: rgba(96,165,250,.14);
            color: #93C5FD;
            font-size: 12px;
        }

        .attendance-state {
            color: #A9C0DD;
            font-size: 8px;
            margin-bottom: 6px;
        }

        .attendance-value {
            color: white;
            font: 800 22px 'Manrope';
            margin-bottom: 16px;
        }

        .attendance-times {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 9px;
        }

        .time-box {
            padding: 11px;
            border: 1px solid rgba(148,180,220,.12);
            border-radius: 8px;
            background: rgba(4,17,34,.35);
        }

        .time-box small {
            display: block;
            color: #8FA6C2;
            font-size: 7px;
            font-weight: 800;
            margin-bottom: 6px;
        }

        .time-box strong {
            color: white;
            font: 800 13px 'Manrope';
        }

        /* TASK PROGRESS */

        .progress-panel {
            padding: 17px;
            border: 1px solid var(--border);
            border-radius: 12px;
            background: linear-gradient(145deg, #172F4D, #12243B);
        }

        .progress-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 13px;
        }

        .progress-heading h3 {
            color: white;
            font: 800 10px 'Manrope';
            margin: 0;
        }

        .progress-heading strong {
            color: #93C5FD;
            font: 800 16px 'Manrope';
        }

        .progress-track {
            width: 100%;
            height: 7px;
            overflow: hidden;
            border-radius: 20px;
            background: #07182D;
        }

        .progress-fill {
            height: 100%;
            border-radius: 20px;
            background: linear-gradient(90deg, #2563EB, #60A5FA);
            transition: width .4s ease;
        }

        .progress-caption {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            color: #829AB8;
            font-size: 7px;
            margin-top: 10px;
        }

        /* QUICK ACCESS */

        .quick-links {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
        }

        .quick-link {
            display: flex;
            align-items: center;
            gap: 8px;
            min-width: 0;
            min-height: 40px;
            padding: 9px;
            border: 1px solid rgba(148,180,220,.12);
            border-radius: 8px;
            background: rgba(7,22,43,.32);
            color: #C9D9EF;
            font-size: 8px;
            font-weight: 700;
            text-decoration: none;
            transition: .2s;
        }

        .quick-link:hover {
            transform: translateY(-2px);
            border-color: rgba(96,165,250,.35);
            background: #1A385D;
            color: white;
        }

        .quick-link > i {
            color: #60A5FA;
            font-size: 11px;
        }

        .quick-link .notification-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 17px;
            height: 17px;
            margin-left: auto;
            padding: 0 4px;
            border-radius: 20px;
            background: #2563EB;
            color: white;
            font-size: 7px;
        }

        /* ACTIVITY HISTORY */

        .activity-list {
            display: flex;
            flex-direction: column;
        }

        .activity-item {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 12px 0;
            border-bottom: 1px solid rgba(148,180,220,.1);
        }

        .activity-item:first-child {
            padding-top: 2px;
        }

        .activity-item:last-child {
            border-bottom: none;
            padding-bottom: 2px;
        }

        .activity-icon {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 31px;
            height: 31px;
            min-width: 31px;
            border-radius: 9px;
            background: rgba(37,99,235,.15);
            color: #93C5FD;
            font-size: 11px;
        }

        .activity-info {
            min-width: 0;
        }

        .activity-info strong {
            display: block;
            color: #F1F6FF;
            font-size: 9px;
            margin-bottom: 5px;
            overflow-wrap: anywhere;
        }

        .activity-info small {
            color: #829AB8;
            font-size: 7px;
            line-height: 1.6;
        }

        /* ANNOUNCEMENTS */

        .announcement {
            padding: 12px 0;
            border-bottom: 1px solid rgba(148,180,220,.1);
        }

        .announcement:first-child {
            padding-top: 2px;
        }

        .announcement:last-child {
            border-bottom: none;
            padding-bottom: 2px;
        }

        .announcement-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 9px;
            margin-bottom: 7px;
        }

        .announcement h4 {
            color: #F1F6FF;
            font-size: 9px;
            font-weight: 800;
            margin: 0;
            overflow-wrap: anywhere;
        }

        .announcement p {
            color: #AFC0D5;
            font-size: 8px;
            line-height: 1.7;
            margin: 0;
            overflow-wrap: anywhere;
        }

        .announcement small {
            display: block;
            color: #829AB8;
            font-size: 7px;
            margin-top: 8px;
        }

        .announcement-tag {
            padding: 4px 7px;
            border-radius: 20px;
            background: rgba(37,99,235,.15);
            color: #93C5FD;
            font-size: 6px;
            font-weight: 800;
            white-space: nowrap;
        }

        .announcement-tag.urgent {
            background: rgba(239,68,68,.13);
            color: #FCA5A5;
        }

        .announcement-tag.important {
            background: rgba(245,158,11,.13);
            color: #FCD34D;
        }

        /* FOOTER */

        .footer-note {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            padding: 19px 2px 0;
            color: #7188A5;
            font-size: 7px;
        }

        /* RESPONSIVE */

        @media(max-width: 1250px) {
            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .content-grid {
                grid-template-columns: 1fr;
            }

            .content-column.right-column {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                align-items: start;
            }

            .content-column.right-column .panel:last-child {
                grid-column: 1 / -1;
            }
        }

        @media(max-width: 900px) {
            .main-content {
                width: calc(100% - 78px);
                margin-left: 78px;
                padding: 28px 22px;
            }
        }

        @media(max-width: 650px) {
            .main-content {
                width: 100%;
                margin-left: 0;
                padding: 23px 15px;
            }

            .page-header {
                align-items: flex-start;
                flex-direction: column;
                gap: 13px;
            }

            .page-heading h1 {
                font-size: 23px;
            }

            .header-date {
                width: 100%;
            }

            .welcome-card {
                min-height: 160px;
                padding: 22px;
            }

            .welcome-text h2 {
                font-size: 21px;
            }

            .welcome-avatar {
                width: 55px;
                height: 55px;
                min-width: 55px;
                border-radius: 15px;
                font-size: 18px;
            }

            .content-column.right-column {
                display: flex;
            }

            .panel {
                padding: 15px;
            }

            .footer-note {
                flex-direction: column;
            }
        }

        @media(max-width: 420px) {
            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 9px;
            }

            .stat-card {
                padding: 13px;
            }

            .stat-number {
                font-size: 23px;
            }

            .stat-label {
                font-size: 7px;
            }

            .quick-links {
                grid-template-columns: 1fr 1fr;
            }

            .welcome-card {
                align-items: flex-start;
            }

            .welcome-avatar {
                width: 45px;
                height: 45px;
                min-width: 45px;
                font-size: 15px;
            }
        }

        @media(max-width: 340px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }

            .quick-links {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<main class="main-content">

    <header class="page-header">
        <div class="page-heading">
            <div class="page-eyebrow">WORKPOINT / EMPLOYEE PORTAL</div>
            <h1>Employee Dashboard</h1>
            <p>Welcome to your personal workspace. Here's your latest work overview.</p>
        </div>

        <div class="header-date">
            <i class="fa-regular fa-calendar"></i>
            <?= date('F d, Y') ?>
        </div>
    </header>

    <section class="welcome-card">
        <div class="welcome-text">
            <div class="welcome-label">
                <span></span>
                EMPLOYEE WORKSPACE
            </div>

            <h2><?= e($greeting) ?>, <?= e($employeeName) ?>!</h2>

            <p>
                Stay organized, track your progress, and keep up with your daily
                responsibilities. Your workspace is ready.
            </p>

            <div class="welcome-date">
                <i class="fa-regular fa-calendar-check"></i>
                <?= date('l, F d, Y') ?>
            </div>
        </div>

        <div class="welcome-avatar">
            <?= e(employeeDashboardInitials($employeeName)) ?>
        </div>
    </section>

    <div class="section-title">
        <h3>Work Overview</h3>
        <span>Your personal work statistics</span>
    </div>

    <section class="stats-grid">

        <article class="stat-card">
            <div class="stat-top">
                <span class="stat-label-top">ASSIGNED WORK</span>
                <div class="stat-icon icon-blue">
                    <i class="fa-solid fa-list-check"></i>
                </div>
            </div>
            <div class="stat-number"><?= number_format($totalTasks) ?></div>
            <div class="stat-label">Total Assigned Tasks</div>
        </article>

        <article class="stat-card">
            <div class="stat-top">
                <span class="stat-label-top">FINISHED WORK</span>
                <div class="stat-icon icon-green">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
            </div>
            <div class="stat-number"><?= number_format($completedTasks) ?></div>
            <div class="stat-label">Completed Tasks</div>
        </article>

        <article class="stat-card">
            <div class="stat-top">
                <span class="stat-label-top">ONGOING WORK</span>
                <div class="stat-icon icon-yellow">
                    <i class="fa-solid fa-clock"></i>
                </div>
            </div>
            <div class="stat-number"><?= number_format($pendingTasks) ?></div>
            <div class="stat-label">Pending / In Progress</div>
        </article>

        <article class="stat-card">
            <div class="stat-top">
                <span class="stat-label-top">MONTHLY RECORD</span>
                <div class="stat-icon icon-purple">
                    <i class="fa-solid fa-calendar-check"></i>
                </div>
            </div>
            <div class="stat-number"><?= number_format($attendanceDays) ?></div>
            <div class="stat-label">Attendance This Month</div>
        </article>

    </section>

    <div class="section-title">
        <h3>My Workspace</h3>
        <span>Manage your daily work and activities</span>
    </div>

    <section class="content-grid">

        <div class="content-column">

            <div class="panel">
                <div class="panel-header">
                    <div class="panel-heading">
                        <i class="fa-solid fa-clipboard-list"></i>
                        <h3>Recent Tasks</h3>
                    </div>

                    <a href="tasks.php">
                        View All <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>

                <?php if (!empty($recentTasks)): ?>
                    <div class="table-wrap">
                        <table class="dashboard-table">
                            <thead>
                                <tr>
                                    <th>Task</th>
                                    <th>Priority</th>
                                    <th>Status</th>
                                    <th>Due Date</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($recentTasks as $task): ?>
                                    <tr>
                                        <td class="task-name">
                                            <?= e($task['title']) ?>
                                        </td>

                                        <td>
                                            <span class="priority <?= e(strtolower($task['priority'])) ?>">
                                                <?= e($task['priority']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="status <?= e(employeeDashboardStatusClass($task['status'])) ?>">
                                                <?= e($task['status']) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?= !empty($task['due_date'])
                                                ? date('M d, Y', strtotime($task['due_date']))
                                                : 'No deadline' ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fa-solid fa-clipboard-check"></i>
                        <p>You don't have any assigned tasks yet.</p>
                    </div>
                <?php endif; ?>
            </div>

            <div class="panel">
                <div class="panel-header">
                    <div class="panel-heading">
                        <i class="fa-solid fa-chart-line"></i>
                        <h3>Recent Work Activities</h3>
                    </div>

                    <a href="work_activities.php">
                        View All <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>

                <?php if (!empty($recentActivities)): ?>
                    <div class="activity-list">
                        <?php foreach ($recentActivities as $activity): ?>
                            <div class="activity-item">
                                <div class="activity-icon">
                                    <i class="fa-solid fa-file-lines"></i>
                                </div>

                                <div class="activity-info">
                                    <strong><?= e($activity['title']) ?></strong>

                                    <small>
                                        <?= !empty($activity['activity_date'])
                                            ? date('M d, Y', strtotime($activity['activity_date']))
                                            : 'No date' ?>
                                        &nbsp;·&nbsp;
                                        <?= number_format((float)$activity['hours_spent'], 1) ?> hours
                                        &nbsp;·&nbsp;
                                        <?= (int)$activity['progress_percentage'] ?>% progress
                                    </small>

                                    <div style="margin-top:7px;">
                                        <span class="status <?= e(employeeDashboardStatusClass($activity['status'])) ?>">
                                            <?= e($activity['status']) ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fa-solid fa-chart-simple"></i>
                        <p>No work activities submitted yet.</p>
                    </div>
                <?php endif; ?>
            </div>

        </div>

        <div class="content-column right-column">

            <div class="attendance-card">
                <div class="attendance-heading">
                    <h3>Today's Attendance</h3>
                    <i class="fa-solid fa-clock"></i>
                </div>

                <div class="attendance-state">Your attendance status today</div>

                <div class="attendance-value">
                    <?= e($attendanceStatus) ?>
                </div>

                <div class="attendance-times">
                    <div class="time-box">
                        <small>TIME IN</small>
                        <strong><?= e($timeIn) ?></strong>
                    </div>

                    <div class="time-box">
                        <small>TIME OUT</small>
                        <strong><?= e($timeOut) ?></strong>
                    </div>
                </div>
            </div>

            <div class="progress-panel">
                <div class="progress-heading">
                    <h3>Task Completion</h3>
                    <strong><?= $taskCompletion ?>%</strong>
                </div>

                <div class="progress-track">
                    <div class="progress-fill" style="width: <?= $taskCompletion ?>%;"></div>
                </div>

                <div class="progress-caption">
                    <span><?= number_format($completedTasks) ?> completed</span>
                    <span><?= number_format($totalTasks) ?> total tasks</span>
                </div>
            </div>

            <div class="panel">
                <div class="panel-header">
                    <div class="panel-heading">
                        <i class="fa-solid fa-bolt"></i>
                        <h3>Quick Access</h3>
                    </div>
                </div>

                <div class="quick-links">
                    <a href="attendance.php" class="quick-link">
                        <i class="fa-solid fa-calendar-check"></i>
                        My Attendance
                    </a>

                    <a href="tasks.php" class="quick-link">
                        <i class="fa-solid fa-list-check"></i>
                        My Tasks
                    </a>

                    <a href="activities.php" class="quick-link">
                        <i class="fa-solid fa-chart-line"></i>
                        Work Activity
                    </a>

                    <a href="leaves.php" class="quick-link">
                        <i class="fa-solid fa-calendar-minus"></i>
                        Leave Request
                    </a>

                    <a href="profile.php" class="quick-link">
                        <i class="fa-solid fa-user"></i>
                        My Profile
                    </a>
                </div>
            </div>

            <div class="panel">
                <div class="panel-header">
                    <div class="panel-heading">
                        <i class="fa-solid fa-bullhorn"></i>
                        <h3>Announcements</h3>
                    </div>
                </div>

                <?php if (!empty($announcements)): ?>
                    <?php foreach ($announcements as $announcement): ?>
                        <?php
                            $announcementPriority = strtolower($announcement['priority']);
                            $announcementText = strip_tags($announcement['content']);
                        ?>

                        <div class="announcement">
                            <div class="announcement-top">
                                <h4><?= e($announcement['title']) ?></h4>

                                <span class="announcement-tag <?= e($announcementPriority) ?>">
                                    <?= e($announcement['priority']) ?>
                                </span>
                            </div>

                            <p><?= e($announcementText) ?></p>

                            <small>
                                <i class="fa-regular fa-calendar"></i>
                                <?= !empty($announcement['publish_date'])
                                    ? date('M d, Y', strtotime($announcement['publish_date']))
                                    : '' ?>
                            </small>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fa-solid fa-bullhorn"></i>
                        <p>No announcements available.</p>
                    </div>
                <?php endif; ?>
            </div>

        </div>

    </section>

    <footer class="footer-note">
        <span>© <?= date('Y') ?> WORKPOINT · WORK-FROM-HOME MONITORING SYSTEM</span>
        <span>EMPLOYEE DASHBOARD</span>
    </footer>

</main>

</body>
</html>
