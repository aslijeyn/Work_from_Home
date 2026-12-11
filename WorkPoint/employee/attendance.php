
<?php
require_once __DIR__ . '/../includes/config.php';

requireEmployee();

$conn = db();
$userId = currentUserId();
$user = currentUser();

date_default_timezone_set('Asia/Manila');

if (empty($_SESSION['employee_attendance_csrf'])) {
    $_SESSION['employee_attendance_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['employee_attendance_csrf'];
$message = '';
$messageType = 'success';

function employeeAttendanceRows($conn, $sql, $types = '', ...$params)
{
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return [];
    }

    if ($types !== '' && !empty($params)) {
        $values = [$types];

        foreach ($params as $key => $value) {
            $values[] = &$params[$key];
        }

        call_user_func_array([$stmt, 'bind_param'], $values);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();

    return $rows;
}

function employeeAttendanceCount($conn, $sql, $types = '', ...$params)
{
    $rows = employeeAttendanceRows($conn, $sql, $types, ...$params);
    return (int)($rows[0]['total'] ?? 0);
}

function employeeAttendanceEscape($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function employeeAttendanceTime($value)
{
    return !empty($value) ? date('h:i A', strtotime($value)) : '—';
}

function employeeAttendanceStatusClass($status)
{
    return strtolower(str_replace(' ', '-', trim((string)$status)));
}

$today = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($csrfToken, $_POST['csrf_token'] ?? '')) {
        $message = 'Session expired. Please refresh and try again.';
        $messageType = 'error';

    } else {

        $action = $_POST['action'] ?? '';

        $existingRows = employeeAttendanceRows(
            $conn,
            "SELECT id, time_in, time_out, status
             FROM attendance
             WHERE user_id = ? AND attendance_date = ?
             LIMIT 1",
            'is',
            $userId,
            $today
        );

        $record = $existingRows[0] ?? null;

        /* =========================================
           TIME IN
        ========================================= */

        if ($action === 'time_in') {

            if ($record && !empty($record['time_in'])) {

                $message = 'You have already recorded your Time In today.';
                $messageType = 'error';

            } elseif ($record) {

                $stmt = $conn->prepare(
                    "UPDATE attendance
                     SET time_in = NOW(), status = 'Present'
                     WHERE id = ? AND user_id = ? AND time_in IS NULL"
                );

                if ($stmt) {

                    $recordId = (int)$record['id'];
                    $stmt->bind_param('ii', $recordId, $userId);

                    if ($stmt->execute() && $stmt->affected_rows > 0) {

                        $message = 'Time In recorded successfully!';

                        if (function_exists('logActivity')) {
                            logActivity(
                                'Recorded Time In',
                                'Attendance',
                                'Employee recorded Time In successfully.'
                            );
                        }

                    } else {

                        $message = 'Unable to record Time In. Please refresh and try again.';
                        $messageType = 'error';
                    }

                    $stmt->close();
                }

            } else {

                $stmt = $conn->prepare(
                    "INSERT INTO attendance
                        (user_id, attendance_date, time_in, status)
                     VALUES (?, ?, NOW(), 'Present')"
                );

                if ($stmt) {

                    $stmt->bind_param('is', $userId, $today);

                    if ($stmt->execute()) {

                        $message = 'Time In recorded successfully!';

                        if (function_exists('logActivity')) {
                            logActivity(
                                'Recorded Time In',
                                'Attendance',
                                'Employee recorded Time In successfully.'
                            );
                        }

                    } else {

                        $message = 'Unable to record Time In. Please try again.';
                        $messageType = 'error';
                    }

                    $stmt->close();
                }
            }

        /* =========================================
           TIME OUT
        ========================================= */

        } elseif ($action === 'time_out') {

            if (!$record || empty($record['time_in'])) {

                $message = 'Please record your Time In first.';
                $messageType = 'error';

            } elseif (!empty($record['time_out'])) {

                $message = 'You have already recorded your Time Out today.';
                $messageType = 'error';

            } else {

                $stmt = $conn->prepare(
                    "UPDATE attendance
                     SET time_out = NOW()
                     WHERE id = ?
                     AND user_id = ?
                     AND attendance_date = ?
                     AND time_out IS NULL"
                );

                if ($stmt) {

                    $recordId = (int)$record['id'];
                    $stmt->bind_param('iis', $recordId, $userId, $today);

                    if ($stmt->execute() && $stmt->affected_rows > 0) {

                        $message = 'Time Out recorded successfully!';

                        if (function_exists('logActivity')) {
                            logActivity(
                                'Recorded Time Out',
                                'Attendance',
                                'Employee recorded Time Out successfully.'
                            );
                        }

                    } else {

                        $message = 'Unable to record Time Out. Please refresh and try again.';
                        $messageType = 'error';
                    }

                    $stmt->close();
                }
            }

        } else {

            $message = 'Invalid attendance action.';
            $messageType = 'error';
        }
    }
}

/* =========================================
   TODAY'S ATTENDANCE
========================================= */

$todayRows = employeeAttendanceRows(
    $conn,
    "SELECT id, attendance_date, time_in, time_out, status
     FROM attendance
     WHERE user_id = ? AND attendance_date = ?
     LIMIT 1",
    'is',
    $userId,
    $today
);

$todayRecord = $todayRows[0] ?? null;

$timeInRecorded = $todayRecord && !empty($todayRecord['time_in']);
$timeOutRecorded = $todayRecord && !empty($todayRecord['time_out']);

$timeIn = employeeAttendanceTime($todayRecord['time_in'] ?? null);
$timeOut = employeeAttendanceTime($todayRecord['time_out'] ?? null);
$todayStatus = $todayRecord['status'] ?? 'Not Recorded';

/* =========================================
   MONTHLY ATTENDANCE STATISTICS
========================================= */

$currentMonth = (int)date('m');
$currentYear = (int)date('Y');

$monthTotal = employeeAttendanceCount(
    $conn,
    "SELECT COUNT(*) AS total
     FROM attendance
     WHERE user_id = ?
     AND MONTH(attendance_date) = ?
     AND YEAR(attendance_date) = ?",
    'iii',
    $userId,
    $currentMonth,
    $currentYear
);

$presentDays = employeeAttendanceCount(
    $conn,
    "SELECT COUNT(*) AS total
     FROM attendance
     WHERE user_id = ?
     AND MONTH(attendance_date) = ?
     AND YEAR(attendance_date) = ?
     AND status = 'Present'",
    'iii',
    $userId,
    $currentMonth,
    $currentYear
);

$lateDays = employeeAttendanceCount(
    $conn,
    "SELECT COUNT(*) AS total
     FROM attendance
     WHERE user_id = ?
     AND MONTH(attendance_date) = ?
     AND YEAR(attendance_date) = ?
     AND status = 'Late'",
    'iii',
    $userId,
    $currentMonth,
    $currentYear
);

/* =========================================
   ATTENDANCE HISTORY
========================================= */

$history = employeeAttendanceRows(
    $conn,
    "SELECT attendance_date, time_in, time_out, status
     FROM attendance
     WHERE user_id = ?
     ORDER BY attendance_date DESC
     LIMIT 30",
    'i',
    $userId
);

$attendanceRate = $monthTotal > 0
    ? round(($presentDays / $monthTotal) * 100)
    : 0;

$employeeName = $user['name'] ?? 'Employee';

require_once __DIR__ . '/../includes/sidebar.php';
?>

<main id="wpEmployeeAttendance">
    <div class="employee-attendance-page">

        <header class="employee-topbar">
            <div>
                <div class="employee-breadcrumb">MY WORKSPACE <span>/</span> ATTENDANCE</div>
                <h1>My Attendance</h1>
                <p>Record your working hours and monitor your attendance history.</p>
            </div>

            <div class="employee-profile">
                <div class="employee-date">
                    <i class="fa-regular fa-calendar"></i>
                    <?= date('F d, Y') ?>
                </div>

                <div class="employee-avatar">
                    <?= employeeAttendanceEscape(strtoupper(substr($employeeName, 0, 1))) ?>
                </div>

                <div>
                    <strong><?= employeeAttendanceEscape($employeeName) ?></strong>
                    <small>Employee</small>
                </div>
            </div>
        </header>

        <?php if ($message !== ''): ?>
            <div class="employee-alert <?= $messageType === 'error' ? 'error' : 'success' ?>">
                <i class="fa-solid <?= $messageType === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check' ?>"></i>
                <?= employeeAttendanceEscape($message) ?>
            </div>
        <?php endif; ?>

        <section class="employee-hero">
            <div class="employee-hero-copy">
                <div class="employee-eyebrow">
                    <span></span> PERSONAL ATTENDANCE TRACKER
                </div>

                <h2>Make every<br>workday count.</h2>

                <p>
                    Keep your working hours organized. Record your arrival
                    and departure and stay updated with your attendance.
                </p>

                <div class="employee-hero-date">
                    <?= date('l, F d, Y') ?>
                </div>
            </div>

            <div class="employee-hero-visual">
                <div class="employee-orbit orbit-one"></div>
                <div class="employee-orbit orbit-two"></div>
                <div class="employee-orbit orbit-three"></div>

                <div class="employee-orbit-center">
                    <i class="fa-solid fa-clock"></i>
                    <strong><?= $timeInRecorded ? 'ACTIVE' : 'READY' ?></strong>
                    <span>TODAY'S STATUS</span>
                </div>

                <div class="employee-orbit-dot"></div>
            </div>
        </section>

        <section class="employee-today-panel">
            <div class="today-panel-heading">
                <div>
                    <div class="employee-section-kicker">DAILY TIME RECORD</div>
                    <h3>Today's working hours</h3>
                    <p>Use the buttons below to record your attendance.</p>
                </div>

                <span class="today-status-badge <?= employeeAttendanceEscape(employeeAttendanceStatusClass($todayStatus)) ?>">
                    <?= employeeAttendanceEscape($todayStatus) ?>
                </span>
            </div>

            <div class="employee-time-grid">
                <div class="employee-time-box">
                    <div class="employee-time-label">
                        <i class="fa-solid fa-arrow-right-to-bracket"></i>
                        TIME IN
                    </div>
                    <strong><?= employeeAttendanceEscape($timeIn) ?></strong>
                    <small><?= $timeInRecorded ? 'Arrival recorded' : 'Not yet recorded' ?></small>
                </div>

                <div class="employee-time-box">
                    <div class="employee-time-label">
                        <i class="fa-solid fa-arrow-right-from-bracket"></i>
                        TIME OUT
                    </div>
                    <strong><?= employeeAttendanceEscape($timeOut) ?></strong>
                    <small><?= $timeOutRecorded ? 'Departure recorded' : 'Not yet recorded' ?></small>
                </div>
            </div>

            <div class="employee-attendance-actions">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= employeeAttendanceEscape($csrfToken) ?>">
                    <input type="hidden" name="action" value="time_in">

                    <button type="submit" class="employee-timein-btn" <?= $timeInRecorded ? 'disabled' : '' ?>>
                        <i class="fa-solid fa-play"></i>
                        <?= $timeInRecorded ? 'Time In Recorded' : 'Record Time In' ?>
                    </button>
                </form>

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= employeeAttendanceEscape($csrfToken) ?>">
                    <input type="hidden" name="action" value="time_out">

                    <button type="submit" class="employee-timeout-btn" <?= (!$timeInRecorded || $timeOutRecorded) ? 'disabled' : '' ?>>
                        <i class="fa-solid fa-stop"></i>
                        <?= $timeOutRecorded ? 'Time Out Recorded' : 'Record Time Out' ?>
                    </button>
                </form>
            </div>
        </section>

        <section class="employee-stats">
            <article class="employee-stat-card">
                <div class="employee-stat-heading">
                    <span>MONTHLY RECORDS</span>
                    <div class="employee-stat-icon blue">
                        <i class="fa-solid fa-calendar-days"></i>
                    </div>
                </div>
                <strong><?= number_format($monthTotal) ?></strong>
                <small>Recorded attendance this month</small>
            </article>

            <article class="employee-stat-card">
                <div class="employee-stat-heading">
                    <span>PRESENT DAYS</span>
                    <div class="employee-stat-icon green">
                        <i class="fa-solid fa-circle-check"></i>
                    </div>
                </div>
                <strong><?= number_format($presentDays) ?></strong>
                <small>Days marked present this month</small>
            </article>

            <article class="employee-stat-card">
                <div class="employee-stat-heading">
                    <span>LATE DAYS</span>
                    <div class="employee-stat-icon orange">
                        <i class="fa-solid fa-clock"></i>
                    </div>
                </div>
                <strong><?= number_format($lateDays) ?></strong>
                <small>Days marked late this month</small>
            </article>

            <article class="employee-stat-card">
                <div class="employee-stat-heading">
                    <span>ATTENDANCE RATE</span>
                    <div class="employee-stat-icon purple">
                        <i class="fa-solid fa-chart-pie"></i>
                    </div>
                </div>
                <strong><?= $attendanceRate ?>%</strong>
                <small>Present rate of recorded attendance</small>
            </article>
        </section>

        <section class="employee-history-panel">
            <div class="employee-history-heading">
                <div>
                    <div class="employee-section-kicker">PERSONAL RECORDS</div>
                    <h3>Attendance history</h3>
                    <p>Review your latest attendance records.</p>
                </div>

                <div class="employee-record-count">
                    <?= count($history) ?> RECORDS
                </div>
            </div>

            <div class="employee-table-wrap">
                <table class="employee-attendance-table">
                    <thead>
                        <tr>
                            <th>DATE</th>
                            <th>TIME IN</th>
                            <th>TIME OUT</th>
                            <th>WORK STATUS</th>
                            <th>ATTENDANCE</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php foreach ($history as $row): ?>
                        <?php
                            $statusClass = employeeAttendanceStatusClass($row['status']);
                            $hasTimeIn = !empty($row['time_in']);
                            $hasTimeOut = !empty($row['time_out']);
                        ?>
                        <tr>
                            <td>
                                <strong class="employee-history-date">
                                    <?= date('M d, Y', strtotime($row['attendance_date'])) ?>
                                </strong>
                                <small class="employee-history-day">
                                    <?= date('l', strtotime($row['attendance_date'])) ?>
                                </small>
                            </td>

                            <td><?= employeeAttendanceEscape(employeeAttendanceTime($row['time_in'])) ?></td>
                            <td><?= employeeAttendanceEscape(employeeAttendanceTime($row['time_out'])) ?></td>

                            <td>
                                <?php if ($hasTimeIn && !$hasTimeOut): ?>
                                    <span class="employee-working"><i></i> In progress</span>
                                <?php elseif ($hasTimeOut): ?>
                                    <span class="employee-completed">Completed</span>
                                <?php else: ?>
                                    <span class="employee-no-record">No time record</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <span class="employee-status <?= employeeAttendanceEscape($statusClass) ?>">
                                    <?= employeeAttendanceEscape($row['status']) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (empty($history)): ?>
                        <tr>
                            <td colspan="5" class="employee-empty-row">
                                <i class="fa-regular fa-calendar-xmark"></i>
                                <strong>No attendance records yet</strong>
                                <span>Your attendance records will appear here.</span>
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="employee-table-footer">
                <span>Showing <strong><?= count($history) ?></strong> attendance record(s)</span>
                <span>WORKPOINT · MY ATTENDANCE</span>
            </div>
        </section>

        <footer class="employee-attendance-footer">
            <span>© <?= date('Y') ?> WORKPOINT · WORK-FROM-HOME MONITORING SYSTEM</span>
            <span>My Attendance</span>
        </footer>

    </div>
</main>

<style>
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap');

/* GLOBAL BACKGROUND AND SIDEBAR ALIGNMENT */
html,
body {
    margin: 0 !important;
    padding: 0 !important;
    min-height: 100%;
    background: #101E33 !important;
}

body {
    overflow-x: hidden;
}

#wpEmployeeAttendance {
    display: block;
    position: relative;
    width: calc(100% - 270px);
    margin: 0 0 0 270px;
    padding: 0;
    min-height: 100vh;
    overflow-x: hidden;
    color: #EAF2FF;
    background: #101E33;
    font-family: 'DM Sans', sans-serif;
    box-sizing: border-box;
}

#wpEmployeeAttendance *,
#wpEmployeeAttendance *::before,
#wpEmployeeAttendance *::after {
    box-sizing: border-box;
}

#wpEmployeeAttendance .employee-attendance-page {
    width: 100%;
    max-width: none;
    margin: 0;
    padding: 34px 38px 22px;
}

/* TOPBAR */
#wpEmployeeAttendance .employee-topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 18px;
    margin-bottom: 23px;
}

#wpEmployeeAttendance .employee-breadcrumb,
#wpEmployeeAttendance .employee-section-kicker {
    color: #8EACD1;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.5px;
}

#wpEmployeeAttendance .employee-breadcrumb span {
    color: #60A5FA;
    margin: 0 6px;
}

#wpEmployeeAttendance .employee-topbar h1 {
    margin: 7px 0 4px;
    color: #F4F8FF;
    font: 800 25px 'Manrope';
    letter-spacing: -.7px;
}

#wpEmployeeAttendance .employee-topbar p {
    margin: 0;
    color: #91A4BE;
    font-size: 11px;
}

#wpEmployeeAttendance .employee-profile {
    display: flex;
    align-items: center;
    gap: 10px;
}

#wpEmployeeAttendance .employee-date {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px 12px;
    border: 1px solid rgba(148,180,220,.18);
    border-radius: 8px;
    background: #142944;
    color: #C9D9EF;
    font-size: 9px;
    white-space: nowrap;
}

#wpEmployeeAttendance .employee-date i {
    color: #60A5FA;
}

#wpEmployeeAttendance .employee-avatar {
    width: 36px;
    height: 36px;
    display: grid;
    place-items: center;
    border-radius: 10px;
    background: linear-gradient(145deg,#2563EB,#60A5FA);
    color: white;
    font-weight: 800;
}

#wpEmployeeAttendance .employee-profile strong,
#wpEmployeeAttendance .employee-profile small {
    display: block;
}

#wpEmployeeAttendance .employee-profile strong {
    color: #F1F6FF;
    font-size: 10px;
}

#wpEmployeeAttendance .employee-profile small {
    color: #8DA4C1;
    font-size: 8px;
    margin-top: 4px;
}

/* ALERT */
#wpEmployeeAttendance .employee-alert {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 12px 15px;
    border-radius: 8px;
    margin-bottom: 16px;
    font-size: 10px;
    font-weight: 700;
}

#wpEmployeeAttendance .employee-alert.success {
    color: #86EFAC;
    background: rgba(34,197,94,.1);
    border: 1px solid rgba(34,197,94,.2);
}

#wpEmployeeAttendance .employee-alert.error {
    color: #FCA5A5;
    background: rgba(239,68,68,.1);
    border: 1px solid rgba(239,68,68,.2);
}

/* HERO */
#wpEmployeeAttendance .employee-hero {
    position: relative;
    min-height: 218px;
    overflow: hidden;
    display: flex;
    align-items: center;
    padding: 27px 34px;
    border: 1px solid rgba(130,180,240,.18);
    border-radius: 15px;
    background: linear-gradient(110deg,#09172B,#102C52 57%,#174A94);
}

#wpEmployeeAttendance .employee-hero-copy {
    position: relative;
    z-index: 2;
    max-width: 490px;
}

#wpEmployeeAttendance .employee-eyebrow {
    color: #A9CCF6;
    font-size: 8px;
    font-weight: 800;
    letter-spacing: 1.5px;
}

#wpEmployeeAttendance .employee-eyebrow span {
    display: inline-block;
    width: 7px;
    height: 7px;
    margin-right: 8px;
    border-radius: 50%;
    background: #60A5FA;
    box-shadow: 0 0 0 5px rgba(96,165,250,.13);
}

#wpEmployeeAttendance .employee-hero h2 {
    margin: 14px 0 8px;
    color: #fff;
    font: 800 28px/1.16 'Manrope';
    letter-spacing: -.8px;
}

#wpEmployeeAttendance .employee-hero p {
    max-width: 420px;
    color: #BDD0E8;
    font-size: 10px;
    line-height: 1.8;
}

#wpEmployeeAttendance .employee-hero-date {
    margin-top: 13px;
    color: #8FC2FF;
    font-size: 9px;
    font-weight: 700;
}

#wpEmployeeAttendance .employee-hero-visual {
    position: absolute;
    right: 9%;
    top: 50%;
    width: 230px;
    height: 190px;
    transform: translateY(-50%);
}

#wpEmployeeAttendance .employee-orbit {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%,-50%);
    border: 1px solid rgba(191,219,254,.2);
    border-radius: 50%;
}

#wpEmployeeAttendance .orbit-one {
    width: 90px;
    height: 90px;
}

#wpEmployeeAttendance .orbit-two {
    width: 145px;
    height: 145px;
}

#wpEmployeeAttendance .orbit-three {
    width: 195px;
    height: 195px;
}

#wpEmployeeAttendance .employee-orbit-center {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%,-50%);
    width: 100px;
    height: 100px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    border: 1px solid rgba(255,255,255,.24);
    border-radius: 24px;
    background: rgba(255,255,255,.12);
}

#wpEmployeeAttendance .employee-orbit-center i {
    color: #93C5FD;
    font-size: 19px;
    margin-bottom: 5px;
}

#wpEmployeeAttendance .employee-orbit-center strong {
    color: white;
    font: 800 16px 'Manrope';
}

#wpEmployeeAttendance .employee-orbit-center span {
    color: #C4DAF5;
    font-size: 6px;
    letter-spacing: 1px;
    margin-top: 3px;
}

#wpEmployeeAttendance .employee-orbit-dot {
    position: absolute;
    right: 23px;
    top: 25px;
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: #60A5FA;
    box-shadow: 0 0 0 6px rgba(96,165,250,.15);
}

/* TODAY PANEL */
#wpEmployeeAttendance .employee-today-panel {
    margin-top: 17px;
    padding: 19px;
    border: 1px solid rgba(148,180,220,.13);
    border-radius: 12px;
    background: linear-gradient(145deg,#172F4D,#12243B);
}

#wpEmployeeAttendance .today-panel-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
}

#wpEmployeeAttendance .today-panel-heading h3 {
    margin: 5px 0;
    color: #F0F5FF;
    font: 800 15px 'Manrope';
}

#wpEmployeeAttendance .today-panel-heading p {
    margin: 4px 0 0;
    color: #8FA4BF;
    font-size: 8px;
}

#wpEmployeeAttendance .today-status-badge {
    display: inline-flex;
    padding: 7px 11px;
    border-radius: 20px;
    font-size: 8px;
    font-weight: 800;
    color: #A7B5C8;
    background: rgba(148,163,184,.12);
}

#wpEmployeeAttendance .today-status-badge.present {
    color: #6EE7B7;
    background: rgba(52,211,153,.12);
}

#wpEmployeeAttendance .today-status-badge.late {
    color: #FCD34D;
    background: rgba(251,191,36,.12);
}

#wpEmployeeAttendance .today-status-badge.absent {
    color: #FCA5A5;
    background: rgba(248,113,113,.12);
}

#wpEmployeeAttendance .today-status-badge.on-leave {
    color: #C4B5FD;
    background: rgba(167,139,250,.12);
}

/* TIME RECORD */
#wpEmployeeAttendance .employee-time-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    margin-top: 17px;
}

#wpEmployeeAttendance .employee-time-box {
    padding: 17px;
    border: 1px solid rgba(148,180,220,.13);
    border-radius: 9px;
    background: rgba(7,22,43,.4);
}

#wpEmployeeAttendance .employee-time-label {
    color: #8FAACB;
    font-size: 8px;
    font-weight: 800;
    letter-spacing: 1px;
}

#wpEmployeeAttendance .employee-time-label i {
    color: #60A5FA;
    margin-right: 7px;
}

#wpEmployeeAttendance .employee-time-box > strong {
    display: block;
    margin-top: 10px;
    color: #F4F8FF;
    font: 800 27px 'Manrope';
}

#wpEmployeeAttendance .employee-time-box > small {
    display: block;
    margin-top: 4px;
    color: #829AB8;
    font-size: 8px;
}

/* ACTION BUTTONS */
#wpEmployeeAttendance .employee-attendance-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
    margin-top: 14px;
}

#wpEmployeeAttendance .employee-attendance-actions form {
    margin: 0;
}

#wpEmployeeAttendance .employee-attendance-actions button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 37px;
    padding: 0 16px;
    border-radius: 7px;
    font: 800 9px 'DM Sans';
    cursor: pointer;
    transition: .2s;
}

#wpEmployeeAttendance .employee-timein-btn {
    border: 1px solid #16A34A;
    background: #16A34A;
    color: white;
}

#wpEmployeeAttendance .employee-timeout-btn {
    border: 1px solid #2563EB;
    background: #2563EB;
    color: white;
}

#wpEmployeeAttendance .employee-attendance-actions button:hover:not(:disabled) {
    transform: translateY(-2px);
    filter: brightness(1.12);
}

#wpEmployeeAttendance .employee-attendance-actions button:disabled {
    opacity: .4;
    cursor: not-allowed;
}

/* STATISTICS */
#wpEmployeeAttendance .employee-stats {
    display: grid;
    grid-template-columns: repeat(4,minmax(0,1fr));
    gap: 11px;
    margin-top: 17px;
}

#wpEmployeeAttendance .employee-stat-card {
    min-width: 0;
    padding: 15px;
    border: 1px solid rgba(148,180,220,.13);
    border-radius: 11px;
    background: linear-gradient(145deg,#172D49,#12243B);
}

#wpEmployeeAttendance .employee-stat-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 5px;
    color: #819AB8;
    font-size: 7px;
    font-weight: 800;
    letter-spacing: .8px;
}

#wpEmployeeAttendance .employee-stat-icon {
    width: 29px;
    height: 29px;
    display: grid;
    place-items: center;
    border-radius: 8px;
    font-size: 12px;
}

#wpEmployeeAttendance .employee-stat-icon.blue {
    color: #93C5FD;
    background: rgba(59,130,246,.17);
}

#wpEmployeeAttendance .employee-stat-icon.green {
    color: #6EE7B7;
    background: rgba(52,211,153,.13);
}

#wpEmployeeAttendance .employee-stat-icon.orange {
    color: #FCD34D;
    background: rgba(251,191,36,.13);
}

#wpEmployeeAttendance .employee-stat-icon.purple {
    color: #C4B5FD;
    background: rgba(167,139,250,.13);
}

#wpEmployeeAttendance .employee-stat-card > strong {
    display: block;
    margin-top: 10px;
    color: #F4F8FF;
    font: 800 25px 'Manrope';
}

#wpEmployeeAttendance .employee-stat-card > small {
    display: block;
    margin-top: 4px;
    color: #829AB8;
    font-size: 8px;
}

/* ATTENDANCE HISTORY */
#wpEmployeeAttendance .employee-history-panel {
    min-width: 0;
    margin-top: 17px;
    padding: 19px;
    border: 1px solid rgba(148,180,220,.13);
    border-radius: 12px;
    background: linear-gradient(145deg,#152B46,#11243B);
}

#wpEmployeeAttendance .employee-history-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
}

#wpEmployeeAttendance .employee-history-heading h3 {
    margin: 5px 0;
    color: #F0F5FF;
    font: 800 15px 'Manrope';
}

#wpEmployeeAttendance .employee-history-heading p {
    margin: 4px 0 0;
    color: #8FA4BF;
    font-size: 8px;
}

#wpEmployeeAttendance .employee-record-count {
    padding: 7px 9px;
    border: 1px solid rgba(96,165,250,.2);
    border-radius: 7px;
    background: rgba(59,130,246,.1);
    color: #A9CCF6;
    font-size: 7px;
    font-weight: 800;
    white-space: nowrap;
}

#wpEmployeeAttendance .employee-table-wrap {
    width: 100%;
    overflow-x: auto;
    margin-top: 15px;
}

#wpEmployeeAttendance .employee-attendance-table {
    width: 100%;
    min-width: 600px;
    border-collapse: collapse;
}

#wpEmployeeAttendance .employee-attendance-table th {
    padding: 12px 10px;
    background: rgba(7,22,43,.38);
    color: #819AB8;
    font-size: 7px;
    letter-spacing: .8px;
    text-align: left;
    white-space: nowrap;
}

#wpEmployeeAttendance .employee-attendance-table td {
    padding: 13px 10px;
    border-bottom: 1px solid rgba(148,180,220,.1);
    color: #A8BBD3;
    font-size: 9px;
    white-space: nowrap;
}

#wpEmployeeAttendance .employee-history-date,
#wpEmployeeAttendance .employee-history-day {
    display: block;
}

#wpEmployeeAttendance .employee-history-date {
    color: #E7F0FC;
    font-size: 9px;
}

#wpEmployeeAttendance .employee-history-day {
    color: #829AB8;
    font-size: 7px;
    margin-top: 4px;
}

#wpEmployeeAttendance .employee-status {
    display: inline-flex;
    padding: 6px 9px;
    border-radius: 20px;
    font-size: 7px;
    font-weight: 800;
}

#wpEmployeeAttendance .employee-status.present {
    color: #6EE7B7;
    background: rgba(52,211,153,.12);
}

#wpEmployeeAttendance .employee-status.late {
    color: #FCD34D;
    background: rgba(251,191,36,.12);
}

#wpEmployeeAttendance .employee-status.absent {
    color: #FCA5A5;
    background: rgba(248,113,113,.12);
}

#wpEmployeeAttendance .employee-status.on-leave {
    color: #C4B5FD;
    background: rgba(167,139,250,.12);
}

#wpEmployeeAttendance .employee-status.unrecorded {
    color: #A7B5C8;
    background: rgba(148,163,184,.12);
}

#wpEmployeeAttendance .employee-working {
    color: #6EE7B7;
    font-size: 8px;
}

#wpEmployeeAttendance .employee-working i {
    display: inline-block;
    width: 6px;
    height: 6px;
    margin-right: 5px;
    border-radius: 50%;
    background: #34D399;
}

#wpEmployeeAttendance .employee-completed {
    color: #93C5FD;
    font-size: 8px;
}

#wpEmployeeAttendance .employee-no-record {
    color: #829AB8;
    font-size: 8px;
}

#wpEmployeeAttendance .employee-empty-row {
    padding: 40px !important;
    text-align: center;
}

#wpEmployeeAttendance .employee-empty-row i,
#wpEmployeeAttendance .employee-empty-row strong,
#wpEmployeeAttendance .employee-empty-row span {
    display: block;
}

#wpEmployeeAttendance .employee-empty-row i {
    color: #54749A;
    font-size: 25px;
    margin-bottom: 10px;
}

#wpEmployeeAttendance .employee-empty-row strong {
    color: #C9D9EF;
    font-size: 10px;
}

#wpEmployeeAttendance .employee-empty-row span {
    color: #829AB8;
    font-size: 8px;
    margin-top: 5px;
}

/* FOOTER */
#wpEmployeeAttendance .employee-table-footer {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    padding-top: 12px;
    margin-top: 8px;
    border-top: 1px solid rgba(148,180,220,.1);
    color: #8198B5;
    font-size: 7px;
}

#wpEmployeeAttendance .employee-table-footer strong {
    color: #C7D9EF;
}

#wpEmployeeAttendance .employee-attendance-footer {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    padding: 18px 2px 0;
    color: #7188A5;
    font-size: 7px;
}

/* TABLET */
@media(max-width:1250px) {
    #wpEmployeeAttendance .employee-stats {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }
}

@media(max-width:900px) {
    #wpEmployeeAttendance {
        width: calc(100% - 78px);
        margin-left: 78px;
    }

    #wpEmployeeAttendance .employee-attendance-page {
        padding: 28px 22px;
    }
}

/* MOBILE */
@media(max-width:650px) {
    #wpEmployeeAttendance {
        width: 100%;
        margin-left: 0;
    }

    #wpEmployeeAttendance .employee-attendance-page {
        padding: 23px 15px;
    }

    #wpEmployeeAttendance .employee-topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    #wpEmployeeAttendance .employee-profile {
        flex-wrap: wrap;
    }

    #wpEmployeeAttendance .employee-hero {
        padding: 22px;
    }

    #wpEmployeeAttendance .employee-hero-visual {
        display: none;
    }

    #wpEmployeeAttendance .employee-time-grid {
        grid-template-columns: 1fr;
    }

    #wpEmployeeAttendance .employee-attendance-actions {
        flex-direction: column;
    }

    #wpEmployeeAttendance .employee-attendance-actions form,
    #wpEmployeeAttendance .employee-attendance-actions button {
        width: 100%;
    }

    #wpEmployeeAttendance .employee-stats {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }

    #wpEmployeeAttendance .employee-table-footer,
    #wpEmployeeAttendance .employee-attendance-footer {
        flex-direction: column;
    }
}

@media(max-width:360px) {
    #wpEmployeeAttendance .employee-stats {
        grid-template-columns: 1fr;
    }
}
</style>
