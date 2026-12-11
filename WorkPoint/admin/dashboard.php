
<?php
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

$conn = db();

function dashCount($sql): int
{
    global $conn;
    try {
        $result = $conn->query($sql);
        return $result ? (int)$result->fetch_row()[0] : 0;
    } catch (Throwable $e) {
        return 0;
    }
}

function dashRows($sql): array
{
    global $conn;
    try {
        $result = $conn->query($sql);
        return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    } catch (Throwable $e) {
        return [];
    }
}

function dashEscape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$today = date('Y-m-d');

$admin = currentUser();
$adminName = $admin['name'] ?? 'Administrator';
$firstName = explode(' ', trim($adminName))[0];

$hour = (int)date('H');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

$totalEmployees = dashCount("SELECT COUNT(*) FROM users WHERE role='employee'");
$activeEmployees = dashCount("SELECT COUNT(*) FROM users WHERE role='employee' AND status='active'");

$present = dashCount("SELECT COUNT(*) FROM attendance WHERE attendance_date='$today' AND status='Present'");
$late = dashCount("SELECT COUNT(*) FROM attendance WHERE attendance_date='$today' AND status='Late'");
$absent = dashCount("SELECT COUNT(*) FROM attendance WHERE attendance_date='$today' AND status='Absent'");
$onLeave = dashCount("SELECT COUNT(*) FROM attendance WHERE attendance_date='$today' AND status='On Leave'");

$totalTasks = dashCount("SELECT COUNT(*) FROM tasks");
$completedTasks = dashCount("SELECT COUNT(*) FROM tasks WHERE status='Completed'");
$pendingTasks = dashCount("SELECT COUNT(*) FROM tasks WHERE status='Pending'");
$progressTasks = dashCount("SELECT COUNT(*) FROM tasks WHERE status='In Progress'");
$overdueTasks = dashCount("SELECT COUNT(*) FROM tasks WHERE due_date < '$today' AND status NOT IN ('Completed','Cancelled')");

$pendingLeaves = dashCount("SELECT COUNT(*) FROM leave_requests WHERE status='Pending'");
$pendingActivities = dashCount("SELECT COUNT(*) FROM work_activities WHERE status='Submitted'");

$attendanceRate = $activeEmployees > 0
    ? round((($present + $late) / $activeEmployees) * 100)
    : 0;

$completionRate = $totalTasks > 0
    ? round(($completedTasks / $totalTasks) * 100)
    : 0;

$weekly = dashRows("
    SELECT attendance_date,
           SUM(status='Present') AS present_count,
           SUM(status='Late') AS late_count,
           SUM(status='Absent') AS absent_count
    FROM attendance
    WHERE attendance_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
    GROUP BY attendance_date
    ORDER BY attendance_date
");

$attendanceMap = [];
foreach ($weekly as $day) {
    $attendanceMap[$day['attendance_date']] = $day;
}

$chartLabels = [];
$chartPresent = [];
$chartLate = [];
$chartAbsent = [];

for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $chartLabels[] = date('D', strtotime($date));

    $record = $attendanceMap[$date] ?? [];
    $chartPresent[] = (int)($record['present_count'] ?? 0);
    $chartLate[] = (int)($record['late_count'] ?? 0);
    $chartAbsent[] = (int)($record['absent_count'] ?? 0);
}

$tasks = dashRows("
    SELECT t.title, t.priority, t.status, t.due_date,
           u.name AS employee_name
    FROM tasks t
    LEFT JOIN users u ON u.id = t.assigned_to
    WHERE t.status NOT IN ('Completed','Cancelled')
    ORDER BY
        CASE WHEN t.due_date < CURDATE() THEN 0 ELSE 1 END,
        t.due_date ASC
    LIMIT 5
");

$activities = dashRows("
    SELECT wa.title, wa.hours_spent, wa.status, wa.created_at,
           u.name AS employee_name
    FROM work_activities wa
    LEFT JOIN users u ON u.id = wa.user_id
    ORDER BY wa.created_at DESC
    LIMIT 5
");

$employees = dashRows("
    SELECT u.name, u.email, ep.department, ep.position
    FROM users u
    LEFT JOIN employee_profiles ep ON ep.user_id = u.id
    WHERE u.role='employee'
    ORDER BY u.created_at DESC
    LIMIT 4
");

require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="wp-main" id="wpAdminDashboard">
    <div class="wp-dashboard">

        <!-- TOP HEADER -->
        <header class="wp-topbar">
            <div class="topbar-heading">
                <div class="eyebrow">WORKSPACE <span>/</span> DASHBOARD</div>
                <h1>Dashboard Overview</h1>
                <p>Your organization's workforce at a glance.</p>
            </div>

            <div class="topbar-right">
                <div class="topbar-date">
                    <span>▦</span>
                    <?= date('F d, Y') ?>
                </div>

                <div class="topbar-user">
                    <div class="topbar-avatar">
                        <?= strtoupper(substr($firstName, 0, 1)) ?>
                    </div>
                    <div>
                        <strong><?= dashEscape($adminName) ?></strong>
                        <small>System Administrator</small>
                    </div>
                </div>
            </div>
        </header>

        <!-- HERO -->
        <section class="wp-hero">
            <div class="hero-background-orb orb-a"></div>
            <div class="hero-background-orb orb-b"></div>
            <div class="hero-grid-pattern"></div>

            <div class="hero-main">
                <div class="hero-label">
                    <span class="hero-live-dot"></span>
                    WORKFORCE INTELLIGENCE PLATFORM
                </div>

                <h2><?= $greeting ?>,<br><?= dashEscape($firstName) ?>.</h2>

                <p>
                    Keep your remote workforce organized.
                    Monitor attendance, review employee activities,
                    and stay on top of every task.
                </p>

                <div class="hero-buttons">
                    <a href="reports.php" class="hero-primary-button">
                        Explore Analytics <span>↗</span>
                    </a>
                    <span class="hero-updated">Dashboard overview · <?= date('h:i A') ?></span>
                </div>
            </div>

            <div class="hero-side">
                <div class="hero-ring ring-one"></div>
                <div class="hero-ring ring-two"></div>
                <div class="hero-ring ring-three"></div>

                <div class="hero-center">
                    <strong>W</strong>
                    <span>WORKPOINT</span>
                    <small>WORKFORCE HUB</small>
                </div>

                <div class="hero-float hero-float-one">
                    <small>ACTIVE TEAM</small>
                    <strong><?= number_format($activeEmployees) ?></strong>
                </div>

                <div class="hero-float hero-float-two">
                    <small>TASK COMPLETION</small>
                    <strong><?= $completionRate ?>%</strong>
                </div>

                <div class="hero-float hero-float-three">
                    <small>ATTENDANCE</small>
                    <strong><?= $attendanceRate ?>%</strong>
                </div>
            </div>
        </section>

        <!-- METRICS -->
        <section class="wp-section">
            <div class="section-title-row">
                <div>
                    <div class="section-eyebrow">ORGANIZATION OVERVIEW</div>
                    <h3>Workforce performance</h3>
                </div>
                <span class="section-date">TODAY'S SUMMARY</span>
            </div>

            <div class="metric-grid">
                <article class="metric-card metric-employees">
                    <div class="metric-top">
                        <div class="metric-icon">♙</div>
                        <span class="metric-tag">TEAM</span>
                    </div>
                    <div class="metric-number"><?= number_format($totalEmployees) ?></div>
                    <div class="metric-label">Total Employees</div>
                    <div class="metric-foot">
                        <span class="metric-indicator blue-indicator"></span>
                        <?= $activeEmployees ?> active accounts
                    </div>
                    <div class="metric-watermark">01</div>
                </article>

                <article class="metric-card metric-attendance">
                    <div class="metric-top">
                        <div class="metric-icon">◷</div>
                        <span class="metric-tag">ATTENDANCE</span>
                    </div>
                    <div class="metric-number"><?= number_format($present + $late) ?></div>
                    <div class="metric-label">Present Today</div>
                    <div class="metric-foot">
                        <span class="metric-indicator green-indicator"></span>
                        <?= $attendanceRate ?>% of active workforce
                    </div>
                    <div class="metric-watermark">02</div>
                </article>

                <article class="metric-card metric-tasks">
                    <div class="metric-top">
                        <div class="metric-icon">▤</div>
                        <span class="metric-tag">PRODUCTIVITY</span>
                    </div>
                    <div class="metric-number"><?= number_format($completedTasks) ?></div>
                    <div class="metric-label">Completed Tasks</div>
                    <div class="metric-foot">
                        <span class="metric-indicator blue-indicator"></span>
                        <?= $completionRate ?>% completion rate
                    </div>
                    <div class="metric-watermark">03</div>
                </article>

                <article class="metric-card metric-alerts">
                    <div class="metric-top">
                        <div class="metric-icon">⚑</div>
                        <span class="metric-tag">ATTENTION</span>
                    </div>
                    <div class="metric-number"><?= number_format($pendingLeaves + $pendingActivities + $overdueTasks) ?></div>
                    <div class="metric-label">Items to Review</div>
                    <div class="metric-foot">
                        <span class="metric-indicator orange-indicator"></span>
                        Pending and overdue items
                    </div>
                    <div class="metric-watermark">04</div>
                </article>
            </div>
        </section>

        <!-- ANALYTICS -->
        <section class="analytics-grid">
            <article class="wp-panel attendance-panel">
                <div class="panel-header">
                    <div>
                        <div class="panel-eyebrow">WORKFORCE MONITORING</div>
                        <h3>Attendance activity</h3>
                        <p>Employee attendance for the last seven days.</p>
                    </div>
                    <div class="panel-header-icon">◷</div>
                </div>

                <div class="chart-legend">
                    <span><i class="legend-present"></i>Present</span>
                    <span><i class="legend-late"></i>Late</span>
                    <span><i class="legend-absent"></i>Absent</span>
                </div>

                <div class="attendance-chart">
                    <canvas id="wpAttendanceChart"></canvas>
                </div>

                <div class="attendance-totals">
                    <div>
                        <span class="total-dot dot-present"></span>
                        <div><strong><?= $present ?></strong><small>Present</small></div>
                    </div>
                    <div>
                        <span class="total-dot dot-late"></span>
                        <div><strong><?= $late ?></strong><small>Late</small></div>
                    </div>
                    <div>
                        <span class="total-dot dot-absent"></span>
                        <div><strong><?= $absent ?></strong><small>Absent</small></div>
                    </div>
                    <div>
                        <span class="total-dot dot-leave"></span>
                        <div><strong><?= $onLeave ?></strong><small>On Leave</small></div>
                    </div>
                </div>
            </article>

            <article class="wp-panel task-panel">
                <div class="panel-header">
                    <div>
                        <div class="panel-eyebrow">TASK MANAGEMENT</div>
                        <h3>Task breakdown</h3>
                        <p>Current status of team deliverables.</p>
                    </div>
                    <div class="panel-header-icon">▤</div>
                </div>

                <div class="task-chart-area">
                    <div class="task-donut">
                        <canvas id="wpTaskChart"></canvas>
                        <div class="task-donut-center">
                            <strong><?= $totalTasks ?></strong>
                            <small>TOTAL TASKS</small>
                        </div>
                    </div>
                </div>

                <div class="task-breakdown">
                    <div><span><i class="break-pending"></i>Pending</span><strong><?= $pendingTasks ?></strong></div>
                    <div><span><i class="break-progress"></i>In Progress</span><strong><?= $progressTasks ?></strong></div>
                    <div><span><i class="break-complete"></i>Completed</span><strong><?= $completedTasks ?></strong></div>
                    <div><span><i class="break-hold"></i>On Hold</span><strong><?= dashCount("SELECT COUNT(*) FROM tasks WHERE status='On Hold'") ?></strong></div>
                </div>
            </article>
        </section>

        <!-- TASK TABLE -->
        <section class="wp-panel task-list-panel">
            <div class="panel-header">
                <div>
                    <div class="panel-eyebrow">OPERATIONS</div>
                    <h3>Priority task tracker</h3>
                    <p>Review active tasks and upcoming deadlines.</p>
                </div>
                <a href="tasks.php" class="panel-link">Manage tasks <span>↗</span></a>
            </div>

            <?php if ($tasks): ?>
                <div class="wp-table-wrap">
                    <table class="wp-table">
                        <thead>
                            <tr>
                                <th>TASK NAME</th>
                                <th>ASSIGNED EMPLOYEE</th>
                                <th>PRIORITY</th>
                                <th>DUE DATE</th>
                                <th>STATUS</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tasks as $task): ?>
                                <?php
                                $isOverdue = !empty($task['due_date'])
                                    && $task['due_date'] < $today;
                                $priority = strtolower($task['priority'] ?? 'medium');
                                $statusClass = strtolower(str_replace(' ', '-', $task['status'] ?? 'pending'));
                                ?>
                                <tr>
                                    <td>
                                        <div class="table-task-name">
                                            <span class="table-task-icon">▤</span>
                                            <strong><?= dashEscape($task['title']) ?></strong>
                                        </div>
                                    </td>
                                    <td><?= dashEscape($task['employee_name'] ?? 'Unassigned') ?></td>
                                    <td><span class="priority-pill priority-<?= dashEscape($priority) ?>"><?= dashEscape($task['priority']) ?></span></td>
                                    <td>
                                        <span class="<?= $isOverdue ? 'overdue-date' : '' ?>">
                                            <?= !empty($task['due_date']) ? date('M d, Y', strtotime($task['due_date'])) : 'No deadline' ?>
                                        </span>
                                        <?php if ($isOverdue): ?><small class="overdue-note">OVERDUE</small><?php endif; ?>
                                    </td>
                                    <td><span class="status-pill status-<?= dashEscape($statusClass) ?>"><?= dashEscape($task['status']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="wp-empty">
                    <span>✓</span>
                    <strong>No active tasks to display</strong>
                    <small>Newly assigned tasks will appear here.</small>
                </div>
            <?php endif; ?>
        </section>

        <!-- LOWER PANELS -->
        <section class="lower-grid">
            <article class="wp-panel lower-panel">
                <div class="panel-header">
                    <div>
                        <div class="panel-eyebrow">EMPLOYEE SUBMISSIONS</div>
                        <h3>Recent work activity</h3>
                        <p>Latest employee work updates.</p>
                    </div>
                    <a href="activities.php" class="panel-link">View all ↗</a>
                </div>

                <?php if ($activities): ?>
                    <div class="activity-list">
                        <?php foreach ($activities as $activity): ?>
                            <div class="activity-row">
                                <div class="activity-avatar">
                                    <?= strtoupper(substr($activity['employee_name'] ?? 'U', 0, 1)) ?>
                                </div>
                                <div class="activity-content">
                                    <strong><?= dashEscape($activity['employee_name'] ?? 'Employee') ?></strong>
                                    <span><?= dashEscape($activity['title']) ?></span>
                                    <small>
                                        <?= !empty($activity['created_at']) ? date('M d, h:i A', strtotime($activity['created_at'])) : '' ?>
                                        <?php if ($activity['hours_spent'] !== null): ?>
                                            · <?= number_format((float)$activity['hours_spent'], 1) ?> hours
                                        <?php endif; ?>
                                    </small>
                                </div>
                                <span class="activity-state"><?= dashEscape($activity['status']) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="wp-empty compact">
                        <strong>No submitted work activity yet</strong>
                        <small>Employee updates will appear here.</small>
                    </div>
                <?php endif; ?>
            </article>

            <article class="wp-panel lower-panel">
                <div class="panel-header">
                    <div>
                        <div class="panel-eyebrow">TEAM DIRECTORY</div>
                        <h3>Recently added employees</h3>
                        <p>Latest registered team members.</p>
                    </div>
                    <a href="employees.php" class="panel-link">Directory ↗</a>
                </div>

                <?php if ($employees): ?>
                    <div class="employee-list">
                        <?php foreach ($employees as $employee): ?>
                            <div class="employee-row">
                                <div class="employee-avatar">
                                    <?= strtoupper(substr($employee['name'], 0, 1)) ?>
                                </div>
                                <div class="employee-info">
                                    <strong><?= dashEscape($employee['name']) ?></strong>
                                    <small><?= dashEscape($employee['position'] ?: 'Employee') ?></small>
                                </div>
                                <span class="employee-department"><?= dashEscape($employee['department'] ?: '—') ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="wp-empty compact">
                        <strong>No employees registered yet</strong>
                        <small>New team members will appear here.</small>
                    </div>
                <?php endif; ?>
            </article>
        </section>

        <!-- QUICK ACCESS -->
        <section class="quick-access">
            <div class="quick-access-heading">
                <div class="panel-eyebrow">WORKSPACE SHORTCUTS</div>
                <h3>Quick access</h3>
            </div>
            <a href="employees.php"><span>♙</span>Employees <b>↗</b></a>
            <a href="attendance.php"><span>◷</span>Attendance <b>↗</b></a>
            <a href="tasks.php"><span>▤</span>Tasks <b>↗</b></a>
            <a href="reports.php"><span>▥</span>Reports <b>↗</b></a>
        </section>

        <footer class="wp-footer">
            <span>© <?= date('Y') ?> WORKPOINT · WORKFORCE INTELLIGENCE PLATFORM</span>
            <span>Designed for smarter remote work.</span>
        </footer>

    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const wpChartFont = {
    family: "'DM Sans', sans-serif"
};

const attendanceCanvas = document.getElementById('wpAttendanceChart');

if (attendanceCanvas) {
    new Chart(attendanceCanvas, {
        type: 'line',
        data: {
            labels: <?= json_encode($chartLabels) ?>,
            datasets: [
                {
                    label: 'Present',
                    data: <?= json_encode($chartPresent) ?>,
                    borderColor: '#60A5FA',
                    backgroundColor: 'rgba(96,165,250,.12)',
                    fill: true,
                    tension: .4,
                    borderWidth: 3,
                    pointRadius: 3,
                    pointBackgroundColor: '#60A5FA'
                },
                {
                    label: 'Late',
                    data: <?= json_encode($chartLate) ?>,
                    borderColor: '#FBBF24',
                    backgroundColor: 'transparent',
                    tension: .4,
                    borderWidth: 2,
                    pointRadius: 3
                },
                {
                    label: 'Absent',
                    data: <?= json_encode($chartAbsent) ?>,
                    borderColor: '#A5B4FC',
                    backgroundColor: 'transparent',
                    tension: .4,
                    borderWidth: 2,
                    pointRadius: 3
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { intersect: false, mode: 'index' },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#09172B',
                    titleColor: '#FFFFFF',
                    bodyColor: '#D8E7F8',
                    padding: 12,
                    cornerRadius: 9
                }
            },
            scales: {
                x: {
                    grid: { display: false },
                    border: { display: false },
                    ticks: {
                        color: '#91A9C8',
                        font: { ...wpChartFont, size: 10 }
                    }
                },
                y: {
                    beginAtZero: true,
                    grid: { color: 'rgba(148,180,220,.10)' },
                    border: { display: false },
                    ticks: {
                        precision: 0,
                        color: '#91A9C8',
                        font: { ...wpChartFont, size: 10 }
                    }
                }
            }
        }
    });
}

const taskCanvas = document.getElementById('wpTaskChart');

if (taskCanvas) {
    new Chart(taskCanvas, {
        type: 'doughnut',
        data: {
            labels: ['Pending', 'In Progress', 'Completed', 'On Hold'],
            datasets: [{
                data: [
                    <?= $pendingTasks ?>,
                    <?= $progressTasks ?>,
                    <?= $completedTasks ?>,
                    <?= dashCount("SELECT COUNT(*) FROM tasks WHERE status='On Hold'") ?>
                ],
                backgroundColor: ['#64748B', '#60A5FA', '#2563EB', '#FBBF24'],
                borderWidth: 0,
                spacing: 4,
                hoverOffset: 5
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '78%',
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#09172B',
                    titleColor: '#FFFFFF',
                    bodyColor: '#D8E7F8',
                    padding: 11,
                    cornerRadius: 9
                }
            }
        }
    });
}
</script>

<style>
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap');

/* MAIN LAYOUT */
#wpAdminDashboard {
    --midnight: #09172B;
    --navy: #0B1930;
    --deep: #102C52;
    --royal: #174A94;
    --blue: #2563EB;
    --electric: #60A5FA;
    --ice: #DBEAFE;
    --muted: #91A4BE;

    position: relative;
    width: calc(100% - 280px);
    margin-left: 270px;
    min-height: 100vh;
    background: #101E33;
    color: #EAF2FF;
    font-family: 'DM Sans', sans-serif;
    box-sizing: border-box;
    overflow-x: hidden;
}

#wpAdminDashboard *,
#wpAdminDashboard *::before,
#wpAdminDashboard *::after {
    box-sizing: border-box;
}

#wpAdminDashboard .wp-dashboard {
    width: 100%;
    max-width: 1700px;
    padding: 27px 30px 22px;
    margin: 0 auto;
}

/* HEADER */
#wpAdminDashboard .wp-topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    margin-bottom: 24px;
}

#wpAdminDashboard .eyebrow,
#wpAdminDashboard .panel-eyebrow,
#wpAdminDashboard .section-eyebrow {
    color: #8EACD1;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.6px;
}

#wpAdminDashboard .eyebrow span {
    color: #60A5FA;
    margin: 0 6px;
}

#wpAdminDashboard .topbar-heading h1 {
    font: 800 25px 'Manrope', sans-serif;
    color: #F4F8FF;
    margin: 7px 0 4px;
    letter-spacing: -.7px;
}

#wpAdminDashboard .topbar-heading p {
    color: #91A4BE;
    margin: 0;
    font-size: 11px;
}

#wpAdminDashboard .topbar-right {
    display: flex;
    align-items: center;
    gap: 20px;
}

#wpAdminDashboard .topbar-date {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 11px 13px;
    border-radius: 9px;
    border: 1px solid rgba(148,180,220,.18);
    background: #142944;
    color: #C9D9EF;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

#wpAdminDashboard .topbar-date span {
    color: #60A5FA;
    font-size: 15px;
}

#wpAdminDashboard .topbar-user {
    display: flex;
    align-items: center;
    gap: 10px;
}

#wpAdminDashboard .topbar-avatar {
    width: 38px;
    height: 38px;
    display: grid;
    place-items: center;
    border-radius: 11px;
    background: linear-gradient(145deg,#2563EB,#60A5FA);
    color: #fff;
    font-weight: 800;
}

#wpAdminDashboard .topbar-user strong,
#wpAdminDashboard .topbar-user small {
    display: block;
}

#wpAdminDashboard .topbar-user strong {
    color: #F1F6FF;
    font-size: 10px;
}

#wpAdminDashboard .topbar-user small {
    color: #8DA4C1;
    font-size: 9px;
    margin-top: 4px;
}

/* HERO */
#wpAdminDashboard .wp-hero {
    min-height: 270px;
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 32px 37px;
    border-radius: 17px;
    background:
        linear-gradient(110deg,rgba(9,23,43,.98) 0%,rgba(16,44,82,.97) 52%,rgba(23,74,148,.98) 100%);
    border: 1px solid rgba(130,180,240,.18);
    box-shadow: 0 18px 45px rgba(0,0,0,.19);
}

#wpAdminDashboard .hero-grid-pattern {
    position: absolute;
    inset: 0;
    opacity: .12;
    background-image:
        linear-gradient(rgba(255,255,255,.10) 1px, transparent 1px),
        linear-gradient(90deg,rgba(255,255,255,.10) 1px, transparent 1px);
    background-size: 35px 35px;
    mask-image: linear-gradient(90deg,black,transparent 85%);
}

#wpAdminDashboard .hero-background-orb {
    position: absolute;
    border-radius: 50%;
    filter: blur(1px);
    pointer-events: none;
}

#wpAdminDashboard .orb-a {
    width: 300px;
    height: 300px;
    right: 6%;
    top: -180px;
    background: rgba(59,130,246,.16);
}

#wpAdminDashboard .orb-b {
    width: 230px;
    height: 230px;
    left: 35%;
    bottom: -190px;
    background: rgba(96,165,250,.12);
}

#wpAdminDashboard .hero-main {
    position: relative;
    z-index: 2;
    max-width: 570px;
}

#wpAdminDashboard .hero-label {
    display: flex;
    align-items: center;
    gap: 9px;
    color: #A9CCF6;
    font-size: 9px;
    letter-spacing: 1.7px;
    font-weight: 800;
}

#wpAdminDashboard .hero-live-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #60A5FA;
    box-shadow: 0 0 0 5px rgba(96,165,250,.14);
}

#wpAdminDashboard .hero-main h2 {
    font: 800 33px/1.18 'Manrope', sans-serif;
    letter-spacing: -1px;
    color: #fff;
    margin: 18px 0 11px;
}

#wpAdminDashboard .hero-main p {
    max-width: 465px;
    color: #BDD0E8;
    font-size: 11px;
    line-height: 1.9;
    margin: 0;
}

#wpAdminDashboard .hero-buttons {
    display: flex;
    align-items: center;
    gap: 17px;
    margin-top: 23px;
}

#wpAdminDashboard .hero-primary-button {
    display: inline-flex;
    align-items: center;
    gap: 14px;
    padding: 11px 15px;
    border-radius: 8px;
    background: #EAF3FF;
    color: #123B72;
    text-decoration: none;
    font-size: 10px;
    font-weight: 800;
    transition: .2s;
}

#wpAdminDashboard .hero-primary-button:hover {
    background: #fff;
    transform: translateY(-2px);
}

#wpAdminDashboard .hero-updated {
    color: #A8C1E1;
    font-size: 9px;
}

#wpAdminDashboard .hero-side {
    position: absolute;
    width: 330px;
    height: 250px;
    right: 5%;
    top: 50%;
    transform: translateY(-50%);
}

#wpAdminDashboard .hero-ring {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%,-50%);
    border: 1px solid rgba(191,219,254,.19);
    border-radius: 50%;
}

#wpAdminDashboard .ring-one { width: 125px; height: 125px; }
#wpAdminDashboard .ring-two { width: 185px; height: 185px; }
#wpAdminDashboard .ring-three { width: 245px; height: 245px; }

#wpAdminDashboard .hero-center {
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
    border: 1px solid rgba(255,255,255,.23);
    border-radius: 25px;
    background: linear-gradient(145deg,rgba(255,255,255,.18),rgba(255,255,255,.04));
    box-shadow: 0 12px 35px rgba(0,0,0,.22);
    backdrop-filter: blur(10px);
}

#wpAdminDashboard .hero-center strong {
    font: 800 34px 'Manrope';
    color: #fff;
    line-height: 1;
}

#wpAdminDashboard .hero-center span {
    font-size: 8px;
    font-weight: 800;
    letter-spacing: 1.2px;
    margin-top: 7px;
}

#wpAdminDashboard .hero-center small {
    color: #A9CCF6;
    font-size: 6px;
    letter-spacing: 1px;
    margin-top: 3px;
}

#wpAdminDashboard .hero-float {
    position: absolute;
    min-width: 102px;
    padding: 9px 11px;
    border: 1px solid rgba(191,219,254,.22);
    border-radius: 9px;
    background: rgba(7,22,43,.92);
    box-shadow: 0 8px 20px rgba(0,0,0,.2);
    z-index: 2;
}

#wpAdminDashboard .hero-float small,
#wpAdminDashboard .hero-float strong {
    display: block;
}

#wpAdminDashboard .hero-float small {
    color: #9DB8D9;
    font-size: 7px;
    letter-spacing: .8px;
    font-weight: 800;
}

#wpAdminDashboard .hero-float strong {
    color: #fff;
    font: 800 17px 'Manrope';
    margin-top: 4px;
}

#wpAdminDashboard .hero-float-one { top: 12px; left: 0; }
#wpAdminDashboard .hero-float-two { top: 42px; right: -3px; }
#wpAdminDashboard .hero-float-three { bottom: 9px; left: 22px; }

/* SECTION HEADINGS */
#wpAdminDashboard .wp-section {
    margin-top: 28px;
}

#wpAdminDashboard .section-title-row {
    display: flex;
    justify-content: space-between;
    align-items: end;
    margin-bottom: 14px;
}

#wpAdminDashboard .section-title-row h3,
#wpAdminDashboard .panel-header h3,
#wpAdminDashboard .quick-access h3 {
    color: #F0F5FF;
    font: 800 16px 'Manrope', sans-serif;
    letter-spacing: -.3px;
    margin: 5px 0 0;
}

#wpAdminDashboard .section-date {
    color: #829BB9;
    font-size: 8px;
    letter-spacing: 1px;
    font-weight: 800;
}

/* METRIC CARDS */
#wpAdminDashboard .metric-grid {
    display: grid;
    grid-template-columns: repeat(4,minmax(0,1fr));
    gap: 13px;
}

#wpAdminDashboard .metric-card {
    position: relative;
    min-width: 0;
    overflow: hidden;
    min-height: 142px;
    padding: 17px 17px 15px;
    border-radius: 12px;
    border: 1px solid rgba(148,180,220,.13);
    background: linear-gradient(145deg,#172D49,#12243B);
    box-shadow: 0 7px 20px rgba(0,0,0,.10);
    transition: .2s;
}

#wpAdminDashboard .metric-card:hover {
    transform: translateY(-3px);
    border-color: rgba(96,165,250,.35);
}

#wpAdminDashboard .metric-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

#wpAdminDashboard .metric-icon {
    width: 32px;
    height: 32px;
    display: grid;
    place-items: center;
    border-radius: 9px;
    color: #9AC8FF;
    background: rgba(59,130,246,.17);
    font-size: 17px;
}

#wpAdminDashboard .metric-tag {
    color: #819AB8;
    font-size: 7px;
    font-weight: 800;
    letter-spacing: 1px;
}

#wpAdminDashboard .metric-number {
    color: #F4F8FF;
    font: 800 29px 'Manrope';
    margin-top: 11px;
    line-height: 1;
}

#wpAdminDashboard .metric-label {
    color: #B8CBE2;
    font-size: 10px;
    margin-top: 5px;
}

#wpAdminDashboard .metric-foot {
    display: flex;
    align-items: center;
    gap: 7px;
    color: #829AB8;
    font-size: 8px;
    margin-top: 12px;
}

#wpAdminDashboard .metric-indicator {
    width: 6px;
    height: 6px;
    border-radius: 50%;
}

#wpAdminDashboard .blue-indicator { background: #60A5FA; }
#wpAdminDashboard .green-indicator { background: #34D399; }
#wpAdminDashboard .orange-indicator { background: #FBBF24; }

#wpAdminDashboard .metric-watermark {
    position: absolute;
    right: 9px;
    bottom: -18px;
    font: 800 75px 'Manrope';
    color: rgba(96,165,250,.055);
    pointer-events: none;
}

/* PANELS */
#wpAdminDashboard .analytics-grid {
    display: grid;
    grid-template-columns: minmax(0,1.5fr) minmax(270px,.85fr);
    gap: 14px;
    margin-top: 17px;
}

#wpAdminDashboard .wp-panel {
    min-width: 0;
    border: 1px solid rgba(148,180,220,.13);
    border-radius: 13px;
    background: linear-gradient(145deg,#152B46,#11243B);
    box-shadow: 0 7px 22px rgba(0,0,0,.10);
}

#wpAdminDashboard .attendance-panel,
#wpAdminDashboard .task-panel {
    padding: 20px;
}

#wpAdminDashboard .panel-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
}

#wpAdminDashboard .panel-header h3 {
    font-size: 15px;
}

#wpAdminDashboard .panel-header p {
    color: #8FA4BF;
    font-size: 9px;
    margin: 6px 0 0;
}

#wpAdminDashboard .panel-header-icon {
    width: 32px;
    height: 32px;
    display: grid;
    place-items: center;
    border-radius: 9px;
    color: #8CC2FF;
    background: rgba(59,130,246,.15);
    font-size: 16px;
}

#wpAdminDashboard .chart-legend {
    display: flex;
    gap: 17px;
    margin-top: 21px;
}

#wpAdminDashboard .chart-legend span {
    display: flex;
    align-items: center;
    gap: 6px;
    color: #9CB0C9;
    font-size: 9px;
}

#wpAdminDashboard .chart-legend i,
#wpAdminDashboard .total-dot {
    width: 7px;
    height: 7px;
    display: inline-block;
    border-radius: 50%;
}

#wpAdminDashboard .legend-present,
#wpAdminDashboard .dot-present { background: #60A5FA; }
#wpAdminDashboard .legend-late,
#wpAdminDashboard .dot-late { background: #FBBF24; }
#wpAdminDashboard .legend-absent,
#wpAdminDashboard .dot-absent { background: #A5B4FC; }
#wpAdminDashboard .dot-leave { background: #C084FC; }

#wpAdminDashboard .attendance-chart {
    height: 180px;
    margin-top: 8px;
    position: relative;
}

#wpAdminDashboard .attendance-totals {
    display: grid;
    grid-template-columns: repeat(4,minmax(0,1fr));
    gap: 7px;
    border-top: 1px solid rgba(148,180,220,.13);
    padding-top: 14px;
    margin-top: 12px;
}

#wpAdminDashboard .attendance-totals > div {
    display: flex;
    align-items: center;
    gap: 7px;
}

#wpAdminDashboard .attendance-totals strong,
#wpAdminDashboard .attendance-totals small {
    display: block;
}

#wpAdminDashboard .attendance-totals strong {
    color: #F2F7FF;
    font: 800 13px 'Manrope';
}

#wpAdminDashboard .attendance-totals small {
    color: #8FA4BF;
    font-size: 8px;
    margin-top: 2px;
}

#wpAdminDashboard .task-chart-area {
    display: flex;
    justify-content: center;
    padding: 12px 0 8px;
}

#wpAdminDashboard .task-donut {
    width: 165px;
    height: 165px;
    position: relative;
}

#wpAdminDashboard .task-donut-center {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%,-50%);
    text-align: center;
    pointer-events: none;
}

#wpAdminDashboard .task-donut-center strong,
#wpAdminDashboard .task-donut-center small {
    display: block;
}

#wpAdminDashboard .task-donut-center strong {
    color: #F5F8FF;
    font: 800 26px 'Manrope';
}

#wpAdminDashboard .task-donut-center small {
    color: #8FA4BF;
    font-size: 7px;
    letter-spacing: 1px;
    margin-top: 3px;
}

#wpAdminDashboard .task-breakdown {
    display: grid;
    gap: 10px;
    margin-top: 5px;
}

#wpAdminDashboard .task-breakdown > div {
    display: flex;
    justify-content: space-between;
    align-items: center;
    color: #A7BAD2;
    font-size: 9px;
}

#wpAdminDashboard .task-breakdown span {
    display: flex;
    align-items: center;
    gap: 8px;
}

#wpAdminDashboard .task-breakdown i {
    width: 7px;
    height: 7px;
    border-radius: 50%;
}

#wpAdminDashboard .task-breakdown strong {
    color: #F0F5FF;
    font-size: 10px;
}

#wpAdminDashboard .break-pending { background: #64748B; }
#wpAdminDashboard .break-progress { background: #60A5FA; }
#wpAdminDashboard .break-complete { background: #2563EB; }
#wpAdminDashboard .break-hold { background: #FBBF24; }

/* TABLE */
#wpAdminDashboard .task-list-panel {
    margin-top: 15px;
    padding: 20px 20px 7px;
}

#wpAdminDashboard .panel-link {
    color: #83B9F5;
    text-decoration: none;
    font-size: 9px;
    font-weight: 800;
    white-space: nowrap;
}

#wpAdminDashboard .panel-link:hover {
    color: #fff;
}

#wpAdminDashboard .wp-table-wrap {
    width: 100%;
    overflow-x: auto;
    margin-top: 17px;
}

#wpAdminDashboard .wp-table {
    width: 100%;
    min-width: 650px;
    border-collapse: collapse;
}

#wpAdminDashboard .wp-table th {
    background: rgba(7,22,43,.38);
    color: #819AB8;
    text-align: left;
    padding: 12px 11px;
    font-size: 7px;
    letter-spacing: 1px;
    font-weight: 800;
}

#wpAdminDashboard .wp-table td {
    padding: 12px 11px;
    border-bottom: 1px solid rgba(148,180,220,.10);
    color: #A8BBD3;
    font-size: 9px;
}

#wpAdminDashboard .wp-table tbody tr:last-child td {
    border-bottom: none;
}

#wpAdminDashboard .table-task-name {
    display: flex;
    align-items: center;
    gap: 9px;
}

#wpAdminDashboard .table-task-name strong {
    color: #E4EDFA;
    font-size: 9px;
}

#wpAdminDashboard .table-task-icon {
    display: grid;
    place-items: center;
    width: 27px;
    height: 27px;
    background: rgba(59,130,246,.15);
    color: #8CC2FF;
    border-radius: 7px;
}

#wpAdminDashboard .priority-pill,
#wpAdminDashboard .status-pill {
    display: inline-block;
    border-radius: 20px;
    padding: 5px 8px;
    font-size: 7px;
    font-weight: 800;
    white-space: nowrap;
}

#wpAdminDashboard .priority-low { background: rgba(148,163,184,.14); color: #B6C3D4; }
#wpAdminDashboard .priority-medium { background: rgba(96,165,250,.14); color: #93C5FD; }
#wpAdminDashboard .priority-high { background: rgba(249,115,22,.14); color: #FDBA74; }
#wpAdminDashboard .priority-urgent { background: rgba(239,68,68,.14); color: #FCA5A5; }

#wpAdminDashboard .status-pending { background: rgba(148,163,184,.14); color: #CBD5E1; }
#wpAdminDashboard .status-in-progress { background: rgba(96,165,250,.14); color: #93C5FD; }
#wpAdminDashboard .status-completed { background: rgba(52,211,153,.13); color: #6EE7B7; }
#wpAdminDashboard .status-on-hold { background: rgba(251,191,36,.13); color: #FCD34D; }
#wpAdminDashboard .status-cancelled { background: rgba(248,113,113,.13); color: #FCA5A5; }

#wpAdminDashboard .overdue-date {
    color: #FCA5A5;
    font-weight: 800;
}

#wpAdminDashboard .overdue-note {
    display: block;
    color: #FCA5A5;
    font-size: 7px;
    margin-top: 3px;
}

/* LOWER PANELS */
#wpAdminDashboard .lower-grid {
    display: grid;
    grid-template-columns: minmax(0,1.2fr) minmax(0,.8fr);
    gap: 14px;
    margin-top: 15px;
}

#wpAdminDashboard .lower-panel {
    padding: 20px;
}

#wpAdminDashboard .activity-list,
#wpAdminDashboard .employee-list {
    margin-top: 12px;
}

#wpAdminDashboard .activity-row,
#wpAdminDashboard .employee-row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 11px 0;
    border-bottom: 1px solid rgba(148,180,220,.10);
}

#wpAdminDashboard .activity-row:last-child,
#wpAdminDashboard .employee-row:last-child {
    border-bottom: none;
}

#wpAdminDashboard .activity-avatar,
#wpAdminDashboard .employee-avatar {
    flex-shrink: 0;
    width: 33px;
    height: 33px;
    display: grid;
    place-items: center;
    border-radius: 10px;
    background: linear-gradient(145deg,#174A94,#60A5FA);
    color: #fff;
    font-weight: 800;
    font-size: 11px;
}

#wpAdminDashboard .activity-content,
#wpAdminDashboard .employee-info {
    min-width: 0;
    flex: 1;
}

#wpAdminDashboard .activity-content strong,
#wpAdminDashboard .activity-content span,
#wpAdminDashboard .activity-content small,
#wpAdminDashboard .employee-info strong,
#wpAdminDashboard .employee-info small {
    display: block;
}

#wpAdminDashboard .activity-content strong,
#wpAdminDashboard .employee-info strong {
    color: #E7F0FC;
    font-size: 9px;
}

#wpAdminDashboard .activity-content span {
    color: #A5B8D0;
    font-size: 9px;
    margin-top: 3px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

#wpAdminDashboard .activity-content small,
#wpAdminDashboard .employee-info small {
    color: #7F96B3;
    font-size: 8px;
    margin-top: 4px;
}

#wpAdminDashboard .activity-state {
    color: #93C5FD;
    background: rgba(59,130,246,.13);
    padding: 5px 7px;
    border-radius: 20px;
    font-size: 7px;
    white-space: nowrap;
}

#wpAdminDashboard .employee-department {
    max-width: 100px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    color: #9CB3D0;
    background: rgba(148,180,220,.10);
    border-radius: 6px;
    padding: 5px 7px;
    font-size: 7px;
}

/* EMPTY STATES */
#wpAdminDashboard .wp-empty {
    min-height: 135px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    gap: 7px;
    text-align: center;
    color: #91A7C2;
}

#wpAdminDashboard .wp-empty > span {
    width: 34px;
    height: 34px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: rgba(59,130,246,.16);
    color: #93C5FD;
    font-size: 17px;
}

#wpAdminDashboard .wp-empty strong {
    color: #DCE8F7;
    font-size: 10px;
}

#wpAdminDashboard .wp-empty small {
    color: #849AB5;
    font-size: 8px;
}

#wpAdminDashboard .wp-empty.compact {
    min-height: 110px;
}

/* QUICK ACCESS */
#wpAdminDashboard .quick-access {
    display: grid;
    grid-template-columns: 1.2fr repeat(4,minmax(0,1fr));
    align-items: center;
    gap: 9px;
    margin-top: 15px;
    padding: 16px;
    border: 1px solid rgba(148,180,220,.13);
    border-radius: 12px;
    background: linear-gradient(110deg,#0B1930,#14345C);
}

#wpAdminDashboard .quick-access h3 {
    font-size: 13px;
}

#wpAdminDashboard .quick-access a {
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
    padding: 10px 9px;
    border-radius: 8px;
    border: 1px solid rgba(148,180,220,.15);
    color: #C7D9EF;
    text-decoration: none;
    font-size: 8px;
    font-weight: 700;
    transition: .2s;
}

#wpAdminDashboard .quick-access a:hover {
    background: rgba(96,165,250,.13);
    border-color: rgba(96,165,250,.35);
}

#wpAdminDashboard .quick-access a > span {
    color: #8CC2FF;
    font-size: 15px;
}

#wpAdminDashboard .quick-access a b {
    margin-left: auto;
    color: #83B9F5;
}

#wpAdminDashboard .wp-footer {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 18px 2px 0;
    color: #7188A5;
    font-size: 8px;
    letter-spacing: .4px;
}

/* RESPONSIVE */
@media(max-width: 1350px) {
    #wpAdminDashboard .wp-dashboard {
        padding-left: 22px;
        padding-right: 22px;
    }

    #wpAdminDashboard .hero-side {
        right: 1%;
        opacity: .8;
    }

    #wpAdminDashboard .hero-main {
        max-width: 490px;
    }

    #wpAdminDashboard .metric-grid {
        gap: 9px;
    }

    #wpAdminDashboard .metric-card {
        padding: 14px 12px;
    }
}

@media(max-width: 1100px) {
    #wpAdminDashboard .hero-side {
        opacity: .3;
        right: -55px;
    }

    #wpAdminDashboard .analytics-grid {
        grid-template-columns: 1fr;
    }

    #wpAdminDashboard .quick-access {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }

    #wpAdminDashboard .quick-access-heading {
        grid-column: 1 / -1;
    }
}

@media(max-width: 900px) {
    #wpAdminDashboard {
        width: calc(100% - 78px);
        margin-left: 78px;
    }

    #wpAdminDashboard .wp-dashboard {
        padding: 20px 16px;
    }

    #wpAdminDashboard .lower-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 650px) {
    #wpAdminDashboard {
        width: 100%;
        margin-left: 0;
    }

    #wpAdminDashboard .wp-topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    #wpAdminDashboard .topbar-right {
        width: 100%;
        justify-content: space-between;
        gap: 8px;
    }

    #wpAdminDashboard .topbar-date {
        font-size: 8px;
        padding: 9px;
    }

    #wpAdminDashboard .topbar-user strong {
        font-size: 9px;
    }

    #wpAdminDashboard .wp-hero {
        padding: 25px 20px;
        min-height: 255px;
    }

    #wpAdminDashboard .hero-main h2 {
        font-size: 27px;
    }

    #wpAdminDashboard .hero-main p {
        max-width: 100%;
    }

    #wpAdminDashboard .hero-side {
        display: none;
    }

    #wpAdminDashboard .metric-grid {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }

    #wpAdminDashboard .section-title-row {
        align-items: flex-start;
        flex-direction: column;
        gap: 7px;
    }

    #wpAdminDashboard .attendance-totals {
        grid-template-columns: repeat(2,1fr);
        row-gap: 12px;
    }

    #wpAdminDashboard .quick-access {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }

    #wpAdminDashboard .wp-footer {
        flex-direction: column;
    }

    #wpAdminDashboard .activity-state {
        display: none;
    }
}

@media(max-width: 380px) {
    #wpAdminDashboard .wp-dashboard {
        padding: 15px 10px;
    }

    #wpAdminDashboard .metric-card {
        padding: 12px 10px;
    }

    #wpAdminDashboard .metric-number {
        font-size: 24px;
    }
}
</style>
