
<?php

require_once __DIR__ . '/includes/config.php';

$success = '';
$error = '';

$adminExists = db()->query(
    "SELECT id FROM users WHERE role = 'admin' LIMIT 1"
)->num_rows > 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$adminExists) {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request. Please refresh the page.';
    } else {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($name === '' || $email === '' || $password === '') {
            $error = 'Please complete all required fields.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif (strlen($password) < 8) {
            $error = 'Password must contain at least 8 characters.';
        } elseif ($password !== $confirmPassword) {
            $error = 'Passwords do not match.';
        } else {
            $check = db()->prepare(
                "SELECT id FROM users WHERE email = ? LIMIT 1"
            );

            $check->bind_param('s', $email);
            $check->execute();
            $emailExists = $check->get_result()->num_rows > 0;
            $check->close();

            if ($emailExists) {
                $error = 'This email address is already registered.';
            } else {
                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $role = 'admin';
                $status = 'active';

                $stmt = db()->prepare(
                    "INSERT INTO users
                    (name, email, password, role, status)
                    VALUES (?, ?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    'sssss',
                    $name,
                    $email,
                    $hashedPassword,
                    $role,
                    $status
                );

                $stmt->execute();
                $stmt->close();

                $adminExists = true;
                $success = 'Administrator account created successfully.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administrator Setup | WORKPOINT</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 25px;
            background:
                radial-gradient(circle at 15% 15%, #244a7c 0, transparent 35%),
                linear-gradient(135deg, #071326, #102746 55%, #16365d);
            font-family: 'DM Sans', sans-serif;
            color: #172b4d;
        }

        .setup-card {
            width: 100%;
            max-width: 480px;
            padding: 42px;
            background: #fff;
            border-radius: 22px;
            box-shadow: 0 30px 90px rgba(0, 0, 0, .28);
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 35px;
        }

        .brand-icon {
            width: 48px;
            height: 48px;
            display: grid;
            place-items: center;
            border-radius: 14px;
            color: #fff;
            font-size: 22px;
            font-weight: 800;
            background: linear-gradient(135deg, #2563eb, #60a5fa);
        }

        .brand-name {
            font: 800 21px 'Manrope', sans-serif;
            letter-spacing: 1px;
            color: #0b1930;
        }

        .brand-tagline {
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 1.5px;
            color: #8190a7;
            margin-top: 3px;
        }

        .eyebrow {
            color: #2563eb;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 2px;
            margin-bottom: 10px;
        }

        h1 {
            font: 800 28px 'Manrope', sans-serif;
            color: #0b1930;
            margin-bottom: 9px;
        }

        .description {
            color: #8190a7;
            font-size: 14px;
            line-height: 1.7;
            margin-bottom: 27px;
        }

        .field {
            margin-bottom: 18px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-size: 12px;
            font-weight: 700;
            color: #34445e;
        }

        input {
            width: 100%;
            padding: 14px 15px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            font: inherit;
            font-size: 14px;
            outline: none;
            transition: .2s;
        }

        input:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 4px #2563eb18;
        }

        .submit-btn {
            width: 100%;
            padding: 15px;
            border: 0;
            border-radius: 10px;
            background: linear-gradient(120deg, #1d4ed8, #2563eb);
            color: #fff;
            font: 700 14px 'DM Sans', sans-serif;
            cursor: pointer;
            margin-top: 8px;
            transition: .2s;
        }

        .submit-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px #2563eb40;
        }

        .message {
            padding: 13px 15px;
            border-radius: 10px;
            font-size: 13px;
            line-height: 1.5;
            margin-bottom: 20px;
        }

        .error {
            background: #fff1f2;
            color: #be123c;
            border: 1px solid #fecdd3;
        }

        .success {
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
        }

        .locked {
            text-align: center;
            padding: 20px 0 5px;
        }

        .locked-icon {
            font-size: 38px;
            margin-bottom: 15px;
        }

        .locked a {
            display: inline-block;
            margin-top: 20px;
            color: #2563eb;
            font-weight: 700;
            text-decoration: none;
        }

        .security-note {
            margin-top: 23px;
            padding-top: 18px;
            border-top: 1px solid #edf0f5;
            color: #94a3b8;
            font-size: 11px;
            text-align: center;
            line-height: 1.6;
        }

        @media(max-width: 520px) {
            .setup-card {
                padding: 28px 22px;
            }
        }
    </style>
</head>
<body>

<div class="setup-card">

    <div class="brand">
        <div class="brand-icon">W</div>
        <div>
            <div class="brand-name">WORKPOINT</div>
            <div class="brand-tagline">WORKFORCE INTELLIGENCE PLATFORM</div>
        </div>
    </div>

    <div class="eyebrow">INITIAL SYSTEM CONFIGURATION</div>

    <h1>Administrator Setup</h1>

    <p class="description">
        Create your primary administrator account to manage the
        WorkPoint workforce monitoring platform.
    </p>

    <?php if ($error): ?>
        <div class="message error"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="message success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($adminExists): ?>

        <div class="locked">
            <div class="locked-icon">🔒</div>
            <h2>Setup Already Completed</h2>
            <p class="description">
                An administrator account already exists.
                Initial account creation is now disabled.
            </p>
            <a href="login.php">Proceed to Login →</a>
        </div>

    <?php else: ?>

        <form method="POST">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(generateCsrfToken()) ?>"
            >

            <div class="field">
                <label>ADMINISTRATOR NAME</label>
                <input
                    type="text"
                    name="name"
                    placeholder="Enter your full name"
                    maxlength="150"
                    required
                >
            </div>

            <div class="field">
                <label>EMAIL ADDRESS</label>
                <input
                    type="email"
                    name="email"
                    placeholder="admin@workpoint.com"
                    maxlength="150"
                    required
                >
            </div>

            <div class="field">
                <label>PASSWORD</label>
                <input
                    type="password"
                    name="password"
                    placeholder="Minimum 8 characters"
                    minlength="8"
                    required
                >
            </div>

            <div class="field">
                <label>CONFIRM PASSWORD</label>
                <input
                    type="password"
                    name="confirm_password"
                    placeholder="Re-enter your password"
                    minlength="8"
                    required
                >
            </div>

            <button type="submit" class="submit-btn">
                CREATE ADMINISTRATOR ACCOUNT →
            </button>
        </form>

    <?php endif; ?>

    <div class="security-note">
        WORKPOINT SECURITY SYSTEM<br>
        Administrator credentials are stored using secure password hashing.
    </div>

</div>

</body>
</html>
