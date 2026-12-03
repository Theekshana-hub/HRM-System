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

$conn->query("CREATE TABLE IF NOT EXISTS shift_assignments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    assign_type VARCHAR(20) DEFAULT 'employee',
    emp_no VARCHAR(50) DEFAULT NULL,
    emp_name VARCHAR(150) DEFAULT NULL,
    group_name VARCHAR(100) DEFAULT NULL,
    shift_name VARCHAR(150) NOT NULL,
    from_date DATE DEFAULT NULL,
    to_date DATE DEFAULT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX(emp_no), INDEX(shift_name), INDEX(from_date), INDEX(to_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Employees
$employees = [];
$er = @$conn->query("SELECT emp_no, full_name, name_with_initials, first_name, last_name FROM employees ORDER BY emp_no LIMIT 2000");
if ($er) while ($e = $er->fetch_assoc()) {
    $name = $e['full_name'] ?: $e['name_with_initials'] ?: trim(($e['first_name'] ?? '') . ' ' . ($e['last_name'] ?? ''));
    $employees[] = [
        'emp_no' => $e['emp_no'],
        'name'   => $name ?: $e['emp_no'],
        'label'  => $e['emp_no'] . ' | ' . ($name ?: $e['emp_no'])
    ];
}

// Groups
$groups = [];
$gr = @$conn->query("SELECT group_name FROM attendance_groups ORDER BY group_name");
if ($gr) while ($g = $gr->fetch_assoc()) $groups[] = $g['group_name'];
if (empty($groups)) $groups = ['All', 'General Shift', 'Evening Shift', 'WFH', 'WFH call center', 'Sipway Campus ALL'];

// Shifts
$shifts = [];
$sr = @$conn->query("SELECT shift_name FROM shifts ORDER BY shift_name");
if ($sr) while ($s = $sr->fetch_assoc()) $shifts[] = $s['shift_name'];
if (empty($shifts)) {
    $shifts = ['General Shift', 'Evening Shift', 'Work from home', 'WFH call center', 'Off day', 'Morning Half Day Shift', 'Evening Half Day Shift'];
}

$message = '';
$msgType = '';

// Delete
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $conn->query("DELETE FROM shift_assignments WHERE id=$id");
    header('Location: assign-to-shifts.php?msg=deleted');
    exit;
}
if (isset($_GET['msg']) && $_GET['msg'] === 'deleted') {
    $message = 'Assignment deleted.';
    $msgType = 'success';
}

// Assign
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'assign') {
    $type = ($_POST['assign_type'] ?? 'employee') === 'group' ? 'group' : 'employee';
    $all_emps = isset($_POST['all_employees']);
    $target = trim($_POST['target_name'] ?? '');
    $shift = trim($_POST['shift_name'] ?? '');
    $from = $_POST['from_date'] ?? '';
    $to = $_POST['to_date'] ?? '';
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($shift === '' || $from === '' || $to === '') {
        $message = 'Shift Name, From Date and To Date are required.';
        $msgType = 'error';
    } elseif ($type === 'employee' && !$all_emps && $target === '') {
        $message = 'Select an employee or check All Employees.';
        $msgType = 'error';
    } elseif ($type === 'group' && $target === '') {
        $message = 'Select a group.';
        $msgType = 'error';
    } else {
        $st = $conn->prepare("INSERT INTO shift_assignments (assign_type, emp_no, emp_name, group_name, shift_name, from_date, to_date, is_active) VALUES (?,?,?,?,?,?,?,?)");
        $n = 0;

        if ($type === 'group') {
            $emp_no = null; $emp_name = null; $gname = $target;
            $st->bind_param("sssssssi", $type, $emp_no, $emp_name, $gname, $shift, $from, $to, $is_active);
            $st->execute();
            $n = 1;
        } elseif ($all_emps) {
            foreach ($employees as $e) {
                $eno = $e['emp_no']; $ena = $e['name']; $gname = null;
                $st->bind_param("sssssssi", $type, $eno, $ena, $gname, $shift, $from, $to, $is_active);
                $st->execute();
                $n++;
            }
        } else {
            $eno = $target; $ena = $target;
            if (preg_match('/^(\S+)\s*\|\s*(.+)$/', $target, $m)) {
                $eno = $m[1];
                $ena = trim($m[2]);
            }
            $gname = null;
            $st->bind_param("sssssssi", $type, $eno, $ena, $gname, $shift, $from, $to, $is_active);
            $st->execute();
            $n = 1;
        }
        $st->close();
        $message = "Assigned shift '$shift' to $n record(s).";
        $msgType = 'success';
    }
}

// Search
$search_rows = [];
$searched = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'search') {
    $searched = true;
    $stype = ($_POST['search_type'] ?? 'employee') === 'group' ? 'group' : 'employee';
    $s_all = isset($_POST['search_all_employees']);
    $s_target = trim($_POST['search_target'] ?? '');
    $s_shift = trim($_POST['search_shift'] ?? '');
    $s_from = $_POST['search_from'] ?? '';
    $s_to = $_POST['search_to'] ?? '';

    $sql = "SELECT * FROM shift_assignments WHERE 1=1";
    $params = []; $types = '';

    if ($stype === 'group') {
        $sql .= " AND assign_type='group'";
        if ($s_target !== '') {
            $sql .= " AND group_name=?";
            $params[] = $s_target; $types .= 's';
        }
    } else {
        $sql .= " AND assign_type='employee'";
        if (!$s_all && $s_target !== '') {
            $eno = $s_target;
            if (preg_match('/^(\S+)\s*\|/', $s_target, $m)) $eno = $m[1];
            $sql .= " AND (emp_no=? OR emp_name LIKE ?)";
            $params[] = $eno; $params[] = '%' . $s_target . '%'; $types .= 'ss';
        }
    }
    if ($s_shift !== '') { $sql .= " AND shift_name=?"; $params[] = $s_shift; $types .= 's'; }
    if ($s_from !== '') { $sql .= " AND (to_date IS NULL OR to_date>=?)"; $params[] = $s_from; $types .= 's'; }
    if ($s_to !== '') { $sql .= " AND (from_date IS NULL OR from_date<=?)"; $params[] = $s_to; $types .= 's'; }
    $sql .= " ORDER BY id DESC LIMIT 300";

    $st = $conn->prepare($sql);
    if ($params) $st->bind_param($types, ...$params);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) $search_rows[] = $r;
    $st->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Assign To Shift | SMART HRIS™</title>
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
.container{max-width:820px;margin:0 auto;padding:22px 20px 50px}
.page-title{font-size:18px;font-weight:600;margin-bottom:8px;color:#1e293b}
.section-title{font-size:15px;font-weight:600;margin:22px 0 14px;padding-bottom:8px;border-bottom:1px solid var(--border);color:#1e293b}

.radio-row{display:flex;align-items:center;gap:18px;margin-bottom:14px}
.radio-row label{font-size:13px;display:flex;align-items:center;gap:6px;cursor:pointer}

.form-row{display:flex;align-items:center;gap:12px;margin-bottom:12px;flex-wrap:wrap}
.form-row>label{font-size:13px;font-weight:500;color:#334155;min-width:110px}
.form-row>label .req{color:#ef4444}
.form-row input[type="text"],.form-row input[type="date"],.form-row select{
    height:36px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;font-size:13px;font-family:inherit;background:#fff;min-width:280px;flex:1;max-width:420px
}
.chk{display:inline-flex;align-items:center;gap:6px;font-size:13px;margin-left:6px;white-space:nowrap}

.btn-assign{
    width:80px;height:72px;background:#16a34a;color:#fff;border:none;border-radius:10px;cursor:pointer;font-family:inherit;
    display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;font-size:12px;font-weight:600;margin:16px 0 8px
}
.btn-assign i{font-size:20px}
.btn-assign:hover{background:#15803d}
.btn-search{
    width:72px;height:64px;background:#0ea5e9;color:#fff;border:none;border-radius:10px;cursor:pointer;font-family:inherit;
    display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;font-size:12px;font-weight:600
}
.btn-search i{font-size:18px}
.btn-search:hover{background:#0284c7}

.search-layout{display:flex;gap:20px;align-items:flex-start;flex-wrap:wrap}
.search-fields{flex:1;min-width:280px}

.alert{padding:10px 14px;border-radius:8px;margin-bottom:12px;font-size:13px}
.alert.success{background:#dcfce7;color:#166534}
.alert.error{background:#fee2e2;color:#991b1b}

.table-wrap{margin-top:18px;border:1px solid var(--border);border-radius:8px;overflow:auto}
table{width:100%;border-collapse:collapse;font-size:12.5px;min-width:700px}
thead th{background:#3b6fd4;color:#fff;padding:10px 12px;text-align:left}
tbody td{padding:9px 12px;border-bottom:1px solid #f1f5f9}
tr:nth-child(even){background:#f8fafc}
.del{color:#dc2626;text-decoration:none;font-size:12px}
.count{margin-top:8px;font-size:12px;color:#64748b}
@media(max-width:700px){.search-nav,.welcome{display:none}.form-row input,.form-row select{min-width:100%;max-width:100%}}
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
<h1 class="page-title">Assign To Shift</h1>

<?php if ($message): ?>
<div class="alert <?= $msgType ?>"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<!-- ========== ASSIGN ========== -->
<form method="POST" id="assignForm">
<input type="hidden" name="action" value="assign">

<div class="radio-row">
    <label><input type="radio" name="assign_type" value="employee" id="aTypeEmp" checked onchange="syncAssignType()"> Employee</label>
    <label><input type="radio" name="assign_type" value="group" id="aTypeGrp" onchange="syncAssignType()"> Group</label>
</div>

<div class="form-row">
    <label id="aTargetLabel">By Employee <span class="req">*</span></label>
    <input type="text" name="target_name" id="aTarget" list="aTargetList" autocomplete="off">
    <label class="chk" id="aAllWrap"><input type="checkbox" name="all_employees" id="aAll" value="1"> All Employees</label>
    <datalist id="aTargetList"></datalist>
</div>
<div class="form-row">
    <label>Shift Name <span class="req">*</span></label>
    <select name="shift_name" required>
        <option value="">-select-</option>
        <?php foreach ($shifts as $s): ?>
        <option value="<?= htmlspecialchars($s) ?>"><?= htmlspecialchars($s) ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="form-row">
    <label>From Date <span class="req">*</span></label>
    <input type="date" name="from_date" required>
</div>
<div class="form-row">
    <label>To Date <span class="req">*</span></label>
    <input type="date" name="to_date" required>
</div>
<div class="form-row">
    <label>IsActive</label>
    <label class="chk"><input type="checkbox" name="is_active" value="1" checked> </label>
</div>

<button type="submit" class="btn-assign"><i class="fas fa-sign-in-alt"></i> Assign</button>
</form>

<!-- ========== SEARCH ========== -->
<div class="section-title">Search Assigned Shifts</div>
<form method="POST">
<input type="hidden" name="action" value="search">

<div class="radio-row">
    <label><input type="radio" name="search_type" value="employee" id="sTypeEmp" checked onchange="syncSearchType()"> Employee</label>
    <label><input type="radio" name="search_type" value="group" id="sTypeGrp" onchange="syncSearchType()"> Group</label>
</div>

<div class="search-layout">
    <div class="search-fields">
        <div class="form-row">
            <label id="sTargetLabel">Employee <span class="req">*</span></label>
            <input type="text" name="search_target" id="sTarget" list="sTargetList" autocomplete="off">
            <label class="chk" id="sAllWrap"><input type="checkbox" name="search_all_employees" value="1"> All Employees</label>
            <datalist id="sTargetList"></datalist>
        </div>
        <div class="form-row">
            <label>Shift Name <span class="req">*</span></label>
            <select name="search_shift">
                <option value="">-select-</option>
                <?php foreach ($shifts as $s): ?>
                <option value="<?= htmlspecialchars($s) ?>"><?= htmlspecialchars($s) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-row">
            <label>From Date <span class="req">*</span></label>
            <input type="date" name="search_from">
        </div>
        <div class="form-row">
            <label>To Date <span class="req">*</span></label>
            <input type="date" name="search_to">
        </div>
    </div>
    <button type="submit" class="btn-search"><i class="fas fa-search"></i> Search</button>
</div>
</form>

<?php if ($searched): ?>
<div class="table-wrap">
<table>
<thead>
<tr>
    <th>ID</th>
    <th>Type</th>
    <th>Employee / Group</th>
    <th>Shift</th>
    <th>From</th>
    <th>To</th>
    <th>Active</th>
    <th>Action</th>
</tr>
</thead>
<tbody>
<?php if (empty($search_rows)): ?>
<tr><td colspan="8" style="text-align:center;padding:20px;color:#94a3b8">No assigned shifts found.</td></tr>
<?php else: foreach ($search_rows as $r): ?>
<tr>
    <td><?= (int)$r['id'] ?></td>
    <td><?= htmlspecialchars($r['assign_type'] ?? '') ?></td>
    <td><?= htmlspecialchars(($r['assign_type'] ?? '') === 'group' ? ($r['group_name'] ?? '') : (($r['emp_no'] ?? '') . ' | ' . ($r['emp_name'] ?? ''))) ?></td>
    <td><?= htmlspecialchars($r['shift_name'] ?? '') ?></td>
    <td><?= htmlspecialchars($r['from_date'] ?? '') ?></td>
    <td><?= htmlspecialchars($r['to_date'] ?? '') ?></td>
    <td><?= !empty($r['is_active']) ? 'Yes' : 'No' ?></td>
    <td><a class="del" href="?delete=<?= (int)$r['id'] ?>" onclick="return confirm('Delete?')">Delete</a></td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>
<p class="count"><?= count($search_rows) ?> record(s)</p>
<?php endif; ?>
</main>

<script>
const employees = <?= json_encode(array_column($employees, 'label')) ?>;
const groups = <?= json_encode(array_values($groups)) ?>;

function fillList(listId, items) {
    const list = document.getElementById(listId);
    list.innerHTML = '';
    items.forEach(v => {
        const o = document.createElement('option');
        o.value = v;
        list.appendChild(o);
    });
}

function syncAssignType() {
    const isGroup = document.getElementById('aTypeGrp').checked;
    document.getElementById('aTargetLabel').innerHTML = isGroup
        ? 'By Group <span class="req">*</span>'
        : 'By Employee <span class="req">*</span>';
    document.getElementById('aAllWrap').style.display = isGroup ? 'none' : '';
    fillList('aTargetList', isGroup ? groups : employees);
    document.getElementById('aTarget').value = '';
}
function syncSearchType() {
    const isGroup = document.getElementById('sTypeGrp').checked;
    document.getElementById('sTargetLabel').innerHTML = isGroup
        ? 'Group <span class="req">*</span>'
        : 'Employee <span class="req">*</span>';
    document.getElementById('sAllWrap').style.display = isGroup ? 'none' : '';
    fillList('sTargetList', isGroup ? groups : employees);
    document.getElementById('sTarget').value = '';
}
syncAssignType();
syncSearchType();
</script>
</body>
</html>
