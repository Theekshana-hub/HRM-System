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

function emp_name_map($conn) {
    $map = [];
    $r = @$conn->query("SELECT emp_no, full_name, name_with_initials, first_name, last_name FROM employees");
    if ($r) while ($e = $r->fetch_assoc()) {
        $name = $e['full_name'] ?: $e['name_with_initials'] ?: trim(($e['first_name'] ?? '') . ' ' . ($e['last_name'] ?? ''));
        $map[$e['emp_no']] = $name ?: $e['emp_no'];
    }
    return $map;
}

function fmt_time($t) {
    if ($t === null || $t === '' || $t === '00:00:00') return '--:--';
    $ts = strtotime('1970-01-01 ' . $t);
    if (!$ts) return htmlspecialchars((string)$t);
    return date('h:i A', $ts);
}

function fmt_date_us($d) {
    if (empty($d)) return '';
    $ts = strtotime($d);
    return $ts ? date('m/d/Y', $ts) : $d;
}

function time_to_seconds($t) {
    if ($t === null || $t === '' || $t === '00:00:00' || $t === '--:--') return 0;
    $parts = explode(':', $t);
    if (count($parts) < 2) return 0;
    return ((int)$parts[0]) * 3600 + ((int)$parts[1]) * 60 + (int)($parts[2] ?? 0);
}

function seconds_to_hms($secs) {
    $secs = max(0, (int)$secs);
    $h = floor($secs / 3600);
    $m = floor(($secs % 3600) / 60);
    $s = $secs % 60;
    return sprintf('%02d:%02d:%02d', $h, $m, $s);
}

function seconds_to_hours_label($secs) {
    return round($secs / 3600, 2) . ' hrs';
}

$names = emp_name_map($conn);
$employees = [];
foreach ($names as $no => $nm) {
    $employees[] = ['emp_no' => $no, 'label' => $no . ' | ' . $nm];
}
if (empty($employees) && table_exists($conn, 'attendance_records')) {
    $r = @$conn->query("SELECT DISTINCT emp_no FROM attendance_records ORDER BY emp_no LIMIT 300");
    if ($r) while ($row = $r->fetch_assoc()) {
        $employees[] = ['emp_no' => $row['emp_no'], 'label' => $row['emp_no']];
    }
}

$employee  = trim($_POST['employee'] ?? $_GET['employee'] ?? '');
$from_date = $_POST['from_date'] ?? $_GET['from_date'] ?? '';
$to_date   = $_POST['to_date'] ?? $_GET['to_date'] ?? '';
$searched  = ($_SERVER['REQUEST_METHOD'] === 'POST') || ($employee !== '' && $from_date !== '' && $to_date !== '');

$emp_no = $employee;
if (preg_match('/^(\S+)\s*\|/', $employee, $m)) $emp_no = $m[1];
$emp_label = $employee;
if ($emp_no !== '' && isset($names[$emp_no])) {
    $emp_label = $emp_no . ' | ' . $names[$emp_no];
}

$rows = [];
$summary = [
    'total_days' => 0,
    'working_days' => 0,
    'holidays' => 0,
    'leaves' => 0,
    'present' => 0,
    'absent' => 0,
    'day_ot' => 0,
    'early_ot' => 0,
    'late_ot' => 0,
    'work_secs' => 0,
];

if ($searched && $emp_no !== '' && $from_date !== '' && $to_date !== '') {
    // Map att_date => record from attendance_records
    $recMap = [];
    if (table_exists($conn, 'attendance_records')) {
        $st = $conn->prepare("SELECT * FROM attendance_records WHERE emp_no = ? AND att_date >= ? AND att_date <= ? ORDER BY att_date");
        $st->bind_param("sss", $emp_no, $from_date, $to_date);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) {
            $recMap[$r['att_date']] = $r;
        }
        $st->close();
    }

    // manual_attendance fill-in by date
    $manMap = [];
    if (table_exists($conn, 'manual_attendance')) {
        $st = $conn->prepare("SELECT * FROM manual_attendance WHERE emp_no = ?");
        $st->bind_param("s", $emp_no);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) {
            $d = $r['check_in_date'] ?: $r['check_out_date'];
            if (!$d) continue;
            if ($d < $from_date || $d > $to_date) continue;
            $manMap[$d] = $r;
        }
        $st->close();
    }

    $start = new DateTime($from_date);
    $end   = new DateTime($to_date);
    $end->modify('+1 day');
    $period = new DatePeriod($start, new DateInterval('P1D'), $end);

    foreach ($period as $day) {
        $d = $day->format('Y-m-d');
        $summary['total_days']++;

        $rec = $recMap[$d] ?? null;
        $man = $manMap[$d] ?? null;

        $shift_name = $rec['shift_name'] ?? 'General Shift';
        $shift_start = $rec['shift_start'] ?? '08:00:00';
        $shift_end   = $rec['shift_end'] ?? '17:00:00';

        $in_time  = $rec['in_time'] ?? null;
        $out_time = $rec['out_time'] ?? null;
        $break_start = $rec['break_start'] ?? null;
        $break_end   = $rec['break_end'] ?? null;
        $break_time  = $rec['break_time'] ?? '00:00:00';
        $late        = $rec['late'] ?? '00:00:00';
        $work_hours  = $rec['work_hours'] ?? '00:00:00';
        $ot_count    = $rec['ot_count'] ?? '00:00:00';
        $is_holiday  = !empty($rec['is_holiday']);
        $is_off      = !empty($rec['is_off']);
        $leave_type  = $rec['leave_type'] ?? null;

        // Fill from manual if missing
        if ($man) {
            if (empty($in_time) && !empty($man['check_in_time'])) $in_time = $man['check_in_time'];
            if (empty($out_time) && !empty($man['check_out_time'])) $out_time = $man['check_out_time'];
            if (empty($break_start) && !empty($man['break_in_time'])) $break_start = $man['break_in_time'];
            if (empty($break_end) && !empty($man['break_out_time'])) $break_end = $man['break_out_time'];
        }

        // Compute work hours if empty but in/out exist
        $work_secs = time_to_seconds($work_hours);
        if ($work_secs === 0 && $in_time && $out_time && $in_time !== '00:00:00' && $out_time !== '00:00:00') {
            $work_secs = time_to_seconds($out_time) - time_to_seconds($in_time);
            $brk = time_to_seconds($break_time);
            if ($brk === 0 && $break_start && $break_end) {
                $brk = max(0, time_to_seconds($break_end) - time_to_seconds($break_start));
                $break_time = seconds_to_hms($brk);
            }
            if ($brk > 0 && $brk < $work_secs) $work_secs -= $brk;
            if ($work_secs < 0) $work_secs = 0;
            $work_hours = seconds_to_hms($work_secs);
        } else {
            $work_secs = time_to_seconds($work_hours);
        }

        // Late vs shift start
        $late_secs = time_to_seconds($late);
        if ($late_secs === 0 && $in_time && $shift_start) {
            $diff = time_to_seconds($in_time) - time_to_seconds($shift_start);
            if ($diff > 0) {
                $late_secs = $diff;
                $late = seconds_to_hms($late_secs);
            }
        }

        // Early OT (before shift start), Late OT (after shift end), Day OT from ot_count
        $early_ot_secs = 0;
        $late_ot_secs = 0;
        if ($in_time && $shift_start && time_to_seconds($in_time) < time_to_seconds($shift_start)) {
            $early_ot_secs = time_to_seconds($shift_start) - time_to_seconds($in_time);
        }
        if ($out_time && $shift_end && time_to_seconds($out_time) > time_to_seconds($shift_end)) {
            $late_ot_secs = time_to_seconds($out_time) - time_to_seconds($shift_end);
        }
        $day_ot_secs = time_to_seconds($ot_count);
        if ($day_ot_secs === 0) $day_ot_secs = $early_ot_secs + $late_ot_secs;

        $has_punch = ($in_time && $in_time !== '00:00:00') || ($out_time && $out_time !== '00:00:00');

        if ($is_holiday) $summary['holidays']++;
        elseif ($leave_type) $summary['leaves']++;
        elseif ($has_punch) $summary['present']++;
        else $summary['absent']++;

        if (!$is_holiday && !$is_off) $summary['working_days']++;

        $summary['day_ot'] += $day_ot_secs;
        $summary['early_ot'] += $early_ot_secs;
        $summary['late_ot'] += $late_ot_secs;
        $summary['work_secs'] += $work_secs;

        $rows[] = [
            'date' => $d,
            'shift_name' => $shift_name,
            'shift_start' => $shift_start,
            'shift_end' => $shift_end,
            'in_time' => $in_time,
            'out_time' => $out_time,
            'break_start' => $break_start,
            'break_end' => $break_end,
            'break_time' => $break_time ?: '00:00:00',
            'late' => $late ?: '00:00:00',
            'early_ot' => seconds_to_hms($early_ot_secs),
            'late_ot' => seconds_to_hms($late_ot_secs),
            'day_ot' => seconds_to_hms($day_ot_secs),
            'work_hours' => $work_hours ?: '00:00:00',
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Attendance Display | SMART HRIS™</title>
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
.container{max-width:1280px;margin:0 auto;padding:20px 18px 50px}
.page-title{font-size:18px;font-weight:600;margin-bottom:18px;color:#1e293b;padding-bottom:10px;border-bottom:1px solid var(--border)}

.form-row{display:grid;grid-template-columns:100px 1fr;gap:10px 14px;align-items:center;max-width:520px;margin-bottom:10px}
.form-row label{font-size:13px;font-weight:500;color:#334155}
.form-row input{height:34px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;font-size:13px;font-family:inherit;max-width:320px}
.btn-search{height:36px;padding:0 22px;background:#ea580c;color:#fff;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;margin:12px 0 18px}
.btn-search:hover{background:#c2410c}

.emp-heading{color:#2563eb;font-size:13.5px;font-weight:600;margin-bottom:10px}

.table-wrap{overflow-x:auto;border:1px solid var(--border);border-radius:6px}
table{width:100%;border-collapse:collapse;font-size:12px;min-width:1100px}
thead th{background:#3b6fd4;color:#fff;padding:10px 8px;text-align:left;font-weight:600;white-space:nowrap}
tbody td{padding:8px;border-bottom:1px solid #e8eef7;white-space:nowrap}
tbody tr:nth-child(odd){background:#eef4fc}
tbody tr:nth-child(even){background:#f5f7fa}

.summary{margin-top:28px}
.summary h3{font-size:15px;font-weight:600;margin-bottom:14px;color:#1e293b}
.sum-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:8px 24px;max-width:720px;margin-bottom:16px}
.sum-grid div{font-size:13px;color:#334155}
.sum-grid span{display:inline-block;min-width:90px;color:#64748b}
.sum-grid strong{font-weight:600;color:#0f172a}
.ot-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px 40px;max-width:560px;border-top:1px solid var(--border);padding-top:14px}
.ot-grid div{font-size:13px}
.ot-grid span{display:inline-block;min-width:90px;color:#64748b}

@media(max-width:700px){.search-nav,.welcome{display:none}.sum-grid{grid-template-columns:1fr}}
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
<h1 class="page-title">Attendance Display</h1>

<form method="POST">
    <div class="form-row">
        <label>Employee</label>
        <input type="text" name="employee" list="empList" value="<?= htmlspecialchars($employee) ?>" placeholder="91 | Name" autocomplete="off" required>
        <datalist id="empList">
            <?php foreach ($employees as $e): ?>
            <option value="<?= htmlspecialchars($e['label']) ?>">
            <?php endforeach; ?>
        </datalist>
    </div>
    <div class="form-row">
        <label>From Date</label>
        <input type="date" name="from_date" value="<?= htmlspecialchars($from_date) ?>" required>
    </div>
    <div class="form-row">
        <label>To Date</label>
        <input type="date" name="to_date" value="<?= htmlspecialchars($to_date) ?>" required>
    </div>
    <button type="submit" class="btn-search">search</button>
</form>

<?php if ($searched && $emp_no !== ''): ?>
<div class="emp-heading"><?= htmlspecialchars($emp_label) ?></div>

<div class="table-wrap">
<table>
<thead>
<tr>
    <th>Date</th>
    <th>Shift Name</th>
    <th>Shift Start</th>
    <th>Shift End</th>
    <th>Employee IN</th>
    <th>Employee OUT</th>
    <th>Break Start</th>
    <th>Break End</th>
    <th>Total Break Time</th>
    <th>Late</th>
    <th>Early OT</th>
    <th>Late OT</th>
    <th>Day OT</th>
    <th>Work Hours</th>
</tr>
</thead>
<tbody>
<?php if (empty($rows)): ?>
<tr><td colspan="14" style="text-align:center;padding:24px;color:#94a3b8">No data for this range.</td></tr>
<?php else: foreach ($rows as $r): ?>
<tr>
    <td><?= fmt_date_us($r['date']) ?></td>
    <td><?= htmlspecialchars($r['shift_name']) ?></td>
    <td><?= fmt_time($r['shift_start']) ?></td>
    <td><?= fmt_time($r['shift_end']) ?></td>
    <td><?= fmt_time($r['in_time']) ?></td>
    <td><?= fmt_time($r['out_time']) ?></td>
    <td><?= fmt_time($r['break_start']) ?></td>
    <td><?= fmt_time($r['break_end']) ?></td>
    <td><?= htmlspecialchars($r['break_time']) ?></td>
    <td><?= htmlspecialchars($r['late']) ?></td>
    <td><?= htmlspecialchars($r['early_ot']) ?></td>
    <td><?= htmlspecialchars($r['late_ot']) ?></td>
    <td><?= htmlspecialchars($r['day_ot']) ?></td>
    <td><?= htmlspecialchars($r['work_hours']) ?></td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>

<div class="summary">
    <h3>Summary by employee</h3>
    <div class="sum-grid">
        <div><span>Total Days</span>: <strong><?= (int)$summary['total_days'] ?></strong></div>
        <div><span>Total Holidays</span>: <strong><?= (int)$summary['holidays'] ?></strong></div>
        <div><span>Present Days</span>: <strong><?= (int)$summary['present'] ?></strong></div>
        <div><span>Total Working Days</span>: <strong><?= (int)$summary['working_days'] ?></strong></div>
        <div><span>Total Leaves</span>: <strong><?= (int)$summary['leaves'] ?></strong></div>
        <div><span>Absent Days</span>: <strong><?= (int)$summary['absent'] ?></strong></div>
    </div>
    <div class="ot-grid">
        <div><span>Day OT</span>: <?= seconds_to_hours_label($summary['day_ot']) ?></div>
        <div><span>Early OT</span>: <?= seconds_to_hours_label($summary['early_ot']) ?></div>
        <div><span>Late OT</span>: <?= seconds_to_hours_label($summary['late_ot']) ?></div>
        <div><span>Work Count</span>: <?= seconds_to_hours_label($summary['work_secs']) ?></div>
    </div>
</div>
<?php endif; ?>
</main>
</body>
</html>
