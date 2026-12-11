<?php
session_start(); require 'db.php';
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function go($p='dashboard'){header('Location: index.php?page='.$p);exit;}
function msg($m){$_SESSION['msg']=$m;}
function token(){if(empty($_SESSION['token']))$_SESSION['token']=bin2hex(random_bytes(32));return $_SESSION['token'];}
function checktoken(){if(!hash_equals($_SESSION['token']??'',$_POST['token']??'')){http_response_code(403);exit('Invalid request. Go back and try again.');}}
function logged(){if(empty($_SESSION['user'])){header('Location: index.php');exit;}}
function admin(){return ($_SESSION['user']['role']??'')==='admin';}
function activity($pdo,$id,$title,$details=''){$q=$pdo->prepare('INSERT INTO activity_logs(user_id,title,details) VALUES(?,?,?)');$q->execute([$id,$title,$details]);}
if(isset($_GET['logout'])){$_SESSION=[];session_destroy();header('Location: index.php');exit;}
if($_SERVER['REQUEST_METHOD']==='POST'){
 checktoken(); $a=$_POST['action']??'';
 if($a==='login'){
  $q=$pdo->prepare('SELECT * FROM users WHERE email=? AND active=1');$q->execute([trim($_POST['email']??'')]);$u=$q->fetch();
  if($u&&password_verify($_POST['password']??'',$u['password'])){
   session_regenerate_id(true);$_SESSION['user']=['id'=>(int)$u['id'],'name'=>$u['name'],'email'=>$u['email'],'role'=>$u['role']];
   activity($pdo,(int)$u['id'],'Logged in');go();
  } msg('Invalid email/password or inactive account.');header('Location: index.php');exit;
 }
 logged();$uid=(int)$_SESSION['user']['id'];
 if($a==='clockin'){
  $q=$pdo->prepare('SELECT id FROM attendance WHERE user_id=? AND work_date=CURDATE() AND clock_out IS NULL');$q->execute([$uid]);
  if($q->fetch())msg('You are already clocked in.');
  else{$q=$pdo->prepare('INSERT INTO attendance(user_id,work_date,clock_in) VALUES(?,CURDATE(),NOW())');$q->execute([$uid]);activity($pdo,$uid,'Clocked in');msg('Clock-in saved.');}go('attendance');
 }
 if($a==='clockout'){
  $q=$pdo->prepare('SELECT id FROM attendance WHERE user_id=? AND work_date=CURDATE() AND clock_out IS NULL ORDER BY id DESC LIMIT 1');$q->execute([$uid]);$r=$q->fetch();
  if($r){$q=$pdo->prepare('UPDATE attendance SET clock_out=NOW(),status="Completed" WHERE id=?');$q->execute([$r['id']]);activity($pdo,$uid,'Clocked out');msg('Clock-out saved.');}else msg('No active clock-in found.');go('attendance');
 }
 if($a==='addtask'&&admin()){
  $title=trim($_POST['title']??'');$assignee=(int)($_POST['user_id']??0);$priority=$_POST['priority']??'Normal';
  if($title==='')msg('Task title is required.');
  else{$q=$pdo->prepare('SELECT id FROM users WHERE id=? AND role="employee" AND active=1');$q->execute([$assignee]);
   if(!$q->fetch())msg('Select an active employee.');
   else{if(!in_array($priority,['Low','Normal','High'],true))$priority='Normal';
    $q=$pdo->prepare('INSERT INTO tasks(user_id,title,description,priority,due_date) VALUES(?,?,?,?,?)');
    $q->execute([$assignee,$title,trim($_POST['description']??''),$priority,($_POST['due_date']??'')?:null]);activity($pdo,$uid,'Task assigned',$title);msg('Task assigned.');}}
  go('tasks');
 }
 if($a==='updatetask'){
  $id=(int)($_POST['task_id']??0);$status=$_POST['status']??'Pending';
  if(!in_array($status,['Pending','In Progress','Completed'],true))$status='Pending';
  if(admin()){$q=$pdo->prepare('UPDATE tasks SET status=? WHERE id=?');$q->execute([$status,$id]);}
  else{$q=$pdo->prepare('UPDATE tasks SET status=? WHERE id=? AND user_id=?');$q->execute([$status,$id,$uid]);}
  msg('Task status updated.');go('tasks');
 }
 if($a==='addactivity'){
  $title=trim($_POST['title']??'');if($title==='')msg('Activity title is required.');
  else{$q=$pdo->prepare('INSERT INTO activity_logs(user_id,title,details) VALUES(?,?,?)');$q->execute([$uid,$title,trim($_POST['details']??'')]);msg('Work activity submitted.');}go('activities');
 }
 if($a==='addemployee'&&admin()){
  $name=trim($_POST['name']??'');$email=strtolower(trim($_POST['email']??''));$pass=$_POST['password']??'';
  if(!$name||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($pass)<8)msg('Enter a valid name/email and password of at least 8 characters.');
  else{try{$q=$pdo->prepare('INSERT INTO users(name,email,password,role) VALUES(?,?,?,"employee")');$q->execute([$name,$email,password_hash($pass,PASSWORD_DEFAULT)]);msg('Employee account created.');}catch(PDOException $ex){msg('Email is already registered.');}}go('employees');
 }
 if($a==='toggleemployee'&&admin()){$q=$pdo->prepare('UPDATE users SET active=1-active WHERE id=? AND role="employee"');$q->execute([(int)$_POST['user_id']]);msg('Employee status updated.');go('employees');}
 go();
}
if(empty($_SESSION['user'])){
 $notice=$_SESSION['msg']??'';unset($_SESSION['msg']); ?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>WorkPoint | Login</title>
<style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f1f5fb;font-family:Arial,sans-serif;color:#172033;padding:20px}.login{width:100%;max-width:850px;background:white;border-radius:22px;overflow:hidden;display:grid;grid-template-columns:1fr 1fr;box-shadow:0 20px 60px #1e3a8a18}.hero{padding:48px;background:linear-gradient(145deg,#172554,#2563eb);color:white;display:flex;flex-direction:column;justify-content:space-between;min-height:440px}.logo{font-size:26px;font-weight:800}.logo span{color:#93c5fd}.hero h1{font-size:38px;line-height:1.15}.hero p{line-height:1.7;color:#dbeafe}.form{padding:48px;align-self:center}.form h2{margin:0 0 8px}.muted{color:#718096;margin-bottom:25px}label{display:block;font-size:13px;font-weight:bold;margin:16px 0 7px}input,select,textarea{width:100%;padding:12px;border:1px solid #dbe2ed;border-radius:9px;font:inherit}button,.btn{background:#2563eb;color:white;border:0;border-radius:9px;padding:12px 15px;font-weight:bold;cursor:pointer}button{width:100%;margin-top:20px}.alert{padding:12px;background:#fff1f2;color:#be123c;border-radius:9px;font-size:13px}@media(max-width:650px){.login{grid-template-columns:1fr}.hero{min-height:220px;padding:28px}.hero h1{font-size:28px;margin-bottom:8px}.form{padding:28px}}
</style></head><body><div class="login"><div class="hero"><div class="logo">✓ Work<span>Point</span></div><div><h1>Work smarter.<br>Stay connected.</h1><p>Attendance, assigned tasks, work activities, and reports in one place.</p></div><small>WORK FROM HOME MONITORING SYSTEM</small></div><div class="form"><h2>Welcome back</h2><p class="muted">Sign in to your workspace.</p><?php if($notice):?><div class="alert"><?=e($notice)?></div><?php endif;?>
<form method="post"><input type="hidden" name="token" value="<?=e(token())?>"><input type="hidden" name="action" value="login"><label>Email address</label><input name="email" type="email" required autocomplete="username"><label>Password</label><input name="password" type="password" required autocomplete="current-password"><button>Sign in to WorkPoint →</button></form></div></div></body></html><?php exit;
}
$me=$_SESSION['user'];$uid=(int)$me['id'];$page=$_GET['page']??'dashboard';
$pages=['dashboard','attendance','tasks','activities','reports','employees'];if(!in_array($page,$pages,true)||($page==='employees'&&!admin()))$page='dashboard';
$notice=$_SESSION['msg']??'';unset($_SESSION['msg']);
$employees=$pdo->query('SELECT id,name,email,active FROM users WHERE role="employee" ORDER BY name')->fetchAll();
if(admin()){
 $stats=['Employees'=>(int)$pdo->query('SELECT COUNT(*) FROM users WHERE role="employee" AND active=1')->fetchColumn(),'Present today'=>(int)$pdo->query('SELECT COUNT(DISTINCT user_id) FROM attendance WHERE work_date=CURDATE()')->fetchColumn(),'Open tasks'=>(int)$pdo->query('SELECT COUNT(*) FROM tasks WHERE status!="Completed"')->fetchColumn(),'Completed'=>(int)$pdo->query('SELECT COUNT(*) FROM tasks WHERE status="Completed"')->fetchColumn()];
}else{
 $q=$pdo->prepare('SELECT COUNT(*) FROM tasks WHERE user_id=? AND status!="Completed"');$q->execute([$uid]);$open=(int)$q->fetchColumn();
 $q=$pdo->prepare('SELECT COUNT(*) FROM tasks WHERE user_id=? AND status="Completed"');$q->execute([$uid]);$done=(int)$q->fetchColumn();
 $stats=['Open tasks'=>$open,'Completed tasks'=>$done];
}
$labels=['dashboard'=>'Dashboard','attendance'=>'Attendance','tasks'=>'Tasks','activities'=>'Work Activities','reports'=>'Reports','employees'=>'Employee Accounts'];
?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($labels[$page])?> | WorkPoint</title>
<style>
:root{--blue:#2563eb;--ink:#172033;--muted:#748096;--line:#e7ecf3;--bg:#f5f7fb}*{box-sizing:border-box}body{margin:0;background:var(--bg);font-family:Arial,sans-serif;color:var(--ink);font-size:14px}a{text-decoration:none;color:inherit}.layout{display:flex;min-height:100vh}.side{width:238px;background:white;border-right:1px solid var(--line);padding:23px 15px;display:flex;flex-direction:column;flex-shrink:0}.brand{font-size:24px;font-weight:800;padding:4px 10px 30px}.brand span{color:var(--blue)}.navlabel{font-size:10px;letter-spacing:1.5px;color:#9aa5b5;font-weight:bold;padding:0 12px;margin-bottom:10px}.nav a{display:block;padding:12px;border-radius:9px;color:#64748b;font-weight:bold;margin:3px 0}.nav a:hover,.nav a.active{background:#eaf1ff;color:var(--blue)}.bottom{margin-top:auto;border-top:1px solid var(--line);padding:18px 10px 0;overflow-wrap:anywhere}.bottom small{display:block;color:var(--muted);margin-top:5px}.bottom a{display:block;margin-top:18px;color:#be123c;font-weight:bold}.main{flex:1;min-width:0}.top{height:72px;background:white;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;padding:0 30px}.top h1{font-size:20px;margin:0}.top span{color:var(--muted)}.content{max-width:1400px;margin:auto;padding:28px 30px}.welcome{display:flex;align-items:center;justify-content:space-between;gap:15px;margin-bottom:24px}.welcome h2{font-size:25px;margin:0 0 8px}.welcome p{margin:0;color:var(--muted)}.grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin-bottom:23px}.stat,.card{background:white;border:1px solid var(--line);border-radius:14px;padding:20px}.stat small{color:var(--muted);font-weight:bold}.stat strong{display:block;font-size:29px;margin-top:12px}.card{margin-bottom:18px}.card h3{margin:0 0 16px;font-size:16px}.actions{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:13px}.action{display:block;background:#f8faff;border:1px solid #e2eaf8;border-radius:12px;padding:18px}.action b{display:block;margin-bottom:8px;color:#1d4ed8}.action span{color:var(--muted);line-height:1.5}.row{display:grid;grid-template-columns:1fr 1fr;gap:18px}label{display:block;font-weight:bold;font-size:12px;margin:12px 0 7px}input,select,textarea{width:100%;padding:11px;border:1px solid #dbe2ed;border-radius:8px;font:inherit;background:white}textarea{min-height:85px;resize:vertical}button,.btn{display:inline-block;border:0;border-radius:8px;background:var(--blue);color:white;padding:10px 13px;font-weight:bold;cursor:pointer;font-size:13px}button.secondary,.btn.secondary{background:#eef2ff;color:#1d4ed8}button.danger{background:#fff1f2;color:#be123c}.inline{display:inline-flex;align-items:center;gap:7px}.inline select{width:auto;min-width:125px}.notice{padding:12px 15px;border-radius:9px;background:#dcfce7;color:#166534;margin-bottom:18px}.tablewrap{overflow-x:auto}table{width:100%;border-collapse:collapse;white-space:nowrap}th,td{text-align:left;padding:12px 10px;border-bottom:1px solid var(--line);font-size:13px}th{color:#748096;font-size:11px;text-transform:uppercase;letter-spacing:.5px}td small{display:block;color:var(--muted);white-space:normal;max-width:320px;margin-top:4px}.pill{display:inline-block;padding:5px 8px;border-radius:20px;background:#eef2ff;color:#3730a3;font-size:11px;font-weight:bold}.empty{padding:22px;text-align:center;color:var(--muted)}.muted{color:var(--muted)}@media(max-width:1000px){.side{width:200px}.grid{grid-template-columns:repeat(2,1fr)}.actions{grid-template-columns:repeat(2,1fr)}}@media(max-width:700px){.layout{display:block}.side{width:auto;padding:13px}.brand{padding:8px 8px 15px}.nav{display:flex;flex-wrap:wrap}.navlabel{width:100%;margin-top:8px}.nav a{padding:9px;font-size:12px}.bottom{padding-top:12px}.top{padding:0 18px;height:62px}.content{padding:20px 14px}.row{grid-template-columns:1fr}.welcome{align-items:flex-start;flex-direction:column}.grid{gap:10px}.stat,.card{padding:15px}}
</style></head><body><div class="layout"><aside class="side"><div class="brand">✓ Work<span>Point</span></div><div class="navlabel">MAIN MENU</div><nav class="nav">
<a class="<?=$page==='dashboard'?'active':''?>" href="index.php?page=dashboard">▦ &nbsp; Dashboard</a>
<a class="<?=$page==='attendance'?'active':''?>" href="index.php?page=attendance">◷ &nbsp; Attendance</a>
<a class="<?=$page==='tasks'?'active':''?>" href="index.php?page=tasks">☷ &nbsp; Tasks</a>
<a class="<?=$page==='activities'?'active':''?>" href="index.php?page=activities">✎ &nbsp; Work Activities</a>
<a class="<?=$page==='reports'?'active':''?>" href="index.php?page=reports">▤ &nbsp; Reports</a>
<?php if(admin()):?><a class="<?=$page==='employees'?'active':''?>" href="index.php?page=employees">♙ &nbsp; Employee Accounts</a><?php endif;?>
</nav><div class="bottom"><strong><?=e($me['name'])?></strong><small><?=e(ucfirst($me['role']))?> · <?=e($me['email'])?></small><a href="index.php?logout=1">↪ &nbsp; Logout</a></div></aside>
<main class="main"><header class="top"><h1><?=e($labels[$page])?></h1><span><?=date('D, M j, Y')?></span></header><section class="content">
<?php if($notice):?><div class="notice"><?=e($notice)?></div><?php endif;?>
<?php if($page==='dashboard'):?>
<div class="welcome"><div><h2>Hello, <?=e(explode(' ',$me['name'])[0])?> 👋</h2><p>Here’s an overview of your workday and workspace.</p></div><span class="pill"><?=admin()?'ADMINISTRATOR':'EMPLOYEE'?></span></div>
<div class="grid"><?php foreach($stats as $label=>$value):?><div class="stat"><small><?=e($label)?></small><strong><?=e($value)?></strong></div><?php endforeach;?></div>
<div class="card"><h3>Choose Function</h3><div class="actions">
<a class="action" href="index.php?page=attendance"><b>◷ Attendance</b><span>Clock in/out and review attendance records.</span></a>
<a class="action" href="index.php?page=tasks"><b>☷ Tasks</b><span>View assigned work and update task progress.</span></a>
<a class="action" href="index.php?page=activities"><b>✎ Work Activities</b><span>Submit daily work updates and accomplishments.</span></a>
<a class="action" href="index.php?page=reports"><b>▤ Reports</b><span>Review attendance, tasks, and activity records.</span></a>
</div></div>
<?php if(admin()):?><div class="card"><h3>Administrator tools</h3><p class="muted">Create employee accounts and assign tasks to team members.</p><a class="btn" href="index.php?page=employees">Manage Employees</a> <a class="btn secondary" href="index.php?page=tasks">Assign Tasks</a></div><?php endif;?>
<?php elseif($page==='attendance'):?>
<div class="welcome"><div><h2>Attendance Tracking</h2><p>Record your work session for today.</p></div></div>
<div class="card"><h3>Today's attendance</h3><?php $q=$pdo->prepare('SELECT * FROM attendance WHERE user_id=? AND work_date=CURDATE() ORDER BY id DESC LIMIT 1');$q->execute([$uid]);$today=$q->fetch();?>
<p>Clock in: <strong><?=e($today['clock_in']??'Not recorded')?></strong></p><p>Clock out: <strong><?=e($today['clock_out']??'Not recorded')?></strong></p>
<?php if(!$today||$today['clock_out']):?><form method="post" class="inline"><input type="hidden" name="token" value="<?=e(token())?>"><input type="hidden" name="action" value="clockin"><button>Clock In</button></form><?php else:?><form method="post" class="inline"><input type="hidden" name="token" value="<?=e(token())?>"><input type="hidden" name="action" value="clockout"><button>Clock Out</button></form><?php endif;?></div>
<div class="card"><h3>Attendance history</h3><div class="tablewrap"><table><tr><th>Date</th><?php if(admin()):?><th>Employee</th><?php endif;?><th>Clock In</th><th>Clock Out</th><th>Status</th></tr>
<?php if(admin()){$q=$pdo->query('SELECT a.*,u.name FROM attendance a JOIN users u ON u.id=a.user_id ORDER BY a.work_date DESC,a.clock_in DESC LIMIT 100');}else{$q=$pdo->prepare('SELECT a.*,u.name FROM attendance a JOIN users u ON u.id=a.user_id WHERE a.user_id=? ORDER BY a.work_date DESC,a.clock_in DESC LIMIT 100');$q->execute([$uid]);}$rows=$q->fetchAll();foreach($rows as $r):?><tr><td><?=e($r['work_date'])?></td><?php if(admin()):?><td><?=e($r['name'])?></td><?php endif;?><td><?=e($r['clock_in'])?></td><td><?=e($r['clock_out']??'—')?></td><td><span class="pill"><?=e($r['status'])?></span></td></tr><?php endforeach;?><?php if(!$rows):?><tr><td colspan="5" class="empty">No attendance records yet.</td></tr><?php endif;?></table></div></div>
<?php elseif($page==='tasks'):?>
<div class="welcome"><div><h2>Task Management</h2><p><?=admin()?'Create and assign tasks to employees.':'Review your assigned tasks and update their progress.'?></p></div></div>
<?php if(admin()):?><div class="card"><h3>Assign a new task</h3><form method="post"><input type="hidden" name="token" value="<?=e(token())?>"><input type="hidden" name="action" value="addtask"><div class="row"><div><label>Task title</label><input name="title" maxlength="180" required><label>Assign to employee</label><select name="user_id" required><option value="">Choose employee</option><?php foreach($employees as $emp):if($emp['active']):?><option value="<?=$emp['id']?>"><?=e($emp['name'])?></option><?php endif;endforeach;?></select><label>Due date</label><input type="date" name="due_date"></div><div><label>Description</label><textarea name="description"></textarea><label>Priority</label><select name="priority"><option>Low</option><option selected>Normal</option><option>High</option></select></div></div><p><button>Create Task</button></p></form></div><?php endif;?>
<div class="card"><h3><?=admin()?'All assigned tasks':'My assigned tasks'?></h3><div class="tablewrap"><table><tr><th>Task</th><?php if(admin()):?><th>Employee</th><?php endif;?><th>Priority</th><th>Due date</th><th>Status</th><th>Update</th></tr>
<?php if(admin()){$q=$pdo->query('SELECT t.*,u.name FROM tasks t JOIN users u ON u.id=t.user_id ORDER BY t.created_at DESC');}else{$q=$pdo->prepare('SELECT t.*,u.name FROM tasks t JOIN users u ON u.id=t.user_id WHERE t.user_id=? ORDER BY t.created_at DESC');$q->execute([$uid]);}$rows=$q->fetchAll();foreach($rows as $r):?><tr><td><strong><?=e($r['title'])?></strong><small><?=e($r['description'])?></small></td><?php if(admin()):?><td><?=e($r['name'])?></td><?php endif;?><td><span class="pill"><?=e($r['priority'])?></span></td><td><?=e($r['due_date']??'—')?></td><td><?=e($r['status'])?></td><td><form method="post" class="inline"><input type="hidden" name="token" value="<?=e(token())?>"><input type="hidden" name="action" value="updatetask"><input type="hidden" name="task_id" value="<?=$r['id']?>"><select name="status"><?php foreach(['Pending','In Progress','Completed'] as $s):?><option <?=$r['status']===$s?'selected':''?>><?=$s?></option><?php endforeach;?></select><button>Save</button></form></td></tr><?php endforeach;?><?php if(!$rows):?><tr><td colspan="6" class="empty">No tasks found.</td></tr><?php endif;?></table></div></div>
<?php elseif($page==='activities'):?>
<div class="welcome"><div><h2>Work Activity Log</h2><p>Submit updates on the work you completed or are working on.</p></div></div>
<div class="card"><h3>Submit a work activity</h3><form method="post"><input type="hidden" name="token" value="<?=e(token())?>"><input type="hidden" name="action" value="addactivity"><label>Activity title</label><input name="title" maxlength="180" placeholder="e.g. Prepared weekly report" required><label>Details / accomplishment</label><textarea name="details" placeholder="Describe your progress or completed work..."></textarea><p><button>Submit Activity</button></p></form></div>
<div class="card"><h3><?=admin()?'Team activity updates':'My activity history'?></h3><div class="tablewrap"><table><tr><th>Date & time</th><?php if(admin()):?><th>Employee</th><?php endif;?><th>Activity</th><th>Details</th></tr><?php if(admin()){$q=$pdo->query('SELECT a.*,u.name FROM activity_logs a JOIN users u ON u.id=a.user_id ORDER BY a.created_at DESC LIMIT 150');}else{$q=$pdo->prepare('SELECT a.*,u.name FROM activity_logs a JOIN users u ON u.id=a.user_id WHERE a.user_id=? ORDER BY a.created_at DESC LIMIT 100');$q->execute([$uid]);}$rows=$q->fetchAll();foreach($rows as $r):?><tr><td><?=e($r['created_at'])?></td><?php if(admin()):?><td><?=e($r['name'])?></td><?php endif;?><td><?=e($r['title'])?></td><td><?=e($r['details'])?></td></tr><?php endforeach;?><?php if(!$rows):?><tr><td colspan="4" class="empty">No activity updates yet.</td></tr><?php endif;?></table></div></div>
<?php elseif($page==='reports'):?>
<div class="welcome"><div><h2>Work Reports</h2><p><?=admin()?'Overview of team attendance, tasks, and work activities.':'Summary of your own work records.'?></p></div><button onclick="window.print()">Print Report</button></div>
<div class="grid"><?php if(admin()):?><div class="stat"><small>Active employees</small><strong><?=$stats['Employees']?></strong></div><div class="stat"><small>Employees with attendance today</small><strong><?=$stats['Present today']?></strong></div><div class="stat"><small>Open tasks</small><strong><?=$stats['Open tasks']?></strong></div><div class="stat"><small>Completed tasks</small><strong><?=$stats['Completed']?></strong></div><?php else:?><div class="stat"><small>Open tasks</small><strong><?=$stats['Open tasks']?></strong></div><div class="stat"><small>Completed tasks</small><strong><?=$stats['Completed tasks']?></strong></div><?php endif;?></div>
<div class="card"><h3>Task report</h3><div class="tablewrap"><table><tr><th>Task</th><?php if(admin()):?><th>Employee</th><?php endif;?><th>Priority</th><th>Status</th><th>Due date</th></tr><?php if(admin()){$q=$pdo->query('SELECT t.*,u.name FROM tasks t JOIN users u ON u.id=t.user_id ORDER BY t.created_at DESC');}else{$q=$pdo->prepare('SELECT t.*,u.name FROM tasks t JOIN users u ON u.id=t.user_id WHERE t.user_id=? ORDER BY t.created_at DESC');$q->execute([$uid]);}$rows=$q->fetchAll();foreach($rows as $r):?><tr><td><?=e($r['title'])?></td><?php if(admin()):?><td><?=e($r['name'])?></td><?php endif;?><td><?=e($r['priority'])?></td><td><?=e($r['status'])?></td><td><?=e($r['due_date']??'—')?></td></tr><?php endforeach;?><?php if(!$rows):?><tr><td colspan="5" class="empty">No tasks to report.</td></tr><?php endif;?></table></div></div>
<div class="card"><h3>Recent activity report</h3><div class="tablewrap"><table><tr><th>Date & time</th><?php if(admin()):?><th>Employee</th><?php endif;?><th>Activity</th><th>Details</th></tr><?php if(admin()){$q=$pdo->query('SELECT a.*,u.name FROM activity_logs a JOIN users u ON u.id=a.user_id ORDER BY a.created_at DESC LIMIT 100');}else{$q=$pdo->prepare('SELECT a.*,u.name FROM activity_logs a JOIN users u ON u.id=a.user_id WHERE a.user_id=? ORDER BY a.created_at DESC LIMIT 100');$q->execute([$uid]);}$rows=$q->fetchAll();foreach($rows as $r):?><tr><td><?=e($r['created_at'])?></td><?php if(admin()):?><td><?=e($r['name'])?></td><?php endif;?><td><?=e($r['title'])?></td><td><?=e($r['details'])?></td></tr><?php endforeach;?><?php if(!$rows):?><tr><td colspan="4" class="empty">No activity records.</td></tr><?php endif;?></table></div></div>
<?php elseif($page==='employees'&&admin()):?>
<div class="welcome"><div><h2>Employee Accounts</h2><p>Create employee logins and enable or disable access.</p></div></div>
<div class="card"><h3>Create employee account</h3><form method="post"><input type="hidden" name="token" value="<?=e(token())?>"><input type="hidden" name="action" value="addemployee"><div class="row"><div><label>Full name</label><input name="name" maxlength="120" required></div><div><label>Email</label><input name="email" type="email" required></div></div><label>Temporary password (at least 8 characters)</label><input name="password" type="password" minlength="8" required><p><button>Create Account</button></p></form></div>
<div class="card"><h3>Employee list</h3><div class="tablewrap"><table><tr><th>Name</th><th>Email</th><th>Access</th><th>Action</th></tr><?php foreach($employees as $emp):?><tr><td><?=e($emp['name'])?></td><td><?=e($emp['email'])?></td><td><span class="pill"><?=$emp['active']?'Active':'Inactive'?></span></td><td><form method="post"><input type="hidden" name="token" value="<?=e(token())?>"><input type="hidden" name="action" value="toggleemployee"><input type="hidden" name="user_id" value="<?=$emp['id']?>"><button class="<?=$emp['active']?'danger':'secondary'?>"><?=$emp['active']?'Disable':'Enable'?></button></form></td></tr><?php endforeach;?><?php if(!$employees):?><tr><td colspan="4" class="empty">No employee accounts created yet.</td></tr><?php endif;?></table></div></div>
<?php endif;?>
<footer style="text-align:center;color:#94a3b8;padding:22px;font-size:12px">© <?=date('Y')?> WorkPoint · Work From Home Monitoring System</footer>
</section></main></div></body></html>
