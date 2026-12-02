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

$conn->query("CREATE TABLE IF NOT EXISTS calendar_holidays (
    id INT AUTO_INCREMENT PRIMARY KEY,
    holiday_name VARCHAR(150) NOT NULL,
    holiday_date DATE NOT NULL,
    color VARCHAR(20) DEFAULT '#ffff00',
    year INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_date_name (holiday_date, holiday_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Holiday names from holidays table
$holidayNames = [];
$hr = @$conn->query("SELECT holiday_name, holiday_color FROM holidays ORDER BY holiday_name");
if ($hr) while ($h = $hr->fetch_assoc()) {
    $holidayNames[] = ['name'=>$h['holiday_name'], 'color'=>$h['holiday_color'] ?: '#ffff00'];
}
if (empty($holidayNames)) {
    $holidayNames = [
        ['name'=>'Poya Day','color'=>'#ffff00'],
        ['name'=>'National Day','color'=>'#ff0000'],
        ['name'=>'May Day','color'=>'#ff0000'],
        ['name'=>'Christmas Day','color'=>'#ff0000'],
        ['name'=>'Company Holiday','color'=>'#0000ff'],
    ];
}

$year = (int)($_GET['year'] ?? $_POST['year'] ?? date('Y'));
if ($year < 2000 || $year > 2100) $year = (int)date('Y');

$message = '';
$msgType = '';

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $conn->query("DELETE FROM calendar_holidays WHERE id=$id");
    header('Location: define-calendar.php?year='.$year.'&msg=deleted');
    exit;
}
if (isset($_GET['msg']) && $_GET['msg']==='deleted') {
    $message = 'Holiday removed from calendar.';
    $msgType = 'success';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    $hname = trim($_POST['holiday_name'] ?? '');
    $hdate = $_POST['holiday_date'] ?? '';
    $color = trim($_POST['color'] ?? '#ffff00');
    $year = (int)($_POST['year'] ?? $year);
    if ($hname === '' || $hdate === '') {
        $message = 'Holiday and Date are required.';
        $msgType = 'error';
    } else {
        $st = $conn->prepare("INSERT INTO calendar_holidays (holiday_name, holiday_date, color, year) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE color=VALUES(color)");
        $st->bind_param("sssi", $hname, $hdate, $color, $year);
        $st->execute();
        $st->close();
        $message = 'Holiday added to calendar.';
        $msgType = 'success';
    }
}

// Load calendar holidays for year
$marks = []; // 'Y-m-d' => [ ['id'=>,'name'=>,'color'=>], ... ]
$st = $conn->prepare("SELECT id, holiday_name, holiday_date, color FROM calendar_holidays WHERE YEAR(holiday_date)=? OR year=? ORDER BY holiday_date");
$st->bind_param("ii", $year, $year);
$st->execute();
$res = $st->get_result();
while ($r = $res->fetch_assoc()) {
    $d = $r['holiday_date'];
    if (!isset($marks[$d])) $marks[$d] = [];
    $marks[$d][] = ['id'=>(int)$r['id'], 'name'=>$r['holiday_name'], 'color'=>$r['color'] ?: '#ffff00'];
}
$st->close();

$months = [
    1=>'JANUARY',2=>'FEBRUARY',3=>'MARCH',4=>'APRIL',5=>'MAY',6=>'JUNE',
    7=>'JULY',8=>'AUGUST',9=>'SEPTEMBER',10=>'OCTOBER',11=>'NOVEMBER',12=>'DECEMBER'
];
$today = date('Y-m-d');

function buildMonth($year, $month, $marks, $today) {
    $first = mktime(0,0,0,$month,1,$year);
    $daysInMonth = (int)date('t', $first);
    // Monday=0 ... Sunday=6
    $startDow = (int)date('N', $first) - 1;
    $html = '<div class="month">';
    $html .= '<div class="month-head">'.$year.' '.$GLOBALS['months'][$month].'</div>';
    $html .= '<div class="dow">';
    foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $d) $html .= '<span>'.$d.'</span>';
    $html .= '</div><div class="days">';
    for ($i=0; $i<$startDow; $i++) $html .= '<span class="empty"></span>';
    $legends = [];
    for ($day=1; $day<=$daysInMonth; $day++) {
        $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
        $cls = 'day';
        $style = '';
        if ($date === $today) $cls .= ' today';
        if (isset($marks[$date])) {
            $cls .= ' hol';
            $style = ' style="background:'.htmlspecialchars($marks[$date][0]['color']).'"';
            foreach ($marks[$date] as $m) {
                $legends[] = ['day'=>$day] + $m;
            }
        }
        $html .= '<span class="'.$cls.'"'.$style.'>'.$day.'</span>';
    }
    $html .= '</div><div class="legend">';
    $html .= '<span class="lg-today"><i></i> Today</span>';
    $seen = [];
    foreach ($legends as $m) {
        $key = $m['id'].'-'.$m['day'];
        if (isset($seen[$key])) continue;
        $seen[$key] = 1;
        $html .= '<span class="lg-hol"><i style="background:'.htmlspecialchars($m['color']).'"></i> '.$m['day'].' - '.htmlspecialchars($m['name']).' <a href="?year='.$year.'&delete='.$m['id'].'" onclick="return confirm(\'Remove?\')" title="Delete"><i class="fas fa-trash" style="font-size:10px;color:#fff;margin-left:4px"></i></a></span>';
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
<title>Define Calendar | SMART HRIS™</title>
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
.container{max-width:1100px;margin:0 auto;padding:18px 16px 50px}
.page-title{font-size:18px;font-weight:600;margin-bottom:16px;color:#1e293b;padding-bottom:10px;border-bottom:1px solid var(--border)}

.toolbar{display:flex;flex-wrap:wrap;gap:14px 20px;align-items:flex-end;margin-bottom:18px}
.toolbar .fld{display:flex;flex-direction:column;gap:4px}
.toolbar label{font-size:12px;color:#64748b;font-weight:500}
.toolbar select,.toolbar input[type="date"],.toolbar input[type="number"]{
    height:34px;border:1px solid #cbd5e1;border-radius:6px;padding:0 10px;font-size:13px;font-family:inherit;background:#fff;min-width:140px
}
.toolbar input[type="color"]{width:40px;height:32px;border:1px solid #cbd5e1;border-radius:4px;padding:0;cursor:pointer}
.btn-add{height:34px;padding:0 20px;background:#2563eb;color:#fff;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit}
.btn-add:hover{background:#1d4ed8}

.alert{padding:10px 14px;border-radius:8px;margin-bottom:12px;font-size:13px}
.alert.success{background:#dcfce7;color:#166534}
.alert.error{background:#fee2e2;color:#991b1b}

.year-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:16px}
.month{background:#f1f5f9;border-radius:6px;overflow:hidden;border:1px solid #e2e8f0}
.month-head{background:#1d6fd4;color:#fff;text-align:center;padding:8px;font-size:13px;font-weight:600;letter-spacing:.3px}
.dow{display:grid;grid-template-columns:repeat(7,1fr);background:#e8eef5;padding:4px 4px 0}
.dow span{text-align:center;font-size:11px;color:#64748b;padding:4px 0;font-weight:500}
.days{display:grid;grid-template-columns:repeat(7,1fr);gap:3px;padding:6px;background:#eef2f7}
.days span{aspect-ratio:1;display:flex;align-items:center;justify-content:center;background:#fff;border:1px solid #e2e8f0;border-radius:3px;font-size:12px;color:#334155}
.days span.empty{background:transparent;border:none}
.days span.today{background:#f59e0b;color:#fff;font-weight:600;border-color:#d97706}
.days span.hol{font-weight:600;border-color:#94a3b8}
.legend{display:flex;flex-wrap:wrap;gap:6px;padding:6px 8px 10px;align-items:center}
.legend span{display:inline-flex;align-items:center;gap:5px;background:#374151;color:#fff;font-size:11px;padding:3px 8px;border-radius:4px}
.legend span i{display:inline-block;width:10px;height:10px;border-radius:50%}
.lg-today i{background:#f59e0b}
.lg-hol a{color:#fff;text-decoration:none}

@media(max-width:900px){.year-grid{grid-template-columns:1fr 1fr}.search-nav,.welcome{display:none}}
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
<h1 class="page-title">Define Calendar</h1>

<?php if ($message): ?>
<div class="alert <?= $msgType ?>"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<form method="POST" class="toolbar">
<input type="hidden" name="action" value="add">
<div class="fld">
    <label>Holiday</label>
    <select name="holiday_name" id="holiday_name" onchange="syncColor()">
        <option value="">-select-</option>
        <?php foreach ($holidayNames as $h): ?>
        <option value="<?= htmlspecialchars($h['name']) ?>" data-color="<?= htmlspecialchars($h['color']) ?>"><?= htmlspecialchars($h['name']) ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="fld">
    <label>Date</label>
    <input type="date" name="holiday_date" required>
</div>
<div class="fld">
    <label>Color</label>
    <input type="color" name="color" id="color" value="#ffff00">
</div>
<div class="fld">
    <label>Year</label>
    <select name="year" onchange="location='?year='+this.value">
        <?php for ($y = date('Y')-2; $y <= date('Y')+3; $y++): ?>
        <option value="<?= $y ?>" <?= $y===$year?'selected':'' ?>><?= $y ?></option>
        <?php endfor; ?>
    </select>
</div>
<button type="submit" class="btn-add">Add</button>
</form>

<div class="year-grid">
<?php
for ($m = 1; $m <= 12; $m++) {
    echo buildMonth($year, $m, $marks, $today);
}
?>
</div>
</main>
<script>
function syncColor(){
    const sel = document.getElementById('holiday_name');
    const opt = sel.options[sel.selectedIndex];
    if (opt && opt.dataset.color) document.getElementById('color').value = opt.dataset.color;
}
</script>
</body>
</html>
