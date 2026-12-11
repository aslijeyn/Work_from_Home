
<?php
require_once __DIR__ . '/../includes/config.php';
requireEmployee();

$conn = db();
$userId = currentUserId();
$user = currentUser();

date_default_timezone_set('Asia/Manila');

if (empty($_SESSION['employee_leave_csrf'])) {
    $_SESSION['employee_leave_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['employee_leave_csrf'];
$message = '';
$messageType = 'success';

function employeeLeaveEscape($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function employeeLeaveRows($conn, $sql, $types = '', ...$params) {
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

function employeeLeaveStatusClass($status) {
    return strtolower(str_replace(' ', '-', trim((string)$status)));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($csrfToken, $_POST['csrf_token'] ?? '')) {
        $message = 'Session expired. Please refresh and try again.';
        $messageType = 'error';

    } else {

        $action = $_POST['action'] ?? '';

        if ($action === 'submit_leave') {

            $leaveType = trim($_POST['leave_type'] ?? '');
            $startDate = trim($_POST['start_date'] ?? '');
            $endDate = trim($_POST['end_date'] ?? '');
            $reason = trim($_POST['reason'] ?? '');

            // These values match database/workpoint.sql exactly.
            $allowedTypes = [
                'Vacation',
                'Sick',
                'Personal',
                'Emergency',
                'Other'
            ];

            $start = DateTime::createFromFormat('Y-m-d', $startDate);
            $end = DateTime::createFromFormat('Y-m-d', $endDate);

            if (!in_array($leaveType, $allowedTypes, true)) {
                $message = 'Please select a valid leave type.';
                $messageType = 'error';

            } elseif (
                !$start ||
                $start->format('Y-m-d') !== $startDate ||
                !$end ||
                $end->format('Y-m-d') !== $endDate
            ) {
                $message = 'Please enter valid leave dates.';
                $messageType = 'error';

            } elseif ($end < $start) {
                $message = 'End date cannot be earlier than start date.';
                $messageType = 'error';

            } elseif ($reason === '') {
                $message = 'Please enter your reason for leave.';
                $messageType = 'error';

            } elseif (strlen($reason) > 2000) {
                $message = 'Your reason is too long. Maximum is 2,000 characters.';
                $messageType = 'error';

            } else {

                $totalDays = (int)$start->diff($end)->days + 1;

                $stmt = $conn->prepare("
                    INSERT INTO leave_requests
                        (
                            user_id,
                            leave_type,
                            start_date,
                            end_date,
                            total_days,
                            reason,
                            status
                        )
                    VALUES (?, ?, ?, ?, ?, ?, 'Pending')
                ");

                if ($stmt) {

                    $stmt->bind_param(
                        'isssis',
                        $userId,
                        $leaveType,
                        $startDate,
                        $endDate,
                        $totalDays,
                        $reason
                    );

                    if ($stmt->execute()) {

                        $message = 'Your leave request has been submitted successfully.';

                        if (function_exists('logActivity')) {
                            logActivity(
                                'Submitted leave request',
                                'Leaves',
                                'Employee submitted a ' . $leaveType . ' leave request.'
                            );
                        }

                    } else {
                        $message = 'Unable to submit your request. Please try again.';
                        $messageType = 'error';
                    }

                    $stmt->close();

                } else {
                    $message = 'Unable to process your request.';
                    $messageType = 'error';
                }
            }

        } elseif ($action === 'cancel_leave') {

            $leaveId = (int)($_POST['leave_id'] ?? 0);

            $stmt = $conn->prepare("
                UPDATE leave_requests
                SET status = 'Cancelled'
                WHERE id = ?
                  AND user_id = ?
                  AND status = 'Pending'
            ");

            if ($stmt) {

                $stmt->bind_param('ii', $leaveId, $userId);
                $stmt->execute();

                if ($stmt->affected_rows > 0) {

                    $message = 'Leave request cancelled successfully.';

                    if (function_exists('logActivity')) {
                        logActivity(
                            'Cancelled leave request',
                            'Leaves',
                            'Employee cancelled leave request #' . $leaveId . '.'
                        );
                    }

                } else {
                    $message = 'This request can no longer be cancelled.';
                    $messageType = 'error';
                }

                $stmt->close();
            }

        } else {
            $message = 'Invalid request.';
            $messageType = 'error';
        }
    }
}

// Get employee leave history.
$requests = employeeLeaveRows(
    $conn,
    "SELECT
        id,
        leave_type,
        start_date,
        end_date,
        total_days,
        reason,
        status,
        created_at
     FROM leave_requests
     WHERE user_id = ?
     ORDER BY created_at DESC
     LIMIT 50",
    'i',
    $userId
);

$pendingCount = 0;
$approvedCount = 0;
$rejectedCount = 0;

foreach ($requests as $request) {
    $status = strtolower($request['status']);

    if ($status === 'pending') {
        $pendingCount++;
    }

    if ($status === 'approved') {
        $approvedCount++;
    }

    if ($status === 'rejected') {
        $rejectedCount++;
    }
}

$employeeName = $user['name'] ?? 'Employee';

require_once __DIR__ . '/../includes/sidebar.php';
?>

<main id="wpEmployeeLeaves">
<div class="employee-leaves-page">

    <header class="employee-topbar">
        <div>
            <div class="employee-breadcrumb">
                MY WORKSPACE <span>/</span> LEAVES
            </div>
            <h1>My Leave Requests</h1>
            <p>Submit a leave request and monitor its status.</p>
        </div>

        <div class="employee-profile">
            <div class="employee-date">
                <i class="fa-regular fa-calendar"></i>
                <?= date('F d, Y') ?>
            </div>

            <div class="employee-avatar">
                <?= employeeLeaveEscape(strtoupper(substr($employeeName, 0, 1))) ?>
            </div>

            <div>
                <strong><?= employeeLeaveEscape($employeeName) ?></strong>
                <small>Employee</small>
            </div>
        </div>
    </header>

    <?php if ($message !== ''): ?>
        <div class="employee-alert <?= $messageType === 'error' ? 'error' : 'success' ?>">
            <i class="fa-solid <?= $messageType === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check' ?>"></i>
            <?= employeeLeaveEscape($message) ?>
        </div>
    <?php endif; ?>

    <section class="employee-leave-summary">
        <article>
            <span>PENDING</span>
            <strong><?= number_format($pendingCount) ?></strong>
        </article>

        <article>
            <span>APPROVED</span>
            <strong><?= number_format($approvedCount) ?></strong>
        </article>

        <article>
            <span>REJECTED</span>
            <strong><?= number_format($rejectedCount) ?></strong>
        </article>
    </section>

    <section class="employee-leave-form-panel">

        <div class="employee-panel-heading">
            <div>
                <div class="employee-section-kicker">LEAVE APPLICATION</div>
                <h3>Request a leave</h3>
                <p>Complete the form below to send your request.</p>
            </div>
        </div>

        <form method="POST" class="employee-leave-form">

            <input type="hidden" name="csrf_token"
                   value="<?= employeeLeaveEscape($csrfToken) ?>">

            <input type="hidden" name="action" value="submit_leave">

            <div class="leave-form-grid">

                <div class="leave-field">
                    <label for="leave_type">Leave Type</label>

                    <select name="leave_type" id="leave_type" required>
                        <option value="">Select leave type</option>
                        <option value="Vacation">Vacation Leave</option>
                        <option value="Sick">Sick Leave</option>
                        <option value="Personal">Personal Leave</option>
                        <option value="Emergency">Emergency Leave</option>
                        <option value="Other">Other</option>
                    </select>
                </div>

                <div class="leave-field">
                    <label for="start_date">Start Date</label>
                    <input
                        type="date"
                        name="start_date"
                        id="start_date"
                        min="<?= date('Y-m-d') ?>"
                        required
                    >
                </div>

                <div class="leave-field">
                    <label for="end_date">End Date</label>
                    <input
                        type="date"
                        name="end_date"
                        id="end_date"
                        min="<?= date('Y-m-d') ?>"
                        required
                    >
                </div>

                <div class="leave-field leave-reason-field">
                    <label for="reason">Reason</label>
                    <textarea
                        name="reason"
                        id="reason"
                        maxlength="2000"
                        placeholder="Enter your reason for leave..."
                        required
                    ></textarea>
                </div>

            </div>

            <div class="leave-form-actions">
                <button type="submit">
                    <i class="fa-solid fa-paper-plane"></i>
                    Submit Request
                </button>
            </div>

        </form>
    </section>

    <section class="employee-leave-history">

        <div class="employee-history-heading">
            <div>
                <div class="employee-section-kicker">PERSONAL RECORDS</div>
                <h3>Leave history</h3>
                <p>Review your latest leave applications.</p>
            </div>

            <div class="employee-record-count">
                <?= count($requests) ?> RECORDS
            </div>
        </div>

        <div class="employee-table-wrap">

            <table class="employee-leave-table">

                <thead>
                    <tr>
                        <th>LEAVE TYPE</th>
                        <th>START DATE</th>
                        <th>END DATE</th>
                        <th>REASON</th>
                        <th>STATUS</th>
                        <th>ACTION</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($requests as $request): ?>

                    <?php
                    $statusClass = employeeLeaveStatusClass($request['status']);

                    $leaveLabels = [
                        'Vacation' => 'Vacation Leave',
                        'Sick' => 'Sick Leave',
                        'Personal' => 'Personal Leave',
                        'Emergency' => 'Emergency Leave',
                        'Other' => 'Other'
                    ];

                    $leaveType = trim((string)($request['leave_type'] ?? ''));

                    $displayLeaveType = $leaveLabels[$leaveType]
                        ?? ($leaveType !== '' ? $leaveType : 'Not recorded');
                    ?>

                    <tr>

                        <td>
                            <strong class="leave-type-name">
                                <?= employeeLeaveEscape($displayLeaveType) ?>
                            </strong>
                        </td>

                        <td>
                            <?= !empty($request['start_date'])
                                ? date('M d, Y', strtotime($request['start_date']))
                                : '—' ?>
                        </td>

                        <td>
                            <?= !empty($request['end_date'])
                                ? date('M d, Y', strtotime($request['end_date']))
                                : '—' ?>
                        </td>

                        <td class="leave-reason-cell"
                            title="<?= employeeLeaveEscape($request['reason']) ?>">
                            <?= employeeLeaveEscape($request['reason']) ?>
                        </td>

                        <td>
                            <span class="employee-leave-status <?= employeeLeaveEscape($statusClass) ?>">
                                <?= employeeLeaveEscape($request['status']) ?>
                            </span>
                        </td>

                        <td>
                            <?php if (strtolower($request['status']) === 'pending'): ?>

                                <form method="POST"
                                      onsubmit="return confirm('Cancel this leave request?');">

                                    <input type="hidden" name="csrf_token"
                                           value="<?= employeeLeaveEscape($csrfToken) ?>">

                                    <input type="hidden" name="action"
                                           value="cancel_leave">

                                    <input type="hidden" name="leave_id"
                                           value="<?= (int)$request['id'] ?>">

                                    <button type="submit" class="leave-cancel-btn">
                                        Cancel
                                    </button>

                                </form>

                            <?php else: ?>

                                <span class="leave-no-action">—</span>

                            <?php endif; ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (empty($requests)): ?>

                    <tr>
                        <td colspan="6" class="employee-empty-row">
                            <i class="fa-regular fa-calendar-xmark"></i>
                            <strong>No leave requests yet</strong>
                            <span>Your submitted requests will appear here.</span>
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>
            </table>

        </div>

        <div class="employee-table-footer">
            <span>
                Showing <strong><?= count($requests) ?></strong> leave request(s)
            </span>
            <span>WORKPOINT · MY LEAVES</span>
        </div>

    </section>

    <footer class="employee-leaves-footer">
        <span>
            © <?= date('Y') ?> WORKPOINT · WORK-FROM-HOME MONITORING SYSTEM
        </span>
        <span>My Leave Requests</span>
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

body {
    overflow-x: hidden;
}

#wpEmployeeLeaves {
    display: block;
    position: relative;
    width: calc(100% - 270px);
    margin-left: 270px;
    min-height: 100vh;
    overflow-x: hidden;
    color: #EAF2FF;
    background: #101E33;
    font-family: 'DM Sans', sans-serif;
    box-sizing: border-box;
}

#wpEmployeeLeaves *,
#wpEmployeeLeaves *::before,
#wpEmployeeLeaves *::after {
    box-sizing: border-box;
}

#wpEmployeeLeaves .employee-leaves-page {
    width: 100%;
    padding: 34px 38px 22px;
}

#wpEmployeeLeaves .employee-topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 18px;
    margin-bottom: 23px;
}

#wpEmployeeLeaves .employee-breadcrumb,
#wpEmployeeLeaves .employee-section-kicker {
    color: #8EACD1;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.5px;
}

#wpEmployeeLeaves .employee-breadcrumb span {
    color: #60A5FA;
    margin: 0 6px;
}

#wpEmployeeLeaves .employee-topbar h1 {
    margin: 7px 0 4px;
    color: #F4F8FF;
    font: 800 25px 'Manrope';
}

#wpEmployeeLeaves .employee-topbar p {
    margin: 0;
    color: #91A4BE;
    font-size: 11px;
}

#wpEmployeeLeaves .employee-profile {
    display: flex;
    align-items: center;
    gap: 10px;
}

#wpEmployeeLeaves .employee-date {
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

#wpEmployeeLeaves .employee-date i {
    color: #60A5FA;
}

#wpEmployeeLeaves .employee-avatar {
    width: 36px;
    height: 36px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    border-radius: 10px;
    background: linear-gradient(145deg,#2563EB,#60A5FA);
    color: white;
    font-weight: 800;
}

#wpEmployeeLeaves .employee-profile strong,
#wpEmployeeLeaves .employee-profile small {
    display: block;
}

#wpEmployeeLeaves .employee-profile strong {
    color: #F1F6FF;
    font-size: 10px;
}

#wpEmployeeLeaves .employee-profile small {
    color: #8DA4C1;
    font-size: 8px;
    margin-top: 4px;
}

#wpEmployeeLeaves .employee-alert {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 12px 15px;
    border-radius: 8px;
    margin-bottom: 16px;
    font-size: 10px;
    font-weight: 700;
}

#wpEmployeeLeaves .employee-alert.success {
    color: #86EFAC;
    background: rgba(34,197,94,.1);
    border: 1px solid rgba(34,197,94,.2);
}

#wpEmployeeLeaves .employee-alert.error {
    color: #FCA5A5;
    background: rgba(239,68,68,.1);
    border: 1px solid rgba(239,68,68,.2);
}

#wpEmployeeLeaves .employee-leave-summary {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 11px;
    margin-bottom: 17px;
}

#wpEmployeeLeaves .employee-leave-summary article {
    padding: 14px 16px;
    border: 1px solid rgba(148,180,220,.13);
    border-radius: 10px;
    background: linear-gradient(145deg,#172D49,#12243B);
}

#wpEmployeeLeaves .employee-leave-summary article span {
    display: block;
    color: #819AB8;
    font-size: 7px;
    font-weight: 800;
    letter-spacing: .8px;
}

#wpEmployeeLeaves .employee-leave-summary article strong {
    display: block;
    margin-top: 8px;
    color: #F4F8FF;
    font: 800 23px 'Manrope';
}

#wpEmployeeLeaves .employee-leave-form-panel,
#wpEmployeeLeaves .employee-leave-history {
    min-width: 0;
    padding: 19px;
    border: 1px solid rgba(148,180,220,.13);
    border-radius: 12px;
    background: linear-gradient(145deg,#152B46,#11243B);
}

#wpEmployeeLeaves .employee-panel-heading h3,
#wpEmployeeLeaves .employee-history-heading h3 {
    margin: 5px 0;
    color: #F0F5FF;
    font: 800 15px 'Manrope';
}

#wpEmployeeLeaves .employee-panel-heading p,
#wpEmployeeLeaves .employee-history-heading p {
    margin: 4px 0 0;
    color: #8FA4BF;
    font-size: 8px;
}

#wpEmployeeLeaves .leave-form-grid {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 0 13px;
    margin-top: 12px;
}

#wpEmployeeLeaves .leave-field {
    min-width: 0;
}

#wpEmployeeLeaves .leave-field label {
    display: block;
    margin: 10px 0 6px;
    color: #AFC3DD;
    font-size: 9px;
    font-weight: 700;
}

#wpEmployeeLeaves .leave-field input,
#wpEmployeeLeaves .leave-field select,
#wpEmployeeLeaves .leave-field textarea {
    display: block;
    width: 100%;
    min-width: 0;
    padding: 10px 11px;
    border: 1px solid rgba(148,180,220,.17);
    border-radius: 7px;
    outline: none;
    background: #10223A;
    color: #EAF2FF;
    font: 10px 'DM Sans',sans-serif;
}

#wpEmployeeLeaves .leave-field input:focus,
#wpEmployeeLeaves .leave-field select:focus,
#wpEmployeeLeaves .leave-field textarea:focus {
    border-color: #60A5FA;
}

#wpEmployeeLeaves .leave-field select option {
    background: #10223A;
    color: #EAF2FF;
}

#wpEmployeeLeaves .leave-reason-field {
    grid-column: 1 / -1;
}

#wpEmployeeLeaves .leave-field textarea {
    min-height: 65px;
    resize: vertical;
}

#wpEmployeeLeaves .leave-form-actions {
    display: flex;
    justify-content: flex-end;
    margin-top: 12px;
}

#wpEmployeeLeaves .leave-form-actions button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 35px;
    padding: 0 15px;
    border: 1px solid #2563EB;
    border-radius: 7px;
    background: #2563EB;
    color: white;
    font: 800 9px 'DM Sans';
    cursor: pointer;
}

#wpEmployeeLeaves .leave-form-actions button:hover {
    background: #1D4ED8;
}

#wpEmployeeLeaves .employee-leave-history {
    margin-top: 17px;
}

#wpEmployeeLeaves .employee-history-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
}

#wpEmployeeLeaves .employee-record-count {
    padding: 7px 9px;
    border: 1px solid rgba(96,165,250,.2);
    border-radius: 7px;
    background: rgba(59,130,246,.1);
    color: #A9CCF6;
    font-size: 7px;
    font-weight: 800;
    white-space: nowrap;
}

#wpEmployeeLeaves .employee-table-wrap {
    width: 100%;
    overflow-x: auto;
    margin-top: 15px;
}

#wpEmployeeLeaves .employee-leave-table {
    width: 100%;
    min-width: 650px;
    border-collapse: collapse;
}

#wpEmployeeLeaves .employee-leave-table th {
    padding: 12px 9px;
    background: rgba(7,22,43,.38);
    color: #819AB8;
    font-size: 7px;
    letter-spacing: .8px;
    text-align: left;
    white-space: nowrap;
}

#wpEmployeeLeaves .employee-leave-table td {
    padding: 12px 9px;
    border-bottom: 1px solid rgba(148,180,220,.1);
    color: #A8BBD3;
    font-size: 9px;
    vertical-align: middle;
}

#wpEmployeeLeaves .leave-type-name {
    color: #DCEBFF;
    font-size: 9px;
    font-weight: 700;
}

#wpEmployeeLeaves .leave-reason-cell {
    max-width: 170px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

#wpEmployeeLeaves .employee-leave-status {
    display: inline-flex;
    padding: 6px 9px;
    border-radius: 20px;
    font-size: 7px;
    font-weight: 800;
    white-space: nowrap;
}

#wpEmployeeLeaves .employee-leave-status.pending {
    color: #FCD34D;
    background: rgba(251,191,36,.12);
}

#wpEmployeeLeaves .employee-leave-status.approved {
    color: #6EE7B7;
    background: rgba(52,211,153,.12);
}

#wpEmployeeLeaves .employee-leave-status.rejected,
#wpEmployeeLeaves .employee-leave-status.cancelled {
    color: #FCA5A5;
    background: rgba(248,113,113,.12);
}

#wpEmployeeLeaves .leave-cancel-btn {
    padding: 6px 9px;
    border: 1px solid rgba(248,113,113,.2);
    border-radius: 6px;
    background: rgba(248,113,113,.1);
    color: #FCA5A5;
    font: 700 8px 'DM Sans';
    cursor: pointer;
}

#wpEmployeeLeaves .leave-no-action {
    color: #829AB8;
    font-size: 8px;
}

#wpEmployeeLeaves .employee-empty-row {
    padding: 35px !important;
    text-align: center;
}

#wpEmployeeLeaves .employee-empty-row i,
#wpEmployeeLeaves .employee-empty-row strong,
#wpEmployeeLeaves .employee-empty-row span {
    display: block;
}

#wpEmployeeLeaves .employee-empty-row i {
    color: #54749A;
    font-size: 22px;
    margin-bottom: 9px;
}

#wpEmployeeLeaves .employee-empty-row strong {
    color: #C9D9EF;
    font-size: 10px;
}

#wpEmployeeLeaves .employee-empty-row span {
    color: #829AB8;
    font-size: 8px;
    margin-top: 5px;
}

#wpEmployeeLeaves .employee-table-footer,
#wpEmployeeLeaves .employee-leaves-footer {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    color: #7188A5;
    font-size: 7px;
}

#wpEmployeeLeaves .employee-table-footer {
    padding-top: 12px;
    margin-top: 8px;
    border-top: 1px solid rgba(148,180,220,.1);
}

#wpEmployeeLeaves .employee-table-footer strong {
    color: #C7D9EF;
}

#wpEmployeeLeaves .employee-leaves-footer {
    padding: 18px 2px 0;
}

@media(max-width:1250px) {
    #wpEmployeeLeaves .leave-form-grid {
        grid-template-columns: repeat(2,minmax(0,1fr));
    }
}

@media(max-width:900px) {
    #wpEmployeeLeaves {
        width: calc(100% - 78px);
        margin-left: 78px;
    }

    #wpEmployeeLeaves .employee-leaves-page {
        padding: 28px 22px;
    }
}

@media(max-width:650px) {
    #wpEmployeeLeaves {
        width: 100%;
        margin-left: 0;
    }

    #wpEmployeeLeaves .employee-leaves-page {
        padding: 23px 15px;
    }

    #wpEmployeeLeaves .employee-topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    #wpEmployeeLeaves .employee-profile {
        flex-wrap: wrap;
    }

    #wpEmployeeLeaves .leave-form-grid {
        grid-template-columns: 1fr;
    }

    #wpEmployeeLeaves .leave-reason-field {
        grid-column: auto;
    }

    #wpEmployeeLeaves .leave-form-actions button {
        width: 100%;
    }

    #wpEmployeeLeaves .employee-table-footer,
    #wpEmployeeLeaves .employee-leaves-footer {
        flex-direction: column;
    }
}
</style>

<script>
(function () {
    const startDate = document.getElementById('start_date');
    const endDate = document.getElementById('end_date');

    if (startDate && endDate) {
        startDate.addEventListener('change', function () {
            endDate.min = startDate.value;

            if (endDate.value && endDate.value < startDate.value) {
                endDate.value = startDate.value;
            }
        });
    }
})();
</script>
