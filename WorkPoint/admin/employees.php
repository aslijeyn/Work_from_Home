
<?php
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

$conn = db();

if (empty($_SESSION['employees_csrf'])) {
    $_SESSION['employees_csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['employees_csrf'];
$message = '';
$messageType = 'success';

function employeeEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function employeeRedirect(): void
{
    header('Location: employees.php');
    exit;
}

function generateEmployeeNumber(mysqli $conn, int $employeeId): string
{
    $number = 'WP-' . str_pad((string)$employeeId, 5, '0', STR_PAD_LEFT);

    $check = $conn->prepare(
        "SELECT id FROM employee_profiles WHERE employee_number = ? LIMIT 1"
    );
    $check->bind_param('s', $number);
    $check->execute();
    $exists = $check->get_result()->num_rows > 0;
    $check->close();

    if (!$exists) {
        return $number;
    }

    do {
        $number = 'WP-' . $employeeId . '-' . strtoupper(bin2hex(random_bytes(4)));

        $check = $conn->prepare(
            "SELECT id FROM employee_profiles WHERE employee_number = ? LIMIT 1"
        );
        $check->bind_param('s', $number);
        $check->execute();
        $exists = $check->get_result()->num_rows > 0;
        $check->close();

    } while ($exists);

    return $number;
}

/* =========================================
   SAVE EMPLOYEE / UPDATE EMPLOYEE
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($csrf, $_POST['csrf_token'] ?? '')) {

        $message = 'Your session has expired. Please try again.';
        $messageType = 'error';

    } else {

        $action = $_POST['action'] ?? '';

        if ($action === 'save') {

            $id = (int)($_POST['employee_id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $department = trim($_POST['department'] ?? '');
            $position = trim($_POST['position'] ?? '');
            $password = $_POST['password'] ?? '';
            $status = $_POST['status'] ?? 'active';

            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $message = 'Please provide a valid employee name and email.';
                $messageType = 'error';

            } elseif (!in_array($status, ['active', 'inactive'], true)) {
                $message = 'Invalid employee status.';
                $messageType = 'error';

            } elseif ($id === 0 && strlen($password) < 8) {
                $message = 'New employee passwords must contain at least 8 characters.';
                $messageType = 'error';

            } elseif ($id > 0 && $password !== '' && strlen($password) < 8) {
                $message = 'A new password must contain at least 8 characters.';
                $messageType = 'error';

            } else {

                try {

                    $check = $conn->prepare(
                        "SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1"
                    );

                    $check->bind_param('si', $email, $id);
                    $check->execute();

                    $duplicate = $check->get_result()->num_rows > 0;
                    $check->close();

                    if ($duplicate) {
                        throw new Exception('That email address is already registered.');
                    }

                    $conn->begin_transaction();

                    if ($id > 0) {

                        $verify = $conn->prepare(
                            "SELECT id FROM users
                             WHERE id = ? AND role = 'employee'
                             LIMIT 1"
                        );

                        $verify->bind_param('i', $id);
                        $verify->execute();

                        $employeeExists = $verify->get_result()->num_rows > 0;
                        $verify->close();

                        if (!$employeeExists) {
                            throw new Exception('Employee account not found.');
                        }

                        if ($password !== '') {

                            $hash = password_hash($password, PASSWORD_DEFAULT);

                            $stmt = $conn->prepare(
                                "UPDATE users
                                 SET name = ?, email = ?, password = ?, status = ?
                                 WHERE id = ? AND role = 'employee'"
                            );

                            $stmt->bind_param(
                                'ssssi',
                                $name,
                                $email,
                                $hash,
                                $status,
                                $id
                            );

                        } else {

                            $stmt = $conn->prepare(
                                "UPDATE users
                                 SET name = ?, email = ?, status = ?
                                 WHERE id = ? AND role = 'employee'"
                            );

                            $stmt->bind_param(
                                'sssi',
                                $name,
                                $email,
                                $status,
                                $id
                            );
                        }

                        $stmt->execute();
                        $stmt->close();

                        $employeeId = $id;

                    } else {

                        $hash = password_hash($password, PASSWORD_DEFAULT);
                        $role = 'employee';

                        $stmt = $conn->prepare(
                            "INSERT INTO users (name, email, password, role, status)
                             VALUES (?, ?, ?, ?, ?)"
                        );

                        $stmt->bind_param(
                            'sssss',
                            $name,
                            $email,
                            $hash,
                            $role,
                            $status
                        );

                        $stmt->execute();

                        $employeeId = (int)$conn->insert_id;
                        $stmt->close();
                    }

                    /* SAVE EMPLOYEE PROFILE */

                    $profileCheck = $conn->prepare(
                        "SELECT id FROM employee_profiles
                         WHERE user_id = ?
                         LIMIT 1"
                    );

                    $profileCheck->bind_param('i', $employeeId);
                    $profileCheck->execute();

                    $profileExists = $profileCheck->get_result()->num_rows > 0;
                    $profileCheck->close();

                    if ($profileExists) {

                        $profile = $conn->prepare(
                            "UPDATE employee_profiles
                             SET department = ?, position = ?
                             WHERE user_id = ?"
                        );

                        $profile->bind_param(
                            'ssi',
                            $department,
                            $position,
                            $employeeId
                        );

                        $profile->execute();
                        $profile->close();

                    } else {

                        $employeeNumber = generateEmployeeNumber($conn, $employeeId);

                        $profile = $conn->prepare(
                            "INSERT INTO employee_profiles
                             (user_id, employee_number, department, position)
                             VALUES (?, ?, ?, ?)"
                        );

                        $profile->bind_param(
                            'isss',
                            $employeeId,
                            $employeeNumber,
                            $department,
                            $position
                        );

                        $profile->execute();
                        $profile->close();
                    }

                    $conn->commit();

                    $_SESSION['employees_message'] = $id > 0
                        ? 'Employee information updated successfully.'
                        : 'New employee account created successfully.';

                    $_SESSION['employees_message_type'] = 'success';

                    employeeRedirect();

                } catch (Throwable $e) {

                    try {
                        $conn->rollback();
                    } catch (Throwable $rollbackError) {
                    }

                    error_log('Employee Save Error: ' . $e->getMessage());

                    if (
                        strpos($e->getMessage(), 'already registered') !== false ||
                        strpos($e->getMessage(), 'not found') !== false
                    ) {
                        $message = $e->getMessage();
                    } else {
                        $message = 'Unable to save employee information. Please check the database structure and try again.';
                    }

                    $messageType = 'error';
                }
            }
        }

        /* CHANGE EMPLOYEE STATUS */

        elseif ($action === 'toggle_status') {

            $id = (int)($_POST['employee_id'] ?? 0);
            $newStatus = $_POST['new_status'] ?? '';

            if ($id > 0 && in_array($newStatus, ['active', 'inactive'], true)) {

                try {

                    $stmt = $conn->prepare(
                        "UPDATE users
                         SET status = ?
                         WHERE id = ? AND role = 'employee'"
                    );

                    $stmt->bind_param('si', $newStatus, $id);
                    $stmt->execute();
                    $stmt->close();

                    $_SESSION['employees_message'] = 'Employee status updated successfully.';
                    $_SESSION['employees_message_type'] = 'success';

                    employeeRedirect();

                } catch (Throwable $e) {

                    error_log('Employee Status Error: ' . $e->getMessage());

                    $message = 'Unable to update employee status.';
                    $messageType = 'error';
                }
            }
        }
    }
}

/* =========================================
   SESSION MESSAGE
========================================= */

if (isset($_SESSION['employees_message'])) {
    $message = $_SESSION['employees_message'];
    $messageType = $_SESSION['employees_message_type'] ?? 'success';

    unset(
        $_SESSION['employees_message'],
        $_SESSION['employees_message_type']
    );
}

/* =========================================
   SEARCH AND FILTER
========================================= */

$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? 'all';
$departmentFilter = trim($_GET['department'] ?? '');

$conditions = ["u.role = 'employee'"];
$params = [];
$types = '';

if ($search !== '') {

    $conditions[] = "(u.name LIKE ? OR u.email LIKE ? OR ep.department LIKE ? OR ep.position LIKE ?)";

    $term = "%$search%";

    array_push($params, $term, $term, $term, $term);
    $types .= 'ssss';
}

if (in_array($statusFilter, ['active', 'inactive'], true)) {
    $conditions[] = "u.status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}

if ($departmentFilter !== '') {
    $conditions[] = "ep.department = ?";
    $params[] = $departmentFilter;
    $types .= 's';
}

$where = implode(' AND ', $conditions);

/* =========================================
   EMPLOYEE LIST
========================================= */

$sql = "
    SELECT
        u.id,
        u.name,
        u.email,
        u.status,
        u.created_at,
        u.last_login,
        ep.department,
        ep.position,
        ep.employee_number
    FROM users u
    LEFT JOIN employee_profiles ep ON ep.user_id = u.id
    WHERE $where
    ORDER BY u.created_at DESC
";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$employees = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* =========================================
   EMPLOYEE STATISTICS
========================================= */

$totalEmployees = (int)$conn->query(
    "SELECT COUNT(*) FROM users WHERE role = 'employee'"
)->fetch_row()[0];

$activeEmployees = (int)$conn->query(
    "SELECT COUNT(*) FROM users
     WHERE role = 'employee' AND status = 'active'"
)->fetch_row()[0];

$inactiveEmployees = $totalEmployees - $activeEmployees;

/* =========================================
   DEPARTMENT LIST
========================================= */

$departments = [];

$departmentResult = $conn->query(
    "SELECT DISTINCT department
     FROM employee_profiles
     WHERE department IS NOT NULL
     AND department != ''
     ORDER BY department"
);

while ($row = $departmentResult->fetch_assoc()) {
    $departments[] = $row['department'];
}

$adminUser = currentUser();
$adminName = $adminUser['name'] ?? 'Administrator';

require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="wp-main" id="wpEmployeesPage">

    <div class="employee-page">

        <header class="employee-topbar">
            <div>
                <div class="employee-breadcrumb">WORKFORCE <span>/</span> EMPLOYEES</div>
                <h1>Employee Management</h1>
                <p>Manage your workforce, employee accounts, and team information.</p>
            </div>

            <div class="employee-top-actions">

                <div class="employee-date">
                    <span>▦</span>
                    <?= date('F d, Y') ?>
                </div>

                <div class="employee-admin">
                    <div class="employee-admin-avatar">
                        <?= employeeEscape(strtoupper(substr($adminName, 0, 1))) ?>
                    </div>

                    <div>
                        <strong><?= employeeEscape($adminName) ?></strong>
                        <small>System Administrator</small>
                    </div>
                </div>

            </div>
        </header>

        <?php if ($message): ?>
            <div class="employee-alert <?= $messageType === 'error' ? 'alert-error' : 'alert-success' ?>">
                <span><?= $messageType === 'error' ? '!' : '✓' ?></span>
                <?= employeeEscape($message) ?>
            </div>
        <?php endif; ?>

        <!-- HERO -->

        <section class="employee-hero">

            <div class="employee-hero-content">

                <div class="employee-hero-label">
                    <span></span> WORKFORCE DIRECTORY
                </div>

                <h2>Your people.<br>Your organization.</h2>

                <p>
                    Keep employee information organized in one place.
                    Manage account access, update team details, and maintain
                    an accurate workforce directory.
                </p>

                <button type="button" class="employee-add-button" onclick="openEmployeeModal()">
                    <span>＋</span> Add New Employee
                </button>

            </div>

            <div class="employee-hero-visual">

                <div class="employee-visual-circle circle-one"></div>
                <div class="employee-visual-circle circle-two"></div>
                <div class="employee-visual-circle circle-three"></div>

                <div class="employee-visual-center">
                    <strong><?= number_format($totalEmployees) ?></strong>
                    <span>TEAM MEMBERS</span>
                </div>

                <div class="employee-visual-tag tag-one">WORKFORCE</div>
                <div class="employee-visual-tag tag-two">MANAGEMENT</div>

            </div>

        </section>

        <!-- STATISTICS -->

        <section class="employee-stats">

            <article class="employee-stat">
                <div class="employee-stat-top">
                    <span class="stat-icon icon-blue">♙</span>
                    <span class="stat-caption">ALL ACCOUNTS</span>
                </div>

                <strong><?= number_format($totalEmployees) ?></strong>
                <p>Total Employees</p>
                <div class="stat-bottom">Registered workforce accounts</div>
            </article>

            <article class="employee-stat">
                <div class="employee-stat-top">
                    <span class="stat-icon icon-green">✓</span>
                    <span class="stat-caption">AVAILABLE</span>
                </div>

                <strong><?= number_format($activeEmployees) ?></strong>
                <p>Active Employees</p>
                <div class="stat-bottom">Accounts currently enabled</div>
            </article>

            <article class="employee-stat">
                <div class="employee-stat-top">
                    <span class="stat-icon icon-orange">Ⅱ</span>
                    <span class="stat-caption">DISABLED</span>
                </div>

                <strong><?= number_format($inactiveEmployees) ?></strong>
                <p>Inactive Employees</p>
                <div class="stat-bottom">Accounts currently disabled</div>
            </article>

        </section>

        <!-- EMPLOYEE DIRECTORY -->

        <section class="employee-directory">

            <div class="directory-heading">

                <div>
                    <div class="directory-eyebrow">TEAM DATABASE</div>
                    <h3>Employee directory</h3>
                    <p>Browse and manage registered employee accounts.</p>
                </div>

                <div class="directory-count">
                    <strong><?= count($employees) ?></strong>
                    <span>RESULTS</span>
                </div>

            </div>

            <!-- FILTERS -->

            <form method="GET" class="employee-filters">

                <div class="employee-search">
                    <span>⌕</span>

                    <input
                        type="search"
                        name="search"
                        value="<?= employeeEscape($search) ?>"
                        placeholder="Search name, email, department..."
                    >
                </div>

                <select name="status">
                    <option value="all">All Statuses</option>
                    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>

                <select name="department">
                    <option value="">All Departments</option>

                    <?php foreach ($departments as $department): ?>
                        <option
                            value="<?= employeeEscape($department) ?>"
                            <?= $departmentFilter === $department ? 'selected' : '' ?>
                        >
                            <?= employeeEscape($department) ?>
                        </option>
                    <?php endforeach; ?>

                </select>

                <button type="submit" class="filter-button">Filter</button>
                <a href="employees.php" class="reset-button">Reset</a>

            </form>

            <!-- TABLE -->

            <div class="employee-table-wrap">

                <table class="employee-table">

                    <thead>
                        <tr>
                            <th>EMPLOYEE</th>
                            <th>DEPARTMENT</th>
                            <th>POSITION</th>
                            <th>DATE JOINED</th>
                            <th>LAST LOGIN</th>
                            <th>STATUS</th>
                            <th>ACTIONS</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($employees as $employee): ?>

                            <?php
                            $initials = strtoupper(substr($employee['name'] ?? 'E', 0, 1));

                            $employeeData = [
                                'id' => (int)$employee['id'],
                                'name' => $employee['name'],
                                'email' => $employee['email'],
                                'department' => $employee['department'] ?? '',
                                'position' => $employee['position'] ?? '',
                                'status' => $employee['status']
                            ];
                            ?>

                            <tr>

                                <td>
                                    <div class="employee-table-person">

                                        <div class="person-avatar">
                                            <?= employeeEscape($initials) ?>
                                        </div>

                                        <div class="person-details">
                                            <strong><?= employeeEscape($employee['name']) ?></strong>
                                            <small><?= employeeEscape($employee['email']) ?></small>
                                        </div>

                                    </div>
                                </td>

                                <td>
                                    <?= employeeEscape($employee['department'] ?: 'Unassigned') ?>
                                </td>

                                <td>
                                    <?= employeeEscape($employee['position'] ?: 'Not specified') ?>
                                </td>

                                <td>
                                    <?= !empty($employee['created_at'])
                                        ? date('M d, Y', strtotime($employee['created_at']))
                                        : '—' ?>
                                </td>

                                <td>
                                    <?= !empty($employee['last_login'])
                                        ? date('M d, Y', strtotime($employee['last_login']))
                                        : 'Never' ?>
                                </td>

                                <td>
                                    <span class="employee-status <?= $employee['status'] === 'active' ? 'status-active' : 'status-inactive' ?>">
                                        <i></i>
                                        <?= employeeEscape(ucfirst($employee['status'])) ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="employee-actions">

                                        <button
                                            type="button"
                                            class="action-edit"
                                            onclick='editEmployee(<?= json_encode($employeeData, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'
                                            title="Edit employee"
                                        >✎</button>

                                        <form
                                            method="POST"
                                            class="status-form"
                                            onsubmit="return confirm('Change this employee account status?')"
                                        >

                                            <input type="hidden" name="csrf_token" value="<?= employeeEscape($csrf) ?>">
                                            <input type="hidden" name="action" value="toggle_status">
                                            <input type="hidden" name="employee_id" value="<?= (int)$employee['id'] ?>">

                                            <input
                                                type="hidden"
                                                name="new_status"
                                                value="<?= $employee['status'] === 'active' ? 'inactive' : 'active' ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="<?= $employee['status'] === 'active' ? 'action-disable' : 'action-enable' ?>"
                                                title="<?= $employee['status'] === 'active' ? 'Deactivate' : 'Activate' ?>"
                                            >
                                                <?= $employee['status'] === 'active' ? 'Ⅱ' : '✓' ?>
                                            </button>

                                        </form>

                                    </div>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                        <?php if (!$employees): ?>

                            <tr>
                                <td colspan="7">

                                    <div class="employee-empty">
                                        <div>♙</div>
                                        <strong>No employees found</strong>
                                        <p>Try changing your search or add a new employee account.</p>

                                        <button type="button" onclick="openEmployeeModal()">
                                            Add Employee
                                        </button>
                                    </div>

                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <div class="directory-footer">
                <span>Showing <strong><?= count($employees) ?></strong> employee(s)</span>
                <span>WORKPOINT · EMPLOYEE DIRECTORY</span>
            </div>

        </section>

        <footer class="employee-footer">
            <span>© <?= date('Y') ?> WORKPOINT · WORKFORCE INTELLIGENCE PLATFORM</span>
            <span>Employee Management</span>
        </footer>

    </div>

</main>

<!-- EMPLOYEE MODAL -->

<div class="employee-modal" id="employeeModal">

    <div class="employee-modal-backdrop" onclick="closeEmployeeModal()"></div>

    <div class="employee-modal-box">

        <div class="modal-heading">

            <div>
                <div class="directory-eyebrow">WORKFORCE MANAGEMENT</div>
                <h3 id="employeeModalTitle">Add New Employee</h3>
                <p>Enter the employee's account and team information.</p>
            </div>

            <button type="button" class="modal-close" onclick="closeEmployeeModal()">×</button>

        </div>

        <form method="POST" class="employee-form">

            <input type="hidden" name="csrf_token" value="<?= employeeEscape($csrf) ?>">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="employee_id" id="employeeId" value="0">

            <div class="form-section-label">PERSONAL INFORMATION</div>

            <div class="form-field">
                <label>Full Name <span>*</span></label>
                <input
                    type="text"
                    name="name"
                    id="employeeName"
                    maxlength="150"
                    required
                    placeholder="Enter employee's full name"
                >
            </div>

            <div class="form-field">
                <label>Email Address <span>*</span></label>
                <input
                    type="email"
                    name="email"
                    id="employeeEmail"
                    maxlength="150"
                    required
                    placeholder="employee@example.com"
                >
            </div>

            <div class="form-section-label form-section-spaced">EMPLOYMENT DETAILS</div>

            <div class="form-two-columns">

                <div class="form-field">
                    <label>Department</label>
                    <input
                        type="text"
                        name="department"
                        id="employeeDepartment"
                        maxlength="100"
                        placeholder="e.g. IT Department"
                    >
                </div>

                <div class="form-field">
                    <label>Position</label>
                    <input
                        type="text"
                        name="position"
                        id="employeePosition"
                        maxlength="100"
                        placeholder="e.g. Developer"
                    >
                </div>

            </div>

            <div class="form-field">
                <label>Password <span id="passwordRequired">*</span></label>

                <input
                    type="password"
                    name="password"
                    id="employeePassword"
                    minlength="8"
                    placeholder="At least 8 characters"
                >

                <small id="passwordHint">Required for new employee accounts.</small>
            </div>

            <div class="form-field">
                <label>Account Status</label>

                <select name="status" id="employeeStatus">
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
            </div>

            <div class="modal-actions">
                <button type="button" class="modal-cancel" onclick="closeEmployeeModal()">Cancel</button>
                <button type="submit" class="modal-save" id="employeeSaveButton">Create Employee</button>
            </div>

        </form>

    </div>

</div>

<!-- JAVASCRIPT -->

<script>
const employeeModal = document.getElementById('employeeModal');

function openEmployeeModal() {

    document.getElementById('employeeModalTitle').textContent = 'Add New Employee';

    document.getElementById('employeeId').value = '0';
    document.getElementById('employeeName').value = '';
    document.getElementById('employeeEmail').value = '';
    document.getElementById('employeeDepartment').value = '';
    document.getElementById('employeePosition').value = '';

    document.getElementById('employeePassword').value = '';
    document.getElementById('employeePassword').required = true;

    document.getElementById('passwordRequired').style.display = 'inline';

    document.getElementById('passwordHint').textContent =
        'Required for new employee accounts.';

    document.getElementById('employeeStatus').value = 'active';

    document.getElementById('employeeSaveButton').textContent = 'Create Employee';

    employeeModal.classList.add('show');
    document.body.style.overflow = 'hidden';
}

function editEmployee(employee) {

    document.getElementById('employeeModalTitle').textContent = 'Edit Employee';

    document.getElementById('employeeId').value = employee.id;
    document.getElementById('employeeName').value = employee.name;
    document.getElementById('employeeEmail').value = employee.email;

    document.getElementById('employeeDepartment').value = employee.department || '';
    document.getElementById('employeePosition').value = employee.position || '';

    document.getElementById('employeePassword').value = '';
    document.getElementById('employeePassword').required = false;

    document.getElementById('passwordRequired').style.display = 'none';

    document.getElementById('passwordHint').textContent =
        'Leave blank to keep the current password.';

    document.getElementById('employeeStatus').value = employee.status;

    document.getElementById('employeeSaveButton').textContent = 'Save Changes';

    employeeModal.classList.add('show');
    document.body.style.overflow = 'hidden';
}

function closeEmployeeModal() {

    employeeModal.classList.remove('show');
    document.body.style.overflow = '';
}

document.addEventListener('keydown', function(event) {

    if (event.key === 'Escape') {
        closeEmployeeModal();
    }

});
</script>

<!-- CSS DESIGN -->

<style>
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap');

#wpEmployeesPage {
    --navy: #09172B;
    --blue: #2563EB;
    --electric: #60A5FA;

    width: calc(100% - 270px);
    margin-left: 270px;
    min-height: 100vh;
    background: #101E33;
    color: #EAF2FF;
    font-family: 'DM Sans', sans-serif;
    box-sizing: border-box;
    overflow-x: hidden;
}

#wpEmployeesPage *,
#wpEmployeesPage *::before,
#wpEmployeesPage *::after {
    box-sizing: border-box;
}

#wpEmployeesPage .employee-page {
    width: 100%;
    max-width: 1700px;
    padding: 27px 30px 22px;
    margin: 0 auto;
}

/* TOPBAR */

#wpEmployeesPage .employee-topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 18px;
    margin-bottom: 24px;
}

#wpEmployeesPage .employee-breadcrumb,
#wpEmployeesPage .directory-eyebrow {
    color: #8EACD1;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.6px;
}

#wpEmployeesPage .employee-breadcrumb span {
    color: #60A5FA;
    margin: 0 6px;
}

#wpEmployeesPage .employee-topbar h1 {
    font: 800 25px 'Manrope', sans-serif;
    color: #F4F8FF;
    margin: 7px 0 4px;
    letter-spacing: -.7px;
}

#wpEmployeesPage .employee-topbar p {
    color: #91A4BE;
    margin: 0;
    font-size: 11px;
}

#wpEmployeesPage .employee-top-actions {
    display: flex;
    align-items: center;
    gap: 20px;
}

#wpEmployeesPage .employee-date {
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

#wpEmployeesPage .employee-date span {
    color: #60A5FA;
}

#wpEmployeesPage .employee-admin {
    display: flex;
    align-items: center;
    gap: 10px;
}

#wpEmployeesPage .employee-admin-avatar {
    width: 38px;
    height: 38px;
    display: grid;
    place-items: center;
    border-radius: 11px;
    background: linear-gradient(145deg,#2563EB,#60A5FA);
    color: #fff;
    font-weight: 800;
}

#wpEmployeesPage .employee-admin strong,
#wpEmployeesPage .employee-admin small {
    display: block;
}

#wpEmployeesPage .employee-admin strong {
    color: #F1F6FF;
    font-size: 10px;
}

#wpEmployeesPage .employee-admin small {
    color: #8DA4C1;
    font-size: 9px;
    margin-top: 4px;
}

/* ALERT */

#wpEmployeesPage .employee-alert {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 15px;
    border-radius: 9px;
    margin-bottom: 17px;
    font-size: 10px;
}

#wpEmployeesPage .alert-success {
    color: #86EFAC;
    background: rgba(34,197,94,.10);
    border: 1px solid rgba(34,197,94,.2);
}

#wpEmployeesPage .alert-error {
    color: #FCA5A5;
    background: rgba(239,68,68,.10);
    border: 1px solid rgba(239,68,68,.2);
}

/* HERO */

#wpEmployeesPage .employee-hero {
    min-height: 230px;
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 29px 36px;
    border-radius: 16px;
    border: 1px solid rgba(130,180,240,.18);
    background: linear-gradient(110deg,#09172B 0%,#102C52 55%,#174A94 100%);
    box-shadow: 0 18px 40px rgba(0,0,0,.16);
}

#wpEmployeesPage .employee-hero-content {
    position: relative;
    z-index: 2;
    max-width: 550px;
}

#wpEmployeesPage .employee-hero-label {
    display: flex;
    align-items: center;
    gap: 9px;
    color: #A9CCF6;
    font-size: 9px;
    letter-spacing: 1.7px;
    font-weight: 800;
}

#wpEmployeesPage .employee-hero-label span {
    width: 7px;
    height: 7px;
    background: #60A5FA;
    border-radius: 50%;
    box-shadow: 0 0 0 5px rgba(96,165,250,.14);
}

#wpEmployeesPage .employee-hero h2 {
    font: 800 29px/1.15 'Manrope', sans-serif;
    color: #fff;
    letter-spacing: -1px;
    margin: 16px 0 9px;
}

#wpEmployeesPage .employee-hero p {
    max-width: 440px;
    color: #BDD0E8;
    font-size: 10px;
    line-height: 1.8;
    margin: 0;
}

#wpEmployeesPage .employee-add-button {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    margin-top: 19px;
    padding: 10px 15px;
    border: none;
    border-radius: 8px;
    background: #EAF3FF;
    color: #123B72;
    font-family: inherit;
    font-size: 10px;
    font-weight: 800;
    cursor: pointer;
    transition: .2s;
}

#wpEmployeesPage .employee-add-button:hover {
    background: white;
    transform: translateY(-2px);
}

#wpEmployeesPage .employee-add-button span {
    font-size: 16px;
}

#wpEmployeesPage .employee-hero-visual {
    width: 270px;
    height: 205px;
    position: absolute;
    right: 8%;
    top: 50%;
    transform: translateY(-50%);
}

#wpEmployeesPage .employee-visual-circle {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%,-50%);
    border: 1px solid rgba(191,219,254,.2);
    border-radius: 50%;
}

#wpEmployeesPage .circle-one {
    width: 105px;
    height: 105px;
}

#wpEmployeesPage .circle-two {
    width: 160px;
    height: 160px;
}

#wpEmployeesPage .circle-three {
    width: 215px;
    height: 215px;
}

#wpEmployeesPage .employee-visual-center {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%,-50%);
    width: 95px;
    height: 95px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    border-radius: 24px;
    background: linear-gradient(145deg,rgba(255,255,255,.19),rgba(255,255,255,.04));
    border: 1px solid rgba(255,255,255,.23);
    box-shadow: 0 12px 30px rgba(0,0,0,.2);
}

#wpEmployeesPage .employee-visual-center strong {
    color: #fff;
    font: 800 27px 'Manrope';
}

#wpEmployeesPage .employee-visual-center span {
    color: #C4DAF5;
    font-size: 7px;
    letter-spacing: 1px;
    font-weight: 800;
}

#wpEmployeesPage .employee-visual-tag {
    position: absolute;
    padding: 7px 9px;
    border-radius: 7px;
    background: #09172B;
    border: 1px solid rgba(191,219,254,.2);
    color: #A9CCF6;
    font-size: 7px;
    font-weight: 800;
    letter-spacing: .8px;
}

#wpEmployeesPage .tag-one {
    top: 18px;
    left: 0;
}

#wpEmployeesPage .tag-two {
    bottom: 18px;
    right: -8px;
}

/* STATISTICS */

#wpEmployeesPage .employee-stats {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: 13px;
    margin-top: 19px;
}

#wpEmployeesPage .employee-stat {
    min-width: 0;
    padding: 16px 18px;
    border: 1px solid rgba(148,180,220,.13);
    border-radius: 12px;
    background: linear-gradient(145deg,#172D49,#12243B);
    box-shadow: 0 7px 20px rgba(0,0,0,.10);
}

#wpEmployeesPage .employee-stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

#wpEmployeesPage .stat-icon {
    width: 31px;
    height: 31px;
    display: grid;
    place-items: center;
    border-radius: 9px;
    font-size: 15px;
}

#wpEmployeesPage .icon-blue {
    color: #93C5FD;
    background: rgba(59,130,246,.17);
}

#wpEmployeesPage .icon-green {
    color: #6EE7B7;
    background: rgba(52,211,153,.13);
}

#wpEmployeesPage .icon-orange {
    color: #FCD34D;
    background: rgba(251,191,36,.13);
}

#wpEmployeesPage .stat-caption {
    color: #819AB8;
    font-size: 7px;
    font-weight: 800;
    letter-spacing: 1px;
}

#wpEmployeesPage .employee-stat > strong {
    display: block;
    margin-top: 10px;
    color: #F4F8FF;
    font: 800 27px 'Manrope';
}

#wpEmployeesPage .employee-stat > p {
    margin: 2px 0 10px;
    color: #B8CBE2;
    font-size: 10px;
}

#wpEmployeesPage .stat-bottom {
    padding-top: 9px;
    border-top: 1px solid rgba(148,180,220,.11);
    color: #829AB8;
    font-size: 8px;
}

/* DIRECTORY */

#wpEmployeesPage .employee-directory {
    margin-top: 19px;
    padding: 20px;
    border: 1px solid rgba(148,180,220,.13);
    border-radius: 13px;
    background: linear-gradient(145deg,#152B46,#11243B);
    box-shadow: 0 7px 22px rgba(0,0,0,.10);
}

#wpEmployeesPage .directory-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
}

#wpEmployeesPage .directory-heading h3 {
    margin: 5px 0 0;
    color: #F0F5FF;
    font: 800 16px 'Manrope';
}

#wpEmployeesPage .directory-heading p {
    color: #8FA4BF;
    font-size: 9px;
    margin: 6px 0 0;
}

#wpEmployeesPage .directory-count {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    min-width: 57px;
    height: 48px;
    border: 1px solid rgba(96,165,250,.2);
    border-radius: 9px;
    background: rgba(59,130,246,.10);
}

#wpEmployeesPage .directory-count strong {
    color: #D9EAFE;
    font: 800 15px 'Manrope';
}

#wpEmployeesPage .directory-count span {
    color: #8FAED1;
    font-size: 6px;
    letter-spacing: 1px;
}

/* FILTERS */

#wpEmployeesPage .employee-filters {
    display: flex;
    align-items: center;
    gap: 9px;
    margin-top: 20px;
    padding: 12px;
    border: 1px solid rgba(148,180,220,.12);
    border-radius: 10px;
    background: rgba(7,22,43,.34);
}

#wpEmployeesPage .employee-search {
    flex: 1;
    min-width: 150px;
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 0 11px;
    border: 1px solid rgba(148,180,220,.16);
    border-radius: 8px;
    background: #10243D;
}

#wpEmployeesPage .employee-search span {
    color: #8EBDF0;
    font-size: 19px;
}

#wpEmployeesPage .employee-search input {
    width: 100%;
    min-width: 0;
    height: 36px;
    border: none;
    outline: none;
    background: transparent;
    color: #EAF2FF;
    font: 10px 'DM Sans';
}

#wpEmployeesPage .employee-search input::placeholder {
    color: #7188A5;
}

#wpEmployeesPage .employee-filters select {
    min-width: 120px;
    height: 38px;
    padding: 0 10px;
    border: 1px solid rgba(148,180,220,.16);
    border-radius: 8px;
    background: #10243D;
    color: #C9D9EF;
    font: 9px 'DM Sans';
    outline: none;
}

#wpEmployeesPage .filter-button,
#wpEmployeesPage .reset-button {
    height: 38px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0 13px;
    border-radius: 8px;
    font: 800 9px 'DM Sans';
    text-decoration: none;
    cursor: pointer;
}

#wpEmployeesPage .filter-button {
    border: 1px solid #2563EB;
    background: #2563EB;
    color: white;
}

#wpEmployeesPage .reset-button {
    border: 1px solid rgba(148,180,220,.18);
    background: transparent;
    color: #A9C1DF;
}

/* TABLE */

#wpEmployeesPage .employee-table-wrap {
    width: 100%;
    overflow-x: auto;
    margin-top: 15px;
}

#wpEmployeesPage .employee-table {
    width: 100%;
    min-width: 820px;
    border-collapse: collapse;
}

#wpEmployeesPage .employee-table th {
    padding: 12px 10px;
    background: rgba(7,22,43,.38);
    color: #819AB8;
    font-size: 7px;
    font-weight: 800;
    letter-spacing: 1px;
    text-align: left;
    white-space: nowrap;
}

#wpEmployeesPage .employee-table td {
    padding: 12px 10px;
    border-bottom: 1px solid rgba(148,180,220,.10);
    color: #A8BBD3;
    font-size: 9px;
    white-space: nowrap;
}

#wpEmployeesPage .employee-table tbody tr:last-child td {
    border-bottom: none;
}

#wpEmployeesPage .employee-table-person {
    display: flex;
    align-items: center;
    gap: 9px;
}

#wpEmployeesPage .person-avatar {
    width: 32px;
    height: 32px;
    flex: 0 0 32px;
    display: grid;
    place-items: center;
    border-radius: 9px;
    background: linear-gradient(145deg,#174A94,#60A5FA);
    color: white;
    font-size: 10px;
    font-weight: 800;
}

#wpEmployeesPage .person-details strong,
#wpEmployeesPage .person-details small {
    display: block;
}

#wpEmployeesPage .person-details strong {
    color: #E5EEFC;
    font-size: 9px;
}

#wpEmployeesPage .person-details small {
    color: #829AB8;
    font-size: 8px;
    margin-top: 4px;
}

#wpEmployeesPage .employee-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 9px;
    border-radius: 20px;
    font-size: 8px;
    font-weight: 800;
}

#wpEmployeesPage .employee-status i {
    width: 6px;
    height: 6px;
    border-radius: 50%;
}

#wpEmployeesPage .status-active {
    color: #86EFAC;
    background: rgba(34,197,94,.10);
}

#wpEmployeesPage .status-active i {
    background: #4ADE80;
}

#wpEmployeesPage .status-inactive {
    color: #FCA5A5;
    background: rgba(239,68,68,.10);
}

#wpEmployeesPage .status-inactive i {
    background: #F87171;
}

#wpEmployeesPage .employee-actions {
    display: flex;
    align-items: center;
    gap: 6px;
}

#wpEmployeesPage .employee-actions button {
    width: 28px;
    height: 28px;
    display: grid;
    place-items: center;
    border-radius: 7px;
    cursor: pointer;
    font-size: 12px;
    transition: .2s;
}

#wpEmployeesPage .action-edit {
    border: 1px solid rgba(96,165,250,.2);
    background: rgba(59,130,246,.12);
    color: #93C5FD;
}

#wpEmployeesPage .action-disable {
    border: 1px solid rgba(251,191,36,.2);
    background: rgba(251,191,36,.10);
    color: #FCD34D;
}

#wpEmployeesPage .action-enable {
    border: 1px solid rgba(52,211,153,.2);
    background: rgba(52,211,153,.10);
    color: #6EE7B7;
}

#wpEmployeesPage .employee-actions button:hover {
    transform: translateY(-2px);
    filter: brightness(1.2);
}

#wpEmployeesPage .status-form {
    margin: 0;
}

#wpEmployeesPage .employee-empty {
    padding: 40px 15px;
    text-align: center;
}

#wpEmployeesPage .employee-empty > div {
    font-size: 30px;
    color: #60A5FA;
}

#wpEmployeesPage .employee-empty strong {
    display: block;
    color: #EAF2FF;
    margin-top: 10px;
    font-size: 12px;
}

#wpEmployeesPage .employee-empty p {
    color: #829AB8;
    font-size: 9px;
}

#wpEmployeesPage .employee-empty button {
    margin-top: 8px;
    padding: 9px 14px;
    border: 0;
    border-radius: 7px;
    background: #2563EB;
    color: #fff;
    font-size: 9px;
    font-weight: 800;
    cursor: pointer;
}

#wpEmployeesPage .directory-footer {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    padding-top: 14px;
    margin-top: 5px;
    border-top: 1px solid rgba(148,180,220,.10);
    color: #819AB8;
    font-size: 8px;
}

#wpEmployeesPage .directory-footer strong {
    color: #D9EAFE;
}

#wpEmployeesPage .employee-footer {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    padding: 17px 2px 5px;
    color: #6F86A4;
    font-size: 7px;
    letter-spacing: .6px;
}

/* MODAL */

.employee-modal {
    position: fixed;
    inset: 0;
    z-index: 99999;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.employee-modal.show {
    display: flex;
}

.employee-modal-backdrop {
    position: absolute;
    inset: 0;
    background: rgba(2,10,22,.78);
    backdrop-filter: blur(5px);
}

.employee-modal-box {
    position: relative;
    z-index: 2;
    width: 100%;
    max-width: 520px;
    max-height: 90vh;
    overflow-y: auto;
    padding: 25px;
    border: 1px solid rgba(148,180,220,.18);
    border-radius: 15px;
    background: #142944;
    box-shadow: 0 25px 70px rgba(0,0,0,.4);
}

#wpEmployeesPage .modal-heading,
.employee-modal .modal-heading {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 15px;
    margin-bottom: 22px;
}

.employee-modal .modal-heading h3 {
    color: #F0F5FF;
    font: 800 19px 'Manrope';
    margin: 6px 0;
}

.employee-modal .modal-heading p {
    color: #91A4BE;
    font-size: 9px;
    margin: 0;
}

.employee-modal .modal-close {
    width: 30px;
    height: 30px;
    border: 1px solid rgba(148,180,220,.18);
    border-radius: 8px;
    background: #1B3554;
    color: #D9EAFE;
    font-size: 20px;
    cursor: pointer;
}

.employee-modal .form-section-label {
    color: #8EBDF0;
    font-size: 8px;
    font-weight: 800;
    letter-spacing: 1.2px;
    margin-bottom: 13px;
}

.employee-modal .form-section-spaced {
    margin-top: 21px;
}

.employee-modal .form-field {
    margin-bottom: 15px;
}

.employee-modal .form-field label {
    display: block;
    color: #C8D9EF;
    font-size: 9px;
    font-weight: 700;
    margin-bottom: 7px;
}

.employee-modal .form-field label span {
    color: #F87171;
}

.employee-modal .form-field input,
.employee-modal .form-field select {
    width: 100%;
    height: 39px;
    padding: 0 12px;
    outline: none;
    border: 1px solid rgba(148,180,220,.18);
    border-radius: 8px;
    background: #0E2037;
    color: #EAF2FF;
    font: 10px 'DM Sans';
}

.employee-modal .form-field input:focus,
.employee-modal .form-field select:focus {
    border-color: #60A5FA;
    box-shadow: 0 0 0 3px rgba(96,165,250,.10);
}

.employee-modal .form-field input::placeholder {
    color: #6F86A4;
}

.employee-modal .form-field small {
    display: block;
    color: #829AB8;
    font-size: 8px;
    margin-top: 6px;
}

.employee-modal .form-two-columns {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 12px;
}

.employee-modal .modal-actions {
    display: flex;
    justify-content: flex-end;
    gap: 9px;
    padding-top: 12px;
    margin-top: 10px;
    border-top: 1px solid rgba(148,180,220,.12);
}

.employee-modal .modal-actions button {
    min-height: 38px;
    padding: 0 15px;
    border-radius: 8px;
    font: 800 9px 'DM Sans';
    cursor: pointer;
}

.employee-modal .modal-cancel {
    border: 1px solid rgba(148,180,220,.2);
    background: transparent;
    color: #B9CCE3;
}

.employee-modal .modal-save {
    border: 1px solid #2563EB;
    background: #2563EB;
    color: white;
}

.employee-modal .modal-save:hover {
    background: #1D4ED8;
}

/* RESPONSIVE */

@media (max-width: 1100px) {

    #wpEmployeesPage {
        width: calc(100% - 230px);
        margin-left: 230px;
    }

    #wpEmployeesPage .employee-page {
        padding: 22px 20px;
    }

    #wpEmployeesPage .employee-hero-visual {
        right: 3%;
        opacity: .7;
    }

    #wpEmployeesPage .employee-filters {
        flex-wrap: wrap;
    }

    #wpEmployeesPage .employee-search {
        flex-basis: 100%;
    }
}

@media (max-width: 760px) {

    #wpEmployeesPage {
        width: 100%;
        margin-left: 0;
    }

    #wpEmployeesPage .employee-page {
        padding: 18px 13px;
    }

    #wpEmployeesPage .employee-topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    #wpEmployeesPage .employee-top-actions {
        width: 100%;
        justify-content: space-between;
    }

    #wpEmployeesPage .employee-hero {
        min-height: 230px;
        padding: 23px;
    }

    #wpEmployeesPage .employee-hero-visual {
        right: -90px;
        opacity: .25;
    }

    #wpEmployeesPage .employee-hero-content {
        max-width: 100%;
    }

    #wpEmployeesPage .employee-stats {
        grid-template-columns: 1fr;
    }

    #wpEmployeesPage .employee-directory {
        padding: 14px;
    }

    #wpEmployeesPage .employee-filters {
        align-items: stretch;
    }

    #wpEmployeesPage .employee-filters select {
        flex: 1;
    }

    #wpEmployeesPage .employee-footer {
        flex-direction: column;
    }
}

@media (max-width: 480px) {

    .employee-modal {
        padding: 10px;
    }

    .employee-modal-box {
        padding: 18px;
    }

    .employee-modal .form-two-columns {
        grid-template-columns: 1fr;
        gap: 0;
    }

    #wpEmployeesPage .employee-date {
        font-size: 8px;
        padding: 9px;
    }

    #wpEmployeesPage .employee-admin strong {
        font-size: 9px;
    }

    #wpEmployeesPage .employee-admin small {
        font-size: 8px;
    }
}
</style>
