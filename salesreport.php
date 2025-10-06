<?php
// salesreport.php
include 'config.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Date range handling
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$period = isset($_GET['period']) ? $_GET['period'] : 'monthly';

// Set date range based on period
switch ($period) {
    case 'today':
        $start_date = date('Y-m-d');
        $end_date = date('Y-m-d');
        break;
    case 'weekly':
        $start_date = date('Y-m-d', strtotime('-7 days'));
        $end_date = date('Y-m-d');
        break;
    case 'monthly':
        $start_date = date('Y-m-01');
        $end_date = date('Y-m-d');
        break;
    case 'yearly':
        $start_date = date('Y-01-01');
        $end_date = date('Y-m-d');
        break;
    case 'custom':
        // Use the provided custom dates
        break;
}

// Get total sales data
$query = "SELECT 
            COUNT(*) as total_tickets,
            SUM(total_amount) as total_sales,
            AVG(total_amount) as avg_ticket_price
          FROM reservations 
          WHERE status != 'cancelled' 
          AND DATE(created_at) BETWEEN ? AND ?";
$stmt = $db->prepare($query);
$stmt->execute([$start_date, $end_date]);
$sales_data = $stmt->fetch(PDO::FETCH_ASSOC);

// Get previous period data for comparison
$prev_start_date = date('Y-m-d', strtotime($start_date . ' -1 month'));
$prev_end_date = date('Y-m-d', strtotime($end_date . ' -1 month'));

$query = "SELECT 
            COUNT(*) as total_tickets,
            SUM(total_amount) as total_sales,
            AVG(total_amount) as avg_ticket_price
          FROM reservations 
          WHERE status != 'cancelled' 
          AND DATE(created_at) BETWEEN ? AND ?";
$stmt = $db->prepare($query);
$stmt->execute([$prev_start_date, $prev_end_date]);
$prev_sales_data = $stmt->fetch(PDO::FETCH_ASSOC);

// Calculate growth percentages
$total_sales_growth = 0;
$tickets_growth = 0;
$avg_price_growth = 0;

if ($prev_sales_data['total_sales'] > 0) {
    $total_sales_growth = (($sales_data['total_sales'] - $prev_sales_data['total_sales']) / $prev_sales_data['total_sales']) * 100;
    $tickets_growth = (($sales_data['total_tickets'] - $prev_sales_data['total_tickets']) / $prev_sales_data['total_tickets']) * 100;
    $avg_price_growth = (($sales_data['avg_ticket_price'] - $prev_sales_data['avg_ticket_price']) / $prev_sales_data['avg_ticket_price']) * 100;
}

// Get daily average revenue
$days_diff = (strtotime($end_date) - strtotime($start_date)) / (60 * 60 * 24) + 1;
$avg_daily_revenue = $sales_data['total_sales'] / max(1, $days_diff);

// Get payment method breakdown
$query = "SELECT 
            payment_method,
            COUNT(*) as transaction_count,
            SUM(total_amount) as total_amount
          FROM reservations 
          WHERE status != 'cancelled' 
          AND DATE(created_at) BETWEEN ? AND ?
          GROUP BY payment_method";
$stmt = $db->prepare($query);
$stmt->execute([$start_date, $end_date]);
$payment_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate payment percentages
$payment_breakdown = [];
$total_payment_amount = 0;

foreach ($payment_data as $payment) {
    $total_payment_amount += $payment['total_amount'];
}

foreach ($payment_data as $payment) {
    $percentage = $total_payment_amount > 0 ? ($payment['total_amount'] / $total_payment_amount) * 100 : 0;
    $payment_breakdown[] = [
        'method' => $payment['payment_method'],
        'amount' => $payment['total_amount'],
        'percentage' => $percentage
    ];
}

// Get top performing movies
$query = "SELECT 
            m.title,
            COUNT(r.id) as tickets_sold,
            SUM(r.total_amount) as revenue
          FROM reservations r
          JOIN showtimes s ON r.showtime_id = s.id
          JOIN movies m ON s.movie_id = m.id
          WHERE r.status != 'cancelled' 
          AND DATE(r.created_at) BETWEEN ? AND ?
          GROUP BY m.id, m.title
          ORDER BY revenue DESC
          LIMIT 5";
$stmt = $db->prepare($query);
$stmt->execute([$start_date, $end_date]);
$top_movies = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get daily sales trend
$query = "SELECT 
            DATE(created_at) as sale_date,
            COUNT(*) as daily_tickets,
            SUM(total_amount) as daily_revenue
          FROM reservations 
          WHERE status != 'cancelled' 
          AND DATE(created_at) BETWEEN ? AND ?
          GROUP BY DATE(created_at)
          ORDER BY sale_date";
$stmt = $db->prepare($query);
$stmt->execute([$start_date, $end_date]);
$daily_trend = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Format dates for display
$display_start_date = date('F j, Y', strtotime($start_date));
$display_end_date = date('F j, Y', strtotime($end_date));
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>CinemaAdmin - Sales Report</title>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
      display: flex; justify-content: space-between; align-items: center;
      background: #4a4a4a; padding: 20px 30px;
      border-radius: 10px; margin-bottom: 20px;
    }
    .header-title { color: #ff7b7b; font-size: 24px; font-weight: 600; }

    .header-actions { display: flex; gap: 10px; }
    .btn {
      padding: 8px 12px; border-radius: 5px;
      font-size: 13px; font-weight: 600;
      border: none; cursor: pointer;
    }
    .btn-green { background: #2ecc71; color: #fff; }
    .btn-blue { background: #3498db; color: #fff; }
    .btn-teal { background: #1abc9c; color: #fff; }
    .btn-yellow { background: #f1c40f; color: #000; }
    .btn-red { background: #e74c3c; color: #fff; }

    .filters {
      background: #4a4a4a; padding: 20px; border-radius: 10px; margin-bottom: 20px;
    }
    .filter-group { display: flex; gap: 15px; align-items: center; margin-bottom: 10px; }
    .filter-label { color: #d0d0d0; font-size: 13px; min-width: 100px; }
    .filter-select, .filter-input {
      padding: 8px 12px; border-radius: 5px; border: 1px solid #555;
      background: #2a2a2a; color: #fff; font-size: 13px;
    }
    .filter-select { min-width: 150px; }

    .reporting-period {
      font-size: 13px; color: #d0d0d0;
      margin: 10px 0 20px;
      background: #3a3a3a; padding: 15px; border-radius: 5px;
    }

    .stats-grid {
      display: grid; grid-template-columns: repeat(4,1fr);
      gap: 15px; margin-bottom: 30px;
    }
    .stat-card {
      background: #6b4f4f; border-radius: 10px;
      padding: 30px 20px; text-align: center;
    }
    .stat-value { font-size: 32px; font-weight: bold; margin-bottom: 6px; }
    .stat-label { font-size: 13px; color: #d0d0d0; }
    .stat-sub { font-size: 12px; color: #ffcc99; }
    .stat-sub.positive { color: #2ecc71; }
    .stat-sub.negative { color: #e74c3c; }

    .section {
      background: #4a4a4a; border-radius: 10px;
      padding: 25px 30px; margin-bottom: 20px;
    }
    .section-title {
      color: #ffa366; font-size: 18px; font-weight: 600;
      margin-bottom: 20px;
    }

    .revenue-list {
      display: grid; gap: 10px;
      font-size: 13px; color: #d0d0d0;
    }
    .revenue-item {
      display: flex; justify-content: space-between;
    }
    .revenue-item.total {
      font-weight: bold; color: #ff6b6b;
      border-top: 1px solid #666; padding-top: 10px;
    }

    .payment-grid {
      display: grid; grid-template-columns: repeat(4,1fr);
      gap: 15px;
    }
    .payment-card {
      background: #3a3a3a; border-radius: 10px;
      padding: 20px; text-align: center;
    }
    .payment-label { font-size: 13px; color: #ff9999; margin-bottom: 6px; }
    .payment-value { font-size: 18px; font-weight: bold; margin-bottom: 4px; }
    .payment-percent { font-size: 12px; color: #d0d0d0; }

    .chart-container {
      background: #3a3a3a; border-radius: 10px; padding: 20px; margin-bottom: 20px;
    }
    .chart-title { color: #ffa366; font-size: 16px; font-weight: 600; margin-bottom: 15px; }

    .top-movies {
      display: grid; gap: 10px;
    }
    .movie-item {
      display: flex; justify-content: space-between; align-items: center;
      background: #3a3a3a; padding: 12px; border-radius: 5px;
    }
    .movie-info { flex: 1; }
    .movie-title { font-weight: 600; color: #ff7b7b; }
    .movie-stats { font-size: 12px; color: #d0d0d0; }
    .movie-revenue { font-weight: bold; color: #2ecc71; }

    @media(max-width:1200px){
      .stats-grid, .payment-grid { grid-template-columns: repeat(2,1fr); }
    }
    @media(max-width:768px){
      .stats-grid, .payment-grid { grid-template-columns: 1fr; }
      .container { flex-direction: column; }
      .sidebar { width: 100%; }
      .header { flex-direction: column; gap: 10px; text-align: center; }
      .filter-group { flex-direction: column; align-items: flex-start; }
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
        <li><a href="salesreport.php" class="nav-item active">Sales Reports</a></li>
        <li><a href="performance.php" class="nav-item">Performance Reports</a></li>
        <li><a href="settings.php" class="nav-item">Settings</a></li>
      </ul>
    </aside>

    <main class="main-content">
      <div class="header">
        <h1 class="header-title">Total Sales Report</h1>
        <div class="header-actions">
          <button class="btn btn-green" onclick="refreshReport()">Refresh</button>
          <button class="btn btn-blue" onclick="exportPDF()">Export PDF</button>
          <button class="btn btn-teal" onclick="exportExcel()">Export Excel</button>
          <button class="btn btn-yellow" onclick="printReport()">Print</button>
        </div>
      </div>

      <!-- Filters Section -->
      <div class="filters">
        <form method="GET" action="salesreport.php" id="reportForm">
          <div class="filter-group">
            <span class="filter-label">Report Period:</span>
            <select name="period" class="filter-select" onchange="updatePeriod()">
              <option value="today" <?php echo $period === 'today' ? 'selected' : ''; ?>>Today</option>
              <option value="weekly" <?php echo $period === 'weekly' ? 'selected' : ''; ?>>Last 7 Days</option>
              <option value="monthly" <?php echo $period === 'monthly' ? 'selected' : ''; ?>>This Month</option>
              <option value="yearly" <?php echo $period === 'yearly' ? 'selected' : ''; ?>>This Year</option>
              <option value="custom" <?php echo $period === 'custom' ? 'selected' : ''; ?>>Custom Range</option>
            </select>
          </div>
          
          <div class="filter-group" id="customDates" style="<?php echo $period === 'custom' ? 'display: flex;' : 'display: none;' ?>">
            <span class="filter-label">Start Date:</span>
            <input type="date" name="start_date" class="filter-input" value="<?php echo $start_date; ?>">
            <span class="filter-label">End Date:</span>
            <input type="date" name="end_date" class="filter-input" value="<?php echo $end_date; ?>">
          </div>
          
          <div class="filter-group">
            <button type="submit" class="btn btn-red">Generate Report</button>
          </div>
        </form>
      </div>

      <div class="reporting-period">
        Reporting Period: <?php echo $display_start_date; ?> – <?php echo $display_end_date; ?>
      </div>

      <!-- Key Statistics -->
      <div class="stats-grid">
        <div class="stat-card">
          <div class="stat-value">₱<?php echo number_format($sales_data['total_sales'] ?? 0, 2); ?></div>
          <div class="stat-label">Total Sales</div>
          <div class="stat-sub <?php echo $total_sales_growth >= 0 ? 'positive' : 'negative'; ?>">
            <?php echo ($total_sales_growth >= 0 ? '+' : '') . number_format($total_sales_growth, 1); ?>% from last period
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-value"><?php echo number_format($sales_data['total_tickets'] ?? 0); ?></div>
          <div class="stat-label">Total Tickets Sold</div>
          <div class="stat-sub <?php echo $tickets_growth >= 0 ? 'positive' : 'negative'; ?>">
            <?php echo ($tickets_growth >= 0 ? '+' : '') . number_format($tickets_growth, 1); ?>% from last period
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-value">₱<?php echo number_format($sales_data['avg_ticket_price'] ?? 0, 2); ?></div>
          <div class="stat-label">Average Ticket Price</div>
          <div class="stat-sub <?php echo $avg_price_growth >= 0 ? 'positive' : 'negative'; ?>">
            <?php echo ($avg_price_growth >= 0 ? '+' : '') . number_format($avg_price_growth, 1); ?>% from last period
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-value">₱<?php echo number_format($avg_daily_revenue, 2); ?></div>
          <div class="stat-label">Average Daily Revenue</div>
          <div class="stat-sub">Based on <?php echo $days_diff; ?> days</div>
        </div>
      </div>

      <!-- Revenue Summary -->
      <section class="section">
        <div class="section-title">Revenue Summary</div>
        <div class="revenue-list">
          <div class="revenue-item">
            <span>Gross Sales (Ticket Revenue)</span>
            <span>₱<?php echo number_format($sales_data['total_sales'] ?? 0, 2); ?></span>
          </div>
          <div class="revenue-item total">
            <span>Net Total Revenue</span>
            <span>₱<?php echo number_format($sales_data['total_sales'] ?? 0, 2); ?></span>
          </div>
        </div>
      </section>

      <!-- Payment Method Breakdown -->
      <section class="section">
        <div class="section-title">Payment Method Breakdown</div>
        <div class="payment-grid">
          <?php foreach ($payment_breakdown as $payment): ?>
          <div class="payment-card">
            <div class="payment-label"><?php echo ucfirst($payment['method']); ?></div>
            <div class="payment-value">₱<?php echo number_format($payment['amount'], 2); ?></div>
            <div class="payment-percent"><?php echo number_format($payment['percentage'], 1); ?>% of total</div>
          </div>
          <?php endforeach; ?>
        </div>
      </section>

      <!-- Top Performing Movies -->
      <section class="section">
        <div class="section-title">Top Performing Movies</div>
        <div class="top-movies">
          <?php if (!empty($top_movies)): ?>
            <?php foreach ($top_movies as $movie): ?>
            <div class="movie-item">
              <div class="movie-info">
                <div class="movie-title"><?php echo htmlspecialchars($movie['title']); ?></div>
                <div class="movie-stats"><?php echo number_format($movie['tickets_sold']); ?> tickets sold</div>
              </div>
              <div class="movie-revenue">₱<?php echo number_format($movie['revenue'], 2); ?></div>
            </div>
            <?php endforeach; ?>
          <?php else: ?>
            <div style="color: #999; text-align: center; padding: 20px;">No sales data available for the selected period.</div>
          <?php endif; ?>
        </div>
      </section>

      <!-- Daily Sales Chart -->
      <div class="chart-container">
        <div class="chart-title">Daily Sales Trend</div>
        <canvas id="salesChart" width="400" height="200"></canvas>
      </div>

    </main>
  </div>

  <script>
    function updatePeriod() {
      const period = document.querySelector('select[name="period"]').value;
      const customDates = document.getElementById('customDates');
      
      if (period === 'custom') {
        customDates.style.display = 'flex';
      } else {
        customDates.style.display = 'none';
      }
    }

    function refreshReport() {
      document.getElementById('reportForm').submit();
    }

    function exportPDF() {
      alert('PDF export functionality would be implemented here');
      // In real implementation, this would generate and download a PDF report
    }

    function exportExcel() {
      alert('Excel export functionality would be implemented here');
      // In real implementation, this would generate and download an Excel file
    }

    function printReport() {
      window.print();
    }

    // Initialize charts
    document.addEventListener('DOMContentLoaded', function() {
      // Sales Chart
      const salesCtx = document.getElementById('salesChart').getContext('2d');
      const salesChart = new Chart(salesCtx, {
        type: 'line',
        data: {
          labels: [<?php 
            $labels = [];
            foreach ($daily_trend as $day) {
              $labels[] = "'" . date('M j', strtotime($day['sale_date'])) . "'";
            }
            echo implode(', ', $labels);
          ?>],
          datasets: [{
            label: 'Daily Revenue',
            data: [<?php 
              $data = [];
              foreach ($daily_trend as $day) {
                $data[] = $day['daily_revenue'];
              }
              echo implode(', ', $data);
            ?>],
            borderColor: '#ff6b6b',
            backgroundColor: 'rgba(255, 107, 107, 0.1)',
            borderWidth: 2,
            fill: true,
            tension: 0.4
          }]
        },
        options: {
          responsive: true,
          plugins: {
            legend: {
              labels: {
                color: '#fff'
              }
            }
          },
          scales: {
            x: {
              ticks: {
                color: '#d0d0d0'
              },
              grid: {
                color: '#555'
              }
            },
            y: {
              ticks: {
                color: '#d0d0d0',
                callback: function(value) {
                  return '₱' + value.toLocaleString();
                }
              },
              grid: {
                color: '#555'
              }
            }
          }
        }
      });
    });
  </script>
</body>
</html>