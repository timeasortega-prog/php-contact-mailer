<?php
session_start();
$cfg = require __DIR__ . '/../config/config.php';

// Simple auth
if (!isset($_SESSION['admin_logged_in'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $pdo = new PDO("mysql:host={$cfg['db_host']};dbname={$cfg['db_name']};charset=utf8mb4",
                           $cfg['db_user'], $cfg['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $stmt = $pdo->prepare("SELECT password FROM admin_users WHERE username = ?");
            $stmt->execute([$_POST['username'] ?? '']);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && password_verify($_POST['password'] ?? '', $row['password'])) {
                $_SESSION['admin_logged_in'] = true;
                header('Location: logs.php'); exit;
            }
        } catch (Exception $e) { }
        $loginError = 'Invalid credentials.';
    }
    // Show login form
    ?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Admin Login</title>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0;padding:0}body{font-family:'DM Sans',sans-serif;background:#f5f4f2;min-height:100vh;display:flex;align-items:center;justify-content:center}
.card{background:#fff;border:1px solid rgba(0,0,0,0.08);border-radius:16px;padding:2.5rem;width:100%;max-width:380px;box-shadow:0 4px 24px rgba(0,0,0,0.05)}
h2{font-size:1.5rem;margin-bottom:6px}p.sub{color:#9a9a9a;font-size:13px;margin-bottom:1.75rem}
label{font-size:13px;font-weight:500;color:#5a5a5a;display:block;margin-bottom:5px}
input{width:100%;padding:.7rem 1rem;border:1.5px solid rgba(0,0,0,0.1);border-radius:8px;font-family:inherit;font-size:15px;margin-bottom:1rem;outline:none}
input:focus{border-color:#0d0d0d}
button{width:100%;padding:.85rem;background:#0d0d0d;color:#fff;border:none;border-radius:8px;font-family:inherit;font-size:15px;font-weight:500;cursor:pointer}
.err{background:#fdf0ed;color:#8b2a18;border:1px solid #f5c5bc;border-radius:8px;padding:.7rem 1rem;font-size:13px;margin-bottom:1rem}
</style></head><body>
<div class="card">
  <h2>Admin Panel</h2>
  <p class="sub">PHP Contact Mailer · Message Logs</p>
  <?php if (!empty($loginError)): ?><div class="err"><?= htmlspecialchars($loginError) ?></div><?php endif; ?>
  <form method="POST">
    <label>Username</label><input type="text" name="username" required autofocus>
    <label>Password</label><input type="password" name="password" required>
    <button type="submit">Sign in →</button>
  </form>
</div></body></html>
    <?php exit;
}

if (isset($_GET['logout'])) { session_destroy(); header('Location: logs.php'); exit; }

// DB
$pdo = new PDO("mysql:host={$cfg['db_host']};dbname={$cfg['db_name']};charset=utf8mb4",
               $cfg['db_user'], $cfg['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

// Filters
$status = $_GET['status'] ?? '';
$search = $_GET['q'] ?? '';
$page   = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;
$offset = ($page - 1) * $perPage;

$where = []; $params = [];
if ($status) { $where[] = 'status = ?'; $params[] = $status; }
if ($search)  { $where[] = '(name LIKE ? OR email LIKE ? OR subject LIKE ?)'; $params = array_merge($params, ["%$search%","%$search%","%$search%"]); }
$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total = $pdo->prepare("SELECT COUNT(*) FROM contact_logs $whereSQL");
$total->execute($params); $total = (int)$total->fetchColumn();

$stmt = $pdo->prepare("SELECT * FROM contact_logs $whereSQL ORDER BY created_at DESC LIMIT $perPage OFFSET $offset");
$stmt->execute($params); $logs = $stmt->fetchAll();

$pages = ceil($total / $perPage);
$stats = $pdo->query("SELECT status, COUNT(*) c FROM contact_logs GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Message Logs — Admin</title>
<link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display:ital@0;1&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<style>
:root{--ink:#0d0d0d;--muted:#5a5a5a;--faint:#9a9a9a;--paper:#faf9f7;--accent:#c8432a;--border:rgba(0,0,0,0.08);--radius:10px}
*{box-sizing:border-box;margin:0;padding:0}body{font-family:'DM Sans',sans-serif;background:var(--paper);color:var(--ink);font-size:15px}
a{color:inherit;text-decoration:none}
/* Layout */
.sidebar{position:fixed;top:0;left:0;width:220px;height:100vh;background:#0d0d0d;padding:2rem 1.5rem;display:flex;flex-direction:column}
.main{margin-left:220px;padding:2rem 2.5rem;min-height:100vh}
/* Sidebar */
.sidebar-logo{font-family:'DM Serif Display',serif;font-size:1.1rem;color:#fff;margin-bottom:2.5rem;font-style:italic}
.sidebar-nav a{display:block;padding:.55rem .75rem;border-radius:8px;font-size:13px;color:rgba(255,255,255,.55);margin-bottom:4px;transition:all .15s}
.sidebar-nav a:hover,.sidebar-nav a.active{color:#fff;background:rgba(255,255,255,.1)}
.sidebar-stat{margin-top:auto;padding-top:1.5rem;border-top:1px solid rgba(255,255,255,.1)}
.sidebar-stat p{font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:rgba(255,255,255,.3);margin-bottom:.75rem}
.stat-row{display:flex;justify-content:space-between;align-items:center;margin-bottom:8px}
.stat-label{font-size:13px;color:rgba(255,255,255,.6)}
.stat-val{font-size:13px;font-weight:500;color:#fff}
.logout{display:block;margin-top:1.5rem;font-size:13px;color:rgba(255,255,255,.35);transition:color .15s}
.logout:hover{color:rgba(255,255,255,.7)}
/* Header */
.page-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:1.75rem;flex-wrap:gap}
.page-title{font-family:'DM Serif Display',serif;font-size:2rem;font-style:italic}
/* Search/Filter bar */
.toolbar{display:flex;gap:.75rem;margin-bottom:1.5rem;flex-wrap:wrap}
.toolbar input{padding:.6rem 1rem;border:1.5px solid var(--border);border-radius:8px;font-family:inherit;font-size:14px;flex:1;min-width:180px;background:#fff;outline:none}
.toolbar input:focus{border-color:var(--ink)}
.filter-btns{display:flex;gap:6px}
.filter-btn{padding:.55rem 1rem;border:1.5px solid var(--border);border-radius:8px;background:#fff;font-family:inherit;font-size:13px;cursor:pointer;transition:all .15s}
.filter-btn:hover,.filter-btn.active{background:var(--ink);color:#fff;border-color:var(--ink)}
/* Table */
.table-wrap{background:#fff;border:1px solid var(--border);border-radius:14px;overflow:hidden;box-shadow:0 1px 8px rgba(0,0,0,0.04)}
table{width:100%;border-collapse:collapse}
thead tr{border-bottom:1px solid var(--border)}
th{padding:.75rem 1.25rem;font-size:11px;font-weight:500;letter-spacing:.08em;text-transform:uppercase;color:var(--faint);text-align:left}
tbody tr{border-bottom:1px solid rgba(0,0,0,0.04);transition:background .1s}
tbody tr:last-child{border-bottom:none}
tbody tr:hover{background:#faf9f7}
td{padding:.9rem 1.25rem;font-size:13px;vertical-align:top}
.badge{display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:500}
.badge.sent{background:#eefbf0;color:#1a6a2e}.badge.failed{background:#fdf0ed;color:#8b2a18}.badge.spam{background:#f5f0fa;color:#6b3fa0}
.msg-preview{max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--muted)}
/* Pagination */
.pagination{display:flex;gap:8px;justify-content:center;margin-top:1.75rem}
.pagination a,.pagination span{padding:.5rem .9rem;border:1px solid var(--border);border-radius:8px;font-size:13px;background:#fff}
.pagination a:hover{background:var(--ink);color:#fff;border-color:var(--ink)}
.pagination .current{background:var(--ink);color:#fff;border-color:var(--ink)}
.empty{text-align:center;padding:3rem;color:var(--faint)}
</style>
</head>
<body>
<aside class="sidebar">
  <div class="sidebar-logo">✦ PHP Mailer</div>
  <nav class="sidebar-nav">
    <a href="../index.php">← Back to site</a>
    <a href="logs.php" class="active">Message Logs</a>
  </nav>
  <div class="sidebar-stat">
    <p>Overview</p>
    <div class="stat-row"><span class="stat-label">Total sent</span><span class="stat-val"><?= $stats['sent'] ?? 0 ?></span></div>
    <div class="stat-row"><span class="stat-label">Failed</span><span class="stat-val"><?= $stats['failed'] ?? 0 ?></span></div>
    <div class="stat-row"><span class="stat-label">Spam</span><span class="stat-val"><?= $stats['spam'] ?? 0 ?></span></div>
  </div>
  <a href="?logout=1" class="logout">Sign out</a>
</aside>

<main class="main">
  <div class="page-header">
    <h1 class="page-title">Message Logs</h1>
    <span style="font-size:13px;color:var(--faint)"><?= $total ?> total messages</span>
  </div>

  <form class="toolbar" method="GET">
    <input type="text" name="q" placeholder="Search by name, email, subject…" value="<?= htmlspecialchars($search) ?>">
    <div class="filter-btns">
      <button type="submit" name="status" value="" class="filter-btn <?= !$status ? 'active' : '' ?>">All</button>
      <button type="submit" name="status" value="sent" class="filter-btn <?= $status==='sent' ? 'active' : '' ?>">Sent</button>
      <button type="submit" name="status" value="failed" class="filter-btn <?= $status==='failed' ? 'active' : '' ?>">Failed</button>
      <button type="submit" name="status" value="spam" class="filter-btn <?= $status==='spam' ? 'active' : '' ?>">Spam</button>
    </div>
  </form>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>#</th><th>From</th><th>Subject</th><th>Service</th><th>Message</th><th>Status</th><th>Date</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($logs)): ?>
        <tr><td colspan="7" class="empty">No messages found.</td></tr>
        <?php else: foreach ($logs as $row): ?>
        <tr>
          <td style="color:var(--faint)"><?= $row['id'] ?></td>
          <td>
            <strong><?= htmlspecialchars($row['name']) ?></strong><br>
            <a href="mailto:<?= htmlspecialchars($row['email']) ?>" style="color:#c8432a;font-size:12px"><?= htmlspecialchars($row['email']) ?></a>
          </td>
          <td><?= htmlspecialchars($row['subject']) ?></td>
          <td style="color:var(--muted)"><?= htmlspecialchars($row['service'] ?: '—') ?></td>
          <td><div class="msg-preview" title="<?= htmlspecialchars($row['message']) ?>"><?= htmlspecialchars($row['message']) ?></div></td>
          <td><span class="badge <?= $row['status'] ?>"><?= $row['status'] ?></span></td>
          <td style="color:var(--muted);white-space:nowrap"><?= date('M j, Y', strtotime($row['created_at'])) ?><br><span style="font-size:11px"><?= date('g:i A', strtotime($row['created_at'])) ?></span></td>
        </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($pages > 1): ?>
  <div class="pagination">
    <?php for ($i = 1; $i <= $pages; $i++): ?>
      <?php if ($i === $page): ?>
        <span class="current"><?= $i ?></span>
      <?php else: ?>
        <a href="?page=<?= $i ?>&status=<?= urlencode($status) ?>&q=<?= urlencode($search) ?>"><?= $i ?></a>
      <?php endif; ?>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
</main>
</body>
</html>
