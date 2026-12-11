
<?php
require_once __DIR__ . '/../includes/config.php';

requireEmployee();

$conn = db();
$userId = (int) currentUserId();
$user = currentUser();

date_default_timezone_set('Asia/Manila');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['employee_profile_csrf'])) {
    $_SESSION['employee_profile_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['employee_profile_csrf'];
$message = '';
$messageType = 'success';

function wpProfileEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/*
|--------------------------------------------------------------------------
| DETECT EMPLOYEE TABLE
|--------------------------------------------------------------------------
*/

$profileTable = null;
$availableTables = [];

$tableResult = $conn->query("SHOW TABLES");

if ($tableResult) {
    while ($row = $tableResult->fetch_array(MYSQLI_NUM)) {
        $availableTables[] = $row[0];
    }
}

foreach (['users', 'employees'] as $candidate) {
    if (in_array($candidate, $availableTables, true)) {
        $profileTable = $candidate;
        break;
    }
}

if (!$profileTable) {
    die('Profile table not found. Please check your database.');
}

/*
|--------------------------------------------------------------------------
| DETECT AVAILABLE COLUMNS
|--------------------------------------------------------------------------
*/

$columns = [];

$columnResult = $conn->query("SHOW COLUMNS FROM `$profileTable`");

if ($columnResult) {
    while ($row = $columnResult->fetch_assoc()) {
        $columns[] = $row['Field'];
    }
}

if (!in_array('id', $columns, true)) {
    die('The employee table must have an id column.');
}

/*
|--------------------------------------------------------------------------
| GET CURRENT EMPLOYEE
|--------------------------------------------------------------------------
*/

$stmt = $conn->prepare("
    SELECT *
    FROM `$profileTable`
    WHERE id = ?
    LIMIT 1
");

if (!$stmt) {
    die('Unable to load employee profile.');
}

$stmt->bind_param('i', $userId);
$stmt->execute();

$result = $stmt->get_result();
$profile = $result ? $result->fetch_assoc() : null;

$stmt->close();

if (!$profile) {
    die('Employee profile not found.');
}

/*
|--------------------------------------------------------------------------
| AVAILABLE PROFILE FIELDS
|--------------------------------------------------------------------------
*/

$fieldMap = [
    'name' => 'Full Name',
    'email' => 'Email Address',
    'phone' => 'Phone Number',
    'contact_number' => 'Contact Number',
    'address' => 'Address'
];

$editableFields = [];

foreach ($fieldMap as $field => $label) {
    if (in_array($field, $columns, true)) {
        $editableFields[$field] = $label;
    }
}

/*
|--------------------------------------------------------------------------
| UPDATE PROFILE
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($csrfToken, $_POST['csrf_token'] ?? '')) {

        $message = 'Session expired. Please refresh and try again.';
        $messageType = 'error';

    } else {

        $updates = [];
        $values = [];
        $types = '';

        foreach ($editableFields as $field => $label) {

            $value = trim($_POST[$field] ?? '');

            if ($field === 'name' && $value === '') {
                $message = 'Full name is required.';
                $messageType = 'error';
                break;
            }

            if (
                $field === 'email' &&
                $value !== '' &&
                !filter_var($value, FILTER_VALIDATE_EMAIL)
            ) {
                $message = 'Please enter a valid email address.';
                $messageType = 'error';
                break;
            }

            $updates[] = "`$field` = ?";
            $values[] = $value;
            $types .= 's';
        }

        if ($messageType !== 'error' && !empty($updates)) {

            $sql = "
                UPDATE `$profileTable`
                SET " . implode(', ', $updates) . "
                WHERE id = ?
            ";

            $values[] = $userId;
            $types .= 'i';

            $stmt = $conn->prepare($sql);

            if ($stmt) {

                $bindValues = [$types];

                foreach ($values as $key => $value) {
                    $bindValues[] = &$values[$key];
                }

                call_user_func_array(
                    [$stmt, 'bind_param'],
                    $bindValues
                );

                if ($stmt->execute()) {

                    $message = 'Your profile has been updated successfully.';
                    $messageType = 'success';

                    // Correct logActivity arguments based on config.php.
                    logActivity(
                        'Updated employee profile',
                        'Profile',
                        'Employee updated their profile information.'
                    );

                } else {

                    $message = 'Unable to update your profile. Please try again.';
                    $messageType = 'error';
                }

                $stmt->close();

            } else {

                $message = 'Unable to prepare the profile update.';
                $messageType = 'error';
            }
        }
    }

    // Reload updated profile.
    $stmt = $conn->prepare("
        SELECT *
        FROM `$profileTable`
        WHERE id = ?
        LIMIT 1
    ");

    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result && $result->num_rows > 0) {
            $profile = $result->fetch_assoc();
        }

        $stmt->close();
    }
}

$employeeName = $profile['name'] ?? $user['name'] ?? 'Employee';

require_once __DIR__ . '/../includes/sidebar.php';
?>

<main id="wpEmployeeProfile">
    <div class="employee-profile-page">

        <header class="profile-topbar">
            <div>
                <div class="profile-breadcrumb">
                    MY WORKSPACE <span>/</span> PROFILE
                </div>

                <h1>My Profile</h1>
                <p>View and manage your personal employee information.</p>
            </div>

            <div class="profile-user">

                <div class="profile-date">
                    <i class="fa-regular fa-calendar"></i>
                    <?= date('F d, Y') ?>
                </div>

                <div class="profile-avatar">
                    <?= wpProfileEscape(strtoupper(substr($employeeName, 0, 1))) ?>
                </div>

                <div>
                    <strong><?= wpProfileEscape($employeeName) ?></strong>
                    <small>Employee</small>
                </div>

            </div>
        </header>

        <?php if ($message !== ''): ?>

            <div class="profile-alert <?= $messageType ?>">

                <i class="fa-solid <?= $messageType === 'error'
                    ? 'fa-circle-exclamation'
                    : 'fa-circle-check' ?>"></i>

                <?= wpProfileEscape($message) ?>

            </div>

        <?php endif; ?>

        <!-- PROFILE SUMMARY -->
        <section class="profile-summary">

            <div class="profile-summary-avatar">
                <?= wpProfileEscape(strtoupper(substr($employeeName, 0, 1))) ?>
            </div>

            <div class="profile-summary-info">
                <span>EMPLOYEE ACCOUNT</span>

                <h2><?= wpProfileEscape($employeeName) ?></h2>

                <p>
                    <?= wpProfileEscape($profile['email'] ?? 'No email provided') ?>
                </p>
            </div>

            <div class="profile-account-status">
                <i class="fa-solid fa-circle-check"></i>
                Account Profile
            </div>

        </section>

        <!-- PROFILE FORM -->
        <section class="profile-card">

            <div class="profile-card-heading">

                <div>
                    <span class="profile-kicker">PERSONAL INFORMATION</span>

                    <h3>Profile Details</h3>

                    <p>Update the information associated with your account.</p>
                </div>

                <div class="profile-heading-icon">
                    <i class="fa-regular fa-user"></i>
                </div>

            </div>

            <form method="POST" class="profile-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= wpProfileEscape($csrfToken) ?>"
                >

                <div class="profile-fields">

                    <?php foreach ($editableFields as $field => $label): ?>

                        <div class="profile-field <?= $field === 'address' ? 'full-width' : '' ?>">

                            <label for="<?= wpProfileEscape($field) ?>">
                                <?= wpProfileEscape($label) ?>
                            </label>

                            <?php if ($field === 'address'): ?>

                                <textarea
                                    id="<?= wpProfileEscape($field) ?>"
                                    name="<?= wpProfileEscape($field) ?>"
                                    rows="3"
                                    placeholder="Enter your address"
                                ><?= wpProfileEscape($profile[$field] ?? '') ?></textarea>

                            <?php else: ?>

                                <input
                                    type="<?= $field === 'email' ? 'email' : 'text' ?>"
                                    id="<?= wpProfileEscape($field) ?>"
                                    name="<?= wpProfileEscape($field) ?>"
                                    value="<?= wpProfileEscape($profile[$field] ?? '') ?>"
                                    placeholder="Enter your <?= strtolower($label) ?>"
                                    <?= $field === 'name' ? 'required' : '' ?>
                                >

                            <?php endif; ?>

                        </div>

                    <?php endforeach; ?>

                    <?php
                    $readonlyFields = [
                        'username' => 'Username',
                        'department' => 'Department',
                        'position' => 'Position'
                    ];
                    ?>

                    <?php foreach ($readonlyFields as $field => $label): ?>

                        <?php if (in_array($field, $columns, true)): ?>

                            <div class="profile-field">

                                <label>
                                    <?= wpProfileEscape($label) ?>
                                </label>

                                <input
                                    type="text"
                                    value="<?= wpProfileEscape($profile[$field] ?? '') ?>"
                                    readonly
                                >

                                <small class="profile-hint">
                                    Managed by administrator
                                </small>

                            </div>

                        <?php endif; ?>

                    <?php endforeach; ?>

                </div>

                <div class="profile-form-footer">

                    <span>
                        <i class="fa-solid fa-shield-halved"></i>
                        Your profile information is private.
                    </span>

                    <button type="submit" class="profile-save-btn">

                        <i class="fa-solid fa-floppy-disk"></i>
                        Save Changes

                    </button>

                </div>

            </form>

        </section>

        <footer class="profile-footer">

            <span>
                © <?= date('Y') ?> WORKPOINT · WORK-FROM-HOME MONITORING SYSTEM
            </span>

            <span>My Profile</span>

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

#wpEmployeeProfile {
    width: calc(100% - 270px);
    min-height: 100vh;
    margin-left: 270px;
    color: #EAF2FF;
    background: #101E33;
    font-family: 'DM Sans', sans-serif;
    box-sizing: border-box;
    overflow-x: hidden;
}

#wpEmployeeProfile *,
#wpEmployeeProfile *::before,
#wpEmployeeProfile *::after {
    box-sizing: border-box;
}

#wpEmployeeProfile .employee-profile-page {
    width: 100%;
    padding: 34px 38px 22px;
}

#wpEmployeeProfile .profile-topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 18px;
    margin-bottom: 24px;
}

#wpEmployeeProfile .profile-breadcrumb,
#wpEmployeeProfile .profile-kicker {
    color: #8EACD1;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.5px;
}

#wpEmployeeProfile .profile-breadcrumb span {
    color: #60A5FA;
    margin: 0 6px;
}

#wpEmployeeProfile .profile-topbar h1 {
    margin: 7px 0 4px;
    color: #F4F8FF;
    font: 800 25px 'Manrope', sans-serif;
    letter-spacing: -.7px;
}

#wpEmployeeProfile .profile-topbar p {
    margin: 0;
    color: #91A4BE;
    font-size: 11px;
}

#wpEmployeeProfile .profile-user {
    display: flex;
    align-items: center;
    gap: 10px;
}

#wpEmployeeProfile .profile-date {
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

#wpEmployeeProfile .profile-date i {
    color: #60A5FA;
}

#wpEmployeeProfile .profile-avatar,
#wpEmployeeProfile .profile-summary-avatar {
    display: grid;
    place-items: center;
    flex-shrink: 0;
    border-radius: 10px;
    background: linear-gradient(145deg,#2563EB,#60A5FA);
    color: white;
    font-weight: 800;
}

#wpEmployeeProfile .profile-avatar {
    width: 36px;
    height: 36px;
    font-size: 13px;
}

#wpEmployeeProfile .profile-user strong,
#wpEmployeeProfile .profile-user small {
    display: block;
}

#wpEmployeeProfile .profile-user strong {
    color: #F1F6FF;
    font-size: 10px;
}

#wpEmployeeProfile .profile-user small {
    color: #8DA4C1;
    font-size: 8px;
    margin-top: 4px;
}

#wpEmployeeProfile .profile-alert {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 12px 15px;
    border-radius: 8px;
    margin-bottom: 16px;
    font-size: 10px;
    font-weight: 700;
}

#wpEmployeeProfile .profile-alert.success {
    color: #86EFAC;
    background: rgba(34,197,94,.1);
    border: 1px solid rgba(34,197,94,.2);
}

#wpEmployeeProfile .profile-alert.error {
    color: #FCA5A5;
    background: rgba(239,68,68,.1);
    border: 1px solid rgba(239,68,68,.2);
}

#wpEmployeeProfile .profile-summary {
    display: flex;
    align-items: center;
    gap: 17px;
    padding: 23px 25px;
    margin-bottom: 18px;
    border: 1px solid rgba(130,180,240,.18);
    border-radius: 13px;
    background: linear-gradient(110deg,#0D203A,#15365F);
}

#wpEmployeeProfile .profile-summary-avatar {
    width: 58px;
    height: 58px;
    border: 3px solid rgba(255,255,255,.12);
    font-size: 23px;
}

#wpEmployeeProfile .profile-summary-info {
    min-width: 0;
}

#wpEmployeeProfile .profile-summary-info > span {
    color: #8FBDF3;
    font-size: 8px;
    font-weight: 800;
    letter-spacing: 1.3px;
}

#wpEmployeeProfile .profile-summary-info h2 {
    margin: 5px 0 3px;
    color: #F4F8FF;
    font: 800 18px 'Manrope', sans-serif;
}

#wpEmployeeProfile .profile-summary-info p {
    margin: 0;
    color: #A0B5D0;
    font-size: 10px;
    overflow-wrap: anywhere;
}

#wpEmployeeProfile .profile-account-status {
    display: flex;
    align-items: center;
    gap: 7px;
    margin-left: auto;
    padding: 8px 11px;
    border: 1px solid rgba(96,165,250,.2);
    border-radius: 7px;
    background: rgba(96,165,250,.09);
    color: #A9CCF6;
    font-size: 9px;
    white-space: nowrap;
}

#wpEmployeeProfile .profile-card {
    padding: 23px 25px;
    border: 1px solid rgba(148,180,220,.13);
    border-radius: 12px;
    background: #142944;
}

#wpEmployeeProfile .profile-card-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding-bottom: 18px;
    margin-bottom: 20px;
    border-bottom: 1px solid rgba(148,180,220,.12);
}

#wpEmployeeProfile .profile-card-heading h3 {
    margin: 6px 0 4px;
    color: #F1F6FF;
    font: 800 17px 'Manrope', sans-serif;
}

#wpEmployeeProfile .profile-card-heading p {
    margin: 0;
    color: #8FA5C1;
    font-size: 10px;
}

#wpEmployeeProfile .profile-heading-icon {
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    border: 1px solid rgba(96,165,250,.2);
    border-radius: 9px;
    background: rgba(37,99,235,.13);
    color: #7DB5FF;
}

#wpEmployeeProfile .profile-fields {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 17px;
}

#wpEmployeeProfile .profile-field {
    min-width: 0;
}

#wpEmployeeProfile .profile-field.full-width {
    grid-column: 1 / -1;
}

#wpEmployeeProfile .profile-field label {
    display: block;
    margin-bottom: 7px;
    color: #B9CBE1;
    font-size: 10px;
    font-weight: 700;
}

#wpEmployeeProfile .profile-field input,
#wpEmployeeProfile .profile-field textarea {
    display: block;
    width: 100%;
    min-height: 41px;
    padding: 10px 12px;
    border: 1px solid rgba(148,180,220,.18);
    border-radius: 7px;
    outline: none;
    background: #0F2138;
    color: #EAF2FF;
    font: 500 11px 'DM Sans', sans-serif;
    transition: border-color .2s, box-shadow .2s;
}

#wpEmployeeProfile .profile-field textarea {
    min-height: 80px;
    resize: vertical;
}

#wpEmployeeProfile .profile-field input:focus,
#wpEmployeeProfile .profile-field textarea:focus {
    border-color: #5598F5;
    box-shadow: 0 0 0 3px rgba(85,152,245,.1);
}

#wpEmployeeProfile .profile-field input[readonly] {
    color: #8198B5;
    background: #172D47;
    cursor: not-allowed;
}

#wpEmployeeProfile .profile-field input::placeholder,
#wpEmployeeProfile .profile-field textarea::placeholder {
    color: #637D9E;
}

#wpEmployeeProfile .profile-hint {
    display: block;
    margin-top: 5px;
    color: #7189A7;
    font-size: 8px;
}

#wpEmployeeProfile .profile-form-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding-top: 19px;
    margin-top: 21px;
    border-top: 1px solid rgba(148,180,220,.12);
}

#wpEmployeeProfile .profile-form-footer > span {
    display: flex;
    align-items: center;
    gap: 7px;
    color: #829AB8;
    font-size: 9px;
}

#wpEmployeeProfile .profile-form-footer > span i {
    color: #60A5FA;
}

#wpEmployeeProfile .profile-save-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 39px;
    padding: 0 17px;
    border: 0;
    border-radius: 7px;
    background: linear-gradient(135deg,#2563EB,#3B82F6);
    color: white;
    font: 700 10px 'DM Sans', sans-serif;
    cursor: pointer;
    transition: .2s;
}

#wpEmployeeProfile .profile-save-btn:hover {
    background: linear-gradient(135deg,#1D4ED8,#2563EB);
    transform: translateY(-1px);
}

#wpEmployeeProfile .profile-footer {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    padding: 18px 2px 0;
    color: #7188A5;
    font-size: 7px;
}

/* TABLET */
@media(max-width:900px) {
    #wpEmployeeProfile {
        width: calc(100% - 78px);
        margin-left: 78px;
    }

    #wpEmployeeProfile .employee-profile-page {
        padding: 28px 22px;
    }
}

/* MOBILE */
@media(max-width:650px) {
    #wpEmployeeProfile {
        width: 100%;
        margin-left: 0;
    }

    #wpEmployeeProfile .employee-profile-page {
        padding: 23px 15px;
    }

    #wpEmployeeProfile .profile-topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    #wpEmployeeProfile .profile-user {
        flex-wrap: wrap;
    }

    #wpEmployeeProfile .profile-summary {
        flex-wrap: wrap;
        padding: 18px;
    }

    #wpEmployeeProfile .profile-account-status {
        margin-left: 0;
    }

    #wpEmployeeProfile .profile-card {
        padding: 18px 15px;
    }

    #wpEmployeeProfile .profile-fields {
        grid-template-columns: 1fr;
    }

    #wpEmployeeProfile .profile-field.full-width {
        grid-column: auto;
    }

    #wpEmployeeProfile .profile-form-footer {
        align-items: stretch;
        flex-direction: column;
    }

    #wpEmployeeProfile .profile-save-btn {
        width: 100%;
    }

    #wpEmployeeProfile .profile-footer {
        flex-direction: column;
    }
}
</style>
