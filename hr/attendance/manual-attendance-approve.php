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

function ensure_col($conn, $table, $col, $def) {
    $c = @$conn->query("SHOW COLUMNS FROM `$table` LIKE '$col'");
    if ($c && $c->num_rows == 0) {
        @$conn->query("ALTER TABLE `$table` ADD COLUMN $def");
    }
}

function col_map($conn, $table) {
    $cols = [];
    $r = @$conn->query("SHOW COLUMNS FROM `$table`");
    if ($r) while ($row = $r->fetch_assoc()) $cols[strtolower($row['Field'])] = $row['Field'];
    $pick = function(array $candidates) use ($cols) {
        foreach ($candidates as $c) {
            if (isset($cols[strtolower($c)])) return $cols[strtolower($c)];
        }
        return null;
    };
    return [
        'id'     => $pick(['id']),
        'emp_no' => $pick(['emp_no','employee_no','empno','employee_id']),
        'emp_name'=> $pick(['emp_name','employee_name','name','full_name']),
        'date'   => $pick(['check_in_date','attendance_date','att_date','date','work_date','punch_date','day_date']),
        'out_date'=> $pick(['check_out_date','checkout_date','out_date']),
        'in'     => $pick(['check_in_time','in_time','checkin_time','check_in','intime','time_in']),
        'out'    => $pick(['check_out_time','out_time','checkout_time','check_out','outtime','time_out']),
        'bin'    => $pick(['break_in_time','breakin_time','break_in']),
        'bout'   => $pick(['break_out_time','breakout_time','break_out']),
        'status' => $pick(['status','approve_status','approval_status']),
        'remark' => $pick(['remarks','remark','note','comments']),
        'approved_by' => $pick(['approved_by','approve_by']),
        'approved_at' => $pick(['approved_at','approve_at','approved_on']),
    ];
}

// Prefer manual_attendance; fallback create
if (!table_exists($conn, 'manual_attendance')) {
    $conn->query("CREATE TABLE IF NOT EXISTS manual_attendance (
        id INT AUTO_INCREMENT PRIMARY KEY,
        emp_no VARCHAR(50) DEFAULT NULL,
        emp_name VARCHAR(150) DEFAULT NULL,
        attendance_date DATE DEFAULT NULL,
        in_time TIME DEFAULT NULL,
        out_time TIME DEFAULT NULL,
        breakin_time TIME DEFAULT NULL,
        breakout_time TIME DEFAULT NULL,
        status VARCHAR(50) DEFAULT 'Pending',
        remark VARCHAR(255) DEFAULT NULL,
        approved_by VARCHAR(100) DEFAULT NULL,
        approved_at DATETIME DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(emp_no), INDEX(attendance_date), INDEX(status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

// Ensure approval columns exist (safe)
ensure_col($conn, 'manual_attendance', 'status', "status VARCHAR(50) DEFAULT 'Pending'");
ensure_col($conn, 'manual_attendance', 'approved_by', "approved_by VARCHAR(100) DEFAULT NULL");
ensure_col($conn, 'manual_attendance', 'approved_at', "approved_at DATETIME DEFAULT NULL");
ensure_col($conn, 'manual_attendance', 'emp_name', "emp_name VARCHAR(150) DEFAULT NULL");
ensure_col($conn, 'manual_attendance', 'remark', "remark VARCHAR(255) DEFAULT NULL");

$CM = col_map($conn, 'manual_attendance');
// if still no date col, add attendance_date
if (empty($CM['date'])) {
    ensure_col($conn, 'manual_attendance', 'attendance_date', "attendance_date DATE DEFAULT NULL");
    $CM = col_map($conn, 'manual_attendance');
}
$COL_DATE = $CM['date'] ?: 'attendance_date';
$COL_EMP  = $CM['emp_no'] ?: 'emp_no';
$COL_NAME = $CM['emp_name'] ?: 'emp_name';
$COL_IN   = $CM['in'] ?: 'in_time';
$COL_OUT  = $CM['out'] ?: 'out_time';
$COL_BIN  = $CM['bin'] ?: 'breakin_time';
$COL_BOUT = $CM['bout'] ?: 'breakout_time';
$COL_ST   = $CM['status'] ?: 'status';
$COL_RMK  = $CM['remark'] ?: 'remark';
$COL_ABY  = $CM['approved_by'] ?: 'approved_by';
$COL_AAT  = $CM['approved_at'] ?: 'approved_at';
$COL_ID   = $CM['id'] ?: 'id';


$message = '';
$msgType = '';

// Approve / Reject
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['approve', 'reject'], true)) {
    $ids = $_POST['ids'] ?? [];
    if (!is_array($ids)) $ids = [];
    $ids = array_filter(array_map('intval', $ids));
    $newStatus = ($_POST['action'] === 'approve') ? 'Approved' : 'Rejected';
    $by = 'Sameera';

    if (empty($ids)) {
        $message = 'Select at least one record.';
        $msgType = 'error';
    } else {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        $st = $conn->prepare("UPDATE manual_attendance SET `$COL_ST`=?, `$COL_ABY`=?, `$COL_AAT`=NOW() WHERE `$COL_ID` IN ($placeholders) AND (`$COL_ST` IS NULL OR `$COL_ST`='Pending' OR `$COL_ST`='pending' OR `$COL_ST`='')");
        $st->bind_param('ss' . $types, $newStatus, $by, ...$ids);
        $st->execute();
        $n = $st->affected_rows;
        $st->close();

        // On approve, also push into attendance_records if table exists (column-safe)
        if ($newStatus === 'Approved' && table_exists($conn, 'attendance_records') && $n > 0) {
            $arCols = [];
            $cr = @$conn->query("SHOW COLUMNS FROM attendance_records");
            if ($cr) while ($c = $cr->fetch_assoc()) $arCols[strtolower($c['Field'])] = $c['Field'];
            $pickAr = function(array $cands) use ($arCols) {
                foreach ($cands as $c) if (isset($arCols[strtolower($c)])) return $arCols[strtolower($c)];
                return null;
            };
            $arEmp  = $pickAr(['emp_no','employee_no','empno']);
            $arDate = $pickAr(['check_in_date','attendance_date','att_date','date','work_date']);
            $arIn   = $pickAr(['check_in_time','in_time','checkin_time','time_in']);
            $arOut  = $pickAr(['check_out_time','out_time','checkout_time','time_out']);
            $arBin  = $pickAr(['break_in_time','breakin_time','break_in']);
            $arBout = $pickAr(['break_out_time','breakout_time','break_out']);
            $arSt   = $pickAr(['status','att_status','record_status']);

            $idList = implode(',', $ids);
            $rows = $conn->query("SELECT * FROM manual_attendance WHERE `$COL_ID` IN ($idList) AND `$COL_ST`='Approved'");
            if ($rows && $arEmp && $arDate) {
                while ($r = $rows->fetch_assoc()) {
                    $eno = $r[$COL_EMP] ?? '';
                    $ad  = $r[$COL_DATE] ?? null;
                    if (!$eno || !$ad) continue;
                    $fields = []; $values = [];
                    $fields[] = "`$arEmp`";  $values[] = "'".$conn->real_escape_string($eno)."'";
                    $fields[] = "`$arDate`"; $values[] = "'".$conn->real_escape_string($ad)."'";
                    if ($arIn)   { $fields[] = "`$arIn`";   $v = $r[$COL_IN] ?? null;  $values[] = $v !== null && $v !== '' ? "'".$conn->real_escape_string($v)."'" : "NULL"; }
                    if ($arOut)  { $fields[] = "`$arOut`";  $v = $r[$COL_OUT] ?? null; $values[] = $v !== null && $v !== '' ? "'".$conn->real_escape_string($v)."'" : "NULL"; }
                    if ($arBin)  { $fields[] = "`$arBin`";  $v = $r[$COL_BIN] ?? null; $values[] = $v !== null && $v !== '' ? "'".$conn->real_escape_string($v)."'" : "NULL"; }
                    if ($arBout) { $fields[] = "`$arBout`"; $v = $r[$COL_BOUT] ?? null;$values[] = $v !== null && $v !== '' ? "'".$conn->real_escape_string($v)."'" : "NULL"; }
                    if ($arSt)   { $fields[] = "`$arSt`";   $values[] = "'Manual'"; }

                    $upd = [];
                    if ($arIn)  $upd[] = "`$arIn`=VALUES(`$arIn`)";
                    if ($arOut) $upd[] = "`$arOut`=VALUES(`$arOut`)";
                    if ($arBin) $upd[] = "`$arBin`=VALUES(`$arBin`)";
                    if ($arBout)$upd[] = "`$arBout`=VALUES(`$arBout`)";
                    if ($arSt)  $upd[] = "`$arSt`=VALUES(`$arSt`)";

                    $sqlIns = "INSERT INTO attendance_records (".implode(',', $fields).") VALUES (".implode(',', $values).")";
                    if ($upd) $sqlIns .= " ON DUPLICATE KEY UPDATE ".implode(',', $upd);
                    @$conn->query($sqlIns);
                }
            }
        }

        $message = "$newStatus applied to $n record(s).";
        $msgType = 'success';
    }
}

// Search filters
$emp = trim($_POST['employee'] ?? $_GET['employee'] ?? '');
$from = $_POST['from_date'] ?? $_GET['from_date'] ?? '';
$to = $_POST['to_date'] ?? $_GET['to_date'] ?? '';
$statusFilter = $_POST['status'] ?? $_GET['status'] ?? 'Pending';
$searched = $_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['search']);

$results = [];
if ($searched || true) {
    // JOIN employees so name always comes from employees table when possible
    $sql = "SELECT m.*,
            COALESCE(
                NULLIF(TRIM(e.full_name), ''),
                NULLIF(TRIM(e.name_with_initials), ''),
                NULLIF(TRIM(e.office_use_name), ''),
                NULLIF(TRIM(CONCAT_WS(' ', e.first_name, e.middle_name, e.last_name)), ''),
                NULLIF(TRIM(m.`$COL_NAME`), ''),
                m.`$COL_EMP`
            ) AS display_name
        FROM manual_attendance m
        LEFT JOIN employees e ON e.emp_no = m.`$COL_EMP`
        WHERE 1=1";
    $params = []; $types = '';
    if ($statusFilter !== '' && $statusFilter !== 'All') {
        $sql .= " AND (m.`$COL_ST`=? OR (?='Pending' AND (m.`$COL_ST` IS NULL OR m.`$COL_ST`='')))";
        $params[] = $statusFilter; $params[] = $statusFilter; $types .= 'ss';
    }
    if ($emp !== '') {
        $eno = $emp;
        if (preg_match('/^(\S+)\s*\|/', $emp, $m2)) $eno = $m2[1];
        $sql .= " AND (m.`$COL_EMP`=? OR m.`$COL_NAME` LIKE ? OR e.full_name LIKE ? OR e.name_with_initials LIKE ?)";
        $like = '%'.$emp.'%';
        $params[] = $eno; $params[] = $like; $params[] = $like; $params[] = $like; $types .= 'ssss';
    }
    if ($from !== '') { $sql .= " AND m.`$COL_DATE`>=?"; $params[] = $from; $types .= 's'; }
    if ($to !== '') { $sql .= " AND m.`$COL_DATE`<=?"; $params[] = $to; $types .= 's'; }
    $sql .= " ORDER BY m.`$COL_DATE` DESC, m.`$COL_ID` DESC LIMIT 300";
    $st = $conn->prepare($sql);
    if ($params) $st->bind_param($types, ...$params);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) $results[] = $r;
    $st->close();
}

// Employee list
$empList = [];
$er = @$conn->query("SELECT emp_no, full_name, name_with_initials, office_use_name, first_name, middle_name, last_name FROM employees ORDER BY emp_no LIMIT 2000");
if ($er) while ($e = $er->fetch_assoc()) {
    $name = $e['full_name']
        ?: $e['name_with_initials']
        ?: $e['office_use_name']
        ?: trim(($e['first_name']??'').' '.($e['middle_name']??'').' '.($e['last_name']??''));
    $empList[] = $e['emp_no'].' | '.trim(preg_replace('/\s+/', ' ', $name ?: $e['emp_no']));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manual Attendance Approve | SMART HRIS™</title>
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
.container{max-width:1100px;margin:0 auto;padding:22px 18px 50px}
.page-title{font-size:18px;font-weight:600;margin-bottom:16px;color:#1e293b;padding-bottom:10px;border-bottom:1px solid var(--border)}

.filters{display:flex;flex-wrap:wrap;gap:12px 16px;align-items:flex-end;margin-bottom:16px}
.fld{display:flex;flex-direction:column;gap:4px}
.fld label{font-size:12px;font-weight:500;color:#64748b}
.fld input,.fld select{height:36px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;font-size:13px;font-family:inherit;background:#fff;min-width:160px}
.btn-search{height:36px;padding:0 18px;background:#0ea5e9;color:#fff;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit}
.btn-search:hover{background:#0284c7}
.btn-approve{height:36px;padding:0 16px;background:#16a34a;color:#fff;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit}
.btn-approve:hover{background:#15803d}
.btn-reject{height:36px;padding:0 16px;background:#dc2626;color:#fff;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit}
.btn-reject:hover{background:#b91c1c}
.actions{display:flex;gap:10px;margin-bottom:12px;flex-wrap:wrap}

.alert{padding:10px 14px;border-radius:8px;margin-bottom:12px;font-size:13px}
.alert.success{background:#dcfce7;color:#166534}
.alert.error{background:#fee2e2;color:#991b1b}

.table-wrap{border:1px solid var(--border);border-radius:8px;overflow:auto}
table{width:100%;border-collapse:collapse;font-size:12.5px;min-width:900px}
thead th{background:#3b6fd4;color:#fff;padding:10px 12px;text-align:left;white-space:nowrap}
tbody td{padding:9px 12px;border-bottom:1px solid #f1f5f9}
tr:nth-child(even){background:#f8fafc}
.badge{display:inline-block;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600}
.badge.pending{background:#fef3c7;color:#92400e}
.badge.approved{background:#dcfce7;color:#166534}
.badge.rejected{background:#fee2e2;color:#991b1b}
.count{margin-top:8px;font-size:12px;color:#64748b}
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
<h1 class="page-title">Manual Attendance Approve</h1>

<?php if ($message): ?>
<div class="alert <?= $msgType ?>"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<form method="GET" class="filters">
<input type="hidden" name="search" value="1">
<div class="fld">
    <label>Employee</label>
    <input type="text" name="employee" list="empList" value="<?= htmlspecialchars($emp) ?>" placeholder="Emp no | Name" autocomplete="off">
    <datalist id="empList">
        <?php foreach ($empList as $l): ?>
        <option value="<?= htmlspecialchars($l) ?>">
        <?php endforeach; ?>
    </datalist>
</div>
<div class="fld">
    <label>From Date</label>
    <input type="date" name="from_date" value="<?= htmlspecialchars($from) ?>">
</div>
<div class="fld">
    <label>To Date</label>
    <input type="date" name="to_date" value="<?= htmlspecialchars($to) ?>">
</div>
<div class="fld">
    <label>Status</label>
    <select name="status">
        <?php foreach (['Pending','Approved','Rejected','All'] as $s): ?>
        <option value="<?= $s ?>" <?= $statusFilter===$s?'selected':'' ?>><?= $s ?></option>
        <?php endforeach; ?>
    </select>
</div>
<button type="submit" class="btn-search"><i class="fas fa-search"></i> Search</button>
</form>

<form method="POST" id="approveForm">
<div class="actions">
    <button type="submit" name="action" value="approve" class="btn-approve" onclick="return confirm('Approve selected records?')"><i class="fas fa-check"></i> Approve Selected</button>
    <button type="submit" name="action" value="reject" class="btn-reject" onclick="return confirm('Reject selected records?')"><i class="fas fa-times"></i> Reject Selected</button>
</div>

<div class="table-wrap">
<table>
<thead>
<tr>
    <th><input type="checkbox" id="chkAll" onclick="document.querySelectorAll('.row-chk').forEach(c=>c.checked=this.checked)"></th>
    <th>Emp No</th>
    <th>Name</th>
    <th>Date</th>
    <th>In</th>
    <th>Out</th>
    <th>Break In</th>
    <th>Break Out</th>
    <th>Status</th>
    <th>Remark</th>
    <th>Approved By</th>
</tr>
</thead>
<tbody>
<?php if (empty($results)): ?>
<tr><td colspan="11" style="text-align:center;padding:24px;color:#94a3b8">No records found.</td></tr>
<?php else: foreach ($results as $r):
    $stVal = $r[$COL_ST] ?? 'Pending';
    $st = strtolower($stVal ?: 'pending');
    $badge = $st === 'approved' ? 'approved' : ($st === 'rejected' ? 'rejected' : 'pending');
    $rid = (int)($r[$COL_ID] ?? 0);
?>
<tr>
    <td>
        <?php if ($badge === 'pending'): ?>
        <input type="checkbox" class="row-chk" name="ids[]" value="<?= $rid ?>">
        <?php endif; ?>
    </td>
    <td><?= htmlspecialchars($r[$COL_EMP] ?? '') ?></td>
    <td><?= htmlspecialchars($r['display_name'] ?? $r[$COL_NAME] ?? '') ?></td>
    <td><?= htmlspecialchars($r[$COL_DATE] ?? '') ?></td>
    <td><?= htmlspecialchars($r[$COL_IN] ?? '') ?></td>
    <td><?= htmlspecialchars($r[$COL_OUT] ?? '') ?></td>
    <td><?= htmlspecialchars($r[$COL_BIN] ?? '') ?></td>
    <td><?= htmlspecialchars($r[$COL_BOUT] ?? '') ?></td>
    <td><span class="badge <?= $badge ?>"><?= htmlspecialchars($stVal ?: 'Pending') ?></span></td>
    <td><?= htmlspecialchars($r[$COL_RMK] ?? '') ?></td>
    <td><?= htmlspecialchars($r[$COL_ABY] ?? '') ?></td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>
<p class="count"><?= count($results) ?> record(s)</p>
</form>
</main>
</body>
</html>
