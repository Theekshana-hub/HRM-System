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

$conn->query("CREATE TABLE IF NOT EXISTS leave_shifts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    company_name VARCHAR(150) DEFAULT NULL,
    shift_name VARCHAR(150) DEFAULT NULL,
    leave_category VARCHAR(50) DEFAULT NULL,
    half_day_type VARCHAR(50) DEFAULT NULL,
    leave_start TIME DEFAULT NULL,
    leave_end TIME DEFAULT NULL,
    inout_time TIME DEFAULT NULL,
    remark VARCHAR(100) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Seed samples if empty
$cnt = $conn->query("SELECT COUNT(*) AS c FROM leave_shifts");
$c = $cnt ? (int)$cnt->fetch_assoc()['c'] : 0;
if ($c === 0) {
    $conn->query("INSERT INTO leave_shifts (company_name, shift_name, leave_category, half_day_type, leave_start, leave_end, inout_time, remark) VALUES
        ('Sipway Campus Pvt Ltd', 'General Shift', 'Half Day', '1st Half Day', '08:30:00', '12:30:00', '13:00:00', '1st Half Day'),
        ('Sipway Campus Pvt Ltd', 'General Shift', 'Half Day', '2nd Half Day', '13:00:00', '17:00:00', '12:30:00', '2nd Half Day'),
        ('Sipway Campus Pvt Ltd', 'Morning Half Day Shift', 'Half Day', '1st Half Day', '08:00:00', '12:00:00', '13:00:00', '1st Half Day')
    ");
}

$companies = [];
$cr = @$conn->query("SELECT company_name FROM companies ORDER BY company_name");
if ($cr) while ($r = $cr->fetch_assoc()) $companies[] = $r['company_name'];
if (empty($companies)) {
    $companies = ['Sipway Campus Pvt Ltd', 'Sipway Higher Education Pvt Ltd', 'Sipway Online School'];
}

$shifts = [];
$sr = @$conn->query("SELECT shift_name FROM shifts ORDER BY shift_name");
if ($sr) while ($r = $sr->fetch_assoc()) $shifts[] = $r['shift_name'];
if (empty($shifts)) {
    $shifts = ['General Shift', 'Evening Shift', 'Morning Half Day Shift', 'Work from home'];
}

$categories = ['Half Day', 'Full Day', 'Short Leave', 'Medical'];
$halfTypes = ['1st Half Day', '2nd Half Day', 'Morning', 'Evening'];

$message = '';
$msgType = '';
$edit = null;

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $conn->query("DELETE FROM leave_shifts WHERE id=$id");
    header('Location: leave-shift-creation.php?msg=deleted');
    exit;
}
if (isset($_GET['msg']) && $_GET['msg'] === 'deleted') {
    $message = 'Record deleted.';
    $msgType = 'success';
}
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $r = $conn->query("SELECT * FROM leave_shifts WHERE id=".(int)$_GET['edit']);
    if ($r && $r->num_rows) $edit = $r->fetch_assoc();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $id = (int)($_POST['id'] ?? 0);
    $company = trim($_POST['company_name'] ?? '');
    $shift = trim($_POST['shift_name'] ?? '');
    $cat = trim($_POST['leave_category'] ?? '');
    $half = trim($_POST['half_day_type'] ?? '');
    $start = $_POST['leave_start'] ?: null;
    $end = $_POST['leave_end'] ?: null;
    $inout = $_POST['inout_time'] ?: null;
    $remark = $half ?: $cat;

    if ($company === '' || $shift === '' || $cat === '') {
        $message = 'Company, Shift Name and Leave Category are required.';
        $msgType = 'error';
    } else {
        if ($id > 0) {
            $st = $conn->prepare("UPDATE leave_shifts SET company_name=?, shift_name=?, leave_category=?, half_day_type=?, leave_start=?, leave_end=?, inout_time=?, remark=? WHERE id=?");
            $st->bind_param("ssssssssi", $company, $shift, $cat, $half, $start, $end, $inout, $remark, $id);
            $st->execute();
            $st->close();
            $message = 'Leave shift updated.';
        } else {
            $st = $conn->prepare("INSERT INTO leave_shifts (company_name, shift_name, leave_category, half_day_type, leave_start, leave_end, inout_time, remark) VALUES (?,?,?,?,?,?,?,?)");
            $st->bind_param("ssssssss", $company, $shift, $cat, $half, $start, $end, $inout, $remark);
            $st->execute();
            $st->close();
            $message = 'Leave shift saved.';
        }
        $msgType = 'success';
        $edit = null;
    }
}

function v($a, $k, $d = '') {
    return $a && isset($a[$k]) && $a[$k] !== null && $a[$k] !== '' ? htmlspecialchars($a[$k]) : $d;
}

$rows = [];
$r = $conn->query("SELECT * FROM leave_shifts ORDER BY id ASC");
if ($r) while ($row = $r->fetch_assoc()) $rows[] = $row;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Leave Shift Creation | SMART HRIS™</title>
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
.container{max-width:920px;margin:0 auto;padding:22px 20px 50px}
.page-title{font-size:18px;font-weight:600;margin-bottom:18px;color:#1e293b;padding-bottom:10px;border-bottom:1px solid var(--border)}

.form-row{display:flex;flex-direction:column;gap:5px;margin-bottom:14px;max-width:480px}
.form-row label{font-size:13px;font-weight:500;color:#334155}
.form-row label .req{color:#ef4444}
.form-row select,.form-row input[type="time"]{
    height:38px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;font-size:13px;font-family:inherit;background:#fff;width:100%
}

.btn-row{display:flex;gap:10px;margin:18px 0 24px}
.btn-save{height:40px;padding:0 22px;background:#2563eb;color:#fff;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;display:inline-flex;align-items:center;gap:8px}
.btn-save:hover{background:#1d4ed8}
.btn-new{height:40px;padding:0 22px;background:#e2e8f0;color:#334155;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;text-decoration:none;display:inline-flex;align-items:center;gap:8px}
.btn-new:hover{background:#cbd5e1}

.alert{padding:10px 14px;border-radius:8px;margin-bottom:12px;font-size:13px}
.alert.success{background:#dcfce7;color:#166534}
.alert.error{background:#fee2e2;color:#991b1b}

.table-wrap{border:1px solid var(--border);border-radius:8px;overflow:auto}
table{width:100%;border-collapse:collapse;font-size:12.5px;min-width:800px}
thead th{background:#f8fafc;color:#334155;padding:11px 12px;text-align:left;font-weight:600;border-bottom:1px solid var(--border)}
tbody td{padding:10px 12px;border-bottom:1px solid #f1f5f9}
tbody tr:hover{background:#f8fafc}
.icon-btn{border:none;background:none;cursor:pointer;font-size:14px;padding:4px 6px;text-decoration:none}
.icon-btn.edit{color:#2563eb}
.icon-btn.del{color:#dc2626}
.footer-count{padding:10px 14px;background:#f1f5f9;font-size:12.5px;color:#64748b;border-top:1px solid var(--border)}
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
<h1 class="page-title">Leave Shift Creation</h1>

<?php if ($message): ?>
<div class="alert <?= $msgType ?>"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<form method="POST">
<input type="hidden" name="action" value="save">
<input type="hidden" name="id" value="<?= v($edit, 'id') ?>">

<div class="form-row">
    <label>Company <span class="req">*</span></label>
    <select name="company_name" required>
        <option value="">-select-</option>
        <?php foreach ($companies as $c): ?>
        <option value="<?= htmlspecialchars($c) ?>" <?= v($edit, 'company_name') === $c ? 'selected' : '' ?>><?= htmlspecialchars($c) ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="form-row">
    <label>Shift Name <span class="req">*</span></label>
    <select name="shift_name" required>
        <option value="">-select-</option>
        <?php foreach ($shifts as $s): ?>
        <option value="<?= htmlspecialchars($s) ?>" <?= v($edit, 'shift_name') === $s ? 'selected' : '' ?>><?= htmlspecialchars($s) ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="form-row">
    <label>Leave Category <span class="req">*</span></label>
    <select name="leave_category" required>
        <option value="">-select-</option>
        <?php foreach ($categories as $cat): ?>
        <option value="<?= htmlspecialchars($cat) ?>" <?= v($edit, 'leave_category') === $cat ? 'selected' : '' ?>><?= htmlspecialchars($cat) ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="form-row">
    <label>Leave Half Day Type <span class="req">*</span></label>
    <select name="half_day_type">
        <option value="">-select-</option>
        <?php foreach ($halfTypes as $h): ?>
        <option value="<?= htmlspecialchars($h) ?>" <?= v($edit, 'half_day_type') === $h ? 'selected' : '' ?>><?= htmlspecialchars($h) ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="form-row">
    <label>Leave Shift Start Time <span class="req">*</span></label>
    <input type="time" name="leave_start" value="<?= v($edit, 'leave_start') ?>" required>
</div>
<div class="form-row">
    <label>Leave Shift End Time <span class="req">*</span></label>
    <input type="time" name="leave_end" value="<?= v($edit, 'leave_end') ?>" required>
</div>
<div class="form-row">
    <label>In Out Time <span class="req">*</span></label>
    <input type="time" name="inout_time" value="<?= v($edit, 'inout_time') ?>" required>
</div>

<div class="btn-row">
    <button type="submit" class="btn-save"><i class="fas fa-save"></i> Save</button>
    <a href="leave-shift-creation.php" class="btn-new"><i class="fas fa-file"></i> New</a>
</div>
</form>

<div class="table-wrap">
<table>
<thead>
<tr>
    <th>Row #</th>
    <th>Category</th>
    <th>LeaveShiftStartTime</th>
    <th>LeaveShiftEndTime</th>
    <th>InOutTime</th>
    <th>Remark</th>
    <th>Company</th>
    <th>Shift</th>
    <th></th>
</tr>
</thead>
<tbody>
<?php if (empty($rows)): ?>
<tr><td colspan="9" style="text-align:center;padding:20px;color:#94a3b8">No records found.</td></tr>
<?php else: $i=1; foreach ($rows as $r): ?>
<tr>
    <td><?= $i++ ?></td>
    <td><?= htmlspecialchars($r['leave_category'] ?? '') ?></td>
    <td><?= htmlspecialchars($r['leave_start'] ?? '') ?></td>
    <td><?= htmlspecialchars($r['leave_end'] ?? '') ?></td>
    <td><?= htmlspecialchars($r['inout_time'] ?? '') ?></td>
    <td><?= htmlspecialchars($r['remark'] ?? $r['half_day_type'] ?? '') ?></td>
    <td><?= htmlspecialchars($r['company_name'] ?? '') ?></td>
    <td><?= htmlspecialchars($r['shift_name'] ?? '') ?></td>
    <td>
        <a class="icon-btn edit" href="?edit=<?= (int)$r['id'] ?>" title="Edit"><i class="fas fa-pen"></i></a>
        <a class="icon-btn del" href="?delete=<?= (int)$r['id'] ?>" onclick="return confirm('Delete?')" title="Delete"><i class="fas fa-trash"></i></a>
    </td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
<div class="footer-count"><?= count($rows) ?> Records Found</div>
</div>
</main>
</body>
</html>
