<?php
session_start();
// Support both folder layouts: hr/attendance and root/attendance
$db_ok = false;
if (file_exists(__DIR__ . '/../../config/db.php')) {
    require_once __DIR__ . '/../../config/db.php';
    $conn = getDB();
    $db_ok = true;
} elseif (file_exists(__DIR__ . '/../config/db.php')) {
    require_once __DIR__ . '/../config/db.php';
    $conn = getDB();
    $db_ok = true;
} elseif (file_exists(__DIR__ . '/../db_connect.php')) {
    include __DIR__ . '/../db_connect.php';
    $db_ok = isset($conn);
}
if (!$db_ok || !isset($conn)) {
    die('Database connection not found. Expected config/db.php with getDB().');
}

$conn->query("CREATE TABLE IF NOT EXISTS unanalyzed_attendance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    emp_no VARCHAR(50) DEFAULT NULL,
    emp_name VARCHAR(150) DEFAULT NULL,
    check_time DATETIME DEFAULT NULL,
    location VARCHAR(150) DEFAULT NULL,
    is_uploaded TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_emp (emp_no),
    INDEX idx_check (check_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Seed sample data if empty (demo)
$chk = $conn->query("SELECT COUNT(*) AS c FROM unanalyzed_attendance");
$row = $chk ? $chk->fetch_assoc() : ['c' => 0];
if ((int)$row['c'] === 0) {
    $samples = [
        ['91', 'H M Theekshana Nipun Jayawardhana', '2026-11-03 07:53:00', 'Sipway Campus', 1],
        ['91', 'H M Theekshana Nipun Jayawardhana', '2026-11-03 17:15:00', 'Sipway Campus', 1],
        ['91', 'H M Theekshana Nipun Jayawardhana', '2026-11-06 08:03:00', 'Sipway Campus', 1],
        ['91', 'H M Theekshana Nipun Jayawardhana', '2026-11-06 17:05:00', 'Sipway Campus', 1],
        ['91', 'H M Theekshana Nipun Jayawardhana', '2026-11-09 08:02:00', 'Sipway Campus', 1],
        ['91', 'H M Theekshana Nipun Jayawardhana', '2026-11-09 12:25:00', 'Sipway Campus', 1],
        ['91', 'H M Theekshana Nipun Jayawardhana', '2026-11-09 16:30:00', 'Sipway Campus', 1],
        ['91', 'H M Theekshana Nipun Jayawardhana', '2026-11-09 17:05:00', 'Sipway Campus', 1],
        ['91', 'H M Theekshana Nipun Jayawardhana', '2026-11-17 08:05:00', 'Sipway Campus', 1],
        ['91', 'H M Theekshana Nipun Jayawardhana', '2026-11-17 09:19:00', 'Sipway Campus', 1],
        ['91', 'H M Theekshana Nipun Jayawardhana', '2026-11-25 07:56:00', 'Sipway Campus', 1],
    ];
    $st = $conn->prepare("INSERT INTO unanalyzed_attendance (emp_no, emp_name, check_time, location, is_uploaded) VALUES (?,?,?,?,?)");
    foreach ($samples as $s) {
        $st->bind_param("ssssi", $s[0], $s[1], $s[2], $s[3], $s[4]);
        $st->execute();
    }
    $st->close();
}

// Employee list for datalist
$employees = [];
$er = @$conn->query("SELECT emp_no, full_name, name_with_initials, first_name, last_name FROM employees ORDER BY emp_no LIMIT 500");
if ($er) {
    while ($e = $er->fetch_assoc()) {
        $name = $e['full_name'] ?: $e['name_with_initials'] ?: trim(($e['first_name'] ?? '') . ' ' . ($e['last_name'] ?? ''));
        $employees[] = ['emp_no' => $e['emp_no'], 'label' => $e['emp_no'] . ' | ' . ($name ?: $e['emp_no'])];
    }
}
if (empty($employees)) {
    $employees[] = ['emp_no' => '91', 'label' => '91 | H M Theekshana Nipun'];
}

$employee = trim($_POST['employee'] ?? $_GET['employee'] ?? '');
$from_date = $_POST['from_date'] ?? $_GET['from_date'] ?? '';
$to_date = $_POST['to_date'] ?? $_GET['to_date'] ?? '';
$from_time = $_POST['from_time'] ?? '';
$to_time = $_POST['to_time'] ?? '';
$searched = ($_SERVER['REQUEST_METHOD'] === 'POST') || ($employee !== '' || $from_date !== '');

$results = [];
if ($searched) {
    $sql = "SELECT * FROM unanalyzed_attendance WHERE 1=1";
    $params = []; $types = '';

    if ($employee !== '') {
        // accept "91 | Name" or just "91"
        $emp_no = $employee;
        if (preg_match('/^(\S+)\s*\|/', $employee, $m)) $emp_no = $m[1];
        $sql .= " AND (emp_no = ? OR emp_name LIKE ? OR CONCAT(emp_no,' | ',emp_name) LIKE ?)";
        $like = '%' . $employee . '%';
        $params[] = $emp_no; $params[] = $like; $params[] = $like;
        $types .= 'sss';
    }
    if ($from_date !== '') {
        $sql .= " AND DATE(check_time) >= ?";
        $params[] = $from_date;
        $types .= 's';
    }
    if ($to_date !== '') {
        $sql .= " AND DATE(check_time) <= ?";
        $params[] = $to_date;
        $types .= 's';
    }
    if ($from_time !== '') {
        $sql .= " AND TIME(check_time) >= ?";
        $params[] = $from_time . (strlen($from_time) === 5 ? ':00' : '');
        $types .= 's';
    }
    if ($to_time !== '') {
        $sql .= " AND TIME(check_time) <= ?";
        $params[] = $to_time . (strlen($to_time) === 5 ? ':00' : '');
        $types .= 's';
    }
    $sql .= " ORDER BY check_time ASC LIMIT 1000";

    $st = $conn->prepare($sql);
    if ($params) $st->bind_param($types, ...$params);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) $results[] = $r;
    $st->close();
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

.btn-search{height:36px;padding:0 22px;background:#ea580c;color:#fff;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;margin-top:4px}
.btn-search:hover{background:#c2410c}

.table-wrap{overflow-x:auto;border:1px solid var(--border);border-radius:8px}
table{width:100%;border-collapse:collapse;font-size:13px;min-width:700px}
thead th{background:#3b6fd4;color:#fff;padding:12px 14px;text-align:left;font-weight:600}
tbody td{padding:10px 14px;border-bottom:1px solid #e8eef7}
tbody tr:nth-child(odd){background:#eef4fc}
tbody tr:nth-child(even){background:#f5f7fa}
.empty{text-align:center;padding:28px;color:#94a3b8}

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
    <td><?= !empty($r['is_uploaded']) ? 'True' : 'False' ?></td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>
<?php endif; ?>
</main>
</body>
</html>
