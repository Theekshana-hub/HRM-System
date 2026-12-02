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

$conn->query("CREATE TABLE IF NOT EXISTS shifts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    shift_name VARCHAR(150) NOT NULL,
    short_name VARCHAR(10) DEFAULT NULL,
    shift_type VARCHAR(50) DEFAULT NULL,
    is_active TINYINT(1) DEFAULT 1,
    must_checkin TINYINT(1) DEFAULT 0,
    must_checkout TINYINT(1) DEFAULT 0,
    shift_category VARCHAR(50) DEFAULT NULL,
    shift_color VARCHAR(20) DEFAULT '#0000ff',
    assign_break VARCHAR(50) DEFAULT NULL,
    ot_rate VARCHAR(20) DEFAULT NULL,
    workday_count DECIMAL(6,2) DEFAULT 1,
    day_pass TINYINT(1) DEFAULT 0,
    checkin_start TIME DEFAULT NULL,
    checkin_end TIME DEFAULT NULL,
    shift_start TIME DEFAULT NULL,
    shift_end TIME DEFAULT NULL,
    checkout_start TIME DEFAULT NULL,
    checkout_end TIME DEFAULT NULL,
    allow_late VARCHAR(20) DEFAULT '00:00:00',
    allow_early VARCHAR(20) DEFAULT '00:00:00',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Ensure all columns exist on older shifts tables
function ensure_shift_col($conn, $col, $def) {
    $col = $conn->real_escape_string($col);
    $c = @$conn->query("SHOW COLUMNS FROM shifts LIKE '$col'");
    if ($c && $c->num_rows == 0) {
        @$conn->query("ALTER TABLE shifts ADD COLUMN $def");
    }
}
$shiftCols = [
    'short_name' => "short_name VARCHAR(10) DEFAULT NULL",
    'shift_type' => "shift_type VARCHAR(50) DEFAULT NULL",
    'is_active' => "is_active TINYINT(1) DEFAULT 1",
    'must_checkin' => "must_checkin TINYINT(1) DEFAULT 0",
    'must_checkout' => "must_checkout TINYINT(1) DEFAULT 0",
    'shift_category' => "shift_category VARCHAR(50) DEFAULT NULL",
    'shift_color' => "shift_color VARCHAR(20) DEFAULT '#0000ff'",
    'assign_break' => "assign_break VARCHAR(50) DEFAULT NULL",
    'ot_rate' => "ot_rate VARCHAR(20) DEFAULT NULL",
    'workday_count' => "workday_count DECIMAL(6,2) DEFAULT 1",
    'day_pass' => "day_pass TINYINT(1) DEFAULT 0",
    'checkin_start' => "checkin_start TIME DEFAULT NULL",
    'checkin_end' => "checkin_end TIME DEFAULT NULL",
    'shift_start' => "shift_start TIME DEFAULT NULL",
    'shift_end' => "shift_end TIME DEFAULT NULL",
    'checkout_start' => "checkout_start TIME DEFAULT NULL",
    'checkout_end' => "checkout_end TIME DEFAULT NULL",
    'allow_late' => "allow_late VARCHAR(20) DEFAULT '00:00:00'",
    'allow_early' => "allow_early VARCHAR(20) DEFAULT '00:00:00'",
];
// Map legacy column names if present
$legacy = @$conn->query("SHOW COLUMNS FROM shifts LIKE 'start_time'");
if ($legacy && $legacy->num_rows > 0) {
    ensure_shift_col($conn, 'shift_start', 'shift_start TIME DEFAULT NULL');
    @$conn->query("UPDATE shifts SET shift_start = start_time WHERE shift_start IS NULL AND start_time IS NOT NULL");
}
$legacy2 = @$conn->query("SHOW COLUMNS FROM shifts LIKE 'end_time'");
if ($legacy2 && $legacy2->num_rows > 0) {
    ensure_shift_col($conn, 'shift_end', 'shift_end TIME DEFAULT NULL');
    @$conn->query("UPDATE shifts SET shift_end = end_time WHERE shift_end IS NULL AND end_time IS NOT NULL");
}
foreach ($shiftCols as $col => $def) {
    ensure_shift_col($conn, $col, $def);
}


// Seed sample shifts if empty
$cnt = $conn->query("SELECT COUNT(*) AS c FROM shifts");
$c = $cnt ? (int)$cnt->fetch_assoc()['c'] : 0;
if ($c === 0) {
    $samples = [
        ['General Shift','GS','#0000ff','01:00:00','08:00:00','11:00:00','13:00:00','17:00:00','23:00:00'],
        ['Evening Shift','ES','#00bcd4','08:00:00','13:00:00','16:00:00','19:00:00','22:00:00','01:00:00'],
        ['Work from home','WHF','#9c27b0','01:00:00','08:00:00','11:00:00','13:00:00','17:00:00','23:00:00'],
        ['WFH call center','WFHC','#ffeb3b','08:00:00','11:00:00','14:00:00','17:00:00','20:00:00','23:00:00'],
        ['Off day','OFF','#f44336','01:00:00','08:00:00','11:00:00','13:00:00','17:00:00','23:00:00'],
        ['OT shift General','OTG','#4caf50','01:00:00','08:00:00','11:00:00','13:00:00','17:00:00','23:00:00'],
        ['OT Shift Evening','OTE','#b71c1c','10:00:00','13:00:00','17:00:00','19:00:00','22:00:00','01:00:00'],
        ['Continuation shift','CON','#000000','06:00:00','08:00:00','12:30:00','12:30:00','17:00:00','04:00:00'],
    ];
    $st = $conn->prepare("INSERT INTO shifts (shift_name, short_name, shift_color, is_active, checkin_start, shift_start, checkin_end, checkout_start, shift_end, checkout_end, workday_count) VALUES (?,?,?,1,?,?,?,?,?,?,1)");
    foreach ($samples as $s) {
        $st->bind_param("sssssssss", $s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $s[6], $s[7], $s[8]);
        $st->execute();
    }
    $st->close();
}

$message = '';
$msgType = '';
$edit = null;

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $conn->query("DELETE FROM shifts WHERE id=$id");
    header('Location: create-shifts.php?msg=deleted');
    exit;
}
if (isset($_GET['msg']) && $_GET['msg']==='deleted') {
    $message = 'Shift deleted.';
    $msgType = 'success';
}
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $r = $conn->query("SELECT * FROM shifts WHERE id=".(int)$_GET['edit']);
    if ($r && $r->num_rows) $edit = $r->fetch_assoc();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $id = (int)($_POST['id'] ?? 0);
    $data = [
        'shift_name' => trim($_POST['shift_name'] ?? ''),
        'short_name' => strtoupper(substr(trim($_POST['short_name'] ?? ''), 0, 3)),
        'shift_type' => trim($_POST['shift_type'] ?? ''),
        'is_active' => isset($_POST['is_active']) ? 1 : 0,
        'must_checkin' => isset($_POST['must_checkin']) ? 1 : 0,
        'must_checkout' => isset($_POST['must_checkout']) ? 1 : 0,
        'shift_category' => trim($_POST['shift_category'] ?? ''),
        'shift_color' => trim($_POST['shift_color'] ?? '#000000'),
        'assign_break' => trim($_POST['assign_break'] ?? ''),
        'ot_rate' => trim($_POST['ot_rate'] ?? ''),
        'workday_count' => (float)($_POST['workday_count'] ?? 1),
        'day_pass' => isset($_POST['day_pass']) ? 1 : 0,
        'checkin_start' => $_POST['checkin_start'] ?: null,
        'checkin_end' => $_POST['checkin_end'] ?: null,
        'shift_start' => $_POST['shift_start'] ?: null,
        'shift_end' => $_POST['shift_end'] ?: null,
        'checkout_start' => $_POST['checkout_start'] ?: null,
        'checkout_end' => $_POST['checkout_end'] ?: null,
        'allow_late' => trim($_POST['allow_late'] ?? '00:00:00'),
        'allow_early' => trim($_POST['allow_early'] ?? '00:00:00'),
    ];
    if ($data['shift_name'] === '') {
        $message = 'Shift Name is required.';
        $msgType = 'error';
    } else {
        if ($id > 0) {
            $st = $conn->prepare("UPDATE shifts SET shift_name=?, short_name=?, shift_type=?, is_active=?, must_checkin=?, must_checkout=?, shift_category=?, shift_color=?, assign_break=?, ot_rate=?, workday_count=?, day_pass=?, checkin_start=?, checkin_end=?, shift_start=?, shift_end=?, checkout_start=?, checkout_end=?, allow_late=?, allow_early=? WHERE id=?");
            $st->bind_param("sssiiissssdissssssssi",
                $data['shift_name'], $data['short_name'], $data['shift_type'], $data['is_active'], $data['must_checkin'], $data['must_checkout'],
                $data['shift_category'], $data['shift_color'], $data['assign_break'], $data['ot_rate'], $data['workday_count'], $data['day_pass'],
                $data['checkin_start'], $data['checkin_end'], $data['shift_start'], $data['shift_end'], $data['checkout_start'], $data['checkout_end'],
                $data['allow_late'], $data['allow_early'], $id
            );
            $st->execute();
            $st->close();
            $message = 'Shift updated.';
        } else {
            $st = $conn->prepare("INSERT INTO shifts (shift_name, short_name, shift_type, is_active, must_checkin, must_checkout, shift_category, shift_color, assign_break, ot_rate, workday_count, day_pass, checkin_start, checkin_end, shift_start, shift_end, checkout_start, checkout_end, allow_late, allow_early) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $st->bind_param("sssiiissssdsssssssss",
                $data['shift_name'], $data['short_name'], $data['shift_type'], $data['is_active'], $data['must_checkin'], $data['must_checkout'],
                $data['shift_category'], $data['shift_color'], $data['assign_break'], $data['ot_rate'], $data['workday_count'], $data['day_pass'],
                $data['checkin_start'], $data['checkin_end'], $data['shift_start'], $data['shift_end'], $data['checkout_start'], $data['checkout_end'],
                $data['allow_late'], $data['allow_early']
            );
            $st->execute();
            $st->close();
            $message = 'Shift saved.';
        }
        $msgType = 'success';
        $edit = null;
    }
}

function v($a,$k,$d=''){ return $a && isset($a[$k]) && $a[$k]!==null && $a[$k]!=='' ? htmlspecialchars($a[$k]) : $d; }
function ck($a,$k){ return $a && !empty($a[$k]) ? 'checked' : ''; }
function fmt_t($t){
    if(!$t) return '';
    $ts=strtotime('1970-01-01 '.$t);
    return $ts?date('h:i A',$ts):$t;
}

$rows = [];
$r = $conn->query("SELECT * FROM shifts ORDER BY id ASC");
if ($r) while ($row = $r->fetch_assoc()) $rows[] = $row;

$shiftTypes = ['General','Evening','Night','Flexible','OT','Off'];
$shiftCats = ['Day','Night','Rotating','Hybrid'];
$breaks = ['None','Short Break','Lunch Break','Tea Break'];
$otRates = ['1.0','1.5','2.0','2.5','3.0'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Create Shifts | SMART HRIS™</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<style>
:root{--nav-bg:#1a2332;--page-bg:#f8fafc;--border:#e2e8f0}
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Inter',system-ui,sans-serif;background:var(--page-bg);color:#0f172a;font-size:13px;min-height:100vh}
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
.container{max-width:980px;margin:0 auto;padding:18px 16px 50px}
.page-title{font-size:18px;font-weight:600;margin-bottom:16px;color:#1e293b;padding-bottom:10px;border-bottom:1px solid var(--border)}

/* Timeline visual */
.timeline-box{background:#e8f0fe;border:1px solid #c5d4f0;border-radius:10px;padding:18px 20px 22px;margin-bottom:20px;position:relative}
.tl-top{display:flex;justify-content:space-between;gap:20px;flex-wrap:wrap;margin-bottom:8px}
.tl-field{display:flex;flex-direction:column;gap:4px}
.tl-field label{font-size:11.5px;font-weight:600;color:#1e40af}
.tl-field label .req{color:#ef4444}
.tl-field input{height:32px;border:1px solid #fde68a;background:#fef9c3;border-radius:4px;padding:0 8px;font-size:12px;width:110px}
.tl-field input.blue{border-color:#93c5fd;background:#dbeafe}
.tl-line{position:relative;height:48px;margin:10px 0 6px}
.tl-line .bar{position:absolute;left:4%;right:4%;top:22px;height:3px;background:#f59e0b;border-radius:2px}
.tl-line .tick{position:absolute;width:2px;height:14px;background:#f59e0b;top:16px}
.tl-line .tick.t1{left:18%}.tl-line .tick.t2{left:50%}.tl-line .tick.t3{left:72%}.tl-line .tick.t4{left:88%}
.tl-mid{display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-top:8px}
.tl-mid .tl-field input{width:130px;background:#fff;border-color:#cbd5e1}

.form-row{display:flex;align-items:center;gap:12px;margin-bottom:11px;flex-wrap:wrap}
.form-row>label{min-width:150px;font-size:13px;font-weight:500;color:#334155}
.form-row>label .req{color:#ef4444}
.form-row input[type="text"],.form-row input[type="number"],.form-row select{
    height:34px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;font-size:13px;font-family:inherit;background:#fff;min-width:280px
}
.form-row input[type="color"]{width:42px;height:28px;border:1px solid #cbd5e1;border-radius:4px;padding:0;cursor:pointer}
.hint{font-size:11px;color:#ef4444;margin-left:162px;margin-top:-6px;margin-bottom:8px}
.toggle{position:relative;width:42px;height:22px;display:inline-block}
.toggle input{opacity:0;width:0;height:0}
.slider{position:absolute;cursor:pointer;inset:0;background:#cbd5e1;border-radius:22px;transition:.2s}
.slider:before{content:"";position:absolute;height:16px;width:16px;left:3px;bottom:3px;background:#fff;border-radius:50%;transition:.2s}
.toggle input:checked+.slider{background:#ef4444}
.toggle input:checked+.slider:before{transform:translateX(20px)}
.toggle-row{display:flex;align-items:center;gap:28px;flex-wrap:wrap}
.toggle-item{display:flex;align-items:center;gap:8px;font-size:13px}

.btn-row{display:flex;gap:12px;margin:18px 0}
.btn-box{width:72px;height:64px;border:none;border-radius:10px;color:#fff;cursor:pointer;font-family:inherit;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;font-size:12px;font-weight:600;text-decoration:none}
.btn-box i{font-size:18px}
.btn-green{background:#16a34a}.btn-green:hover{background:#15803d}
.btn-orange{background:#ea580c}.btn-orange:hover{background:#c2410c}

.alert{padding:10px 14px;border-radius:8px;margin-bottom:12px;font-size:13px}
.alert.success{background:#dcfce7;color:#166534}
.alert.error{background:#fee2e2;color:#991b1b}

.table-wrap{overflow:auto;border:1px solid var(--border);border-radius:6px}
table{width:100%;border-collapse:collapse;font-size:11.5px;min-width:1000px}
thead th{background:#3b6fd4;color:#fff;padding:9px 7px;text-align:left;font-weight:600;white-space:nowrap}
tbody td{padding:7px;border-bottom:1px solid #e8eef7;white-space:nowrap}
tbody tr:nth-child(odd){background:#eef4fc}
tbody tr:nth-child(even){background:#f5f7fa}
.color-box{display:inline-block;width:20px;height:16px;border-radius:3px;border:1px solid #cbd5e1;vertical-align:middle}
.btn-del{background:#dc2626;color:#fff;border:none;border-radius:3px;padding:2px 7px;font-size:10px;cursor:pointer;text-decoration:none}
.btn-edit{background:#1d4ed8;color:#fff;border:none;border-radius:3px;padding:2px 7px;font-size:10px;cursor:pointer;text-decoration:none;margin-left:3px}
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
<h1 class="page-title">Create Shifts</h1>

<?php if ($message): ?>
<div class="alert <?= $msgType ?>"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<form method="POST">
<input type="hidden" name="action" value="save">
<input type="hidden" name="id" value="<?= v($edit,'id') ?>">

<div class="timeline-box">
    <div class="tl-top">
        <div class="tl-field">
            <label>Check-In Start Time <span class="req">*</span></label>
            <input type="time" name="checkin_start" value="<?= v($edit,'checkin_start') ?>">
        </div>
        <div class="tl-field">
            <label>Check-In End Time <span class="req">*</span></label>
            <input type="time" name="checkin_end" value="<?= v($edit,'checkin_end') ?>">
        </div>
        <div class="tl-field">
            <label>Early Departure Grace Period (Allow Early)(hh:mm:ss) <span class="req">*</span></label>
            <input type="text" name="allow_early" value="<?= v($edit,'allow_early','00:00:00') ?>" placeholder="00:00:00" style="width:140px;background:#fff;border-color:#cbd5e1">
        </div>
    </div>
    <div class="tl-line">
        <div class="bar"></div>
        <div class="tick t1"></div><div class="tick t2"></div><div class="tick t3"></div><div class="tick t4"></div>
    </div>
    <div class="tl-mid">
        <div class="tl-field">
            <label>Shift Start time <span class="req">*</span></label>
            <input class="blue" type="time" name="shift_start" value="<?= v($edit,'shift_start') ?>">
        </div>
        <div class="tl-field">
            <label>Late Allow Grace Period (Allow Late)(hh:mm:ss) <span class="req">*</span></label>
            <input type="text" name="allow_late" value="<?= v($edit,'allow_late','00:00:00') ?>" placeholder="00:00:00" style="width:140px;background:#fff;border-color:#cbd5e1">
        </div>
        <div class="tl-field">
            <label>Check-Out Start time <span class="req">*</span></label>
            <input type="time" name="checkout_start" value="<?= v($edit,'checkout_start') ?>">
        </div>
        <div class="tl-field">
            <label>Shift End time <span class="req">*</span></label>
            <input class="blue" type="time" name="shift_end" value="<?= v($edit,'shift_end') ?>">
        </div>
        <div class="tl-field">
            <label>Check-Out End time <span class="req">*</span></label>
            <input type="time" name="checkout_end" value="<?= v($edit,'checkout_end') ?>">
        </div>
    </div>
</div>

<div class="form-row">
    <label>Shift Name <span class="req">*</span></label>
    <input type="text" name="shift_name" value="<?= v($edit,'shift_name') ?>" required>
</div>
<div class="form-row">
    <label>Short Name</label>
    <input type="text" name="short_name" value="<?= v($edit,'short_name') ?>" maxlength="3" style="min-width:120px">
</div>
<p class="hint">*Add only three characters</p>

<div class="form-row">
    <label>Shift Type <span class="req">*</span></label>
    <select name="shift_type">
        <option value="">-select-</option>
        <?php foreach ($shiftTypes as $t): ?>
        <option value="<?= $t ?>" <?= v($edit,'shift_type')===$t?'selected':'' ?>><?= $t ?></option>
        <?php endforeach; ?>
    </select>
</div>

<div class="form-row">
    <label>Is Active <span class="req">*</span></label>
    <label class="toggle"><input type="checkbox" name="is_active" value="1" <?= !$edit || !empty($edit['is_active'])?'checked':'' ?>><span class="slider"></span></label>
</div>

<div class="form-row">
    <label></label>
    <div class="toggle-row">
        <div class="toggle-item">Must Check-In <label class="toggle"><input type="checkbox" name="must_checkin" value="1" <?= ck($edit,'must_checkin') ?>><span class="slider"></span></label></div>
        <div class="toggle-item">Must Check-Out <label class="toggle"><input type="checkbox" name="must_checkout" value="1" <?= ck($edit,'must_checkout') ?>><span class="slider"></span></label></div>
    </div>
</div>

<div class="form-row">
    <label>Shift Category <span class="req">*</span></label>
    <select name="shift_category">
        <option value="">-select-</option>
        <?php foreach ($shiftCats as $c): ?>
        <option value="<?= $c ?>" <?= v($edit,'shift_category')===$c?'selected':'' ?>><?= $c ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="form-row">
    <label>Shift Color <span class="req">*</span></label>
    <input type="color" name="shift_color" value="<?= v($edit,'shift_color','#0000ff') ?>">
</div>
<div class="form-row">
    <label>Assign Break <span class="req">*</span></label>
    <select name="assign_break">
        <option value="">-select-</option>
        <?php foreach ($breaks as $b): ?>
        <option value="<?= $b ?>" <?= v($edit,'assign_break')===$b?'selected':'' ?>><?= $b ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="form-row">
    <label>OT Rate <span class="req">*</span></label>
    <select name="ot_rate">
        <option value="">-select-</option>
        <?php foreach ($otRates as $o): ?>
        <option value="<?= $o ?>" <?= v($edit,'ot_rate')===$o?'selected':'' ?>><?= $o ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="form-row">
    <label>Work Day Count <span class="req">*</span></label>
    <input type="number" step="0.01" name="workday_count" value="<?= v($edit,'workday_count','1') ?>">
</div>
<div class="form-row">
    <label>Day Pass</label>
    <label class="toggle"><input type="checkbox" name="day_pass" value="1" <?= ck($edit,'day_pass') ?>><span class="slider"></span></label>
</div>
<p class="hint">*Day time cross over shift</p>

<div class="btn-row">
    <button type="submit" class="btn-box btn-green"><i class="fas fa-save"></i> Save</button>
    <a href="create-shifts.php" class="btn-box btn-orange"><i class="fas fa-file"></i> New</a>
</div>
</form>

<div class="table-wrap">
<table>
<thead>
<tr>
<th>ShiftID</th><th>Shift Name</th><th>BeginIn Time</th><th>Shift Start Time</th><th>Shift EndingIn</th>
<th>BeginOut Time</th><th>Shift End Time</th><th>Shift EndingOut</th><th>Is Active</th><th>Color</th><th>Short Name</th><th>Actions</th>
</tr>
</thead>
<tbody>
<?php if (empty($rows)): ?>
<tr><td colspan="12" style="text-align:center;padding:20px;color:#94a3b8">No shifts yet.</td></tr>
<?php else: foreach ($rows as $r): ?>
<tr>
<td><?= (int)$r['id'] ?></td>
<td><?= htmlspecialchars($r['shift_name'] ?? '') ?></td>
<td><?= fmt_t($r['checkin_start'] ?? ($r['start_time'] ?? null)) ?></td>
<td><?= fmt_t($r['shift_start'] ?? ($r['start_time'] ?? null)) ?></td>
<td><?= fmt_t($r['checkin_end'] ?? null) ?></td>
<td><?= fmt_t($r['checkout_start'] ?? null) ?></td>
<td><?= fmt_t($r['shift_end'] ?? ($r['end_time'] ?? null)) ?></td>
<td><?= fmt_t($r['checkout_end'] ?? null) ?></td>
<td><?= !empty($r['is_active'])?'Yes':'No' ?></td>
<td><span class="color-box" style="background:<?= htmlspecialchars(($r['shift_color'] ?? '') ?: '#ccc') ?>"></span></td>
<td><?= htmlspecialchars($r['short_name'] ?? '') ?></td>
<td>
<a class="btn-del" href="?delete=<?= (int)$r['id'] ?>" onclick="return confirm('Delete?')">Delete</a>
<a class="btn-edit" href="?edit=<?= (int)$r['id'] ?>">Edit</a>
</td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>
</main>
</body>
</html>
