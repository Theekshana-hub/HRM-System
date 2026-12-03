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

$conn->query("CREATE TABLE IF NOT EXISTS roster (
    id INT AUTO_INCREMENT PRIMARY KEY,
    assign_type VARCHAR(20) DEFAULT 'employee',
    emp_no VARCHAR(50) DEFAULT NULL,
    emp_name VARCHAR(150) DEFAULT NULL,
    group_name VARCHAR(100) DEFAULT NULL,
    roster_date DATE NOT NULL,
    shift_name VARCHAR(150) DEFAULT NULL,
    year INT DEFAULT NULL,
    month INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_roster (assign_type, emp_no, group_name, roster_date),
    INDEX(emp_no), INDEX(roster_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$conn->query("CREATE TABLE IF NOT EXISTS roster_presets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    preset_name VARCHAR(100) NOT NULL UNIQUE,
    pattern_json TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Seed default preset
$pc = $conn->query("SELECT COUNT(*) AS c FROM roster_presets");
if ($pc && (int)$pc->fetch_assoc()['c'] === 0) {
    $default = [
        'monday' => ['General Shift', '', '', ''],
        'tuesday' => ['General Shift', '', '', ''],
        'wednesday' => ['General Shift', '', '', ''],
        'thursday' => ['General Shift', '', '', ''],
        'friday' => ['General Shift', '', '', ''],
        'saturday' => ['', '', '', ''],
        'sunday' => ['', '', '', ''],
    ];
    $json = json_encode($default);
    $st = $conn->prepare("INSERT INTO roster_presets (preset_name, pattern_json) VALUES ('General', ?)");
    $st->bind_param("s", $json);
    $st->execute();
    $st->close();
}

// Employees
$employees = [];
$er = @$conn->query("SELECT emp_no, full_name, name_with_initials, first_name, last_name FROM employees ORDER BY emp_no LIMIT 2000");
if ($er) while ($e = $er->fetch_assoc()) {
    $name = $e['full_name'] ?: $e['name_with_initials'] ?: trim(($e['first_name'] ?? '') . ' ' . ($e['last_name'] ?? ''));
    $employees[] = $e['emp_no'] . ' | ' . ($name ?: $e['emp_no']);
}

// Groups
$groups = [];
$gr = @$conn->query("SELECT group_name FROM attendance_groups ORDER BY group_name");
if ($gr) while ($g = $gr->fetch_assoc()) $groups[] = $g['group_name'];
if (empty($groups)) $groups = ['All', 'General Shift', 'Evening Shift', 'WFH'];

// Shifts
$shifts = [];
$sr = @$conn->query("SELECT shift_name FROM shifts ORDER BY shift_name");
if ($sr) while ($s = $sr->fetch_assoc()) $shifts[] = $s['shift_name'];
if (empty($shifts)) {
    $shifts = ['General Shift', 'Evening Shift', 'Work from home', 'Off day', 'Morning Half Day Shift', 'Evening Half Day Shift'];
}

// Presets
$presets = [];
$pr = $conn->query("SELECT id, preset_name, pattern_json FROM roster_presets ORDER BY preset_name");
if ($pr) while ($p = $pr->fetch_assoc()) $presets[] = $p;

$weekDays = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
$weekLabels = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

$message = '';
$msgType = '';
$loadedPattern = null;

// Load preset into form (ADD)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'load_preset') {
    $pid = (int)($_POST['preset_id'] ?? 0);
    foreach ($presets as $p) {
        if ((int)$p['id'] === $pid) {
            $loadedPattern = json_decode($p['pattern_json'], true);
            $message = 'Preset "' . $p['preset_name'] . '" loaded. Fill employee/dates and Save.';
            $msgType = 'success';
            break;
        }
    }
}

// Save preset
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_preset') {
    $pname = trim($_POST['preset_name'] ?? '');
    if ($pname === '') {
        $message = 'Preset Name is required.';
        $msgType = 'error';
    } else {
        $pattern = [];
        foreach ($weekDays as $wd) {
            $pattern[$wd] = [];
            for ($i = 0; $i < 4; $i++) {
                $pattern[$wd][] = trim($_POST['shift'][$wd][$i] ?? '');
            }
        }
        $json = json_encode($pattern);
        $st = $conn->prepare("INSERT INTO roster_presets (preset_name, pattern_json) VALUES (?,?) ON DUPLICATE KEY UPDATE pattern_json=VALUES(pattern_json)");
        $st->bind_param("ss", $pname, $json);
        $st->execute();
        $st->close();
        $message = 'Preset saved.';
        $msgType = 'success';
        // refresh presets
        $presets = [];
        $pr = $conn->query("SELECT id, preset_name, pattern_json FROM roster_presets ORDER BY preset_name");
        if ($pr) while ($p = $pr->fetch_assoc()) $presets[] = $p;
    }
}

// Save roster by weekday pattern
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $type = ($_POST['assign_type'] ?? 'employee') === 'group' ? 'group' : 'employee';
    $target = trim($_POST['target_name'] ?? '');
    $from = $_POST['from_date'] ?? '';
    $to = $_POST['to_date'] ?? '';
    $clear = isset($_POST['clear_existing']);

    $emp_no = null; $emp_name = null; $group_name = null;
    if ($type === 'group') {
        $group_name = $target;
    } else {
        $emp_no = $target;
        $emp_name = $target;
        if (preg_match('/^(\S+)\s*\|\s*(.+)$/', $target, $m)) {
            $emp_no = $m[1];
            $emp_name = trim($m[2]);
        }
    }

    if ($target === '' || $from === '' || $to === '') {
        $message = 'Employee/Group, From Date and To Date are required.';
        $msgType = 'error';
    } else {
        // Build weekday => first non-empty shift (primary pattern)
        $dayShift = [];
        foreach ($weekDays as $idx => $wd) {
            $chosen = '';
            for ($i = 0; $i < 4; $i++) {
                $v = trim($_POST['shift'][$wd][$i] ?? '');
                if ($v !== '') { $chosen = $v; break; }
            }
            // PHP date N: 1=Mon ... 7=Sun
            $dayShift[$idx + 1] = $chosen;
        }

        if ($clear) {
            if ($type === 'group') {
                $st = $conn->prepare("DELETE FROM roster WHERE assign_type='group' AND group_name=? AND roster_date BETWEEN ? AND ?");
                $st->bind_param("sss", $group_name, $from, $to);
            } else {
                $st = $conn->prepare("DELETE FROM roster WHERE assign_type='employee' AND emp_no=? AND roster_date BETWEEN ? AND ?");
                $st->bind_param("sss", $emp_no, $from, $to);
            }
            $st->execute();
            $st->close();
        }

        $st = $conn->prepare("INSERT INTO roster (assign_type, emp_no, emp_name, group_name, roster_date, shift_name, year, month)
            VALUES (?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE shift_name=VALUES(shift_name), emp_name=VALUES(emp_name)");
        $n = 0;
        $start = new DateTime($from);
        $end = new DateTime($to);
        $end->modify('+1 day');
        $period = new DatePeriod($start, new DateInterval('P1D'), $end);
        foreach ($period as $dt) {
            $dow = (int)$dt->format('N'); // 1-7
            $shift = $dayShift[$dow] ?? '';
            if ($shift === '') continue;
            $date = $dt->format('Y-m-d');
            $y = (int)$dt->format('Y');
            $m = (int)$dt->format('n');
            $st->bind_param("ssssssii", $type, $emp_no, $emp_name, $group_name, $date, $shift, $y, $m);
            $st->execute();
            $n++;
        }
        $st->close();
        $message = "Roster assigned for $n day(s).";
        $msgType = 'success';
    }
}

// Keep form values after post
$formType = $_POST['assign_type'] ?? 'employee';
$formTarget = trim($_POST['target_name'] ?? '');
$formFrom = $_POST['from_date'] ?? '';
$formTo = $_POST['to_date'] ?? '';
$formClear = isset($_POST['clear_existing']);
$formShifts = $_POST['shift'] ?? [];
if ($loadedPattern) {
    $formShifts = $loadedPattern;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Assign To Roster By Day | SMART HRIS™</title>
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
.page-title{font-size:18px;font-weight:600;margin-bottom:16px;color:#1e293b;padding-bottom:10px;border-bottom:1px solid var(--border)}

.radio-row{display:flex;align-items:center;gap:18px;margin-bottom:12px}
.radio-row label{font-size:13px;display:flex;align-items:center;gap:6px;cursor:pointer}

.form-row{display:flex;flex-direction:column;gap:5px;margin-bottom:12px;max-width:480px}
.form-row label{font-size:13px;font-weight:500;color:#334155}
.form-row label .req{color:#ef4444}
.form-row label .hint{color:#ef4444;font-weight:400;font-size:11.5px}
.form-row input[type="text"],.form-row input[type="date"],.form-row select{
    height:36px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;font-size:13px;font-family:inherit;background:#fff;width:100%
}
.form-row.inline{flex-direction:row;align-items:center;gap:10px;max-width:none}
.form-row.inline>label{min-width:70px}
.form-row.inline select{width:auto;min-width:160px}

.btn-add{height:34px;padding:0 18px;background:#2563eb;color:#fff;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;margin-bottom:14px}
.btn-add:hover{background:#1d4ed8}

.week-grid{margin:16px 0}
.week-row{display:flex;align-items:center;gap:10px;margin-bottom:10px;flex-wrap:wrap}
.week-row .day-label{min-width:90px;font-size:13px;font-weight:500;color:#334155}
.week-row select{height:34px;border:1px solid #cbd5e1;border-radius:6px;padding:0 8px;font-size:12.5px;font-family:inherit;background:#fff;min-width:120px}

.btn-row{display:flex;gap:12px;margin:18px 0}
.btn-box{width:72px;height:64px;border:none;border-radius:10px;color:#fff;cursor:pointer;font-family:inherit;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;font-size:12px;font-weight:600;text-decoration:none}
.btn-box i{font-size:18px}
.btn-green{background:#16a34a}.btn-green:hover{background:#15803d}
.btn-orange{background:#ea580c}.btn-orange:hover{background:#c2410c}
.btn-preset{width:88px;height:72px}

.alert{padding:10px 14px;border-radius:8px;margin-bottom:12px;font-size:13px}
.alert.success{background:#dcfce7;color:#166534}
.alert.error{background:#fee2e2;color:#991b1b}

.preset-section{margin-top:28px;padding-top:18px;border-top:1px solid var(--border);max-width:400px}
@media(max-width:700px){.search-nav,.welcome{display:none}.week-row select{min-width:100px}}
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
<h1 class="page-title">Assign To Roster By Day</h1>

<?php if ($message): ?>
<div class="alert <?= $msgType ?>"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<!-- Load preset -->
<form method="POST" style="margin-bottom:14px;max-width:480px">
<input type="hidden" name="action" value="load_preset">
<div class="form-row">
    <label>Presets <span class="hint">* If you want to assign previous shift pattern for Employee please select preset</span></label>
    <select name="preset_id" required>
        <option value="">-select-</option>
        <?php foreach ($presets as $p): ?>
        <option value="<?= (int)$p['id'] ?>"><?= htmlspecialchars($p['preset_name']) ?></option>
        <?php endforeach; ?>
    </select>
</div>
<button type="submit" class="btn-add">ADD</button>
</form>

<form method="POST" id="mainForm">
<input type="hidden" name="action" value="save">

<div class="radio-row">
    <label><input type="radio" name="assign_type" value="employee" id="typeEmp" <?= $formType!=='group'?'checked':'' ?> onchange="syncType()"> By Employee</label>
    <label><input type="radio" name="assign_type" value="group" id="typeGrp" <?= $formType==='group'?'checked':'' ?> onchange="syncType()"> By Group</label>
</div>

<div class="form-row">
    <label id="targetLabel">Employee <span class="req">*</span></label>
    <input type="text" name="target_name" id="target_name" list="targetList" value="<?= htmlspecialchars($formTarget) ?>" autocomplete="off" required>
    <datalist id="targetList"></datalist>
</div>
<div class="form-row">
    <label>From Date <span class="req">*</span></label>
    <input type="date" name="from_date" value="<?= htmlspecialchars($formFrom) ?>" required>
</div>
<div class="form-row">
    <label>To Date <span class="req">*</span></label>
    <input type="date" name="to_date" value="<?= htmlspecialchars($formTo) ?>" required>
</div>
<div class="form-row">
    <label>Is clear the existing shifts <span class="req">*</span></label>
    <label style="font-weight:400"><input type="checkbox" name="clear_existing" value="1" <?= $formClear?'checked':'' ?>> </label>
</div>

<div class="week-grid">
<?php foreach ($weekDays as $idx => $wd): ?>
<div class="week-row">
    <span class="day-label"><?= $weekLabels[$idx] ?></span>
    <?php for ($i = 0; $i < 4; $i++):
        $val = $formShifts[$wd][$i] ?? '';
    ?>
    <select name="shift[<?= $wd ?>][<?= $i ?>]">
        <option value="">-select-</option>
        <?php foreach ($shifts as $s): ?>
        <option value="<?= htmlspecialchars($s) ?>" <?= $val === $s ? 'selected' : '' ?>><?= htmlspecialchars($s) ?></option>
        <?php endforeach; ?>
    </select>
    <?php endfor; ?>
</div>
<?php endforeach; ?>
</div>

<div class="btn-row">
    <button type="submit" class="btn-box btn-green"><i class="fas fa-save"></i> Save</button>
    <a href="assign-to-roster-by-day.php" class="btn-box btn-orange"><i class="fas fa-file"></i> New</a>
</div>
</form>

<!-- Save as preset -->
<form method="POST" class="preset-section">
<input type="hidden" name="action" value="save_preset">
<!-- copy current week selects into this form on submit via JS -->
<div id="presetShiftClone" style="display:none"></div>
<div class="form-row">
    <label>Preset Name <span class="req">*</span></label>
    <input type="text" name="preset_name" required>
</div>
<button type="submit" class="btn-box btn-green btn-preset" onclick="cloneShifts(this.form)"><i class="fas fa-sign-in-alt"></i> Save Preset</button>
</form>
</main>

<script>
const employees = <?= json_encode($employees) ?>;
const groups = <?= json_encode(array_values($groups)) ?>;

function syncType() {
    const isGroup = document.getElementById('typeGrp').checked;
    document.getElementById('targetLabel').innerHTML = isGroup
        ? 'Group <span class="req">*</span>'
        : 'Employee <span class="req">*</span>';
    const list = document.getElementById('targetList');
    list.innerHTML = '';
    (isGroup ? groups : employees).forEach(v => {
        const o = document.createElement('option');
        o.value = v;
        list.appendChild(o);
    });
}
syncType();

function cloneShifts(form) {
    const box = form.querySelector('#presetShiftClone');
    box.innerHTML = '';
    document.querySelectorAll('#mainForm select[name^="shift"]').forEach(sel => {
        const i = document.createElement('input');
        i.type = 'hidden';
        i.name = sel.name;
        i.value = sel.value;
        box.appendChild(i);
    });
}
</script>
</body>
</html>
