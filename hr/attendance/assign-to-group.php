<?php
session_start();

if (file_exists(__DIR__ . '/../../config/db.php')) {
    require_once __DIR__ . '/../../config/db.php';
    $conn = getDB();
} elseif (file_exists(__DIR__ . '/../config/db.php')) {
    require_once __DIR__ . '/../config/db.php';
    $conn = getDB();
} elseif (file_exists(__DIR__ . '/../db_connect.php')) {
    include __DIR__ . '/../db_connect.php';
} else {
    die('Database connection not found.');
}

function table_exists($conn, $name) {
    $name = $conn->real_escape_string($name);
    $r = @$conn->query("SHOW TABLES LIKE '$name'");
    return $r && $r->num_rows > 0;
}

$conn->query("CREATE TABLE IF NOT EXISTS attendance_groups (
    id INT AUTO_INCREMENT PRIMARY KEY,
    company_name VARCHAR(150) DEFAULT NULL,
    group_name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_group (group_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$conn->query("CREATE TABLE IF NOT EXISTS employee_group_assign (
    id INT AUTO_INCREMENT PRIMARY KEY,
    emp_no VARCHAR(50) NOT NULL,
    emp_name VARCHAR(150) DEFAULT NULL,
    group_name VARCHAR(100) NOT NULL,
    company_name VARCHAR(150) DEFAULT NULL,
    division_name VARCHAR(150) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_emp_group (emp_no, group_name),
    INDEX(emp_no), INDEX(group_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$conn->query("CREATE TABLE IF NOT EXISTS supervisor_group_assign (
    id INT AUTO_INCREMENT PRIMARY KEY,
    company_name VARCHAR(150) DEFAULT NULL,
    supervisor VARCHAR(150) NOT NULL,
    group_name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Companies
$companies = [];
$cr = @$conn->query("SELECT company_name FROM companies ORDER BY company_name");
if ($cr) while ($c = $cr->fetch_assoc()) $companies[] = $c['company_name'];
if (empty($companies)) {
    $companies = ['Sipway Campus Pvt Ltd', 'Sipway Higher Education Pvt Ltd', 'Sipway Online School'];
}

// Divisions
$divisions = [];
if (table_exists($conn, 'divisions')) {
    $dr = @$conn->query("SELECT division_name FROM divisions ORDER BY division_name");
    if ($dr) while ($d = $dr->fetch_assoc()) $divisions[] = $d['division_name'];
}
if (empty($divisions)) $divisions = ['Head Office', 'Operations', 'Academic', 'Admin'];

// Groups
$groups = [];
$gr = @$conn->query("SELECT group_name FROM attendance_groups ORDER BY group_name");
if ($gr) while ($g = $gr->fetch_assoc()) $groups[] = $g['group_name'];
if (empty($groups)) $groups = ['All', 'General Shift', 'Evening Shift', 'WFH', 'WFH call center', 'Sipway Campus ALL', 'TEST'];

// Employees map
$all_emps = [];
$er = @$conn->query("SELECT emp_no, full_name, name_with_initials, first_name, last_name FROM employees ORDER BY emp_no LIMIT 2000");
if ($er) while ($e = $er->fetch_assoc()) {
    $name = $e['full_name'] ?: $e['name_with_initials'] ?: trim(($e['first_name']??'').' '.($e['last_name']??''));
    $all_emps[] = ['emp_no'=>$e['emp_no'], 'label'=>$e['emp_no'].' | '.($name ?: $e['emp_no']), 'name'=>$name ?: $e['emp_no']];
}

$tab = $_GET['tab'] ?? $_POST['tab'] ?? 'assign';
if (!in_array($tab, ['assign', 'search', 'supervisor'], true)) $tab = 'assign';

$message = '';
$msgType = '';

// Filter employees for dual list
$available = $all_emps;
$selected = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'filter') {
    $tab = 'assign';
    // keep company/division/group in form; available stays all for simplicity
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_assign') {
    $tab = 'assign';
    $company = trim($_POST['company_name'] ?? '');
    $division = trim($_POST['division_name'] ?? '');
    $group = trim($_POST['group_name'] ?? '');
    $emps = $_POST['selected_emps'] ?? [];
    if (!is_array($emps)) $emps = [];

    if ($group === '' || empty($emps)) {
        $message = 'Select Group and at least one employee.';
        $msgType = 'error';
    } else {
        $st = $conn->prepare("INSERT INTO employee_group_assign (emp_no, emp_name, group_name, company_name, division_name) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE emp_name=VALUES(emp_name), company_name=VALUES(company_name), division_name=VALUES(division_name)");
        $n = 0;
        foreach ($emps as $label) {
            $eno = $label;
            $ename = $label;
            if (preg_match('/^(\S+)\s*\|\s*(.+)$/', $label, $m)) {
                $eno = $m[1];
                $ename = trim($m[2]);
            }
            $st->bind_param("sssss", $eno, $ename, $group, $company, $division);
            $st->execute();
            $n++;
        }
        $st->close();
        $message = "Assigned $n employee(s) to group '$group'.";
        $msgType = 'success';
    }
}

// Search
$search_emp = trim($_POST['search_emp'] ?? '');
$search_rows = [];
if ($tab === 'search' && ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'search')) {
    $eno = $search_emp;
    if (preg_match('/^(\S+)\s*\|/', $search_emp, $m)) $eno = $m[1];
    if ($eno !== '') {
        $st = $conn->prepare("SELECT emp_name, group_name FROM employee_group_assign WHERE emp_no=? OR emp_name LIKE ? ORDER BY group_name");
        $like = '%'.$search_emp.'%';
        $st->bind_param("ss", $eno, $like);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) $search_rows[] = $r;
        $st->close();
    }
}

// Supervisor save
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_supervisor') {
    $tab = 'supervisor';
    $company = trim($_POST['sup_company'] ?? '');
    $supervisor = trim($_POST['supervisor'] ?? '');
    $group = trim($_POST['sup_group'] ?? '');
    if ($company === '' || $supervisor === '' || $group === '') {
        $message = 'Company, Supervisor and Group are required.';
        $msgType = 'error';
    } else {
        $st = $conn->prepare("INSERT INTO supervisor_group_assign (company_name, supervisor, group_name) VALUES (?,?,?)");
        $st->bind_param("sss", $company, $supervisor, $group);
        $st->execute();
        $st->close();
        $message = 'Supervisor assigned to group.';
        $msgType = 'success';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Assign to Group | SMART HRIS™</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<style>
:root{--nav-bg:#1a2332;--page-bg:#f4f6f9;--border:#e2e8f0;--accent:#2563eb}
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Inter',system-ui,sans-serif;background:var(--page-bg);color:#0f172a;font-size:13.5px;min-height:100vh}
.navbar{background:var(--nav-bg);height:52px;display:flex;align-items:center;padding:0 18px;position:sticky;top:0;z-index:100}
.nav-left{display:flex;align-items:center;gap:14px}
.brand{display:flex;align-items:center;gap:8px;color:#fff;font-weight:600;font-size:14px;text-decoration:none}
.brand-icon{width:26px;height:26px;background:linear-gradient(135deg,#3b82f6,#60a5fa);border-radius:6px;display:grid;place-items:center;font-size:11px;color:#fff}
.nav-btn{width:32px;height:32px;border:none;background:transparent;color:#94a3b8;border-radius:6px;cursor:pointer;display:grid;place-items:center;font-size:13px;text-decoration:none}
.nav-btn:hover{background:rgba(255,255,255,.1);color:#fff}
.support-btn{background:transparent;border:none;color:#94a3b8;font-size:12.5px;padding:5px 8px;border-radius:6px;cursor:pointer}
.search-nav{flex:1;max-width:340px;margin:0 20px;position:relative}
.search-nav input{width:100%;height:32px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.1);border-radius:7px;padding:0 12px 0 32px;color:#e2e8f0;font-size:12.5px;outline:none}
.search-nav i{position:absolute;left:11px;top:50%;transform:translateY(-50%);color:#64748b;font-size:11px}
.nav-right{display:flex;align-items:center;gap:10px;margin-left:auto}
.welcome{color:#94a3b8;font-size:12.5px}.welcome strong{color:#f1f5f9;font-weight:500}
.avatar{width:30px;height:30px;border-radius:50%;background:linear-gradient(135deg,#3b82f6,#8b5cf6);display:grid;place-items:center;color:#fff;font-weight:600;font-size:12px}

.wrap{max-width:980px;margin:18px auto;padding:0 16px 40px}
.card{background:#fff;border:1px solid var(--border);border-radius:8px;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,.04)}
.tabs{display:flex;background:#f1f5f9;border-bottom:1px solid var(--border)}
.tab{padding:12px 18px;font-size:13px;color:#64748b;text-decoration:none;border-right:1px solid var(--border)}
.tab.active{background:#fff;color:#0f172a;font-weight:500;border-top:2px solid #ef4444}
.tab:hover{color:var(--accent)}
.panel{padding:22px 24px 28px}
.panel h2{font-size:16px;font-weight:600;margin-bottom:14px;padding-bottom:10px;border-bottom:1px solid var(--border);color:#1e293b}

.form-row{display:flex;align-items:center;gap:14px;margin-bottom:12px}
.form-row label{min-width:110px;font-size:13px;font-weight:500;color:#334155}
.form-row label .req{color:#ef4444}
.form-row select,.form-row input[type="text"]{
    flex:1;max-width:420px;height:36px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;font-size:13px;font-family:inherit;background:#fff
}
.btn-filter{height:34px;padding:0 16px;background:#3b82f6;color:#fff;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;margin:6px 0 12px}
.btn-filter:hover{background:#2563eb}
.btn-save{
    width:72px;height:64px;background:#16a34a;color:#fff;border:none;border-radius:10px;cursor:pointer;font-family:inherit;
    display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;font-size:12px;font-weight:600;margin-bottom:18px
}
.btn-save i{font-size:18px}
.btn-save:hover{background:#15803d}

.dual{display:grid;grid-template-columns:1fr 70px 1fr;gap:12px;align-items:start;margin-top:8px}
.dual h3{font-size:13.5px;font-weight:600;margin-bottom:8px}
.list-tools{display:flex;gap:8px;margin-bottom:8px;flex-wrap:wrap}
.list-tools button{height:30px;padding:0 12px;background:#3b82f6;color:#fff;border:none;border-radius:5px;font-size:12px;cursor:pointer;font-family:inherit}
.list-tools button:hover{background:#2563eb}
select.multi{width:100%;min-height:180px;border:1px solid #cbd5e1;border-radius:6px;padding:6px;font-size:12.5px;font-family:inherit}
.move-btns{display:flex;flex-direction:column;gap:10px;align-items:center;padding-top:48px}
.move-btns button{width:42px;height:36px;border:none;border-radius:6px;color:#fff;font-weight:700;cursor:pointer;font-size:16px}
.btn-to{background:#16a34a}.btn-from{background:#ea580c}
.count{font-size:12px;color:#94a3b8;margin:6px 0}

.alert{padding:10px 14px;border-radius:8px;margin-bottom:12px;font-size:13px}
.alert.success{background:#dcfce7;color:#166534}
.alert.error{background:#fee2e2;color:#991b1b}

.btn-search{height:36px;padding:0 18px;background:#ea580c;color:#fff;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;margin-top:8px}
.btn-search:hover{background:#c2410c}
.table-wrap{margin-top:16px;border:1px solid var(--border);border-radius:6px;overflow:hidden;max-width:560px}
table{width:100%;border-collapse:collapse;font-size:13px}
thead th{background:#3b6fd4;color:#fff;padding:10px 14px;text-align:left}
tbody td{padding:9px 14px;border-bottom:1px solid #f1f5f9}
tr:nth-child(even){background:#f8fafc}

@media(max-width:800px){.dual{grid-template-columns:1fr}.move-btns{flex-direction:row;padding-top:0}.search-nav,.welcome{display:none}}
</style>
</head>
<body>
<nav class="navbar">
<div class="nav-left">
<a href="../index.php" class="brand"><div class="brand-icon"><i class="fas fa-th-large"></i></div><span>SMART HRIS <sup style="font-size:8px;opacity:.7">™</sup></span></a>
<a href="index.php" class="nav-btn"><i class="fas fa-arrow-left"></i></a>
<a href="../index.php" class="nav-btn"><i class="fas fa-home"></i></a>
<button class="support-btn">Support <i class="fas fa-chevron-down" style="font-size:9px"></i></button>
</div>
<div class="search-nav"><i class="fas fa-search"></i><input type="text" placeholder="Search..."></div>
<div class="nav-right"><span class="welcome">Welcome <strong>Sameera</strong></span><button class="nav-btn"><i class="fas fa-cog"></i></button><div class="avatar">S</div></div>
</nav>

<div class="wrap">
<div class="card">
<div class="tabs">
    <a class="tab <?= $tab==='assign'?'active':'' ?>" href="?tab=assign">Assign to Group</a>
    <a class="tab <?= $tab==='search'?'active':'' ?>" href="?tab=search">Search</a>
    <a class="tab <?= $tab==='supervisor'?'active':'' ?>" href="?tab=supervisor">Supervisor Assign To Group</a>
</div>
<div class="panel">

<?php if ($message): ?>
<div class="alert <?= $msgType ?>"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<?php if ($tab === 'assign'): ?>
<h2>Assign To Group</h2>
<form method="POST" id="assignForm">
<input type="hidden" name="tab" value="assign">
<input type="hidden" name="action" id="formAction" value="save_assign">

<div class="form-row">
    <label>Company</label>
    <select name="company_name">
        <option value="">-select-</option>
        <?php foreach ($companies as $c): ?>
        <option value="<?= htmlspecialchars($c) ?>"><?= htmlspecialchars($c) ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="form-row">
    <label>Division</label>
    <select name="division_name">
        <option value="">-select Division-</option>
        <?php foreach ($divisions as $d): ?>
        <option value="<?= htmlspecialchars($d) ?>"><?= htmlspecialchars($d) ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="form-row">
    <label>Select Group</label>
    <select name="group_name" id="group_name">
        <option value="">-select Group-</option>
        <?php foreach ($groups as $g): ?>
        <option value="<?= htmlspecialchars($g) ?>"><?= htmlspecialchars($g) ?></option>
        <?php endforeach; ?>
    </select>
</div>

<button type="button" class="btn-filter" onclick="document.getElementById('formAction').value='filter'; document.getElementById('assignForm').submit();">Filter Employees</button>
<br>
<button type="submit" class="btn-save" onclick="document.getElementById('formAction').value='save_assign'; syncSelected();"><i class="fas fa-save"></i> Save</button>

<div class="dual">
    <div>
        <h3>Select Employees for the Group</h3>
        <div class="list-tools">
            <button type="button" onclick="selectAll('avail')">Select All</button>
            <button type="button" onclick="deselectAll('avail')">Deselect All</button>
        </div>
        <select id="avail" class="multi" multiple size="12">
            <?php foreach ($available as $e): ?>
            <option value="<?= htmlspecialchars($e['label']) ?>"><?= htmlspecialchars($e['label']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="move-btns">
        <button type="button" class="btn-to" onclick="moveRight()">&gt;</button>
        <button type="button" class="btn-from" onclick="moveLeft()">&lt;</button>
    </div>
    <div>
        <h3>Selected Employees</h3>
        <p class="count" id="selCount">0 Employees Found.</p>
        <div class="list-tools">
            <button type="button" onclick="selectAll('selected')">Select All</button>
            <button type="button" onclick="deselectAll('selected')">Deselect All</button>
        </div>
        <select id="selected" class="multi" multiple size="12" name="selected_emps[]"></select>
    </div>
</div>
</form>

<script>
function updateCount(){
    const n = document.getElementById('selected').options.length;
    document.getElementById('selCount').textContent = n + ' Employees Found.';
}
function moveRight(){
    const a = document.getElementById('avail');
    const s = document.getElementById('selected');
    [...a.selectedOptions].forEach(o=>{ s.add(new Option(o.text, o.value)); o.remove(); });
    updateCount();
}
function moveLeft(){
    const a = document.getElementById('avail');
    const s = document.getElementById('selected');
    [...s.selectedOptions].forEach(o=>{ a.add(new Option(o.text, o.value)); o.remove(); });
    updateCount();
}
function selectAll(id){ [...document.getElementById(id).options].forEach(o=>o.selected=true); }
function deselectAll(id){ [...document.getElementById(id).options].forEach(o=>o.selected=false); }
function syncSelected(){
    const s = document.getElementById('selected');
    [...s.options].forEach(o=>o.selected=true);
}
updateCount();
</script>

<?php elseif ($tab === 'search'): ?>
<h2>Search Employee Assigned Group</h2>
<form method="POST">
<input type="hidden" name="tab" value="search">
<input type="hidden" name="action" value="search">
<div class="form-row">
    <label>Employee</label>
    <input type="text" name="search_emp" list="empList" value="<?= htmlspecialchars($search_emp) ?>" placeholder="Emp no | Name" autocomplete="off">
    <datalist id="empList">
        <?php foreach ($all_emps as $e): ?>
        <option value="<?= htmlspecialchars($e['label']) ?>">
        <?php endforeach; ?>
    </datalist>
</div>
<button type="submit" class="btn-search">Search</button>
</form>

<?php if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='search'): ?>
<div class="table-wrap">
<table>
<thead><tr><th>Employee Name</th><th>Group Name</th></tr></thead>
<tbody>
<?php if (empty($search_rows)): ?>
<tr><td colspan="2" style="text-align:center;padding:18px;color:#94a3b8">No assignment found.</td></tr>
<?php else: foreach ($search_rows as $r): ?>
<tr>
    <td><?= htmlspecialchars($r['emp_name'] ?? '') ?></td>
    <td><?= htmlspecialchars($r['group_name'] ?? '') ?></td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>
<?php endif; ?>

<?php else: /* supervisor */ ?>
<h2>Supervisor Assign To Group</h2>
<form method="POST">
<input type="hidden" name="tab" value="supervisor">
<input type="hidden" name="action" value="save_supervisor">
<div class="form-row">
    <label>Company <span class="req">*</span></label>
    <select name="sup_company" required>
        <option value="">-select-</option>
        <?php foreach ($companies as $c): ?>
        <option value="<?= htmlspecialchars($c) ?>"><?= htmlspecialchars($c) ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="form-row">
    <label>Supervisor <span class="req">*</span></label>
    <input type="text" name="supervisor" list="empList2" required autocomplete="off">
    <datalist id="empList2">
        <?php foreach ($all_emps as $e): ?>
        <option value="<?= htmlspecialchars($e['label']) ?>">
        <?php endforeach; ?>
    </datalist>
</div>
<div class="form-row">
    <label>Group <span class="req">*</span></label>
    <select name="sup_group" required>
        <option value="">-select-</option>
        <?php foreach ($groups as $g): ?>
        <option value="<?= htmlspecialchars($g) ?>"><?= htmlspecialchars($g) ?></option>
        <?php endforeach; ?>
    </select>
</div>
<button type="submit" class="btn-save"><i class="fas fa-save"></i> Save</button>
</form>
<?php endif; ?>

</div>
</div>
</div>
</body>
</html>
