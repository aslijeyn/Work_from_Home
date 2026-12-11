<?php
date_default_timezone_set('Asia/Manila');
try {
 $pdo = new PDO('mysql:host=localhost;dbname=workpoint;charset=utf8mb4','root','',[
  PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
  PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
  PDO::ATTR_EMULATE_PREPARES=>false
 ]);
} catch(PDOException $e) { exit('Database connection failed. Check MySQL and db.php settings.'); }
