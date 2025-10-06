<?php
// activitylogs.php
include 'config.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Handle filters
$date_from = $_GET['date_from'] ?? date('Y-m-d');
$date_to = $_GET['date_to'] ?? date('Y-m-d');
$user_filter = $_GET['user'] ?? '';
$action_filter = $_GET['action_type'] ?? '';

// Build query with filters
$query = "SELECT al.*, u.username, u.full_name 
          FROM activity_logs al 
          LEFT JOIN users u ON al.user_id = u.id 
          WHERE 1=1";
$params = [];

if ($date_from) {
    $query .= " AND DATE(al.created_at) >= ?";
    $params[] = $date_from;
}

if ($date_to) {
    $query .= " AND DATE(al.created_at) <= ?";
    $params[] = $date_to;
}

if ($user_filter) {
    $query .= " AND (u.username LIKE ? OR u.full_name LIKE ?)";
    $params[] = "%$user_filter%";
    $params[] = "%$user_filter%";
}

if ($action_filter && $action_filter !== 'Action Type') {
    $query .= " AND al.action LIKE ?";
    $params[] = "%$action_filter%";
}

$query .= " ORDER BY al.created_at DESC LIMIT 100";

$stmt = $db->prepare($query);
$stmt->execute($params);
$activities = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics for today
$today = date('Y-m-d');

// Total activities today
$query = "SELECT COUNT(*) as total FROM activity_logs WHERE DATE(created_at) = ?";
$stmt = $db->prepare($query);
$stmt->execute([$today]);
$total_activities = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Ticket sales today
$query = "SELECT COUNT(*) as sales FROM activity_logs WHERE DATE(created_at) = ? AND action LIKE '%ticket%'";
$stmt = $db->prepare($query);
$stmt->execute([$today]);
$ticket_sales = $stmt->fetch(PDO::FETCH_ASSOC)['sales'];

// Login events today
$query = "SELECT COUNT(*) as logins FROM activity_logs WHERE DATE(created_at) = ? AND action LIKE '%login%'";
$stmt = $db->prepare($query);
$stmt->execute([$today]);
$login_events = $stmt->fetch(PDO::FETCH_ASSOC)['logins'];

// System changes today
$query = "SELECT COUNT(*) as changes FROM activity_logs WHERE DATE(created_at) = ? AND (action LIKE '%add%' OR action LIKE '%delete%' OR action LIKE '%edit%' OR action LIKE '%update%')";
$stmt = $db->prepare($query);
$stmt->execute([$today]);
$system_changes = $stmt->fetch(PDO::FETCH_ASSOC)['changes'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>CinemaAdmin - Activity Logs</title>
  <style>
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
      display: flex;
      justify-content: space-between;
      align-items: center;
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

    .section {
      background: #4a4a4a; border-radius: 10px;
      padding: 25px 30px; margin-bottom: 20px;
    }
    .section-title {
      color: #ff7b7b; font-size: 18px; font-weight: 600;
      margin-bottom: 20px;
    }

    /* Filter form */
    .filter-form {
      display: grid; grid-template-columns: repeat(5,1fr);
      gap: 10px; margin-bottom: 20px;
    }
    .filter-form input, .filter-form select {
      padding: 8px; border-radius: 5px; border: none;
      background: #3a3a3a; color: #fff; font-size: 13px;
    }
    .btn-green {
      background: #2ecc71; color: #fff;
      border: none; border-radius: 5px;
      font-size: 13px; font-weight: 600;
      cursor: pointer; padding: 8px;
    }

    .btn-clear {
      background: #e74c3c; color: #fff;
      border: none; border-radius: 5px;
      font-size: 13px; font-weight: 600;
      cursor: pointer; padding: 8px;
      text-decoration: none;
      display: inline-block;
      text-align: center;
    }

    .filter-actions {
      display: flex;
      gap: 10px;
    }

    /* Table */
    .activity-table { 
      width: 100%; 
      border-collapse: collapse;
      font-size: 13px;
    }
    .activity-table thead { background: #6b5252; }
    .activity-table th {
      padding: 12px 15px; text-align: left;
      color: #ff9999; font-weight: 600; font-size: 13px;
    }
    .activity-table td {
      padding: 12px 15px;
      background: #3a3a3a; color: #d0d0d0;
      border-bottom: 1px solid #4a4a4a;
    }
    .activity-table tbody tr:hover {
      background: #4a4a4a;
    }

    /* Status labels */
    .status-success { color: #2ecc71; font-weight: 600; }
    .status-warning { color: #f1c40f; font-weight: 600; }
    .status-info    { color: #3498db; font-weight: 600; }
    .status-error   { color: #e74c3c; font-weight: 600; }

    .no-data {
      text-align: center;
      color: #999;
      font-style: italic;
      padding: 20px;
    }

    .pagination {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-top: 20px;
      font-size: 13px;
      color: #d0d0d0;
    }

    .export-btn {
      background: #3498db;
      color: white;
      border: none;
      padding: 8px 16px;
      border-radius: 5px;
      cursor: pointer;
      font-size: 13px;
      text-decoration: none;
      display: inline-block;
    }

    @media(max-width:1200px){
      .stats-grid{ grid-template-columns: repeat(2,1fr); }
      .filter-form{ grid-template-columns: 1fr; }
      .activity-table { font-size: 12px; }
      .activity-table th, .activity-table td { padding: 8px 10px; }
    }

    @media(max-width:768px){
      .container{ flex-direction: column; }
      .sidebar{ width: 100%; }
      .header{ flex-direction: column; gap: 10px; text-align: center; }
      .activity-table { font-size: 11px; }
      .activity-table th, .activity-table td { padding: 6px 8px; }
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
        <li><a href="activitylogs.php" class="nav-item active">Activity Logs</a></li>
        <li><a href="systemlogs.php" class="nav-item">System Logs</a></li>
        <li><a href="salesreport.php" class="nav-item">Sales Reports</a></li>
        <li><a href="performance.php" class="nav-item">Performance Reports</a></li>
        <li><a href="settings.php" class="nav-item">Settings</a></li>
      </ul>
    </aside>

    <main class="main-content">
      <div class="header">
        <h1 class="header-title">Activity Logs</h1>
        <div class="user-info">
          Welcome, <?php echo htmlspecialchars($_SESSION['full_name']); ?> (<?php echo $_SESSION['role']; ?>)
          <a href="logout.php" class="logout-btn">Logout</a>
        </div>
      </div>

      <!-- Stats -->
      <div class="stats-grid">
        <div class="stat-card"><div class="stat-value"><?php echo $total_activities; ?></div><div class="stat-label">Total Activities Today</div></div>
        <div class="stat-card"><div class="stat-value"><?php echo $ticket_sales; ?></div><div class="stat-label">Ticket Sales</div></div>
        <div class="stat-card"><div class="stat-value"><?php echo $login_events; ?></div><div class="stat-label">Login Events</div></div>
        <div class="stat-card"><div class="stat-value"><?php echo $system_changes; ?></div><div class="stat-label">System Changes</div></div>
      </div>

      <!-- Filter -->
      <section class="section">
        <h2 class="section-title">Filter Activity Logs</h2>
        <form class="filter-form" method="GET" action="activitylogs.php">
          <input type="date" name="date_from" value="<?php echo htmlspecialchars($date_from); ?>" placeholder="Date From">
          <input type="date" name="date_to" value="<?php echo htmlspecialchars($date_to); ?>" placeholder="Date To">
          <input type="text" name="user" value="<?php echo htmlspecialchars($user_filter); ?>" placeholder="User">
          <select name="action_type">
            <option value="">Action Type</option>
            <option value="ticket" <?php echo $action_filter === 'ticket' ? 'selected' : ''; ?>>Ticket Sale</option>
            <option value="login" <?php echo $action_filter === 'login' ? 'selected' : ''; ?>>Login</option>
            <option value="add" <?php echo $action_filter === 'add' ? 'selected' : ''; ?>>Add</option>
            <option value="edit" <?php echo $action_filter === 'edit' ? 'selected' : ''; ?>>Edit</option>
            <option value="delete" <?php echo $action_filter === 'delete' ? 'selected' : ''; ?>>Delete</option>
          </select>
          <div class="filter-actions">
            <button type="submit" class="btn-green">Apply Filter</button>
            <a href="activitylogs.php" class="btn-clear">Clear</a>
          </div>
        </form>
      </section>

      <!-- Table -->
      <section class="section">
        <table class="activity-table">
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
            <?php if (count($activities) > 0): ?>
              <?php foreach ($activities as $activity): ?>
              <tr>
                <td><?php echo date('Y-m-d H:i:s', strtotime($activity['created_at'])); ?></td>
                <td>
                  <?php 
                    if ($activity['username']) {
                      echo htmlspecialchars($activity['full_name'] . ' (' . $activity['username'] . ')');
                    } else {
                      echo 'System';
                    }
                  ?>
                </td>
                <td><?php echo htmlspecialchars($activity['action']); ?></td>
                <td><?php echo htmlspecialchars($activity['details'] ?? 'No details'); ?></td>
                <td><?php echo htmlspecialchars($activity['ip_address']); ?></td>
                <td class="
                  <?php
                    $action = strtolower($activity['action']);
                    if (strpos($action, 'fail') !== false || strpos($action, 'error') !== false) {
                      echo 'status-error';
                    } elseif (strpos($action, 'login') !== false) {
                      echo 'status-info';
                    } elseif (strpos($action, 'warning') !== false) {
                      echo 'status-warning';
                    } else {
                      echo 'status-success';
                    }
                  ?>
                ">
                  <?php
                    $action = strtolower($activity['action']);
                    if (strpos($action, 'fail') !== false || strpos($action, 'error') !== false) {
                      echo 'Error';
                    } elseif (strpos($action, 'login') !== false) {
                      echo 'Info';
                    } elseif (strpos($action, 'warning') !== false) {
                      echo 'Warning';
                    } else {
                      echo 'Success';
                    }
                  ?>
                </td>
              </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="6" class="no-data">No activity logs found for the selected filters.</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
        
        <div class="pagination">
          <div>Showing <?php echo count($activities); ?> records</div>
          <a href="export_activity.php?<?php echo http_build_query($_GET); ?>" class="export-btn">Export to CSV</a>
        </div>
      </section>
    </main>
  </div>

  <script>
    // Set default dates to today if not set
    document.addEventListener('DOMContentLoaded', function() {
      const dateFrom = document.querySelector('input[name="date_from"]');
      const dateTo = document.querySelector('input[name="date_to"]');
      
      if (!dateFrom.value) {
        dateFrom.value = '<?php echo date('Y-m-d'); ?>';
      }
      if (!dateTo.value) {
        dateTo.value = '<?php echo date('Y-m-d'); ?>';
      }
    });
  </script>
</body>
</html>