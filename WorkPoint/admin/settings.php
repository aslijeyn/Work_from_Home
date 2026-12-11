
<?php
require_once __DIR__ . '/../includes/config.php';
requireAdmin();

$conn = db();
$adminId = currentUserId();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['settings_csrf'])) {
    $_SESSION['settings_csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['settings_csrf'];
$message = '';
$messageType = 'success';

$sections = [
    'general' => [
        'title' => 'General Settings',
        'description' => 'Manage WorkPoint system information and preferences.',
        'icon' => 'settings',
        'fields' => [
            'system_name' => ['System Name', 'text', 'WorkPoint'],
            'system_description' => ['System Description', 'textarea', 'Work-from-Home Monitoring System'],
            'organization_name' => ['Organization Name', 'text', ''],
            'company_email' => ['Company Email', 'email', ''],
            'company_contact' => ['Contact Number', 'text', ''],
            'company_address' => ['Company Address', 'textarea', ''],
            'timezone' => ['Time Zone', 'select', 'Asia/Manila', ['Asia/Manila'=>'Asia/Manila','Asia/Singapore'=>'Asia/Singapore','UTC'=>'UTC']],
            'date_format' => ['Date Format', 'select', 'M d, Y', ['M d, Y'=>'Dec 09, 2026','F d, Y'=>'December 09, 2026','Y-m-d'=>'2026-12-09','d/m/Y'=>'09/12/2026']]
        ]
    ],
    'employees' => [
        'title' => 'Employee Management',
        'description' => 'Configure employee account preferences.',
        'icon' => 'users',
        'fields' => [
            'allow_employee_registration' => ['Allow Employee Registration', 'toggle', '0'],
            'default_employee_status' => ['Default Employee Status', 'select', 'Active', ['Active'=>'Active','Inactive'=>'Inactive']],
            'require_employee_profile' => ['Require Complete Employee Profile', 'toggle', '1'],
            'employee_account_note' => ['Employee Account Note', 'textarea', 'Contact the administrator for account assistance.']
        ]
    ],
    'notifications' => [
        'title' => 'Notification Settings',
        'description' => 'Configure notification preferences.',
        'icon' => 'bell',
        'fields' => [
            'notifications_enabled' => ['Enable System Notifications', 'toggle', '1'],
            'notify_task' => ['Task Notifications', 'toggle', '1'],
            'notify_attendance' => ['Attendance Notifications', 'toggle', '1'],
            'notify_leave' => ['Leave Request Notifications', 'toggle', '1'],
            'notify_announcement' => ['Announcement Notifications', 'toggle', '1'],
            'notify_system' => ['System Notifications', 'toggle', '1']
        ]
    ],
    'attendance' => [
        'title' => 'Attendance Settings',
        'description' => 'Configure standard work schedules.',
        'icon' => 'calendar',
        'fields' => [
            'work_start_time' => ['Standard Time In', 'time', '08:00'],
            'work_end_time' => ['Standard Time Out', 'time', '17:00'],
            'attendance_grace_period' => ['Grace Period (Minutes)', 'number', '15', 0, 180],
            'required_daily_hours' => ['Required Daily Work Hours', 'number', '8', 1, 24],
            'allow_early_time_in' => ['Allow Early Time In', 'toggle', '1'],
            'allow_overtime' => ['Allow Overtime Recording', 'toggle', '1']
        ]
    ],
    'tasks' => [
        'title' => 'Task Settings',
        'description' => 'Configure task management preferences.',
        'icon' => 'clipboard',
        'fields' => [
            'default_task_priority' => ['Default Task Priority', 'select', 'Medium', ['Low'=>'Low','Medium'=>'Medium','High'=>'High','Urgent'=>'Urgent']],
            'default_task_status' => ['Default Task Status', 'select', 'Pending', ['Pending'=>'Pending','In Progress'=>'In Progress']],
            'task_reminders_enabled' => ['Enable Task Reminder Preference', 'toggle', '1'],
            'task_reminder_days' => ['Reminder Before Due Date (Days)', 'number', '1', 0, 30],
            'require_task_description' => ['Require Task Description', 'toggle', '1']
        ]
    ],
    'leave' => [
        'title' => 'Leave Settings',
        'description' => 'Configure employee leave request preferences.',
        'icon' => 'calendar',
        'fields' => [
            'leave_requests_enabled' => ['Enable Leave Requests', 'toggle', '1'],
            'maximum_leave_days' => ['Maximum Leave Days Per Request', 'number', '15', 1, 365],
            'require_leave_reason' => ['Require Leave Reason', 'toggle', '1'],
            'leave_approval_required' => ['Require Admin Approval', 'toggle', '1'],
            'leave_policy_note' => ['Leave Policy Note', 'textarea', 'All leave requests are subject to administrator review.']
        ]
    ],
    'security' => [
        'title' => 'Security Settings',
        'description' => 'Manage account security preferences.',
        'icon' => 'shield',
        'fields' => [
            'minimum_password_length' => ['Minimum Password Length', 'number', '8', 8, 64],
            'session_timeout_minutes' => ['Session Timeout (Minutes)', 'number', '60', 5, 1440],
            'maximum_login_attempts' => ['Maximum Login Attempts Preference', 'number', '5', 1, 20],
            'require_strong_password' => ['Require Strong Password Preference', 'toggle', '1']
        ]
    ],
    'maintenance' => [
        'title' => 'System Maintenance',
        'description' => 'Manage maintenance and data retention preferences.',
        'icon' => 'database',
        'fields' => [
            'maintenance_mode' => ['Maintenance Mode Preference', 'toggle', '0'],
            'activity_log_retention_days' => ['Activity Log Retention (Days)', 'number', '365', 1, 3650],
            'maintenance_message' => ['Maintenance Message', 'textarea', 'WorkPoint is currently undergoing maintenance. Please try again later.']
        ]
    ]
];

function getSetting($conn, $key, $default = '')
{
    $stmt = $conn->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1");
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ? $row['setting_value'] : $default;
}

function addSettingsLog($conn, $adminId, $section, $action, $description)
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;

    $stmt = $conn->prepare("
        INSERT INTO settings_audit_logs
        (admin_id, setting_section, action, description, ip_address)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->bind_param('issss', $adminId, $section, $action, $description, $ip);
    $stmt->execute();
    $stmt->close();
}

function settingsIcon($name)
{
    $icons = [
        'settings' => '<path d="M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8z"/><path d="m19.4 15 .1.1 1.4 1.1-1.4 2.4-1.7-.6a8 8 0 0 1-1.4.8l-.3 1.8h-2.8l-.3-1.8a8 8 0 0 1-1.4-.8l-1.7.6-1.4-2.4 1.4-1.1a8 8 0 0 1 0-1.7l-1.4-1.1 1.4-2.4 1.7.6a8 8 0 0 1 1.4-.8l.3-1.8h2.8l.3 1.8a8 8 0 0 1 1.4.8l1.7-.6 1.4 2.4-1.4 1.1a8 8 0 0 1 0 1.7z"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'bell' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'clipboard' => '<rect x="4" y="4" width="16" height="18" rx="2"/><path d="M9 4V2h6v2M8 10h8M8 14h8M8 18h5"/>',
        'shield' => '<path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/><path d="m9 12 2 2 4-4"/>',
        'database' => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14a9 3 0 0 0 18 0V5M3 12a9 3 0 0 0 18 0"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M5 21a7 7 0 0 1 14 0"/>',
        'history' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l4 2"/>'
    ];

    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . ($icons[$name] ?? '') . '</svg>';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($csrf, $_POST['csrf_token'] ?? '')) {
            throw new Exception('Invalid security token. Refresh the page and try again.');
        }

        $action = $_POST['action'] ?? '';

        if ($action === 'save_settings') {
            $section = $_POST['section'] ?? '';

            if (!isset($sections[$section])) {
                throw new Exception('Invalid settings section.');
            }

            $conn->begin_transaction();

            foreach ($sections[$section]['fields'] as $key => $field) {
                $label = $field[0];
                $type = $field[1];
                $default = $field[2];

                if ($type === 'toggle') {
                    $value = isset($_POST[$key]) ? '1' : '0';
                } else {
                    $value = trim($_POST[$key] ?? $default);

                    if ($type === 'number') {
                        $min = $field[3] ?? 0;
                        $max = $field[4] ?? 999999;
                        $value = (string) max($min, min($max, (int) $value));
                    }

                    if ($type === 'email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                        throw new Exception('Invalid email address for ' . $label . '.');
                    }

                    if ($type === 'select' && !array_key_exists($value, $field[3])) {
                        throw new Exception('Invalid selection for ' . $label . '.');
                    }
                }

                $stmt = $conn->prepare("
                    INSERT INTO system_settings (setting_key, setting_value, updated_by)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                    setting_value = VALUES(setting_value),
                    updated_by = VALUES(updated_by)
                ");
                $stmt->bind_param('ssi', $key, $value, $adminId);
                $stmt->execute();
                $stmt->close();
            }

            addSettingsLog($conn, $adminId, $sections[$section]['title'], 'Updated Settings', 'Updated ' . $sections[$section]['title'] . '.');

            $conn->commit();
            $message = $sections[$section]['title'] . ' saved successfully.';
        }

        elseif ($action === 'update_profile') {
            $name = trim($_POST['admin_name'] ?? '');
            $email = trim($_POST['admin_email'] ?? '');
            $currentPassword = $_POST['current_password'] ?? '';
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('Enter a valid name and email address.');
            }

            $stmt = $conn->prepare("SELECT password FROM users WHERE id = ? AND role = 'admin' LIMIT 1");
            $stmt->bind_param('i', $adminId);
            $stmt->execute();
            $account = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$account) {
                throw new Exception('Admin account not found.');
            }

            if ($newPassword !== '') {
                if (!password_verify($currentPassword, $account['password'])) {
                    throw new Exception('Your current password is incorrect.');
                }

                if (strlen($newPassword) < 8) {
                    throw new Exception('New password must contain at least 8 characters.');
                }

                if ($newPassword !== $confirmPassword) {
                    throw new Exception('New password confirmation does not match.');
                }

                $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET name = ?, email = ?, password = ? WHERE id = ? AND role = 'admin'");
                $stmt->bind_param('sssi', $name, $email, $hash, $adminId);
            } else {
                $stmt = $conn->prepare("UPDATE users SET name = ?, email = ? WHERE id = ? AND role = 'admin'");
                $stmt->bind_param('ssi', $name, $email, $adminId);
            }

            $stmt->execute();
            $stmt->close();

            if (isset($_SESSION['user'])) {
                $_SESSION['user']['name'] = $name;
                $_SESSION['user']['email'] = $email;
            }

            addSettingsLog($conn, $adminId, 'Admin Profile', 'Updated Profile', 'Administrator profile information updated.');
            $message = 'Admin profile updated successfully.';
        }

        elseif ($action === 'export_settings') {
            $result = $conn->query("SELECT setting_key, setting_value, updated_at FROM system_settings ORDER BY setting_key");

            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename=workpoint-settings-' . date('Y-m-d') . '.csv');

            $output = fopen('php://output', 'w');
            fputcsv($output, ['Setting', 'Value', 'Last Updated']);

            while ($row = $result->fetch_assoc()) {
                fputcsv($output, $row);
            }

            fclose($output);
            exit;
        }

        elseif ($action === 'clear_old_logs') {
            $days = max(1, min(3650, (int) ($_POST['retention_days'] ?? 365)));

            $stmt = $conn->prepare("DELETE FROM settings_audit_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
            $stmt->bind_param('i', $days);
            $stmt->execute();
            $deleted = $stmt->affected_rows;
            $stmt->close();

            addSettingsLog($conn, $adminId, 'Maintenance', 'Cleaned Audit Logs', "Deleted {$deleted} old settings audit log records.");
            $message = $deleted . ' old settings audit log records deleted.';
        }

    } catch (Throwable $e) {
        try {
            $conn->rollback();
        } catch (Throwable $ignored) {
        }

        $message = $e->getMessage();
        $messageType = 'error';
    }
}

$adminStmt = $conn->prepare("SELECT name, email FROM users WHERE id = ? LIMIT 1");
$adminStmt->bind_param('i', $adminId);
$adminStmt->execute();
$adminProfile = $adminStmt->get_result()->fetch_assoc() ?: ['name'=>'', 'email'=>''];
$adminStmt->close();

$activeSection = $_GET['section'] ?? 'general';

if (!isset($sections[$activeSection]) && !in_array($activeSection, ['profile', 'audit', 'maintenance-tools'], true)) {
    $activeSection = 'general';
}

$auditResult = $conn->query("
    SELECT l.*, u.name AS admin_name
    FROM settings_audit_logs l
    LEFT JOIN users u ON u.id = l.admin_id
    ORDER BY l.created_at DESC
    LIMIT 100
");

$auditRows = $auditResult ? $auditResult->fetch_all(MYSQLI_ASSOC) : [];

include __DIR__ . '/../includes/sidebar.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Settings | WorkPoint</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">

<style>
:root {
    --navy: #0B1930;
    --navy2: #102746;
    --navy3: #16365D;
    --blue: #2563EB;
    --blue2: #1D4ED8;
    --blue-light: #60A5FA;
    --bg: #0B1930;
    --panel: #10233F;
    --panel2: #142C4C;
    --text: #F8FAFC;
    --muted: #94A3B8;
    --border: #1E3A5F;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: var(--bg);
    font-family: 'DM Sans', sans-serif;
    color: var(--text);
}

.settings-main {
    width: calc(100% - 270px);
    margin-left: 270px;
    padding: 34px 38px 50px;
    min-height: 100vh;
    background: var(--bg);
}

.settings-header {
    margin-bottom: 27px;
}

.settings-header h1 {
    font: 800 29px 'Manrope', sans-serif;
    margin: 0 0 7px;
    color: #FFFFFF;
}

.settings-header p {
    margin: 0;
    color: var(--muted);
    font-size: 14px;
}

.header-label {
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 1.5px;
    color: var(--blue-light);
    margin-bottom: 8px;
}

.settings-layout {
    display: grid;
    grid-template-columns: 245px minmax(0, 1fr);
    gap: 22px;
    align-items: start;
}

.settings-nav,
.settings-panel {
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: 17px;
    box-shadow: 0 8px 25px rgba(0, 0, 0, .16);
}

.settings-nav {
    padding: 12px;
    position: sticky;
    top: 22px;
}

.nav-caption {
    padding: 12px 11px 8px;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.2px;
    color: #647D9D;
}

.settings-nav a {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 11px 12px;
    border-radius: 10px;
    text-decoration: none;
    color: #A8B8CC;
    font-size: 13px;
    font-weight: 700;
    margin: 2px 0;
    transition: .2s ease;
}

.settings-nav a svg {
    width: 17px;
    height: 17px;
    flex-shrink: 0;
}

.settings-nav a:hover {
    background: #17365D;
    color: #FFFFFF;
}

.settings-nav a.active {
    background: #1D4B86;
    color: #FFFFFF;
    box-shadow: inset 3px 0 var(--blue-light);
}

.settings-panel {
    padding: 27px;
    min-width: 0;
}

.panel-heading {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    padding-bottom: 22px;
    border-bottom: 1px solid var(--border);
    margin-bottom: 23px;
}

.panel-icon {
    width: 45px;
    height: 45px;
    border-radius: 13px;
    background: #1B3D68;
    color: var(--blue-light);
    display: grid;
    place-items: center;
    flex-shrink: 0;
}

.panel-icon svg {
    width: 22px;
    height: 22px;
}

.panel-heading h2 {
    font: 800 19px 'Manrope', sans-serif;
    margin: 1px 0 5px;
    color: #FFFFFF;
}

.panel-heading p {
    font-size: 13px;
    color: var(--muted);
    margin: 0;
    line-height: 1.5;
}

.field-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 19px;
}

.field {
    min-width: 0;
}

.field.full {
    grid-column: 1 / -1;
}

.field label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    color: #CBD5E1;
    margin-bottom: 8px;
}

.field input,
.field select,
.field textarea {
    width: 100%;
    border: 1px solid #294768;
    background: #0B1D35;
    border-radius: 9px;
    padding: 11px 12px;
    font: 500 13px 'DM Sans', sans-serif;
    color: #F8FAFC;
    outline: none;
    transition: .2s ease;
}

.field input:focus,
.field select:focus,
.field textarea:focus {
    border-color: var(--blue-light);
    box-shadow: 0 0 0 3px rgba(37, 99, 235, .18);
    background: #102746;
}

.field input::placeholder,
.field textarea::placeholder {
    color: #64748B;
}

.field select option {
    background: #10233F;
    color: #FFFFFF;
}

.field textarea {
    min-height: 95px;
    resize: vertical;
}

.toggle-field {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 14px 15px;
    border: 1px solid var(--border);
    border-radius: 11px;
    background: #142C4C;
    min-height: 54px;
}

.toggle-field label {
    margin: 0;
    font-size: 13px;
    color: #DCE6F2;
}

.toggle-field input {
    width: 18px;
    height: 18px;
    accent-color: var(--blue-light);
    cursor: pointer;
    flex-shrink: 0;
}

.panel-actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 25px;
    padding-top: 20px;
    border-top: 1px solid var(--border);
}

.btn {
    border: 0;
    border-radius: 9px;
    padding: 11px 17px;
    font: 700 12px 'DM Sans', sans-serif;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: .2s ease;
}

.btn-primary {
    background: var(--blue);
    color: #FFFFFF;
}

.btn-primary:hover {
    background: #3B82F6;
    transform: translateY(-1px);
}

.btn-light {
    background: #1B3657;
    color: #CBD5E1;
    border: 1px solid #294768;
}

.btn-light:hover {
    background: #24466F;
    color: #FFFFFF;
}

.alert {
    padding: 13px 16px;
    border-radius: 10px;
    margin-bottom: 20px;
    font-size: 13px;
    font-weight: 600;
}

.alert.success {
    background: #123B35;
    color: #6EE7B7;
    border: 1px solid #16634F;
}

.alert.error {
    background: #451F2A;
    color: #FDA4AF;
    border: 1px solid #7F293D;
}

.profile-card {
    display: flex;
    align-items: center;
    gap: 15px;
    background: #142C4C;
    padding: 18px;
    border: 1px solid var(--border);
    border-radius: 13px;
    margin-bottom: 22px;
}

.profile-avatar {
    width: 54px;
    height: 54px;
    background: linear-gradient(135deg, #16365D, #2563EB);
    border-radius: 16px;
    display: grid;
    place-items: center;
    color: white;
    font: 800 18px 'Manrope', sans-serif;
}

.profile-card strong {
    display: block;
    font: 800 14px 'Manrope', sans-serif;
    color: #FFFFFF;
}

.profile-card span {
    font-size: 12px;
    color: var(--muted);
}

.section-note {
    background: #142C4C;
    border: 1px solid #294768;
    border-radius: 10px;
    padding: 13px 15px;
    color: #A8B8CC;
    font-size: 12px;
    line-height: 1.6;
    margin-bottom: 20px;
}

.table-wrap {
    overflow-x: auto;
}

.audit-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 620px;
}

.audit-table th {
    text-align: left;
    background: #142C4C;
    color: #94A3B8;
    font-size: 10px;
    letter-spacing: .7px;
    text-transform: uppercase;
    padding: 12px;
    border-bottom: 1px solid var(--border);
}

.audit-table td {
    padding: 13px 12px;
    border-bottom: 1px solid var(--border);
    font-size: 12px;
    color: #B8C7D9;
}

.audit-table tbody tr:hover {
    background: #142C4C;
}

.audit-table td strong {
    color: #FFFFFF;
}

.status-pill {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 30px;
    background: #1B3D68;
    color: #93C5FD;
    font-size: 10px;
    font-weight: 800;
}

.empty-state {
    text-align: center;
    padding: 35px;
    color: var(--muted);
    font-size: 13px;
}

.tool-card {
    padding: 17px;
    border: 1px solid var(--border);
    border-radius: 12px;
    margin-bottom: 15px;
    background: #142C4C;
}

.tool-card h3 {
    font: 800 14px 'Manrope', sans-serif;
    color: #FFFFFF;
    margin: 0 0 6px;
}

.tool-card p {
    font-size: 12px;
    color: var(--muted);
    line-height: 1.6;
    margin: 0 0 14px;
}

.password-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 19px;
}

@media(max-width:1100px) {
    .settings-layout {
        grid-template-columns: 210px minmax(0, 1fr);
    }

    .settings-main {
        padding: 27px 24px;
    }
}

@media(max-width:900px) {
    .settings-main {
        width: calc(100% - 78px);
        margin-left: 78px;
        padding: 25px 20px;
    }

    .settings-layout {
        grid-template-columns: 190px minmax(0, 1fr);
    }
}

@media(max-width:700px) {
    .settings-layout {
        grid-template-columns: 1fr;
    }

    .settings-nav {
        position: static;
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .nav-caption {
        grid-column: 1 / -1;
    }

    .settings-panel {
        padding: 19px;
    }

    .field-grid,
    .password-grid {
        grid-template-columns: 1fr;
    }

    .field.full {
        grid-column: auto;
    }

    .settings-header h1 {
        font-size: 24px;
    }
}

@media(max-width:650px) {
    .settings-main {
        width: 100%;
        margin-left: 0;
        padding: 20px 14px 35px;
    }
}
</style>
</head>

<body>
<main class="settings-main">

    <div class="settings-header">
        <div class="header-label">SYSTEM CONFIGURATION</div>
        <h1>Settings</h1>
        <p>Manage your WorkPoint system, accounts, and preferences.</p>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alert <?= $messageType === 'success' ? 'success' : 'error' ?>">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <div class="settings-layout">

        <aside class="settings-nav">
            <div class="nav-caption">CONFIGURATION</div>

            <?php foreach ($sections as $key => $section): ?>
                <a href="?section=<?= e($key) ?>" class="<?= $activeSection === $key ? 'active' : '' ?>">
                    <?= settingsIcon($section['icon']) ?>
                    <span><?= e($section['title']) ?></span>
                </a>
            <?php endforeach; ?>

            <div class="nav-caption">ACCOUNT & SYSTEM</div>

            <a href="?section=profile" class="<?= $activeSection === 'profile' ? 'active' : '' ?>">
                <?= settingsIcon('user') ?><span>Admin Profile</span>
            </a>

            <a href="?section=audit" class="<?= $activeSection === 'audit' ? 'active' : '' ?>">
                <?= settingsIcon('history') ?><span>Audit Logs</span>
            </a>

            <a href="?section=maintenance-tools" class="<?= $activeSection === 'maintenance-tools' ? 'active' : '' ?>">
                <?= settingsIcon('database') ?><span>Maintenance Tools</span>
            </a>
        </aside>

        <section class="settings-panel">

            <?php if (isset($sections[$activeSection])): ?>
                <?php $sectionData = $sections[$activeSection]; ?>

                <div class="panel-heading">
                    <div class="panel-icon"><?= settingsIcon($sectionData['icon']) ?></div>
                    <div>
                        <h2><?= e($sectionData['title']) ?></h2>
                        <p><?= e($sectionData['description']) ?></p>
                    </div>
                </div>

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <input type="hidden" name="action" value="save_settings">
                    <input type="hidden" name="section" value="<?= e($activeSection) ?>">

                    <div class="field-grid">
                        <?php foreach ($sectionData['fields'] as $key => $field): ?>
                            <?php
                                $value = getSetting($conn, $key, $field[2]);
                                $type = $field[1];
                                $full = $type === 'textarea';
                            ?>

                            <div class="field <?= $full ? 'full' : '' ?>">
                                <?php if ($type === 'toggle'): ?>
                                    <div class="toggle-field">
                                        <label for="<?= e($key) ?>"><?= e($field[0]) ?></label>
                                        <input type="checkbox" id="<?= e($key) ?>" name="<?= e($key) ?>" value="1" <?= $value === '1' ? 'checked' : '' ?>>
                                    </div>
                                <?php else: ?>
                                    <label for="<?= e($key) ?>"><?= e($field[0]) ?></label>

                                    <?php if ($type === 'textarea'): ?>
                                        <textarea id="<?= e($key) ?>" name="<?= e($key) ?>"><?= e($value) ?></textarea>

                                    <?php elseif ($type === 'select'): ?>
                                        <select id="<?= e($key) ?>" name="<?= e($key) ?>">
                                            <?php foreach ($field[3] as $optionValue => $optionLabel): ?>
                                                <option value="<?= e($optionValue) ?>" <?= $value === $optionValue ? 'selected' : '' ?>>
                                                    <?= e($optionLabel) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>

                                    <?php else: ?>
                                        <input
                                            type="<?= e($type) ?>"
                                            id="<?= e($key) ?>"
                                            name="<?= e($key) ?>"
                                            value="<?= e($value) ?>"
                                            <?= $type === 'number' ? 'min="' . (int)$field[3] . '" max="' . (int)$field[4] . '"' : '' ?>
                                        >
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="panel-actions">
                        <button type="reset" class="btn btn-light">Reset Form</button>
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                    </div>
                </form>

            <?php elseif ($activeSection === 'profile'): ?>

                <div class="panel-heading">
                    <div class="panel-icon"><?= settingsIcon('user') ?></div>
                    <div>
                        <h2>Admin Profile</h2>
                        <p>Update your administrator account and password.</p>
                    </div>
                </div>

                <div class="profile-card">
                    <div class="profile-avatar"><?= e(strtoupper(substr($adminProfile['name'], 0, 1))) ?></div>
                    <div>
                        <strong><?= e($adminProfile['name']) ?></strong>
                        <span>WorkPoint Administrator</span>
                    </div>
                </div>

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <input type="hidden" name="action" value="update_profile">

                    <div class="field-grid">
                        <div class="field">
                            <label>Administrator Name</label>
                            <input type="text" name="admin_name" value="<?= e($adminProfile['name']) ?>" required>
                        </div>
                        <div class="field">
                            <label>Email Address</label>
                            <input type="email" name="admin_email" value="<?= e($adminProfile['email']) ?>" required>
                        </div>
                    </div>

                    <div class="section-note" style="margin-top:22px">
                        Leave the password fields blank if you only want to update your name or email.
                        Enter your current password to change your password.
                    </div>

                    <div class="password-grid">
                        <div class="field">
                            <label>Current Password</label>
                            <input type="password" name="current_password" autocomplete="current-password">
                        </div>
                        <div class="field">
                            <label>New Password</label>
                            <input type="password" name="new_password" minlength="8" autocomplete="new-password">
                        </div>
                        <div class="field">
                            <label>Confirm New Password</label>
                            <input type="password" name="confirm_password" minlength="8" autocomplete="new-password">
                        </div>
                    </div>

                    <div class="panel-actions">
                        <button type="submit" class="btn btn-primary">Update Profile</button>
                    </div>
                </form>

            <?php elseif ($activeSection === 'audit'): ?>

                <div class="panel-heading">
                    <div class="panel-icon"><?= settingsIcon('history') ?></div>
                    <div>
                        <h2>Audit Logs</h2>
                        <p>Review recent administrator settings changes.</p>
                    </div>
                </div>

                <div class="table-wrap">
                    <table class="audit-table">
                        <thead>
                            <tr>
                                <th>Administrator</th>
                                <th>Section</th>
                                <th>Action</th>
                                <th>Description</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$auditRows): ?>
                                <tr><td colspan="5" class="empty-state">No settings activity recorded yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($auditRows as $log): ?>
                                    <tr>
                                        <td><strong><?= e($log['admin_name'] ?? 'Unknown') ?></strong></td>
                                        <td><span class="status-pill"><?= e($log['setting_section']) ?></span></td>
                                        <td><?= e($log['action']) ?></td>
                                        <td><?= e($log['description']) ?></td>
                                        <td><?= e(date('M d, Y h:i A', strtotime($log['created_at']))) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            <?php elseif ($activeSection === 'maintenance-tools'): ?>

                <div class="panel-heading">
                    <div class="panel-icon"><?= settingsIcon('database') ?></div>
                    <div>
                        <h2>Maintenance Tools</h2>
                        <p>Export settings and manage settings audit records.</p>
                    </div>
                </div>

                <div class="section-note">
                    These tools only affect settings records and settings audit logs.
                    They do not delete employee attendance, tasks, or other business records.
                </div>

                <div class="tool-card">
                    <h3>Export System Settings</h3>
                    <p>Download your saved system settings as a CSV file.</p>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="export_settings">
                        <button type="submit" class="btn btn-primary">Export Settings CSV</button>
                    </form>
                </div>

                <div class="tool-card">
                    <h3>Clean Old Settings Audit Logs</h3>
                    <p>Delete old settings audit records while keeping recent records.</p>
                    <form method="POST" onsubmit="return confirm('Delete old settings audit logs?')">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="clear_old_logs">

                        <div class="field" style="max-width:260px;margin-bottom:14px">
                            <label>Keep records from the last (days)</label>
                            <input type="number" name="retention_days" min="1" max="3650" value="<?= e(getSetting($conn, 'activity_log_retention_days', '365')) ?>">
                        </div>

                        <button type="submit" class="btn btn-primary">Clean Old Audit Logs</button>
                    </form>
                </div>

                <div class="tool-card">
                    <h3>Database Connection</h3>
                    <p>WorkPoint is using its configured MySQL database connection.</p>
                    <span class="status-pill">Connected</span>
                </div>

            <?php endif; ?>

        </section>
    </div>
</main>
</body>
</html>
