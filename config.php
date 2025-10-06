<?php
// config.php

// Start session only if not already started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

class Database {
    private $host = "localhost";
    private $db_name = "uwatch_cinema";
    private $username = "root";
    private $password = "";
    public $conn;

    public function getConnection() {
        $this->conn = null;
        try {
            $this->conn = new PDO("mysql:host=" . $this->host . ";dbname=" . $this->db_name, $this->username, $this->password);
            $this->conn->exec("set names utf8");
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch(PDOException $exception) {
            error_log("Connection error: " . $exception->getMessage());
        }
        return $this->conn;
    }
}

function logActivity($user_id, $action, $details = '') {
    // Create database connection if not exists
    $database = new Database();
    $db = $database->getConnection();
    
    if ($db === null) {
        error_log("Database connection failed for activity log");
        return false;
    }
    
    try {
        $query = "INSERT INTO activity_logs (user_id, action, details, ip_address) 
                  VALUES (?, ?, ?, ?)";
        $stmt = $db->prepare($query);
        $stmt->execute([
            $user_id, 
            $action, 
            $details, 
            $_SERVER['REMOTE_ADDR'] ?? 'Unknown'
        ]);
        return true;
    } catch (Exception $e) {
        error_log("Activity log error: " . $e->getMessage());
        return false;
    }
}

// Check if user is logged in helper function
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

// Check if user has specific role
function hasRole($role) {
    return isset($_SESSION['role']) && $_SESSION['role'] === $role;
}
?>
