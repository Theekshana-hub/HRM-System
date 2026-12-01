<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Attendance | SMART HRIS™</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<style>
:root{
    --nav-bg:#1a2332;--page-bg:#f4f7fb;--card-bg:#fff;
    --text:#0f172a;--muted:#64748b;--border:#e8eef5;--accent:#3b82f6;
}
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Inter',system-ui,sans-serif;background:var(--page-bg);color:var(--text);min-height:100vh;font-size:13.5px}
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

.container{max-width:980px;margin:0 auto;padding:28px 22px 60px}

.section{margin-bottom:22px}
.section-pill{
    display:inline-block;background:#b8e0d8;color:#1e4d45;font-size:12px;font-weight:600;
    padding:6px 14px;border-radius:20px;margin-bottom:12px
}
.items-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}
@media(max-width:800px){.items-grid{grid-template-columns:repeat(2,1fr)}}
@media(max-width:520px){.items-grid{grid-template-columns:1fr}.search-nav,.welcome{display:none}}

.item-card{
    display:flex;align-items:center;gap:14px;background:var(--card-bg);
    border:1px solid var(--border);border-radius:12px;padding:14px 16px;
    text-decoration:none;color:var(--text);transition:all .2s;
    box-shadow:0 1px 3px rgba(0,0,0,.03)
}
.item-card:hover{border-color:#93c5fd;box-shadow:0 6px 16px rgba(59,130,246,.1);transform:translateY(-1px)}
.item-icon{
    width:48px;height:48px;border-radius:50%;display:grid;place-items:center;
    font-size:18px;flex-shrink:0;background:#dbeafe;color:#2563eb
}
.item-icon.teal{background:#ccfbf1;color:#0d9488}
.item-icon.green{background:#dcfce7;color:#16a34a}
.item-icon.orange{background:#ffedd5;color:#ea580c}
.item-icon.purple{background:#ede9fe;color:#7c3aed}
.item-icon.pink{background:#fce7f3;color:#db2777}
.item-icon.slate{background:#e2e8f0;color:#475569}
.item-icon.red{background:#fee2e2;color:#dc2626}
.item-icon.cyan{background:#cffafe;color:#0891b2}
.item-icon.amber{background:#fef3c7;color:#d97706}
.item-icon.indigo{background:#e0e7ff;color:#4f46e5}
.item-text{font-size:13.5px;font-weight:500;color:#1e40af;line-height:1.35}
.item-text small{display:block;font-size:11.5px;font-weight:400;color:var(--muted);margin-top:2px}

.section-only-pill{margin-bottom:10px}
</style>
</head>
<body>
<nav class="navbar">
<div class="nav-left">
<a href="../index.php" class="brand"><div class="brand-icon"><i class="fas fa-th-large"></i></div><span>SMART HRIS <sup style="font-size:8px;opacity:.7">™</sup></span></a>
<a href="javascript:history.back()" class="nav-btn"><i class="fas fa-arrow-left"></i></a>
<a href="../index.php" class="nav-btn"><i class="fas fa-home"></i></a>
<button class="support-btn">Support <i class="fas fa-chevron-down" style="font-size:9px"></i></button>
</div>
<div class="search-nav"><i class="fas fa-search"></i><input type="text" placeholder="Search..."></div>
<div class="nav-right"><span class="welcome">Welcome <strong>Sameera</strong></span><button class="nav-btn"><i class="fas fa-cog"></i></button><div class="avatar">S</div></div>
</nav>

<main class="container">

<!-- Attendance Reports -->
<div class="section">
    <div class="section-pill">Attendance Reports</div>
    <div class="items-grid">
        <a href="unanalyzed-attendance-data.php" class="item-card">
            <div class="item-icon"><i class="fas fa-fingerprint"></i></div>
            <div class="item-text">UnAnalyzed Attendance Data</div>
        </a>
        <a href="attendance-display.php" class="item-card">
            <div class="item-icon teal"><i class="fas fa-chart-line"></i></div>
            <div class="item-text">Attendance Display</div>
        </a>
        <a href="attendance-shift-report.php" class="item-card">
            <div class="item-icon cyan"><i class="fas fa-clipboard-list"></i></div>
            <div class="item-text">Attendance Shift Report</div>
        </a>
        <a href="attendance-dynamic-report.php" class="item-card">
            <div class="item-icon indigo"><i class="fas fa-file-alt"></i></div>
            <div class="item-text">Attendance Dynamic Report</div>
        </a>
    </div>
</div>

<!-- Attendance Processing & Summary -->
<div class="section">
    <div class="section-pill">Attendance Processing &amp; Summery</div>
    <div class="items-grid">
        <a href="analyze-employee-attendance.php" class="item-card">
            <div class="item-icon"><i class="fas fa-chart-bar"></i></div>
            <div class="item-text">Analyze Employee Attendance Single</div>
        </a>
        <a href="../salary/attendance-summary.php" class="item-card">
            <div class="item-icon teal"><i class="fas fa-file-lines"></i></div>
            <div class="item-text">Attendance Summary</div>
        </a>
    </div>
</div>

<!-- Holiday Management -->
<div class="section">
    <div class="section-pill">Holiday Management</div>
    <div class="items-grid">
        <a href="create-holidays.php" class="item-card">
            <div class="item-icon orange"><i class="fas fa-calendar-day"></i></div>
            <div class="item-text">Holiday Registration</div>
        </a>
        <a href="assign-to-holidays.php" class="item-card">
            <div class="item-icon cyan"><i class="fas fa-calendar-check"></i></div>
            <div class="item-text">Assign Holidays</div>
        </a>
    </div>
</div>

<!-- Group Creation -->
<div class="section">
    <div class="section-pill">Group Creation</div>
    <div class="items-grid">
        <a href="create-group.php" class="item-card">
            <div class="item-icon"><i class="fas fa-users"></i></div>
            <div class="item-text">Create Group</div>
        </a>
        <a href="assign-to-group.php" class="item-card">
            <div class="item-icon teal"><i class="fas fa-user-plus"></i></div>
            <div class="item-text">Assign to Group</div>
        </a>
    </div>
</div>

<!-- Define Calendar (standalone) -->
<div class="section">
    <div class="items-grid">
        <a href="define-calendar.php" class="item-card">
            <div class="item-icon red"><i class="fas fa-bullseye"></i></div>
            <div class="item-text">Define Calendar</div>
        </a>
    </div>
</div>

<!-- Shift & Work Pattern Setup -->
<div class="section">
    <div class="section-pill">Shift &amp; Work Pattern Setup</div>
    <div class="items-grid">
        <a href="create-shifts.php" class="item-card">
            <div class="item-icon"><i class="fas fa-business-time"></i></div>
            <div class="item-text">Create Shift</div>
        </a>
        <a href="create-breaks.php" class="item-card">
            <div class="item-icon orange"><i class="fas fa-clock"></i></div>
            <div class="item-text">Create Breaks</div>
        </a>
        <a href="leave-shift-creation.php" class="item-card">
            <div class="item-icon cyan"><i class="fas fa-calendar-plus"></i></div>
            <div class="item-text">Leave Shift Creation</div>
        </a>
    </div>
</div>

<!-- Work Pattern & Shift Assignment -->
<div class="section">
    <div class="section-pill">Work Pattern &amp; Shift Assignment</div>
    <div class="items-grid">
        <a href="assign-to-shift.php" class="item-card">
            <div class="item-icon"><i class="fas fa-user-clock"></i></div>
            <div class="item-text">Assign To Shift</div>
        </a>
        <a href="roster-creation.php" class="item-card">
            <div class="item-icon teal"><i class="fas fa-calendar-alt"></i></div>
            <div class="item-text">Roster Creation</div>
        </a>
        <a href="assign-roster-by-day.php" class="item-card">
            <div class="item-icon cyan"><i class="fas fa-calendar-week"></i></div>
            <div class="item-text">Roster Assign By Day</div>
        </a>
    </div>
</div>

<!-- Advanced Roster Management (label only in screenshot) -->
<div class="section">
    <div class="section-pill section-only-pill">Advanced Roster Management</div>
</div>

<!-- Attendance Edit and Manual Attendance Management -->
<div class="section">
    <div class="section-pill">Attendance Edit and Manual Attendance Management</div>
    <div class="items-grid">
        <a href="manual-attendance-apply.php" class="item-card">
            <div class="item-icon orange"><i class="fas fa-file-signature"></i></div>
            <div class="item-text">Manual Attendance Apply</div>
        </a>
        <a href="manual-attendance-excel.php" class="item-card">
            <div class="item-icon teal"><i class="fas fa-file-upload"></i></div>
            <div class="item-text">Manual Attendance Excel Upload</div>
        </a>
        <a href="manual-attendance-cancel.php" class="item-card">
            <div class="item-icon red"><i class="fas fa-file-excel"></i></div>
            <div class="item-text">Manual Attendance Cancel</div>
        </a>
    </div>
</div>

<!-- Override (label only) -->
<div class="section">
    <div class="section-pill section-only-pill">Override Attendance and recall override</div>
</div>

<!-- Leave Management -->
<div class="section">
    <div class="section-pill">Leave Management</div>
    <div class="items-grid">
        <a href="leave-balance.php" class="item-card">
            <div class="item-icon"><i class="fas fa-balance-scale"></i></div>
            <div class="item-text">Leave Balance</div>
        </a>
        <a href="leave-cancel.php" class="item-card">
            <div class="item-icon red"><i class="fas fa-file-circle-xmark"></i></div>
            <div class="item-text">Leave Cancel</div>
        </a>
        <a href="leave-apply.php" class="item-card">
            <div class="item-icon pink"><i class="fas fa-hand-pointer"></i></div>
            <div class="item-text">Leave Apply</div>
        </a>
    </div>
</div>

<!-- OverTime (OT) Management -->
<div class="section">
    <div class="section-pill">OverTime (OT) Management</div>
    <div class="items-grid">
        <a href="daily-ot-approvals.php" class="item-card">
            <div class="item-icon amber"><i class="fas fa-clipboard-check"></i></div>
            <div class="item-text">Daily OT Approvals</div>
        </a>
        <a href="ot-approvals-by-session.php" class="item-card">
            <div class="item-icon green"><i class="fas fa-user-check"></i></div>
            <div class="item-text">OT Approvals by Sessions</div>
        </a>
    </div>
</div>

<!-- Extra section labels from screenshot -->
<div class="section">
    <div class="section-pill section-only-pill">TimeSheet Process</div>
</div>
<div class="section">
    <div class="section-pill section-only-pill">Adding Extra No-Pay to session</div>
</div>
<div class="section">
    <div class="section-pill section-only-pill">Session Approval</div>
</div>

</main>
</body>
</html>
