
<?php
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

$conn = db();

$admin = currentUser();
$adminName = $admin['name'] ?? 'Administrator';

function attendanceEscape($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['attendance_csrf'])) {
    $_SESSION['attendance_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['attendance_csrf'];

$message = '';
$messageType = 'success';

if (isset($_SESSION['attendance_message'])) {
    $message = $_SESSION['attendance_message'];
    $messageType = $_SESSION['attendance_message_type'] ?? 'success';
    unset($_SESSION['attendance_message'], $_SESSION['attendance_message_type']);
}

$selectedDate = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = date('Y-m-d');
}

$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? 'all';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, $_POST['csrf_token'] ?? '')) {
        $message = 'Session expired. Please refresh and try again.';
        $messageType = 'error';
    } else {
        $action = $_POST['action'] ?? '';
        $attendanceId = (int)($_POST['attendance_id'] ?? 0);

        if ($action === 'update_status' && $attendanceId > 0) {
            $newStatus = $_POST['new_status'] ?? '';

            if (in_array($newStatus, ['Present', 'Late', 'Absent', 'On Leave'], true)) {
                $stmt = $conn->prepare(
                    "UPDATE attendance SET status = ? WHERE id = ?"
                );
                $stmt->bind_param('si', $newStatus, $attendanceId);
                $stmt->execute();
                $stmt->close();

                $_SESSION['attendance_message'] = 'Attendance status updated successfully.';
                $_SESSION['attendance_message_type'] = 'success';
                header('Location: attendance.php?date=' . urlencode($selectedDate));
                exit;
            }
        }

        if ($action === 'record_time_in') {
            $employeeId = (int)($_POST['employee_id'] ?? 0);

            if ($employeeId > 0) {
                $check = $conn->prepare(
                    "SELECT id FROM attendance WHERE user_id = ? AND attendance_date = ? LIMIT 1"
                );
                $check->bind_param('is', $employeeId, $selectedDate);
                $check->execute();
                $exists = $check->get_result()->fetch_assoc();
                $check->close();

                if (!$exists) {
                    $status = 'Present';
                    $stmt = $conn->prepare(
                        "INSERT INTO attendance (user_id, attendance_date, time_in, status)
                         VALUES (?, ?, NOW(), ?)"
                    );
                    $stmt->bind_param('iss', $employeeId, $selectedDate, $status);
                    $stmt->execute();
                    $stmt->close();

                    $_SESSION['attendance_message'] = 'Time in recorded successfully.';
                } else {
                    $_SESSION['attendance_message'] = 'An attendance record already exists for this employee.';
                    $_SESSION['attendance_message_type'] = 'error';
                }

                header('Location: attendance.php?date=' . urlencode($selectedDate));
                exit;
            }
        }

        if ($action === 'record_time_out' && $attendanceId > 0) {
            $stmt = $conn->prepare(
                "UPDATE attendance
                 SET time_out = NOW()
                 WHERE id = ? AND time_out IS NULL"
            );
            $stmt->bind_param('i', $attendanceId);
            $stmt->execute();
            $stmt->close();

            $_SESSION['attendance_message'] = 'Time out recorded successfully.';
            header('Location: attendance.php?date=' . urlencode($selectedDate));
            exit;
        }
    }
}

$conditions = ["u.role = 'employee'", "a.attendance_date = ?"];
$params = [$selectedDate];
$types = 's';

if ($search !== '') {
    $conditions[] = '(u.name LIKE ? OR u.email LIKE ?)';
    $term = "%$search%";
    $params[] = $term;
    $params[] = $term;
    $types .= 'ss';
}

if (in_array($statusFilter, ['Present', 'Late', 'Absent', 'On Leave'], true)) {
    $conditions[] = 'a.status = ?';
    $params[] = $statusFilter;
    $types .= 's';
}

$where = implode(' AND ', $conditions);

$sql = "
    SELECT
        a.id AS attendance_id,
        a.user_id,
        a.attendance_date,
        a.time_in,
        a.time_out,
        a.status,
        u.name,
        u.email
    FROM users u
    LEFT JOIN attendance a
        ON a.user_id = u.id AND a.attendance_date = ?
    WHERE u.role = 'employee'
";

$listParams = [$selectedDate];
$listTypes = 's';

if ($search !== '') {
    $sql .= ' AND (u.name LIKE ? OR u.email LIKE ?)';
    $term = "%$search%";
    $listParams[] = $term;
    $listParams[] = $term;
    $listTypes .= 'ss';
}

if (in_array($statusFilter, ['Present', 'Late', 'Absent', 'On Leave'], true)) {
    $sql .= ' AND a.status = ?';
    $listParams[] = $statusFilter;
    $listTypes .= 's';
}

$sql .= ' ORDER BY u.name ASC';

$stmt = $conn->prepare($sql);
$stmt->bind_param($listTypes, ...$listParams);
$stmt->execute();
$records = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$summarySql = "
    SELECT
        COUNT(*) AS total,
        SUM(a.status = 'Present') AS present_count,
        SUM(a.status = 'Late') AS late_count,
        SUM(a.status = 'Absent') AS absent_count,
        SUM(a.status = 'On Leave') AS leave_count,
        SUM(a.id IS NULL) AS unrecorded_count
    FROM users u
    LEFT JOIN attendance a
        ON a.user_id = u.id AND a.attendance_date = ?
    WHERE u.role = 'employee'
";

$stmt = $conn->prepare($summarySql);
$stmt->bind_param('s', $selectedDate);
$stmt->execute();
$summary = $stmt->get_result()->fetch_assoc();
$stmt->close();

$total = (int)($summary['total'] ?? 0);
$present = (int)($summary['present_count'] ?? 0);
$late = (int)($summary['late_count'] ?? 0);
$absent = (int)($summary['absent_count'] ?? 0);
$leave = (int)($summary['leave_count'] ?? 0);
$unrecorded = (int)($summary['unrecorded_count'] ?? 0);

require_once __DIR__ . '/../includes/sidebar.php';
?>

<main id="wpAttendancePage">
    <div class="attendance-page">

        <header class="attendance-topbar">
            <div>
                <div class="attendance-breadcrumb">WORKFORCE <span>/</span> ATTENDANCE</div>
                <h1>Attendance Monitoring</h1>
                <p>Monitor daily attendance, working hours, and employee availability.</p>
            </div>

            <div class="attendance-admin">
                <div class="attendance-date-label">
                    <span>▦</span><?= date('F d, Y') ?>
                </div>
                <div class="attendance-avatar">
                    <?= attendanceEscape(strtoupper(substr($adminName, 0, 1))) ?>
                </div>
                <div>
                    <strong><?= attendanceEscape($adminName) ?></strong>
                    <small>Administrator</small>
                </div>
            </div>
        </header>

        <?php if ($message): ?>
            <div class="attendance-alert <?= $messageType === 'error' ? 'error' : 'success' ?>">
                <?= attendanceEscape($message) ?>
            </div>
        <?php endif; ?>

        <section class="attendance-hero">
            <div class="attendance-hero-copy">
                <div class="attendance-eyebrow"><span></span> DAILY WORKFORCE STATUS</div>
                <h2>Every hour.<br>Every contribution.</h2>
                <p>Track your team's attendance and keep daily operations organized with a clear view of employee activity.</p>
                <div class="hero-date"><?= date('l, F d, Y', strtotime($selectedDate)) ?></div>
            </div>

            <div class="attendance-hero-visual">
                <div class="orbit orbit-a"></div>
                <div class="orbit orbit-b"></div>
                <div class="orbit orbit-c"></div>
                <div class="orbit-center">
                    <strong><?= $total > 0 ? round(($present + $late) / $total * 100) : 0 ?>%</strong>
                    <span>ATTENDANCE RATE</span>
                </div>
                <div class="orbit-dot"></div>
            </div>
        </section>

        <section class="attendance-stats">
            <article class="attendance-stat">
                <div class="stat-heading"><span class="stat-symbol blue">♙</span><span>TOTAL EMPLOYEES</span></div>
                <strong><?= number_format($total) ?></strong>
                <small>Registered employee accounts</small>
            </article>

            <article class="attendance-stat">
                <div class="stat-heading"><span class="stat-symbol green">✓</span><span>PRESENT</span></div>
                <strong><?= number_format($present) ?></strong>
                <small>Employees marked present</small>
            </article>

            <article class="attendance-stat">
                <div class="stat-heading"><span class="stat-symbol orange">◷</span><span>LATE</span></div>
                <strong><?= number_format($late) ?></strong>
                <small>Employees marked late</small>
            </article>

            <article class="attendance-stat">
                <div class="stat-heading"><span class="stat-symbol red">!</span><span>ABSENT</span></div>
                <strong><?= number_format($absent) ?></strong>
                <small>Employees marked absent</small>
            </article>

            <article class="attendance-stat">
                <div class="stat-heading"><span class="stat-symbol purple">▣</span><span>ON LEAVE</span></div>
                <strong><?= number_format($leave) ?></strong>
                <small>Employees on approved leave</small>
            </article>
        </section>

        <section class="attendance-overview">
            <div class="overview-main">
                <div class="section-heading">
                    <div>
                        <div class="section-kicker">ATTENDANCE RECORDS</div>
                        <h3>Daily attendance log</h3>
                        <p>Employee attendance records for the selected date.</p>
                    </div>
                    <div class="record-count"><?= count($records) ?> RECORDS</div>
                </div>

                <form method="GET" class="attendance-filters">
                    <div class="attendance-search">
                        <span>⌕</span>
                        <input type="search" name="search" value="<?= attendanceEscape($search) ?>" placeholder="Search employee...">
                    </div>
                    <input type="date" name="date" value="<?= attendanceEscape($selectedDate) ?>">
                    <select name="status">
                        <option value="all">All statuses</option>
                        <?php foreach (['Present','Late','Absent','On Leave'] as $status): ?>
                            <option value="<?= $status ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= $status ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit">Apply</button>
                    <a href="attendance.php">Reset</a>
                </form>

                <div class="attendance-table-wrap">
                    <table class="attendance-table">
                        <thead>
                            <tr>
                                <th>EMPLOYEE</th>
                                <th>TIME IN</th>
                                <th>TIME OUT</th>
                                <th>WORK STATUS</th>
                                <th>ATTENDANCE</th>
                                <th>ACTION</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($records as $record): ?>
                            <?php
                                $status = $record['status'] ?? '';
                                $statusClass = strtolower(str_replace(' ', '-', $status ?: 'unrecorded'));
                            ?>
                            <tr>
                                <td>
                                    <div class="attendance-person">
                                        <div class="person-initial"><?= attendanceEscape(strtoupper(substr($record['name'], 0, 1))) ?></div>
                                        <div>
                                            <strong><?= attendanceEscape($record['name']) ?></strong>
                                            <small><?= attendanceEscape($record['email']) ?></small>
                                        </div>
                                    </div>
                                </td>
                                <td><?= !empty($record['time_in']) ? date('h:i A', strtotime($record['time_in'])) : '—' ?></td>
                                <td><?= !empty($record['time_out']) ? date('h:i A', strtotime($record['time_out'])) : '—' ?></td>
                                <td>
                                    <?php if (!empty($record['time_in']) && empty($record['time_out'])): ?>
                                        <span class="working-label"><i></i>In progress</span>
                                    <?php elseif (!empty($record['time_out'])): ?>
                                        <span class="finished-label">Completed</span>
                                    <?php else: ?>
                                        <span class="no-record-label">No time record</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="attendance-status <?= attendanceEscape($statusClass) ?>">
                                        <?= attendanceEscape($status ?: 'Unrecorded') ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="attendance-row-actions">
                                        <?php if (!empty($record['attendance_id'])): ?>
                                            <?php if (!empty($record['time_in']) && empty($record['time_out'])): ?>
                                                <form method="POST">
                                                    <input type="hidden" name="csrf_token" value="<?= attendanceEscape($csrf) ?>">
                                                    <input type="hidden" name="action" value="record_time_out">
                                                    <input type="hidden" name="attendance_id" value="<?= (int)$record['attendance_id'] ?>">
                                                    <button class="timeout-button" type="submit">Time Out</button>
                                                </form>
                                            <?php endif; ?>

                                            <button type="button" class="status-button" onclick="openStatusModal(<?= (int)$record['attendance_id'] ?>, '<?= attendanceEscape($status) ?>')">Edit Status</button>
                                        <?php else: ?>
                                            <form method="POST">
                                                <input type="hidden" name="csrf_token" value="<?= attendanceEscape($csrf) ?>">
                                                <input type="hidden" name="action" value="record_time_in">
                                                <input type="hidden" name="employee_id" value="<?= (int)$record['user_id'] ?>">
                                                <button class="timein-button" type="submit">Record Time In</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                        <?php if (!$records): ?>
                            <tr><td colspan="6" class="empty-row">No matching employee records found.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="table-footer">
                    <span>Showing <strong><?= count($records) ?></strong> employee record(s)</span>
                    <span>WORKPOINT · ATTENDANCE MONITORING</span>
                </div>
            </div>

            <aside class="attendance-side-panel">
                <div class="section-kicker">DAILY BREAKDOWN</div>
                <h3>Attendance summary</h3>
                <p>Current status distribution for <?= date('M d, Y', strtotime($selectedDate)) ?>.</p>

                <div class="summary-ring" style="--present: <?= $total ? round($present / $total * 100) : 0 ?>; --late: <?= $total ? round($late / $total * 100) : 0 ?>; --absent: <?= $total ? round($absent / $total * 100) : 0 ?>;">
                    <div>
                        <strong><?= $total ? round(($present + $late) / $total * 100) : 0 ?>%</strong>
                        <span>ATTENDANCE</span>
                    </div>
                </div>

                <div class="summary-legend">
                    <div><span class="legend-dot green-dot"></span><span>Present</span><strong><?= $present ?></strong></div>
                    <div><span class="legend-dot orange-dot"></span><span>Late</span><strong><?= $late ?></strong></div>
                    <div><span class="legend-dot red-dot"></span><span>Absent</span><strong><?= $absent ?></strong></div>
                    <div><span class="legend-dot purple-dot"></span><span>On Leave</span><strong><?= $leave ?></strong></div>
                    <div><span class="legend-dot gray-dot"></span><span>Unrecorded</span><strong><?= $unrecorded ?></strong></div>
                </div>

                <div class="summary-note">
                    <strong>Attendance insight</strong>
                    <p><?= $total ? 'Attendance data is based on employee records for the selected date.' : 'No employee accounts are registered yet.' ?></p>
                </div>
            </aside>
        </section>

        <footer class="attendance-footer">
            <span>© <?= date('Y') ?> WORKPOINT · WORKFORCE INTELLIGENCE PLATFORM</span>
            <span>Attendance Monitoring</span>
        </footer>
    </div>
</main>

<div class="status-modal" id="statusModal">
    <div class="status-backdrop" onclick="closeStatusModal()"></div>
    <div class="status-modal-box">
        <h3>Update Attendance Status</h3>
        <p>Select the correct status for this employee.</p>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= attendanceEscape($csrf) ?>">
            <input type="hidden" name="action" value="update_status">
            <input type="hidden" name="attendance_id" id="statusAttendanceId">
            <select name="new_status" id="newAttendanceStatus">
                <option value="Present">Present</option>
                <option value="Late">Late</option>
                <option value="Absent">Absent</option>
                <option value="On Leave">On Leave</option>
            </select>
            <div class="status-modal-actions">
                <button type="button" onclick="closeStatusModal()">Cancel</button>
                <button type="submit">Save Status</button>
            </div>
        </form>
    </div>
</div>

<script>
function openStatusModal(id, status) {
    document.getElementById('statusAttendanceId').value = id;
    document.getElementById('newAttendanceStatus').value = status;
    document.getElementById('statusModal').classList.add('show');
}

function closeStatusModal() {
    document.getElementById('statusModal').classList.remove('show');
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeStatusModal();
});
</script>

<style>
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap');

#wpAttendancePage {
    width: calc(100% - 270px);
    margin-left: 270px;
    min-height: 100vh;
    overflow-x: hidden;
    color: #EAF2FF;
    background: #101E33;
    font-family: 'DM Sans', sans-serif;
    box-sizing: border-box;
}
#wpAttendancePage *,
#wpAttendancePage *::before,
#wpAttendancePage *::after { box-sizing: border-box; }

#wpAttendancePage .attendance-page {
    width: 100%;
    max-width: 1700px;
    margin: auto;
    padding: 27px 30px 22px;
}
#wpAttendancePage .attendance-topbar {
    display:flex; justify-content:space-between; align-items:center;
    gap:18px; margin-bottom:23px;
}
#wpAttendancePage .attendance-breadcrumb,
#wpAttendancePage .section-kicker {
    color:#8EACD1; font-size:9px; font-weight:800; letter-spacing:1.5px;
}
#wpAttendancePage .attendance-breadcrumb span { color:#60A5FA; margin:0 6px; }
#wpAttendancePage .attendance-topbar h1 {
    margin:7px 0 4px; color:#F4F8FF;
    font:800 25px 'Manrope'; letter-spacing:-.7px;
}
#wpAttendancePage .attendance-topbar p { margin:0; color:#91A4BE; font-size:11px; }
#wpAttendancePage .attendance-admin { display:flex; align-items:center; gap:10px; }
#wpAttendancePage .attendance-date-label {
    display:flex; align-items:center; gap:8px; padding:10px 12px;
    border:1px solid rgba(148,180,220,.18); border-radius:8px;
    background:#142944; color:#C9D9EF; font-size:9px; white-space:nowrap;
}
#wpAttendancePage .attendance-date-label span { color:#60A5FA; }
#wpAttendancePage .attendance-avatar {
    width:36px; height:36px; display:grid; place-items:center;
    border-radius:10px; background:linear-gradient(145deg,#2563EB,#60A5FA);
    color:white; font-weight:800;
}
#wpAttendancePage .attendance-admin strong,
#wpAttendancePage .attendance-admin small { display:block; }
#wpAttendancePage .attendance-admin strong { color:#F1F6FF; font-size:10px; }
#wpAttendancePage .attendance-admin small { color:#8DA4C1; font-size:8px; margin-top:4px; }

#wpAttendancePage .attendance-alert {
    padding:11px 14px; border-radius:8px; margin-bottom:16px; font-size:10px;
}
#wpAttendancePage .attendance-alert.success { color:#86EFAC; background:rgba(34,197,94,.1); border:1px solid rgba(34,197,94,.2); }
#wpAttendancePage .attendance-alert.error { color:#FCA5A5; background:rgba(239,68,68,.1); border:1px solid rgba(239,68,68,.2); }

#wpAttendancePage .attendance-hero {
    position:relative; min-height:218px; overflow:hidden;
    display:flex; align-items:center; padding:27px 34px;
    border:1px solid rgba(130,180,240,.18); border-radius:15px;
    background:linear-gradient(110deg,#09172B,#102C52 57%,#174A94);
}
#wpAttendancePage .attendance-hero-copy { position:relative; z-index:2; max-width:490px; }
#wpAttendancePage .attendance-eyebrow { color:#A9CCF6; font-size:8px; font-weight:800; letter-spacing:1.5px; }
#wpAttendancePage .attendance-eyebrow span { display:inline-block; width:7px; height:7px; margin-right:8px; border-radius:50%; background:#60A5FA; box-shadow:0 0 0 5px rgba(96,165,250,.13); }
#wpAttendancePage .attendance-hero h2 { margin:14px 0 8px; color:#fff; font:800 28px/1.16 'Manrope'; letter-spacing:-.8px; }
#wpAttendancePage .attendance-hero p { max-width:420px; color:#BDD0E8; font-size:10px; line-height:1.8; }
#wpAttendancePage .hero-date { margin-top:13px; color:#8FC2FF; font-size:9px; font-weight:700; }
#wpAttendancePage .attendance-hero-visual { position:absolute; right:9%; top:50%; width:230px; height:190px; transform:translateY(-50%); }
#wpAttendancePage .orbit { position:absolute; top:50%; left:50%; transform:translate(-50%,-50%); border:1px solid rgba(191,219,254,.2); border-radius:50%; }
#wpAttendancePage .orbit-a { width:90px; height:90px; }
#wpAttendancePage .orbit-b { width:145px; height:145px; }
#wpAttendancePage .orbit-c { width:195px; height:195px; }
#wpAttendancePage .orbit-center { position:absolute; top:50%; left:50%; transform:translate(-50%,-50%); width:91px; height:91px; display:flex; flex-direction:column; align-items:center; justify-content:center; border:1px solid rgba(255,255,255,.24); border-radius:24px; background:rgba(255,255,255,.12); }
#wpAttendancePage .orbit-center strong { color:white; font:800 25px 'Manrope'; }
#wpAttendancePage .orbit-center span { color:#C4DAF5; font-size:6px; letter-spacing:1px; }
#wpAttendancePage .orbit-dot { position:absolute; right:23px; top:25px; width:10px; height:10px; border-radius:50%; background:#60A5FA; box-shadow:0 0 0 6px rgba(96,165,250,.15); }

#wpAttendancePage .attendance-stats { display:grid; grid-template-columns:repeat(5,minmax(0,1fr)); gap:11px; margin-top:17px; }
#wpAttendancePage .attendance-stat { min-width:0; padding:14px; border:1px solid rgba(148,180,220,.13); border-radius:11px; background:linear-gradient(145deg,#172D49,#12243B); }
#wpAttendancePage .stat-heading { display:flex; align-items:center; justify-content:space-between; gap:5px; color:#819AB8; font-size:7px; font-weight:800; letter-spacing:.8px; }
#wpAttendancePage .stat-symbol { width:29px; height:29px; display:grid; place-items:center; border-radius:8px; font-size:13px; }
#wpAttendancePage .stat-symbol.blue { color:#93C5FD; background:rgba(59,130,246,.17); }
#wpAttendancePage .stat-symbol.green { color:#6EE7B7; background:rgba(52,211,153,.13); }
#wpAttendancePage .stat-symbol.orange { color:#FCD34D; background:rgba(251,191,36,.13); }
#wpAttendancePage .stat-symbol.red { color:#FCA5A5; background:rgba(248,113,113,.13); }
#wpAttendancePage .stat-symbol.purple { color:#C4B5FD; background:rgba(167,139,250,.13); }
#wpAttendancePage .attendance-stat > strong { display:block; margin-top:10px; color:#F4F8FF; font:800 25px 'Manrope'; }
#wpAttendancePage .attendance-stat > small { display:block; margin-top:4px; color:#829AB8; font-size:8px; }

#wpAttendancePage .attendance-overview { display:grid; grid-template-columns:minmax(0,1fr) 245px; gap:14px; margin-top:17px; align-items:start; }
#wpAttendancePage .overview-main,
#wpAttendancePage .attendance-side-panel { min-width:0; padding:19px; border:1px solid rgba(148,180,220,.13); border-radius:12px; background:linear-gradient(145deg,#152B46,#11243B); }
#wpAttendancePage .section-heading { display:flex; justify-content:space-between; align-items:center; gap:12px; }
#wpAttendancePage .section-heading h3,
#wpAttendancePage .attendance-side-panel h3 { margin:5px 0; color:#F0F5FF; font:800 15px 'Manrope'; }
#wpAttendancePage .section-heading p,
#wpAttendancePage .attendance-side-panel > p { margin:4px 0 0; color:#8FA4BF; font-size:8px; }
#wpAttendancePage .record-count { padding:7px 9px; border:1px solid rgba(96,165,250,.2); border-radius:7px; background:rgba(59,130,246,.1); color:#A9CCF6; font-size:7px; font-weight:800; white-space:nowrap; }
#wpAttendancePage .attendance-filters { display:flex; flex-wrap:wrap; align-items:center; gap:7px; padding:10px; margin-top:16px; border:1px solid rgba(148,180,220,.12); border-radius:9px; background:rgba(7,22,43,.34); }
#wpAttendancePage .attendance-search { display:flex; align-items:center; flex:1; min-width:120px; gap:7px; padding:0 9px; border:1px solid rgba(148,180,220,.16); border-radius:7px; background:#10243D; }
#wpAttendancePage .attendance-search span { color:#8EBDF0; font-size:17px; }
#wpAttendancePage .attendance-search input { width:100%; min-width:0; height:34px; border:0; outline:0; background:transparent; color:#EAF2FF; font:9px 'DM Sans'; }
#wpAttendancePage .attendance-filters input[type=date],
#wpAttendancePage .attendance-filters select { height:36px; min-width:105px; padding:0 8px; border:1px solid rgba(148,180,220,.16); border-radius:7px; background:#10243D; color:#C9D9EF; font:8px 'DM Sans'; }
#wpAttendancePage .attendance-filters button,
#wpAttendancePage .attendance-filters a { display:inline-flex; align-items:center; justify-content:center; height:36px; padding:0 11px; border-radius:7px; font:800 8px 'DM Sans'; text-decoration:none; cursor:pointer; }
#wpAttendancePage .attendance-filters button { border:1px solid #2563EB; background:#2563EB; color:white; }
#wpAttendancePage .attendance-filters a { border:1px solid rgba(148,180,220,.18); color:#A9C1DF; }

#wpAttendancePage .attendance-table-wrap { width:100%; overflow-x:auto; margin-top:13px; }
#wpAttendancePage .attendance-table { width:100%; min-width:700px; border-collapse:collapse; }
#wpAttendancePage .attendance-table th { padding:11px 8px; background:rgba(7,22,43,.38); color:#819AB8; font-size:7px; letter-spacing:.7px; text-align:left; white-space:nowrap; }
#wpAttendancePage .attendance-table td { padding:11px 8px; border-bottom:1px solid rgba(148,180,220,.1); color:#A8BBD3; font-size:8px; white-space:nowrap; }
#wpAttendancePage .attendance-person { display:flex; align-items:center; gap:8px; }
#wpAttendancePage .person-initial { width:30px; height:30px; display:grid; place-items:center; border-radius:8px; background:linear-gradient(145deg,#174A94,#60A5FA); color:white; font-size:10px; font-weight:800; }
#wpAttendancePage .attendance-person strong,
#wpAttendancePage .attendance-person small { display:block; }
#wpAttendancePage .attendance-person strong { color:#E7F0FC; font-size:8px; }
#wpAttendancePage .attendance-person small { color:#829AB8; font-size:7px; margin-top:3px; }
#wpAttendancePage .attendance-status { display:inline-flex; padding:5px 7px; border-radius:20px; font-size:7px; font-weight:800; }
#wpAttendancePage .attendance-status.present { color:#6EE7B7; background:rgba(52,211,153,.12); }
#wpAttendancePage .attendance-status.late { color:#FCD34D; background:rgba(251,191,36,.12); }
#wpAttendancePage .attendance-status.absent { color:#FCA5A5; background:rgba(248,113,113,.12); }
#wpAttendancePage .attendance-status.on-leave { color:#C4B5FD; background:rgba(167,139,250,.12); }
#wpAttendancePage .attendance-status.unrecorded { color:#A7B5C8; background:rgba(148,163,184,.12); }
#wpAttendancePage .working-label { color:#6EE7B7; font-size:8px; }
#wpAttendancePage .working-label i { display:inline-block; width:6px; height:6px; margin-right:5px; border-radius:50%; background:#34D399; }
#wpAttendancePage .finished-label { color:#93C5FD; font-size:8px; }
#wpAttendancePage .no-record-label { color:#829AB8; font-size:8px; }
#wpAttendancePage .attendance-row-actions { display:flex; gap:5px; align-items:center; }
#wpAttendancePage .attendance-row-actions form { margin:0; }
#wpAttendancePage .attendance-row-actions button { padding:6px 8px; border-radius:6px; font:700 7px 'DM Sans'; cursor:pointer; }
#wpAttendancePage .timein-button { border:1px solid rgba(52,211,153,.25); background:rgba(52,211,153,.12); color:#6EE7B7; }
#wpAttendancePage .timeout-button { border:1px solid rgba(96,165,250,.25); background:rgba(59,130,246,.12); color:#93C5FD; }
#wpAttendancePage .status-button { border:1px solid rgba(148,180,220,.2); background:transparent; color:#A9C1DF; }
#wpAttendancePage .empty-row { padding:35px!important; color:#8FA4BF!important; text-align:center; }
#wpAttendancePage .table-footer { display:flex; justify-content:space-between; gap:10px; padding-top:12px; margin-top:8px; border-top:1px solid rgba(148,180,220,.1); color:#8198B5; font-size:7px; }
#wpAttendancePage .table-footer strong { color:#C7D9EF; }

#wpAttendancePage .attendance-side-panel { text-align:left; }
#wpAttendancePage .summary-ring { width:150px; height:150px; display:grid; place-items:center; margin:22px auto; border-radius:50%; background:conic-gradient(#34D399 0 calc(var(--present)*1%),#FBBF24 calc(var(--present)*1%) calc((var(--present) + var(--late))*1%),#F87171 calc((var(--present) + var(--late))*1%) calc((var(--present) + var(--late) + var(--absent))*1%),#273D58 0); }
#wpAttendancePage .summary-ring > div { width:116px; height:116px; display:flex; flex-direction:column; align-items:center; justify-content:center; border-radius:50%; background:#142944; }
#wpAttendancePage .summary-ring strong { color:#F4F8FF; font:800 24px 'Manrope'; }
#wpAttendancePage .summary-ring span { color:#8FA4BF; font-size:7px; letter-spacing:.8px; }
#wpAttendancePage .summary-legend > div { display:flex; align-items:center; gap:8px; padding:9px 0; border-bottom:1px solid rgba(148,180,220,.1); color:#A8BBD3; font-size:8px; }
#wpAttendancePage .summary-legend strong { margin-left:auto; color:#EAF2FF; }
#wpAttendancePage .legend-dot { width:7px; height:7px; border-radius:50%; }
#wpAttendancePage .green-dot { background:#34D399; }
#wpAttendancePage .orange-dot { background:#FBBF24; }
#wpAttendancePage .red-dot { background:#F87171; }
#wpAttendancePage .purple-dot { background:#A78BFA; }
#wpAttendancePage .gray-dot { background:#64748B; }
#wpAttendancePage .summary-note { margin-top:16px; padding:12px; border:1px solid rgba(96,165,250,.16); border-radius:8px; background:rgba(59,130,246,.08); }
#wpAttendancePage .summary-note strong { color:#BBD8FA; font-size:8px; }
#wpAttendancePage .summary-note p { margin:5px 0 0; color:#8FA4BF; font-size:8px; line-height:1.6; }
#wpAttendancePage .attendance-footer { display:flex; justify-content:space-between; gap:10px; padding:18px 2px 0; color:#7188A5; font-size:7px; }

.status-modal { display:none; position:fixed; inset:0; z-index:2100; align-items:center; justify-content:center; padding:18px; }
.status-modal.show { display:flex; }
.status-backdrop { position:absolute; inset:0; background:rgba(2,10,22,.78); backdrop-filter:blur(5px); }
.status-modal-box { position:relative; width:100%; max-width:370px; padding:22px; border:1px solid rgba(148,180,220,.2); border-radius:13px; background:#172D49; box-shadow:0 25px 80px rgba(0,0,0,.4); }
.status-modal-box h3 { margin:0; color:#F0F5FF; font:800 16px 'Manrope'; }
.status-modal-box p { color:#8FA4BF; font-size:9px; }
.status-modal-box select { width:100%; height:39px; padding:0 10px; border:1px solid rgba(148,180,220,.2); border-radius:7px; background:#0C1E34; color:#EAF2FF; }
.status-modal-actions { display:flex; justify-content:flex-end; gap:8px; margin-top:17px; }
.status-modal-actions button { padding:9px 12px; border-radius:7px; font:700 9px 'DM Sans'; cursor:pointer; }
.status-modal-actions button:first-child { border:1px solid rgba(148,180,220,.2); background:transparent; color:#B9CBE1; }
.status-modal-actions button:last-child { border:1px solid #2563EB; background:#2563EB; color:white; }

@media(max-width:1250px) {
    #wpAttendancePage .attendance-page { padding-left:20px; padding-right:20px; }
    #wpAttendancePage .attendance-stats { grid-template-columns:repeat(3,minmax(0,1fr)); }
    #wpAttendancePage .attendance-overview { grid-template-columns:minmax(0,1fr) 220px; }
}
@media(max-width:1000px) {
    #wpAttendancePage .attendance-overview { grid-template-columns:1fr; }
    #wpAttendancePage .attendance-side-panel { display:grid; grid-template-columns:1fr 1fr; column-gap:20px; }
    #wpAttendancePage .attendance-side-panel .summary-ring { grid-row:span 3; }
}
@media(max-width:900px) {
    #wpAttendancePage { width:calc(100% - 78px); margin-left:78px; }
    #wpAttendancePage .attendance-page { padding:20px 16px; }
}
@media(max-width:650px) {
    #wpAttendancePage { width:100%; margin-left:0; }
    #wpAttendancePage .attendance-topbar { align-items:flex-start; flex-direction:column; }
    #wpAttendancePage .attendance-admin { flex-wrap:wrap; }
    #wpAttendancePage .attendance-hero { padding:22px; }
    #wpAttendancePage .attendance-hero-visual { display:none; }
    #wpAttendancePage .attendance-stats { grid-template-columns:repeat(2,minmax(0,1fr)); }
    #wpAttendancePage .attendance-side-panel { display:block; }
    #wpAttendancePage .attendance-filters > * { flex:1 1 100%; }
    #wpAttendancePage .attendance-search { flex-basis:100%; }
    #wpAttendancePage .table-footer,
    #wpAttendancePage .attendance-footer { flex-direction:column; }
}
</style>
