<?php
// performance.php
include 'config.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Get overall performance statistics
$query = "SELECT 
            COALESCE(SUM(total_amount), 0) as total_revenue,
            COUNT(*) as total_tickets,
            COALESCE(AVG(total_amount), 0) as avg_ticket_price
          FROM reservations 
          WHERE status = 'confirmed' 
          AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
$stmt = $db->prepare($query);
$stmt->execute();
$overall_stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Calculate occupancy rate (assuming 100 seats per show and 8 shows per day for 30 days)
$total_seats_capacity = 100 * 8 * 30; // 100 seats × 8 shows × 30 days
$occupancy_rate = $overall_stats['total_tickets'] > 0 ? 
                 ($overall_stats['total_tickets'] / $total_seats_capacity) * 100 : 0;

// Get show statistics
$query = "SELECT 
            COUNT(*) as total_shows,
            SUM(CASE WHEN available_seats = 0 THEN 1 ELSE 0 END) as sold_out_shows,
            SUM(CASE WHEN available_seats > 0 AND available_seats < 100 THEN 1 ELSE 0 END) as active_shows
          FROM showtimes 
          WHERE show_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
$stmt = $db->prepare($query);
$stmt->execute();
$show_stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Get peak day and time
$query = "SELECT 
            DAYNAME(r.created_at) as peak_day,
            HOUR(r.created_at) as peak_hour,
            COUNT(*) as ticket_count
          FROM reservations r
          WHERE r.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
          AND r.status = 'confirmed'
          GROUP BY DAYNAME(r.created_at), HOUR(r.created_at)
          ORDER BY ticket_count DESC
          LIMIT 1";
$stmt = $db->prepare($query);
$stmt->execute();
$peak_data = $stmt->fetch(PDO::FETCH_ASSOC);

$peak_day = $peak_data['peak_day'] ?? 'Friday';
$peak_hour = $peak_data['peak_hour'] ?? 19; // 7 PM
$peak_time = date('g:i A', strtotime($peak_hour . ':00:00')) . '–' . date('g:i A', strtotime(($peak_hour + 2) . ':00:00'));

// Get performance by day of week
$query = "SELECT 
            DAYNAME(r.created_at) as day_name,
            COUNT(*) as tickets_sold,
            COALESCE(SUM(r.total_amount), 0) as revenue,
            COUNT(DISTINCT s.id) as shows_count,
            COALESCE(AVG(r.total_amount), 0) as avg_ticket_price
          FROM reservations r
          JOIN showtimes s ON r.showtime_id = s.id
          WHERE r.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
          AND r.status = 'confirmed'
          GROUP BY DAYNAME(r.created_at)
          ORDER BY FIELD(DAYNAME(r.created_at), 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday')";
$stmt = $db->prepare($query);
$stmt->execute();
$daily_performance = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate occupancy for each day
foreach ($daily_performance as &$day) {
    $day_shows = $show_stats['total_shows'] / 7; // Assuming equal distribution
    $day_capacity = $day_shows * 100; // 100 seats per show
    $day['occupancy_rate'] = $day_capacity > 0 ? ($day['tickets_sold'] / $day_capacity) * 100 : 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>CinemaAdmin - Performance Overview</title>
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

    /* KPI cards */
    .stats-grid {
      display: grid; grid-template-columns: repeat(4,1fr);
      gap: 15px; margin-bottom: 30px;
    }
    .stat-card {
      background: #6b4f4f; border-radius: 10px;
      padding: 25px 20px; text-align: center;
    }
    .stat-value { font-size: 28px; font-weight: bold; margin-bottom: 6px; }
    .stat-label { font-size: 13px; color: #d0d0d0; }

    /* KPI indicators */
    .kpi-section {
      background: #4a4a4a; border-radius: 10px;
      padding: 25px 30px; margin-bottom: 20px;
    }
    .section-title {
      color: #ff7b7b; font-size: 18px; font-weight: 600;
      margin-bottom: 20px;
    }
    .kpi-grid {
      display: grid; grid-template-columns: repeat(4,1fr);
      gap: 15px;
    }
    .kpi-card {
      background: #3a3a3a; border-radius: 10px;
      padding: 15px; text-align: center;
    }
    .kpi-value { font-size: 20px; font-weight: bold; margin-bottom: 4px; }
    .kpi-label { font-size: 13px; color: #d0d0d0; }

    /* Performance by day */
    .day-table {
      width: 100%; border-collapse: collapse;
      font-size: 13px; margin-top: 10px;
    }
    .day-table thead { background: #6b5252; }
    .day-table th {
      padding: 10px; text-align: left;
      color: #ff9999; font-weight: 600;
    }
    .day-table td {
      padding: 10px; background: #3a3a3a; color: #d0d0d0;
    }
    .day-table tbody tr:not(:last-child) td {
      border-bottom: 1px solid #4a4a4a;
    }

    .day-table tbody tr:hover {
      background: #5a5a5a;
    }

    @media(max-width:1200px){
      .stats-grid, .kpi-grid { grid-template-columns: repeat(2,1fr); }
    }
    @media(max-width:768px){
      .container{ flex-direction: column; }
      .sidebar{ width: 100%; }
      .header{ flex-direction: column; gap: 10px; text-align: center; }
      .stats-grid, .kpi-grid { grid-template-columns: 1fr; }
      .day-table { font-size: 12px; }
      .day-table th, .day-table td { padding: 8px; }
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
        <li><a href="systemlogs.php" class="nav-item">System Logs</a></li>
        <li><a href="salesreport.php" class="nav-item">Sales Reports</a></li>
        <li><a href="performance.php" class="nav-item active">Performance Reports</a></li>
        <li><a href="settings.php" class="nav-item">Settings</a></li>
      </ul>
    </aside>

    <main class="main-content">
      <div class="header">
        <h1 class="header-title">Performance Overview</h1>
        <div class="user-info">
          Welcome, <?php echo htmlspecialchars($_SESSION['full_name']); ?> (<?php echo $_SESSION['role']; ?>)
          <a href="logout.php" class="logout-btn">Logout</a>
        </div>
      </div>

      <!-- Top KPIs -->
      <div class="stats-grid">
        <div class="stat-card">
          <div class="stat-value">₱<?php echo number_format($overall_stats['total_revenue'], 2); ?></div>
          <div class="stat-label">Revenue (30 Days)</div>
        </div>
        <div class="stat-card">
          <div class="stat-value"><?php echo number_format($overall_stats['total_tickets']); ?></div>
          <div class="stat-label">Tickets Sold</div>
        </div>
        <div class="stat-card">
          <div class="stat-value"><?php echo number_format($occupancy_rate, 1); ?>%</div>
          <div class="stat-label">Average Occupancy</div>
        </div>
        <div class="stat-card">
          <div class="stat-value">₱<?php echo number_format($overall_stats['avg_ticket_price'], 2); ?></div>
          <div class="stat-label">Average Ticket Price</div>
        </div>
      </div>

      <!-- KPI Indicators -->
      <section class="kpi-section">
        <div class="section-title">Key Performance Indicators (Last 30 Days)</div>
        <div class="kpi-grid">
          <div class="kpi-card">
            <div class="kpi-value"><?php echo number_format($show_stats['total_shows']); ?></div>
            <div class="kpi-label">Total Shows</div>
          </div>
          <div class="kpi-card">
            <div class="kpi-value"><?php echo number_format($show_stats['sold_out_shows']); ?></div>
            <div class="kpi-label">Sold Out</div>
          </div>
          <div class="kpi-card">
            <div class="kpi-value"><?php echo number_format($show_stats['active_shows']); ?></div>
            <div class="kpi-label">Active Shows</div>
          </div>
          <div class="kpi-card">
            <div class="kpi-value"><?php echo number_format($show_stats['total_shows'] - $show_stats['sold_out_shows'] - $show_stats['active_shows']); ?></div>
            <div class="kpi-label">Low Occupancy</div>
          </div>
          <div class="kpi-card">
            <div class="kpi-value"><?php echo $peak_day; ?></div>
            <div class="kpi-label">Peak Day</div>
          </div>
          <div class="kpi-card">
            <div class="kpi-value"><?php echo $peak_time; ?></div>
            <div class="kpi-label">Peak Time</div>
          </div>
        </div>
      </section>

      <!-- Performance by Day -->
      <section class="kpi-section">
        <div class="section-title">Performance by Day of Week (Last 30 Days)</div>
        <table class="day-table">
          <thead>
            <tr>
              <th>Day</th>
              <th>Revenue</th>
              <th>Tickets Sold</th>
              <th>Occupancy</th>
              <th>Shows</th>
              <th>Avg Ticket Price</th>
            </tr>
          </thead>
          <tbody>
            <?php if (count($daily_performance) > 0): ?>
              <?php foreach ($daily_performance as $day): ?>
              <tr>
                <td><?php echo htmlspecialchars($day['day_name']); ?></td>
                <td>₱<?php echo number_format($day['revenue'], 2); ?></td>
                <td><?php echo number_format($day['tickets_sold']); ?></td>
                <td><?php echo number_format($day['occupancy_rate'], 1); ?>%</td>
                <td><?php echo number_format($day['shows_count']); ?></td>
                <td>₱<?php echo number_format($day['avg_ticket_price'], 2); ?></td>
              </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="6" style="text-align: center; color: #999; font-style: italic;">
                  No performance data available for the last 30 days.
                </td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </section>
    </main>
  </div>

  <script>
    // Add some interactivity to the performance table
    document.addEventListener('DOMContentLoaded', function() {
      const tableRows = document.querySelectorAll('.day-table tbody tr');
      
      tableRows.forEach(row => {
        row.addEventListener('click', function() {
          const day = this.cells[0].textContent;
          const revenue = this.cells[1].textContent;
          const tickets = this.cells[2].textContent;
          const occupancy = this.cells[3].textContent;
          
          console.log(`Day: ${day}, Revenue: ${revenue}, Tickets: ${tickets}, Occupancy: ${occupancy}`);
          // In a real implementation, you could show a detailed modal for the selected day
        });
      });
    });
  </script>
</body>
</html>