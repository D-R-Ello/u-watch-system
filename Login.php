<?php
// login.php
include 'config.php';

if ($_POST) {
    $database = new Database();
    $db = $database->getConnection();
    
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $role = $_POST['role'];
    
    $query = "SELECT * FROM users WHERE username = ? AND role = ? AND is_active = 1";
    $stmt = $db->prepare($query);
    $stmt->execute([$username, $role]);
    
    if ($stmt->rowCount() > 0) {
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // For demo purposes - in production use password_verify()
        if ($password === 'password') {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['full_name'] = $user['full_name'];
            
            logActivity($user['id'], 'login', 'User logged in successfully');
            
            if ($role === 'admin') {
                header("Location: dashboard.php");
            } else {
                header("Location: tellerside.php");
            }
            exit();
        } else {
            $_SESSION['error'] = "Invalid password!";
            header("Location: index.php");
            exit();
        }
    } else {
        $_SESSION['error'] = "Invalid username or role!";
        header("Location: index.php");
        exit();
    }
} else {
    header("Location: index.php");
    exit();
}
?>