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

$conn->query("CREATE TABLE IF NOT EXISTS holiday_assignments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    assign_type VARCHAR(20) DEFAULT 'employee',
    target_name VARCHAR(150) DEFAULT NULL,
    emp_no VARCHAR(50) DEFAULT NULL,
    holiday_name VARCHAR(150) DEFAULT NULL,
    holiday_date DATE DEFAULT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX(emp_no), INDEX(holiday_name), INDEX(holiday_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Holidays list
$holidays = [];
$hr = @$conn->query("SELECT holiday_name FROM holidays ORDER BY holiday_name");
if ($hr) while ($h = $hr->fetch_assoc()) $holidays[] = $h['holiday_name'];
if (empty($holidays)) {
    $holidays = ['Poya Day','National Day','May Day','Christmas Day','Company Holiday'];
}

// Employees
$employees = [];
$er = @$conn->query("SELECT emp_no, full_name, name_with_initials, first_name, last_name FROM employees ORDER BY emp_no LIMIT 800");
if ($er) while ($e = $er->fetch_assoc()) {
    $name = $e['full_name'] ?: $e['name_with_initials'] ?: trim(($e['first_name']??'').' '.($e['last_name']??''));
    $employees[] = ['emp_no'=>$e['emp_no'], 'label'=>$e['emp_no'].' | '.($name ?: $e['emp_no'])];
}

// Groups (optional)
$groups = ['ALL','General Shift','Evening Shift','WFH','Admin','HR'];
$gr = @$conn->query("SELECT group_name FROM attendance_groups ORDER BY group_name");
if ($gr) {
    $groups = [];
    while ($g = $gr->fetch_assoc()) $groups[] = $g['group_name'];
}

$message = '';
$msgType = '';

// Delete
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $conn->query("DELETE FROM holiday_assignments WHERE id=$id");
    header('Location: assign-to-holidays.php?msg=deleted');
    exit;
}
if (isset($_GET['msg']) && $_GET['msg']==='deleted') {
    $message = 'Assignment deleted.';
    $msgType = 'success';
}

// Dates added via JS list (multiple dates)
$dates_json = $_POST['dates_json'] ?? '[]';
$dates_list = json_decode($dates_json, true);
if (!is_array($dates_list)) $dates_list = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'assign') {
    $type = ($_POST['assign_type'] ?? 'employee') === 'group' ? 'group' : 'employee';
    $target = trim($_POST['target_name'] ?? '');
    $holiday = trim($_POST['holiday_name'] ?? '');
    $single_date = $_POST['holiday_date'] ?? '';
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($single_date !== '' && !in_array($single_date, $dates_list)) {
        $dates_list[] = $single_date;
    }

    if ($target === '' || $holiday === '' || empty($dates_list)) {
        $message = 'Employee/Group, Holiday Name and at least one Date are required.';
        $msgType = 'error';
    } else {
        $emp_no = null;
        if ($type === 'employee') {
            $emp_no = $target;
            if (preg_match('/^(\S+)\s*\|/', $target, $m)) $emp_no = $m[1];
        }
        $st = $conn->prepare("INSERT INTO holiday_assignments (assign_type, target_name, emp_no, holiday_name, holiday_date, is_active) VALUES (?,?,?,?,?,?)");
        $n = 0;
        foreach ($dates_list as $d) {
            $d = trim($d);
            if ($d === '') continue;
            $st->bind_param("sssssi", $type, $target, $emp_no, $holiday, $d, $is_active);
            $st->execute();
            $n++;
        }
        $st->close();
        $message = "Assigned holiday '$holiday' on $n date(s).";
        $msgType = 'success';
        $dates_list = [];
    }
}

// Search
$filter_holiday = trim($_POST['filter_holiday'] ?? $_GET['filter_holiday'] ?? '');
$filter_emp = trim($_POST['filter_emp'] ?? $_GET['filter_emp'] ?? '');
$filter_from = $_POST['filter_from'] ?? $_GET['filter_from'] ?? '';
$filter_to = $_POST['filter_to'] ?? $_GET['filter_to'] ?? '';
$searched = ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'search')
    || $filter_holiday !== '' || $filter_emp !== '' || $filter_from !== '';

$results = [];
if ($searched || true) {
    // always show recent assignments; search narrows
    $sql = "SELECT * FROM holiday_assignments WHERE 1=1";
    $params = []; $types = '';
    if ($filter_holiday !== '') { $sql .= " AND holiday_name=?"; $params[] = $filter_holiday; $types .= 's'; }
    if ($filter_emp !== '') {
        $eno = $filter_emp;
        if (preg_match('/^(\S+)\s*\|/', $filter_emp, $m)) $eno = $m[1];
        $sql .= " AND (emp_no=? OR target_name LIKE ?)";
        $params[] = $eno; $params[] = '%'.$filter_emp.'%'; $types .= 'ss';
    }
    if ($filter_from !== '') { $sql .= " AND holiday_date>=?"; $params[] = $filter_from; $types .= 's'; }
    if ($filter_to !== '') { $sql .= " AND holiday_date<=?"; $params[] = $filter_to; $types .= 's'; }
    $sql .= " ORDER BY id DESC LIMIT 200";
    $st = $conn->prepare($sql);
    if ($params) $st->bind_param($types, ...$params);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) $results[] = $r;
    $st->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Assign to Holidays | SMART HRIS™</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<style>
:root{--nav-bg:#1a2332;--page-bg:#f8fafc;--border:#e2e8f0}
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
.container{max-width:900px;margin:0 auto;padding:22px 20px 50px}
.page-title{font-size:18px;font-weight:600;margin-bottom:18px;color:#1e293b;padding-bottom:10px;border-bottom:1px solid var(--border)}

.radio-row{display:flex;align-items:center;gap:16px;margin-bottom:16px;flex-wrap:wrap}
.radio-row label{font-size:13px;display:flex;align-items:center;gap:6px;cursor:pointer}
.btn-select{height:34px;padding:0 16px;background:#1e3a5f;color:#fff;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit}
.btn-select:hover{background:#172554}

.form-row{display:flex;align-items:center;gap:12px;margin-bottom:12px;flex-wrap:wrap}
.form-row>label{font-size:13px;font-weight:500;color:#334155;min-width:140px}
.form-row input[type="text"],.form-row input[type="date"],.form-row select{
    height:34px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;font-size:13px;font-family:inherit;background:#fff;min-width:220px
}
.btn-add{height:34px;padding:0 14px;background:#3b82f6;color:#fff;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit}
.btn-add:hover{background:#2563eb}
.date-chips{display:flex;flex-wrap:wrap;gap:6px;margin:4px 0 8px 152px}
.chip{background:#e0e7ff;color:#3730a3;padding:4px 10px;border-radius:20px;font-size:12px;display:inline-flex;align-items:center;gap:6px}
.chip button{border:none;background:none;cursor:pointer;color:#6366f1;font-size:14px;line-height:1}

.btn-row{display:flex;gap:12px;margin:20px 0 28px}
.btn-box{width:88px;height:72px;border:none;border-radius:10px;color:#fff;cursor:pointer;font-family:inherit;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;font-size:12px;font-weight:600;text-decoration:none}
.btn-box i{font-size:20px}
.btn-green{background:#16a34a}.btn-green:hover{background:#15803d}
.btn-gray{background:#94a3b8}.btn-gray:hover{background:#64748b}

.search-bar{display:flex;align-items:flex-end;gap:14px;flex-wrap:wrap;padding-top:8px;border-top:1px solid var(--border)}
.search-bar .fld{display:flex;flex-direction:column;gap:4px}
.search-bar .fld label{font-size:12px;color:#64748b}
.search-bar select,.search-bar input{height:34px;border:1px solid #cbd5e1;border-radius:6px;padding:0 10px;font-size:13px;font-family:inherit}
.btn-search{height:36px;padding:0 18px;background:#ea580c;color:#fff;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit}
.btn-search:hover{background:#c2410c}

.alert{padding:10px 14px;border-radius:8px;margin-bottom:12px;font-size:13px}
.alert.success{background:#dcfce7;color:#166534}
.alert.error{background:#fee2e2;color:#991b1b}

.table-wrap{margin-top:20px;border:1px solid var(--border);border-radius:8px;overflow:auto}
table{width:100%;border-collapse:collapse;font-size:12.5px}
thead th{background:#3b6fd4;color:#fff;padding:10px 12px;text-align:left}
tbody td{padding:9px 12px;border-bottom:1px solid #f1f5f9}
tr:nth-child(even){background:#f8fafc}
.del{color:#dc2626;text-decoration:none;font-size:12px}

.modal-bg{display:none;position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:200;align-items:center;justify-content:center}
.modal-bg.open{display:flex}
.modal{background:#fff;border-radius:12px;width:min(480px,92vw);max-height:70vh;overflow:hidden;box-shadow:0 20px 40px rgba(0,0,0,.2)}
.modal-h{padding:14px 16px;border-bottom:1px solid var(--border);font-weight:600;display:flex;justify-content:space-between;align-items:center}
.modal-b{padding:12px;overflow:auto;max-height:50vh}
.modal-b input{width:100%;height:34px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;margin-bottom:10px;font-size:13px}
.item{padding:8px 10px;border-radius:6px;cursor:pointer;font-size:13px}
.item:hover{background:#eff6ff}
@media(max-width:700px){.search-nav,.welcome{display:none}.date-chips{margin-left:0}}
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

<main class="container">
<h1 class="page-title">Assign to Holidays</h1>

<?php if ($message): ?>
<div class="alert <?= $msgType ?>"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<form method="POST" id="assignForm">
<input type="hidden" name="action" value="assign">
<input type="hidden" name="dates_json" id="dates_json" value="<?= htmlspecialchars(json_encode($dates_list)) ?>">

<div class="radio-row">
    <label><input type="radio" name="assign_type" value="employee" id="typeEmp" checked onchange="syncType()"> By Employee</label>
    <label><input type="radio" name="assign_type" value="group" id="typeGroup" onchange="syncType()"> By Group</label>
    <button type="button" class="btn-select" onclick="openSelect()">Select</button>
</div>

<div class="form-row">
    <label>Employee/ Group Name</label>
    <input type="text" name="target_name" id="target_name" list="targetList" autocomplete="off">
    <datalist id="targetList"></datalist>
</div>
<div class="form-row">
    <label>Holiday Name</label>
    <select name="holiday_name">
        <option value="">-select-</option>
        <?php foreach ($holidays as $h): ?>
        <option value="<?= htmlspecialchars($h) ?>"><?= htmlspecialchars($h) ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="form-row">
    <label>Date</label>
    <input type="date" id="date_input">
    <button type="button" class="btn-add" onclick="addDate()">Add</button>
</div>
<div class="date-chips" id="dateChips"></div>
<div class="form-row">
    <label>Is Active Holiday</label>
    <label style="min-width:auto;font-weight:400"><input type="checkbox" name="is_active" value="1" checked> IsActive</label>
</div>

<div class="btn-row">
    <button type="submit" class="btn-box btn-green"><i class="fas fa-sign-in-alt"></i> Assign</button>
    <a href="assign-to-holidays.php" class="btn-box btn-gray"><i class="fas fa-file"></i> New Assign</a>
</div>
</form>

<form method="POST" class="search-bar">
<input type="hidden" name="action" value="search">
<div class="fld">
    <label>Holiday</label>
    <select name="filter_holiday">
        <option value="">-select-</option>
        <?php foreach ($holidays as $h): ?>
        <option value="<?= htmlspecialchars($h) ?>" <?= $filter_holiday===$h?'selected':'' ?>><?= htmlspecialchars($h) ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="fld">
    <label>Employee</label>
    <input type="text" name="filter_emp" value="<?= htmlspecialchars($filter_emp) ?>" list="empListAll">
    <datalist id="empListAll">
        <?php foreach ($employees as $e): ?>
        <option value="<?= htmlspecialchars($e['label']) ?>">
        <?php endforeach; ?>
    </datalist>
</div>
<div class="fld">
    <label>Date</label>
    <div style="display:flex;gap:6px">
        <input type="date" name="filter_from" value="<?= htmlspecialchars($filter_from) ?>">
        <input type="date" name="filter_to" value="<?= htmlspecialchars($filter_to) ?>">
    </div>
</div>
<button type="submit" class="btn-search">search</button>
</form>

<?php if (!empty($results)): ?>
<div class="table-wrap">
<table>
<thead>
<tr>
    <th>ID</th>
    <th>Type</th>
    <th>Employee / Group</th>
    <th>Holiday</th>
    <th>Date</th>
    <th>Active</th>
    <th>Action</th>
</tr>
</thead>
<tbody>
<?php foreach ($results as $r): ?>
<tr>
    <td><?= (int)$r['id'] ?></td>
    <td><?= htmlspecialchars($r['assign_type'] ?? '') ?></td>
    <td><?= htmlspecialchars($r['target_name'] ?? $r['emp_no'] ?? '') ?></td>
    <td><?= htmlspecialchars($r['holiday_name'] ?? '') ?></td>
    <td><?= htmlspecialchars($r['holiday_date'] ?? '') ?></td>
    <td><?= !empty($r['is_active']) ? 'Yes' : 'No' ?></td>
    <td><a class="del" href="?delete=<?= (int)$r['id'] ?>" onclick="return confirm('Delete?')">Delete</a></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<p style="margin-top:8px;font-size:12px;color:#64748b"><?= count($results) ?> record(s)</p>
<?php endif; ?>
</main>

<div class="modal-bg" id="selModal">
    <div class="modal">
        <div class="modal-h"><span id="modalTitle">Select Employee</span>
            <button type="button" onclick="closeSelect()" style="border:none;background:none;cursor:pointer;font-size:18px">&times;</button>
        </div>
        <div class="modal-b">
            <input type="text" id="selFilter" placeholder="Filter..." oninput="filterSel()">
            <div id="selList"></div>
        </div>
    </div>
</div>

<script>
const employees = <?= json_encode(array_column($employees, 'label')) ?>;
const groups = <?= json_encode(array_values($groups)) ?>;
let dates = <?= json_encode(array_values($dates_list)) ?>;

function syncType(){
    const isGroup = document.getElementById('typeGroup').checked;
    document.getElementById('modalTitle').textContent = isGroup ? 'Select Group' : 'Select Employee';
    const list = document.getElementById('targetList');
    list.innerHTML = '';
    (isGroup ? groups : employees).forEach(v=>{
        const o = document.createElement('option');
        o.value = v;
        list.appendChild(o);
    });
}
syncType();

function openSelect(){
    const isGroup = document.getElementById('typeGroup').checked;
    document.getElementById('modalTitle').textContent = isGroup ? 'Select Group' : 'Select Employee';
    const box = document.getElementById('selList');
    box.innerHTML = '';
    (isGroup ? groups : employees).forEach(v=>{
        const d = document.createElement('div');
        d.className = 'item';
        d.textContent = v;
        d.onclick = ()=>{ document.getElementById('target_name').value = v; closeSelect(); };
        box.appendChild(d);
    });
    document.getElementById('selModal').classList.add('open');
}
function closeSelect(){ document.getElementById('selModal').classList.remove('open'); }
function filterSel(){
    const q = document.getElementById('selFilter').value.toLowerCase();
    document.querySelectorAll('#selList .item').forEach(el=>{
        el.style.display = el.textContent.toLowerCase().includes(q) ? '' : 'none';
    });
}
document.getElementById('selModal').addEventListener('click', e=>{ if(e.target.id==='selModal') closeSelect(); });

function renderDates(){
    const box = document.getElementById('dateChips');
    box.innerHTML = '';
    dates.forEach((d,i)=>{
        const c = document.createElement('span');
        c.className = 'chip';
        c.innerHTML = d + ' <button type="button" onclick="removeDate('+i+')">&times;</button>';
        box.appendChild(c);
    });
    document.getElementById('dates_json').value = JSON.stringify(dates);
}
function addDate(){
    const v = document.getElementById('date_input').value;
    if(!v) return;
    if(!dates.includes(v)) dates.push(v);
    document.getElementById('date_input').value = '';
    renderDates();
}
function removeDate(i){ dates.splice(i,1); renderDates(); }
renderDates();
</script>
</body>
</html>
