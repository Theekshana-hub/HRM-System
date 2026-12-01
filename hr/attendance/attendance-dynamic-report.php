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

function fmt_dmy($d) {
    if (empty($d) || $d === '0000-00-00') return '';
    $t = strtotime($d);
    return $t ? date('d-m-Y', $t) : $d;
}

function fmt_time($t) {
    if ($t === null || $t === '' || $t === '00:00:00') return '';
    return substr((string)$t, 0, 8);
}

function time_secs($t) {
    if (!$t || $t === '00:00:00') return 0;
    $p = explode(':', $t);
    return ((int)($p[0]??0))*3600 + ((int)($p[1]??0))*60 + (int)($p[2]??0);
}

function secs_hms($s) {
    $s = max(0, (int)$s);
    return sprintf('%02d:%02d:%02d', floor($s/3600), floor(($s%3600)/60), $s%60);
}

$reportTypes = [
    'mispunch' => 'Attendance MisPunch Report',
    'daily' => 'Daily Attendance Report',
    'absent' => 'Absent Report',
    'late' => 'Late Attendance Report',
    'ot' => 'OT Report',
];

$report    = $_POST['report'] ?? $_GET['report'] ?? 'mispunch';
$from_date = $_POST['from_date'] ?? $_GET['from_date'] ?? '';
$to_date   = $_POST['to_date'] ?? $_GET['to_date'] ?? '';
$do_export = isset($_POST['export']) && $_POST['export'] === '1';
$is_search = ($_SERVER['REQUEST_METHOD'] === 'POST') || (isset($_GET['from_date']) && isset($_GET['to_date']));

$warn = '';
$results = [];

if ($is_search) {
    if ($from_date === '' || $to_date === '') {
        $warn = 'Select From date and To date.';
    } else {
        // Name map
        $names = [];
        $er = @$conn->query("SELECT emp_no, full_name, name_with_initials, first_name, last_name FROM employees");
        if ($er) while ($e = $er->fetch_assoc()) {
            $names[$e['emp_no']] = $e['full_name'] ?: $e['name_with_initials'] ?: trim(($e['first_name']??'').' '.($e['last_name']??''));
        }

        // Primary: attendance_records
        if (table_exists($conn, 'attendance_records')) {
            $st = $conn->prepare("SELECT * FROM attendance_records WHERE att_date >= ? AND att_date <= ? ORDER BY emp_no, att_date");
            $st->bind_param("ss", $from_date, $to_date);
            $st->execute();
            $res = $st->get_result();
            while ($r = $res->fetch_assoc()) {
                $in  = $r['in_time'] ?? null;
                $out = $r['out_time'] ?? null;
                $has_in  = $in && $in !== '00:00:00';
                $has_out = $out && $out !== '00:00:00';

                // MisPunch filter: only incomplete / odd punches when report is mispunch
                if ($report === 'mispunch') {
                    // Show if only one of in/out, or both missing (absent-like), or leave/holiday flags
                    // Typical mispunch: one punch only OR absent rows they track
                    // Include: missing in or missing out, or marked absent style (no punches)
                    $ok = (!$has_in && $has_out) || ($has_in && !$has_out) || (!$has_in && !$has_out);
                    if (!$ok) continue;
                } elseif ($report === 'absent') {
                    if ($has_in || $has_out) continue;
                } elseif ($report === 'late') {
                    $late = $r['late'] ?? '00:00:00';
                    if (time_secs($late) <= 0) continue;
                } elseif ($report === 'ot') {
                    $ot = $r['ot_count'] ?? '00:00:00';
                    if (time_secs($ot) <= 0) continue;
                }

                $work = $r['work_hours'] ?? '00:00:00';
                $work_day = ($has_in || $has_out) ? 1 : 0;
                $remark = $r['remark'] ?? '';
                if ($remark === '' && !$has_in && !$has_out) $remark = 'Absent';
                elseif ($remark === '' && $has_in && !$has_out) $remark = 'MisPunch (No OUT)';
                elseif ($remark === '' && !$has_in && $has_out) $remark = 'MisPunch (No IN)';

                $shift_start = $r['shift_start'] ?? '08:00:00';
                $shift_end   = $r['shift_end'] ?? '17:00:00';
                $early_ot = 0; $late_ot = 0;
                if ($has_in && time_secs($in) < time_secs($shift_start)) {
                    $early_ot = time_secs($shift_start) - time_secs($in);
                }
                if ($has_out && time_secs($out) > time_secs($shift_end)) {
                    $late_ot = time_secs($out) - time_secs($shift_end);
                }
                $day_ot = time_secs($r['ot_count'] ?? '00:00:00');
                if ($day_ot === 0) $day_ot = $early_ot + $late_ot;

                $results[] = [
                    'emp_no' => $r['emp_no'],
                    'emp_name' => $names[$r['emp_no']] ?? $r['emp_no'],
                    'check_in_date' => $r['att_date'],
                    'check_in_time' => $has_in ? $in : '',
                    'check_out_time' => $has_out ? $out : '',
                    'work_day_count' => $work_day,
                    'break_in' => $r['break_start'] ?? '',
                    'break_out' => $r['break_end'] ?? '',
                    'work_count' => $work ?: '00:00:00',
                    'remark' => $remark,
                    'is_holiday' => !empty($r['is_holiday']) ? 1 : 0,
                    'is_leave' => !empty($r['leave_type']) ? 1 : 0,
                    'shift_name' => $r['shift_name'] ?? 'General Shift',
                    'check_out_date' => $r['att_date'],
                    'early_ot' => secs_hms($early_ot),
                    'late_ot' => secs_hms($late_ot),
                    'day_ot' => secs_hms($day_ot),
                ];
            }
            $st->close();
        }

        // Also merge manual_attendance incomplete punches for mispunch
        if ($report === 'mispunch' && table_exists($conn, 'manual_attendance')) {
            $st = $conn->prepare("SELECT * FROM manual_attendance WHERE
                ((check_in_date IS NOT NULL AND check_in_date >= ? AND check_in_date <= ?) OR
                 (check_out_date IS NOT NULL AND check_out_date >= ? AND check_out_date <= ?))");
            $st->bind_param("ssss", $from_date, $to_date, $from_date, $to_date);
            $st->execute();
            $res = $st->get_result();
            while ($r = $res->fetch_assoc()) {
                $has_in = !empty($r['check_in_time']) && !empty($r['check_in_date']);
                $has_out = !empty($r['check_out_time']) && !empty($r['check_out_date']);
                if ($has_in && $has_out) continue; // complete – not mispunch
                $d = $r['check_in_date'] ?: $r['check_out_date'];
                if ($d < $from_date || $d > $to_date) continue;
                $results[] = [
                    'emp_no' => $r['emp_no'],
                    'emp_name' => $names[$r['emp_no']] ?? $r['emp_no'],
                    'check_in_date' => $r['check_in_date'] ?? $d,
                    'check_in_time' => $has_in ? $r['check_in_time'] : '',
                    'check_out_time' => $has_out ? $r['check_out_time'] : '',
                    'work_day_count' => 0,
                    'break_in' => $r['break_in_time'] ?? '',
                    'break_out' => $r['break_out_time'] ?? '',
                    'work_count' => '00:00:00',
                    'remark' => $r['remarks'] ?: ($has_in ? 'MisPunch (No OUT)' : 'MisPunch (No IN)'),
                    'is_holiday' => 0,
                    'is_leave' => 0,
                    'shift_name' => 'Manual',
                    'check_out_date' => $r['check_out_date'] ?? $d,
                    'early_ot' => '00:00:00',
                    'late_ot' => '00:00:00',
                    'day_ot' => '00:00:00',
                ];
            }
            $st->close();
        }

        usort($results, function ($a, $b) {
            $c = strcmp($a['emp_no'], $b['emp_no']);
            return $c !== 0 ? $c : strcmp($a['check_in_date'], $b['check_in_date']);
        });
    }
}

// Excel export
if ($do_export && empty($warn) && $from_date && $to_date) {
    $filename = 'attendance_dynamic_' . $report . '_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($out, ['Report', $reportTypes[$report] ?? $report]);
    fputcsv($out, ['From', $from_date, 'To', $to_date]);
    fputcsv($out, []);
    fputcsv($out, [
        'EmployeeNo','Employee Name','Check In Date','CheckInTime','CheckOutTime',
        'WorkDayCount','BreakIn','BreakOut','WorkCount','Remark','IsHoliday','IsLeave',
        'ShiftName','Check Out Date','EarlyOT','LateOT','DayOT'
    ]);
    foreach ($results as $r) {
        fputcsv($out, [
            $r['emp_no'], $r['emp_name'], fmt_dmy($r['check_in_date']),
            fmt_time($r['check_in_time']), fmt_time($r['check_out_time']),
            $r['work_day_count'], fmt_time($r['break_in']), fmt_time($r['break_out']),
            $r['work_count'], $r['remark'], $r['is_holiday']?'Yes':'No', $r['is_leave']?'Yes':'No',
            $r['shift_name'], fmt_dmy($r['check_out_date']),
            $r['early_ot'], $r['late_ot'], $r['day_ot'],
        ]);
    }
    fclose($out);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Attendance Dynamic Report | SMART HRIS™</title>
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
.container{max-width:100%;margin:0 auto;padding:20px 18px 50px}
.page-title{font-size:18px;font-weight:600;margin-bottom:20px;color:#1e293b;padding-bottom:10px;border-bottom:1px solid var(--border)}

.filters{max-width:640px;margin:0 auto 8px}
.f-row{display:flex;align-items:center;justify-content:center;gap:14px;margin-bottom:12px}
.f-row label{font-size:13px;font-weight:500;color:#334155;min-width:70px;text-align:right}
.f-row select,.f-row input[type="date"]{
    height:36px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;font-size:13px;font-family:inherit;min-width:260px;background:#fff
}
.btn-row{display:flex;align-items:flex-end;gap:22px;margin:18px 0 16px;padding-left:4px}
.btn-search{
    width:88px;height:72px;background:#ea580c;color:#fff;border:none;border-radius:10px;
    font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;
    display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px
}
.btn-search:hover{background:#c2410c}
.btn-search i{font-size:20px}
.btn-excel{display:flex;flex-direction:column;align-items:center;gap:4px;border:none;background:none;cursor:pointer;font-family:inherit;font-size:12px;color:#166534;font-weight:500}
.btn-excel .xl{width:48px;height:48px;background:linear-gradient(145deg,#217346,#185c37);border-radius:8px;display:grid;place-items:center;color:#fff;font-size:22px;box-shadow:0 3px 10px rgba(33,115,70,.35)}
.btn-excel:hover .xl{transform:translateY(-1px)}

.warn-banner{background:#f59e0b;color:#fff;padding:12px 16px;border-radius:6px;margin-bottom:16px;font-size:13.5px;max-width:560px;display:flex;align-items:center;gap:8px}

.table-wrap{overflow:auto;border:1px solid var(--border);border-radius:6px;max-height:70vh}
table{width:100%;border-collapse:collapse;font-size:12px;min-width:1400px}
thead th{background:#2b6cb0;color:#fff;padding:10px 8px;text-align:left;font-weight:600;white-space:nowrap;position:sticky;top:0;z-index:2}
tbody td{padding:8px;border-bottom:1px solid #e8eef7;white-space:nowrap;vertical-align:top}
tbody tr:nth-child(odd){background:#fff}
tbody tr:nth-child(even){background:#f3f6fa}
.chk{width:14px;height:14px;accent-color:#2b6cb0}
.empty{text-align:center;padding:28px;color:#94a3b8}
.meta{font-size:12px;color:#64748b;margin:8px 0}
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
<h1 class="page-title">Attendance Dynamic Report</h1>

<?php if ($warn): ?>
<div class="warn-banner"><i class="fas fa-times-circle"></i> <?= htmlspecialchars($warn) ?></div>
<?php endif; ?>

<form method="POST" id="rptForm">
<input type="hidden" name="export" id="exportFlag" value="0">
<div class="filters">
    <div class="f-row">
        <label>Report</label>
        <select name="report">
            <?php foreach ($reportTypes as $k => $lab): ?>
            <option value="<?= htmlspecialchars($k) ?>" <?= $report === $k ? 'selected' : '' ?>><?= htmlspecialchars($lab) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="f-row">
        <label>From Date</label>
        <input type="date" name="from_date" value="<?= htmlspecialchars($from_date) ?>">
    </div>
    <div class="f-row">
        <label>To Date</label>
        <input type="date" name="to_date" value="<?= htmlspecialchars($to_date) ?>">
    </div>
</div>
<div class="btn-row">
    <button type="submit" class="btn-search" onclick="document.getElementById('exportFlag').value='0'"><i class="fas fa-search"></i> Search</button>
    <button type="submit" class="btn-excel" onclick="document.getElementById('exportFlag').value='1'"><div class="xl"><i class="fas fa-file-excel"></i></div>Export to Excel</button>
</div>
</form>

<?php if ($is_search && !$warn): ?>
<p class="meta"><?= htmlspecialchars($reportTypes[$report] ?? $report) ?> · <?= count($results) ?> row(s)</p>
<div class="table-wrap">
<table>
<thead>
<tr>
    <th>EmployeeNo</th>
    <th>Employee Name</th>
    <th>Check In Date</th>
    <th>CheckInTime</th>
    <th>CheckOutTime</th>
    <th>WorkDayCount</th>
    <th>BreakIn</th>
    <th>BreakOut</th>
    <th>WorkCount</th>
    <th>Remark</th>
    <th>IsHoliday</th>
    <th>IsLeave</th>
    <th>ShiftName</th>
    <th>Check Out Date</th>
    <th>EarlyOT</th>
    <th>LateOT</th>
    <th>DayOT</th>
</tr>
</thead>
<tbody>
<?php if (empty($results)): ?>
<tr><td colspan="17" class="empty">No records found for the selected filters.</td></tr>
<?php else: foreach ($results as $r): ?>
<tr>
    <td><?= htmlspecialchars($r['emp_no']) ?></td>
    <td><?= htmlspecialchars($r['emp_name']) ?></td>
    <td><?= fmt_dmy($r['check_in_date']) ?></td>
    <td><?= htmlspecialchars(fmt_time($r['check_in_time'])) ?></td>
    <td><?= htmlspecialchars(fmt_time($r['check_out_time'])) ?></td>
    <td><?= (int)$r['work_day_count'] ?></td>
    <td><?= htmlspecialchars(fmt_time($r['break_in'])) ?></td>
    <td><?= htmlspecialchars(fmt_time($r['break_out'])) ?></td>
    <td><?= htmlspecialchars($r['work_count']) ?></td>
    <td><?= htmlspecialchars($r['remark']) ?></td>
    <td><input type="checkbox" class="chk" disabled <?= $r['is_holiday'] ? 'checked' : '' ?>></td>
    <td><input type="checkbox" class="chk" disabled <?= $r['is_leave'] ? 'checked' : '' ?>></td>
    <td><?= htmlspecialchars($r['shift_name']) ?></td>
    <td><?= fmt_dmy($r['check_out_date']) ?></td>
    <td><?= htmlspecialchars($r['early_ot']) ?></td>
    <td><?= htmlspecialchars($r['late_ot']) ?></td>
    <td><?= htmlspecialchars($r['day_ot']) ?></td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>
<?php endif; ?>
</main>
</body>
</html>
