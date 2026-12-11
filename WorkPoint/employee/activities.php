
<?php
require_once __DIR__ . '/../includes/config.php';
requireEmployee();

$conn = db();
$userId = (int) currentUserId();
$user = currentUser();

date_default_timezone_set('Asia/Manila');

$employeeName = $user['name'] ?? 'Employee';

function employeeActivityEscape($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function employeeActivityDate($value): string {
    return empty($value) ? '—' : date('M d, Y', strtotime($value));
}

function employeeActivityTime($value): string {
    return empty($value) ? '—' : date('h:i A', strtotime($value));
}

function employeeActivityDateTime($value): string {
    return empty($value) ? '—' : date('M d, Y · h:i A', strtotime($value));
}

function employeeActivityCategory($module, $action, $description): string {
    $text = strtolower($module . ' ' . $action . ' ' . $description);

    if (strpos($text, 'login') !== false || strpos($text, 'logged in') !== false) return 'login';
    if (strpos($text, 'logout') !== false || strpos($text, 'logged out') !== false) return 'logout';
    if (strpos($text, 'attendance') !== false || strpos($text, 'time in') !== false || strpos($text, 'time out') !== false) return 'attendance';
    if (strpos($text, 'task') !== false) return 'task';
    if (strpos($text, 'leave') !== false) return 'leave';
    if (strpos($text, 'profile') !== false || strpos($text, 'password') !== false || strpos($text, 'account') !== false) return 'account';
    if (strpos($text, 'update') !== false || strpos($text, 'edit') !== false) return 'update';

    return 'general';
}

function employeeActivityIcon($category): string {
    $icons = [
        'login' => 'fa-right-to-bracket',
        'logout' => 'fa-right-from-bracket',
        'attendance' => 'fa-clock',
        'task' => 'fa-list-check',
        'account' => 'fa-user-gear',
        'leave' => 'fa-calendar-minus',
        'update' => 'fa-pen-to-square',
        'general' => 'fa-bolt'
    ];

    return $icons[$category] ?? 'fa-bolt';
}

function employeeActivityPageUrl($pageNumber): string {
    $params = $_GET;
    $params['page'] = $pageNumber;
    return '?' . http_build_query($params);
}

/* FILTER INPUTS */

$search = trim($_GET['search'] ?? '');
$filter = trim($_GET['filter'] ?? 'all');
$dateFrom = trim($_GET['from'] ?? '');
$dateTo = trim($_GET['to'] ?? '');

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;

$allowedFilters = [
    'all', 'login', 'logout', 'attendance',
    'task', 'account', 'leave', 'update', 'general'
];

if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'all';
}

if ($dateFrom !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $dateFrom = '';
}

if ($dateTo !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $dateTo = '';
}

if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    $temp = $dateFrom;
    $dateFrom = $dateTo;
    $dateTo = $temp;
}

/* ACTIVITY LOG DATA */

$activityRows = [];
$totalActivities = 0;
$totalAllActivities = 0;
$todayActivities = 0;
$weekActivities = 0;
$monthActivities = 0;
$totalPages = 1;
$firstRecord = 0;
$lastRecord = 0;
$activityError = '';

/*
 * Exact columns based on includes/config.php:
 * activity_logs:
 * id, user_id, action, module, description,
 * ip_address, created_at
 */

try {

    /* SUMMARY CARDS */

    $statsStmt = $conn->prepare("
        SELECT
            COUNT(*) AS total,
            COALESCE(SUM(DATE(created_at) = CURDATE()), 0) AS today_total,
            COALESCE(SUM(YEARWEEK(created_at, 1) = YEARWEEK(CURDATE(), 1)), 0) AS week_total,
            COALESCE(SUM(MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())), 0) AS month_total
        FROM activity_logs
        WHERE user_id = ?
    ");

    $statsStmt->bind_param('i', $userId);
    $statsStmt->execute();

    $stats = $statsStmt->get_result()->fetch_assoc();

    $totalAllActivities = (int)($stats['total'] ?? 0);
    $todayActivities = (int)($stats['today_total'] ?? 0);
    $weekActivities = (int)($stats['week_total'] ?? 0);
    $monthActivities = (int)($stats['month_total'] ?? 0);

    $statsStmt->close();

    /* BUILD FILTER CONDITIONS */

    $where = ["user_id = ?"];
    $types = 'i';
    $params = [$userId];

    if ($search !== '') {
        $where[] = "(
            action LIKE ?
            OR module LIKE ?
            OR description LIKE ?
        )";

        $keyword = '%' . $search . '%';

        $types .= 'sss';
        $params[] = $keyword;
        $params[] = $keyword;
        $params[] = $keyword;
    }

    if ($dateFrom !== '') {
        $where[] = "DATE(created_at) >= ?";
        $types .= 's';
        $params[] = $dateFrom;
    }

    if ($dateTo !== '') {
        $where[] = "DATE(created_at) <= ?";
        $types .= 's';
        $params[] = $dateTo;
    }

    if ($filter !== 'all') {

        $categoryRules = [
            'login' => "(LOWER(action) LIKE '%login%' OR LOWER(description) LIKE '%login%')",
            'logout' => "(LOWER(action) LIKE '%logout%' OR LOWER(description) LIKE '%logout%')",
            'attendance' => "(LOWER(module) LIKE '%attendance%' OR LOWER(action) LIKE '%time in%' OR LOWER(action) LIKE '%time out%' OR LOWER(description) LIKE '%attendance%')",
            'task' => "(LOWER(module) LIKE '%task%' OR LOWER(action) LIKE '%task%' OR LOWER(description) LIKE '%task%')",
            'account' => "(LOWER(module) LIKE '%profile%' OR LOWER(module) LIKE '%account%' OR LOWER(action) LIKE '%profile%' OR LOWER(action) LIKE '%password%')",
            'leave' => "(LOWER(module) LIKE '%leave%' OR LOWER(action) LIKE '%leave%' OR LOWER(description) LIKE '%leave%')",
            'update' => "(LOWER(action) LIKE '%update%' OR LOWER(action) LIKE '%edit%' OR LOWER(description) LIKE '%update%' OR LOWER(description) LIKE '%edit%')",
            'general' => "(
                LOWER(module) NOT LIKE '%attendance%'
                AND LOWER(module) NOT LIKE '%task%'
                AND LOWER(module) NOT LIKE '%leave%'
                AND LOWER(module) NOT LIKE '%profile%'
                AND LOWER(module) NOT LIKE '%account%'
                AND LOWER(action) NOT LIKE '%login%'
                AND LOWER(action) NOT LIKE '%logout%'
                AND LOWER(action) NOT LIKE '%time in%'
                AND LOWER(action) NOT LIKE '%time out%'
                AND LOWER(action) NOT LIKE '%task%'
                AND LOWER(action) NOT LIKE '%leave%'
                AND LOWER(action) NOT LIKE '%profile%'
                AND LOWER(action) NOT LIKE '%password%'
            )"
        ];

        if (isset($categoryRules[$filter])) {
            $where[] = $categoryRules[$filter];
        }
    }

    $whereSQL = implode(' AND ', $where);

    /* COUNT FILTERED RECORDS */

    $countStmt = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM activity_logs
        WHERE $whereSQL
    ");

    $countValues = [$types];

    foreach ($params as $key => $value) {
        $countValues[] = &$params[$key];
    }

    call_user_func_array(
        [$countStmt, 'bind_param'],
        $countValues
    );

    $countStmt->execute();

    $totalActivities = (int)(
        $countStmt->get_result()->fetch_assoc()['total'] ?? 0
    );

    $countStmt->close();

    /* PAGINATION */

    $totalPages = max(1, (int)ceil($totalActivities / $perPage));

    if ($page > $totalPages) {
        $page = $totalPages;
    }

    $offset = ($page - 1) * $perPage;

    $firstRecord = $totalActivities > 0 ? $offset + 1 : 0;
    $lastRecord = min($offset + $perPage, $totalActivities);

    /* GET ACTIVITY RECORDS */

    $selectSQL = "
        SELECT
            id,
            action,
            module,
            description,
            created_at
        FROM activity_logs
        WHERE $whereSQL
        ORDER BY created_at DESC, id DESC
        LIMIT ? OFFSET ?
    ";

    $selectStmt = $conn->prepare($selectSQL);

    $selectTypes = $types . 'ii';
    $selectParams = $params;
    $selectParams[] = $perPage;
    $selectParams[] = $offset;

    $bindValues = [$selectTypes];

    foreach ($selectParams as $key => $value) {
        $bindValues[] = &$selectParams[$key];
    }

    call_user_func_array(
        [$selectStmt, 'bind_param'],
        $bindValues
    );

    $selectStmt->execute();

    $result = $selectStmt->get_result();

    $activityRows = $result
        ? $result->fetch_all(MYSQLI_ASSOC)
        : [];

    $selectStmt->close();

} catch (mysqli_sql_exception $e) {

    error_log('WorkPoint activities page: ' . $e->getMessage());
    $activityError = 'Unable to load activity records. Please check the activity_logs table.';
}

require_once __DIR__ . '/../includes/sidebar.php';
?>

<main id="wpEmployeeActivities">
<div class="employee-activities-page">

    <header class="activities-topbar">
        <div>
            <div class="activities-breadcrumb">MY WORKSPACE <span>/</span> ACTIVITIES</div>
            <h1>My Activities</h1>
            <p>Monitor and review your recent activities and account history.</p>
        </div>

        <div class="activities-profile">
            <div class="activities-date">
                <i class="fa-regular fa-calendar"></i>
                <?= date('F d, Y') ?>
            </div>

            <div class="activities-avatar">
                <?= employeeActivityEscape(strtoupper(substr($employeeName, 0, 1))) ?>
            </div>

            <div>
                <strong><?= employeeActivityEscape($employeeName) ?></strong>
                <small>Employee</small>
            </div>
        </div>
    </header>

    <section class="activities-hero">
        <div class="activities-hero-content">
            <div class="activities-eyebrow"><span></span> EMPLOYEE ACTIVITY MONITOR</div>
            <h2>Every action<br>leaves a record.</h2>
            <p>
                Keep track of your activities in WorkPoint.
                Review your attendance actions, account activities,
                and other recorded transactions in one place.
            </p>
            <div class="activities-hero-date">
                <i class="fa-regular fa-clock"></i>
                <?= date('l, F d, Y') ?>
            </div>
        </div>

        <div class="activities-hero-visual">
            <div class="activities-ring ring-one"></div>
            <div class="activities-ring ring-two"></div>
            <div class="activities-ring ring-three"></div>
            <div class="activities-center">
                <i class="fa-solid fa-clock-rotate-left"></i>
                <strong>ACTIVITY</strong>
                <span>TRACKER</span>
            </div>
            <div class="activities-dot"></div>
        </div>
    </section>

    <section class="activities-stat-grid">

        <article class="activities-stat-card">
            <div class="activities-stat-heading">
                <span>TOTAL ACTIVITIES</span>
                <div class="activities-stat-icon blue"><i class="fa-solid fa-list-check"></i></div>
            </div>
            <strong><?= number_format($totalAllActivities) ?></strong>
            <small>All recorded activities</small>
        </article>

        <article class="activities-stat-card">
            <div class="activities-stat-heading">
                <span>TODAY</span>
                <div class="activities-stat-icon green"><i class="fa-solid fa-calendar-day"></i></div>
            </div>
            <strong><?= number_format($todayActivities) ?></strong>
            <small>Activities recorded today</small>
        </article>

        <article class="activities-stat-card">
            <div class="activities-stat-heading">
                <span>THIS WEEK</span>
                <div class="activities-stat-icon purple"><i class="fa-solid fa-calendar-week"></i></div>
            </div>
            <strong><?= number_format($weekActivities) ?></strong>
            <small>Activities this week</small>
        </article>

        <article class="activities-stat-card">
            <div class="activities-stat-heading">
                <span>THIS MONTH</span>
                <div class="activities-stat-icon orange"><i class="fa-solid fa-calendar-check"></i></div>
            </div>
            <strong><?= number_format($monthActivities) ?></strong>
            <small>Activities this month</small>
        </article>

    </section>

    <section class="activities-history-panel">

        <div class="activities-history-heading">
            <div>
                <div class="activities-section-kicker">PERSONAL ACTIVITY RECORDS</div>
                <h3>Activity history</h3>
                <p>View and search your recorded activities.</p>
            </div>

            <div class="activities-total-badge">
                <?= number_format($totalActivities) ?> RECORDS
            </div>
        </div>

        <form method="GET" class="activities-filter-form">

            <div class="activities-search">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input
                    type="text"
                    name="search"
                    placeholder="Search activities..."
                    value="<?= employeeActivityEscape($search) ?>"
                >
            </div>

            <select name="filter">
                <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>All Activities</option>
                <option value="login" <?= $filter === 'login' ? 'selected' : '' ?>>Login</option>
                <option value="logout" <?= $filter === 'logout' ? 'selected' : '' ?>>Logout</option>
                <option value="attendance" <?= $filter === 'attendance' ? 'selected' : '' ?>>Attendance</option>
                <option value="task" <?= $filter === 'task' ? 'selected' : '' ?>>Tasks</option>
                <option value="account" <?= $filter === 'account' ? 'selected' : '' ?>>Account</option>
                <option value="leave" <?= $filter === 'leave' ? 'selected' : '' ?>>Leave</option>
                <option value="update" <?= $filter === 'update' ? 'selected' : '' ?>>Updates</option>
                <option value="general" <?= $filter === 'general' ? 'selected' : '' ?>>General</option>
            </select>

            <div class="activities-date-filter">
                <input type="date" name="from" value="<?= employeeActivityEscape($dateFrom) ?>" title="Start date">
                <span>TO</span>
                <input type="date" name="to" value="<?= employeeActivityEscape($dateTo) ?>" title="End date">
            </div>

            <button type="submit" class="activities-search-btn">
                <i class="fa-solid fa-filter"></i> Apply
            </button>

            <a href="activities.php" class="activities-reset-btn">
                <i class="fa-solid fa-rotate-left"></i> Reset
            </a>

        </form>

        <div class="activities-table-wrap">
            <table class="activities-table">
                <thead>
                    <tr>
                        <th>ACTIVITY</th>
                        <th>CATEGORY</th>
                        <th>DATE</th>
                        <th>TIME</th>
                        <th>REFERENCE</th>
                    </tr>
                </thead>

                <tbody>
                <?php if (!empty($activityRows)): ?>

                    <?php foreach ($activityRows as $row): ?>

                        <?php
                            $action = $row['action'] ?? 'Activity recorded';
                            $module = $row['module'] ?? 'General';
                            $description = $row['description'] ?? '';
                            $category = employeeActivityCategory($module, $action, $description);

                            $categoryClass = [
                                'login' => 'activity-blue',
                                'logout' => 'activity-orange',
                                'attendance' => 'activity-green',
                                'task' => 'activity-purple',
                                'account' => 'activity-cyan',
                                'leave' => 'activity-yellow',
                                'update' => 'activity-blue',
                                'general' => 'activity-gray'
                            ][$category] ?? 'activity-gray';
                        ?>

                        <tr>
                            <td>
                                <div class="activities-description-cell">
                                    <div class="activities-row-icon <?= $categoryClass ?>">
                                        <i class="fa-solid <?= employeeActivityIcon($category) ?>"></i>
                                    </div>
                                    <div>
                                        <strong><?= employeeActivityEscape($action) ?></strong>
                                        <small>
                                            <?= employeeActivityEscape($description !== '' ? $description : $module) ?>
                                        </small>
                                    </div>
                                </div>
                            </td>

                            <td>
                                <span class="activities-category <?= $categoryClass ?>">
                                    <?= employeeActivityEscape($module) ?>
                                </span>
                            </td>

                            <td>
                                <strong class="activities-date-text">
                                    <?= employeeActivityDate($row['created_at']) ?>
                                </strong>
                            </td>

                            <td>
                                <span class="activities-time-text">
                                    <?= employeeActivityTime($row['created_at']) ?>
                                </span>
                            </td>

                            <td>
                                <span class="activities-reference">
                                    ACT-<?= str_pad((string)$row['id'], 5, '0', STR_PAD_LEFT) ?>
                                </span>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5" class="activities-empty">
                            <div class="activities-empty-icon">
                                <i class="fa-regular fa-folder-open"></i>
                            </div>
                            <strong><?= $activityError ? 'Activity records unavailable' : 'No activities found' ?></strong>
                            <span>
                                <?= employeeActivityEscape($activityError ?: 'Try changing your search or filter.') ?>
                            </span>
                        </td>
                    </tr>

                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="activities-table-footer">
            <div>
                Showing <strong><?= $firstRecord ?></strong>
                to <strong><?= $lastRecord ?></strong>
                of <strong><?= number_format($totalActivities) ?></strong> records
            </div>
            <div>WORKPOINT · ACTIVITY HISTORY</div>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="activities-pagination">

                <?php if ($page > 1): ?>
                    <a href="<?= employeeActivityEscape(employeeActivityPageUrl($page - 1)) ?>" class="activities-page-btn">
                        <i class="fa-solid fa-chevron-left"></i> Previous
                    </a>
                <?php else: ?>
                    <span class="activities-page-btn disabled">Previous</span>
                <?php endif; ?>

                <div class="activities-page-numbers">
                    <?php
                        $startPage = max(1, $page - 2);
                        $endPage = min($totalPages, $page + 2);
                    ?>

                    <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                        <a
                            href="<?= employeeActivityEscape(employeeActivityPageUrl($i)) ?>"
                            class="<?= $i === $page ? 'active' : '' ?>"
                        ><?= $i ?></a>
                    <?php endfor; ?>
                </div>

                <?php if ($page < $totalPages): ?>
                    <a href="<?= employeeActivityEscape(employeeActivityPageUrl($page + 1)) ?>" class="activities-page-btn">
                        Next <i class="fa-solid fa-chevron-right"></i>
                    </a>
                <?php else: ?>
                    <span class="activities-page-btn disabled">Next</span>
                <?php endif; ?>

            </div>
        <?php endif; ?>

    </section>

    <section class="activities-timeline-panel">

        <div class="activities-timeline-heading">
            <div>
                <div class="activities-section-kicker">ACTIVITY OVERVIEW</div>
                <h3>Recent activity timeline</h3>
                <p>Your latest recorded actions in chronological order.</p>
            </div>

            <span class="activities-live-label"><i></i> ACTIVITY LOG</span>
        </div>

        <?php if (!empty($activityRows)): ?>

            <div class="activities-timeline">

                <?php foreach (array_slice($activityRows, 0, 5) as $row): ?>

                    <?php
                        $action = $row['action'] ?? 'Activity recorded';
                        $module = $row['module'] ?? 'General';
                        $description = $row['description'] ?? '';
                        $category = employeeActivityCategory($module, $action, $description);

                        $categoryClass = [
                            'login' => 'activity-blue',
                            'logout' => 'activity-orange',
                            'attendance' => 'activity-green',
                            'task' => 'activity-purple',
                            'account' => 'activity-cyan',
                            'leave' => 'activity-yellow',
                            'update' => 'activity-blue',
                            'general' => 'activity-gray'
                        ][$category] ?? 'activity-gray';
                    ?>

                    <div class="activities-timeline-item">
                        <div class="activities-timeline-icon <?= $categoryClass ?>">
                            <i class="fa-solid <?= employeeActivityIcon($category) ?>"></i>
                        </div>

                        <div class="activities-timeline-content">
                            <strong><?= employeeActivityEscape($action) ?></strong>
                            <small>
                                <?= employeeActivityDateTime($row['created_at']) ?>
                                <?php if ($description !== ''): ?>
                                    · <?= employeeActivityEscape($description) ?>
                                <?php endif; ?>
                            </small>
                        </div>

                        <span class="activities-timeline-tag">
                            <?= employeeActivityEscape($module) ?>
                        </span>
                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="activities-timeline-empty">
                No recent activity to display.
            </div>

        <?php endif; ?>

    </section>

    <footer class="activities-footer">
        <span>© <?= date('Y') ?> WORKPOINT · WORK-FROM-HOME MONITORING SYSTEM</span>
        <span>My Activities</span>
    </footer>

</div>
</main>

<style>
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap');

html, body {
    margin: 0 !important;
    padding: 0 !important;
    min-height: 100%;
    background: #101E33 !important;
}

body { overflow-x: hidden; }

#wpEmployeeActivities {
    width: calc(100% - 270px);
    margin-left: 270px;
    min-height: 100vh;
    overflow-x: hidden;
    color: #EAF2FF;
    background: #101E33;
    font-family: 'DM Sans', sans-serif;
    box-sizing: border-box;
}

#wpEmployeeActivities *,
#wpEmployeeActivities *::before,
#wpEmployeeActivities *::after {
    box-sizing: border-box;
}

#wpEmployeeActivities .employee-activities-page {
    width: 100%;
    padding: 34px 38px 22px;
}

#wpEmployeeActivities .activities-topbar,
#wpEmployeeActivities .activities-history-heading,
#wpEmployeeActivities .activities-timeline-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
}

#wpEmployeeActivities .activities-topbar { margin-bottom: 23px; }

#wpEmployeeActivities .activities-breadcrumb,
#wpEmployeeActivities .activities-section-kicker {
    color: #8EACD1;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.5px;
}

#wpEmployeeActivities .activities-breadcrumb span {
    color: #60A5FA;
    margin: 0 6px;
}

#wpEmployeeActivities .activities-topbar h1 {
    margin: 7px 0 4px;
    color: #F4F8FF;
    font: 800 25px 'Manrope';
}

#wpEmployeeActivities .activities-topbar p,
#wpEmployeeActivities .activities-history-heading p,
#wpEmployeeActivities .activities-timeline-heading p {
    margin: 0;
    color: #91A4BE;
    font-size: 10px;
}

#wpEmployeeActivities .activities-profile {
    display: flex;
    align-items: center;
    gap: 10px;
}

#wpEmployeeActivities .activities-date {
    padding: 10px 12px;
    border: 1px solid rgba(148,180,220,.18);
    border-radius: 8px;
    background: #142944;
    color: #C9D9EF;
    font-size: 9px;
    white-space: nowrap;
}

#wpEmployeeActivities .activities-date i { color: #60A5FA; margin-right: 6px; }

#wpEmployeeActivities .activities-avatar {
    width: 36px;
    height: 36px;
    display: grid;
    place-items: center;
    border-radius: 10px;
    background: linear-gradient(145deg,#2563EB,#60A5FA);
    color: white;
    font-weight: 800;
}

#wpEmployeeActivities .activities-profile strong,
#wpEmployeeActivities .activities-profile small { display: block; }

#wpEmployeeActivities .activities-profile strong { color: #F1F6FF; font-size: 10px; }
#wpEmployeeActivities .activities-profile small { color: #8DA4C1; font-size: 8px; margin-top: 4px; }

#wpEmployeeActivities .activities-hero {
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

#wpEmployeeActivities .activities-hero-content { position: relative; z-index: 2; max-width: 490px; }

#wpEmployeeActivities .activities-eyebrow {
    color: #A9CCF6;
    font-size: 8px;
    font-weight: 800;
    letter-spacing: 1.5px;
}

#wpEmployeeActivities .activities-eyebrow span {
    display: inline-block;
    width: 7px;
    height: 7px;
    margin-right: 8px;
    border-radius: 50%;
    background: #60A5FA;
    box-shadow: 0 0 0 5px rgba(96,165,250,.13);
}

#wpEmployeeActivities .activities-hero h2 {
    margin: 14px 0 8px;
    color: white;
    font: 800 28px/1.16 'Manrope';
}

#wpEmployeeActivities .activities-hero p {
    max-width: 420px;
    color: #BDD0E8;
    font-size: 10px;
    line-height: 1.8;
}

#wpEmployeeActivities .activities-hero-date {
    margin-top: 13px;
    color: #8FC2FF;
    font-size: 9px;
    font-weight: 700;
}

#wpEmployeeActivities .activities-hero-visual {
    position: absolute;
    right: 9%;
    top: 50%;
    width: 230px;
    height: 190px;
    transform: translateY(-50%);
}

#wpEmployeeActivities .activities-ring {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%,-50%);
    border: 1px solid rgba(191,219,254,.2);
    border-radius: 50%;
}

#wpEmployeeActivities .ring-one { width: 90px; height: 90px; }
#wpEmployeeActivities .ring-two { width: 145px; height: 145px; }
#wpEmployeeActivities .ring-three { width: 195px; height: 195px; }

#wpEmployeeActivities .activities-center {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%,-50%);
    width: 105px;
    height: 105px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    border: 1px solid rgba(255,255,255,.24);
    border-radius: 24px;
    background: rgba(255,255,255,.12);
}

#wpEmployeeActivities .activities-center i { color: #93C5FD; font-size: 20px; margin-bottom: 7px; }
#wpEmployeeActivities .activities-center strong { color: white; font: 800 12px 'Manrope'; }
#wpEmployeeActivities .activities-center span { color: #C4DAF5; font-size: 7px; letter-spacing: 1px; margin-top: 4px; }

#wpEmployeeActivities .activities-dot {
    position: absolute;
    right: 23px;
    top: 25px;
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: #60A5FA;
    box-shadow: 0 0 0 6px rgba(96,165,250,.15);
}

#wpEmployeeActivities .activities-stat-grid {
    display: grid;
    grid-template-columns: repeat(4,minmax(0,1fr));
    gap: 11px;
    margin-top: 17px;
}

#wpEmployeeActivities .activities-stat-card,
#wpEmployeeActivities .activities-history-panel,
#wpEmployeeActivities .activities-timeline-panel {
    min-width: 0;
    border: 1px solid rgba(148,180,220,.13);
    border-radius: 11px;
    background: linear-gradient(145deg,#152B46,#11243B);
}

#wpEmployeeActivities .activities-stat-card { padding: 15px; }

#wpEmployeeActivities .activities-stat-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    color: #819AB8;
    font-size: 7px;
    font-weight: 800;
    letter-spacing: .8px;
}

#wpEmployeeActivities .activities-stat-icon {
    width: 29px;
    height: 29px;
    display: grid;
    place-items: center;
    border-radius: 8px;
}

#wpEmployeeActivities .activities-stat-icon.blue { color: #93C5FD; background: rgba(59,130,246,.17); }
#wpEmployeeActivities .activities-stat-icon.green { color: #6EE7B7; background: rgba(52,211,153,.13); }
#wpEmployeeActivities .activities-stat-icon.purple { color: #C4B5FD; background: rgba(167,139,250,.13); }
#wpEmployeeActivities .activities-stat-icon.orange { color: #FCD34D; background: rgba(251,191,36,.13); }

#wpEmployeeActivities .activities-stat-card > strong {
    display: block;
    margin-top: 10px;
    color: #F4F8FF;
    font: 800 25px 'Manrope';
}

#wpEmployeeActivities .activities-stat-card > small {
    display: block;
    margin-top: 4px;
    color: #829AB8;
    font-size: 8px;
}

#wpEmployeeActivities .activities-history-panel,
#wpEmployeeActivities .activities-timeline-panel {
    margin-top: 17px;
    padding: 19px;
    border-radius: 12px;
}

#wpEmployeeActivities .activities-history-heading h3,
#wpEmployeeActivities .activities-timeline-heading h3 {
    margin: 5px 0;
    color: #F0F5FF;
    font: 800 15px 'Manrope';
}

#wpEmployeeActivities .activities-total-badge {
    padding: 8px 10px;
    border: 1px solid rgba(96,165,250,.2);
    border-radius: 7px;
    background: rgba(59,130,246,.1);
    color: #A9CCF6;
    font-size: 7px;
    font-weight: 800;
    white-space: nowrap;
}

#wpEmployeeActivities .activities-filter-form {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 9px;
    margin-top: 17px;
    padding: 12px;
    border: 1px solid rgba(148,180,220,.1);
    border-radius: 9px;
    background: rgba(7,22,43,.3);
}

#wpEmployeeActivities .activities-search { position: relative; flex: 1 1 170px; }

#wpEmployeeActivities .activities-search i {
    position: absolute;
    left: 11px;
    top: 50%;
    transform: translateY(-50%);
    color: #7E9ABD;
    font-size: 10px;
}

#wpEmployeeActivities .activities-search input,
#wpEmployeeActivities .activities-filter-form select,
#wpEmployeeActivities .activities-date-filter input {
    height: 35px;
    border: 1px solid rgba(148,180,220,.15);
    border-radius: 6px;
    outline: none;
    background: #10243C;
    color: #C9D9EF;
    font: 9px 'DM Sans';
}

#wpEmployeeActivities .activities-search input {
    width: 100%;
    padding: 0 10px 0 32px;
    color: #EAF2FF;
}

#wpEmployeeActivities .activities-filter-form select { min-width: 115px; padding: 0 9px; }

#wpEmployeeActivities .activities-date-filter { display: flex; align-items: center; gap: 5px; }
#wpEmployeeActivities .activities-date-filter input { width: 125px; padding: 0 9px; color-scheme: dark; }
#wpEmployeeActivities .activities-date-filter span { color: #829AB8; font-size: 7px; font-weight: 800; }

#wpEmployeeActivities .activities-search-btn,
#wpEmployeeActivities .activities-reset-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    height: 35px;
    padding: 0 12px;
    border-radius: 6px;
    font: 800 8px 'DM Sans';
    text-decoration: none;
    cursor: pointer;
}

#wpEmployeeActivities .activities-search-btn { border: 1px solid #2563EB; background: #2563EB; color: white; }
#wpEmployeeActivities .activities-reset-btn { border: 1px solid rgba(148,180,220,.2); background: #1B3553; color: #BFD2EA; }

#wpEmployeeActivities .activities-table-wrap { width: 100%; overflow-x: auto; margin-top: 15px; }

#wpEmployeeActivities .activities-table { width: 100%; min-width: 650px; border-collapse: collapse; }

#wpEmployeeActivities .activities-table th {
    padding: 12px 10px;
    background: rgba(7,22,43,.38);
    color: #819AB8;
    font-size: 7px;
    letter-spacing: .8px;
    text-align: left;
    white-space: nowrap;
}

#wpEmployeeActivities .activities-table td {
    padding: 13px 10px;
    border-bottom: 1px solid rgba(148,180,220,.1);
    color: #A8BBD3;
    font-size: 9px;
    white-space: nowrap;
}

#wpEmployeeActivities .activities-description-cell { display: flex; align-items: center; gap: 10px; min-width: 210px; white-space: normal; }

#wpEmployeeActivities .activities-row-icon,
#wpEmployeeActivities .activities-timeline-icon {
    flex-shrink: 0;
    width: 34px;
    height: 34px;
    display: grid;
    place-items: center;
    border-radius: 9px;
}

#wpEmployeeActivities .activities-description-cell strong,
#wpEmployeeActivities .activities-description-cell small { display: block; }

#wpEmployeeActivities .activities-description-cell strong { max-width: 260px; color: #E7F0FC; font-size: 9px; line-height: 1.5; }
#wpEmployeeActivities .activities-description-cell small { max-width: 300px; margin-top: 4px; color: #829AB8; font-size: 7px; white-space: normal; }

#wpEmployeeActivities .activity-blue { color: #93C5FD; background: rgba(59,130,246,.15); }
#wpEmployeeActivities .activity-green { color: #6EE7B7; background: rgba(52,211,153,.13); }
#wpEmployeeActivities .activity-orange { color: #FCD34D; background: rgba(251,191,36,.13); }
#wpEmployeeActivities .activity-purple { color: #C4B5FD; background: rgba(167,139,250,.13); }
#wpEmployeeActivities .activity-cyan { color: #67E8F9; background: rgba(34,211,238,.13); }
#wpEmployeeActivities .activity-yellow { color: #FDE68A; background: rgba(250,204,21,.13); }
#wpEmployeeActivities .activity-gray { color: #CBD5E1; background: rgba(148,163,184,.13); }

#wpEmployeeActivities .activities-category {
    display: inline-flex;
    padding: 6px 9px;
    border-radius: 20px;
    font-size: 7px;
    font-weight: 800;
}

#wpEmployeeActivities .activities-date-text { color: #DCE9F9; font-size: 9px; }
#wpEmployeeActivities .activities-time-text { color: #A8BED9; font-size: 8px; }
#wpEmployeeActivities .activities-reference { color: #8FAACB; font: 700 8px monospace; }

#wpEmployeeActivities .activities-empty {
    padding: 45px 20px !important;
    text-align: center;
    white-space: normal !important;
}

#wpEmployeeActivities .activities-empty-icon {
    width: 45px;
    height: 45px;
    display: grid;
    place-items: center;
    margin: 0 auto 12px;
    border-radius: 12px;
    background: rgba(59,130,246,.12);
    color: #7FB7F5;
    font-size: 19px;
}

#wpEmployeeActivities .activities-empty strong,
#wpEmployeeActivities .activities-empty span { display: block; }

#wpEmployeeActivities .activities-empty strong { color: #DCE9F9; font-size: 11px; }
#wpEmployeeActivities .activities-empty span { margin-top: 6px; color: #829AB8; font-size: 8px; }

#wpEmployeeActivities .activities-table-footer {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    padding-top: 12px;
    margin-top: 8px;
    border-top: 1px solid rgba(148,180,220,.1);
    color: #8198B5;
    font-size: 7px;
}

#wpEmployeeActivities .activities-table-footer strong { color: #C7D9EF; }

#wpEmployeeActivities .activities-pagination {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-top: 16px;
}

#wpEmployeeActivities .activities-page-btn {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 9px 11px;
    border: 1px solid rgba(148,180,220,.16);
    border-radius: 6px;
    background: #1B3553;
    color: #C9D9EF;
    font-size: 8px;
    font-weight: 700;
    text-decoration: none;
}

#wpEmployeeActivities .activities-page-btn.disabled { opacity: .35; }

#wpEmployeeActivities .activities-page-numbers { display: flex; gap: 5px; }

#wpEmployeeActivities .activities-page-numbers a {
    width: 30px;
    height: 30px;
    display: grid;
    place-items: center;
    border: 1px solid rgba(148,180,220,.15);
    border-radius: 6px;
    background: #1B3553;
    color: #A8BED9;
    font-size: 9px;
    text-decoration: none;
}

#wpEmployeeActivities .activities-page-numbers a.active { border-color: #3B82F6; background: #2563EB; color: white; }

#wpEmployeeActivities .activities-live-label {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: #8FAACB;
    font-size: 7px;
    font-weight: 800;
}

#wpEmployeeActivities .activities-live-label i {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #34D399;
}

#wpEmployeeActivities .activities-timeline { margin-top: 18px; }

#wpEmployeeActivities .activities-timeline-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 13px 0;
    border-bottom: 1px solid rgba(148,180,220,.09);
}

#wpEmployeeActivities .activities-timeline-content { flex: 1; min-width: 0; }
#wpEmployeeActivities .activities-timeline-content strong,
#wpEmployeeActivities .activities-timeline-content small { display: block; }
#wpEmployeeActivities .activities-timeline-content strong { color: #DCE9F9; font-size: 9px; }
#wpEmployeeActivities .activities-timeline-content small { margin-top: 5px; color: #829AB8; font-size: 8px; white-space: normal; }

#wpEmployeeActivities .activities-timeline-tag {
    padding: 6px 9px;
    border-radius: 20px;
    background: rgba(59,130,246,.1);
    color: #93C5FD;
    font-size: 7px;
    font-weight: 800;
}

#wpEmployeeActivities .activities-timeline-empty { padding: 25px 0; color: #829AB8; font-size: 9px; text-align: center; }

#wpEmployeeActivities .activities-footer {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    padding: 18px 2px 0;
    color: #7188A5;
    font-size: 7px;
}

@media(max-width:1250px) {
    #wpEmployeeActivities .activities-stat-grid { grid-template-columns: repeat(2,minmax(0,1fr)); }
}

@media(max-width:900px) {
    #wpEmployeeActivities { width: calc(100% - 78px); margin-left: 78px; }
    #wpEmployeeActivities .employee-activities-page { padding: 28px 22px; }
}

@media(max-width:650px) {
    #wpEmployeeActivities { width: 100%; margin-left: 0; }
    #wpEmployeeActivities .employee-activities-page { padding: 23px 15px; }
    #wpEmployeeActivities .activities-topbar { align-items: flex-start; flex-direction: column; }
    #wpEmployeeActivities .activities-profile { flex-wrap: wrap; }
    #wpEmployeeActivities .activities-hero { padding: 22px; }
    #wpEmployeeActivities .activities-hero-visual { display: none; }
    #wpEmployeeActivities .activities-stat-grid { grid-template-columns: repeat(2,minmax(0,1fr)); }
    #wpEmployeeActivities .activities-filter-form { flex-direction: column; align-items: stretch; }
    #wpEmployeeActivities .activities-search,
    #wpEmployeeActivities .activities-filter-form select,
    #wpEmployeeActivities .activities-search-btn,
    #wpEmployeeActivities .activities-reset-btn { width: 100%; }
    #wpEmployeeActivities .activities-date-filter { width: 100%; }
    #wpEmployeeActivities .activities-date-filter input { flex: 1; min-width: 0; width: 50%; }
    #wpEmployeeActivities .activities-table-footer,
    #wpEmployeeActivities .activities-footer { flex-direction: column; }
}

@media(max-width:400px) {
    #wpEmployeeActivities .activities-stat-grid { grid-template-columns: 1fr; }
    #wpEmployeeActivities .activities-pagination { flex-wrap: wrap; }
    #wpEmployeeActivities .activities-timeline-tag { display: none; }
}
</style>
