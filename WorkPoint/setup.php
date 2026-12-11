<?php
require 'db.php';
$email='admin@workpoint.test';
$q=$pdo->prepare('SELECT id FROM users WHERE email=?'); $q->execute([$email]);
if($q->fetch()) exit('Admin already exists. Delete setup.php for security.');
$q=$pdo->prepare('INSERT INTO users(name,email,password,role) VALUES(?,?,?,?)');
$q->execute(['WorkPoint Administrator',$email,password_hash('Admin123!',PASSWORD_DEFAULT),'admin']);
echo '<h2>WorkPoint admin created</h2><p>Email: admin@workpoint.test</p><p>Password: Admin123!</p><p>Delete setup.php after setup.</p>';
