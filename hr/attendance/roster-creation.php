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
    INDEX(emp_no), INDEX(roster_date), INDEX(year), INDEX(month)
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
if (empty($groups)) $groups = ['All', 'General Shift', 'Evening Shift', 'WFH'];

// Shifts with color + short name
$shifts = []; // name => ['short'=>, 'color'=>]
$sr = @$conn->query("SELECT shift_name, short_name, shift_color FROM shifts ORDER BY shift_name");
if ($sr) while ($s = $sr->fetch_assoc()) {
    $shifts[$s['shift_name']] = [
        'short' => $s['short_name'] ?: strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $s['shift_name']), 0, 3)),
        'color' => $s['shift_color'] ?: '#3b82f6'
    ];
}
if (empty($shifts)) {
    $shifts = [
        'General Shift' => ['short'=>'GS', 'color'=>'#2563eb'],
        'Evening Shift' => ['short'=>'ES', 'color'=>'#06b6d4'],
        'Work from home' => ['short'=>'WFH', 'color'=>'#a855f7'],
        'Off day' => ['short'=>'OFF', 'color'=>'#ef4444'],
        'Morning Half Day Shift' => ['short'=>'MHD', 'color'=>'#eab308'],
        'Evening Half Day Shift' => ['short'=>'EHD', 'color'=>'#22d3ee'],
    ];
}
$shiftNames = array_keys($shifts);

$months = [
    1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
    7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'
];
$currentYear = (int)date('Y');
$years = range($currentYear - 1, $currentYear + 2);
$today = date('Y-m-d');

$message = '';
$msgType = '';

// Submit roster for month
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit') {
    $type = ($_POST['assign_type'] ?? 'employee') === 'group' ? 'group' : 'employee';
    $target = trim($_POST['target_name'] ?? '');
    $year = (int)($_POST['year'] ?? 0);
    $month = (int)($_POST['month'] ?? 0);
    $day_shifts = $_POST['day_shift'] ?? [];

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

    if ($target === '' || $year < 2000 || $month < 1 || $month > 12) {
        $message = 'Employee/Group, Year and Month are required.';
        $msgType = 'error';
    } else {
        $daysInMonth = (int)date('t', mktime(0, 0, 0, $month, 1, $year));
        $st = $conn->prepare("INSERT INTO roster (assign_type, emp_no, emp_name, group_name, roster_date, shift_name, year, month)
            VALUES (?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE shift_name=VALUES(shift_name), emp_name=VALUES(emp_name)");
        $del = $conn->prepare("DELETE FROM roster WHERE assign_type=? AND roster_date=? AND " . ($type==='group' ? "group_name=?" : "emp_no=?"));
        $n = 0;
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $date = sprintf('%04d-%02d-%02d', $year, $month, $d);
            $shift = trim($day_shifts[$d] ?? '');
            if ($shift === '' || $shift === '-none-') {
                $key = $type === 'group' ? $group_name : $emp_no;
                $del->bind_param("sss", $type, $date, $key);
                $del->execute();
            } else {
                $st->bind_param("ssssssii", $type, $emp_no, $emp_name, $group_name, $date, $shift, $year, $month);
                $st->execute();
                $n++;
            }
        }
        $st->close();
        $del->close();
        $message = "Roster submitted ($n day(s) with shifts).";
        $msgType = 'success';
    }
}

// Search / load
$assign_type = $_POST['assign_type'] ?? $_GET['assign_type'] ?? 'employee';
if ($assign_type !== 'group') $assign_type = 'employee';
$target_name = trim($_POST['target_name'] ?? $_GET['target_name'] ?? '');
$year = (int)($_POST['year'] ?? $_GET['year'] ?? 0);
$month = (int)($_POST['month'] ?? $_GET['month'] ?? 0);
$searched = false;
$roster_map = []; // day => shift_name

if (($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['search', 'submit'], true))
    || (isset($_GET['year']) && isset($_GET['month']))) {
    if ($target_name !== '' && $year >= 2000 && $month >= 1 && $month <= 12) {
        $searched = true;
        if ($assign_type === 'group') {
            $st = $conn->prepare("SELECT roster_date, shift_name FROM roster WHERE assign_type='group' AND group_name=? AND year=? AND month=?");
            $st->bind_param("sii", $target_name, $year, $month);
        } else {
            $eno = $target_name;
            if (preg_match('/^(\S+)\s*\|/', $target_name, $m)) $eno = $m[1];
            $st = $conn->prepare("SELECT roster_date, shift_name FROM roster WHERE assign_type='employee' AND emp_no=? AND year=? AND month=?");
            $st->bind_param("sii", $eno, $year, $month);
        }
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) {
            $day = (int)date('j', strtotime($r['roster_date']));
            $roster_map[$day] = $r['shift_name'];
        }
        $st->close();
    } elseif (($_POST['action'] ?? '') === 'search') {
        $message = 'Employee/Group, Year and Month are required.';
        $msgType = 'error';
    }
}

// Holidays for year calendars
$holidays = []; // Y-m-d => ['name'=>, 'color'=>]
$hy = $year > 0 ? $year : $currentYear;
$hr = @$conn->query("SELECT holiday_name, holiday_date, color FROM calendar_holidays WHERE YEAR(holiday_date)=$hy OR year=$hy");
if ($hr) while ($h = $hr->fetch_assoc()) {
    $holidays[$h['holiday_date']] = [
        'name' => $h['holiday_name'],
        'color' => $h['color'] ?: '#ffff00'
    ];
}
// also from holiday_assignments if needed - skip for now

$daysInMonth = $searched ? (int)date('t', mktime(0, 0, 0, $month, 1, $year)) : 0;

function buildMonthCal($y, $m, $holidays, $today, $months) {
    $first = mktime(0, 0, 0, $m, 1, $y);
    $daysInMonth = (int)date('t', $first);
    $startDow = (int)date('N', $first) - 1;
    $html = '<div class="month">';
    $html .= '<div class="month-head">'.$y.' '.strtoupper($months[$m]).'</div>';
    $html .= '<div class="dow">';
    foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $d) $html .= '<span>'.$d.'</span>';
    $html .= '</div><div class="days">';
    for ($i = 0; $i < $startDow; $i++) $html .= '<span class="empty"></span>';
    $legends = [];
    for ($day = 1; $day <= $daysInMonth; $day++) {
        $date = sprintf('%04d-%02d-%02d', $y, $m, $day);
        $cls = 'day';
        $style = '';
        if ($date === $today) $cls .= ' today';
        if (isset($holidays[$date])) {
            $cls .= ' hol';
            $style = ' style="background:'.htmlspecialchars($holidays[$date]['color']).'"';
            $legends[] = ['day'=>$day, 'name'=>$holidays[$date]['name'], 'color'=>$holidays[$date]['color']];
        }
        $html .= '<span class="'.$cls.'"'.$style.'>'.$day.'</span>';
    }
    $html .= '</div><div class="legend">';
    $html .= '<span class="lg"><i class="t"></i> Today</span>';
    $seen = [];
    foreach ($legends as $L) {
        $k = $L['day'].$L['name'];
        if (isset($seen[$k])) continue;
        $seen[$k] = 1;
        $html .= '<span class="lg"><i style="background:'.htmlspecialchars($L['color']).'"></i> '.$L['day'].' - '.htmlspecialchars($L['name']).'</span>';
    }
    $html .= '</div></div>';
    return $html;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Roster Creation | SMART HRIS™</title>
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
.container{max-width:1100px;margin:0 auto;padding:18px 16px 50px}
.page-title{font-size:18px;font-weight:600;margin-bottom:14px;color:#1e293b;padding-bottom:10px;border-bottom:1px solid var(--border)}

.radio-row{display:flex;align-items:center;gap:18px;margin-bottom:12px}
.radio-row label{font-size:13px;display:flex;align-items:center;gap:6px;cursor:pointer}
.form-row{display:flex;align-items:center;gap:10px;margin-bottom:12px;flex-wrap:wrap}
.form-row>label{font-size:13px;font-weight:500;color:#334155;min-width:95px}
.form-row>label .req{color:#ef4444}
.form-row input[type="text"],.form-row select{height:36px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;font-size:13px;font-family:inherit;background:#fff}
.form-row input[type="text"]{min-width:280px;max-width:400px}
.form-row select{min-width:120px}
.btn-search{height:36px;padding:0 14px;background:#1e40af;color:#fff;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;display:inline-flex;align-items:center;gap:6px}
.btn-search:hover{background:#1e3a8a}
.btn-submit{height:38px;padding:0 20px;background:#1e40af;color:#fff;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;display:inline-flex;align-items:center;gap:8px;margin:12px 0}
.btn-submit:hover{background:#1e3a8a}

.alert{padding:10px 14px;border-radius:8px;margin-bottom:12px;font-size:13px}
.alert.success{background:#dcfce7;color:#166534}
.alert.error{background:#fee2e2;color:#991b1b}

/* Day strip */
.strip-wrap{margin:16px 0;border:1px solid var(--border);border-radius:8px;background:#fff;overflow:hidden}
.strip-head{display:grid;grid-template-columns:160px 70px 70px 1fr;gap:0;background:#f1f5f9;border-bottom:1px solid var(--border);font-size:12px;font-weight:600;color:#475569}
.strip-head span{padding:8px 10px}
.strip-row{display:grid;grid-template-columns:160px 70px 70px 1fr;align-items:start}
.strip-row .col{padding:10px;font-size:12px;border-right:1px solid #f1f5f9}
.strip-row .col:last-child{border-right:none}
.days-scroll{overflow-x:auto;padding:8px 10px}
.days-line{display:flex;gap:6px;min-width:max-content}
.day-item{display:flex;flex-direction:column;align-items:center;gap:4px;width:42px}
.day-item .circ{
    width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;
    font-size:11px;font-weight:700;color:#fff;background:#3b82f6;cursor:pointer;border:2px solid transparent
}
.day-item .circ.off{background:#ef4444}
.day-item .circ.empty{background:#e2e8f0;color:#64748b}
.day-item select{width:42px;font-size:9px;height:22px;border:1px solid #cbd5e1;border-radius:4px;padding:0 1px}
.day-item .code{font-size:9px;color:#64748b;max-width:42px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}

/* Year calendars */
.year-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-top:18px}
.month{background:#f1f5f9;border-radius:6px;overflow:hidden;border:1px solid #e2e8f0}
.month-head{background:#1d6fd4;color:#fff;text-align:center;padding:8px;font-size:12.5px;font-weight:600}
.dow{display:grid;grid-template-columns:repeat(7,1fr);background:#e8eef5;padding:3px 3px 0}
.dow span{text-align:center;font-size:10px;color:#64748b;padding:3px 0;font-weight:500}
.days{display:grid;grid-template-columns:repeat(7,1fr);gap:2px;padding:5px;background:#eef2f7}
.days span{aspect-ratio:1;display:flex;align-items:center;justify-content:center;background:#fff;border:1px solid #e2e8f0;border-radius:2px;font-size:11px;color:#334155}
.days span.empty{background:transparent;border:none}
.days span.today{background:#f59e0b;color:#fff;font-weight:600;border-color:#d97706}
.days span.hol{font-weight:600;border-color:#94a3b8}
.legend{display:flex;flex-wrap:wrap;gap:5px;padding:5px 7px 8px}
.legend .lg{display:inline-flex;align-items:center;gap:4px;background:#374151;color:#fff;font-size:10px;padding:2px 7px;border-radius:3px}
.legend .lg i{display:inline-block;width:9px;height:9px;border-radius:50%}
.legend .lg i.t{background:#f59e0b}

@media(max-width:900px){.year-grid{grid-template-columns:1fr 1fr}.strip-head,.strip-row{grid-template-columns:120px 50px 50px 1fr}.search-nav,.welcome{display:none}}
@media(max-width:560px){.year-grid{grid-template-columns:1fr}}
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
<h1 class="page-title">Roster Creation</h1>

<?php if ($message): ?>
<div class="alert <?= $msgType ?>"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<form method="POST">
<input type="hidden" name="action" value="search">
<div class="radio-row">
    <label><input type="radio" name="assign_type" value="employee" id="typeEmp" <?= $assign_type==='employee'?'checked':'' ?> onchange="syncType()"> Employee</label>
    <label><input type="radio" name="assign_type" value="group" id="typeGrp" <?= $assign_type==='group'?'checked':'' ?> onchange="syncType()"> Group</label>
</div>
<div class="form-row">
    <label id="targetLabel">By Employee <span class="req">*</span></label>
    <input type="text" name="target_name" id="target_name" list="targetList" value="<?= htmlspecialchars($target_name) ?>" autocomplete="off" required>
    <datalist id="targetList"></datalist>
</div>
<div class="form-row">
    <label>Year <span class="req">*</span></label>
    <select name="year" required>
        <option value="">-select-</option>
        <?php foreach ($years as $y): ?>
        <option value="<?= $y ?>" <?= $year===$y?'selected':'' ?>><?= $y ?></option>
        <?php endforeach; ?>
    </select>
    <label style="min-width:auto">Month <span class="req">*</span></label>
    <select name="month" required>
        <option value="">-select-</option>
        <?php foreach ($months as $num=>$name): ?>
        <option value="<?= $num ?>" <?= $month===$num?'selected':'' ?>><?= $name ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn-search"><i class="fas fa-search"></i> Search</button>
</div>
</form>

<?php if ($searched): ?>
<form method="POST">
<input type="hidden" name="action" value="submit">
<input type="hidden" name="assign_type" value="<?= htmlspecialchars($assign_type) ?>">
<input type="hidden" name="target_name" value="<?= htmlspecialchars($target_name) ?>">
<input type="hidden" name="year" value="<?= $year ?>">
<input type="hidden" name="month" value="<?= $month ?>">

<div class="strip-wrap">
    <div class="strip-head">
        <span>Employee</span>
        <span>Month</span>
        <span>Details</span>
        <span>Days</span>
    </div>
    <div class="strip-row">
        <div class="col"><?= htmlspecialchars($target_name) ?></div>
        <div class="col"><?= htmlspecialchars(substr($months[$month] ?? '', 0, 3)) ?></div>
        <div class="col">Others</div>
        <div class="col days-scroll">
            <div class="days-line">
            <?php for ($d = 1; $d <= $daysInMonth; $d++):
                $cur = $roster_map[$d] ?? '';
                $info = $cur && isset($shifts[$cur]) ? $shifts[$cur] : null;
                $color = $info['color'] ?? '#e2e8f0';
                $short = $info['short'] ?? '';
                $isOff = $cur && (stripos($cur, 'off') !== false);
                $circClass = $cur === '' ? 'empty' : ($isOff ? 'off' : '');
            ?>
                <div class="day-item">
                    <div class="circ <?= $circClass ?>" style="<?= $cur !== '' && !$isOff ? 'background:'.htmlspecialchars($color) : '' ?>"><?= $d ?></div>
                    <select name="day_shift[<?= $d ?>]" onchange="updateCirc(this, <?= $d ?>)">
                        <option value="-none-">-</option>
                        <?php foreach ($shiftNames as $sn): ?>
                        <option value="<?= htmlspecialchars($sn) ?>" data-color="<?= htmlspecialchars($shifts[$sn]['color']) ?>" data-short="<?= htmlspecialchars($shifts[$sn]['short']) ?>" <?= $cur === $sn ? 'selected' : '' ?>><?= htmlspecialchars($shifts[$sn]['short'] ?: $sn) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="code" id="code<?= $d ?>"><?= htmlspecialchars($short) ?></span>
                </div>
            <?php endfor; ?>
            </div>
        </div>
    </div>
</div>

<button type="submit" class="btn-submit"><i class="fas fa-save"></i> Submit</button>
</form>

<!-- Year calendars (holidays reference) -->
<div class="year-grid">
<?php
$calYear = $year > 0 ? $year : $currentYear;
for ($m = 1; $m <= 12; $m++) {
    echo buildMonthCal($calYear, $m, $holidays, $today, $months);
}
?>
</div>
<?php endif; ?>
</main>

<script>
const employees = <?= json_encode(array_column($employees, 'label')) ?>;
const groups = <?= json_encode(array_values($groups)) ?>;
const shiftMeta = <?= json_encode($shifts) ?>;

function syncType() {
    const isGroup = document.getElementById('typeGrp').checked;
    document.getElementById('targetLabel').innerHTML = isGroup
        ? 'By Group <span class="req">*</span>'
        : 'By Employee <span class="req">*</span>';
    const list = document.getElementById('targetList');
    list.innerHTML = '';
    (isGroup ? groups : employees).forEach(v => {
        const o = document.createElement('option');
        o.value = v;
        list.appendChild(o);
    });
}
syncType();

function updateCirc(sel, day) {
    const opt = sel.options[sel.selectedIndex];
    const circ = sel.parentElement.querySelector('.circ');
    const code = document.getElementById('code' + day);
    if (!opt || opt.value === '-none-') {
        circ.className = 'circ empty';
        circ.style.background = '';
        code.textContent = '';
        return;
    }
    const color = opt.dataset.color || '#3b82f6';
    const short = opt.dataset.short || '';
    const isOff = (opt.value || '').toLowerCase().includes('off');
    circ.className = 'circ' + (isOff ? ' off' : '');
    circ.style.background = isOff ? '' : color;
    code.textContent = short;
}
</script>
</body>
</html>
