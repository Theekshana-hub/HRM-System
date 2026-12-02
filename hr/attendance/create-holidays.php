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

$conn->query("CREATE TABLE IF NOT EXISTS holidays (
    id INT AUTO_INCREMENT PRIMARY KEY,
    holiday_name VARCHAR(150) NOT NULL,
    allow_early VARCHAR(20) DEFAULT '00:00:00',
    must_checkin TINYINT(1) DEFAULT 0,
    day_pass TINYINT(1) DEFAULT 0,
    begin_in_time TIME DEFAULT NULL,
    holiday_end_time TIME DEFAULT NULL,
    must_checkout TINYINT(1) DEFAULT 0,
    ot_rate VARCHAR(20) DEFAULT NULL,
    holiday_start_time TIME DEFAULT NULL,
    ending_out TIME DEFAULT NULL,
    shift_type VARCHAR(50) DEFAULT NULL,
    workday_count DECIMAL(6,2) DEFAULT 0,
    allow_late VARCHAR(20) DEFAULT '00:00:00',
    is_active TINYINT(1) DEFAULT 1,
    holiday_type VARCHAR(50) DEFAULT NULL,
    is_paid TINYINT(1) DEFAULT 0,
    ending_in TIME DEFAULT NULL,
    assign_break VARCHAR(50) DEFAULT NULL,
    holiday_category VARCHAR(50) DEFAULT NULL,
    description VARCHAR(255) DEFAULT NULL,
    begin_out TIME DEFAULT NULL,
    shift_category VARCHAR(50) DEFAULT NULL,
    holiday_color VARCHAR(20) DEFAULT '#000000',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Seed sample holidays if empty
$cnt = $conn->query("SELECT COUNT(*) AS c FROM holidays");
$c = $cnt ? (int)$cnt->fetch_assoc()['c'] : 0;
if ($c === 0) {
    $samples = [
        ['Poya Day', '#ffff00'],
        ['National Day', '#ff0000'],
        ['Day Prior to Sinhala and Tamil New Year', '#ff0000'],
        ['Sinhala and Tamil New Year', '#ff0000'],
        ['May Day', '#ff0000'],
        ['Day Following Vesak Full Moon Poya Day', '#ff0000'],
        ['Ramazan Festival', '#ff0000'],
        ['Holy Prophet Birthday', '#ff0000'],
        ['Christmas Day', '#ff0000'],
        ['Maha Sivarathri Day', '#ff0000'],
        ['Good Friday', '#ff0000'],
        ['Hadji Festival', '#ff0000'],
        ['Deepavali Festival', '#ff0000'],
        ['Company Holiday', '#0000ff'],
    ];
    $st = $conn->prepare("INSERT INTO holidays (holiday_name, begin_in_time, holiday_start_time, ending_in, begin_out, holiday_end_time, ending_out, is_active, holiday_color, workday_count, is_paid) VALUES (?,?,?,?,?,?,?,1,?,1,1)");
    foreach ($samples as $s) {
        $bi = '00:00:00'; $hs = '00:00:00'; $ei = '00:00:00';
        $bo = '23:59:00'; $he = '23:59:00'; $eo = '23:59:00';
        $st->bind_param("ssssssss", $s[0], $bi, $hs, $ei, $bo, $he, $eo, $s[1]);
        $st->execute();
    }
    $st->close();
}

$message = '';
$msgType = '';
$edit = null;

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $conn->query("DELETE FROM holidays WHERE id=$id");
    header('Location: create-holidays.php?msg=deleted');
    exit;
}

if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    $r = $conn->query("SELECT * FROM holidays WHERE id=$id");
    if ($r && $r->num_rows) $edit = $r->fetch_assoc();
}

if (isset($_GET['msg']) && $_GET['msg'] === 'deleted') {
    $message = 'Holiday deleted.';
    $msgType = 'success';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $fields = [
        'holiday_name' => trim($_POST['holiday_name'] ?? ''),
        'allow_early' => trim($_POST['allow_early'] ?? '00:00:00'),
        'must_checkin' => isset($_POST['must_checkin']) ? 1 : 0,
        'day_pass' => isset($_POST['day_pass']) ? 1 : 0,
        'begin_in_time' => $_POST['begin_in_time'] ?: null,
        'holiday_end_time' => $_POST['holiday_end_time'] ?: null,
        'must_checkout' => isset($_POST['must_checkout']) ? 1 : 0,
        'ot_rate' => trim($_POST['ot_rate'] ?? ''),
        'holiday_start_time' => $_POST['holiday_start_time'] ?: null,
        'ending_out' => $_POST['ending_out'] ?: null,
        'shift_type' => trim($_POST['shift_type'] ?? ''),
        'workday_count' => (float)($_POST['workday_count'] ?? 0),
        'allow_late' => trim($_POST['allow_late'] ?? '00:00:00'),
        'is_active' => isset($_POST['is_active']) ? 1 : 0,
        'holiday_type' => trim($_POST['holiday_type'] ?? ''),
        'is_paid' => isset($_POST['is_paid']) ? 1 : 0,
        'ending_in' => $_POST['ending_in'] ?: null,
        'assign_break' => trim($_POST['assign_break'] ?? ''),
        'holiday_category' => trim($_POST['holiday_category'] ?? ''),
        'description' => trim($_POST['description'] ?? ''),
        'begin_out' => $_POST['begin_out'] ?: null,
        'shift_category' => trim($_POST['shift_category'] ?? ''),
        'holiday_color' => trim($_POST['holiday_color'] ?? '#000000'),
    ];
    $id = (int)($_POST['id'] ?? 0);

    if ($fields['holiday_name'] === '') {
        $message = 'Holiday Name is required.';
        $msgType = 'error';
    } else {
        if ($id > 0) {
            $st = $conn->prepare("UPDATE holidays SET holiday_name=?, allow_early=?, must_checkin=?, day_pass=?, begin_in_time=?, holiday_end_time=?, must_checkout=?, ot_rate=?, holiday_start_time=?, ending_out=?, shift_type=?, workday_count=?, allow_late=?, is_active=?, holiday_type=?, is_paid=?, ending_in=?, assign_break=?, holiday_category=?, description=?, begin_out=?, shift_category=?, holiday_color=? WHERE id=?");
            $st->bind_param(
                "ssiisssssssdssissssssssi",
                $fields['holiday_name'], $fields['allow_early'], $fields['must_checkin'], $fields['day_pass'],
                $fields['begin_in_time'], $fields['holiday_end_time'], $fields['must_checkout'], $fields['ot_rate'],
                $fields['holiday_start_time'], $fields['ending_out'], $fields['shift_type'], $fields['workday_count'],
                $fields['allow_late'], $fields['is_active'], $fields['holiday_type'], $fields['is_paid'],
                $fields['ending_in'], $fields['assign_break'], $fields['holiday_category'], $fields['description'],
                $fields['begin_out'], $fields['shift_category'], $fields['holiday_color'], $id
            );
            $st->execute();
            $st->close();
            $message = 'Holiday updated.';
        } else {
            $st = $conn->prepare("INSERT INTO holidays (holiday_name, allow_early, must_checkin, day_pass, begin_in_time, holiday_end_time, must_checkout, ot_rate, holiday_start_time, ending_out, shift_type, workday_count, allow_late, is_active, holiday_type, is_paid, ending_in, assign_break, holiday_category, description, begin_out, shift_category, holiday_color) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $st->bind_param(
                "ssiisssssssdssissssssss",
                $fields['holiday_name'], $fields['allow_early'], $fields['must_checkin'], $fields['day_pass'],
                $fields['begin_in_time'], $fields['holiday_end_time'], $fields['must_checkout'], $fields['ot_rate'],
                $fields['holiday_start_time'], $fields['ending_out'], $fields['shift_type'], $fields['workday_count'],
                $fields['allow_late'], $fields['is_active'], $fields['holiday_type'], $fields['is_paid'],
                $fields['ending_in'], $fields['assign_break'], $fields['holiday_category'], $fields['description'],
                $fields['begin_out'], $fields['shift_category'], $fields['holiday_color']
            );
            $st->execute();
            $st->close();
            $message = 'Holiday saved.';
        }
        $msgType = 'success';
        $edit = null;
    }
}

function v($arr, $key, $default = '') {
    if (!$arr) return $default;
    return isset($arr[$key]) && $arr[$key] !== null && $arr[$key] !== '' ? htmlspecialchars($arr[$key]) : $default;
}
function checked($arr, $key) {
    if (!$arr) return '';
    return !empty($arr[$key]) ? 'checked' : '';
}
function fmt_time($t) {
    if (!$t || $t === '00:00:00') return '12:00 AM';
    $ts = strtotime('1970-01-01 ' . $t);
    return $ts ? date('g:i A', $ts) : $t;
}

$rows = [];
$r = $conn->query("SELECT * FROM holidays ORDER BY id ASC");
if ($r) while ($row = $r->fetch_assoc()) $rows[] = $row;

$otRates = ['1.0', '1.5', '2.0', '2.5', '3.0'];
$shiftTypes = ['General', 'Holiday', 'Roster', 'Flexible'];
$holidayTypes = ['Public', 'Company', 'Religious', 'Optional'];
$holidayCats = ['National', 'Religious', 'Company', 'Other'];
$assignBreaks = ['None', 'Short Break', 'Lunch Break'];
$shiftCats = ['Day', 'Night', 'Rotating'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Create Holidays | SMART HRIS™</title>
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
.container{max-width:1100px;margin:0 auto;padding:20px 18px 50px}
.page-title{font-size:18px;font-weight:600;margin-bottom:18px;color:#1e293b;padding-bottom:10px;border-bottom:1px solid var(--border)}

.grid{display:grid;grid-template-columns:repeat(4,1fr);gap:14px 18px;align-items:end}
.field label{display:block;font-size:12.5px;font-weight:500;color:#334155;margin-bottom:5px}
.field label .req{color:#ef4444}
.field input[type="text"],.field input[type="time"],.field input[type="number"],.field select{
    width:100%;height:34px;border:1px solid #cbd5e1;border-radius:6px;padding:0 10px;font-size:13px;font-family:inherit;background:#fff
}
.field input[type="color"]{width:42px;height:28px;border:1px solid #cbd5e1;border-radius:4px;padding:0;cursor:pointer}

/* toggle switch */
.toggle{position:relative;width:42px;height:22px;display:inline-block}
.toggle input{opacity:0;width:0;height:0}
.slider{position:absolute;cursor:pointer;inset:0;background:#cbd5e1;border-radius:22px;transition:.2s}
.slider:before{content:"";position:absolute;height:16px;width:16px;left:3px;bottom:3px;background:#fff;border-radius:50%;transition:.2s}
.toggle input:checked+.slider{background:#ef4444}
.toggle input:checked+.slider:before{transform:translateX(20px)}
.toggle-wrap{display:flex;align-items:center;height:34px}

.btn-row{display:flex;gap:12px;margin:20px 0 16px}
.btn-box{width:72px;height:64px;border:none;border-radius:10px;color:#fff;cursor:pointer;font-family:inherit;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;font-size:12px;font-weight:600;text-decoration:none}
.btn-box i{font-size:18px}
.btn-green{background:#16a34a}.btn-green:hover{background:#15803d}
.btn-orange{background:#ea580c}.btn-orange:hover{background:#c2410c}

.alert{padding:10px 14px;border-radius:8px;margin-bottom:12px;font-size:13px}
.alert.success{background:#dcfce7;color:#166534}
.alert.error{background:#fee2e2;color:#991b1b}

.table-wrap{overflow:auto;border:1px solid var(--border);border-radius:6px}
table{width:100%;border-collapse:collapse;font-size:12px;min-width:900px}
thead th{background:#3b6fd4;color:#fff;padding:10px 8px;text-align:left;font-weight:600;white-space:nowrap}
tbody td{padding:8px;border-bottom:1px solid #e8eef7;white-space:nowrap}
tbody tr:nth-child(odd){background:#eef4fc}
tbody tr:nth-child(even){background:#f5f7fa}
.color-box{display:inline-block;width:22px;height:18px;border-radius:3px;border:1px solid #cbd5e1;vertical-align:middle}
.btn-del{background:#dc2626;color:#fff;border:none;border-radius:4px;padding:3px 8px;font-size:11px;cursor:pointer;text-decoration:none}
.btn-edit{background:#1d4ed8;color:#fff;border:none;border-radius:4px;padding:3px 8px;font-size:11px;cursor:pointer;text-decoration:none;margin-left:4px}
@media(max-width:900px){.grid{grid-template-columns:1fr 1fr}.search-nav,.welcome{display:none}}
@media(max-width:560px){.grid{grid-template-columns:1fr}}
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
<h1 class="page-title">Create Holidays</h1>

<?php if ($message): ?>
<div class="alert <?= $msgType ?>"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<form method="POST">
<input type="hidden" name="action" value="save">
<input type="hidden" name="id" value="<?= v($edit, 'id') ?>">

<div class="grid">
    <div class="field">
        <label>Holiday Name <span class="req">*</span></label>
        <input type="text" name="holiday_name" value="<?= v($edit, 'holiday_name') ?>" required>
    </div>
    <div class="field">
        <label>Allow Early <small>(hh:mm:ss)</small> <span class="req">*</span></label>
        <input type="text" name="allow_early" value="<?= v($edit, 'allow_early', '00:00:00') ?>" placeholder="00:00:00">
    </div>
    <div class="field">
        <label>Must CheckIN</label>
        <div class="toggle-wrap"><label class="toggle"><input type="checkbox" name="must_checkin" value="1" <?= checked($edit, 'must_checkin') ?>><span class="slider"></span></label></div>
    </div>
    <div class="field">
        <label>Day Pass</label>
        <div class="toggle-wrap"><label class="toggle"><input type="checkbox" name="day_pass" value="1" <?= checked($edit, 'day_pass') ?>><span class="slider"></span></label></div>
    </div>

    <div class="field">
        <label>Begin In Time <span class="req">*</span></label>
        <input type="time" name="begin_in_time" value="<?= v($edit, 'begin_in_time') ?>">
    </div>
    <div class="field">
        <label>Holiday End Time <span class="req">*</span></label>
        <input type="time" name="holiday_end_time" value="<?= v($edit, 'holiday_end_time') ?>">
    </div>
    <div class="field">
        <label>Must CheckOUT</label>
        <div class="toggle-wrap"><label class="toggle"><input type="checkbox" name="must_checkout" value="1" <?= checked($edit, 'must_checkout') ?>><span class="slider"></span></label></div>
    </div>
    <div class="field">
        <label>OT Rate <span class="req">*</span></label>
        <select name="ot_rate">
            <option value="">-select-</option>
            <?php foreach ($otRates as $o): ?>
            <option value="<?= $o ?>" <?= v($edit, 'ot_rate') === $o ? 'selected' : '' ?>><?= $o ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="field">
        <label>Holiday Start Time <span class="req">*</span></label>
        <input type="time" name="holiday_start_time" value="<?= v($edit, 'holiday_start_time') ?>">
    </div>
    <div class="field">
        <label>Ending Out <span class="req">*</span></label>
        <input type="time" name="ending_out" value="<?= v($edit, 'ending_out') ?>">
    </div>
    <div class="field">
        <label>Shift Type <span class="req">*</span></label>
        <select name="shift_type">
            <option value="">-select-</option>
            <?php foreach ($shiftTypes as $s): ?>
            <option value="<?= $s ?>" <?= v($edit, 'shift_type') === $s ? 'selected' : '' ?>><?= $s ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label>WorkDay Count <span class="req">*</span></label>
        <input type="number" step="0.01" name="workday_count" value="<?= v($edit, 'workday_count', '1') ?>">
    </div>

    <div class="field">
        <label>Allow Late <small>(hh:mm:ss)</small> <span class="req">*</span></label>
        <input type="text" name="allow_late" value="<?= v($edit, 'allow_late', '00:00:00') ?>" placeholder="00:00:00">
    </div>
    <div class="field">
        <label>Is Active Holiday <span class="req">*</span></label>
        <div class="toggle-wrap"><label class="toggle"><input type="checkbox" name="is_active" value="1" <?= !$edit || !empty($edit['is_active']) ? 'checked' : '' ?>><span class="slider"></span></label></div>
    </div>
    <div class="field">
        <label>Holiday Type <span class="req">*</span></label>
        <select name="holiday_type">
            <option value="">-select-</option>
            <?php foreach ($holidayTypes as $h): ?>
            <option value="<?= $h ?>" <?= v($edit, 'holiday_type') === $h ? 'selected' : '' ?>><?= $h ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label>Is Paid Holiday</label>
        <div class="toggle-wrap"><label class="toggle"><input type="checkbox" name="is_paid" value="1" <?= checked($edit, 'is_paid') ?>><span class="slider"></span></label></div>
    </div>

    <div class="field">
        <label>Ending In <span class="req">*</span></label>
        <input type="time" name="ending_in" value="<?= v($edit, 'ending_in') ?>">
    </div>
    <div class="field">
        <label>Assign Break <span class="req">*</span></label>
        <select name="assign_break">
            <option value="">-select-</option>
            <?php foreach ($assignBreaks as $b): ?>
            <option value="<?= $b ?>" <?= v($edit, 'assign_break') === $b ? 'selected' : '' ?>><?= $b ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label>Holiday Category <span class="req">*</span></label>
        <select name="holiday_category">
            <option value="">-select-</option>
            <?php foreach ($holidayCats as $hc): ?>
            <option value="<?= $hc ?>" <?= v($edit, 'holiday_category') === $hc ? 'selected' : '' ?>><?= $hc ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label>Description</label>
        <input type="text" name="description" value="<?= v($edit, 'description') ?>">
    </div>

    <div class="field">
        <label>Begin Out <span class="req">*</span></label>
        <input type="time" name="begin_out" value="<?= v($edit, 'begin_out') ?>">
    </div>
    <div class="field">
        <label>Shift Category <span class="req">*</span></label>
        <select name="shift_category">
            <option value="">-select-</option>
            <?php foreach ($shiftCats as $sc): ?>
            <option value="<?= $sc ?>" <?= v($edit, 'shift_category') === $sc ? 'selected' : '' ?>><?= $sc ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field"></div>
    <div class="field">
        <label>Holiday Color <span class="req">*</span></label>
        <input type="color" name="holiday_color" value="<?= v($edit, 'holiday_color', '#000000') ?>">
    </div>
</div>

<div class="btn-row">
    <button type="submit" class="btn-box btn-green"><i class="fas fa-save"></i> Save</button>
    <a href="create-holidays.php" class="btn-box btn-orange"><i class="fas fa-file"></i> New</a>
</div>
</form>

<div class="table-wrap">
<table>
<thead>
<tr>
    <th>Shift Name</th>
    <th>BeginIn Time</th>
    <th>Shift Start Time</th>
    <th>Shift EndingIn</th>
    <th>BeginOut Time</th>
    <th>Shift End Time</th>
    <th>Shift EndingOut</th>
    <th>IsActive</th>
    <th>Color</th>
    <th>Actions</th>
</tr>
</thead>
<tbody>
<?php if (empty($rows)): ?>
<tr><td colspan="10" style="text-align:center;padding:20px;color:#94a3b8">No holidays yet.</td></tr>
<?php else: foreach ($rows as $r): ?>
<tr>
    <td><?= htmlspecialchars($r['holiday_name']) ?></td>
    <td><?= fmt_time($r['begin_in_time']) ?></td>
    <td><?= fmt_time($r['holiday_start_time']) ?></td>
    <td><?= fmt_time($r['ending_in']) ?></td>
    <td><?= fmt_time($r['begin_out']) ?></td>
    <td><?= fmt_time($r['holiday_end_time']) ?></td>
    <td><?= fmt_time($r['ending_out']) ?></td>
    <td><?= !empty($r['is_active']) ? 'Yes' : 'No' ?></td>
    <td><span class="color-box" style="background:<?= htmlspecialchars($r['holiday_color'] ?: '#ccc') ?>"></span></td>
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
