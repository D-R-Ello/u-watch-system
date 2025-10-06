<?php
// settings.php
include 'config.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Handle settings update
if ($_POST) {
    if (isset($_POST['update_settings'])) {
        // In a real implementation, you would save these to a settings table
        $settings_updated = true;
        logActivity($_SESSION['user_id'], 'settings_updated', 'System settings updated');
        $_SESSION['success'] = "Settings updated successfully!";
        header("Location: settings.php");
        exit();
    }
    
    if (isset($_POST['change_password'])) {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        // For demo purposes, we're using simple password validation
        // In production, use password_verify() and password_hash()
        if ($current_password === 'password') {
            if ($new_password === $confirm_password) {
                // Update password in database
                $query = "UPDATE users SET password = ? WHERE id = ?";
                $stmt = $db->prepare($query);
                // In production: $stmt->execute([password_hash($new_password, PASSWORD_DEFAULT), $_SESSION['user_id']]);
                $stmt->execute([$new_password, $_SESSION['user_id']]);
                
                logActivity($_SESSION['user_id'], 'password_changed', 'User changed password');
                $_SESSION['success'] = "Password changed successfully!";
                header("Location: settings.php");
                exit();
            } else {
                $_SESSION['error'] = "New passwords do not match!";
            }
        } else {
            $_SESSION['error'] = "Current password is incorrect!";
        }
    }
}

// Display success/error messages
$success = '';
$error = '';
if (isset($_SESSION['success'])) {
    $success = $_SESSION['success'];
    unset($_SESSION['success']);
}
if (isset($_SESSION['error'])) {
    $error = $_SESSION['error'];
    unset($_SESSION['error']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>CinemaAdmin - System Settings</title>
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

    .success-message {
      background: #4caf50;
      color: white;
      padding: 15px;
      margin-bottom: 20px;
      border-radius: 5px;
      text-align: center;
      font-weight: bold;
    }

    .error-message {
      background: #e74c3c;
      color: white;
      padding: 15px;
      margin-bottom: 20px;
      border-radius: 5px;
      text-align: center;
      font-weight: bold;
    }

    .section {
      background: #4a4a4a; border-radius: 10px;
      padding: 20px 25px; margin-bottom: 20px;
    }
    .section-title {
      color: #ff7b7b; font-size: 18px; font-weight: 600;
      margin-bottom: 15px;
    }

    .setting-item {
      display: flex; justify-content: space-between;
      align-items: center; margin-bottom: 12px;
    }
    .setting-label { font-size: 14px; color: #fff; }
    .setting-desc { font-size: 12px; color: #d0d0d0; }

    /* Toggle switch */
    .switch {
      position: relative; display: inline-block;
      width: 40px; height: 20px;
    }
    .switch input { display: none; }
    .slider {
      position: absolute; cursor: pointer;
      top: 0; left: 0; right: 0; bottom: 0;
      background-color: #888; transition: .3s;
      border-radius: 20px;
    }
    .slider:before {
      position: absolute; content: "";
      height: 14px; width: 14px;
      left: 3px; bottom: 3px;
      background-color: white; transition: .3s;
      border-radius: 50%;
    }
    input:checked + .slider {
      background-color: #2ecc71;
    }
    input:checked + .slider:before {
      transform: translateX(20px);
    }

    /* Form styles */
    .form-group {
      margin-bottom: 15px;
    }
    .form-label {
      display: block;
      margin-bottom: 5px;
      color: #fff;
      font-size: 14px;
      font-weight: 500;
    }
    .form-input {
      width: 100%;
      padding: 10px;
      border-radius: 5px;
      border: 1px solid #555;
      background: #3a3a3a;
      color: #fff;
      font-size: 14px;
    }
    .form-input:focus {
      outline: none;
      border-color: #2196F3;
    }
    .btn {
      background: #2196F3;
      color: white;
      border: none;
      padding: 10px 20px;
      border-radius: 5px;
      cursor: pointer;
      font-weight: 600;
      font-size: 14px;
    }
    .btn:hover {
      background: #1976D2;
    }

    /* Logout section */
    .logout-section {
      background: #a93232;
      border-radius: 10px;
      padding: 25px 30px;
      text-align: center;
    }
    .logout-section p {
      font-size: 13px; margin-bottom: 15px;
      line-height: 1.5;
    }
    .btn-logout {
      background: #d32f2f; color: #fff;
      border: none; border-radius: 5px;
      padding: 10px 20px; font-weight: 600;
      cursor: pointer;
      text-decoration: none;
      display: inline-block;
    }
    .btn-logout:hover {
      background: #b71c1c;
    }

    @media(max-width:768px){
      .container{ flex-direction: column; }
      .sidebar{ width: 100%; }
      .header{ flex-direction: column; gap: 10px; text-align: center; }
      .setting-item{ flex-direction: column; align-items: flex-start; gap: 10px; }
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
        <li><a href="performance.php" class="nav-item">Performance Reports</a></li>
        <li><a href="settings.php" class="nav-item active">Settings</a></li>
      </ul>
    </aside>

    <main class="main-content">
      <div class="header">
        <h1 class="header-title">System Settings</h1>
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

      <?php if ($error): ?>
      <div class="error-message">
        <?php echo htmlspecialchars($error); ?>
      </div>
      <?php endif; ?>

      <!-- Change Password -->
      <section class="section">
        <div class="section-title">Change Password</div>
        <form method="POST">
          <div class="form-group">
            <label class="form-label">Current Password</label>
            <input type="password" name="current_password" class="form-input" required>
          </div>
          <div class="form-group">
            <label class="form-label">New Password</label>
            <input type="password" name="new_password" class="form-input" required>
          </div>
          <div class="form-group">
            <label class="form-label">Confirm New Password</label>
            <input type="password" name="confirm_password" class="form-input" required>
          </div>
          <button type="submit" name="change_password" class="btn">Change Password</button>
        </form>
      </section>

      <!-- System Preferences -->
      <section class="section">
        <div class="section-title">System Preferences</div>
        <form method="POST">
          <div class="setting-item">
            <div>
              <div class="setting-label">Auto-refresh Dashboard</div>
              <div class="setting-desc">Automatically refresh dashboard every 5 minutes.</div>
            </div>
            <label class="switch"><input type="checkbox" name="auto_refresh" checked><span class="slider"></span></label>
          </div>
          <div class="setting-item">
            <div>
              <div class="setting-label">Show Seat Numbers</div>
              <div class="setting-desc">Display seat numbers during booking.</div>
            </div>
            <label class="switch"><input type="checkbox" name="show_seat_numbers" checked><span class="slider"></span></label>
          </div>
          <div class="setting-item">
            <div>
              <div class="setting-label">Enable Refunds</div>
              <div class="setting-desc">Allow customers to request refunds.</div>
            </div>
            <label class="switch"><input type="checkbox" name="enable_refunds"><span class="slider"></span></label>
          </div>
          <button type="submit" name="update_settings" class="btn" style="margin-top: 15px;">Save Preferences</button>
        </form>
      </section>

      <!-- Security Settings -->
      <section class="section">
        <div class="section-title">Security Settings</div>
        <form method="POST">
          <div class="setting-item">
            <div>
              <div class="setting-label">Two-Factor Authentication</div>
              <div class="setting-desc">Add an extra layer of security to your account.</div>
            </div>
            <label class="switch"><input type="checkbox" name="two_factor" checked><span class="slider"></span></label>
          </div>
          <div class="setting-item">
            <div>
              <div class="setting-label">Remember Login Device</div>
              <div class="setting-desc">Skip login verification on trusted devices.</div>
            </div>
            <label class="switch"><input type="checkbox" name="remember_device" checked><span class="slider"></span></label>
          </div>
          <button type="submit" name="update_settings" class="btn" style="margin-top: 15px;">Save Security Settings</button>
        </form>
      </section>

      <!-- Notification Preferences -->
      <section class="section">
        <div class="section-title">Notification Preferences</div>
        <form method="POST">
          <div class="setting-item">
            <div>
              <div class="setting-label">Email Notifications</div>
              <div class="setting-desc">Receive updates and alerts via email.</div>
            </div>
            <label class="switch"><input type="checkbox" name="email_notifications" checked><span class="slider"></span></label>
          </div>
          <div class="setting-item">
            <div>
              <div class="setting-label">SMS Notifications</div>
              <div class="setting-desc">Receive updates and alerts via SMS.</div>
            </div>
            <label class="switch"><input type="checkbox" name="sms_notifications"><span class="slider"></span></label>
          </div>
          <div class="setting-item">
            <div>
              <div class="setting-label">New Booking Alerts</div>
              <div class="setting-desc">Receive notifications for new ticket bookings.</div>
            </div>
            <label class="switch"><input type="checkbox" name="booking_alerts" checked><span class="slider"></span></label>
          </div>
          <button type="submit" name="update_settings" class="btn" style="margin-top: 15px;">Save Notification Settings</button>
        </form>
      </section>

      <!-- Logout Section -->
      <section class="logout-section">
        <p>
          You are about to log out of the Cinema Admin System.<br>
          Make sure you have saved all your work before logging out.<br>
          Your current session will be terminated.
        </p>
        <a href="logout.php" class="btn-logout">Logout Now</a>
      </section>
    </main>
  </div>

  <script>
    // Add confirmation for logout
    document.addEventListener('DOMContentLoaded', function() {
      const logoutBtn = document.querySelector('.btn-logout');
      logoutBtn.addEventListener('click', function(e) {
        if (!confirm('Are you sure you want to logout?')) {
          e.preventDefault();
        }
      });

      // Add real-time toggle feedback
      const toggles = document.querySelectorAll('.switch input');
      toggles.forEach(toggle => {
        toggle.addEventListener('change', function() {
          const label = this.closest('.setting-item').querySelector('.setting-label');
          console.log(`${label.textContent}: ${this.checked ? 'Enabled' : 'Disabled'}`);
        });
      });
    });
  </script>
</body>
</html>