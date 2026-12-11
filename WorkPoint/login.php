
<?php

require_once __DIR__ . '/includes/auth.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $error = 'Your session has expired. Please refresh and try again.';
    } else {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        $result = authenticateUser($email, $password);

        if ($result['success']) {
            redirectByRole();
        } else {
            $error = $result['message'];
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In | WORKPOINT</title>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            background: #F3F6FB;
            font-family: 'DM Sans', sans-serif;
            color: #172B4D;
            overflow-x: hidden;
        }

        .login-wrapper {
            min-height: 100vh;
            display: grid;
            grid-template-columns: 1.08fr .92fr;
        }

        .visual-panel {
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 55px 65px;
            color: #fff;
            background:
                radial-gradient(circle at 15% 15%, #244A7C 0, transparent 35%),
                radial-gradient(circle at 90% 85%, #2563EB55 0, transparent 38%),
                linear-gradient(145deg, #071326, #102746 58%, #16365D);
        }

        .visual-panel::before,
        .visual-panel::after {
            content: '';
            position: absolute;
            border: 1px solid rgba(255,255,255,.08);
            border-radius: 50%;
            pointer-events: none;
        }

        .visual-panel::before {
            width: 580px;
            height: 580px;
            right: -250px;
            top: 8%;
        }

        .visual-panel::after {
            width: 420px;
            height: 420px;
            right: -170px;
            top: 18%;
        }

        .brand {
            position: relative;
            z-index: 2;
            display: flex;
            align-items: center;
            gap: 13px;
        }

        .brand-icon {
            width: 48px;
            height: 48px;
            display: grid;
            place-items: center;
            border-radius: 14px;
            background: linear-gradient(135deg, #2563EB, #60A5FA);
            box-shadow: 0 8px 25px #2563eb55;
            font: 800 25px 'Manrope', sans-serif;
        }

        .brand-name {
            font: 800 21px 'Manrope', sans-serif;
            letter-spacing: 1.4px;
        }

        .brand-tagline {
            margin-top: 4px;
            color: #AFC4E2;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 1.8px;
        }

        .hero-content {
            position: relative;
            z-index: 2;
            max-width: 590px;
            margin: 60px 0;
        }

        .hero-label {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            padding: 9px 14px;
            border: 1px solid #FFFFFF24;
            border-radius: 30px;
            background: #FFFFFF0D;
            color: #BFDBFE;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1.7px;
        }

        .hero-label span {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #60A5FA;
            box-shadow: 0 0 12px #60A5FA;
        }

        .hero-content h1 {
            margin-top: 30px;
            font: 800 clamp(38px, 4.5vw, 62px)/1.13 'Manrope', sans-serif;
            letter-spacing: -2px;
        }

        .hero-content h1 em {
            color: #60A5FA;
            font-style: normal;
        }

        .hero-description {
            max-width: 460px;
            margin-top: 22px;
            color: #B8C9DF;
            font-size: 15px;
            line-height: 1.9;
        }

        .feature-list {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-top: 42px;
        }

        .feature {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 16px;
            border: 1px solid #FFFFFF15;
            border-radius: 13px;
            background: #FFFFFF0A;
            backdrop-filter: blur(8px);
        }

        .feature-icon {
            width: 36px;
            height: 36px;
            display: grid;
            place-items: center;
            border-radius: 10px;
            background: #2563EB35;
            color: #93C5FD;
            font-size: 17px;
        }

        .feature strong {
            display: block;
            font-size: 12px;
            font-weight: 700;
        }

        .feature small {
            display: block;
            margin-top: 4px;
            color: #AFC4E2;
            font-size: 10px;
        }

        .visual-footer {
            position: relative;
            z-index: 2;
            color: #9CB1CC;
            font-size: 11px;
        }

        .form-panel {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 50px 35px;
            background: #F8FAFD;
        }

        .login-card {
            width: 100%;
            max-width: 430px;
        }

        .mobile-brand {
            display: none;
            margin-bottom: 45px;
            color: #0B1930;
        }

        .form-heading {
            margin-bottom: 34px;
        }

        .form-eyebrow {
            margin-bottom: 12px;
            color: #2563EB;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 2px;
        }

        .form-heading h2 {
            color: #0B1930;
            font: 800 34px 'Manrope', sans-serif;
            letter-spacing: -1px;
        }

        .form-heading p {
            margin-top: 10px;
            color: #8190A7;
            font-size: 14px;
            line-height: 1.7;
        }

        .error-message {
            display: flex;
            gap: 10px;
            align-items: flex-start;
            margin-bottom: 22px;
            padding: 14px 16px;
            border: 1px solid #FECACA;
            border-radius: 11px;
            background: #FEF2F2;
            color: #B91C1C;
            font-size: 12px;
            line-height: 1.6;
        }

        .form-group {
            margin-bottom: 21px;
        }

        .form-group label {
            display: block;
            margin-bottom: 9px;
            color: #34445E;
            font-size: 12px;
            font-weight: 700;
        }

        .input-wrapper {
            position: relative;
        }

        .input-icon {
            position: absolute;
            top: 50%;
            left: 16px;
            transform: translateY(-50%);
            color: #94A3B8;
            font-size: 17px;
            pointer-events: none;
        }

        .form-control {
            width: 100%;
            height: 54px;
            padding: 0 48px;
            border: 1px solid #E2E8F0;
            border-radius: 11px;
            outline: none;
            background: #fff;
            color: #172B4D;
            font: 500 13px 'DM Sans', sans-serif;
            transition: .2s;
        }

        .form-control::placeholder {
            color: #A8B3C3;
        }

        .form-control:focus {
            border-color: #2563EB;
            box-shadow: 0 0 0 4px #2563EB12;
        }

        .password-toggle {
            position: absolute;
            top: 50%;
            right: 15px;
            transform: translateY(-50%);
            border: 0;
            background: none;
            color: #8190A7;
            cursor: pointer;
            font-size: 11px;
            font-weight: 700;
        }

        .form-options {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin: 5px 0 25px;
            color: #8190A7;
            font-size: 11px;
        }

        .remember {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .remember input {
            accent-color: #2563EB;
        }

        .login-button {
            width: 100%;
            height: 55px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            border: 0;
            border-radius: 11px;
            background: linear-gradient(110deg, #1D4ED8, #2563EB);
            color: #fff;
            font: 700 13px 'DM Sans', sans-serif;
            cursor: pointer;
            box-shadow: 0 9px 20px #2563EB30;
            transition: .25s;
        }

        .login-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 13px 25px #2563EB45;
        }

        .login-button span {
            font-size: 17px;
        }

        .security-info {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            margin-top: 28px;
            color: #94A3B8;
            font-size: 10px;
        }

        .security-info span {
            color: #2563EB;
        }

        .copyright {
            margin-top: 55px;
            color: #A0AABD;
            font-size: 10px;
            text-align: center;
        }

        @media(max-width: 950px) {
            .login-wrapper {
                grid-template-columns: .9fr 1.1fr;
            }

            .visual-panel {
                padding: 40px 35px;
            }

            .feature-list {
                grid-template-columns: 1fr;
            }
        }

        @media(max-width: 700px) {
            .login-wrapper {
                display: block;
            }

            .visual-panel {
                display: none;
            }

            .form-panel {
                min-height: 100vh;
                padding: 35px 24px;
            }

            .mobile-brand {
                display: flex;
                align-items: center;
                gap: 12px;
            }

            .form-heading h2 {
                font-size: 30px;
            }

            .copyright {
                margin-top: 40px;
            }
        }
    </style>
</head>

<body>

<div class="login-wrapper">

    <section class="visual-panel">

        <div class="brand">
            <div class="brand-icon">W</div>
            <div>
                <div class="brand-name">WORKPOINT</div>
                <div class="brand-tagline">WORKFORCE INTELLIGENCE PLATFORM</div>
            </div>
        </div>

        <div class="hero-content">

            <div class="hero-label">
                <span></span>
                WORK FROM HOME MONITORING SYSTEM
            </div>

            <h1>
                Work smarter.<br>
                Stay <em>connected.</em><br>
                Perform better.
            </h1>

            <p class="hero-description">
                A centralized workforce platform designed to organize
                remote operations, monitor attendance, manage tasks,
                and support productive teams.
            </p>

            <div class="feature-list">

                <div class="feature">
                    <div class="feature-icon">◷</div>
                    <div>
                        <strong>Attendance Tracking</strong>
                        <small>Monitor work schedules</small>
                    </div>
                </div>

                <div class="feature">
                    <div class="feature-icon">▤</div>
                    <div>
                        <strong>Task Management</strong>
                        <small>Organize team assignments</small>
                    </div>
                </div>

                <div class="feature">
                    <div class="feature-icon">◈</div>
                    <div>
                        <strong>Work Monitoring</strong>
                        <small>Track submitted activities</small>
                    </div>
                </div>

                <div class="feature">
                    <div class="feature-icon">▥</div>
                    <div>
                        <strong>Workforce Reports</strong>
                        <small>View operational insights</small>
                    </div>
                </div>

            </div>
        </div>

        <div class="visual-footer">
            © <?= date('Y') ?> WORKPOINT. All rights reserved.
        </div>

    </section>

    <main class="form-panel">

        <div class="login-card">

            <div class="mobile-brand">
                <div class="brand-icon">W</div>
                <div>
                    <div class="brand-name">WORKPOINT</div>
                    <div class="brand-tagline">WORKFORCE INTELLIGENCE PLATFORM</div>
                </div>
            </div>

            <div class="form-heading">
                <div class="form-eyebrow">WELCOME TO WORKPOINT</div>
                <h2>Sign in to your account</h2>
                <p>
                    Enter your account credentials to access your
                    workforce workspace.
                </p>
            </div>

            <?php if ($error !== ''): ?>
                <div class="error-message">
                    <span>⚠</span>
                    <div><?= e($error) ?></div>
                </div>
            <?php endif; ?>

            <form method="POST" action="login.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(generateCsrfToken()) ?>"
                >

                <div class="form-group">
                    <label for="email">EMAIL ADDRESS</label>

                    <div class="input-wrapper">
                        <span class="input-icon">✉</span>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control"
                            placeholder="Enter your email address"
                            value="<?= e($_POST['email'] ?? '') ?>"
                            maxlength="150"
                            autocomplete="username"
                            required
                        >
                    </div>
                </div>

                <div class="form-group">
                    <label for="password">PASSWORD</label>

                    <div class="input-wrapper">
                        <span class="input-icon">♙</span>

                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control"
                            placeholder="Enter your password"
                            autocomplete="current-password"
                            required
                        >

                        <button
                            type="button"
                            class="password-toggle"
                            id="togglePassword"
                        >
                            SHOW
                        </button>
                    </div>
                </div>

                <div class="form-options">
                    <label class="remember">
                        <input type="checkbox" name="remember" value="1">
                        Remember this device
                    </label>
                </div>

                <button type="submit" class="login-button">
                    SIGN IN TO WORKPOINT <span>→</span>
                </button>

            </form>

            <div class="security-info">
                <span>◆</span>
                Secure access · Authorized users only
            </div>

            <div class="copyright">
                WORKPOINT WORKFORCE INTELLIGENCE PLATFORM
            </div>

        </div>

    </main>

</div>

<script>
    const togglePassword = document.getElementById('togglePassword');
    const passwordInput = document.getElementById('password');

    togglePassword.addEventListener('click', function () {
        const isHidden = passwordInput.type === 'password';

        passwordInput.type = isHidden ? 'text' : 'password';
        togglePassword.textContent = isHidden ? 'HIDE' : 'SHOW';
    });
</script>

</body>
</html>
