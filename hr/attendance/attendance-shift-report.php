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

$conn->query("CREATE TABLE IF NOT EXISTS shifts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    shift_name VARCHAR(100) NOT NULL,
    start_time TIME DEFAULT '08:00:00',
    end_time TIME DEFAULT '17:00:00',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$conn->query("CREATE TABLE IF NOT EXISTS employee_shifts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    emp_no VARCHAR(50) NOT NULL,
    shift_name VARCHAR(100) DEFAULT NULL,
    from_date DATE DEFAULT NULL,
    to_date DATE DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX(emp_no), INDEX(shift_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$conn->query("CREATE TABLE IF NOT EXISTS attendance_groups (
    id INT AUTO_INCREMENT PRIMARY KEY,
    group_name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$gc = $conn->query("SELECT COUNT(*) AS c FROM attendance_groups");
$gcr = $gc ? $gc->fetch_assoc() : ['c' => 0];
if ((int)$gcr['c'] === 0) {
    $conn->query("INSERT INTO attendance_groups (group_name) VALUES
        ('ALL'),('General Shift'),('Evening Shift'),('WFH'),('WFH call center'),('Sipway Campus ALL'),('TEST')");
}

$sc = $conn->query("SELECT COUNT(*) AS c FROM shifts");
$scr = $sc ? $sc->fetch_assoc() : ['c' => 0];
if ((int)$scr['c'] === 0) {
    $conn->query("INSERT INTO shifts (shift_name, start_time, end_time) VALUES
        ('General Shift','08:00:00','17:00:00'),
        ('Evening Shift','14:00:00','22:00:00'),
        ('WFH','08:00:00','17:00:00')");
}

$reportTypes = [
    'all_not_in_shift' => 'All Employees not in shift',
    'one_not_in_shift' => 'One Employee Not in Shift',
    'all_in_shift' => 'All Employees in shift',
    'one_in_shift' => 'One Employee in Shift',
    'all_not_in_shift_count' => 'All Employees not in shift Count',
    'one_not_in_shift_count' => 'One Employee Not in Shift Count',
    'dual_shift' => 'Dual Shift Type Employees',
    'duplicate_shift_one' => 'Duplicate Shift Type for one employee',
    'total_in_shift' => 'Employees total in shift',
    'not_in_shift_by_group' => 'Employees not in shift all in group and not in shift by group',
];

$groups = [];
$gr = $conn->query("SELECT group_name FROM attendance_groups ORDER BY group_name");
if ($gr) while ($g = $gr->fetch_assoc()) $groups[] = $g['group_name'];
$sr = $conn->query("SELECT DISTINCT shift_name FROM shifts ORDER BY shift_name");
if ($sr) while ($s = $sr->fetch_assoc()) {
    if (!in_array($s['shift_name'], $groups)) $groups[] = $s['shift_name'];
}
if (!in_array('ALL', $groups)) array_unshift($groups, 'ALL');

$employees = [];
$er = @$conn->query("SELECT emp_no, full_name, name_with_initials, first_name, last_name FROM employees ORDER BY emp_no LIMIT 500");
if ($er) while ($e = $er->fetch_assoc()) {
    $name = $e['full_name'] ?: $e['name_with_initials'] ?: trim(($e['first_name'] ?? '') . ' ' . ($e['last_name'] ?? ''));
    $employees[] = ['emp_no' => $e['emp_no'], 'label' => $e['emp_no'] . ' | ' . ($name ?: $e['emp_no'])];
}

$report    = $_POST['report'] ?? $_GET['report'] ?? '';
$group     = $_POST['att_group'] ?? $_GET['att_group'] ?? 'ALL';
$employee  = trim($_POST['employee'] ?? $_GET['employee'] ?? '');
$from_date = $_POST['from_date'] ?? $_GET['from_date'] ?? '';
$to_date   = $_POST['to_date'] ?? $_GET['to_date'] ?? '';
$do_export = isset($_GET['export']) || (isset($_POST['export']) && $_POST['export'] === '1');
$is_post   = $_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['report']);

$warn = '';
$searched = false;

if ($is_post && $report !== '') {
    if ($from_date === '' || $to_date === '') {
        $warn = 'Select From date and To date.';
    } else {
        $searched = true;
    }
}

$emp_no = $employee;
if (preg_match('/^(\S+)\s*\|/', $employee, $m)) $emp_no = $m[1];

$results = [];
$count_only = false;
$count_value = 0;
$result_title = $reportTypes[$report] ?? $report;

if ($searched) {
    $assigned = [];
    $q = "SELECT emp_no, shift_name FROM employee_shifts WHERE 1=1";
    $params = []; $types = '';
    if ($from_date !== '') {
        $q .= " AND (to_date IS NULL OR to_date >= ?)";
        $params[] = $from_date; $types .= 's';
    }
    if ($to_date !== '') {
        $q .= " AND (from_date IS NULL OR from_date <= ?)";
        $params[] = $to_date; $types .= 's';
    }
    if ($group !== '' && strtoupper($group) !== 'ALL') {
        $q .= " AND shift_name = ?";
        $params[] = $group; $types .= 's';
    }
    $st = $conn->prepare($q);
    if ($params) $st->bind_param($types, ...$params);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) {
        $assigned[$r['emp_no']][] = $r['shift_name'];
    }
    $st->close();

    if (table_exists($conn, 'attendance_records')) {
        $q2 = "SELECT DISTINCT emp_no, shift_name FROM attendance_records WHERE shift_name IS NOT NULL AND shift_name != ''";
        $p2 = []; $t2 = '';
        if ($from_date !== '') { $q2 .= " AND att_date >= ?"; $p2[] = $from_date; $t2 .= 's'; }
        if ($to_date !== '') { $q2 .= " AND att_date <= ?"; $p2[] = $to_date; $t2 .= 's'; }
        if ($group !== '' && strtoupper($group) !== 'ALL') { $q2 .= " AND shift_name = ?"; $p2[] = $group; $t2 .= 's'; }
        $st2 = $conn->prepare($q2);
        if ($p2) $st2->bind_param($t2, ...$p2);
        $st2->execute();
        $r2 = $st2->get_result();
        while ($row = $r2->fetch_assoc()) {
            if (!isset($assigned[$row['emp_no']])) $assigned[$row['emp_no']] = [];
            if (!in_array($row['shift_name'], $assigned[$row['emp_no']])) {
                $assigned[$row['emp_no']][] = $row['shift_name'];
            }
        }
        $st2->close();
    }

    $nameMap = [];
    foreach ($employees as $e) $nameMap[$e['emp_no']] = $e['label'];
    $allEmpNos = array_keys($nameMap);
    if (empty($allEmpNos)) $allEmpNos = array_keys($assigned);

    switch ($report) {
        case 'all_not_in_shift':
            foreach ($allEmpNos as $eno) {
                if (!isset($assigned[$eno])) {
                    $results[] = ['emp_no'=>$eno,'emp_name'=>$nameMap[$eno]??$eno,'shift_name'=>'-','status'=>'Not in shift'];
                }
            }
            break;
        case 'one_not_in_shift':
            if ($emp_no === '') {
                $results[] = ['emp_no'=>'','emp_name'=>'Select an employee','shift_name'=>'','status'=>''];
            } elseif (!isset($assigned[$emp_no])) {
                $results[] = ['emp_no'=>$emp_no,'emp_name'=>$nameMap[$emp_no]??$emp_no,'shift_name'=>'-','status'=>'Not in shift'];
            } else {
                $results[] = ['emp_no'=>$emp_no,'emp_name'=>$nameMap[$emp_no]??$emp_no,'shift_name'=>implode(', ',$assigned[$emp_no]),'status'=>'In shift'];
            }
            break;
        case 'all_in_shift':
        case 'total_in_shift':
            foreach ($assigned as $eno => $shifts) {
                $results[] = ['emp_no'=>$eno,'emp_name'=>$nameMap[$eno]??$eno,'shift_name'=>implode(', ',$shifts),'status'=>'In shift'];
            }
            break;
        case 'one_in_shift':
            if ($emp_no === '') {
                $results[] = ['emp_no'=>'','emp_name'=>'Select an employee','shift_name'=>'','status'=>''];
            } elseif (isset($assigned[$emp_no])) {
                $results[] = ['emp_no'=>$emp_no,'emp_name'=>$nameMap[$emp_no]??$emp_no,'shift_name'=>implode(', ',$assigned[$emp_no]),'status'=>'In shift'];
            } else {
                $results[] = ['emp_no'=>$emp_no,'emp_name'=>$nameMap[$emp_no]??$emp_no,'shift_name'=>'-','status'=>'Not in shift'];
            }
            break;
        case 'all_not_in_shift_count':
            $count_only = true;
            foreach ($allEmpNos as $eno) { if (!isset($assigned[$eno])) $count_value++; }
            break;
        case 'one_not_in_shift_count':
            $count_only = true;
            $count_value = ($emp_no !== '' && !isset($assigned[$emp_no])) ? 1 : 0;
            break;
        case 'dual_shift':
            foreach ($assigned as $eno => $shifts) {
                if (count(array_unique($shifts)) >= 2) {
                    $results[] = ['emp_no'=>$eno,'emp_name'=>$nameMap[$eno]??$eno,'shift_name'=>implode(', ',array_unique($shifts)),'status'=>'Dual shift'];
                }
            }
            break;
        case 'duplicate_shift_one':
            if ($emp_no === '') {
                $results[] = ['emp_no'=>'','emp_name'=>'Select an employee','shift_name'=>'','status'=>''];
            } else {
                $shifts = $assigned[$emp_no] ?? [];
                $dup = count($shifts) !== count(array_unique($shifts));
                $results[] = [
                    'emp_no'=>$emp_no,
                    'emp_name'=>$nameMap[$emp_no]??$emp_no,
                    'shift_name'=>implode(', ',$shifts) ?: '-',
                    'status'=>$dup ? 'Duplicate shift assignments' : (empty($shifts) ? 'No shift' : 'OK'),
                ];
            }
            break;
        case 'not_in_shift_by_group':
            foreach ($allEmpNos as $eno) {
                if (!isset($assigned[$eno])) {
                    $results[] = ['emp_no'=>$eno,'emp_name'=>$nameMap[$eno]??$eno,'shift_name'=>$group?:'ALL','status'=>'Not in shift (group filter)'];
                }
            }
            break;
    }
}

// ---- Excel export (CSV) ----
if ($do_export && $searched) {
    $filename = 'shift_report_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $out = fopen('php://output', 'w');
    // UTF-8 BOM for Excel
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($out, ['Report', $result_title]);
    fputcsv($out, ['From Date', $from_date, 'To Date', $to_date]);
    fputcsv($out, ['Group', $group]);
    fputcsv($out, []);
    if ($count_only) {
        fputcsv($out, ['Count', $count_value]);
    } else {
        fputcsv($out, ['Employee No', 'Employee Name', 'Shift', 'Status']);
        foreach ($results as $r) {
            fputcsv($out, [$r['emp_no'], $r['emp_name'], $r['shift_name'], $r['status']]);
        }
    }
    fclose($out);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Attendance Shift Report | SMART HRIS™</title>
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
.container{max-width:960px;margin:0 auto;padding:22px 20px 50px}
.page-title{font-size:18px;font-weight:600;margin-bottom:18px;color:#1e293b;padding-bottom:10px;border-bottom:1px solid var(--border)}

.warn-banner{
    background:#f59e0b;color:#fff;padding:14px 18px;border-radius:6px;margin-bottom:20px;
    font-size:14px;font-weight:500;display:flex;align-items:center;gap:10px;
    box-shadow:0 2px 8px rgba(245,158,11,.35);position:relative;max-width:640px
}
.warn-banner::after{
    content:'';position:absolute;top:-8px;left:48%;width:0;height:0;
    border-left:8px solid transparent;border-right:8px solid transparent;border-bottom:8px solid #f59e0b
}
.warn-banner i{font-size:16px}

.form-wrap{display:grid;grid-template-columns:120px 280px auto;gap:14px 18px;align-items:center;max-width:900px}
.form-wrap label{font-size:13px;font-weight:500;color:#334155}
.form-wrap select,.form-wrap input[type="text"],.form-wrap input[type="date"]{
    height:36px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;font-size:13px;font-family:inherit;background:#fff;width:100%;max-width:280px
}
.dates{display:flex;flex-direction:column;gap:10px}
.dates .row{display:flex;align-items:center;gap:10px}
.dates .row span{width:70px;font-size:13px;color:#475569}
.btn-row{display:flex;align-items:flex-end;gap:20px;margin-top:16px}
.btn-search{
    width:88px;height:72px;background:#ea580c;color:#fff;border:none;border-radius:10px;
    font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;
    display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px
}
.btn-search:hover{background:#c2410c}
.btn-search i{font-size:20px}
.btn-excel{
    display:flex;flex-direction:column;align-items:center;gap:4px;text-decoration:none;color:#166534;
    font-size:12px;font-weight:500;cursor:pointer;background:none;border:none;font-family:inherit
}
.btn-excel .xl{
    width:48px;height:48px;background:linear-gradient(145deg,#217346,#185c37);
    border-radius:8px;display:grid;place-items:center;color:#fff;font-size:22px;
    box-shadow:0 3px 10px rgba(33,115,70,.35)
}
.btn-excel:hover .xl{transform:translateY(-1px)}
.btn-excel:disabled,.btn-excel.disabled{opacity:.45;pointer-events:none}

.table-wrap{margin-top:28px;border:1px solid var(--border);border-radius:8px;overflow:hidden}
table{width:100%;border-collapse:collapse;font-size:13px}
thead th{background:#3b6fd4;color:#fff;padding:11px 14px;text-align:left;font-weight:600}
tbody td{padding:10px 14px;border-bottom:1px solid #e8eef7}
tbody tr:nth-child(odd){background:#eef4fc}
tbody tr:nth-child(even){background:#f5f7fa}
.count-box{margin-top:24px;padding:18px 22px;background:#fff;border:1px solid var(--border);border-radius:10px;font-size:15px}
.count-box strong{font-size:22px;color:#ea580c}
.result-title{margin-top:22px;font-size:14px;font-weight:600;color:#1e40af}
@media(max-width:800px){.form-wrap{grid-template-columns:1fr}.search-nav,.welcome{display:none}}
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
<h1 class="page-title">Attendance Shift Report</h1>

<?php if ($warn): ?>
<div class="warn-banner"><i class="fas fa-times-circle"></i> <?= htmlspecialchars($warn) ?></div>
<?php endif; ?>

<form method="POST" id="reportForm">
<input type="hidden" name="export" id="exportFlag" value="0">
<div class="form-wrap">
    <label>Report</label>
    <select name="report" id="report" required>
        <option value="">-Select-</option>
        <?php foreach ($reportTypes as $k => $label): ?>
        <option value="<?= htmlspecialchars($k) ?>" <?= $report === $k ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
        <?php endforeach; ?>
    </select>
    <div class="dates">
        <div class="row"><span>From Date</span><input type="date" name="from_date" id="from_date" value="<?= htmlspecialchars($from_date) ?>"></div>
        <div class="row"><span>To Date</span><input type="date" name="to_date" id="to_date" value="<?= htmlspecialchars($to_date) ?>"></div>
    </div>

    <label>Attendance Group</label>
    <select name="att_group">
        <?php foreach ($groups as $g): ?>
        <option value="<?= htmlspecialchars($g) ?>" <?= $group === $g ? 'selected' : '' ?>><?= htmlspecialchars($g) ?></option>
        <?php endforeach; ?>
    </select>
    <div></div>

    <label>Employee Name</label>
    <input type="text" name="employee" list="empList" value="<?= htmlspecialchars($employee) ?>" placeholder="Emp no | Name" autocomplete="off">
    <datalist id="empList">
        <?php foreach ($employees as $e): ?>
        <option value="<?= htmlspecialchars($e['label']) ?>">
        <?php endforeach; ?>
    </datalist>
    <div></div>
</div>
<div class="btn-row">
    <button type="submit" class="btn-search" onclick="document.getElementById('exportFlag').value='0'">
        <i class="fas fa-search"></i> Search
    </button>
    <button type="submit" class="btn-excel" onclick="document.getElementById('exportFlag').value='1'" title="Export to Excel">
        <div class="xl"><i class="fas fa-file-excel"></i></div>
        Export to Excel
    </button>
</div>
</form>

<?php if ($searched): ?>
<div class="result-title"><?= htmlspecialchars($result_title) ?></div>
<?php if ($count_only): ?>
<div class="count-box">Count: <strong><?= (int)$count_value ?></strong></div>
<?php else: ?>
<div class="table-wrap">
<table>
<thead>
<tr>
    <th>Employee No</th>
    <th>Employee Name</th>
    <th>Shift</th>
    <th>Status</th>
</tr>
</thead>
<tbody>
<?php if (empty($results)): ?>
<tr><td colspan="4" style="text-align:center;padding:24px;color:#94a3b8">No records found.</td></tr>
<?php else: foreach ($results as $r): ?>
<tr>
    <td><?= htmlspecialchars($r['emp_no']) ?></td>
    <td><?= htmlspecialchars($r['emp_name']) ?></td>
    <td><?= htmlspecialchars($r['shift_name']) ?></td>
    <td><?= htmlspecialchars($r['status']) ?></td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>
<p style="margin-top:10px;font-size:12px;color:#64748b"><?= count($results) ?> record(s)</p>
<?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>
