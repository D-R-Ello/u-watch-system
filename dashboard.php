<?php
// dashboard.php
include 'config.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Get today's statistics
$today = date('Y-m-d');

// Total reservations today
$query = "SELECT COUNT(*) as total FROM reservations WHERE DATE(created_at) = ? AND status = 'confirmed'";
$stmt = $db->prepare($query);
$stmt->execute([$today]);
$total_reservations = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Active tellers
$query = "SELECT COUNT(*) as total FROM users WHERE role = 'teller' AND is_active = 1";
$stmt = $db->prepare($query);
$stmt->execute();
$total_tellers = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Movies playing today
$query = "SELECT COUNT(DISTINCT movie_id) as total FROM showtimes WHERE show_date = ?";
$stmt = $db->prepare($query);
$stmt->execute([$today]);
$total_movies = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Today's revenue
$query = "SELECT COALESCE(SUM(total_amount), 0) as revenue FROM reservations WHERE DATE(created_at) = ? AND status = 'confirmed'";
$stmt = $db->prepare($query);
$stmt->execute([$today]);
$today_revenue = $stmt->fetch(PDO::FETCH_ASSOC)['revenue'];

// Recent activity
$query = "SELECT al.*, u.username FROM activity_logs al 
          LEFT JOIN users u ON al.user_id = u.id 
          ORDER BY al.created_at DESC LIMIT 10";
$stmt = $db->prepare($query);
$stmt->execute();
$recent_activities = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>CinemaAdmin - Dashboard</title>
  <style>
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }

    body {
      font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
      background: #2a2a2a;
      color: #fff;
      min-height: 100vh;
    }

    .container {
      display: flex;
      min-height: 100vh;
    }

    .sidebar {
      width: 200px;
      background: #3a3a3a;
      padding: 0;
    }

    .logo {
      display: flex;
      align-items: center;
      gap: 8px;
      padding: 20px;
      background: #2a2a2a;
    }

    .logo-icon {
      width: 20px;
      height: 20px;
      background: #666;
      border-radius: 2px;
    }

    .logo-text {
      color: #ff6b6b;
      font-size: 16px;
      font-weight: 600;
    }

    .nav-menu {
      list-style: none;
      padding: 0;
      margin-top: 10px;
    }

    .nav-menu li {
      margin: 0;
    }

    .nav-item {
      display: block;
      padding: 14px 20px;
      cursor: pointer;
      transition: all 0.2s;
      color: #d0d0d0;
      font-size: 13px;
      text-decoration: none;
    }

    .nav-item:hover {
      background: rgba(255, 255, 255, 0.05);
    }

    .nav-item.active {
      background: #d32f2f;
      color: #fff;
    }

    .main-content {
      flex: 1;
      padding: 20px;
      background: #2a2a2a;
    }

    .header {
      background: #4a4a4a;
      padding: 20px 30px;
      border-radius: 10px;
      margin-bottom: 20px;
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    .header-title {
      color: #ff7b7b;
      font-size: 24px;
      font-weight: 600;
    }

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
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 15px;
      margin-bottom: 20px;
    }

    .stat-card {
      background: #6b4f4f;
      border-radius: 10px;
      padding: 35px 20px;
      text-align: center;
    }

    .stat-value {
      font-size: 48px;
      font-weight: bold;
      color: #fff;
      margin-bottom: 10px;
      line-height: 1;
    }

    .stat-label {
      color: #d0d0d0;
      font-size: 13px;
    }

    .activity-section {
      background: #4a4a4a;
      border-radius: 10px;
      padding: 25px 30px;
    }

    .section-title {
      color: #ff7b7b;
      font-size: 18px;
      font-weight: 600;
      margin-bottom: 20px;
    }

    .activity-table {
      width: 100%;
      border-collapse: collapse;
    }

    .activity-table thead {
      background: #6b5252;
    }

    .activity-table th {
      padding: 12px 15px;
      text-align: left;
      color: #ff9999;
      font-weight: 600;
      font-size: 13px;
    }

    .activity-table td {
      padding: 15px;
      color: #d0d0d0;
      font-size: 13px;
      background: #3a3a3a;
    }

    .activity-table tbody tr:not(:last-child) td {
      border-bottom: 1px solid #4a4a4a;
    }

    @media (max-width: 1200px) {
      .stats-grid {
        grid-template-columns: repeat(2, 1fr);
      }
    }

    @media (max-width: 768px) {
      .container {
        flex-direction: column;
      }

      .sidebar {
        width: 100%;
      }

      .stats-grid {
        grid-template-columns: 1fr;
      }
      
      .header {
        flex-direction: column;
        gap: 10px;
        text-align: center;
      }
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
        <li><a href="dashboard.php" class="nav-item active">Dashboard</a></li>
        <li><a href="tellermanagement.php" class="nav-item">Teller Management</a></li>
        <li><a href="moviemanagement.php" class="nav-item">Movie Management</a></li>
        <li><a href="activitylogs.php" class="nav-item">Activity Logs</a></li>
        <li><a href="systemlogs.php" class="nav-item">System Logs</a></li>
        <li><a href="salesreport.php" class="nav-item">Sales Reports</a></li>
        <li><a href="performance.php" class="nav-item">Performance Reports</a></li>
        <li><a href="settings.php" class="nav-item">Settings</a></li>
      </ul>
    </aside>

    <main class="main-content">
      <div class="header">
        <h1 class="header-title">Dashboard Overview</h1>
        <div class="user-info">
          Welcome, <?php echo htmlspecialchars($_SESSION['full_name']); ?> (<?php echo $_SESSION['role']; ?>)
          <a href="logout.php" class="logout-btn">Logout</a>
        </div>
      </div>

      <div class="stats-grid">
        <div class="stat-card">
          <div class="stat-value"><?php echo $total_reservations; ?></div>
          <div class="stat-label">Total Reservations Today</div>
        </div>
        <div class="stat-card">
          <div class="stat-value"><?php echo $total_tellers; ?></div>
          <div class="stat-label">Active Tellers</div>
        </div>
        <div class="stat-card">
          <div class="stat-value"><?php echo $total_movies; ?></div>
          <div class="stat-label">Movies Playing</div>
        </div>
        <div class="stat-card">
          <div class="stat-value">₱<?php echo number_format($today_revenue, 2); ?></div>
          <div class="stat-label">Today's Revenue</div>
        </div>
      </div>

      <div class="activity-section">
        <h2 class="section-title">Recent Activity</h2>
        <table class="activity-table">
          <thead>
            <tr>
              <th>Time</th>
              <th>User</th>
              <th>Action</th>
              <th>Details</th>
            </tr>
          </thead>
          <tbody>
            <?php if (count($recent_activities) > 0): ?>
              <?php foreach ($recent_activities as $activity): ?>
              <tr>
                <td><?php echo date('H:i', strtotime($activity['created_at'])); ?></td>
                <td><?php echo htmlspecialchars($activity['username']); ?></td>
                <td><?php echo htmlspecialchars($activity['action']); ?></td>
                <td><?php echo htmlspecialchars($activity['details']); ?></td>
              </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="4" style="text-align: center;">No recent activity</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </main>
  </div>
</body>
</html>