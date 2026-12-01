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

$conn->query("CREATE TABLE IF NOT EXISTS attendance_analyze_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    emp_no VARCHAR(50) DEFAULT NULL,
    from_date DATE DEFAULT NULL,
    to_date DATE DEFAULT NULL,
    mode VARCHAR(30) DEFAULT 'single',
    rows_processed INT DEFAULT 0,
    message VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$employees = [];
$er = @$conn->query("SELECT emp_no, full_name, name_with_initials, first_name, last_name FROM employees ORDER BY emp_no LIMIT 800");
if ($er) while ($e = $er->fetch_assoc()) {
    $name = $e['full_name'] ?: $e['name_with_initials'] ?: trim(($e['first_name'] ?? '') . ' ' . ($e['last_name'] ?? ''));
    $employees[] = ['emp_no' => $e['emp_no'], 'label' => $e['emp_no'] . ' | ' . ($name ?: $e['emp_no'])];
}

$tab = $_GET['tab'] ?? $_POST['tab'] ?? 'single';
if (!in_array($tab, ['single', 'full'], true)) $tab = 'single';

$employee  = trim($_POST['employee'] ?? '');
$from_date = $_POST['from_date'] ?? '';
$to_date   = $_POST['to_date'] ?? '';
$action    = $_POST['action'] ?? '';

$warn = '';
$success = '';
$process_rows = 0;
$progress_pct = 0;
$progress_text = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'process_single') {
        $emp_no = $employee;
        if (preg_match('/^(\S+)\s*\|/', $employee, $m)) $emp_no = $m[1];

        if ($emp_no === '' || $from_date === '' || $to_date === '') {
            $warn = 'Required fields are empty!!';
            $tab = 'single';
        } else {
            // Analyze: read attendance_records + manual, recompute work hours / status into attendance_records if needed
            $count = 0;
            if (table_exists($conn, 'attendance_records')) {
                $st = $conn->prepare("SELECT id, in_time, out_time, break_start, break_end, break_time, work_hours, shift_start, shift_end FROM attendance_records WHERE emp_no=? AND att_date>=? AND att_date<=?");
                $st->bind_param("sss", $emp_no, $from_date, $to_date);
                $st->execute();
                $res = $st->get_result();
                $upd = $conn->prepare("UPDATE attendance_records SET work_hours=?, late=?, ot_count=? WHERE id=?");
                while ($r = $res->fetch_assoc()) {
                    $in = $r['in_time']; $out = $r['out_time'];
                    $ws = 0;
                    if ($in && $out && $in !== '00:00:00' && $out !== '00:00:00') {
                        $toSec = function ($t) {
                            $p = explode(':', $t);
                            return ((int)($p[0]??0))*3600 + ((int)($p[1]??0))*60 + (int)($p[2]??0);
                        };
                        $ws = $toSec($out) - $toSec($in);
                        $brk = 0;
                        if (!empty($r['break_start']) && !empty($r['break_end'])) {
                            $brk = max(0, $toSec($r['break_end']) - $toSec($r['break_start']));
                        }
                        if ($brk > 0 && $brk < $ws) $ws -= $brk;
                        if ($ws < 0) $ws = 0;
                    }
                    $work = sprintf('%02d:%02d:%02d', floor($ws/3600), floor(($ws%3600)/60), $ws%60);
                    $late = '00:00:00';
                    $ss = $r['shift_start'] ?: '08:00:00';
                    if ($in && $in !== '00:00:00') {
                        $toSec = function ($t) {
                            $p = explode(':', $t);
                            return ((int)($p[0]??0))*3600 + ((int)($p[1]??0))*60 + (int)($p[2]??0);
                        };
                        $diff = $toSec($in) - $toSec($ss);
                        if ($diff > 0) $late = sprintf('%02d:%02d:%02d', floor($diff/3600), floor(($diff%3600)/60), $diff%60);
                    }
                    $ot = '00:00:00';
                    $se = $r['shift_end'] ?: '17:00:00';
                    if ($out && $out !== '00:00:00') {
                        $toSec = function ($t) {
                            $p = explode(':', $t);
                            return ((int)($p[0]??0))*3600 + ((int)($p[1]??0))*60 + (int)($p[2]??0);
                        };
                        $od = $toSec($out) - $toSec($se);
                        if ($od > 0) $ot = sprintf('%02d:%02d:%02d', floor($od/3600), floor(($od%3600)/60), $od%60);
                    }
                    $id = (int)$r['id'];
                    $upd->bind_param("sssi", $work, $late, $ot, $id);
                    $upd->execute();
                    $count++;
                }
                $st->close();
                $upd->close();
            }

            // Also count manual rows in range
            if (table_exists($conn, 'manual_attendance')) {
                $st = $conn->prepare("SELECT COUNT(*) AS c FROM manual_attendance WHERE emp_no=? AND (
                    (check_in_date IS NOT NULL AND check_in_date>=? AND check_in_date<=?) OR
                    (check_out_date IS NOT NULL AND check_out_date>=? AND check_out_date<=?)
                )");
                $st->bind_param("sssss", $emp_no, $from_date, $to_date, $from_date, $to_date);
                $st->execute();
                $c = $st->get_result()->fetch_assoc();
                $count += (int)($c['c'] ?? 0);
                $st->close();
            }

            $msg = "Processed $count record(s) for employee $emp_no";
            $st = $conn->prepare("INSERT INTO attendance_analyze_log (emp_no, from_date, to_date, mode, rows_processed, message) VALUES (?,?,?,'single',?,?)");
            $st->bind_param("sssis", $emp_no, $from_date, $to_date, $count, $msg);
            $st->execute();
            $st->close();

            $process_rows = $count;
            $success = $msg;
            $tab = 'single';
        }
    }

    if ($action === 'process_full') {
        $tab = 'full';
        $total = 0;
        $done = 0;
        if (table_exists($conn, 'employees')) {
            $r = $conn->query("SELECT COUNT(*) AS c FROM employees");
            $total = (int)($r->fetch_assoc()['c'] ?? 0);
        }
        if ($total === 0 && table_exists($conn, 'attendance_records')) {
            $r = $conn->query("SELECT COUNT(DISTINCT emp_no) AS c FROM attendance_records");
            $total = (int)($r->fetch_assoc()['c'] ?? 0);
        }

        // Process all employees' attendance_records work_hours refresh (limited batch)
        if (table_exists($conn, 'attendance_records')) {
            $res = $conn->query("SELECT id, in_time, out_time, break_start, break_end, shift_start, shift_end FROM attendance_records ORDER BY id DESC LIMIT 2000");
            $upd = $conn->prepare("UPDATE attendance_records SET work_hours=? WHERE id=?");
            while ($r = $res->fetch_assoc()) {
                $in = $r['in_time']; $out = $r['out_time'];
                $work = '00:00:00';
                if ($in && $out && $in !== '00:00:00' && $out !== '00:00:00') {
                    $toSec = function ($t) {
                        $p = explode(':', $t);
                        return ((int)($p[0]??0))*3600 + ((int)($p[1]??0))*60 + (int)($p[2]??0);
                    };
                    $ws = $toSec($out) - $toSec($in);
                    if ($ws < 0) $ws = 0;
                    $work = sprintf('%02d:%02d:%02d', floor($ws/3600), floor(($ws%3600)/60), $ws%60);
                }
                $id = (int)$r['id'];
                $upd->bind_param("si", $work, $id);
                $upd->execute();
                $done++;
            }
            $upd->close();
        }

        $progress_pct = $total > 0 ? min(100, (int)round(($done / max($total, 1)) * 100)) : ($done > 0 ? 100 : 0);
        if ($progress_pct === 0 && $done > 0) $progress_pct = 100;
        $progress_text = "Processed $done attendance row(s)" . ($total ? " · Employees ~ $total" : '');
        $msg = $progress_text;
        $st = $conn->prepare("INSERT INTO attendance_analyze_log (emp_no, from_date, to_date, mode, rows_processed, message) VALUES (NULL,NULL,NULL,'full',?,?)");
        $st->bind_param("is", $done, $msg);
        $st->execute();
        $st->close();
        $success = 'Full analyze completed. ' . $progress_text;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Analyze Employee Attendance | SMART HRIS™</title>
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
.container{max-width:820px;margin:0 auto;padding:22px 20px 50px}
.page-title{font-size:18px;font-weight:600;margin-bottom:14px;color:#1e293b}

.tabs{display:flex;gap:0;border-bottom:1px solid var(--border);margin-bottom:22px}
.tab{
    padding:10px 18px;font-size:13px;color:#64748b;text-decoration:none;border:1px solid transparent;
    border-bottom:none;border-radius:8px 8px 0 0;margin-bottom:-1px;background:transparent
}
.tab.active{color:#0f172a;background:#fff;border-color:var(--border);font-weight:500}
.tab:not(.active):hover{color:var(--accent)}

.form-row{display:flex;align-items:center;gap:12px;margin-bottom:14px;flex-wrap:wrap}
.form-row label{font-size:13px;font-weight:500;color:#334155;min-width:90px}
.form-row label .req{color:#ef4444}
.form-row input[type="text"],.form-row input[type="date"]{
    height:34px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;font-size:13px;font-family:inherit;min-width:240px
}
.btn-select{height:34px;padding:0 16px;background:#1e3a5f;color:#fff;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit}
.btn-select:hover{background:#172554}

.dates{margin:8px 0 6px 0}
.dates .form-row{margin-bottom:10px}

.btn-row{display:flex;gap:12px;margin-top:18px}
.btn-box{
    width:72px;height:64px;border:none;border-radius:10px;cursor:pointer;color:#fff;font-family:inherit;
    display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;font-size:12px;font-weight:600;text-decoration:none
}
.btn-box i{font-size:20px}
.btn-green{background:#16a34a}.btn-green:hover{background:#15803d}
.btn-orange{background:#ea580c}.btn-orange:hover{background:#c2410c}

.warn-banner{
    margin-top:18px;background:#f59e0b;color:#fff;padding:12px 16px;border-radius:6px;font-size:13.5px;
    display:inline-flex;align-items:center;gap:8px;position:relative;max-width:360px
}
.warn-banner::after{
    content:'';position:absolute;bottom:-8px;left:40px;border:8px solid transparent;border-top-color:#f59e0b
}
.ok-banner{margin-top:18px;background:#dcfce7;color:#166534;padding:12px 16px;border-radius:8px;font-size:13.5px;max-width:480px}

.panel-title{font-size:14px;font-weight:600;color:#334155;margin-bottom:12px}
.progress-box{
    border:1px solid #99d6c9;background:#e8f7f4;border-radius:4px;padding:12px 14px;max-width:420px
}
.progress-label{font-size:13px;color:#334155;margin-bottom:8px}
.progress-bar-bg{height:18px;background:#cfeee7;border-radius:3px;overflow:hidden}
.progress-bar-fill{height:100%;background:#2dd4bf;transition:width .4s}
.progress-meta{font-size:12px;color:#64748b;margin-top:8px}

.modal-bg{display:none;position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:200;align-items:center;justify-content:center}
.modal-bg.open{display:flex}
.modal{background:#fff;border-radius:12px;width:min(520px,92vw);max-height:70vh;overflow:hidden;box-shadow:0 20px 40px rgba(0,0,0,.2)}
.modal-h{padding:14px 16px;border-bottom:1px solid var(--border);font-weight:600;display:flex;justify-content:space-between;align-items:center}
.modal-b{padding:12px;overflow:auto;max-height:50vh}
.modal-b input{width:100%;height:34px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;margin-bottom:10px;font-size:13px}
.emp-item{padding:8px 10px;border-radius:6px;cursor:pointer;font-size:13px}
.emp-item:hover{background:#eff6ff}
@media(max-width:700px){.search-nav,.welcome{display:none}}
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
<h1 class="page-title">Analyze Employee Attendance</h1>

<div class="tabs">
    <a class="tab <?= $tab === 'single' ? 'active' : '' ?>" href="?tab=single">Analyze Single Employee Attendance</a>
    <a class="tab <?= $tab === 'full' ? 'active' : '' ?>" href="?tab=full">Analyze Employee Attendance</a>
</div>

<?php if ($tab === 'single'): ?>
<form method="POST">
<input type="hidden" name="tab" value="single">
<input type="hidden" name="action" value="process_single">

<div class="form-row">
    <label>Employee <span class="req">*</span></label>
    <input type="text" name="employee" id="employee" list="empList" value="<?= htmlspecialchars($employee) ?>" placeholder="" autocomplete="off">
    <datalist id="empList">
        <?php foreach ($employees as $e): ?>
        <option value="<?= htmlspecialchars($e['label']) ?>">
        <?php endforeach; ?>
    </datalist>
    <button type="button" class="btn-select" onclick="openEmpModal()">Select</button>
</div>

<div class="form-row">
    <label>Employee <span class="req">*</span></label>
    <span id="empDisplay" style="color:#64748b;font-size:13px"><?= $employee !== '' ? htmlspecialchars($employee) : '' ?></span>
</div>

<div class="dates">
    <div class="form-row">
        <label>From Date <span class="req">*</span></label>
        <input type="date" name="from_date" value="<?= htmlspecialchars($from_date) ?>">
    </div>
    <div class="form-row">
        <label>To Date <span class="req">*</span></label>
        <input type="date" name="to_date" value="<?= htmlspecialchars($to_date) ?>">
    </div>
</div>

<div class="btn-row">
    <button type="submit" class="btn-box btn-green"><i class="fas fa-sync-alt"></i> Process</button>
    <a href="?tab=single" class="btn-box btn-orange"><i class="fas fa-file"></i> New</a>
</div>

<?php if ($warn): ?>
<div class="warn-banner"><i class="fas fa-times-circle"></i> <?= htmlspecialchars($warn) ?></div>
<?php endif; ?>
<?php if ($success): ?>
<div class="ok-banner"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?></div>
<?php endif; ?>
</form>

<?php else: /* full tab */ ?>
<form method="POST">
<input type="hidden" name="tab" value="full">
<input type="hidden" name="action" value="process_full">
<div class="panel-title">Attendance Full Analyze Progress</div>
<div class="progress-box">
    <div class="progress-label">Progress:<?= $progress_pct > 0 ? ' ' . $progress_pct . '%' : '' ?></div>
    <div class="progress-bar-bg"><div class="progress-bar-fill" style="width:<?= (int)$progress_pct ?>%"></div></div>
    <?php if ($progress_text): ?>
    <div class="progress-meta"><?= htmlspecialchars($progress_text) ?></div>
    <?php endif; ?>
</div>
<div class="btn-row" style="margin-top:16px">
    <button type="submit" class="btn-box btn-green"><i class="fas fa-play"></i> Start</button>
</div>
<?php if ($success && $tab === 'full'): ?>
<div class="ok-banner"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?></div>
<?php endif; ?>
</form>
<?php endif; ?>
</main>

<div class="modal-bg" id="empModal">
    <div class="modal">
        <div class="modal-h">Select Employee <button type="button" onclick="closeEmpModal()" style="border:none;background:none;cursor:pointer;font-size:18px">&times;</button></div>
        <div class="modal-b">
            <input type="text" id="empFilter" placeholder="Filter..." oninput="filterEmp()">
            <div id="empListBox">
                <?php foreach ($employees as $e): ?>
                <div class="emp-item" data-val="<?= htmlspecialchars($e['label']) ?>" onclick="pickEmp(this)"><?= htmlspecialchars($e['label']) ?></div>
                <?php endforeach; ?>
                <?php if (empty($employees)): ?>
                <div style="padding:12px;color:#94a3b8">No employees in database.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
function openEmpModal(){ document.getElementById('empModal').classList.add('open'); }
function closeEmpModal(){ document.getElementById('empModal').classList.remove('open'); }
function pickEmp(el){
    const v = el.getAttribute('data-val');
    document.getElementById('employee').value = v;
    document.getElementById('empDisplay').textContent = v;
    closeEmpModal();
}
function filterEmp(){
    const q = document.getElementById('empFilter').value.toLowerCase();
    document.querySelectorAll('#empListBox .emp-item').forEach(el=>{
        el.style.display = el.textContent.toLowerCase().includes(q) ? '' : 'none';
    });
}
document.getElementById('empModal').addEventListener('click', e=>{
    if(e.target.id==='empModal') closeEmpModal();
});
</script>
</body>
</html>
