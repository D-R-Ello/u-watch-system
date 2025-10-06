<?php
// systemlogs.php
include 'config.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Handle search and filters
$search = $_GET['search'] ?? '';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 50;
$offset = ($page - 1) * $limit;

// Build query with search
$query = "SELECT al.*, u.username, u.full_name 
          FROM activity_logs al 
          LEFT JOIN users u ON al.user_id = u.id 
          WHERE 1=1";
$count_query = "SELECT COUNT(*) as total FROM activity_logs al LEFT JOIN users u ON al.user_id = u.id WHERE 1=1";
$params = [];
$count_params = [];
$param_types = [];

if ($search) {
    $query .= " AND (u.username LIKE ? OR u.full_name LIKE ? OR al.action LIKE ? OR al.details LIKE ? OR al.ip_address LIKE ?)";
    $count_query .= " AND (u.username LIKE ? OR u.full_name LIKE ? OR al.action LIKE ? OR al.details LIKE ? OR al.ip_address LIKE ?)";
    $search_term = "%$search%";
    $params = array_fill(0, 5, $search_term);
    $count_params = array_fill(0, 5, $search_term);
}

$query .= " ORDER BY al.created_at DESC LIMIT ? OFFSET ?";
$params[] = $limit;
$params[] = $offset;

$stmt = $db->prepare($query);

// Bind parameters with proper types
$param_index = 1;
foreach ($params as $param) {
    if (is_int($param)) {
        $stmt->bindValue($param_index, $param, PDO::PARAM_INT);
    } else {
        $stmt->bindValue($param_index, $param, PDO::PARAM_STR);
    }
    $param_index++;
}

$stmt->execute();
$system_logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get total count for pagination
$stmt_count = $db->prepare($count_query);
if ($search) {
    $stmt_count->execute($count_params);
} else {
    $stmt_count->execute();
}
$total_logs = $stmt_count->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_logs / $limit);

// Get statistics for today
$today = date('Y-m-d');

// Total activities today
$query = "SELECT COUNT(*) as total FROM activity_logs WHERE DATE(created_at) = ?";
$stmt = $db->prepare($query);
$stmt->execute([$today]);
$total_activities = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Active users today
$query = "SELECT COUNT(DISTINCT user_id) as active_users FROM activity_logs WHERE DATE(created_at) = ? AND user_id IS NOT NULL";
$stmt = $db->prepare($query);
$stmt->execute([$today]);
$active_users = $stmt->fetch(PDO::FETCH_ASSOC)['active_users'];

// Transactions today (ticket sales)
$query = "SELECT COUNT(*) as transactions FROM activity_logs WHERE DATE(created_at) = ? AND action LIKE '%ticket%'";
$stmt = $db->prepare($query);
$stmt->execute([$today]);
$transactions = $stmt->fetch(PDO::FETCH_ASSOC)['transactions'];

// System changes today
$query = "SELECT COUNT(*) as changes FROM activity_logs WHERE DATE(created_at) = ? AND (action LIKE '%add%' OR action LIKE '%delete%' OR action LIKE '%edit%' OR action LIKE '%update%' OR action LIKE '%change%')";
$stmt = $db->prepare($query);
$stmt->execute([$today]);
$system_changes = $stmt->fetch(PDO::FETCH_ASSOC)['changes'];

// Handle actions
if ($_POST) {
    if (isset($_POST['refresh'])) {
        // Just reload the page
        header("Location: systemlogs.php?" . http_build_query($_GET));
        exit();
    }
    
    if (isset($_POST['export_csv'])) {
        // Export to CSV functionality
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="system_logs_' . date('Y-m-d') . '.csv"');
        
        $output = fopen('php://output', 'w');
        fputcsv($output, ['Timestamp', 'User', 'Action', 'Details', 'IP Address', 'Status']);
        
        $export_query = "SELECT al.*, u.username, u.full_name 
                        FROM activity_logs al 
                        LEFT JOIN users u ON al.user_id = u.id 
                        ORDER BY al.created_at DESC 
                        LIMIT 1000";
        $stmt_export = $db->prepare($export_query);
        $stmt_export->execute();
        $export_logs = $stmt_export->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($export_logs as $log) {
            $user_display = $log['username'] ? $log['full_name'] . ' (' . $log['username'] . ')' : 'System';
            $status = getStatusFromAction($log['action']);
            fputcsv($output, [
                $log['created_at'],
                $user_display,
                $log['action'],
                $log['details'] ?? '',
                $log['ip_address'],
                $status
            ]);
        }
        fclose($output);
        exit();
    }
}

// Helper function to determine status from action
function getStatusFromAction($action) {
    $action_lower = strtolower($action);
    if (strpos($action_lower, 'fail') !== false || strpos($action_lower, 'error') !== false) {
        return 'Failed';
    } elseif (strpos($action_lower, 'running') !== false || strpos($action_lower, 'start') !== false) {
        return 'Running';
    } else {
        return 'Success';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>CinemaAdmin - System Logs</title>
  <style>
    /* ... (keep all your existing CSS styles) ... */
    * { margin: 0; padding: 0; box-sizing: border-box; }

    body {
      font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
      background: #2a2a2a;
      color: #fff;
      min-height: 100vh;
    }

    .container { display: flex; min-height: 100vh; }

    .sidebar {
      width: 200px;
      background: #3a3a3a;
    }

    .logo {
      display: flex; align-items: center; gap: 8px;
      padding: 20px; background: #2a2a2a;
    }
    .logo-icon { width: 20px; height: 20px; background: #666; border-radius: 2px; }
    .logo-text { color: #ff6b6b; font-size: 16px; font-weight: 600; }

    .nav-menu { list-style: none; margin-top: 10px; }
    .nav-item {
      display: block; padding: 14px 20px;
      color: #d0d0d0; font-size: 13px;
      text-decoration: none; transition: 0.2s;
    }
    .nav-item:hover { background: rgba(255,255,255,0.05); color: #fff; }
    .nav-item.active { background: #d32f2f; color: #fff; font-weight: 600; }

    .main-content { flex: 1; padding: 20px; }

    .header {
      background: #4a4a4a; padding: 20px 30px;
      border-radius: 10px; margin-bottom: 20px;
      display: flex; justify-content: space-between; align-items: center;
    }
    .header-title { color: #ff7b7b; font-size: 24px; font-weight: 600; }

    .user-info {
      color: #d0d0d0;
      font-size: 14px;
    }

    .logout-btn {
      background: #d32f2f;
      color: white;
      border: none;
      padding: 8px 16px;
      border-radius: 5px;
      cursor: pointer;
      margin-left: 10px;
      text-decoration: none;
      display: inline-block;
      font-size: 12px;
    }

    .header-actions { display: flex; gap: 10px; }
    .btn {
      padding: 8px 12px; border-radius: 5px;
      font-size: 13px; font-weight: 600;
      border: none; cursor: pointer;
    }
    .btn-green { background: #2ecc71; color: #fff; }
    .btn-blue { background: #3498db; color: #fff; }
    .btn-yellow { background: #f1c40f; color: #000; }

    .stats-grid {
      display: grid; grid-template-columns: repeat(4,1fr);
      gap: 15px; margin-bottom: 20px;
    }
    .stat-card {
      background: #6b4f4f; border-radius: 10px;
      padding: 30px 20px; text-align: center;
    }
    .stat-value { font-size: 36px; font-weight: bold; margin-bottom: 8px; }
    .stat-label { font-size: 13px; color: #d0d0d0; }

    .search-bar {
      margin-bottom: 20px;
    }
    .search-bar form {
      display: flex;
      gap: 10px;
    }
    .search-bar input {
      flex: 1; padding: 10px;
      border-radius: 5px; border: none;
      background: #3a3a3a; color: #fff;
      font-size: 13px;
    }
    .search-bar button {
      background: #2196F3;
      color: white;
      border: none;
      padding: 10px 20px;
      border-radius: 5px;
      cursor: pointer;
      font-size: 13px;
    }

    /* Table */
    .log-table { 
      width: 100%; 
      border-collapse: collapse;
      font-size: 13px;
    }
    .log-table thead { background: #6b5252; }
    .log-table th {
      padding: 12px 15px; text-align: left;
      color: #ff9999; font-weight: 600; font-size: 13px;
    }
    .log-table td {
      padding: 12px 15px; font-size: 13px;
      background: #3a3a3a; color: #d0d0d0;
      border-bottom: 1px solid #4a4a4a;
    }
    .log-table tbody tr:hover {
      background: #4a4a4a;
    }

    /* Status labels */
    .status-success { color: #2ecc71; font-weight: 600; }
    .status-failed  { color: #e74c3c; font-weight: 600; }
    .status-running { color: #f1c40f; font-weight: 600; }

    .no-data {
      text-align: center;
      color: #999;
      font-style: italic;
      padding: 20px;
    }

    /* Pagination */
    .pagination {
      display: flex; 
      justify-content: space-between;
      align-items: center;
      margin-top: 15px;
    }
    .pagination-info {
      color: #d0d0d0;
      font-size: 13px;
    }
    .pagination-buttons {
      display: flex; 
      gap: 8px;
    }
    .pagination button {
      background: #3a3a3a; color: #fff;
      border: none; padding: 6px 10px;
      border-radius: 4px; cursor: pointer;
      font-size: 13px;
    }
    .pagination button.active {
      background: #d32f2f; font-weight: 600;
    }
    .pagination button:disabled {
      background: #555;
      color: #999;
      cursor: not-allowed;
    }

    @media(max-width:1200px){
      .stats-grid{ grid-template-columns: repeat(2,1fr); }
      .log-table { font-size: 12px; }
      .log-table th, .log-table td { padding: 8px 10px; }
    }

    @media(max-width:768px){
      .container{ flex-direction: column; }
      .sidebar{ width: 100%; }
      .header{ flex-direction: column; gap: 10px; text-align: center; }
      .header-actions{ justify-content: center; }
      .log-table { font-size: 11px; }
      .log-table th, .log-table td { padding: 6px 8px; }
      .pagination{ flex-direction: column; gap: 10px; text-align: center; }
    }
  </style>
</head>
<body>
  <div class="container">
    <aside class="sidebar">
      <div class="logo">
        <div class="logo-icon"></div>
        <div class="logo-text">CinemaAdmin</div>
      </div>
      <ul class="nav-menu">
        <li><a href="dashboard.php" class="nav-item">Dashboard</a></li>
        <li><a href="tellermanagement.php" class="nav-item">Teller Management</a></li>
        <li><a href="moviemanagement.php" class="nav-item">Movie Management</a></li>
        <li><a href="activitylogs.php" class="nav-item">Activity Logs</a></li>
        <li><a href="systemlogs.php" class="nav-item active">System Logs</a></li>
        <li><a href="salesreport.php" class="nav-item">Sales Reports</a></li>
        <li><a href="performance.php" class="nav-item">Performance Reports</a></li>
        <li><a href="settings.php" class="nav-item">Settings</a></li>
      </ul>
    </aside>

    <main class="main-content">
      <div class="header">
        <h1 class="header-title">System Logs</h1>
        <div class="user-info">
          Welcome, <?php echo htmlspecialchars($_SESSION['full_name']); ?> (<?php echo $_SESSION['role']; ?>)
          <a href="logout.php" class="logout-btn">Logout</a>
        </div>
      </div>

      <!-- Stats -->
      <div class="stats-grid">
        <div class="stat-card"><div class="stat-value"><?php echo $total_activities; ?></div><div class="stat-label">Total Activities Today</div></div>
        <div class="stat-card"><div class="stat-value"><?php echo $active_users; ?></div><div class="stat-label">Users Active</div></div>
        <div class="stat-card"><div class="stat-value"><?php echo $transactions; ?></div><div class="stat-label">Transactions Today</div></div>
        <div class="stat-card"><div class="stat-value"><?php echo $system_changes; ?></div><div class="stat-label">System Changes</div></div>
      </div>

      <!-- Search and Actions -->
      <div class="header-actions">
        <form method="POST" style="display: inline;">
          <button type="submit" name="refresh" class="btn btn-green">Refresh</button>
        </form>
        <form method="POST" style="display: inline;">
          <button type="submit" name="export_csv" class="btn btn-blue">Export CSV</button>
        </form>
        <button class="btn btn-yellow" onclick="window.print()">Print</button>
      </div>

      <!-- Search -->
      <div class="search-bar">
        <form method="GET" action="systemlogs.php">
          <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search by user, action, ticket ID, IP address...">
          <button type="submit">Search</button>
          <?php if ($search): ?>
            <a href="systemlogs.php" class="btn" style="background: #e74c3c; color: white; text-decoration: none; padding: 10px 15px; border-radius: 5px;">Clear</a>
          <?php endif; ?>
        </form>
      </div>

      <!-- Table -->
      <table class="log-table">
        <thead>
          <tr>
            <th>Timestamp</th>
            <th>User</th>
            <th>Action</th>
            <th>Details</th>
            <th>IP Address</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($system_logs) > 0): ?>
            <?php foreach ($system_logs as $log): ?>
            <tr>
              <td><?php echo date('Y-m-d H:i:s', strtotime($log['created_at'])); ?></td>
              <td>
                <?php 
                  if ($log['username']) {
                    echo htmlspecialchars($log['full_name'] . ' (' . $log['username'] . ')');
                  } else {
                    echo 'System';
                  }
                ?>
              </td>
              <td><?php echo htmlspecialchars($log['action']); ?></td>
              <td><?php echo htmlspecialchars($log['details'] ?? 'No details'); ?></td>
              <td><?php echo htmlspecialchars($log['ip_address']); ?></td>
              <td class="status-<?php echo strtolower(getStatusFromAction($log['action'])); ?>">
                <?php echo getStatusFromAction($log['action']); ?>
              </td>
            </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="6" class="no-data">
                <?php echo $search ? 'No system logs found for your search.' : 'No system logs available.'; ?>
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>

      <!-- Pagination -->
      <div class="pagination">
        <div class="pagination-info">
          Showing <?php echo count($system_logs); ?> of <?php echo $total_logs; ?> records
          <?php if ($search): ?>
            (Filtered)
          <?php endif; ?>
        </div>
        <?php if ($total_pages > 1): ?>
        <div class="pagination-buttons">
          <button <?php echo $page <= 1 ? 'disabled' : ''; ?> 
                  onclick="window.location.href='systemlogs.php?<?php echo http_build_query(array_merge($_GET, ['page' => 1])); ?>'">
            First
          </button>
          <button <?php echo $page <= 1 ? 'disabled' : ''; ?> 
                  onclick="window.location.href='systemlogs.php?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>'">
            Prev
          </button>
          
          <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
            <button class="<?php echo $i == $page ? 'active' : ''; ?>" 
                    onclick="window.location.href='systemlogs.php?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>'">
              <?php echo $i; ?>
            </button>
          <?php endfor; ?>
          
          <button <?php echo $page >= $total_pages ? 'disabled' : ''; ?> 
                  onclick="window.location.href='systemlogs.php?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>'">
            Next
          </button>
          <button <?php echo $page >= $total_pages ? 'disabled' : ''; ?> 
                  onclick="window.location.href='systemlogs.php?<?php echo http_build_query(array_merge($_GET, ['page' => $total_pages])); ?>'">
            Last
          </button>
        </div>
        <?php endif; ?>
      </div>
    </main>
  </div>

  <script>
    // Auto-refresh every 30 seconds
    setTimeout(function() {
      window.location.reload();
    }, 30000);
  </script>
</body>
</html>