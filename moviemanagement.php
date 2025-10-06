<?php
// moviemanagement.php
include 'config.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: index.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Handle file upload
function handleImageUpload($file) {
    $target_dir = "uploads/posters/";
    
    // Create directory if it doesn't exist
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0777, true);
    }
    
    $imageFileType = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));
    $filename = uniqid() . '_' . time() . '.' . $imageFileType;
    $target_file = $target_dir . $filename;
    
    // Check if image file is actual image
    $check = getimagesize($file["tmp_name"]);
    if ($check === false) {
        throw new Exception("File is not an image.");
    }
    
    // Check file size (5MB max)
    if ($file["size"] > 5000000) {
        throw new Exception("Sorry, your file is too large. Maximum size is 5MB.");
    }
    
    // Allow certain file formats
    $allowed_types = ["jpg", "jpeg", "png", "gif"];
    if (!in_array($imageFileType, $allowed_types)) {
        throw new Exception("Sorry, only JPG, JPEG, PNG & GIF files are allowed.");
    }
    
    // Upload file
    if (move_uploaded_file($file["tmp_name"], $target_file)) {
        return $target_file;
    } else {
        throw new Exception("Sorry, there was an error uploading your file.");
    }
}

// Handle movie actions
if ($_POST) {
    if (isset($_POST['add_movie'])) {
        try {
            $title = trim($_POST['title']);
            $description = trim($_POST['description']);
            $duration_minutes = $_POST['duration_minutes'];
            $genre = $_POST['genre'];
            $release_date = $_POST['release_date'];
            $poster_url = null;
            
            // Handle image upload
            if (isset($_FILES['poster']) && $_FILES['poster']['error'] === 0) {
                $poster_url = handleImageUpload($_FILES['poster']);
            } else {
                // Use default placeholder if no image uploaded
                $poster_url = 'https://via.placeholder.com/300x450/333333/ffffff?text=No+Poster';
            }
            
            $query = "INSERT INTO movies (title, description, duration_minutes, genre, release_date, poster_url) 
                      VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $db->prepare($query);
            $stmt->execute([$title, $description, $duration_minutes, $genre, $release_date, $poster_url]);
            
            logActivity($_SESSION['user_id'], 'movie_added', "Added new movie: $title");
            $_SESSION['success'] = "Movie added successfully!";
            header("Location: moviemanagement.php");
            exit();
            
        } catch (Exception $e) {
            $_SESSION['error'] = "Error adding movie: " . $e->getMessage();
            header("Location: moviemanagement.php");
            exit();
        }
    }
    
    if (isset($_POST['delete_movie'])) {
        $movie_id = $_POST['movie_id'];
        $query = "UPDATE movies SET is_active = 0 WHERE id = ?";
        $stmt = $db->prepare($query);
        $stmt->execute([$movie_id]);
        
        logActivity($_SESSION['user_id'], 'movie_deleted', "Soft deleted movie ID: $movie_id");
        $_SESSION['success'] = "Movie moved to archive successfully!";
        header("Location: moviemanagement.php");
        exit();
    }

    if (isset($_POST['permanent_delete_movie'])) {
        $movie_id = $_POST['movie_id'];
        
        // First check if there are any reservations for this movie
        $query = "SELECT COUNT(*) as reservation_count 
                  FROM reservations r 
                  JOIN showtimes s ON r.showtime_id = s.id 
                  WHERE s.movie_id = ?";
        $stmt = $db->prepare($query);
        $stmt->execute([$movie_id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result['reservation_count'] > 0) {
            $_SESSION['error'] = "Cannot delete movie. There are existing reservations for this movie.";
        } else {
            // Get poster URL to delete the file
            $query = "SELECT poster_url FROM movies WHERE id = ?";
            $stmt = $db->prepare($query);
            $stmt->execute([$movie_id]);
            $movie = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Delete poster file if it's not a placeholder
            if ($movie['poster_url'] && !str_contains($movie['poster_url'], 'via.placeholder.com')) {
                if (file_exists($movie['poster_url'])) {
                    unlink($movie['poster_url']);
                }
            }
            
            // Delete related showtimes first
            $query = "DELETE FROM showtimes WHERE movie_id = ?";
            $stmt = $db->prepare($query);
            $stmt->execute([$movie_id]);
            
            // Then delete the movie
            $query = "DELETE FROM movies WHERE id = ?";
            $stmt = $db->prepare($query);
            $stmt->execute([$movie_id]);
            
            logActivity($_SESSION['user_id'], 'movie_permanent_deleted', "Permanently deleted movie ID: $movie_id");
            $_SESSION['success'] = "Movie permanently deleted successfully!";
        }
        header("Location: moviemanagement.php?tab=archived");
        exit();
    }

    if (isset($_POST['restore_movie'])) {
        $movie_id = $_POST['movie_id'];
        $query = "UPDATE movies SET is_active = 1 WHERE id = ?";
        $stmt = $db->prepare($query);
        $stmt->execute([$movie_id]);
        
        logActivity($_SESSION['user_id'], 'movie_restored', "Restored movie ID: $movie_id");
        $_SESSION['success'] = "Movie restored successfully!";
        header("Location: moviemanagement.php?tab=archived");
        exit();
    }
    
    if (isset($_POST['toggle_movie_status'])) {
        $movie_id = $_POST['movie_id'];
        $current_status = $_POST['current_status'];
        $new_status = $current_status ? 0 : 1;
        
        $query = "UPDATE movies SET is_active = ? WHERE id = ?";
        $stmt = $db->prepare($query);
        $stmt->execute([$new_status, $movie_id]);
        
        $action = $new_status ? 'activated' : 'deactivated';
        logActivity($_SESSION['user_id'], 'movie_status_changed', "$action movie ID: $movie_id");
        $_SESSION['success'] = "Movie $action successfully!";
        header("Location: moviemanagement.php");
        exit();
    }

    // Handle showtime actions
    if (isset($_POST['add_showtime'])) {
        $movie_id = $_POST['movie_id'];
        $hall_id = $_POST['hall_id'];
        $show_date = $_POST['show_date'];
        $start_time = $_POST['start_time'];
        $price = $_POST['price'];
        
        // Calculate end time based on movie duration
        $query = "SELECT duration_minutes FROM movies WHERE id = ?";
        $stmt = $db->prepare($query);
        $stmt->execute([$movie_id]);
        $movie = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($movie) {
            $duration = $movie['duration_minutes'];
            $end_time = date('H:i:s', strtotime("$start_time + $duration minutes"));
            
            // Get total seats for the hall
            $query = "SELECT total_seats FROM cinema_halls WHERE id = ?";
            $stmt = $db->prepare($query);
            $stmt->execute([$hall_id]);
            $hall = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($hall) {
                $available_seats = $hall['total_seats'];
                
                // Insert showtime
                $query = "INSERT INTO showtimes (movie_id, hall_id, show_date, start_time, end_time, price, available_seats) 
                          VALUES (?, ?, ?, ?, ?, ?, ?)";
                $stmt = $db->prepare($query);
                $stmt->execute([$movie_id, $hall_id, $show_date, $start_time, $end_time, $price, $available_seats]);
                
                $showtime_id = $db->lastInsertId();
                
                logActivity($_SESSION['user_id'], 'showtime_added', "Added showtime for movie ID: $movie_id");
                $_SESSION['success'] = "Showtime added successfully!";
            }
        }
        header("Location: moviemanagement.php");
        exit();
    }

    if (isset($_POST['delete_showtime'])) {
        $showtime_id = $_POST['showtime_id'];
        $query = "UPDATE showtimes SET is_active = 0 WHERE id = ?";
        $stmt = $db->prepare($query);
        $stmt->execute([$showtime_id]);
        
        logActivity($_SESSION['user_id'], 'showtime_deleted', "Deleted showtime ID: $showtime_id");
        $_SESSION['success'] = "Showtime deleted successfully!";
        header("Location: moviemanagement.php");
        exit();
    }

    if (isset($_POST['edit_showtime'])) {
        $showtime_id = $_POST['showtime_id'];
        $price = $_POST['price'];
        $available_seats = $_POST['available_seats'];
        
        $query = "UPDATE showtimes SET price = ?, available_seats = ? WHERE id = ?";
        $stmt = $db->prepare($query);
        $stmt->execute([$price, $available_seats, $showtime_id]);
        
        logActivity($_SESSION['user_id'], 'showtime_updated', "Updated showtime ID: $showtime_id");
        $_SESSION['success'] = "Showtime updated successfully!";
        header("Location: moviemanagement.php");
        exit();
    }
}

// Get current tab
$current_tab = isset($_GET['tab']) ? $_GET['tab'] : 'active';

// Get movie statistics
$query = "SELECT COUNT(*) as total FROM movies";
$stmt = $db->prepare($query);
$stmt->execute();
$total_movies = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

$query = "SELECT COUNT(*) as playing FROM movies WHERE is_active = 1";
$stmt = $db->prepare($query);
$stmt->execute();
$playing_movies = $stmt->fetch(PDO::FETCH_ASSOC)['playing'];

$query = "SELECT COUNT(*) as archived FROM movies WHERE is_active = 0";
$stmt = $db->prepare($query);
$stmt->execute();
$archived_movies = $stmt->fetch(PDO::FETCH_ASSOC)['archived'];

$query = "SELECT COUNT(*) as coming_soon FROM movies WHERE release_date > CURDATE() AND is_active = 1";
$stmt = $db->prepare($query);
$stmt->execute();
$coming_soon_movies = $stmt->fetch(PDO::FETCH_ASSOC)['coming_soon'];

// Get this week's revenue from movies
$query = "SELECT COALESCE(SUM(r.total_amount), 0) as revenue 
          FROM reservations r 
          JOIN showtimes s ON r.showtime_id = s.id 
          WHERE YEARWEEK(r.created_at) = YEARWEEK(CURDATE())";
$stmt = $db->prepare($query);
$stmt->execute();
$weekly_revenue = $stmt->fetch(PDO::FETCH_ASSOC)['revenue'];

// Get currently playing movies with their showtimes
if ($current_tab === 'active') {
    $query = "SELECT m.*, 
                     COUNT(s.id) as showtime_count,
                     GROUP_CONCAT(DISTINCT h.hall_name) as halls
              FROM movies m 
              LEFT JOIN showtimes s ON m.id = s.movie_id AND s.is_active = 1 AND s.show_date >= CURDATE()
              LEFT JOIN cinema_halls h ON s.hall_id = h.id
              WHERE m.is_active = 1 
              GROUP BY m.id
              ORDER BY m.title";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $current_movies = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $current_movies = [];
}

// Get archived movies
if ($current_tab === 'archived') {
    $query = "SELECT m.*, 
                     COUNT(s.id) as showtime_count,
                     (SELECT COUNT(*) FROM reservations r 
                      JOIN showtimes s ON r.showtime_id = s.id 
                      WHERE s.movie_id = m.id) as reservation_count
              FROM movies m 
              LEFT JOIN showtimes s ON m.id = s.movie_id
              WHERE m.is_active = 0 
              GROUP BY m.id
              ORDER BY m.title";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $archived_movies_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $archived_movies_list = [];
}

// Get coming soon movies (only active ones)
$query = "SELECT * FROM movies WHERE release_date > CURDATE() AND is_active = 1 ORDER BY release_date LIMIT 6";
$stmt = $db->prepare($query);
$stmt->execute();
$coming_movies = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all cinema halls for showtime management
$query = "SELECT * FROM cinema_halls WHERE is_active = 1 ORDER BY hall_name";
$stmt = $db->prepare($query);
$stmt->execute();
$cinema_halls = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all active movies for showtime management
$query = "SELECT * FROM movies WHERE is_active = 1 ORDER BY title";
$stmt = $db->prepare($query);
$stmt->execute();
$all_active_movies = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Display messages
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
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>CinemaAdmin - Movie Management</title>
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
    .nav-item:hover { background: rgba(255,255,255,0.05); }
    .nav-item.active { background: #d32f2f; color: #fff; }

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
      background: #f44336;
      color: white;
      padding: 15px;
      margin-bottom: 20px;
      border-radius: 5px;
      text-align: center;
      font-weight: bold;
    }

    /* Tab Navigation */
    .tab-navigation {
      display: flex;
      background: #4a4a4a;
      border-radius: 10px;
      padding: 5px;
      margin-bottom: 20px;
    }

    .tab-btn {
      flex: 1;
      padding: 12px 20px;
      background: transparent;
      border: none;
      color: #d0d0d0;
      cursor: pointer;
      border-radius: 8px;
      font-size: 14px;
      font-weight: 600;
      transition: all 0.3s;
    }

    .tab-btn.active {
      background: #d32f2f;
      color: #fff;
    }

    .tab-btn:hover:not(.active) {
      background: rgba(255,255,255,0.1);
    }

    .add-movie-btn {
      background: #2196F3;
      color: white;
      border: none;
      padding: 10px 20px;
      border-radius: 5px;
      cursor: pointer;
      font-size: 14px;
      font-weight: 600;
      text-decoration: none;
      display: inline-block;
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
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    /* Movie cards with images */
    .movie-grid { display: grid; grid-template-columns: 1fr; gap: 20px; }
    .movie-card {
      background: #3a3a3a; border-radius: 10px;
      padding: 20px; display: flex; gap: 20px;
      border-left: 4px solid #ff7b7b;
    }
    .movie-card.archived {
      border-left-color: #757575;
      opacity: 0.8;
    }
    .movie-poster {
      flex-shrink: 0;
      width: 150px;
      height: 225px;
      border-radius: 8px;
      overflow: hidden;
      background: #2a2a2a;
    }
    .movie-poster img {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }
    .movie-content {
      flex: 1;
      display: flex;
      flex-direction: column;
      gap: 10px;
    }
    .movie-title { color: #ff7b7b; font-size: 20px; font-weight: 600; margin-bottom: 5px; }
    .movie-card.archived .movie-title { color: #d0d0d0; }
    .movie-meta { 
      display: flex; 
      gap: 15px; 
      font-size: 13px; 
      color: #d0d0d0;
    }
    .movie-rating { color: #ffcc66; }
    .movie-duration { color: #90caf9; }
    .movie-genre { color: #a5d6a7; }
    .movie-release { color: #f48fb1; }
    .movie-desc { 
      font-size: 14px; 
      color: #d0d0d0; 
      line-height: 1.5;
      flex-grow: 1;
    }
    .movie-actions { display: flex; gap: 8px; margin-top: 10px; flex-wrap: wrap; }
    .btn {
      padding: 6px 10px; font-size: 12px; border-radius: 5px;
      border: none; cursor: pointer; font-weight: 600;
    }
    .btn-yellow { background: #f1c40f; color: #000; }
    .btn-blue { background: #3498db; color: #fff; }
    .btn-green { background: #2ecc71; color: #fff; }
    .btn-red { background: #e74c3c; color: #fff; }
    .btn-gray { background: #777; color: #fff; }
    .btn-purple { background: #9b59b6; color: #fff; }
    .btn-orange { background: #e67e22; color: #fff; }
    .btn-dark { background: #34495e; color: #fff; }

    /* Showtimes section */
    .showtimes-section {
      margin-top: 15px;
      padding-top: 15px;
      border-top: 1px solid #555;
    }
    .showtime-item {
      background: #2a2a2a;
      padding: 10px;
      margin: 5px 0;
      border-radius: 5px;
      font-size: 12px;
      display: flex;
      justify-content: space-between;
      align-items: center;
    }
    .showtime-info { flex-grow: 1; }
    .showtime-actions { display: flex; gap: 5px; }

    /* Archive info */
    .archive-info {
      background: #5d4037;
      padding: 10px;
      border-radius: 5px;
      margin: 10px 0;
      font-size: 12px;
      color: #ffccbc;
    }

    /* Coming soon */
    .coming-grid { display: grid; grid-template-columns: repeat(3,1fr); gap: 15px; }
    .coming-card {
      background: #3a3a3a; border-radius: 10px;
      padding: 20px; text-align: center;
    }
    .coming-poster {
      width: 100%;
      height: 200px;
      border-radius: 5px;
      overflow: hidden;
      margin-bottom: 10px;
      background: #2a2a2a;
    }
    .coming-poster img {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }
    .coming-title { color: #ff7b7b; font-weight: 600; margin-bottom: 8px; }
    .coming-date { font-size: 13px; color: #d0d0d0; margin-bottom: 10px; }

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
      margin: 5% auto;
      padding: 30px;
      border-radius: 10px;
      width: 500px;
      max-width: 90%;
      max-height: 90vh;
      overflow-y: auto;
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

    .modal input, .modal textarea, .modal select {
      width: 100%;
      padding: 10px;
      border-radius: 5px;
      border: 1px solid #555;
      background: #2a2a2a;
      color: #fff;
      font-family: inherit;
    }

    .modal textarea {
      height: 100px;
      resize: vertical;
    }

    .file-input-wrapper {
      position: relative;
      overflow: hidden;
      display: inline-block;
      width: 100%;
      margin-bottom: 10px;
    }

    .file-input-wrapper input[type=file] {
      position: absolute;
      left: 0;
      top: 0;
      opacity: 0;
      width: 100%;
      height: 100%;
      cursor: pointer;
    }

    .file-input-label {
      display: block;
      padding: 15px;
      background: #2a2a2a;
      border: 2px dashed #555;
      border-radius: 5px;
      text-align: center;
      cursor: pointer;
      color: #d0d0d0;
      transition: all 0.3s;
      font-size: 14px;
    }

    .file-input-label:hover {
      background: #333;
      border-color: #666;
    }

    .file-input-label.has-file {
      background: #1b5e20;
      border-color: #4caf50;
      color: #fff;
    }

    .file-name {
      margin-top: 5px;
      font-size: 12px;
      color: #90caf9;
      text-align: center;
    }

    .image-preview {
      margin-top: 15px;
      text-align: center;
      padding: 10px;
      background: #2a2a2a;
      border-radius: 5px;
      border: 1px solid #555;
    }

    .image-preview img {
      max-width: 100%;
      max-height: 300px;
      border-radius: 5px;
      display: block;
      margin: 0 auto;
    }

    .preview-placeholder {
      color: #888;
      font-style: italic;
      padding: 20px;
    }

    .upload-status {
      margin-top: 10px;
      padding: 8px;
      border-radius: 4px;
      text-align: center;
      font-size: 12px;
    }

    .upload-status.success {
      background: #1b5e20;
      color: #fff;
    }

    .upload-status.error {
      background: #b71c1c;
      color: #fff;
    }

    .modal-buttons {
      display: flex;
      gap: 10px;
      margin-top: 20px;
    }

    .modal-btn {
      flex: 1;
      padding: 12px;
      border: none;
      border-radius: 5px;
      cursor: pointer;
      font-weight: 600;
    }

    .btn-cancel {
      background: #757575;
      color: white;
    }

    .btn-submit {
      background: #2196F3;
      color: white;
    }

    .btn-submit:disabled {
      background: #555;
      cursor: not-allowed;
    }

    .btn-danger {
      background: #e74c3c;
      color: white;
    }

    @media(max-width:1200px){
      .stats-grid{ grid-template-columns: repeat(2,1fr); }
      .coming-grid{ grid-template-columns: 1fr; }
    }

    @media(max-width:768px){
      .container{ flex-direction: column; }
      .sidebar{ width: 100%; }
      .header{ flex-direction: column; gap: 10px; text-align: center; }
      .movie-actions { flex-direction: column; }
      .tab-navigation { flex-direction: column; }
      .movie-card { flex-direction: column; }
      .movie-poster { width: 100%; height: 300px; }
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
        <li><a href="moviemanagement.php" class="nav-item active">Movie Management</a></li>
        <li><a href="activitylogs.php" class="nav-item">Activity Logs</a></li>
        <li><a href="systemlogs.php" class="nav-item">System Logs</a></li>
        <li><a href="salesreport.php" class="nav-item">Sales Reports</a></li>
        <li><a href="performance.php" class="nav-item">Performance Reports</a></li>
        <li><a href="settings.php" class="nav-item">Settings</a></li>
      </ul>
    </aside>

    <main class="main-content">
      <div class="header">
        <h1 class="header-title">Movie Management</h1>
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

      <!-- Tab Navigation -->
      <div class="tab-navigation">
        <button class="tab-btn <?php echo $current_tab === 'active' ? 'active' : ''; ?>" 
                onclick="switchTab('active')">
          🎬 Active Movies (<?php echo $playing_movies; ?>)
        </button>
        <button class="tab-btn <?php echo $current_tab === 'archived' ? 'active' : ''; ?>" 
                onclick="switchTab('archived')">
          📦 Movie Archive (<?php echo $archived_movies; ?>)
        </button>
      </div>

      <div class="stats-grid">
        <div class="stat-card"><div class="stat-value"><?php echo $total_movies; ?></div><div class="stat-label">Total Movies</div></div>
        <div class="stat-card"><div class="stat-value"><?php echo $playing_movies; ?></div><div class="stat-label">Currently Playing</div></div>
        <div class="stat-card"><div class="stat-value"><?php echo $archived_movies; ?></div><div class="stat-label">Archived</div></div>
        <div class="stat-card"><div class="stat-value">₱<?php echo number_format($weekly_revenue, 2); ?></div><div class="stat-label">This Week's Revenue</div></div>
      </div>

      <?php if ($current_tab === 'active'): ?>
      <section class="section">
        <h2 class="section-title">
          Now Playing - Active Movies
          <button class="add-movie-btn" onclick="openAddMovieModal()">+ Add Movie</button>
        </h2>
        <div class="movie-grid">
          <?php if (empty($current_movies)): ?>
            <div style="grid-column: 1 / -1; text-align: center; padding: 40px; color: #999;">
              No active movies found. <a href="javascript:void(0)" onclick="openAddMovieModal()" style="color: #2196F3;">Add your first movie</a>
            </div>
          <?php else: ?>
            <?php foreach ($current_movies as $movie): 
              // Get showtimes for this movie
              $query = "SELECT s.*, h.hall_name 
                        FROM showtimes s 
                        JOIN cinema_halls h ON s.hall_id = h.id 
                        WHERE s.movie_id = ? AND s.is_active = 1 AND s.show_date >= CURDATE() 
                        ORDER BY s.show_date, s.start_time";
              $stmt = $db->prepare($query);
              $stmt->execute([$movie['id']]);
              $showtimes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            ?>
            <div class="movie-card">
              <div class="movie-poster">
                <img src="<?php echo htmlspecialchars($movie['poster_url'] ?? 'https://via.placeholder.com/300x450/333333/ffffff?text=No+Poster'); ?>" 
                     alt="<?php echo htmlspecialchars($movie['title']); ?>" 
                     onerror="this.src='https://via.placeholder.com/300x450/333333/ffffff?text=Poster+Error'">
              </div>
              <div class="movie-content">
                <div class="movie-title"><?php echo htmlspecialchars($movie['title']); ?></div>
                <div class="movie-meta">
                  <span class="movie-duration"><?php echo $movie['duration_minutes']; ?> min</span>
                  <span class="movie-genre"><?php echo htmlspecialchars($movie['genre']); ?></span>
                  <span class="movie-release"><?php echo date('M d, Y', strtotime($movie['release_date'])); ?></span>
                  <span class="movie-rating"><?php echo $movie['showtime_count']; ?> showtimes</span>
                </div>
                <div class="movie-desc">
                  <?php echo htmlspecialchars($movie['description'] ?? 'No description available.'); ?>
                </div>
                
                <!-- Showtimes Section -->
                <div class="showtimes-section">
                  <strong style="color: #ff7b7b; font-size: 13px;">Showtimes:</strong>
                  <?php if (count($showtimes) > 0): ?>
                    <?php foreach ($showtimes as $showtime): ?>
                    <div class="showtime-item">
                      <div class="showtime-info">
                        <?php echo date('M d', strtotime($showtime['show_date'])); ?> • 
                        <?php echo date('g:i A', strtotime($showtime['start_time'])); ?> - 
                        <?php echo date('g:i A', strtotime($showtime['end_time'])); ?> • 
                        <?php echo htmlspecialchars($showtime['hall_name']); ?> • 
                        ₱<?php echo number_format($showtime['price'], 2); ?> • 
                        <?php echo $showtime['available_seats']; ?> seats left
                      </div>
                      <div class="showtime-actions">
                        <button class="btn btn-blue" onclick="editShowtime(<?php echo $showtime['id']; ?>, <?php echo $showtime['price']; ?>, <?php echo $showtime['available_seats']; ?>)">Edit</button>
                        <form method="POST" style="display: inline;">
                          <input type="hidden" name="showtime_id" value="<?php echo $showtime['id']; ?>">
                          <button type="submit" name="delete_showtime" class="btn btn-red" 
                                  onclick="return confirm('Are you sure you want to delete this showtime?')">Delete</button>
                        </form>
                      </div>
                    </div>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <div style="color: #999; font-size: 12px; font-style: italic;">No showtimes scheduled</div>
                  <?php endif; ?>
                </div>

                <div class="movie-actions">
                  <button class="btn btn-yellow" onclick="viewMovieDetails(<?php echo $movie['id']; ?>)">View Details</button>
                  <button class="btn btn-blue" onclick="editMovie(<?php echo $movie['id']; ?>)">Edit Movie</button>
                  <button class="btn btn-purple" onclick="openAddShowtimeModal(<?php echo $movie['id']; ?>)">Add Showtime</button>
                  <form method="POST" style="display: inline;">
                    <input type="hidden" name="movie_id" value="<?php echo $movie['id']; ?>">
                    <input type="hidden" name="current_status" value="<?php echo $movie['is_active']; ?>">
                    <button type="submit" name="toggle_movie_status" class="btn btn-orange">
                      Move to Archive
                    </button>
                  </form>
                </div>
              </div>
            </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </section>

      <section class="section">
        <h2 class="section-title">Coming Soon</h2>
        <div class="coming-grid">
          <?php foreach ($coming_movies as $movie): ?>
          <div class="coming-card">
            <div class="coming-poster">
              <img src="<?php echo htmlspecialchars($movie['poster_url'] ?? 'https://via.placeholder.com/300x450/333333/ffffff?text=No+Poster'); ?>" 
                   alt="<?php echo htmlspecialchars($movie['title']); ?>"
                   onerror="this.src='https://via.placeholder.com/300x450/333333/ffffff?text=Poster+Error'">
            </div>
            <div class="coming-title"><?php echo htmlspecialchars($movie['title']); ?></div>
            <div class="coming-date"><?php echo date('M d, Y', strtotime($movie['release_date'])); ?></div>
            <button class="btn btn-purple" onclick="openAddShowtimeModal(<?php echo $movie['id']; ?>)">Schedule Showtimes</button>
          </div>
          <?php endforeach; ?>
        </div>
      </section>

      <?php elseif ($current_tab === 'archived'): ?>

      <section class="section">
        <h2 class="section-title">
          Movie Archive
          <small style="color: #d0d0d0; font-size: 14px;">Archived movies are hidden from tellers but can be restored</small>
        </h2>
        <div class="movie-grid">
          <?php if (empty($archived_movies_list)): ?>
            <div style="grid-column: 1 / -1; text-align: center; padding: 40px; color: #999;">
              No archived movies found.
            </div>
          <?php else: ?>
            <?php foreach ($archived_movies_list as $movie): ?>
            <div class="movie-card archived">
              <div class="movie-poster">
                <img src="<?php echo htmlspecialchars($movie['poster_url'] ?? 'https://via.placeholder.com/300x450/333333/ffffff?text=No+Poster'); ?>" 
                     alt="<?php echo htmlspecialchars($movie['title']); ?>"
                     onerror="this.src='https://via.placeholder.com/300x450/333333/ffffff?text=Poster+Error'">
              </div>
              <div class="movie-content">
                <div class="movie-title"><?php echo htmlspecialchars($movie['title']); ?> <span style="color: #757575; font-size: 12px;">(Archived)</span></div>
                <div class="movie-meta">
                  <span class="movie-duration"><?php echo $movie['duration_minutes']; ?> min</span>
                  <span class="movie-genre"><?php echo htmlspecialchars($movie['genre']); ?></span>
                  <span class="movie-release"><?php echo date('M d, Y', strtotime($movie['release_date'])); ?></span>
                  <span class="movie-rating"><?php echo $movie['reservation_count']; ?> reservations</span>
                </div>
                <div class="movie-desc">
                  <?php echo htmlspecialchars($movie['description'] ?? 'No description available.'); ?>
                </div>
                
                <div class="archive-info">
                  ⚠️ This movie is archived and hidden from tellers. 
                  <?php if ($movie['reservation_count'] > 0): ?>
                    It has <?php echo $movie['reservation_count']; ?> reservation(s) and cannot be permanently deleted.
                  <?php endif; ?>
                </div>

                <div class="movie-actions">
                  <form method="POST" style="display: inline;">
                    <input type="hidden" name="movie_id" value="<?php echo $movie['id']; ?>">
                    <button type="submit" name="restore_movie" class="btn btn-green">Restore Movie</button>
                  </form>
                  <form method="POST" style="display: inline;">
                    <input type="hidden" name="movie_id" value="<?php echo $movie['id']; ?>">
                    <button type="submit" name="permanent_delete_movie" class="btn btn-dark" 
                            onclick="return confirm('Are you sure you want to PERMANENTLY delete this movie? This action cannot be undone!')"
                            <?php echo $movie['reservation_count'] > 0 ? 'disabled' : ''; ?>>
                      <?php echo $movie['reservation_count'] > 0 ? 'Cannot Delete (Has Reservations)' : 'Permanently Delete'; ?>
                    </button>
                  </form>
                </div>
              </div>
            </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </section>

      <?php endif; ?>
    </main>
  </div>

  <!-- Add Movie Modal -->
  <div id="addMovieModal" class="modal">
    <div class="modal-content">
      <h3>Add New Movie</h3>
      <form method="POST" enctype="multipart/form-data" id="addMovieForm">
        <div class="form-group">
          <label>Movie Poster</label>
          <div class="file-input-wrapper">
            <input type="file" name="poster" id="posterInput" accept="image/*" required onchange="previewImage(this)">
            <div class="file-input-label" id="fileInputLabel">
              📷 Click to upload movie poster (Required)
            </div>
          </div>
          <div class="file-name" id="fileName"></div>
          
          <div class="image-preview" id="imagePreview">
            <div class="preview-placeholder">Image preview will appear here</div>
          </div>
          
          <div class="upload-status" id="uploadStatus" style="display: none;"></div>
        </div>
        
        <div class="form-group">
          <label>Movie Title</label>
          <input type="text" name="title" required>
        </div>
        <div class="form-group">
          <label>Description</label>
          <textarea name="description" required></textarea>
        </div>
        <div class="form-group">
          <label>Duration (minutes)</label>
          <input type="number" name="duration_minutes" min="1" required>
        </div>
        <div class="form-group">
          <label>Genre</label>
          <select name="genre" required>
            <option value="">Select Genre</option>
            <option value="Action">Action</option>
            <option value="Adventure">Adventure</option>
            <option value="Comedy">Comedy</option>
            <option value="Drama">Drama</option>
            <option value="Fantasy">Fantasy</option>
            <option value="Horror">Horror</option>
            <option value="Sci-Fi">Sci-Fi</option>
            <option value="Thriller">Thriller</option>
            <option value="Romance">Romance</option>
            <option value="Animation">Animation</option>
          </select>
        </div>
        <div class="form-group">
          <label>Release Date</label>
          <input type="date" name="release_date" required>
        </div>
        <div class="modal-buttons">
          <button type="button" class="modal-btn btn-cancel" onclick="closeAddMovieModal()">Cancel</button>
          <button type="submit" name="add_movie" class="modal-btn btn-submit" id="submitBtn">Add Movie</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Add Showtime Modal -->
  <div id="addShowtimeModal" class="modal">
    <div class="modal-content">
      <h3>Add Showtime</h3>
      <form method="POST">
        <input type="hidden" name="movie_id" id="showtimeMovieId">
        <div class="form-group">
          <label>Movie</label>
          <select name="movie_id" id="movieSelect" required>
            <option value="">Select Movie</option>
            <?php foreach ($all_active_movies as $movie): ?>
            <option value="<?php echo $movie['id']; ?>"><?php echo htmlspecialchars($movie['title']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Cinema Hall</label>
          <select name="hall_id" required>
            <option value="">Select Hall</option>
            <?php foreach ($cinema_halls as $hall): ?>
            <option value="<?php echo $hall['id']; ?>"><?php echo htmlspecialchars($hall['hall_name']); ?> (<?php echo $hall['total_seats']; ?> seats)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Show Date</label>
          <input type="date" name="show_date" min="<?php echo date('Y-m-d'); ?>" required>
        </div>
        <div class="form-group">
          <label>Start Time</label>
          <input type="time" name="start_time" required>
        </div>
        <div class="form-group">
          <label>Ticket Price (₱)</label>
          <input type="number" name="price" step="0.01" min="0" required>
        </div>
        <div class="modal-buttons">
          <button type="button" class="modal-btn btn-cancel" onclick="closeAddShowtimeModal()">Cancel</button>
          <button type="submit" name="add_showtime" class="modal-btn btn-submit">Add Showtime</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Edit Showtime Modal -->
  <div id="editShowtimeModal" class="modal">
    <div class="modal-content">
      <h3>Edit Showtime</h3>
      <form method="POST">
        <input type="hidden" name="showtime_id" id="editShowtimeId">
        <div class="form-group">
          <label>Ticket Price (₱)</label>
          <input type="number" name="price" id="editPrice" step="0.01" min="0" required>
        </div>
        <div class="form-group">
          <label>Available Seats</label>
          <input type="number" name="available_seats" id="editAvailableSeats" min="0" required>
        </div>
        <div class="modal-buttons">
          <button type="button" class="modal-btn btn-cancel" onclick="closeEditShowtimeModal()">Cancel</button>
          <button type="submit" name="edit_showtime" class="modal-btn btn-submit">Update Showtime</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    function switchTab(tabName) {
      window.location.href = `moviemanagement.php?tab=${tabName}`;
    }

    function openAddMovieModal() {
      document.getElementById('addMovieModal').style.display = 'block';
      // Reset form when opening modal
      document.getElementById('addMovieForm').reset();
      document.getElementById('imagePreview').innerHTML = '<div class="preview-placeholder">Image preview will appear here</div>';
      document.getElementById('fileName').textContent = '';
      document.getElementById('fileInputLabel').textContent = '📷 Click to upload movie poster (Required)';
      document.getElementById('fileInputLabel').className = 'file-input-label';
      document.getElementById('uploadStatus').style.display = 'none';
      document.getElementById('submitBtn').disabled = false;
    }

    function closeAddMovieModal() {
      document.getElementById('addMovieModal').style.display = 'none';
    }

    function openAddShowtimeModal(movieId = null) {
      if (movieId) {
        document.getElementById('showtimeMovieId').value = movieId;
        document.getElementById('movieSelect').value = movieId;
      }
      document.getElementById('addShowtimeModal').style.display = 'block';
    }

    function closeAddShowtimeModal() {
      document.getElementById('addShowtimeModal').style.display = 'none';
    }

    function editShowtime(showtimeId, price, availableSeats) {
      document.getElementById('editShowtimeId').value = showtimeId;
      document.getElementById('editPrice').value = price;
      document.getElementById('editAvailableSeats').value = availableSeats;
      document.getElementById('editShowtimeModal').style.display = 'block';
    }

    function closeEditShowtimeModal() {
      document.getElementById('editShowtimeModal').style.display = 'none';
    }

    function viewMovieDetails(movieId) {
      alert('View details for movie ID: ' + movieId);
      // In real implementation, show detailed movie info
    }

    function editMovie(movieId) {
      alert('Edit functionality for movie ID: ' + movieId + ' would go here');
      // In real implementation, open edit modal with movie data
    }

    function previewImage(input) {
      const file = input.files[0];
      const fileName = document.getElementById('fileName');
      const fileInputLabel = document.getElementById('fileInputLabel');
      const imagePreview = document.getElementById('imagePreview');
      const uploadStatus = document.getElementById('uploadStatus');
      const submitBtn = document.getElementById('submitBtn');

      if (file) {
        // Validate file type
        const validTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
        if (!validTypes.includes(file.type)) {
          uploadStatus.innerHTML = '❌ Invalid file type. Please select JPG, PNG, or GIF.';
          uploadStatus.className = 'upload-status error';
          uploadStatus.style.display = 'block';
          submitBtn.disabled = true;
          return;
        }

        // Validate file size (5MB)
        if (file.size > 5 * 1024 * 1024) {
          uploadStatus.innerHTML = '❌ File too large. Maximum size is 5MB.';
          uploadStatus.className = 'upload-status error';
          uploadStatus.style.display = 'block';
          submitBtn.disabled = true;
          return;
        }

        fileName.textContent = 'Selected: ' + file.name + ' (' + (file.size / 1024 / 1024).toFixed(2) + ' MB)';
        fileInputLabel.textContent = '📁 ' + file.name;
        fileInputLabel.className = 'file-input-label has-file';
        
        const reader = new FileReader();
        reader.onload = function(e) {
          imagePreview.innerHTML = '<img src="' + e.target.result + '" alt="Preview">';
          uploadStatus.innerHTML = '✅ Image ready for upload';
          uploadStatus.className = 'upload-status success';
          uploadStatus.style.display = 'block';
          submitBtn.disabled = false;
        }
        reader.onerror = function() {
          uploadStatus.innerHTML = '❌ Error reading file';
          uploadStatus.className = 'upload-status error';
          uploadStatus.style.display = 'block';
          submitBtn.disabled = true;
        }
        reader.readAsDataURL(file);
      } else {
        fileName.textContent = '';
        fileInputLabel.textContent = '📷 Click to upload movie poster (Required)';
        fileInputLabel.className = 'file-input-label';
        imagePreview.innerHTML = '<div class="preview-placeholder">Image preview will appear here</div>';
        uploadStatus.style.display = 'none';
        submitBtn.disabled = true;
      }
    }

    // Form validation for movie addition
    document.getElementById('addMovieForm').addEventListener('submit', function(e) {
      const posterInput = document.getElementById('posterInput');
      if (!posterInput.files[0]) {
        e.preventDefault();
        alert('Please select a movie poster image.');
        return;
      }
      
      // Additional validation can be added here
      const title = document.querySelector('input[name="title"]').value.trim();
      if (!title) {
        e.preventDefault();
        alert('Please enter a movie title.');
        return;
      }
    });

    // Close modal when clicking outside
    window.onclick = function(event) {
      const modals = ['addMovieModal', 'addShowtimeModal', 'editShowtimeModal'];
      modals.forEach(modalId => {
        const modal = document.getElementById(modalId);
        if (event.target == modal) {
          modal.style.display = 'none';
        }
      });
    }

    // Set minimum date for show date to today
    const showDateInput = document.querySelector('input[name="show_date"]');
    if (showDateInput) {
      showDateInput.min = new Date().toISOString().split('T')[0];
    }

    // Set minimum date for release date to today
    const releaseDateInput = document.querySelector('input[name="release_date"]');
    if (releaseDateInput) {
      releaseDateInput.min = new Date().toISOString().split('T')[0];
    }
  </script>
</body>
</html>