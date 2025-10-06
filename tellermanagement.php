<?php
// tellermanagement.php
include 'config.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Get teller statistics
$query = "SELECT COUNT(*) as total FROM users WHERE role = 'teller'";
$stmt = $db->prepare($query);
$stmt->execute();
$total_tellers = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Get active tellers today (users who have logged activity today)
$today = date('Y-m-d');
$query = "SELECT COUNT(DISTINCT user_id) as active FROM activity_logs 
          WHERE DATE(created_at) = ? AND user_id IN (SELECT id FROM users WHERE role = 'teller')";
$stmt = $db->prepare($query);
$stmt->execute([$today]);
$active_tellers = $stmt->fetch(PDO::FETCH_ASSOC)['active'];

// Get all tellers with their recent activity
$query = "SELECT u.*, 
          (SELECT COUNT(*) FROM reservations WHERE user_id = u.id AND DATE(created_at) = ?) as tickets_today,
          (SELECT MAX(created_at) FROM activity_logs WHERE user_id = u.id AND DATE(created_at) = ?) as last_activity
          FROM users u 
          WHERE u.role = 'teller' AND u.is_active = 1
          ORDER BY u.full_name";
$stmt = $db->prepare($query);
$stmt->execute([$today, $today]);
$tellers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get recent teller activity
$query = "SELECT al.*, u.full_name, u.username 
          FROM activity_logs al 
          JOIN users u ON al.user_id = u.id 
          WHERE u.role = 'teller' 
          ORDER BY al.created_at DESC 
          LIMIT 10";
$stmt = $db->prepare($query);
$stmt->execute();
$recent_activities = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle teller actions (add, edit, delete)
if ($_POST) {
    if (isset($_POST['add_teller'])) {
        $username = trim($_POST['username']);
        $password = 'password'; // Default password
        $full_name = trim($_POST['full_name']);
        $email = trim($_POST['email']);
        
        $query = "INSERT INTO users (username, password, role, full_name, email) VALUES (?, ?, 'teller', ?, ?)";
        $stmt = $db->prepare($query);
        $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT), $full_name, $email]);
        
        logActivity($_SESSION['user_id'], 'teller_added', "Added new teller: $full_name");
        $_SESSION['success'] = "Teller added successfully!";
        header("Location: tellermanagement.php");
        exit();
    }
    
    if (isset($_POST['delete_teller'])) {
        $teller_id = $_POST['teller_id'];
        $query = "UPDATE users SET is_active = 0 WHERE id = ?";
        $stmt = $db->prepare($query);
        $stmt->execute([$teller_id]);
        
        logActivity($_SESSION['user_id'], 'teller_deleted', "Deleted teller ID: $teller_id");
        $_SESSION['success'] = "Teller deleted successfully!";
        header("Location: tellermanagement.php");
        exit();
    }
}

// Display success message if exists
$success = '';
if (isset($_SESSION['success'])) {
    $success = $_SESSION['success'];
    unset($_SESSION['success']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CinemaAdmin - Teller Management</title>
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

        .nav-item {
            padding: 14px 20px;
            cursor: pointer;
            transition: all 0.2s;
            color: #d0d0d0;
            font-size: 13px;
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

        .success-message {
            background: #4caf50;
            color: white;
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 5px;
            text-align: center;
            font-weight: bold;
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
            margin-bottom: 20px;
        }

        .section-title {
            color: #ff7b7b;
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .add-teller-btn {
            background: #2196F3;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 5px;
            cursor: pointer;
            font-size: 12px;
            text-decoration: none;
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

        /* Currently active tellers (matches activity-section styling) */
        .tellers-section {
            background: #4a4a4a;
            border-radius: 10px;
            padding: 25px 30px;
            margin-bottom: 20px;
        }

        .tellers-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
        }

        .teller-card {
            background: #3a3a3a;
            border-radius: 10px;
            padding: 16px 18px;
        }

        .teller-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }

        .teller-name {
            font-weight: 600;
            font-size: 15px;
            color: #fff;
        }

        .teller-badge {
            background: #2e7d32;
            color: #eaffea;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            padding: 6px 10px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .teller-badge-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #9cff9c;
        }

        .teller-info {
            display: grid;
            gap: 8px;
            color: #d0d0d0;
            font-size: 13px;
        }

        .kv {
            display: flex;
            gap: 10px;
        }

        .kv .k {
            min-width: 110px;
            color: #bfbfbf;
        }

        .kv .v {
            color: #fff;
        }

        .teller-actions {
            margin-top: 10px;
            display: flex;
            gap: 8px;
        }

        .btn-edit, .btn-delete {
            padding: 6px 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 11px;
        }

        .btn-edit {
            background: #2196F3;
            color: white;
        }

        .btn-delete {
            background: #f44336;
            color: white;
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
            border-left: 3px solid transparent;
        }

        .nav-item:hover {
            background: rgba(255, 255, 255, 0.05);
            color: #fff;
        }

        .nav-item.active {
            background: #d32f2f;
            color: #fff;
            font-weight: 600;
            border-left: 3px solid #ffb3b3;
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
        }

        .modal-content {
            background: #3a3a3a;
            margin: 10% auto;
            padding: 30px;
            border-radius: 10px;
            width: 400px;
            max-width: 90%;
        }

        .modal h3 {
            color: #ff7b7b;
            margin-bottom: 20px;
        }

        .modal .form-group {
            margin-bottom: 15px;
        }

        .modal label {
            display: block;
            margin-bottom: 5px;
            color: #d0d0d0;
            font-size: 13px;
        }

        .modal input {
            width: 100%;
            padding: 10px;
            border-radius: 5px;
            border: 1px solid #555;
            background: #2a2a2a;
            color: #fff;
        }

        .modal-buttons {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }

        .modal-btn {
            flex: 1;
            padding: 10px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }

        .btn-cancel {
            background: #757575;
            color: white;
        }

        .btn-submit {
            background: #2196F3;
            color: white;
        }

        @media (max-width: 1200px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            .tellers-grid {
                grid-template-columns: 1fr;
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
                <li><a href="dashboard.php" class="nav-item">Dashboard</a></li>
                <li><a href="tellermanagement.php" class="nav-item active">Teller Management</a></li>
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
                <h1 class="header-title">Teller Management</h1>
                <div class="user-info">
                    Welcome, <?php echo htmlspecialchars($_SESSION['full_name']); ?> (<?php echo $_SESSION['role']; ?>)
                    <a href="logout.php" class="logout-btn">Logout</a>
                </div>
            </div>

            <?php if ($success): ?>
            <div class="success-message">
                <?php echo htmlspecialchars($success); ?>
            </div>
            <?php endif; ?>

            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-value"><?php echo $total_tellers; ?></div>
                    <div class="stat-label">Total Tellers</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value"><?php echo $active_tellers; ?></div>
                    <div class="stat-label">Active Today</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value">1</div>
                    <div class="stat-label">On Break</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value"><?php echo $total_tellers - $active_tellers; ?></div>
                    <div class="stat-label">Offline</div>
                </div>
            </div>

            <section class="tellers-section">
                <h2 class="section-title">
                    Currently Active Tellers
                    <button class="add-teller-btn" onclick="openAddTellerModal()">+ Add Teller</button>
                </h2>
                <div class="tellers-grid">
                    <?php foreach ($tellers as $teller): 
                        $is_active_today = !empty($teller['last_activity']);
                        $tickets_today = $teller['tickets_today'] ?? 0;
                    ?>
                    <article class="teller-card">
                        <div class="teller-top">
                            <div class="teller-name"><?php echo htmlspecialchars($teller['full_name']); ?></div>
                            <span class="teller-badge">
                                <span class="teller-badge-dot"></span> 
                                <?php echo $is_active_today ? 'Active' : 'Offline'; ?>
                            </span>
                        </div>
                        <div class="teller-info">
                            <div class="kv">
                                <div class="k">Username</div>
                                <div class="v"><?php echo htmlspecialchars($teller['username']); ?></div>
                            </div>
                            <div class="kv">
                                <div class="k">Email</div>
                                <div class="v"><?php echo htmlspecialchars($teller['email']); ?></div>
                            </div>
                            <div class="kv">
                                <div class="k">Tickets sold today</div>
                                <div class="v"><?php echo $tickets_today; ?></div>
                            </div>
                            <?php if ($is_active_today): ?>
                            <div class="kv">
                                <div class="k">Last activity</div>
                                <div class="v"><?php echo date('H:i', strtotime($teller['last_activity'])); ?></div>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="teller-actions">
                            <button class="btn-edit" onclick="editTeller(<?php echo $teller['id']; ?>)">Edit</button>
                            <form method="POST" style="display: inline;">
                                <input type="hidden" name="teller_id" value="<?php echo $teller['id']; ?>">
                                <button type="submit" name="delete_teller" class="btn-delete" 
                                        onclick="return confirm('Are you sure you want to delete this teller?')">Delete</button>
                            </form>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
            </section>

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
                                <td><?php echo htmlspecialchars($activity['full_name']); ?></td>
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

    <!-- Add Teller Modal -->
    <div id="addTellerModal" class="modal">
        <div class="modal-content">
            <h3>Add New Teller</h3>
            <form method="POST">
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" name="username" required>
                </div>
                <div class="form-group">
                    <label>Full Name</label>
                    <input type="text" name="full_name" required>
                </div>
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="email" required>
                </div>
                <div class="modal-buttons">
                    <button type="button" class="modal-btn btn-cancel" onclick="closeAddTellerModal()">Cancel</button>
                    <button type="submit" name="add_teller" class="modal-btn btn-submit">Add Teller</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openAddTellerModal() {
            document.getElementById('addTellerModal').style.display = 'block';
        }

        function closeAddTellerModal() {
            document.getElementById('addTellerModal').style.display = 'none';
        }

        function editTeller(tellerId) {
            alert('Edit functionality for teller ID: ' + tellerId + ' would go here');
            // In a real implementation, you would open an edit modal with the teller's data
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('addTellerModal');
            if (event.target == modal) {
                modal.style.display = 'none';
            }
        }
    </script>
</body>
</html>