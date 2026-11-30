<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
$conn = getDB();

$conn->query("CREATE TABLE IF NOT EXISTS customers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    company_name VARCHAR(150) DEFAULT NULL,
    customer_reg_no VARCHAR(50) DEFAULT NULL,
    system_ref_code VARCHAR(50) DEFAULT NULL,
    customer_name VARCHAR(200) NOT NULL,
    address VARCHAR(255) DEFAULT NULL,
    street VARCHAR(150) DEFAULT NULL,
    city VARCHAR(100) DEFAULT NULL,
    district VARCHAR(100) DEFAULT NULL,
    province VARCHAR(100) DEFAULT NULL,
    country VARCHAR(100) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$message = '';
$msgType = '';
$edit = null;

// Companies for dropdown
$companies = [];
$cr = @$conn->query("SELECT company_name FROM companies ORDER BY company_name");
if ($cr) while ($c = $cr->fetch_assoc()) $companies[] = $c['company_name'];
if (empty($companies)) {
    $companies = [
        'Sipway Campus Pvt Ltd',
        'Sipway Higher Education Pvt Ltd',
        'Sipway Online School',
        'Sipway English Academy Pvt Ltd',
    ];
}

// Delete
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $conn->query("DELETE FROM customers WHERE id = $id");
    $message = 'Customer deleted successfully!';
    $msgType = 'success';
}

// Edit load
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    $res = $conn->query("SELECT * FROM customers WHERE id = $id");
    if ($res && $res->num_rows > 0) $edit = $res->fetch_assoc();
}

// Save
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $company = trim($_POST['company_name'] ?? '');
    $reg_no = trim($_POST['customer_reg_no'] ?? '');
    $sys_ref = trim($_POST['system_ref_code'] ?? '');
    $name = trim($_POST['customer_name'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $street = trim($_POST['street'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $district = trim($_POST['district'] ?? '');
    $province = trim($_POST['province'] ?? '');
    $country = trim($_POST['country'] ?? '');
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

    if ($name === '') {
        $message = 'Customer Name is required!';
        $msgType = 'error';
    } else {
        if ($id > 0) {
            $st = $conn->prepare("UPDATE customers SET company_name=?, customer_reg_no=?, system_ref_code=?, customer_name=?, address=?, street=?, city=?, district=?, province=?, country=? WHERE id=?");
            $st->bind_param("ssssssssssi", $company, $reg_no, $sys_ref, $name, $address, $street, $city, $district, $province, $country, $id);
            if ($st->execute()) {
                $message = 'Customer updated successfully!';
                $msgType = 'success';
                $edit = null;
            } else {
                $message = 'Update failed: ' . $conn->error;
                $msgType = 'error';
            }
            $st->close();
        } else {
            if ($reg_no === '') {
                $r = $conn->query("SELECT MAX(id) as m FROM customers");
                $mx = $r ? $r->fetch_assoc() : ['m' => 0];
                $reg_no = 'CUS' . str_pad(((int)($mx['m'] ?? 0)) + 1, 4, '0', STR_PAD_LEFT);
            }
            $st = $conn->prepare("INSERT INTO customers (company_name, customer_reg_no, system_ref_code, customer_name, address, street, city, district, province, country) VALUES (?,?,?,?,?,?,?,?,?,?)");
            $st->bind_param("ssssssssss", $company, $reg_no, $sys_ref, $name, $address, $street, $city, $district, $province, $country);
            if ($st->execute()) {
                $message = 'Customer saved successfully!';
                $msgType = 'success';
            } else {
                $message = 'Save failed: ' . $conn->error;
                $msgType = 'error';
            }
            $st->close();
        }
    }
}

// Search
$filter_company = trim($_POST['filter_company'] ?? $_GET['filter_company'] ?? '');
$filter_reg = trim($_POST['filter_reg'] ?? $_GET['filter_reg'] ?? '');
$searched = ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'search')
         || $filter_company !== '' || $filter_reg !== '';

$results = [];
$sql = "SELECT * FROM customers WHERE 1=1";
$params = []; $types = '';
if ($filter_company !== '') { $sql .= " AND company_name=?"; $params[] = $filter_company; $types .= 's'; }
if ($filter_reg !== '') { $sql .= " AND customer_reg_no LIKE ?"; $params[] = '%'.$filter_reg.'%'; $types .= 's'; }
$sql .= " ORDER BY id DESC LIMIT 200";
$st = $conn->prepare($sql);
if ($params) $st->bind_param($types, ...$params);
$st->execute();
$res = $st->get_result();
while ($row = $res->fetch_assoc()) $results[] = $row;
$st->close();

function v($arr, $key, $default = '') {
    return isset($arr[$key]) && $arr[$key] !== null && $arr[$key] !== '' ? htmlspecialchars($arr[$key]) : $default;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Customer Registration | SMART HRIS™</title>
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
.container{max-width:920px;margin:0 auto;padding:22px 20px 50px}
.page-title{font-size:18px;font-weight:600;margin-bottom:18px;color:#1e293b;padding-bottom:10px;border-bottom:1px solid var(--border)}

.form-grid{display:grid;grid-template-columns:130px 1fr 100px 1fr;gap:12px 16px;align-items:center;max-width:820px}
label{font-size:13px;font-weight:500;color:#334155}
select,input[type="text"]{
    height:36px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;
    font-size:13px;outline:none;font-family:inherit;background:#fff;width:100%
}
select:focus,input:focus{border-color:var(--accent);box-shadow:0 0 0 3px rgba(59,130,246,.12)}

.btn-row{display:flex;gap:12px;margin-top:20px}
.btn-box{
    display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;
    width:72px;height:64px;border:none;border-radius:10px;cursor:pointer;font-size:12px;font-weight:600;
    color:#fff;font-family:inherit;text-decoration:none
}
.btn-box i{font-size:20px}
.btn-green{background:#16a34a}.btn-green:hover{background:#15803d}
.btn-orange{background:#ea580c}.btn-orange:hover{background:#c2410c}
.btn-search{height:36px;padding:0 20px;background:#1e3a5f;color:#fff;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;margin-top:12px}

.search-section{margin-top:28px;padding-top:18px;border-top:1px solid var(--border)}
.search-section h3{font-size:15px;font-weight:600;margin-bottom:14px;color:#1e293b}
.search-grid{display:grid;grid-template-columns:130px 1fr;gap:12px 16px;align-items:center;max-width:420px}

.alert{padding:10px 16px;border-radius:8px;margin-bottom:14px;font-size:13px}
.alert.success{background:#dcfce7;color:#166534}
.alert.error{background:#fee2e2;color:#991b1b}

.table-wrap{background:#fff;border:1px solid var(--border);border-radius:10px;overflow:hidden;margin-top:18px}
table{width:100%;border-collapse:collapse;font-size:12.5px}
thead{background:#2563eb;color:#fff}
th{padding:10px 12px;text-align:left;font-weight:500}
td{padding:9px 12px;border-bottom:1px solid #f1f5f9}
tr:nth-child(even){background:#f8fafc}
.del-link,.edit-link{font-size:12px;text-decoration:none;margin-right:8px}
.edit-link{color:#2563eb}.del-link{color:#dc2626}
.footer-count{padding:10px 14px;background:#f1f5f9;font-size:12.5px;color:#64748b;margin-top:12px;border-radius:8px}

@media(max-width:800px){
    .form-grid{grid-template-columns:110px 1fr}
    .form-grid label:nth-of-type(odd){/* keep */}
    .search-nav,.welcome{display:none}
}
</style>
</head>
<body>
<nav class="navbar">
<div class="nav-left">
<a href="../dashboard.php" class="brand"><div class="brand-icon"><i class="fas fa-th-large"></i></div><span>SMART HRIS <sup style="font-size:8px;opacity:.7">™</sup></span></a>
<a href="javascript:history.back()" class="nav-btn"><i class="fas fa-arrow-left"></i></a>
<a href="../dashboard.php" class="nav-btn"><i class="fas fa-home"></i></a>
<button class="support-btn">Support <i class="fas fa-chevron-down" style="font-size:9px"></i></button>
</div>
<div class="search-nav"><i class="fas fa-search"></i><input type="text" placeholder="Search..."></div>
<div class="nav-right"><span class="welcome">Welcome <strong>Sameera</strong></span><button class="nav-btn"><i class="fas fa-cog"></i></button><div class="avatar">S</div></div>
</nav>

<main class="container">
<h1 class="page-title">Customer Registration</h1>

<?php if ($message): ?>
<div class="alert <?= $msgType ?>"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<form method="POST">
<input type="hidden" name="action" value="save">
<input type="hidden" name="id" value="<?= v($edit, 'id') ?>">

<div class="form-grid">
    <label>Company</label>
    <select name="company_name">
        <option value="">-select-</option>
        <?php foreach ($companies as $c): ?>
        <option value="<?= htmlspecialchars($c) ?>" <?= v($edit, 'company_name') === $c ? 'selected' : '' ?>><?= htmlspecialchars($c) ?></option>
        <?php endforeach; ?>
    </select>
    <label>City</label>
    <input type="text" name="city" value="<?= v($edit, 'city') ?>">

    <label>Customer Reg. No</label>
    <input type="text" name="customer_reg_no" value="<?= v($edit, 'customer_reg_no') ?>">
    <label>District</label>
    <input type="text" name="district" value="<?= v($edit, 'district') ?>">

    <label>System Reference Code</label>
    <input type="text" name="system_ref_code" value="<?= v($edit, 'system_ref_code') ?>">
    <label>Province</label>
    <input type="text" name="province" value="<?= v($edit, 'province') ?>">

    <label>Customer Name</label>
    <input type="text" name="customer_name" value="<?= v($edit, 'customer_name') ?>" required>
    <label>Country</label>
    <input type="text" name="country" value="<?= v($edit, 'country') ?>">

    <label>Address</label>
    <input type="text" name="address" value="<?= v($edit, 'address') ?>">
    <span></span><span></span>

    <label>Street</label>
    <input type="text" name="street" value="<?= v($edit, 'street') ?>">
</div>

<div class="btn-row">
    <button type="submit" class="btn-box btn-green"><i class="fas fa-save"></i> Save</button>
    <a href="customer-registration.php" class="btn-box btn-orange"><i class="fas fa-file"></i> New</a>
</div>
</form>

<div class="search-section">
    <h3>Search</h3>
    <form method="POST">
    <input type="hidden" name="action" value="search">
    <div class="search-grid">
        <label>Company</label>
        <select name="filter_company">
            <option value="">-select-</option>
            <?php foreach ($companies as $c): ?>
            <option value="<?= htmlspecialchars($c) ?>" <?= $filter_company === $c ? 'selected' : '' ?>><?= htmlspecialchars($c) ?></option>
            <?php endforeach; ?>
        </select>
        <label>Customer Reg. No</label>
        <input type="text" name="filter_reg" value="<?= htmlspecialchars($filter_reg) ?>">
    </div>
    <button type="submit" class="btn-search">search</button>
    </form>
</div>

<?php if (!empty($results) || $searched): ?>
<div class="table-wrap">
<table>
<thead>
<tr>
<th>ID</th>
<th>Company</th>
<th>Reg. No</th>
<th>Customer Name</th>
<th>City</th>
<th>District</th>
<th>Province</th>
<th>Country</th>
<th>Action</th>
</tr>
</thead>
<tbody>
<?php if (empty($results)): ?>
<tr><td colspan="9" style="text-align:center;padding:24px;color:#94a3b8">No records found.</td></tr>
<?php else: foreach ($results as $r): ?>
<tr>
<td><?= (int)$r['id'] ?></td>
<td><?= htmlspecialchars($r['company_name'] ?? '') ?></td>
<td><?= htmlspecialchars($r['customer_reg_no'] ?? '') ?></td>
<td><?= htmlspecialchars($r['customer_name'] ?? '') ?></td>
<td><?= htmlspecialchars($r['city'] ?? '') ?></td>
<td><?= htmlspecialchars($r['district'] ?? '') ?></td>
<td><?= htmlspecialchars($r['province'] ?? '') ?></td>
<td><?= htmlspecialchars($r['country'] ?? '') ?></td>
<td>
    <a class="edit-link" href="?edit=<?= (int)$r['id'] ?>">Edit</a>
    <a class="del-link" href="?delete=<?= (int)$r['id'] ?>" onclick="return confirm('Delete?')">Delete</a>
</td>
</tr>
<?php endforeach; endif; ?>
</tbody>
</table>
</div>
<div class="footer-count"><?= count($results) ?> Records Found</div>
<?php endif; ?>
</main>
</body>
</html>
