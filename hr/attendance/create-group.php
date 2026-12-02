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

$conn->query("CREATE TABLE IF NOT EXISTS attendance_groups (
    id INT AUTO_INCREMENT PRIMARY KEY,
    company_name VARCHAR(150) DEFAULT NULL,
    group_name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_group (group_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Seed if empty
$cnt = $conn->query("SELECT COUNT(*) AS c FROM attendance_groups");
$c = $cnt ? (int)$cnt->fetch_assoc()['c'] : 0;
if ($c === 0) {
    $seeds = ['All', 'General Shift', 'Evening Shift', 'WFH', 'WFH call center', 'Sipway Campus ALL', 'TEST'];
    $st = $conn->prepare("INSERT INTO attendance_groups (company_name, group_name) VALUES (?,?)");
    $co = 'Sipway Campus Pvt Ltd';
    foreach ($seeds as $g) {
        $st->bind_param("ss", $co, $g);
        $st->execute();
    }
    $st->close();
}

$companies = [];
$cr = @$conn->query("SELECT company_name FROM companies ORDER BY company_name");
if ($cr) while ($r = $cr->fetch_assoc()) $companies[] = $r['company_name'];
if (empty($companies)) {
    $companies = ['Sipway Campus Pvt Ltd', 'Sipway Higher Education Pvt Ltd', 'Sipway Online School', 'Sipway English Academy Pvt Ltd'];
}

$message = '';
$msgType = '';
$edit = null;

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $conn->query("DELETE FROM attendance_groups WHERE id=$id");
    header('Location: create-group.php?msg=deleted');
    exit;
}
if (isset($_GET['msg']) && $_GET['msg'] === 'deleted') {
    $message = 'Group deleted.';
    $msgType = 'success';
}

if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    $r = $conn->query("SELECT * FROM attendance_groups WHERE id=$id");
    if ($r && $r->num_rows) $edit = $r->fetch_assoc();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $company = trim($_POST['company_name'] ?? '');
    $group = trim($_POST['group_name'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    if ($group === '') {
        $message = 'Group Name is required.';
        $msgType = 'error';
    } else {
        if ($id > 0) {
            $st = $conn->prepare("UPDATE attendance_groups SET company_name=?, group_name=? WHERE id=?");
            $st->bind_param("ssi", $company, $group, $id);
            if ($st->execute()) {
                $message = 'Group updated.';
                $msgType = 'success';
                $edit = null;
            } else {
                $message = 'Update failed (name may already exist).';
                $msgType = 'error';
            }
            $st->close();
        } else {
            $st = $conn->prepare("INSERT INTO attendance_groups (company_name, group_name) VALUES (?,?)");
            $st->bind_param("ss", $company, $group);
            if ($st->execute()) {
                $message = 'Group saved.';
                $msgType = 'success';
            } else {
                $message = 'Save failed (name may already exist).';
                $msgType = 'error';
            }
            $st->close();
        }
    }
}

function v($arr, $key, $default = '') {
    if (!$arr) return $default;
    return isset($arr[$key]) && $arr[$key] !== null ? htmlspecialchars($arr[$key]) : $default;
}

$rows = [];
$r = $conn->query("SELECT * FROM attendance_groups ORDER BY id ASC");
if ($r) while ($row = $r->fetch_assoc()) $rows[] = $row;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Create Group | SMART HRIS™</title>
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
.container{max-width:720px;margin:0 auto;padding:22px 20px 50px}
.page-title{font-size:18px;font-weight:600;margin-bottom:18px;color:#1e293b;padding-bottom:10px;border-bottom:1px solid var(--border)}

.form-row{display:flex;align-items:center;gap:12px;margin-bottom:12px}
.form-row label{font-size:13px;font-weight:500;color:#334155;min-width:120px}
.form-row select,.form-row input{
    height:34px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;font-size:13px;font-family:inherit;background:#fff;min-width:260px
}

.btn-row{display:flex;gap:12px;margin:18px 0 20px}
.btn-box{
    width:72px;height:64px;border:none;border-radius:10px;color:#fff;cursor:pointer;font-family:inherit;
    display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;font-size:12px;font-weight:600;text-decoration:none
}
.btn-box i{font-size:18px}
.btn-green{background:#16a34a}.btn-green:hover{background:#15803d}
.btn-orange{background:#ea580c}.btn-orange:hover{background:#c2410c}

.alert{padding:10px 14px;border-radius:8px;margin-bottom:12px;font-size:13px}
.alert.success{background:#dcfce7;color:#166534}
.alert.error{background:#fee2e2;color:#991b1b}

.table-wrap{border:1px solid var(--border);border-radius:6px;overflow:hidden;max-width:520px}
table{width:100%;border-collapse:collapse;font-size:13px}
thead th{background:#3b6fd4;color:#fff;padding:11px 14px;text-align:left;font-weight:600}
tbody td{padding:10px 14px;border-bottom:1px solid #e8eef7}
tbody tr:nth-child(odd){background:#eef4fc}
tbody tr:nth-child(even){background:#f5f7fa}
.btn-del{background:#b91c1c;color:#fff;border:none;border-radius:4px;padding:3px 10px;font-size:11px;cursor:pointer;text-decoration:none}
.btn-edit{background:#1d4ed8;color:#fff;border:none;border-radius:4px;padding:3px 10px;font-size:11px;cursor:pointer;text-decoration:none;margin-left:4px}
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
<h1 class="page-title">Create Group</h1>

<?php if ($message): ?>
<div class="alert <?= $msgType ?>"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<form method="POST">
<input type="hidden" name="action" value="save">
<input type="hidden" name="id" value="<?= v($edit, 'id') ?>">

<div class="form-row">
    <label>Company Name</label>
    <select name="company_name">
        <option value="">-select-</option>
        <?php foreach ($companies as $c): ?>
        <option value="<?= htmlspecialchars($c) ?>" <?= v($edit, 'company_name') === $c ? 'selected' : '' ?>><?= htmlspecialchars($c) ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="form-row">
    <label>Group Name</label>
    <input type="text" name="group_name" value="<?= v($edit, 'group_name') ?>" required>
</div>

<div class="btn-row">
    <button type="submit" class="btn-box btn-green"><i class="fas fa-save"></i> Save</button>
    <a href="create-group.php" class="btn-box btn-orange"><i class="fas fa-file"></i> New</a>
</div>
</form>

<div class="table-wrap">
<table>
<thead>
<tr>
    <th>Group Name</th>
    <th>Actions</th>
</tr>
</thead>
<tbody>
<?php if (empty($rows)): ?>
<tr><td colspan="2" style="text-align:center;padding:20px;color:#94a3b8">No groups yet.</td></tr>
<?php else: foreach ($rows as $r): ?>
<tr>
    <td><?= htmlspecialchars($r['group_name']) ?></td>
    <td>
        <a class="btn-del" href="?delete=<?= (int)$r['id'] ?>" onclick="return confirm('Delete this group?')">Delete</a>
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
