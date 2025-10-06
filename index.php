<?php
// index.php
session_start();
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] === 'admin') {
        header("Location: dashboard.php");
    } else {
        header("Location: tellerside.php");
    }
    exit();
}

// Display error message if exists
$error = '';
if (isset($_SESSION['error'])) {
    $error = $_SESSION['error'];
    unset($_SESSION['error']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>U-WATCH - Cinema System</title>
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

        /* Login Page Styles */
        .login-page {
            background: linear-gradient(to right, #1a1a1a 0%, #1a1a1a 50%, #2d3748 50%, #2d3748 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .login-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            max-width: 1400px;
            width: 100%;
            gap: 60px;
            align-items: center;
        }

        .left-section {
            padding: 40px;
        }

        .logo-section {
            display: flex;
            align-items: center;
            gap: 20px;
            margin-bottom: 30px;
        }

        .logo {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #4a5568 0%, #2d3748 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 3px solid #667eea;
            position: relative;
        }

        .logo::before {
            content: "U-WATCH";
            position: absolute;
            font-size: 10px;
            color: #fff;
            font-weight: bold;
        }

        .logo::after {
            content: "";
            width: 40px;
            height: 40px;
            background: radial-gradient(circle, #667eea 0%, #764ba2 100%);
            border-radius: 50%;
            position: absolute;
        }

        .logo-text {
            font-size: 48px;
            font-weight: bold;
            color: #fff;
            letter-spacing: 2px;
        }

        .tagline {
            color: #e53e3e;
            font-size: 16px;
            margin-bottom: 50px;
        }

        .features-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .feature-card {
            background: rgba(139, 92, 92, 0.5);
            border-radius: 12px;
            padding: 30px;
            text-align: center;
            transition: transform 0.2s;
            cursor: pointer;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        .feature-card:hover {
            transform: translateY(-5px);
            background: rgba(139, 92, 92, 0.7);
        }

        .feature-icon {
            font-size: 40px;
            margin-bottom: 15px;
        }

        .feature-title {
            color: #fff;
            font-size: 16px;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .feature-desc {
            color: #cbd5e0;
            font-size: 13px;
            line-height: 1.4;
        }

        .right-section {
            background: #3d4556;
            border-radius: 20px;
            padding: 50px 40px;
            max-width: 500px;
        }

        .welcome-header {
            text-align: center;
            margin-bottom: 40px;
        }

        .welcome-title {
            color: #fff;
            font-size: 32px;
            font-weight: bold;
            margin-bottom: 10px;
        }

        .welcome-subtitle {
            color: #a0aec0;
            font-size: 14px;
        }

        .access-tabs {
            display: flex;
            background: #fff;
            border-radius: 12px;
            padding: 6px;
            margin-bottom: 30px;
        }

        .tab {
            flex: 1;
            padding: 12px;
            border: none;
            background: transparent;
            cursor: pointer;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.3s;
        }

        .tab.active {
            background: #e53e3e;
            color: #fff;
        }

        .tab:not(.active) {
            color: #4a5568;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            color: #fff;
            font-size: 14px;
            margin-bottom: 8px;
            display: block;
            font-weight: 500;
        }

        .input-wrapper {
            position: relative;
        }

        .form-input {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid transparent;
            border-radius: 10px;
            font-size: 14px;
            background: #fff;
            transition: all 0.3s;
        }

        .form-input:focus {
            outline: none;
            border-color: #667eea;
        }

        .toggle-password {
            position: absolute;
            right: 16px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            font-size: 18px;
        }

        .sign-in-btn {
            width: 100%;
            padding: 14px;
            background: #4a5568;
            color: #fff;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            margin-top: 30px;
            transition: all 0.3s;
        }

        .sign-in-btn:hover {
            background: #2d3748;
        }

        .info-box {
            background: #fff;
            border-radius: 12px;
            padding: 20px;
            margin-top: 30px;
            text-align: center;
        }

        .info-title {
            color: #2d3748;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .info-text {
            color: #718096;
            font-size: 12px;
            line-height: 1.5;
            margin-bottom: 12px;
        }

        .contact-link {
            color: #667eea;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
        }

        .contact-link:hover {
            text-decoration: underline;
        }

        .error-message {
            background: #e53e3e;
            color: white;
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 20px;
            text-align: center;
        }

        @media (max-width: 1024px) {
            .login-container {
                grid-template-columns: 1fr;
                gap: 40px;
            }

            .right-section {
                max-width: 100%;
            }
        }
    </style>
</head>
<body>
    <!-- Login Page -->
    <div class="login-page" id="loginPage">
        <div class="login-container">
            <div class="left-section">
                <div class="logo-section">
                    <div class="logo"></div>
                    <div class="logo-text">U-WATCH</div>
                </div>
                <div class="tagline">Complete booking and ticketing solution for modern cinemas</div>
                
                <div class="features-grid">
                    <div class="feature-card">
                        <div class="feature-icon">🎫</div>
                        <div class="feature-title">Ticket Management</div>
                        <div class="feature-desc">Issue and track tickets with seat selection</div>
                    </div>
                    
                    <div class="feature-card">
                        <div class="feature-icon">📅</div>
                        <div class="feature-title">Schedule Control</div>
                        <div class="feature-desc">Manage showtimes and cinema schedules</div>
                    </div>
                    
                    <div class="feature-card">
                        <div class="feature-icon">🎬</div>
                        <div class="feature-title">Movie Database</div>
                        <div class="feature-desc">Add, edit and manage movie information</div>
                    </div>
                    
                    <div class="feature-card">
                        <div class="feature-icon">📊</div>
                        <div class="feature-title">Sales Reports</div>
                        <div class="feature-desc">Track performance and analytics</div>
                    </div>
                </div>
            </div>

            <div class="right-section">
                <div class="welcome-header">
                    <div class="welcome-title">Welcome Back</div>
                    <div class="welcome-subtitle">Sign in to access the U-WATCH</div>
                </div>

                <?php if ($error): ?>
                <div class="error-message">
                    <?php echo htmlspecialchars($error); ?>
                </div>
                <?php endif; ?>

                <div class="access-tabs">
                    <button type="button" class="tab active" data-role="teller">🎫 Teller Access</button>
                    <button type="button" class="tab" data-role="admin">👤 Admin Access</button>
                </div>

                <form id="loginForm" method="POST" action="login.php">
                    <input type="hidden" name="role" id="roleInput" value="teller">
                    
                    <div class="form-group">
                        <label class="form-label">Username</label>
                        <input type="text" class="form-input" placeholder="Enter your username" id="username" name="username" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Password</label>
                        <div class="input-wrapper">
                            <input type="password" class="form-input" placeholder="Enter your password" id="password" name="password" required>
                            <button type="button" class="toggle-password" onclick="togglePassword()">👁️</button>
                        </div>
                    </div>

                    <button type="submit" class="sign-in-btn" id="signInBtn">Sign In as Teller</button>
                </form>

                <div class="info-box">
                    <div class="info-title">System Access Information</div>
                    <div class="info-text">Use your assigned credentials for ticket sales and booking. Contact IT department for admin access.</div>
                    <a href="#" class="contact-link">Contact Technical Support</a>
                </div>
            </div>
        </div>
    </div>

    <script>
        let currentRole = 'teller';

        const tabs = document.querySelectorAll('.tab');
        const signInBtn = document.getElementById('signInBtn');
        const loginForm = document.getElementById('loginForm');
        const roleInput = document.getElementById('roleInput');

        // Switch tabs (Teller/Admin)
        tabs.forEach(tab => {
            tab.addEventListener('click', function () {
                tabs.forEach(t => t.classList.remove('active'));
                this.classList.add('active');
                currentRole = this.dataset.role;
                roleInput.value = currentRole;
                signInBtn.textContent = currentRole === 'admin' ? 'Sign In as Admin' : 'Sign In as Teller';
            });
        });

        // Toggle password visibility
        function togglePassword() {
            const pass = document.getElementById('password');
            pass.type = pass.type === 'password' ? 'text' : 'password';
        }
    </script>
</body>
</html>