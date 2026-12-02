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

$conn->query("CREATE TABLE IF NOT EXISTS breaks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    break_name VARCHAR(100) NOT NULL,
    break_start TIME DEFAULT NULL,
    break_end TIME DEFAULT NULL,
    duration_time VARCHAR(20) DEFAULT '00:00:00',
    check_break TINYINT(1) DEFAULT 0,
    fix_duration TINYINT(1) DEFAULT 0,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Seed Lunch if empty
$cnt = $conn->query("SELECT COUNT(*) AS c FROM breaks");
$c = $cnt ? (int)$cnt->fetch_assoc()['c'] : 0;
if ($c === 0) {
    $conn->query("INSERT INTO breaks (break_name, break_start, break_end, duration_time, check_break, fix_duration, is_active)
        VALUES ('Lunch', '12:00:00', '14:00:00', '00:00:00', 0, 0, 0)");
}

$message = '';
$msgType = '';
$edit = null;

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $conn->query("DELETE FROM breaks WHERE id=$id");
    header('Location: create-breaks.php?msg=deleted');
    exit;
}
if (isset($_GET['msg']) && $_GET['msg'] === 'deleted') {
    $message = 'Break deleted.';
    $msgType = 'success';
}
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $r = $conn->query("SELECT * FROM breaks WHERE id=".(int)$_GET['edit']);
    if ($r && $r->num_rows) $edit = $r->fetch_assoc();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['break_name'] ?? '');
    $start = $_POST['break_start'] ?: null;
    $end = $_POST['break_end'] ?: null;
    $duration = trim($_POST['duration_time'] ?? '00:00:00');
    $check_break = isset($_POST['check_break']) ? 1 : 0;
    $fix_duration = isset($_POST['fix_duration']) ? 1 : 0;
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($name === '') {
        $message = 'Break Name is required.';
        $msgType = 'error';
    } else {
        if ($id > 0) {
            $st = $conn->prepare("UPDATE breaks SET break_name=?, break_start=?, break_end=?, duration_time=?, check_break=?, fix_duration=?, is_active=? WHERE id=?");
            $st->bind_param("ssssiiii", $name, $start, $end, $duration, $check_break, $fix_duration, $is_active, $id);
            $st->execute();
            $st->close();
            $message = 'Break updated.';
        } else {
            $st = $conn->prepare("INSERT INTO breaks (break_name, break_start, break_end, duration_time, check_break, fix_duration, is_active) VALUES (?,?,?,?,?,?,?)");
            $st->bind_param("ssssiii", $name, $start, $end, $duration, $check_break, $fix_duration, $is_active);
            $st->execute();
            $st->close();
            $message = 'Break saved.';
        }
        $msgType = 'success';
        $edit = null;
    }
}

function v($a, $k, $d = '') {
    return $a && isset($a[$k]) && $a[$k] !== null && $a[$k] !== '' ? htmlspecialchars($a[$k]) : $d;
}
function ck($a, $k) {
    return $a && !empty($a[$k]) ? 'checked' : '';
}
function fmt_t($t) {
    if (!$t) return '';
    $ts = strtotime('1970-01-01 ' . $t);
    return $ts ? date('h:i A', $ts) : $t;
}

$rows = [];
$r = $conn->query("SELECT * FROM breaks ORDER BY id ASC");
if ($r) while ($row = $r->fetch_assoc()) $rows[] = $row;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Create Breaks | SMART HRIS™</title>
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

.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px 40px;align-items:center;max-width:780px}
.field{display:flex;align-items:center;gap:12px}
.field label{font-size:13px;font-weight:500;color:#334155;min-width:130px}
.field label .req{color:#ef4444}
.field input[type="text"],.field input[type="time"]{
    height:34px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;font-size:13px;font-family:inherit;background:#fff;min-width:160px
}

.toggle{position:relative;width:42px;height:22px;display:inline-block}
.toggle input{opacity:0;width:0;height:0}
.slider{position:absolute;cursor:pointer;inset:0;background:#cbd5e1;border-radius:22px;transition:.2s}
.slider:before{content:"";position:absolute;height:16px;width:16px;left:3px;bottom:3px;background:#fff;border-radius:50%;transition:.2s}
.toggle input:checked+.slider{background:#ef4444}
.toggle input:checked+.slider:before{transform:translateX(20px)}

.btn-row{display:flex;gap:12px;margin:22px 0 18px}
.btn-box{
    width:72px;height:64px;border:none;border-radius:10px;color:#fff;cursor:pointer;font-family:inherit;
    display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;font-size:12px;font-weight:600;text-decoration:none
}
.btn-box i{font-size:18px}
.btn-blue{background:#2563eb}.btn-blue:hover{background:#1d4ed8}
.btn-orange{background:#ea580c}.btn-orange:hover{background:#c2410c}

.alert{padding:10px 14px;border-radius:8px;margin-bottom:12px;font-size:13px}
.alert.success{background:#dcfce7;color:#166534}
.alert.error{background:#fee2e2;color:#991b1b}

.table-wrap{border:1px solid var(--border);border-radius:6px;overflow:auto;max-width:900px}
table{width:100%;border-collapse:collapse;font-size:13px;min-width:700px}
thead th{background:#3b6fd4;color:#fff;padding:11px 12px;text-align:left;font-weight:600}
tbody td{padding:10px 12px;border-bottom:1px solid #e8eef7}
tbody tr:nth-child(odd){background:#eef4fc}
tbody tr:nth-child(even){background:#f5f7fa}
.btn-del{background:#b91c1c;color:#fff;border:none;border-radius:4px;padding:3px 10px;font-size:11px;cursor:pointer;text-decoration:none}
.btn-edit{background:#1d4ed8;color:#fff;border:none;border-radius:4px;padding:3px 10px;font-size:11px;cursor:pointer;text-decoration:none;margin-left:4px}
@media(max-width:700px){.grid{grid-template-columns:1fr}.search-nav,.welcome{display:none}}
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
<h1 class="page-title">Create Breaks</h1>

<?php if ($message): ?>
<div class="alert <?= $msgType ?>"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<form method="POST">
<input type="hidden" name="action" value="save">
<input type="hidden" name="id" value="<?= v($edit, 'id') ?>">

<div class="grid">
    <div class="field">
        <label>Break Name <span class="req">*</span></label>
        <input type="text" name="break_name" value="<?= v($edit, 'break_name') ?>" required>
    </div>
    <div class="field">
        <label>Duration Time <small>(hh:mm:ss)</small></label>
        <input type="text" name="duration_time" value="<?= v($edit, 'duration_time', '00:00:00') ?>" placeholder="00:00:00">
    </div>

    <div class="field">
        <label>Break Start Time <span class="req">*</span></label>
        <input type="time" name="break_start" value="<?= v($edit, 'break_start') ?>">
    </div>
    <div class="field">
        <label>Fix Duration</label>
        <label class="toggle"><input type="checkbox" name="fix_duration" value="1" <?= ck($edit, 'fix_duration') ?>><span class="slider"></span></label>
    </div>

    <div class="field">
        <label>Break End Time <span class="req">*</span></label>
        <input type="time" name="break_end" value="<?= v($edit, 'break_end') ?>">
    </div>
    <div class="field">
        <label>Is Active <span class="req">*</span></label>
        <label class="toggle"><input type="checkbox" name="is_active" value="1" <?= !$edit || !empty($edit['is_active']) ? 'checked' : '' ?>><span class="slider"></span></label>
    </div>

    <div class="field">
        <label>Check Break</label>
        <label class="toggle"><input type="checkbox" name="check_break" value="1" <?= ck($edit, 'check_break') ?>><span class="slider"></span></label>
    </div>
    <div></div>
</div>

<div class="btn-row">
    <button type="submit" class="btn-box btn-blue"><i class="fas fa-save"></i> Save</button>
    <a href="create-breaks.php" class="btn-box btn-orange"><i class="fas fa-file"></i> New</a>
</div>
</form>

<div class="table-wrap">
<table>
<thead>
<tr>
    <th>Break Name</th>
    <th>Break InTime</th>
    <th>Break OutTime</th>
    <th>IsCheck Break</th>
    <th>IsFix Duration</th>
    <th>Duration Time</th>
    <th>Is Active</th>
    <th>Actions</th>
</tr>
</thead>
<tbody>
<?php if (empty($rows)): ?>
<tr><td colspan="8" style="text-align:center;padding:20px;color:#94a3b8">No breaks yet.</td></tr>
<?php else: foreach ($rows as $r): ?>
<tr>
    <td><?= htmlspecialchars($r['break_name'] ?? '') ?></td>
    <td><?= fmt_t($r['break_start'] ?? null) ?></td>
    <td><?= fmt_t($r['break_end'] ?? null) ?></td>
    <td><?= !empty($r['check_break']) ? 'Yes' : 'No' ?></td>
    <td><?= !empty($r['fix_duration']) ? 'Yes' : 'No' ?></td>
    <td><?= htmlspecialchars($r['duration_time'] ?? '00:00:00') ?></td>
    <td><?= !empty($r['is_active']) ? 'Yes' : 'No' ?></td>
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
