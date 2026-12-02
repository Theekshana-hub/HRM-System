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

function ensure_column($conn, $table, $col, $def) {
    $table = $conn->real_escape_string($table);
    $col = $conn->real_escape_string($col);
    $c = @$conn->query("SHOW COLUMNS FROM `$table` LIKE '$col'");
    if ($c && $c->num_rows == 0) {
        @$conn->query("ALTER TABLE `$table` ADD COLUMN $def");
    }
}

$conn->query("CREATE TABLE IF NOT EXISTS attendance_summary (
    id INT AUTO_INCREMENT PRIMARY KEY,
    company_name VARCHAR(150) DEFAULT NULL,
    session_name VARCHAR(100) DEFAULT NULL,
    emp_no VARCHAR(50) DEFAULT NULL,
    emp_name VARCHAR(150) DEFAULT NULL,
    total_days_month DECIMAL(6,2) DEFAULT 0,
    working_days DECIMAL(6,2) DEFAULT 0,
    holidays DECIMAL(6,2) DEFAULT 0,
    nopay_days DECIMAL(6,2) DEFAULT 0,
    present_days DECIMAL(6,2) DEFAULT 0,
    leave_days DECIMAL(6,2) DEFAULT 0,
    ot_hours DECIMAL(8,2) DEFAULT 0,
    status VARCHAR(30) DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

ensure_column($conn, 'attendance_summary', 'total_days_month', 'total_days_month DECIMAL(6,2) DEFAULT 0');
ensure_column($conn, 'attendance_summary', 'working_days', 'working_days DECIMAL(6,2) DEFAULT 0');
ensure_column($conn, 'attendance_summary', 'holidays', 'holidays DECIMAL(6,2) DEFAULT 0');
ensure_column($conn, 'attendance_summary', 'nopay_days', 'nopay_days DECIMAL(6,2) DEFAULT 0');
ensure_column($conn, 'attendance_summary', 'status', "status VARCHAR(30) DEFAULT 'Pending'");

// Companies
$companies = [];
$cr = @$conn->query("SELECT company_name FROM companies ORDER BY company_name");
if ($cr) while ($c = $cr->fetch_assoc()) $companies[] = $c['company_name'];
if (empty($companies)) {
    $companies = ['Sipway Campus Pvt Ltd', 'Sipway Higher Education Pvt Ltd', 'Sipway Online School', 'Sipway English Academy Pvt Ltd'];
}

// Sessions
$sessions = [];
if (table_exists($conn, 'salary_sessions')) {
    $sr = @$conn->query("SELECT DISTINCT session_name FROM salary_sessions ORDER BY id DESC");
    if ($sr) while ($s = $sr->fetch_assoc()) $sessions[] = $s['session_name'];
}
$sr2 = @$conn->query("SELECT DISTINCT session_name FROM attendance_summary WHERE session_name IS NOT NULL AND session_name!='' ORDER BY id DESC");
if ($sr2) while ($s = $sr2->fetch_assoc()) {
    if (!in_array($s['session_name'], $sessions)) $sessions[] = $s['session_name'];
}
if (empty($sessions)) {
    $sessions = ['November 2026', 'October 2026', 'September 2026', 'August 2026'];
}

$tab = $_GET['tab'] ?? $_POST['tab'] ?? 'process';
if (!in_array($tab, ['process', 'details', 'approve'], true)) $tab = 'process';

$message = '';
$msgType = '';

// ---------- PROCESS ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'process') {
    $tab = 'process';
    $company = trim($_POST['company_name'] ?? '');
    $session = trim($_POST['session_name'] ?? '');
    if ($company === '' || $session === '') {
        $message = 'Company and Session are required.';
        $msgType = 'error';
    } else {
        // Build summary from employees + attendance_records if available
        $emps = [];
        $er = @$conn->query("SELECT emp_no, full_name, name_with_initials, first_name, last_name FROM employees LIMIT 2000");
        if ($er) while ($e = $er->fetch_assoc()) {
            $name = $e['full_name'] ?: $e['name_with_initials'] ?: trim(($e['first_name']??'').' '.($e['last_name']??''));
            $emps[] = ['emp_no'=>$e['emp_no'], 'emp_name'=>$name ?: $e['emp_no']];
        }
        if (empty($emps) && table_exists($conn, 'attendance_records')) {
            $er = $conn->query("SELECT DISTINCT emp_no FROM attendance_records LIMIT 500");
            while ($e = $er->fetch_assoc()) $emps[] = ['emp_no'=>$e['emp_no'], 'emp_name'=>$e['emp_no']];
        }

        $ins = $conn->prepare("INSERT INTO attendance_summary (company_name, session_name, emp_no, emp_name, total_days_month, working_days, holidays, nopay_days, present_days, leave_days, ot_hours, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,'Pending')");
        $created = 0;
        foreach ($emps as $e) {
            // skip if already exists for company+session+emp
            $chk = $conn->prepare("SELECT id FROM attendance_summary WHERE company_name=? AND session_name=? AND emp_no=? LIMIT 1");
            $chk->bind_param("sss", $company, $session, $e['emp_no']);
            $chk->execute();
            $exists = $chk->get_result()->num_rows > 0;
            $chk->close();
            if ($exists) continue;

            $present = 0; $leave = 0; $holiday = 0; $ot = 0;
            if (table_exists($conn, 'attendance_records')) {
                // Approximate: count days with punch in session month if session like "November 2026"
                $st = $conn->prepare("SELECT att_date, in_time, out_time, is_holiday, leave_type, ot_count FROM attendance_records WHERE emp_no=?");
                $st->bind_param("s", $e['emp_no']);
                $st->execute();
                $rs = $st->get_result();
                while ($r = $rs->fetch_assoc()) {
                    $has = (!empty($r['in_time']) && $r['in_time']!=='00:00:00') || (!empty($r['out_time']) && $r['out_time']!=='00:00:00');
                    if (!empty($r['is_holiday'])) $holiday++;
                    elseif (!empty($r['leave_type'])) $leave++;
                    elseif ($has) $present++;
                    if (!empty($r['ot_count']) && $r['ot_count']!=='00:00:00') {
                        $p = explode(':', $r['ot_count']);
                        $ot += ((int)($p[0]??0)) + ((int)($p[1]??0))/60;
                    }
                }
                $st->close();
            }
            $total = 30;
            $working = max(0, $total - $holiday);
            $nopay = max(0, $working - $present - $leave);
            $eno = $e['emp_no']; $ena = $e['emp_name'];
            $ins->bind_param("ssssddddddd", $company, $session, $eno, $ena, $total, $working, $holiday, $nopay, $present, $leave, $ot);
            $ins->execute();
            $created++;
        }
        $ins->close();
        $message = "Processed successfully. Created/skipped summary rows for $created new employee(s).";
        $msgType = 'success';
    }
}

// Download Excel (process tab)
if (isset($_GET['download']) && $_GET['download'] == '1') {
    $company = $_GET['company'] ?? '';
    $session = $_GET['session'] ?? '';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="attendance_summary_'.date('Ymd_His').'.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($out, ['Company','Session','Emp No','Emp Name','Total Days','Working Days','Holidays','NoPay','Present','Leave','OT Hours','Status']);
    $sql = "SELECT * FROM attendance_summary WHERE 1=1";
    $params = []; $types = '';
    if ($company !== '') { $sql .= " AND company_name=?"; $params[] = $company; $types .= 's'; }
    if ($session !== '') { $sql .= " AND session_name=?"; $params[] = $session; $types .= 's'; }
    $sql .= " ORDER BY emp_no";
    $st = $conn->prepare($sql);
    if ($params) $st->bind_param($types, ...$params);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) {
        fputcsv($out, [$r['company_name'],$r['session_name'],$r['emp_no'],$r['emp_name'],$r['total_days_month'],$r['working_days'],$r['holidays'],$r['nopay_days'],$r['present_days'],$r['leave_days'],$r['ot_hours'],$r['status']]);
    }
    fclose($out);
    exit;
}

// Upload Excel
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload') {
    $tab = 'process';
    if (!empty($_FILES['excel_file']['tmp_name'])) {
        $fh = fopen($_FILES['excel_file']['tmp_name'], 'r');
        $header = fgetcsv($fh);
        $n = 0;
        $ins = $conn->prepare("INSERT INTO attendance_summary (company_name, session_name, emp_no, emp_name, total_days_month, working_days, holidays, nopay_days, present_days, leave_days, ot_hours, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,'Pending')");
        while (($row = fgetcsv($fh)) !== false) {
            if (count($row) < 4) continue;
            $company = $row[0] ?? ''; $session = $row[1] ?? ''; $eno = $row[2] ?? ''; $ena = $row[3] ?? '';
            $td = (float)($row[4] ?? 0); $wd = (float)($row[5] ?? 0); $hd = (float)($row[6] ?? 0);
            $np = (float)($row[7] ?? 0); $pr = (float)($row[8] ?? 0); $lv = (float)($row[9] ?? 0); $ot = (float)($row[10] ?? 0);
            if ($eno === '') continue;
            $ins->bind_param("ssssddddddd", $company, $session, $eno, $ena, $td, $wd, $hd, $np, $pr, $lv, $ot);
            $ins->execute();
            $n++;
        }
        fclose($fh);
        $ins->close();
        $message = "Uploaded $n row(s) from Excel/CSV.";
        $msgType = 'success';
    } else {
        $message = 'Please choose a CSV file.';
        $msgType = 'error';
    }
}

// ---------- DETAILS SAVE ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_detail') {
    $tab = 'details';
    $emp = trim($_POST['employee'] ?? '');
    $session = trim($_POST['session_name'] ?? '');
    $total = (float)($_POST['total_days_month'] ?? 0);
    $working = (float)($_POST['working_days'] ?? 0);
    $holidays = (float)($_POST['holidays'] ?? 0);
    $nopay = (float)($_POST['nopay_days'] ?? 0);
    $company = trim($_POST['detail_company'] ?? '');
    $emp_no = $emp;
    if (preg_match('/^(\S+)\s*\|/', $emp, $m)) $emp_no = $m[1];
    $emp_name = $emp;
    if (strpos($emp, '|') !== false) $emp_name = trim(explode('|', $emp, 2)[1] ?? $emp);

    if ($emp_no === '' || $session === '') {
        $message = 'Employee and Session are required.';
        $msgType = 'error';
    } else {
        $st = $conn->prepare("INSERT INTO attendance_summary (company_name, session_name, emp_no, emp_name, total_days_month, working_days, holidays, nopay_days, status) VALUES (?,?,?,?,?,?,?,?,'Pending')");
        $st->bind_param("ssssdddd", $company, $session, $emp_no, $emp_name, $total, $working, $holidays, $nopay);
        $st->execute();
        $st->close();
        $message = 'Attendance summary detail saved.';
        $msgType = 'success';
    }
}

// Details search
$detail_rows = [];
if ($tab === 'details' && ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'search_detail' || isset($_GET['search']))) {
    $fc = trim($_POST['filter_company'] ?? $_GET['filter_company'] ?? '');
    $fs = trim($_POST['filter_session'] ?? $_GET['filter_session'] ?? '');
    $sql = "SELECT * FROM attendance_summary WHERE 1=1";
    $params = []; $types = '';
    if ($fc !== '') { $sql .= " AND company_name=?"; $params[] = $fc; $types .= 's'; }
    if ($fs !== '') { $sql .= " AND session_name=?"; $params[] = $fs; $types .= 's'; }
    $sql .= " ORDER BY id DESC LIMIT 200";
    $st = $conn->prepare($sql);
    if ($params) $st->bind_param($types, ...$params);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) $detail_rows[] = $r;
    $st->close();
}

// ---------- APPROVE / FREEZE ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['approve', 'freeze'], true)) {
    $tab = 'approve';
    $company = trim($_POST['company_name'] ?? '');
    $session = trim($_POST['session_name'] ?? '');
    $newStatus = ($_POST['action'] === 'approve') ? 'Approved' : 'Frozen';
    if ($company === '' || $session === '') {
        $message = 'Company and Session are required.';
        $msgType = 'error';
    } else {
        $st = $conn->prepare("UPDATE attendance_summary SET status=? WHERE company_name=? AND session_name=? AND status IN ('Pending','Approved')");
        $st->bind_param("sss", $newStatus, $company, $session);
        $st->execute();
        $n = $st->affected_rows;
        $st->close();
        $message = "$newStatus applied to $n record(s).";
        $msgType = 'success';
    }
}

// Employee list for details
$emp_list = [];
$er = @$conn->query("SELECT emp_no, full_name, name_with_initials, first_name, last_name FROM employees ORDER BY emp_no LIMIT 500");
if ($er) while ($e = $er->fetch_assoc()) {
    $name = $e['full_name'] ?: $e['name_with_initials'] ?: trim(($e['first_name']??'').' '.($e['last_name']??''));
    $emp_list[] = $e['emp_no'] . ' | ' . ($name ?: $e['emp_no']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Attendance Summary | SMART HRIS™</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<style>
:root{--nav-bg:#1a2332;--page-bg:#f8fafc;--border:#e2e8f0;--accent:#2563eb}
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
.container{max-width:1000px;margin:0 auto;padding:22px 20px 50px}
.page-title{font-size:18px;font-weight:600;margin-bottom:14px;color:#1e293b}

.tabs{display:flex;gap:22px;border-bottom:1px solid var(--border);margin-bottom:22px}
.tab{padding:10px 4px;font-size:13px;color:#64748b;text-decoration:none;border-bottom:2px solid transparent;margin-bottom:-1px}
.tab.active{color:var(--accent);border-bottom-color:var(--accent);font-weight:500}
.tab:hover{color:var(--accent)}
.section-title{font-size:15px;font-weight:600;margin-bottom:16px;color:#1e293b}

.form-row{display:flex;align-items:center;gap:12px;margin-bottom:12px;flex-wrap:wrap}
.form-row label{font-size:13px;font-weight:500;color:#334155;min-width:100px}
.form-row label .req{color:#ef4444}
.form-row select,.form-row input{
    height:34px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;font-size:13px;font-family:inherit;background:#fff;min-width:200px
}
.form-grid2{display:grid;grid-template-columns:1fr 1fr;gap:12px 28px;max-width:720px;align-items:center}
.form-grid2 label{font-size:13px;font-weight:500}
.form-grid2 .req{color:#ef4444}
.form-grid2 input,.form-grid2 select{height:34px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;font-size:13px;width:100%;max-width:260px}

.process-layout{display:flex;gap:40px;flex-wrap:wrap;align-items:flex-start}
.action-btns{display:flex;gap:12px;flex-wrap:wrap}
.btn-sq{
    width:88px;height:80px;border:none;border-radius:10px;color:#fff;cursor:pointer;font-family:inherit;
    display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;font-size:12px;font-weight:600;text-decoration:none
}
.btn-sq i{font-size:22px}
.btn-blue{background:#3b82f6}.btn-blue:hover{background:#2563eb}
.btn-cyan{background:#0ea5e9}.btn-cyan:hover{background:#0284c7}
.btn-green{background:#16a34a}.btn-green:hover{background:#15803d}
.btn-orange{background:#ea580c}.btn-orange:hover{background:#c2410c}
.btn-sky{background:#38bdf8}.btn-sky:hover{background:#0ea5e9}

.alert{padding:12px 16px;border-radius:8px;margin-bottom:14px;font-size:13px}
.alert.success{background:#dcfce7;color:#166534}
.alert.error{background:#fee2e2;color:#991b1b}

.table-wrap{margin-top:18px;border:1px solid var(--border);border-radius:8px;overflow:auto}
table{width:100%;border-collapse:collapse;font-size:12.5px;min-width:800px}
thead th{background:#2563eb;color:#fff;padding:10px 12px;text-align:left}
tbody td{padding:9px 12px;border-bottom:1px solid #f1f5f9}
tr:nth-child(even){background:#f8fafc}
.details-actions{display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap;margin-top:16px}
.search-inline{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-left:auto}
@media(max-width:700px){.search-nav,.welcome{display:none}.form-grid2{grid-template-columns:1fr}}
</style>
</head>
<body>
<nav class="navbar">
<div class="nav-left">
<a href="../index.php" class="brand"><div class="brand-icon"><i class="fas fa-th-large"></i></div><span>SMART HRIS <sup style="font-size:8px;opacity:.7">™</sup></span></a>
<a href="../attendance/index.php" class="nav-btn"><i class="fas fa-arrow-left"></i></a>
<a href="../index.php" class="nav-btn"><i class="fas fa-home"></i></a>
<button class="support-btn">Support <i class="fas fa-chevron-down" style="font-size:9px"></i></button>
</div>
<div class="search-nav"><i class="fas fa-search"></i><input type="text" placeholder="Search..."></div>
<div class="nav-right"><span class="welcome">Welcome <strong>Sameera</strong></span><button class="nav-btn"><i class="fas fa-cog"></i></button><div class="avatar">S</div></div>
</nav>

<main class="container">
<h1 class="page-title">Attendance Summary</h1>

<div class="tabs">
    <a class="tab <?= $tab==='process'?'active':'' ?>" href="?tab=process">Process Attendance Summary</a>
    <a class="tab <?= $tab==='details'?'active':'' ?>" href="?tab=details">Attendance Summary Details</a>
    <a class="tab <?= $tab==='approve'?'active':'' ?>" href="?tab=approve">Approve Attendance Summary</a>
</div>

<?php if ($message): ?>
<div class="alert <?= $msgType ?>"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<?php if ($tab === 'process'): ?>
<div class="section-title">Process Attendance Summary</div>
<form method="POST" enctype="multipart/form-data" id="processForm">
<input type="hidden" name="tab" value="process">
<input type="hidden" name="action" id="processAction" value="process">
<div class="process-layout">
    <div>
        <div class="form-row">
            <label>Company <span class="req">*</span></label>
            <select name="company_name" id="company_name">
                <option value="">-select-</option>
                <?php foreach ($companies as $c): ?>
                <option value="<?= htmlspecialchars($c) ?>"><?= htmlspecialchars($c) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-row">
            <label>Session <span class="req">*</span></label>
            <select name="session_name" id="session_name">
                <option value="">-select-</option>
                <?php foreach ($sessions as $s): ?>
                <option value="<?= htmlspecialchars($s) ?>"><?= htmlspecialchars($s) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <input type="file" name="excel_file" id="excel_file" accept=".csv,text/csv" style="display:none" onchange="document.getElementById('processAction').value='upload'; document.getElementById('processForm').submit();">
    </div>
    <div class="action-btns">
        <button type="submit" class="btn-sq btn-blue" onclick="document.getElementById('processAction').value='process'"><i class="fas fa-sync-alt"></i> Process</button>
        <a href="#" class="btn-sq btn-cyan" onclick="downloadExcel();return false;"><i class="fas fa-download"></i> Download Excel</a>
        <button type="button" class="btn-sq btn-sky" onclick="document.getElementById('excel_file').click()"><i class="fas fa-upload"></i> Upload Excel</button>
    </div>
</div>
</form>
<script>
function downloadExcel(){
    const c = document.getElementById('company_name').value;
    const s = document.getElementById('session_name').value;
    window.location = '?download=1&company=' + encodeURIComponent(c) + '&session=' + encodeURIComponent(s);
}
</script>

<?php elseif ($tab === 'details'): ?>
<div class="section-title">Attendance Summary Details</div>
<form method="POST">
<input type="hidden" name="tab" value="details">
<input type="hidden" name="action" value="save_detail">
<div class="form-grid2">
    <div>
        <label>Employee <span class="req">*</span></label><br>
        <input type="text" name="employee" list="empList" autocomplete="off" style="margin-top:6px">
        <datalist id="empList">
            <?php foreach ($emp_list as $l): ?>
            <option value="<?= htmlspecialchars($l) ?>">
            <?php endforeach; ?>
        </datalist>
    </div>
    <div>
        <label>No of Holidays <span class="req">*</span></label><br>
        <input type="number" step="0.01" name="holidays" style="margin-top:6px;max-width:120px">
    </div>
    <div>
        <label>Session <span class="req">*</span></label><br>
        <select name="session_name" style="margin-top:6px">
            <option value="">-select-</option>
            <?php foreach ($sessions as $s): ?>
            <option value="<?= htmlspecialchars($s) ?>"><?= htmlspecialchars($s) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label>No of NoPay Days <span class="req">*</span></label><br>
        <input type="number" step="0.01" name="nopay_days" style="margin-top:6px;max-width:120px">
    </div>
    <div>
        <label>Total Days of Month <span class="req">*</span></label><br>
        <input type="number" step="0.01" name="total_days_month" style="margin-top:6px;max-width:120px">
    </div>
    <div></div>
    <div>
        <label>No of Working Days <span class="req">*</span></label><br>
        <input type="number" step="0.01" name="working_days" style="margin-top:6px;max-width:120px">
    </div>
    <div>
        <label>Company</label><br>
        <select name="detail_company" style="margin-top:6px">
            <option value="">-select-</option>
            <?php foreach ($companies as $c): ?>
            <option value="<?= htmlspecialchars($c) ?>"><?= htmlspecialchars($c) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
</div>
<div class="details-actions">
    <button type="submit" class="btn-sq btn-green"><i class="fas fa-save"></i> Save</button>
    <a href="?tab=details" class="btn-sq btn-orange"><i class="fas fa-file"></i> New</a>
</div>
</form>

<form method="POST" style="margin-top:20px">
<input type="hidden" name="tab" value="details">
<input type="hidden" name="action" value="search_detail">
<div class="search-inline">
    <label>Company</label>
    <select name="filter_company">
        <option value="">-select-</option>
        <?php foreach ($companies as $c): ?>
        <option value="<?= htmlspecialchars($c) ?>"><?= htmlspecialchars($c) ?></option>
        <?php endforeach; ?>
    </select>
    <label>Session</label>
    <select name="filter_session">
        <option value="">-select-</option>
        <?php foreach ($sessions as $s): ?>
        <option value="<?= htmlspecialchars($s) ?>"><?= htmlspecialchars($s) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn-sq btn-sky" style="width:72px;height:64px"><i class="fas fa-search"></i> Search</button>
</div>
</form>

<?php if (!empty($detail_rows)): ?>
<div class="table-wrap">
<table>
<thead>
<tr>
<th>Emp No</th><th>Name</th><th>Company</th><th>Session</th>
<th>Total Days</th><th>Working</th><th>Holidays</th><th>NoPay</th><th>Status</th>
</tr>
</thead>
<tbody>
<?php foreach ($detail_rows as $r): ?>
<tr>
<td><?= htmlspecialchars($r['emp_no']??'') ?></td>
<td><?= htmlspecialchars($r['emp_name']??'') ?></td>
<td><?= htmlspecialchars($r['company_name']??'') ?></td>
<td><?= htmlspecialchars($r['session_name']??'') ?></td>
<td><?= htmlspecialchars($r['total_days_month']??'') ?></td>
<td><?= htmlspecialchars($r['working_days']??'') ?></td>
<td><?= htmlspecialchars($r['holidays']??'') ?></td>
<td><?= htmlspecialchars($r['nopay_days']??'') ?></td>
<td><?= htmlspecialchars($r['status']??'') ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?php endif; ?>

<?php else: /* approve */ ?>
<form method="POST">
<input type="hidden" name="tab" value="approve">
<div class="process-layout">
    <div>
        <div class="form-row">
            <label>Company <span class="req">*</span></label>
            <select name="company_name">
                <option value="">-select-</option>
                <?php foreach ($companies as $c): ?>
                <option value="<?= htmlspecialchars($c) ?>"><?= htmlspecialchars($c) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-row">
            <label>Session <span class="req">*</span></label>
            <select name="session_name">
                <option value="">-select-</option>
                <?php foreach ($sessions as $s): ?>
                <option value="<?= htmlspecialchars($s) ?>"><?= htmlspecialchars($s) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div class="action-btns">
        <button type="submit" name="action" value="approve" class="btn-sq btn-blue" onclick="return confirm('Approve selected company/session?')"><i class="fas fa-gavel"></i> Approve</button>
        <button type="submit" name="action" value="freeze" class="btn-sq btn-green" onclick="return confirm('Freeze selected company/session?')"><i class="fas fa-lock"></i> Freeze</button>
    </div>
</div>
</form>
<?php endif; ?>
</main>
</body>
</html>
