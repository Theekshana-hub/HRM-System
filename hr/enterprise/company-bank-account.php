<?php
session_start();
require_once __DIR__ . '/../../config/db.php';
$conn = getDB();

$conn->query("CREATE TABLE IF NOT EXISTS company_bank_accounts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    company_name VARCHAR(150) NOT NULL,
    company_code VARCHAR(50) DEFAULT NULL,
    division_name VARCHAR(100) DEFAULT 'ALL',
    salary_type VARCHAR(50) DEFAULT 'Salary',
    bank_name VARCHAR(150) NOT NULL,
    branch_name VARCHAR(150) DEFAULT NULL,
    debit_account_name VARCHAR(150) DEFAULT NULL,
    account_no VARCHAR(50) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$message = '';
$messageType = '';

// Save
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $company = trim($_POST['company_name'] ?? '');
    $code = trim($_POST['company_code'] ?? '');
    $division = trim($_POST['division_name'] ?? 'ALL');
    $salary_type = trim($_POST['salary_type'] ?? 'Salary');
    $bank = trim($_POST['bank_name'] ?? '');
    $branch = trim($_POST['branch_name'] ?? '');
    $debit = trim($_POST['debit_account_name'] ?? '');
    $acc_no = trim($_POST['account_no'] ?? '');

    if ($company && $code && $bank && $branch && $debit && $acc_no) {
        $st = $conn->prepare("INSERT INTO company_bank_accounts (company_name, company_code, division_name, salary_type, bank_name, branch_name, debit_account_name, account_no) VALUES (?,?,?,?,?,?,?,?)");
        $st->bind_param("ssssssss", $company, $code, $division, $salary_type, $bank, $branch, $debit, $acc_no);
        $st->execute();
        $st->close();
        $message = 'Company bank account saved!';
        $messageType = 'success';
    } else {
        $message = 'Please fill all required fields.';
        $messageType = 'error';
    }
}

// Delete
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $conn->query("DELETE FROM company_bank_accounts WHERE id=$id");
    header("Location: company-bank-account.php?deleted=1");
    exit;
}

// Dropdown data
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

$divisions = ['ALL', 'None', 'Admin', 'HR', 'Customer Care', 'Accounts', 'IT', 'Academic Quality & Research Cluster', 'Student Registration Unit', 'Marketing Unit', 'Student Support Service Unit'];
$salaryTypes = ['Salary', 'Bonus', 'Other', 'Loan settlements'];

$banks = [
    'Bank of Ceylon', 'Standard Chartered Bank', 'Citi Bank', 'Commercial Bank PLC', 'Habib Bank Ltd',
    'Hatton National Bank PLC', 'Hongkong Shanghai Bank', 'Indian Bank', 'Indian Overseas Bank',
    'Peoples Bank', 'State Bank of India', 'Nations Trust Bank PLC', 'Deutsche Bank',
    'National Development Bank PLC', 'MCB Bank Ltd', 'Sampath Bank PLC', 'Seylan Bank PLC',
    'Public Bank', 'Union Bank of Colombo PLC', 'Pan Asia Banking Corporation PLC', 'ICICI Bank Ltd',
    'DFCC Vardhana Bank Ltd', 'Amana Bank', 'Axis Bank', 'Cargills Bank Limited',
    'National Savings Bank', 'Sanasa Development Bank', 'HDFC Bank',
    'Citizen Development Business Finance PLC', 'Regional Development Bank',
    'State Mortgage & Investment Bank', 'LB Finance PLC', 'Senkadagala Finance PLC',
    'Commercial Leasing and Finance', 'Central Bank of Sri Lanka', 'Cash',
    "People's Leasing & Finance PLC",
];

$branches = [
    '498 - Alawwa', '001 - City Office', '002 - Pettah', '003 - Fort', '004 - Kollupitiya',
    '005 - Borella', '010 - Kandy', '015 - Galle', '020 - Negombo', '025 - Kurunegala',
    '030 - Anuradhapura', '035 - Jaffna', '040 - Matara', '045 - Ratnapura', '050 - Badulla',
];

// Load records
$results = [];
$r = $conn->query("SELECT * FROM company_bank_accounts ORDER BY id DESC LIMIT 200");
if ($r) while ($row = $r->fetch_assoc()) $results[] = $row;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Company Bank Account Details | SMART HRIS™</title>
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
.container{max-width:720px;margin:0 auto;padding:22px 20px 50px}
.page-title{font-size:18px;font-weight:600;margin-bottom:18px;color:#1e293b;padding-bottom:10px;border-bottom:1px solid var(--border)}

.form-grid{display:grid;grid-template-columns:140px 1fr;gap:12px 16px;align-items:center;max-width:560px}
label{font-size:13px;font-weight:500;color:#334155}
label .req{color:#ef4444}
select,input[type="text"]{
    height:36px;border:1px solid #cbd5e1;border-radius:6px;padding:0 12px;
    font-size:13px;outline:none;font-family:inherit;background:#fff;width:100%
}
select:focus,input:focus{border-color:var(--accent);box-shadow:0 0 0 3px rgba(59,130,246,.12)}

.btn-row{display:flex;gap:10px;margin-top:20px}
.btn{height:38px;padding:0 20px;border:none;border-radius:8px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;display:inline-flex;align-items:center;gap:7px;text-decoration:none}
.btn-save{background:#2563eb;color:#fff}.btn-save:hover{background:#1d4ed8}
.btn-new{background:#e2e8f0;color:#475569}.btn-new:hover{background:#cbd5e1}

.alert{padding:10px 16px;border-radius:8px;margin-bottom:14px;font-size:13px}
.alert.success{background:#dcfce7;color:#166534}
.alert.error{background:#fee2e2;color:#991b1b}

.table-wrap{background:#fff;border:1px solid var(--border);border-radius:10px;overflow:hidden;margin-top:22px}
table{width:100%;border-collapse:collapse;font-size:12.5px}
thead{background:#2563eb;color:#fff}
th{padding:10px 12px;text-align:left;font-weight:500}
td{padding:9px 12px;border-bottom:1px solid #f1f5f9}
tr:nth-child(even){background:#f8fafc}
.del-link{color:#dc2626;text-decoration:none;font-size:12px}
.footer-count{padding:10px 14px;background:#f1f5f9;font-size:12.5px;color:#64748b;border:1px solid var(--border);border-radius:8px;margin-top:18px}

@media(max-width:700px){.form-grid{grid-template-columns:1fr}.search-nav,.welcome{display:none}}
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
<h1 class="page-title">Company Bank Account Details Management</h1>

<?php if ($message): ?>
<div class="alert <?= $messageType ?>"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>
<?php if (isset($_GET['deleted'])): ?>
<div class="alert success">Record deleted.</div>
<?php endif; ?>

<form method="POST">
<input type="hidden" name="action" value="save">
<div class="form-grid">
    <label>Company <span class="req">*</span></label>
    <select name="company_name" required>
        <option value="">-select-</option>
        <?php foreach ($companies as $c): ?>
        <option value="<?= htmlspecialchars($c) ?>"><?= htmlspecialchars($c) ?></option>
        <?php endforeach; ?>
    </select>

    <label>Company Code <span class="req">*</span></label>
    <input type="text" name="company_code" required placeholder="Company code">

    <label>Division <span class="req">*</span></label>
    <select name="division_name" required>
        <?php foreach ($divisions as $d): ?>
        <option value="<?= htmlspecialchars($d) ?>" <?= $d === 'ALL' ? 'selected' : '' ?>><?= htmlspecialchars($d) ?></option>
        <?php endforeach; ?>
    </select>

    <label>Salary Type <span class="req">*</span></label>
    <select name="salary_type" required>
        <option value="">-select-</option>
        <?php foreach ($salaryTypes as $s): ?>
        <option value="<?= htmlspecialchars($s) ?>" <?= $s === 'Salary' ? 'selected' : '' ?>><?= htmlspecialchars($s) ?></option>
        <?php endforeach; ?>
    </select>

    <label>Bank Name <span class="req">*</span></label>
    <select name="bank_name" required>
        <option value="">-select-</option>
        <?php foreach ($banks as $b): ?>
        <option value="<?= htmlspecialchars($b) ?>"><?= htmlspecialchars($b) ?></option>
        <?php endforeach; ?>
    </select>

    <label>Branch Name <span class="req">*</span></label>
    <select name="branch_name" required>
        <option value="">-select-</option>
        <?php foreach ($branches as $br): ?>
        <option value="<?= htmlspecialchars($br) ?>"><?= htmlspecialchars($br) ?></option>
        <?php endforeach; ?>
    </select>

    <label>Debit Account Name <span class="req">*</span></label>
    <input type="text" name="debit_account_name" required placeholder="Debit account name">

    <label>Account No <span class="req">*</span></label>
    <input type="text" name="account_no" required placeholder="Account number">
</div>

<div class="btn-row">
    <button type="submit" class="btn btn-save"><i class="fas fa-save"></i> Save</button>
    <a href="company-bank-account.php" class="btn btn-new"><i class="fas fa-file"></i> New</a>
</div>
</form>

<?php if (!empty($results)): ?>
<div class="table-wrap">
<table>
<thead>
<tr>
<th>ID</th>
<th>Company</th>
<th>Code</th>
<th>Division</th>
<th>Salary Type</th>
<th>Bank</th>
<th>Branch</th>
<th>Account No</th>
<th>Action</th>
</tr>
</thead>
<tbody>
<?php foreach ($results as $r): ?>
<tr>
<td><?= (int)$r['id'] ?></td>
<td><?= htmlspecialchars($r['company_name'] ?? '') ?></td>
<td><?= htmlspecialchars($r['company_code'] ?? '') ?></td>
<td><?= htmlspecialchars($r['division_name'] ?? '') ?></td>
<td><?= htmlspecialchars($r['salary_type'] ?? '') ?></td>
<td><?= htmlspecialchars($r['bank_name'] ?? '') ?></td>
<td><?= htmlspecialchars($r['branch_name'] ?? '') ?></td>
<td><?= htmlspecialchars($r['account_no'] ?? '') ?></td>
<td><a href="?delete=<?= (int)$r['id'] ?>" class="del-link" onclick="return confirm('Delete?')">Delete</a></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?php endif; ?>

<div class="footer-count"><?= count($results) ?> Records Found</div>
</main>
</body>
</html>
