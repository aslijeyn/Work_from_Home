
<?php
require_once __DIR__ . '/config.php';

$user = currentUser();
$admin = isAdmin();
$currentPage = basename($_SERVER['PHP_SELF']);

$adminMenu = [
    'WORKSPACE' => [
        ['dashboard.php', 'grid', 'Dashboard'],
    ],
    'WORKFORCE' => [
        ['employees.php', 'users', 'Employees'],
        ['attendance.php', 'clock', 'Attendance'],
        ['tasks.php', 'check', 'Task Management'],
        ['activities.php', 'activity', 'Work Activity'],
    ],
    'OPERATIONS' => [
        ['leaves.php', 'calendar', 'Leave Requests'],
        ['reports.php', 'chart', 'Analytics & Reports'],
        ['announcements.php', 'megaphone', 'Announcements'],
    ],
];

$employeeMenu = [
    'MY WORKSPACE' => [
        ['dashboard.php', 'grid', 'Dashboard'],
        ['attendance.php', 'clock', 'My Attendance'],
        ['tasks.php', 'check', 'My Tasks'],
        ['activities.php', 'activity', 'Work Activity'],
        ['leaves.php', 'calendar', 'Leave Request'],
        ['profile.php', 'user', 'My Profile'],
    ],
];

$menuGroups = $admin ? $adminMenu : $employeeMenu;
$basePath = APP_URL . ($admin ? '/admin/' : '/employee/');

function wpSidebarIcon(string $name): string
{
    $icons = [
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'check' => '<rect x="3" y="4" width="18" height="16" rx="3"/><path d="m8 12 2.5 2.5L16 9"/>',
        'activity' => '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'chart' => '<path d="M3 3v18h18"/><path d="m8 14 4-4 4 3 5-7"/>',
        'megaphone' => '<path d="m3 11 18-5v12L3 13z"/><path d="M11 15l2 6H8l-2-7M21 12h1"/>',
        'bell' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="m19.4 15 .1.1 1.4 1.1-1.4 2.4-1.7-.7a8 8 0 0 1-1.6.9l-.3 1.8h-2.8l-.3-1.8a8 8 0 0 1-1.6-.9l-1.7.7-1.4-2.4 1.4-1.1a8 8 0 0 1 0-1.9l-1.4-1.1 1.4-2.4 1.7.7a8 8 0 0 1 1.6-.9l.3-1.8h2.8l.3 1.8a8 8 0 0 1 1.6.9l1.7-.7 1.4 2.4-1.4 1.1a8 8 0 0 1 0 1.9z"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    ];

    $paths = $icons[$name] ?? $icons['grid'];

    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths . '</svg>';
}
?>

<style>
/* REMOVE WHITE GAP */
html,
body {
    margin: 0 !important;
    padding: 0 !important;
    width: 100% !important;
    min-height: 100%;
    background: #101E33 !important;
}
.wp-sidebar,
.wp-sidebar * {
    box-sizing: border-box;
}

.wp-sidebar {
    position: fixed;
    inset: 0 auto 0 0;
    width: 270px;
    z-index: 1000;
    display: flex;
    flex-direction: column;
    padding: 24px 17px 17px;
    overflow: hidden;
    color: #DCE8FA;
    background:
        radial-gradient(ellipse at 0% 0%, rgba(37,99,235,.22), transparent 36%),
        radial-gradient(ellipse at 100% 75%, rgba(29,78,216,.10), transparent 35%),
        #09172B;
    border-right: 1px solid rgba(255,255,255,.07);
    font-family: 'DM Sans', sans-serif;
}

.wp-brand {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 4px 9px 25px;
    border-bottom: 1px solid rgba(255,255,255,.09);
}

.wp-brand-mark {
    position: relative;
    display: grid;
    place-items: center;
    width: 43px;
    height: 43px;
    flex: 0 0 43px;
    color: white;
    background: linear-gradient(145deg, #60A5FA, #2563EB 58%, #1746B5);
    border: 1px solid rgba(255,255,255,.22);
    border-radius: 14px;
    box-shadow: 0 7px 22px rgba(37,99,235,.35);
}

.wp-brand-mark svg {
    width: 25px;
    height: 25px;
}

.wp-brand-name {
    color: #F8FAFF;
    font-family: 'Manrope', sans-serif;
    font-size: 17px;
    font-weight: 800;
    letter-spacing: 1.7px;
}

.wp-brand-caption {
    margin-top: 5px;
    color: #7792B5;
    font-size: 8px;
    font-weight: 700;
    letter-spacing: 1.35px;
}

.wp-nav-scroll {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    padding: 22px 0 16px;
}

.wp-nav-scroll::-webkit-scrollbar {
    width: 3px;
}

.wp-nav-scroll::-webkit-scrollbar-thumb {
    background: rgba(255,255,255,.16);
    border-radius: 8px;
}

.wp-nav-heading {
    margin: 20px 11px 9px;
    color: #657F9F;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.7px;
}

.wp-nav-heading:first-child {
    margin-top: 0;
}

.wp-nav-link {
    position: relative;
    display: flex;
    align-items: center;
    gap: 13px;
    min-height: 45px;
    margin: 4px 0;
    padding: 0 12px;
    color: #93A8C4;
    text-decoration: none;
    border: 1px solid transparent;
    border-radius: 11px;
    font-size: 11px;
    font-weight: 600;
    transition: background .2s, color .2s, border-color .2s;
}

.wp-nav-link:hover {
    color: #F1F6FF;
    background: rgba(255,255,255,.055);
}

.wp-nav-link.active {
    color: #FFFFFF;
    background: linear-gradient(100deg, rgba(37,99,235,.29), rgba(37,99,235,.10));
    border-color: rgba(96,165,250,.20);
    box-shadow: inset 3px 0 #60A5FA;
}

.wp-nav-icon {
    display: grid;
    place-items: center;
    width: 22px;
    height: 22px;
    color: #829AB9;
    flex: 0 0 22px;
}

.wp-nav-icon svg {
    width: 18px;
    height: 18px;
}

.wp-nav-link.active .wp-nav-icon {
    color: #93C5FD;
}

.wp-sidebar-bottom {
    padding-top: 15px;
    border-top: 1px solid rgba(255,255,255,.09);
}

.wp-user-card {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 9px 7px 13px;
}

.wp-user-avatar {
    display: grid;
    place-items: center;
    width: 39px;
    height: 39px;
    flex: 0 0 39px;
    color: white;
    background: linear-gradient(145deg, #3B82F6, #1D4ED8);
    border: 1px solid rgba(255,255,255,.15);
    border-radius: 12px;
    font-size: 12px;
    font-weight: 800;
}

.wp-user-info {
    min-width: 0;
    flex: 1;
}

.wp-user-name {
    overflow: hidden;
    color: #F1F5FC;
    font-size: 10px;
    font-weight: 700;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.wp-user-role {
    margin-top: 4px;
    color: #8097B5;
    font-size: 8px;
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
}

.wp-signout {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 41px;
    padding: 0 12px;
    color: #ECA5AD;
    text-decoration: none;
    border: 1px solid transparent;
    border-radius: 10px;
    font-size: 11px;
    font-weight: 700;
    transition: .2s;
}

.wp-signout svg {
    width: 17px;
    height: 17px;
}

.wp-signout:hover {
    color: #FFE4E6;
    background: rgba(239,68,68,.10);
    border-color: rgba(239,68,68,.15);
}

@media (max-width: 900px) {
    .wp-sidebar {
        width: 78px;
        padding: 22px 10px 14px;
    }

    .wp-brand {
        justify-content: center;
        padding: 0 0 23px;
    }

    .wp-brand-text,
    .wp-nav-heading,
    .wp-nav-link > span:last-child,
    .wp-user-info,
    .wp-signout > span {
        display: none;
    }

    .wp-nav-link {
        justify-content: center;
        padding: 0;
    }

    .wp-user-card {
        justify-content: center;
        padding-left: 0;
        padding-right: 0;
    }

    .wp-signout {
        justify-content: center;
        padding: 0;
    }
}
</style>

<aside class="wp-sidebar">

    <div class="wp-brand">
        <div class="wp-brand-mark">
            <svg viewBox="0 0 32 32" fill="none" aria-hidden="true">
                <path d="M5 24V8l7 11 4-7 4 7 7-11v16"
                      stroke="white" stroke-width="2.7"
                      stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </div>

        <div class="wp-brand-text">
            <div class="wp-brand-name">WORKPOINT</div>
            <div class="wp-brand-caption">WORKFORCE INTELLIGENCE</div>
        </div>
    </div>

    <nav class="wp-nav-scroll">
        <?php foreach ($menuGroups as $group => $items): ?>
            <div class="wp-nav-heading"><?= e($group) ?></div>

            <?php foreach ($items as $item): ?>
                <?php
                    [$file, $icon, $label] = $item;
                    $active = $currentPage === $file;
                ?>

                <a
                    href="<?= e($basePath . $file) ?>"
                    class="wp-nav-link <?= $active ? 'active' : '' ?>"
                    <?= $active ? 'aria-current="page"' : '' ?>
                >
                    <span class="wp-nav-icon">
                        <?= wpSidebarIcon($icon) ?>
                    </span>
                    <span><?= e($label) ?></span>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>

    <div class="wp-sidebar-bottom">

        <div class="wp-user-card">
            <div class="wp-user-avatar">
                <?= e(getInitials($user['name'] ?? 'User')) ?>
            </div>

            <div class="wp-user-info">
                <div class="wp-user-name">
                    <?= e($user['name'] ?? 'User') ?>
                </div>
                <div class="wp-user-role">
                    <?= $admin ? 'Administrator' : 'Employee Account' ?>
                </div>
            </div>
        </div>

        <a href="<?= e(APP_URL . '/logout.php') ?>" class="wp-signout">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M10 17l5-5-5-5M15 12H3"/>
                <path d="M12 3h6a3 3 0 0 1 3 3v12a3 3 0 0 1-3 3h-6"/>
            </svg>
            <span>Sign Out</span>
        </a>

    </div>
</aside>
