<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
$conn = getDB();

$conn->query("CREATE TABLE IF NOT EXISTS customer_locations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    company_name VARCHAR(150) DEFAULT NULL,
    customer_name VARCHAR(200) DEFAULT NULL,
    location_reg_no VARCHAR(50) DEFAULT NULL,
    system_ref_code VARCHAR(50) DEFAULT NULL,
    location_name VARCHAR(200) DEFAULT NULL,
    address_no VARCHAR(50) DEFAULT NULL,
    street VARCHAR(150) DEFAULT NULL,
    city VARCHAR(100) DEFAULT NULL,
    district VARCHAR(100) DEFAULT NULL,
    province VARCHAR(100) DEFAULT NULL,
    country VARCHAR(100) DEFAULT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$message = '';
$msgType = '';
$edit = null;

// Companies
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

// Customers (from customers table if exists)
$customers = [];
$cur = @$conn->query("SELECT customer_name FROM customers ORDER BY customer_name");
if ($cur) while ($c = $cur->fetch_assoc()) $customers[] = $c['customer_name'];

// Delete
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $conn->query("DELETE FROM customer_locations WHERE id = $id");
    $message = 'Location deleted successfully!';
    $msgType = 'success';
}

// Edit load
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    $res = $conn->query("SELECT * FROM customer_locations WHERE id = $id");
    if ($res && $res->num_rows > 0) $edit = $res->fetch_assoc();
}

// Save
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $company = trim($_POST['company_name'] ?? '');
    $customer = trim($_POST['customer_name'] ?? '');
    $loc_reg = trim($_POST['location_reg_no'] ?? '');
    $sys_ref = trim($_POST['system_ref_code'] ?? '');
    $loc_name = trim($_POST['location_name'] ?? '');
    $addr_no = trim($_POST['address_no'] ?? '');
    $street = trim($_POST['street'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $district = trim($_POST['district'] ?? '');
    $province = trim($_POST['province'] ?? '');
    $country = trim($_POST['country'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

    if ($loc_name === '' && $loc_reg === '') {
        $message = 'Location Name or Location Reg. No is required!';
        $msgType = 'error';
    } else {
        if ($loc_reg === '') {
            $r = $conn->query("SELECT MAX(id) as m FROM customer_locations");
            $mx = $r ? $r->fetch_assoc() : ['m' => 0];
            $loc_reg = 'LOC' . str_pad(((int)($mx['m'] ?? 0)) + 1, 4, '0', STR_PAD_LEFT);
        }
        if ($id > 0) {
            $st = $conn->prepare("UPDATE customer_locations SET company_name=?, customer_name=?, location_reg_no=?, system_ref_code=?, location_name=?, address_no=?, street=?, city=?, district=?, province=?, country=?, is_active=? WHERE id=?");
            $st->bind_param("sssssssssssii", $company, $customer, $loc_reg, $sys_ref, $loc_name, $addr_no, $street, $city, $district, $province, $country, $is_active, $id);
            if ($st->execute()) {
                $message = 'Location updated successfully!';
                $msgType = 'success';
                $edit = null;
            } else {
                $message = 'Update failed: ' . $conn->error;
                $msgType = 'error';
            }
            $st->close();
        } else {
            $st = $conn->prepare("INSERT INTO customer_locations (company_name, customer_name, location_reg_no, system_ref_code, location_name, address_no, street, city, district, province, country, is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
            $st->bind_param("sssssssssssi", $company, $customer, $loc_reg, $sys_ref, $loc_name, $addr_no, $street, $city, $district, $province, $country, $is_active);
            if ($st->execute()) {
                $message = 'Location saved successfully!';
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
$filter_company = trim($_POST['filter_company'] ?? '');
$filter_customer = trim($_POST['filter_customer'] ?? '');
$filter_loc = trim($_POST['filter_loc'] ?? '');
$searched = ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'search');

$results = [];
$sql = "SELECT * FROM customer_locations WHERE 1=1";
$params = []; $types = '';
if ($filter_company !== '') { $sql .= " AND company_name=?"; $params[] = $filter_company; $types .= 's'; }
if ($filter_customer !== '') { $sql .= " AND customer_name=?"; $params[] = $filter_customer; $types .= 's'; }
if ($filter_loc !== '') { $sql .= " AND location_reg_no LIKE ?"; $params[] = '%'.$filter_loc.'%'; $types .= 's'; }
$sql .= " ORDER BY id DESC LIMIT 200";
$st = $conn->prepare($sql);
if ($params) $st->bind_param($types, ...$params);
$st->execute();
$res = $st->get_result();
while ($row = $res->fetch_assoc()) $results[] = $row;
$st->close();

// Default list if not searching
if (!$searched && empty($filter_company) && empty($filter_customer) && empty($filter_loc)) {
    $results = [];
    $r = $conn->query("SELECT * FROM customer_locations ORDER BY id DESC LIMIT 100");
    if ($r) while ($row = $r->fetch_assoc()) $results[] = $row;
}

function v($arr, $key, $default = '') {
    return isset($arr[$key]) && $arr[$key] !== null && $arr[$key] !== '' ? htmlspecialchars($arr[$key]) : $default;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Customer Location Registration | SMART HRIS™</title>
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
.container{max-width:1000px;margin:0 auto;padding:22px 20px 50px}
.page-title{font-size:18px;font-weight:600;margin-bottom:18px;color:#1e293b;padding-bottom:10px;border-bottom:1px solid var(--border)}

.form-3col{display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px 20px;max-width:920px}
.field label{display:block;font-size:13px;font-weight:500;color:#334155;margin-bottom:6px}
.field select,.field input[type="text"]{
    width:100%;height:36px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;
    font-size:13px;outline:none;font-family:inherit;background:#fff
}
.field select:focus,.field input:focus{border-color:var(--accent);box-shadow:0 0 0 3px rgba(59,130,246,.12)}
.field .chk{display:flex;align-items:center;height:36px}
.field .chk input{width:16px;height:16px;accent-color:#2563eb}

.btn-row{display:flex;gap:10px;margin-top:20px}
.btn{height:38px;padding:0 20px;border:none;border-radius:8px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;display:inline-flex;align-items:center;gap:7px;text-decoration:none}
.btn-save{background:#2563eb;color:#fff}.btn-save:hover{background:#1d4ed8}
.btn-new{background:#e2e8f0;color:#475569}.btn-new:hover{background:#cbd5e1}
.btn-search{background:#2563eb;color:#fff;margin-top:14px}.btn-search:hover{background:#1d4ed8}

.search-card{margin-top:28px;padding-top:18px;border-top:1px solid var(--border);max-width:480px}
.search-card .field{margin-bottom:12px}

.alert{padding:10px 16px;border-radius:8px;margin-bottom:14px;font-size:13px}
.alert.success{background:#dcfce7;color:#166534}
.alert.error{background:#fee2e2;color:#991b1b}

.table-wrap{background:#fff;border:1px solid var(--border);border-radius:10px;overflow:hidden;margin-top:18px}
table{width:100%;border-collapse:collapse;font-size:12.5px}
thead{background:#2563eb;color:#fff}
th{padding:10px 12px;text-align:left;font-weight:500}
td{padding:9px 12px;border-bottom:1px solid #f1f5f9}
tr:nth-child(even){background:#f8fafc}
.edit-link{color:#2563eb;text-decoration:none;font-size:12px;margin-right:8px}
.del-link{color:#dc2626;text-decoration:none;font-size:12px}
.footer-count{padding:10px 14px;background:#f1f5f9;font-size:12.5px;color:#64748b;margin-top:12px;border-radius:8px}

@media(max-width:900px){.form-3col{grid-template-columns:1fr 1fr}.search-nav,.welcome{display:none}}
@media(max-width:600px){.form-3col{grid-template-columns:1fr}}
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
<h1 class="page-title">Customer Location Registration</h1>

<?php if ($message): ?>
<div class="alert <?= $msgType ?>"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<form method="POST">
<input type="hidden" name="action" value="save">
<input type="hidden" name="id" value="<?= v($edit, 'id') ?>">

<div class="form-3col">
    <div class="field">
        <label>Company</label>
        <select name="company_name">
            <option value="">-select-</option>
            <?php foreach ($companies as $c): ?>
            <option value="<?= htmlspecialchars($c) ?>" <?= v($edit, 'company_name') === $c ? 'selected' : '' ?>><?= htmlspecialchars($c) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label>Location Name</label>
        <input type="text" name="location_name" value="<?= v($edit, 'location_name') ?>">
    </div>
    <div class="field">
        <label>District</label>
        <input type="text" name="district" value="<?= v($edit, 'district') ?>">
    </div>

    <div class="field">
        <label>Customer</label>
        <select name="customer_name">
            <option value="">-select-</option>
            <?php foreach ($customers as $cu): ?>
            <option value="<?= htmlspecialchars($cu) ?>" <?= v($edit, 'customer_name') === $cu ? 'selected' : '' ?>><?= htmlspecialchars($cu) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label>Address No</label>
        <input type="text" name="address_no" value="<?= v($edit, 'address_no') ?>">
    </div>
    <div class="field">
        <label>Province</label>
        <input type="text" name="province" value="<?= v($edit, 'province') ?>">
    </div>

    <div class="field">
        <label>Location Reg. No</label>
        <input type="text" name="location_reg_no" value="<?= v($edit, 'location_reg_no') ?>">
    </div>
    <div class="field">
        <label>Street</label>
        <input type="text" name="street" value="<?= v($edit, 'street') ?>">
    </div>
    <div class="field">
        <label>Country</label>
        <input type="text" name="country" value="<?= v($edit, 'country') ?>">
    </div>

    <div class="field">
        <label>System Ref. Code</label>
        <input type="text" name="system_ref_code" value="<?= v($edit, 'system_ref_code') ?>">
    </div>
    <div class="field">
        <label>City</label>
        <input type="text" name="city" value="<?= v($edit, 'city') ?>">
    </div>
    <div class="field">
        <label>Is Active</label>
        <div class="chk">
            <input type="checkbox" name="is_active" value="1" <?= (!$edit || !empty($edit['is_active'])) ? 'checked' : '' ?>>
        </div>
    </div>
</div>

<div class="btn-row">
    <button type="submit" class="btn btn-save"><i class="fas fa-save"></i> Save</button>
    <a href="customer-location-registration.php" class="btn btn-new"><i class="fas fa-file"></i> New</a>
</div>
</form>

<div class="search-card">
<form method="POST">
<input type="hidden" name="action" value="search">
<div class="field">
    <label>Company</label>
    <select name="filter_company">
        <option value="">-select-</option>
        <?php foreach ($companies as $c): ?>
        <option value="<?= htmlspecialchars($c) ?>" <?= $filter_company === $c ? 'selected' : '' ?>><?= htmlspecialchars($c) ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="field">
    <label>Customer</label>
    <select name="filter_customer">
        <option value="">-select-</option>
        <?php foreach ($customers as $cu): ?>
        <option value="<?= htmlspecialchars($cu) ?>" <?= $filter_customer === $cu ? 'selected' : '' ?>><?= htmlspecialchars($cu) ?></option>
        <?php endforeach; ?>
    </select>
</div>
<div class="field">
    <label>Location Reg. No</label>
    <input type="text" name="filter_loc" value="<?= htmlspecialchars($filter_loc) ?>">
</div>
<button type="submit" class="btn btn-search"><i class="fas fa-search"></i> Search</button>
</form>
</div>

<?php if (!empty($results)): ?>
<div class="table-wrap">
<table>
<thead>
<tr>
<th>ID</th>
<th>Company</th>
<th>Customer</th>
<th>Loc Reg No</th>
<th>Location Name</th>
<th>City</th>
<th>District</th>
<th>Active</th>
<th>Action</th>
</tr>
</thead>
<tbody>
<?php foreach ($results as $r): ?>
<tr>
<td><?= (int)$r['id'] ?></td>
<td><?= htmlspecialchars($r['company_name'] ?? '') ?></td>
<td><?= htmlspecialchars($r['customer_name'] ?? '') ?></td>
<td><?= htmlspecialchars($r['location_reg_no'] ?? '') ?></td>
<td><?= htmlspecialchars($r['location_name'] ?? '') ?></td>
<td><?= htmlspecialchars($r['city'] ?? '') ?></td>
<td><?= htmlspecialchars($r['district'] ?? '') ?></td>
<td><?= !empty($r['is_active']) ? 'Yes' : 'No' ?></td>
<td>
    <a class="edit-link" href="?edit=<?= (int)$r['id'] ?>">Edit</a>
    <a class="del-link" href="?delete=<?= (int)$r['id'] ?>" onclick="return confirm('Delete?')">Delete</a>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<div class="footer-count"><?= count($results) ?> Records Found</div>
<?php endif; ?>
</main>
</body>
</html>
