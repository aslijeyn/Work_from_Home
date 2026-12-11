
<?php
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

$conn = db();
$adminId = currentUserId();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['admin_tasks_csrf'])) {
    $_SESSION['admin_tasks_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['admin_tasks_csrf'];
$message = '';
$messageType = 'success';

function taskEscape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function taskRedirect() {
    header('Location: tasks.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['admin_tasks_csrf'], $submittedToken)) {
        die('Invalid request. Please refresh the page and try again.');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'update') {
        $taskId = (int)($_POST['task_id'] ?? 0);
        $assignedTo = (int)($_POST['assigned_to'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $priority = $_POST['priority'] ?? 'Medium';
        $status = $_POST['status'] ?? 'Pending';
        $startDate = $_POST['start_date'] ?: null;
        $dueDate = $_POST['due_date'] ?: null;
        $adminRemarks = trim($_POST['admin_remarks'] ?? '');

        $validPriorities = ['Low', 'Medium', 'High', 'Urgent'];
        $validStatuses = ['Pending', 'In Progress', 'Completed', 'On Hold', 'Cancelled'];

        if ($assignedTo <= 0 || $title === '') {
            $_SESSION['task_flash'] = [
                'type' => 'error',
                'message' => 'Please complete the required fields.'
            ];
            taskRedirect();
        }

        if (!in_array($priority, $validPriorities, true) ||
            !in_array($status, $validStatuses, true)) {
            $_SESSION['task_flash'] = [
                'type' => 'error',
                'message' => 'Invalid priority or status.'
            ];
            taskRedirect();
        }

        $employeeCheck = $conn->prepare(
            "SELECT id FROM users WHERE id = ? AND role = 'employee' LIMIT 1"
        );
        $employeeCheck->bind_param('i', $assignedTo);
        $employeeCheck->execute();
        $employeeCheck->store_result();

        if ($employeeCheck->num_rows === 0) {
            $employeeCheck->close();

            $_SESSION['task_flash'] = [
                'type' => 'error',
                'message' => 'Selected employee was not found.'
            ];
            taskRedirect();
        }

        $employeeCheck->close();

        if ($action === 'create') {
            $completedAt = $status === 'Completed' ? date('Y-m-d H:i:s') : null;

            $stmt = $conn->prepare(
                "INSERT INTO tasks
                (assigned_to, assigned_by, title, description, priority, status,
                 start_date, due_date, completed_at, admin_remarks)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                'iissssssss',
                $assignedTo,
                $adminId,
                $title,
                $description,
                $priority,
                $status,
                $startDate,
                $dueDate,
                $completedAt,
                $adminRemarks
            );

            if ($stmt->execute()) {
                $_SESSION['task_flash'] = [
                    'type' => 'success',
                    'message' => 'Task created and assigned successfully.'
                ];
            } else {
                $_SESSION['task_flash'] = [
                    'type' => 'error',
                    'message' => 'Unable to create task. Please try again.'
                ];
            }

            $stmt->close();
        } else {
            $completedAt = $status === 'Completed' ? date('Y-m-d H:i:s') : null;

            $stmt = $conn->prepare(
                "UPDATE tasks
                 SET assigned_to = ?, title = ?, description = ?, priority = ?,
                     status = ?, start_date = ?, due_date = ?, completed_at = ?,
                     admin_remarks = ?
                 WHERE id = ?"
            );

            $stmt->bind_param(
                'issssssssi',
                $assignedTo,
                $title,
                $description,
                $priority,
                $status,
                $startDate,
                $dueDate,
                $completedAt,
                $adminRemarks,
                $taskId
            );

            if ($stmt->execute()) {
                $_SESSION['task_flash'] = [
                    'type' => 'success',
                    'message' => 'Task details updated successfully.'
                ];
            } else {
                $_SESSION['task_flash'] = [
                    'type' => 'error',
                    'message' => 'Unable to update task.'
                ];
            }

            $stmt->close();
        }

        taskRedirect();
    }

    if ($action === 'delete') {
        $taskId = (int)($_POST['task_id'] ?? 0);

        $stmt = $conn->prepare("DELETE FROM tasks WHERE id = ?");
        $stmt->bind_param('i', $taskId);

        $_SESSION['task_flash'] = $stmt->execute()
            ? ['type' => 'success', 'message' => 'Task deleted successfully.']
            : ['type' => 'error', 'message' => 'Unable to delete task.'];

        $stmt->close();
        taskRedirect();
    }

    if ($action === 'update_status') {
        $taskId = (int)($_POST['task_id'] ?? 0);
        $newStatus = $_POST['status'] ?? '';

        $validStatuses = ['Pending', 'In Progress', 'Completed', 'On Hold', 'Cancelled'];

        if (in_array($newStatus, $validStatuses, true)) {
            $completedAt = $newStatus === 'Completed' ? date('Y-m-d H:i:s') : null;

            $stmt = $conn->prepare(
                "UPDATE tasks SET status = ?, completed_at = ? WHERE id = ?"
            );
            $stmt->bind_param('ssi', $newStatus, $completedAt, $taskId);

            $_SESSION['task_flash'] = $stmt->execute()
                ? ['type' => 'success', 'message' => 'Task status updated.']
                : ['type' => 'error', 'message' => 'Unable to update status.'];

            $stmt->close();
        }

        taskRedirect();
    }
}

if (isset($_SESSION['task_flash'])) {
    $message = $_SESSION['task_flash']['message'];
    $messageType = $_SESSION['task_flash']['type'];
    unset($_SESSION['task_flash']);
}

$employees = [];
$employeeResult = $conn->query(
    "SELECT id, name, email FROM users
     WHERE role = 'employee'
     ORDER BY name ASC"
);

if ($employeeResult) {
    while ($row = $employeeResult->fetch_assoc()) {
        $employees[] = $row;
    }
}

$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';
$priorityFilter = $_GET['priority'] ?? '';

$sql = "
    SELECT
        t.*,
        employee.name AS employee_name,
        employee.email AS employee_email,
        admin.name AS admin_name
    FROM tasks t
    LEFT JOIN users employee ON employee.id = t.assigned_to
    LEFT JOIN users admin ON admin.id = t.assigned_by
    WHERE 1 = 1
";

$params = [];
$types = '';

if ($search !== '') {
    $sql .= " AND (t.title LIKE ? OR employee.name LIKE ?)";
    $searchTerm = '%' . $search . '%';
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $types .= 'ss';
}

if (in_array($statusFilter, ['Pending', 'In Progress', 'Completed', 'On Hold', 'Cancelled'], true)) {
    $sql .= " AND t.status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}

if (in_array($priorityFilter, ['Low', 'Medium', 'High', 'Urgent'], true)) {
    $sql .= " AND t.priority = ?";
    $params[] = $priorityFilter;
    $types .= 's';
}

$sql .= " ORDER BY t.created_at DESC";

$stmt = $conn->prepare($sql);

if ($params) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

$tasks = [];
while ($row = $result->fetch_assoc()) {
    $tasks[] = $row;
}
$stmt->close();

$counts = [
    'total' => 0,
    'Pending' => 0,
    'In Progress' => 0,
    'Completed' => 0,
    'On Hold' => 0,
    'Cancelled' => 0
];

$countResult = $conn->query(
    "SELECT status, COUNT(*) AS total FROM tasks GROUP BY status"
);

if ($countResult) {
    while ($row = $countResult->fetch_assoc()) {
        $status = $row['status'];
        $counts['total'] += (int)$row['total'];

        if (isset($counts[$status])) {
            $counts[$status] = (int)$row['total'];
        }
    }
}

$editTask = null;

if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];

    $editStmt = $conn->prepare("SELECT * FROM tasks WHERE id = ? LIMIT 1");
    $editStmt->bind_param('i', $editId);
    $editStmt->execute();

    $editResult = $editStmt->get_result();
    $editTask = $editResult->fetch_assoc();

    $editStmt->close();
}

function taskStatusClass($status) {
    return match ($status) {
        'Completed' => 'completed',
        'In Progress' => 'progress',
        'On Hold' => 'hold',
        'Cancelled' => 'cancelled',
        default => 'pending'
    };
}

function taskPriorityClass($priority) {
    return match ($priority) {
        'Urgent' => 'urgent',
        'High' => 'high',
        'Low' => 'low',
        default => 'medium'
    };
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Task Management | WorkPoint</title>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
*{box-sizing:border-box}
body{margin:0;background:#0b1930;color:#eaf1ff;font-family:'DM Sans',sans-serif}
.main-content{width:calc(100% - 270px);margin-left:270px;padding:32px 36px;min-height:100vh}
.page-heading{display:flex;justify-content:space-between;align-items:center;gap:18px;margin-bottom:28px}
.eyebrow{color:#60a5fa;font-size:11px;font-weight:800;letter-spacing:2px;text-transform:uppercase}
h1{font:800 29px 'Manrope',sans-serif;margin:7px 0}
.subtitle{color:#91a6c4;font-size:13px}
.primary-btn{border:0;background:linear-gradient(135deg,#2563eb,#1d4ed8);color:white;padding:12px 19px;border-radius:10px;font-weight:800;cursor:pointer;text-decoration:none;font-size:13px;box-shadow:0 8px 24px #2563eb35}
.stats{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:13px;margin-bottom:24px}
.stat{background:linear-gradient(145deg,#142c4c,#10233f);border:1px solid #254367;border-radius:14px;padding:17px}
.stat-label{font-size:11px;color:#91a6c4;font-weight:700}
.stat-number{font:800 25px 'Manrope';margin-top:10px;color:#f3f7ff}
.panel{background:#10233f;border:1px solid #254367;border-radius:16px;padding:22px;margin-bottom:22px}
.panel-title{font:800 16px 'Manrope';margin:0 0 18px}
.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:15px}
.field{display:flex;flex-direction:column;gap:7px}
.field.full{grid-column:1/-1}
.field label{font-size:11px;color:#a9bdd8;font-weight:700}
.field input,.field select,.field textarea,.filter-input{width:100%;background:#0b1930;border:1px solid #294665;border-radius:9px;padding:11px 12px;color:#edf4ff;font:13px 'DM Sans';outline:none}
.field input:focus,.field select:focus,.field textarea:focus,.filter-input:focus{border-color:#3b82f6}
.field textarea{min-height:85px;resize:vertical}
.field select option{background:#10233f}
.form-actions{display:flex;gap:10px;margin-top:18px}
.secondary-btn{background:#1a3557;color:#dbeafe;border:1px solid #355579;padding:11px 17px;border-radius:9px;text-decoration:none;font-size:12px;font-weight:700;cursor:pointer}
.alert{padding:13px 16px;border-radius:10px;margin-bottom:18px;font-size:13px}
.alert.success{background:#123b36;border:1px solid #247a69;color:#9af0d8}
.alert.error{background:#49252d;border:1px solid #8f3c4b;color:#ffc2cb}
.filters{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:18px}
.filters .filter-input{max-width:240px}
.filters select{max-width:180px}
.table-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:850px}
th{text-align:left;color:#8098b8;font-size:10px;text-transform:uppercase;letter-spacing:1px;padding:13px 12px;border-bottom:1px solid #294665}
td{padding:15px 12px;border-bottom:1px solid #203b5c;font-size:12px;color:#dce8f8;vertical-align:middle}
.task-title{font-weight:800;color:#f2f6ff;font-size:13px}
.subtext{color:#8199b8;font-size:11px;margin-top:5px}
.pill{display:inline-block;padding:5px 9px;border-radius:20px;font-size:10px;font-weight:800;white-space:nowrap}
.pending{background:#3b321b;color:#f8d77b}
.progress{background:#172f58;color:#93c5fd}
.completed{background:#123b36;color:#86efcf}
.hold{background:#3b2b4c;color:#d8b4fe}
.cancelled{background:#49252d;color:#fda4af}
.urgent{background:#49252d;color:#fda4af}
.high{background:#49301f;color:#fdba74}
.medium{background:#172f58;color:#93c5fd}
.low{background:#1e3b36;color:#86efcf}
.action-row{display:flex;gap:7px;align-items:center;flex-wrap:wrap}
.small-btn{border:1px solid #355579;background:#193555;color:#dbeafe;padding:7px 9px;border-radius:7px;text-decoration:none;font-size:10px;font-weight:800;cursor:pointer}
.delete-btn{background:#42232d;border-color:#743746;color:#ffc0c8}
.status-form select{background:#0b1930;border:1px solid #355579;color:#dbeafe;padding:7px;border-radius:7px;font-size:10px}
.empty{text-align:center;padding:45px 15px;color:#91a6c4}
.empty strong{display:block;color:#eaf1ff;font-size:15px;margin-bottom:7px}
@media(max-width:1200px){.stats{grid-template-columns:repeat(3,1fr)}}
@media(max-width:900px){.main-content{width:calc(100% - 78px);margin-left:78px;padding:25px 20px}}
@media(max-width:650px){.main-content{width:100%;margin-left:0;padding:20px 14px}.page-heading{align-items:flex-start;flex-direction:column}.stats{grid-template-columns:repeat(2,1fr)}.form-grid{grid-template-columns:1fr}.field.full{grid-column:auto}}
</style>
</head>

<body>

<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<main class="main-content">

    <div class="page-heading">
        <div>
            <div class="eyebrow">Workforce Operations</div>
            <h1>Task Management</h1>
            <div class="subtitle">Create, assign, and monitor employee tasks.</div>
        </div>

        <a href="#task-form" class="primary-btn">+ Create New Task</a>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alert <?= taskEscape($messageType) ?>">
            <?= taskEscape($message) ?>
        </div>
    <?php endif; ?>

    <section class="stats">
        <div class="stat">
            <div class="stat-label">TOTAL TASKS</div>
            <div class="stat-number"><?= $counts['total'] ?></div>
        </div>
        <div class="stat">
            <div class="stat-label">PENDING</div>
            <div class="stat-number"><?= $counts['Pending'] ?></div>
        </div>
        <div class="stat">
            <div class="stat-label">IN PROGRESS</div>
            <div class="stat-number"><?= $counts['In Progress'] ?></div>
        </div>
        <div class="stat">
            <div class="stat-label">COMPLETED</div>
            <div class="stat-number"><?= $counts['Completed'] ?></div>
        </div>
        <div class="stat">
            <div class="stat-label">ON HOLD</div>
            <div class="stat-number"><?= $counts['On Hold'] ?></div>
        </div>
        <div class="stat">
            <div class="stat-label">CANCELLED</div>
            <div class="stat-number"><?= $counts['Cancelled'] ?></div>
        </div>
    </section>

    <section class="panel" id="task-form">
        <h2 class="panel-title">
            <?= $editTask ? 'Edit Task Details' : 'Create and Assign a Task' ?>
        </h2>

        <?php if (empty($employees)): ?>
            <div class="alert error">No employee accounts found. Create an employee account first.</div>
        <?php else: ?>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= taskEscape($csrfToken) ?>">
            <input type="hidden" name="action" value="<?= $editTask ? 'update' : 'create' ?>">
            <?php if ($editTask): ?>
                <input type="hidden" name="task_id" value="<?= (int)$editTask['id'] ?>">
            <?php endif; ?>

            <div class="form-grid">
                <div class="field">
                    <label>ASSIGN TO EMPLOYEE *</label>
                    <select name="assigned_to" required>
                        <option value="">Select employee</option>
                        <?php foreach ($employees as $employee): ?>
                            <option value="<?= (int)$employee['id'] ?>"
                                <?= (int)($editTask['assigned_to'] ?? 0) === (int)$employee['id'] ? 'selected' : '' ?>>
                                <?= taskEscape($employee['name']) ?> — <?= taskEscape($employee['email']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label>TASK TITLE *</label>
                    <input type="text" name="title" maxlength="200" required
                        placeholder="Enter task title"
                        value="<?= taskEscape($editTask['title'] ?? '') ?>">
                </div>

                <div class="field full">
                    <label>TASK DESCRIPTION</label>
                    <textarea name="description" placeholder="Describe the task and expected output..."><?= taskEscape($editTask['description'] ?? '') ?></textarea>
                </div>

                <div class="field">
                    <label>PRIORITY</label>
                    <select name="priority">
                        <?php foreach (['Low', 'Medium', 'High', 'Urgent'] as $priority): ?>
                            <option value="<?= $priority ?>"
                                <?= ($editTask['priority'] ?? 'Medium') === $priority ? 'selected' : '' ?>>
                                <?= $priority ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label>STATUS</label>
                    <select name="status">
                        <?php foreach (['Pending', 'In Progress', 'Completed', 'On Hold', 'Cancelled'] as $status): ?>
                            <option value="<?= $status ?>"
                                <?= ($editTask['status'] ?? 'Pending') === $status ? 'selected' : '' ?>>
                                <?= $status ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label>START DATE</label>
                    <input type="date" name="start_date"
                        value="<?= taskEscape($editTask['start_date'] ?? '') ?>">
                </div>

                <div class="field">
                    <label>DUE DATE</label>
                    <input type="date" name="due_date"
                        value="<?= taskEscape($editTask['due_date'] ?? '') ?>">
                </div>

                <div class="field full">
                    <label>ADMIN REMARKS</label>
                    <textarea name="admin_remarks" placeholder="Optional instructions or remarks for the employee..."><?= taskEscape($editTask['admin_remarks'] ?? '') ?></textarea>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="primary-btn">
                    <?= $editTask ? 'Save Changes' : 'Assign Task' ?>
                </button>

                <?php if ($editTask): ?>
                    <a href="tasks.php" class="secondary-btn">Cancel Editing</a>
                <?php endif; ?>
            </div>
        </form>
        <?php endif; ?>
    </section>

    <section class="panel">
        <h2 class="panel-title">Assigned Tasks</h2>

        <form method="GET" class="filters">
            <input class="filter-input" type="text" name="search"
                placeholder="Search task or employee..."
                value="<?= taskEscape($search) ?>">

            <select class="filter-input" name="status">
                <option value="">All Statuses</option>
                <?php foreach (['Pending', 'In Progress', 'Completed', 'On Hold', 'Cancelled'] as $status): ?>
                    <option value="<?= $status ?>" <?= $statusFilter === $status ? 'selected' : '' ?>>
                        <?= $status ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select class="filter-input" name="priority">
                <option value="">All Priorities</option>
                <?php foreach (['Low', 'Medium', 'High', 'Urgent'] as $priority): ?>
                    <option value="<?= $priority ?>" <?= $priorityFilter === $priority ? 'selected' : '' ?>>
                        <?= $priority ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="secondary-btn">Apply Filters</button>
            <a href="tasks.php" class="secondary-btn">Reset</a>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Task</th>
                        <th>Assigned Employee</th>
                        <th>Priority</th>
                        <th>Status</th>
                        <th>Due Date</th>
                        <th>Assigned By</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($tasks)): ?>
                    <tr>
                        <td colspan="7" class="empty">
                            <strong>No tasks found</strong>
                            Create a task using the form above.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($tasks as $task): ?>
                        <tr>
                            <td>
                                <div class="task-title"><?= taskEscape($task['title']) ?></div>
                                <div class="subtext">
                                    <?= taskEscape(mb_strimwidth($task['description'] ?? '', 0, 65, '...')) ?>
                                </div>
                            </td>

                            <td>
                                <?= taskEscape($task['employee_name'] ?? 'Unknown Employee') ?>
                                <div class="subtext"><?= taskEscape($task['employee_email'] ?? '') ?></div>
                            </td>

                            <td>
                                <span class="pill <?= taskPriorityClass($task['priority'] ?? 'Medium') ?>">
                                    <?= taskEscape($task['priority'] ?? 'Medium') ?>
                                </span>
                            </td>

                            <td>
                                <span class="pill <?= taskStatusClass($task['status'] ?? 'Pending') ?>">
                                    <?= taskEscape($task['status'] ?? 'Pending') ?>
                                </span>
                            </td>

                            <td>
                                <?= !empty($task['due_date']) ? date('M d, Y', strtotime($task['due_date'])) : '—' ?>
                            </td>

                            <td><?= taskEscape($task['admin_name'] ?? 'Administrator') ?></td>

                            <td>
                                <div class="action-row">
                                    <a class="small-btn" href="tasks.php?edit=<?= (int)$task['id'] ?>#task-form">Edit</a>

                                    <form method="POST" class="status-form">
                                        <input type="hidden" name="csrf_token" value="<?= taskEscape($csrfToken) ?>">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>">

                                        <select name="status" onchange="this.form.submit()">
                                            <?php foreach (['Pending', 'In Progress', 'Completed', 'On Hold', 'Cancelled'] as $status): ?>
                                                <option value="<?= $status ?>" <?= $task['status'] === $status ? 'selected' : '' ?>>
                                                    <?= $status ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </form>

                                    <form method="POST" onsubmit="return confirm('Are you sure you want to delete this task?');">
                                        <input type="hidden" name="csrf_token" value="<?= taskEscape($csrfToken) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>">
                                        <button type="submit" class="small-btn delete-btn">Delete</button>
                                    </form>
                                </div>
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
