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

/* ---------- helpers ---------- */
function emp_name_map($conn) {
    $map = [];
    $r = @$conn->query("SELECT emp_no, full_name, name_with_initials, first_name, last_name FROM employees");
    if ($r) while ($e = $r->fetch_assoc()) {
        $name = $e['full_name'] ?: $e['name_with_initials'] ?: trim(($e['first_name'] ?? '') . ' ' . ($e['last_name'] ?? ''));
        $map[$e['emp_no']] = $name ?: $e['emp_no'];
    }
    return $map;
}

function table_exists($conn, $name) {
    $name = $conn->real_escape_string($name);
    $r = @$conn->query("SHOW TABLES LIKE '$name'");
    return $r && $r->num_rows > 0;
}

$names = emp_name_map($conn);

// Employee list for filter
$employees = [];
foreach ($names as $no => $nm) {
    $employees[] = ['emp_no' => $no, 'label' => $no . ' | ' . $nm];
}
// also from attendance tables if employees empty
if (empty($employees)) {
    $r = @$conn->query("SELECT DISTINCT emp_no FROM attendance_records ORDER BY emp_no LIMIT 200");
    if ($r) while ($row = $r->fetch_assoc()) {
        $employees[] = ['emp_no' => $row['emp_no'], 'label' => $row['emp_no']];
    }
}

$employee  = trim($_POST['employee'] ?? $_GET['employee'] ?? '');
$from_date = $_POST['from_date'] ?? $_GET['from_date'] ?? '';
$to_date   = $_POST['to_date'] ?? $_GET['to_date'] ?? '';
$from_time = $_POST['from_time'] ?? '';
$to_time   = $_POST['to_time'] ?? '';
$searched  = ($_SERVER['REQUEST_METHOD'] === 'POST') || ($employee !== '' || $from_date !== '');

$emp_no_filter = $employee;
if (preg_match('/^(\S+)\s*\|/', $employee, $m)) $emp_no_filter = $m[1];

/**
 * Build unified punch rows from:
 *  1) unanalyzed_attendance (if table exists)
 *  2) manual_attendance (check in/out + break as separate punches)
 *  3) attendance_records (in_time / out_time on att_date)
 */
$results = [];

if ($searched) {
    // ---- 1) unanalyzed_attendance ----
    if (table_exists($conn, 'unanalyzed_attendance')) {
        $sql = "SELECT emp_no, emp_name, check_time, location, is_uploaded FROM unanalyzed_attendance WHERE 1=1";
        $params = []; $types = '';
        if ($emp_no_filter !== '') {
            $sql .= " AND emp_no = ?";
            $params[] = $emp_no_filter; $types .= 's';
        }
        if ($from_date !== '') { $sql .= " AND DATE(check_time) >= ?"; $params[] = $from_date; $types .= 's'; }
        if ($to_date !== '')   { $sql .= " AND DATE(check_time) <= ?"; $params[] = $to_date; $types .= 's'; }
        if ($from_time !== '') { $sql .= " AND TIME(check_time) >= ?"; $params[] = strlen($from_time)==5 ? $from_time.':00' : $from_time; $types .= 's'; }
        if ($to_time !== '')   { $sql .= " AND TIME(check_time) <= ?"; $params[] = strlen($to_time)==5 ? $to_time.':00' : $to_time; $types .= 's'; }
        $st = $conn->prepare($sql);
        if ($params) $st->bind_param($types, ...$params);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) {
            $results[] = [
                'emp_no' => $r['emp_no'],
                'emp_name' => $r['emp_name'] ?: ($names[$r['emp_no']] ?? $r['emp_no']),
                'check_time' => $r['check_time'],
                'location' => $r['location'] ?? '',
                'is_uploaded' => !empty($r['is_uploaded']) ? 'True' : 'False',
                'source' => 'unanalyzed',
            ];
        }
        $st->close();
    }

    // ---- 2) manual_attendance → expand punches ----
    if (table_exists($conn, 'manual_attendance')) {
        $sql = "SELECT * FROM manual_attendance WHERE 1=1";
        $params = []; $types = '';
        if ($emp_no_filter !== '') {
            $sql .= " AND emp_no = ?";
            $params[] = $emp_no_filter; $types .= 's';
        }
        // date filter on any of the date columns
        if ($from_date !== '') {
            $sql .= " AND (
                (check_in_date IS NOT NULL AND check_in_date >= ?) OR
                (check_out_date IS NOT NULL AND check_out_date >= ?) OR
                (break_in_date IS NOT NULL AND break_in_date >= ?) OR
                (break_out_date IS NOT NULL AND break_out_date >= ?)
            )";
            $params = array_merge($params, [$from_date, $from_date, $from_date, $from_date]);
            $types .= 'ssss';
        }
        if ($to_date !== '') {
            $sql .= " AND (
                (check_in_date IS NOT NULL AND check_in_date <= ?) OR
                (check_out_date IS NOT NULL AND check_out_date <= ?) OR
                (break_in_date IS NOT NULL AND break_in_date <= ?) OR
                (break_out_date IS NOT NULL AND break_out_date <= ?)
            )";
            $params = array_merge($params, [$to_date, $to_date, $to_date, $to_date]);
            $types .= 'ssss';
        }
        $st = $conn->prepare($sql);
        if ($params) $st->bind_param($types, ...$params);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) {
            $eno = $r['emp_no'];
            $ename = $names[$eno] ?? $eno;
            $pairs = [
                ['date' => $r['check_in_date'] ?? null,  'time' => $r['check_in_time'] ?? null,  'loc' => 'Manual IN'],
                ['date' => $r['check_out_date'] ?? null, 'time' => $r['check_out_time'] ?? null, 'loc' => 'Manual OUT'],
                ['date' => $r['break_in_date'] ?? null,  'time' => $r['break_in_time'] ?? null,  'loc' => 'Break IN'],
                ['date' => $r['break_out_date'] ?? null, 'time' => $r['break_out_time'] ?? null, 'loc' => 'Break OUT'],
            ];
            foreach ($pairs as $p) {
                if (empty($p['date']) || empty($p['time'])) continue;
                if ($from_date && $p['date'] < $from_date) continue;
                if ($to_date && $p['date'] > $to_date) continue;
                $t = $p['time'];
                if ($from_time && $t < (strlen($from_time)==5 ? $from_time.':00' : $from_time)) continue;
                if ($to_time && $t > (strlen($to_time)==5 ? $to_time.':00' : $to_time)) continue;
                $results[] = [
                    'emp_no' => $eno,
                    'emp_name' => $ename,
                    'check_time' => $p['date'] . ' ' . $t,
                    'location' => $p['loc'],
                    'is_uploaded' => 'True',
                    'source' => 'manual',
                ];
            }
        }
        $st->close();
    }

    // ---- 3) attendance_records → in_time / out_time ----
    if (table_exists($conn, 'attendance_records')) {
        $sql = "SELECT emp_no, att_date, in_time, out_time, shift_name, remark FROM attendance_records WHERE 1=1";
        $params = []; $types = '';
        if ($emp_no_filter !== '') {
            $sql .= " AND emp_no = ?";
            $params[] = $emp_no_filter; $types .= 's';
        }
        if ($from_date !== '') { $sql .= " AND att_date >= ?"; $params[] = $from_date; $types .= 's'; }
        if ($to_date !== '')   { $sql .= " AND att_date <= ?"; $params[] = $to_date; $types .= 's'; }
        $st = $conn->prepare($sql);
        if ($params) $st->bind_param($types, ...$params);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) {
            $eno = $r['emp_no'];
            $ename = $names[$eno] ?? $eno;
            $loc = $r['shift_name'] ?: ($r['remark'] ?: 'Attendance');
            foreach ([['in_time', 'IN'], ['out_time', 'OUT']] as $col) {
                $t = $r[$col[0]] ?? null;
                if (empty($t) || $t === '00:00:00') continue;
                if ($from_time && $t < (strlen($from_time)==5 ? $from_time.':00' : $from_time)) continue;
                if ($to_time && $t > (strlen($to_time)==5 ? $to_time.':00' : $to_time)) continue;
                $results[] = [
                    'emp_no' => $eno,
                    'emp_name' => $ename,
                    'check_time' => $r['att_date'] . ' ' . $t,
                    'location' => $loc . ' (' . $col[1] . ')',
                    'is_uploaded' => 'True',
                    'source' => 'records',
                ];
            }
        }
        $st->close();
    }

    // sort by check_time
    usort($results, function ($a, $b) {
        return strcmp($a['check_time'] ?? '', $b['check_time'] ?? '');
    });
}

function fmt_check_time($dt) {
    if (empty($dt)) return '';
    $t = strtotime($dt);
    if (!$t) return htmlspecialchars($dt);
    return date('Y-m-d h:i A', $t);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>UnAnalyzed Attendance Data | SMART HRIS™</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<style>
:root{--nav-bg:#1a2332;--page-bg:#f8fafc;--accent:#3b82f6;--border:#e2e8f0}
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
.container{max-width:1100px;margin:0 auto;padding:22px 20px 50px}
.page-title{font-size:18px;font-weight:600;margin-bottom:20px;color:#1e293b;padding-bottom:10px;border-bottom:1px solid var(--border)}
.filters{margin-bottom:20px}
.emp-row{display:flex;align-items:center;gap:12px;margin-bottom:18px;flex-wrap:wrap}
.emp-row label{font-size:13px;font-weight:500;color:#334155}
.emp-row input{height:34px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;font-size:13px;min-width:260px;font-family:inherit}
.range-row{display:flex;gap:48px;flex-wrap:wrap;margin-bottom:16px}
.range-block label.section{display:block;font-size:13px;font-weight:600;color:#334155;margin-bottom:10px}
.range-grid{display:grid;grid-template-columns:80px 1fr;gap:8px 12px;align-items:center}
.range-grid span{font-size:13px;color:#475569}
.range-grid input{height:34px;border:1px solid #cbd5e1;border-radius:6px;padding:0 10px;font-size:13px;font-family:inherit}
.btn-search{height:36px;padding:0 22px;background:#ea580c;color:#fff;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit}
.btn-search:hover{background:#c2410c}
.table-wrap{overflow-x:auto;border:1px solid var(--border);border-radius:8px}
table{width:100%;border-collapse:collapse;font-size:13px;min-width:700px}
thead th{background:#3b6fd4;color:#fff;padding:12px 14px;text-align:left;font-weight:600}
tbody td{padding:10px 14px;border-bottom:1px solid #e8eef7}
tbody tr:nth-child(odd){background:#eef4fc}
tbody tr:nth-child(even){background:#f5f7fa}
.empty{text-align:center;padding:28px;color:#94a3b8}
.info{font-size:12px;color:#64748b;margin-bottom:10px}
@media(max-width:700px){.search-nav,.welcome{display:none}.range-row{gap:20px}}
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
<h1 class="page-title">UnAnalyzed Attendance Data</h1>

<form method="POST" class="filters">
    <div class="emp-row">
        <label>Select Employee :</label>
        <input type="text" name="employee" list="empList" value="<?= htmlspecialchars($employee) ?>" placeholder="Emp no | Name" autocomplete="off">
        <datalist id="empList">
            <?php foreach ($employees as $e): ?>
            <option value="<?= htmlspecialchars($e['label']) ?>">
            <?php endforeach; ?>
        </datalist>
    </div>
    <div class="range-row">
        <div class="range-block">
            <label class="section">Date Range :</label>
            <div class="range-grid">
                <span>From Date</span>
                <input type="date" name="from_date" value="<?= htmlspecialchars($from_date) ?>">
                <span>To Date</span>
                <input type="date" name="to_date" value="<?= htmlspecialchars($to_date) ?>">
            </div>
        </div>
        <div class="range-block">
            <label class="section">Time Range :</label>
            <div class="range-grid">
                <span>From Time</span>
                <input type="time" name="from_time" value="<?= htmlspecialchars($from_time) ?>">
                <span>To Time</span>
                <input type="time" name="to_time" value="<?= htmlspecialchars($to_time) ?>">
            </div>
        </div>
    </div>
    <button type="submit" class="btn-search">search</button>
</form>

<?php if ($searched): ?>
<p class="info">Sources: unanalyzed_attendance · manual_attendance · attendance_records — <?= count($results) ?> punch(es)</p>
<div class="table-wrap">
<table>
<thead>
<tr>
    <th>Employee No</th>
    <th>Employee Name</th>
    <th>CHECK TIME</th>
    <th>Location</th>
    <th>Is Uploaded</th>
</tr>
</thead>
<tbody>
<?php if (empty($results)): ?>
<tr><td colspan="5" class="empty">No records found for the selected filters.</td></tr>
<?php else: foreach ($results as $r): ?>
<tr>
    <td><?= htmlspecialchars($r['emp_no'] ?? '') ?></td>
    <td><?= htmlspecialchars($r['emp_name'] ?? '') ?></td>
    <td><?= fmt_check_time($r['check_time'] ?? '') ?></td>
    <td><?= htmlspecialchars($r['location'] ?? '') ?></td>
    <td><?= htmlspecialchars($r['is_uploaded'] ?? 'True') ?></td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>
<?php endif; ?>
</main>
</body>
</html>
