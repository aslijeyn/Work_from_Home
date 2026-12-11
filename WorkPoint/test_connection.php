
<?php

require_once __DIR__ . '/includes/config.php';

$result = db()->query("SELECT DATABASE() AS db_name");

$row = $result->fetch_assoc();

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>WorkPoint Connection Test</title>
<style>
body {
    margin: 0;
    min-height: 100vh;
    display: grid;
    place-items: center;
    background: #F3F6FB;
    font-family: Arial, sans-serif;
}
.card {
    background: white;
    width: 90%;
    max-width: 430px;
    padding: 35px;
    border-radius: 22px;
    box-shadow: 0 15px 50px rgba(20,42,75,.1);
    text-align: center;
}
.icon {
    width: 65px;
    height: 65px;
    display: grid;
    place-items: center;
    border-radius: 20px;
    background: #E8F8F0;
    color: #16A36A;
    font-size: 30px;
    margin: auto;
}
h1 { color: #0B1930; }
p { color: #8190A7; font-size: 14px; }
.status {
    background: #E8F8F0;
    color: #147B50;
    padding: 13px;
    border-radius: 10px;
    font-weight: bold;
    margin-top: 20px;
}
</style>
</head>
<body>
<div class="card">
    <div class="icon">✓</div>
    <h1>WORKPOINT</h1>
    <p>Database Connection Verification</p>

    <div class="status">DATABASE CONNECTED</div>

    <p>Database: <?= e($row['db_name']) ?></p>
    <p>Server: <?= e(DB_HOST) ?></p>
    <p>Timezone: <?= e(APP_TIMEZONE) ?></p>
</div>
</body>
</html>
