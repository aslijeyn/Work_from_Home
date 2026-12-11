
<?php
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

$conn = db();
$adminId = (int) currentUserId();

date_default_timezone_set('Asia/Manila');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =========================================
   CSRF PROTECTION
========================================= */

if (empty($_SESSION['leave_csrf'])) {
    $_SESSION['leave_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['leave_csrf'];

/* =========================================
   HELPER FUNCTIONS
========================================= */

function leaveEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function leaveRedirect(): void
{
    header('Location: leave_requests.php');
    exit;
}

function leaveStatusClass($status): string
{
    return match ($status) {
        'Approved' => 'approved',
        'Rejected' => 'rejected',
        'Cancelled' => 'cancelled',
        default => 'pending'
    };
}

function leaveTypeClass($type): string
{
    return match ($type) {
        'Vacation' => 'vacation',
        'Sick' => 'sick',
        'Emergency' => 'emergency',
        'Other' => 'other',
        default => 'personal'
    };
}

function leaveFormatDate($date, $format = 'M d, Y'): string
{
    if (empty($date)) {
        return 'Not recorded';
    }

    $timestamp = strtotime($date);

    return $timestamp ? date($format, $timestamp) : 'Not recorded';
}

/* =========================================
   APPROVE / REJECT REQUEST
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        empty($_SESSION['leave_csrf']) ||
        !hash_equals($_SESSION['leave_csrf'], $submittedToken)
    ) {
        die('Invalid request. Please refresh the page.');
    }

    $action = $_POST['action'] ?? '';
    $requestId = (int)($_POST['request_id'] ?? 0);
    $remarks = trim($_POST['admin_remarks'] ?? '');

    if ($requestId <= 0) {
        $_SESSION['leave_flash'] = [
            'type' => 'error',
            'message' => 'Invalid leave request.'
        ];

        leaveRedirect();
    }

    if (!in_array($action, ['approve', 'reject'], true)) {
        $_SESSION['leave_flash'] = [
            'type' => 'error',
            'message' => 'Invalid action.'
        ];

        leaveRedirect();
    }

    $newStatus = ($action === 'approve') ? 'Approved' : 'Rejected';

    try {

        $stmt = $conn->prepare("
            UPDATE leave_requests
            SET
                status = ?,
                reviewed_by = ?,
                reviewed_at = NOW(),
                admin_remarks = ?
            WHERE id = ?
            AND status = 'Pending'
        ");

        if (!$stmt) {
            throw new Exception($conn->error);
        }

        $stmt->bind_param(
            'sisi',
            $newStatus,
            $adminId,
            $remarks,
            $requestId
        );

        $stmt->execute();

        $affected = $stmt->affected_rows;

        $stmt->close();

        if ($affected > 0) {

            $_SESSION['leave_flash'] = [
                'type' => 'success',
                'message' => 'Leave request ' . strtolower($newStatus) . ' successfully.'
            ];

            /* ACTIVITY LOG - OPTIONAL */
            if (function_exists('logActivity')) {
                try {
                    logActivity(
                        'Leave Request ' . $newStatus,
                        'Processed leave request ID #' . $requestId
                    );
                } catch (Throwable $e) {
                    // Do not interrupt leave approval if activity logging fails.
                }
            }

        } else {

            $_SESSION['leave_flash'] = [
                'type' => 'error',
                'message' => 'This request may already have been reviewed or does not exist.'
            ];
        }

    } catch (Throwable $e) {

        $_SESSION['leave_flash'] = [
            'type' => 'error',
            'message' => 'Unable to process request. Please check your leave_requests table columns.'
        ];
    }

    leaveRedirect();
}

/* =========================================
   FLASH MESSAGE
========================================= */

$message = '';
$messageType = 'success';

if (isset($_SESSION['leave_flash'])) {

    $message = $_SESSION['leave_flash']['message'];
    $messageType = $_SESSION['leave_flash']['type'];

    unset($_SESSION['leave_flash']);
}

/* =========================================
   FILTERS
========================================= */

$validStatuses = [
    'Pending',
    'Approved',
    'Rejected',
    'Cancelled'
];

$validTypes = [
    'Vacation',
    'Sick',
    'Personal',
    'Emergency',
    'Other'
];

$statusFilter = $_GET['status'] ?? '';
$typeFilter = $_GET['leave_type'] ?? '';
$search = trim($_GET['search'] ?? '');

/* =========================================
   REQUEST COUNTS
========================================= */

$counts = [
    'total' => 0,
    'Pending' => 0,
    'Approved' => 0,
    'Rejected' => 0,
    'Cancelled' => 0
];

$countResult = $conn->query("
    SELECT status, COUNT(*) AS total
    FROM leave_requests
    GROUP BY status
");

if ($countResult) {

    while ($row = $countResult->fetch_assoc()) {

        $status = $row['status'];
        $total = (int)$row['total'];

        $counts['total'] += $total;

        if (isset($counts[$status])) {
            $counts[$status] = $total;
        }
    }

    $countResult->free();
}

/* =========================================
   FETCH LEAVE REQUESTS
========================================= */

$sql = "
    SELECT
        lr.*,
        employee.name AS employee_name,
        employee.email AS employee_email,
        reviewer.name AS reviewer_name

    FROM leave_requests lr

    LEFT JOIN users employee
        ON employee.id = lr.user_id

    LEFT JOIN users reviewer
        ON reviewer.id = lr.reviewed_by

    WHERE 1 = 1
";

$params = [];
$types = '';

if ($search !== '') {

    $sql .= "
        AND (
            employee.name LIKE ?
            OR employee.email LIKE ?
            OR lr.reason LIKE ?
        )
    ";

    $term = '%' . $search . '%';

    $params[] = $term;
    $params[] = $term;
    $params[] = $term;

    $types .= 'sss';
}

if (in_array($statusFilter, $validStatuses, true)) {

    $sql .= " AND lr.status = ? ";

    $params[] = $statusFilter;
    $types .= 's';
}

if (in_array($typeFilter, $validTypes, true)) {

    $sql .= " AND lr.leave_type = ? ";

    $params[] = $typeFilter;
    $types .= 's';
}

$sql .= "
    ORDER BY
        CASE
            WHEN lr.status = 'Pending' THEN 0
            ELSE 1
        END,
        lr.created_at DESC
";

$requests = [];

$stmt = $conn->prepare($sql);

if ($stmt) {

    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $requests[] = $row;
    }

    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Leave Management | WorkPoint</title>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>

* {
    box-sizing: border-box;
}

html,
body {
    margin: 0;
    padding: 0;
    min-height: 100%;
    width: 100%;
    background: #0b1930;
    color: #eaf1ff;
    font-family: 'DM Sans', sans-serif;
}

body {
    overflow-x: hidden;
}

.main-content {
    width: calc(100% - 270px);
    margin-left: 270px;
    min-height: 100vh;
    padding: 32px 36px;
}

.heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 27px;
    gap: 20px;
}

.eyebrow {
    color: #60a5fa;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 2px;
    text-transform: uppercase;
}

h1 {
    font: 800 29px 'Manrope', sans-serif;
    margin: 7px 0;
}

.subtitle {
    color: #91a6c4;
    font-size: 13px;
}

/* =========================================
   STATISTICS
========================================= */

.stats {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 13px;
    margin-bottom: 23px;
}

.stat {
    background: linear-gradient(145deg, #142c4c, #10233f);
    border: 1px solid #254367;
    border-radius: 14px;
    padding: 18px;
    transition: .2s ease;
}

.stat:hover {
    transform: translateY(-3px);
    border-color: #4385d7;
}

.stat-label {
    color: #91a6c4;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1px;
}

.stat-number {
    font: 800 26px 'Manrope', sans-serif;
    margin-top: 10px;
    color: #f3f7ff;
}

/* =========================================
   PANEL
========================================= */

.panel {
    background: #10233f;
    border: 1px solid #254367;
    border-radius: 16px;
    padding: 22px;
    margin-bottom: 22px;
}

.panel-title {
    font: 800 16px 'Manrope', sans-serif;
    margin: 0 0 18px;
}

/* =========================================
   ALERTS
========================================= */

.alert {
    padding: 13px 16px;
    border-radius: 10px;
    margin-bottom: 18px;
    font-size: 13px;
}

.alert.success {
    background: #123b36;
    border: 1px solid #247a69;
    color: #9af0d8;
}

.alert.error {
    background: #49252d;
    border: 1px solid #8f3c4b;
    color: #ffc2cb;
}

/* =========================================
   FILTERS
========================================= */

.filters {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 18px;
}

.filters input,
.filters select {
    background: #0b1930;
    border: 1px solid #294665;
    color: #eaf1ff;
    border-radius: 9px;
    padding: 11px 12px;
    font: 12px 'DM Sans', sans-serif;
    min-width: 150px;
    outline: none;
}

.filters input:focus,
.filters select:focus {
    border-color: #3b82f6;
}

.filters input {
    flex: 1;
    min-width: 200px;
}

/* =========================================
   BUTTONS
========================================= */

.btn {
    border: 0;
    border-radius: 9px;
    padding: 11px 16px;
    background: linear-gradient(135deg, #2563eb, #1d4ed8);
    color: white;
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: .2s;
}

.btn:hover {
    filter: brightness(1.15);
    transform: translateY(-1px);
}

.btn.secondary {
    background: #1a3557;
    border: 1px solid #355579;
}

/* =========================================
   TABLE
========================================= */

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1050px;
}

th {
    text-align: left;
    padding: 13px 11px;
    color: #8199b8;
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 1px;
    border-bottom: 1px solid #294665;
    white-space: nowrap;
}

td {
    padding: 15px 11px;
    border-bottom: 1px solid #203b5c;
    color: #dce8f8;
    font-size: 12px;
    vertical-align: top;
}

tbody tr {
    transition: .2s;
}

tbody tr:hover {
    background: rgba(45, 85, 130, .12);
}

.employee-name {
    font-weight: 800;
    color: #f3f7ff;
}

.subtext {
    color: #8199b8;
    font-size: 10px;
    margin-top: 5px;
}

/* =========================================
   STATUS BADGES
========================================= */

.pill {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 800;
    white-space: nowrap;
}

.pending {
    background: #3b321b;
    color: #f8d77b;
}

.approved {
    background: #123b36;
    color: #86efcf;
}

.rejected {
    background: #49252d;
    color: #fda4af;
}

.cancelled {
    background: #263b55;
    color: #cbd5e1;
}

/* =========================================
   LEAVE TYPE BADGES
========================================= */

.vacation {
    background: #172f58;
    color: #93c5fd;
}

.sick {
    background: #3b2b4c;
    color: #d8b4fe;
}

.personal {
    background: #263b55;
    color: #cbd5e1;
}

.emergency {
    background: #49301f;
    color: #fdba74;
}

.other {
    background: #263b55;
    color: #cbd5e1;
}

/* =========================================
   REASON
========================================= */

.reason {
    max-width: 230px;
    white-space: normal;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

/* =========================================
   ADMIN REVIEW
========================================= */

.review-box {
    display: flex;
    flex-direction: column;
    gap: 7px;
    min-width: 190px;
}

.review-box textarea {
    width: 100%;
    min-height: 65px;
    resize: vertical;
    background: #0b1930;
    border: 1px solid #294665;
    color: #eaf1ff;
    border-radius: 8px;
    padding: 9px;
    font: 11px 'DM Sans', sans-serif;
    outline: none;
}

.review-box textarea:focus {
    border-color: #3b82f6;
}

.review-box textarea::placeholder {
    color: #8199b8;
}

.review-actions {
    display: flex;
    gap: 6px;
}

.approve-btn,
.reject-btn {
    border: 0;
    padding: 8px 10px;
    border-radius: 7px;
    font-size: 10px;
    font-weight: 800;
    cursor: pointer;
    transition: .2s;
}

.approve-btn {
    background: #12634e;
    color: #a7f3d0;
}

.approve-btn:hover {
    background: #168568;
}

.reject-btn {
    background: #662d3a;
    color: #fecdd3;
}

.reject-btn:hover {
    background: #923c50;
}

.reviewed {
    color: #a8bdd8;
    font-size: 11px;
    line-height: 1.6;
}

/* =========================================
   EMPTY STATE
========================================= */

.empty {
    text-align: center;
    padding: 40px 15px;
    color: #91a6c4;
}

.empty-icon {
    font-size: 28px;
    margin-bottom: 10px;
}

/* =========================================
   RESPONSIVE
========================================= */

@media(max-width: 1200px) {

    .stats {
        grid-template-columns: repeat(3, 1fr);
    }

}

@media(max-width: 900px) {

    .main-content {
        width: calc(100% - 78px);
        margin-left: 78px;
        padding: 25px 20px;
    }

}

@media(max-width: 650px) {

    .main-content {
        width: 100%;
        margin-left: 0;
        padding: 20px 14px;
    }

    .heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

    .panel {
        padding: 15px;
    }

}

</style>

</head>

<body>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<main class="main-content">

    <!-- PAGE HEADING -->

    <div class="heading">

        <div>

            <div class="eyebrow">
                Workforce Administration
            </div>

            <h1>Leave Management</h1>

            <div class="subtitle">
                Review and manage employee leave applications.
            </div>

        </div>

    </div>

    <!-- FLASH MESSAGE -->

    <?php if ($message !== ''): ?>

        <div class="alert <?= leaveEscape($messageType) ?>">
            <?= leaveEscape($message) ?>
        </div>

    <?php endif; ?>

    <!-- STATISTICS -->

    <section class="stats">

        <div class="stat">

            <div class="stat-label">
                TOTAL REQUESTS
            </div>

            <div class="stat-number">
                <?= number_format($counts['total']) ?>
            </div>

        </div>

        <div class="stat">

            <div class="stat-label">
                PENDING
            </div>

            <div class="stat-number">
                <?= number_format($counts['Pending']) ?>
            </div>

        </div>

        <div class="stat">

            <div class="stat-label">
                APPROVED
            </div>

            <div class="stat-number">
                <?= number_format($counts['Approved']) ?>
            </div>

        </div>

        <div class="stat">

            <div class="stat-label">
                REJECTED
            </div>

            <div class="stat-number">
                <?= number_format($counts['Rejected']) ?>
            </div>

        </div>

        <div class="stat">

            <div class="stat-label">
                CANCELLED
            </div>

            <div class="stat-number">
                <?= number_format($counts['Cancelled']) ?>
            </div>

        </div>

    </section>

    <!-- LEAVE REQUESTS -->

    <section class="panel">

        <h2 class="panel-title">
            Employee Leave Requests
        </h2>

        <!-- FILTER FORM -->

        <form method="GET" class="filters">

            <input
                type="text"
                name="search"
                placeholder="Search employee or reason..."
                value="<?= leaveEscape($search) ?>"
            >

            <select name="status">

                <option value="">
                    All Statuses
                </option>

                <?php foreach ($validStatuses as $status): ?>

                    <option
                        value="<?= leaveEscape($status) ?>"
                        <?= $statusFilter === $status ? 'selected' : '' ?>
                    >
                        <?= leaveEscape($status) ?>
                    </option>

                <?php endforeach; ?>

            </select>

            <select name="leave_type">

                <option value="">
                    All Leave Types
                </option>

                <?php foreach ($validTypes as $type): ?>

                    <option
                        value="<?= leaveEscape($type) ?>"
                        <?= $typeFilter === $type ? 'selected' : '' ?>
                    >
                        <?= leaveEscape($type) ?>
                    </option>

                <?php endforeach; ?>

            </select>

            <button type="submit" class="btn">
                Apply Filters
            </button>

            <a href="leave_requests.php" class="btn secondary">
                Reset
            </a>

        </form>

        <!-- REQUEST TABLE -->

        <div class="table-wrap">

            <table>

                <thead>

                    <tr>
                        <th>Employee</th>
                        <th>Leave Type</th>
                        <th>Leave Period</th>
                        <th>Total Days</th>
                        <th>Reason</th>
                        <th>Status</th>
                        <th>Admin Review</th>
                    </tr>

                </thead>

                <tbody>

                <?php if (empty($requests)): ?>

                    <tr>

                        <td colspan="7" class="empty">

                            <div class="empty-icon">📋</div>

                            No leave requests found.

                        </td>

                    </tr>

                <?php else: ?>

                    <?php foreach ($requests as $request): ?>

                        <tr>

                            <!-- EMPLOYEE -->

                            <td>

                                <div class="employee-name">

                                    <?= leaveEscape(
                                        $request['employee_name'] ?? 'Unknown Employee'
                                    ) ?>

                                </div>

                                <div class="subtext">

                                    <?= leaveEscape(
                                        $request['employee_email'] ?? ''
                                    ) ?>

                                </div>

                                <div class="subtext">

                                    Submitted:
                                    <?= leaveFormatDate($request['created_at'] ?? null) ?>

                                </div>

                            </td>

                            <!-- LEAVE TYPE -->

                            <td>

                                <span class="pill <?= leaveTypeClass($request['leave_type'] ?? 'Personal') ?>">

                                    <?= leaveEscape(
                                        $request['leave_type'] ?? 'Personal'
                                    ) ?>

                                </span>

                            </td>

                            <!-- LEAVE PERIOD -->

                            <td>

                                <?= leaveFormatDate($request['start_date'] ?? null) ?>

                                <div class="subtext">
                                    to
                                </div>

                                <?= leaveFormatDate($request['end_date'] ?? null) ?>

                            </td>

                            <!-- TOTAL DAYS -->

                            <td>

                                <strong>
                                    <?= number_format(
                                        (float)($request['total_days'] ?? 0),
                                        2
                                    ) ?>
                                </strong>

                            </td>

                            <!-- REASON -->

                            <td>

                                <div class="reason">

                                    <?= nl2br(
                                        leaveEscape($request['reason'] ?? '')
                                    ) ?>

                                </div>

                            </td>

                            <!-- STATUS -->

                            <td>

                                <span class="pill <?= leaveStatusClass($request['status'] ?? 'Pending') ?>">

                                    <?= leaveEscape(
                                        $request['status'] ?? 'Pending'
                                    ) ?>

                                </span>

                            </td>

                            <!-- ADMIN REVIEW -->

                            <td>

                                <?php if (($request['status'] ?? '') === 'Pending'): ?>

                                    <form
                                        method="POST"
                                        class="review-box"
                                        onsubmit="return confirm('Are you sure you want to process this leave request?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= leaveEscape($csrfToken) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="request_id"
                                            value="<?= (int)$request['id'] ?>"
                                        >

                                        <textarea
                                            name="admin_remarks"
                                            placeholder="Add remarks for employee..."
                                        ></textarea>

                                        <div class="review-actions">

                                            <button
                                                type="submit"
                                                name="action"
                                                value="approve"
                                                class="approve-btn"
                                            >
                                                ✓ Approve
                                            </button>

                                            <button
                                                type="submit"
                                                name="action"
                                                value="reject"
                                                class="reject-btn"
                                            >
                                                ✕ Reject
                                            </button>

                                        </div>

                                    </form>

                                <?php else: ?>

                                    <div class="reviewed">

                                        <strong>

                                            <?= leaveEscape(
                                                $request['reviewer_name'] ?? 'Administrator'
                                            ) ?>

                                        </strong>

                                        <div>

                                            <?= leaveFormatDate(
                                                $request['reviewed_at'] ?? null,
                                                'M d, Y h:i A'
                                            ) ?>

                                        </div>

                                        <?php if (!empty($request['admin_remarks'])): ?>

                                            <div class="subtext">

                                                <?= nl2br(
                                                    leaveEscape($request['admin_remarks'])
                                                ) ?>

                                            </div>

                                        <?php endif; ?>

                                    </div>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

</body>
</html>
