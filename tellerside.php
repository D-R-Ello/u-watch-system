<?php
// tellerside.php
include 'config.php';

// Check if user is logged in and is teller
if (!isLoggedIn() || !hasRole('teller')) {
    header("Location: index.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

if ($db === null) {
    die("Database connection failed");
}

// Handle ticket booking
if ($_POST && isset($_POST['book_tickets'])) {
    try {
        $db->beginTransaction();
        
        $customer_name = $_POST['customer_name'];
        $customer_phone = $_POST['customer_phone'];
        $customer_email = $_POST['customer_email'] ?? '';
        $movie_id = $_POST['movie_id'];
        $showtime_id = $_POST['showtime_id'];
        $seat_numbers = $_POST['seat_numbers'];
        $num_tickets = $_POST['num_tickets'];
        $total_amount = $_POST['total_amount'];
        $payment_method = $_POST['payment_method'];
        
        // Validate required fields
        if (empty($customer_name) || empty($customer_phone) || empty($showtime_id) || empty($seat_numbers)) {
            throw new Exception("Please fill all required fields and select seats");
        }
        
        // Check if seats are still available for this specific showtime
        $selected_seats = explode(',', $seat_numbers);
        $selected_seats = array_map('trim', $selected_seats);
        
        // Get hall_id and available seats from showtime
        $query = "SELECT hall_id, available_seats FROM showtimes WHERE id = ? AND is_active = 1";
        $stmt = $db->prepare($query);
        $stmt->execute([$showtime_id]);
        $showtime = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$showtime) {
            throw new Exception("Showtime not found or inactive");
        }
        
        if ($showtime['available_seats'] < $num_tickets) {
            throw new Exception("Not enough seats available");
        }
        
        // Check if the specific seats are available for this showtime
        $placeholders = str_repeat('?,', count($selected_seats) - 1) . '?';
        $query = "SELECT seat_numbers FROM reservations 
                  WHERE showtime_id = ? 
                  AND status != 'cancelled'
                  AND (";
        
        $params = [$showtime_id];
        foreach ($selected_seats as $seat) {
            $query .= "FIND_IN_SET(?, seat_numbers) > 0 OR ";
            $params[] = $seat;
        }
        $query = rtrim($query, " OR ") . ")";
        
        $stmt = $db->prepare($query);
        $stmt->execute($params);
        $conflicting_bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (!empty($conflicting_bookings)) {
            throw new Exception("Some selected seats are already booked for this showtime");
        }
        
        // Generate reservation code
        $reservation_code = 'TKT-' . date('Ymd') . '-' . str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);
        
        // Insert reservation
        $query = "INSERT INTO reservations (reservation_code, showtime_id, user_id, customer_name, customer_phone, customer_email, seat_numbers, total_amount, payment_method) 
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $db->prepare($query);
        $stmt->execute([
            $reservation_code, 
            $showtime_id, 
            $_SESSION['user_id'], 
            $customer_name, 
            $customer_phone, 
            $customer_email, 
            $seat_numbers, 
            $total_amount, 
            $payment_method
        ]);
        
        $reservation_id = $db->lastInsertId();
        
        // Update available seats
        $query = "UPDATE showtimes SET available_seats = available_seats - ? WHERE id = ?";
        $stmt = $db->prepare($query);
        $stmt->execute([$num_tickets, $showtime_id]);
        
        // Log activity
        logActivity($_SESSION['user_id'], 'ticket_booking', "Booked $num_tickets tickets for $customer_name - $reservation_code");
        
        $db->commit();
        
        $_SESSION['booking_success'] = "Tickets booked successfully! Reservation Code: $reservation_code";
        header("Location: tellerside.php");
        exit();
        
    } catch (Exception $e) {
        $db->rollBack();
        $_SESSION['booking_error'] = "Booking failed: " . $e->getMessage();
        header("Location: tellerside.php");
        exit();
    }
}

// Get today's movies and showtimes - UPDATED TO INCLUDE POSTER_URL
$today = date('Y-m-d');
$query = "SELECT DISTINCT m.id as movie_id, m.title, m.description, m.duration_minutes, m.genre, m.poster_url,
                 s.id as showtime_id, s.start_time, s.end_time, s.price, s.available_seats, 
                 h.hall_name, h.id as hall_id
          FROM movies m 
          JOIN showtimes s ON m.id = s.movie_id 
          JOIN cinema_halls h ON s.hall_id = h.id 
          WHERE s.show_date = ? 
          AND s.available_seats > 0 
          AND s.is_active = 1 
          AND m.is_active = 1
          ORDER BY m.title, s.start_time";
$stmt = $db->prepare($query);
$stmt->execute([$today]);
$showtimes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group showtimes by movie - UPDATED TO INCLUDE POSTER_URL
$movies = [];
$showtime_details = []; // Store showtime details for JavaScript

foreach ($showtimes as $showtime) {
    $movie_id = $showtime['movie_id'];
    if (!isset($movies[$movie_id])) {
        $movies[$movie_id] = [
            'id' => $showtime['movie_id'],
            'title' => $showtime['title'],
            'description' => $showtime['description'],
            'duration_minutes' => $showtime['duration_minutes'],
            'genre' => $showtime['genre'],
            'poster_url' => $showtime['poster_url'], // Added poster_url
            'showtimes' => []
        ];
    }
    $movies[$movie_id]['showtimes'][] = [
        'id' => $showtime['showtime_id'],
        'start_time' => $showtime['start_time'],
        'end_time' => $showtime['end_time'],
        'price' => $showtime['price'],
        'available_seats' => $showtime['available_seats'],
        'hall_name' => $showtime['hall_name'],
        'hall_id' => $showtime['hall_id']
    ];
    
    // Store showtime details for JavaScript
    $showtime_details[$showtime['showtime_id']] = [
        'hall_id' => $showtime['hall_id'],
        'hall_name' => $showtime['hall_name']
    ];
}

// Get already booked seats PER SHOWTIME (for seat map)
$occupied_seats_by_showtime = [];
if (!empty($showtime_details)) {
    $showtime_ids = array_keys($showtime_details);
    $placeholders = str_repeat('?,', count($showtime_ids) - 1) . '?';
    
    $query = "SELECT showtime_id, seat_numbers 
              FROM reservations 
              WHERE showtime_id IN ($placeholders) 
              AND status != 'cancelled' 
              AND seat_numbers IS NOT NULL 
              AND seat_numbers != ''";
    $stmt = $db->prepare($query);
    $stmt->execute($showtime_ids);
    $booked_seats_result = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($booked_seats_result as $booking) {
        $showtime_id = $booking['showtime_id'];
        if (!empty($booking['seat_numbers'])) {
            $seats = explode(',', $booking['seat_numbers']);
            $occupied_seats_by_showtime[$showtime_id] = array_merge(
                $occupied_seats_by_showtime[$showtime_id] ?? [],
                array_map('trim', $seats)
            );
        }
    }
}

// Display messages
$success = '';
$error = '';
if (isset($_SESSION['booking_success'])) {
    $success = $_SESSION['booking_success'];
    unset($_SESSION['booking_success']);
}
if (isset($_SESSION['booking_error'])) {
    $error = $_SESSION['booking_error'];
    unset($_SESSION['booking_error']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>U-Watch - Ticket Booking</title>
  <style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: Arial, sans-serif; background: #f5f5f5; color: #333; }

    .topbar {
      display: flex; justify-content: space-between; align-items: center;
      background: #2d2d2d; padding: 12px 20px; border-bottom: 1px solid #1a1a1a;
    }
    .logo-section { display: flex; align-items: center; gap: 10px; }
    .logo-img { 
      width: 40px; height: 40px; 
      background: radial-gradient(circle, #4a4a4a, #2a2a2a);
      border-radius: 50%; 
      border: 2px solid #555;
    }
    .logo { font-size: 22px; font-weight: bold; color: #fff; letter-spacing: 2px; }
    .user-info { display: flex; align-items: center; gap: 15px; font-size: 12px; color: #ccc; }
    .logout { 
      background: #555; border: none; padding: 8px 18px; 
      border-radius: 4px; color: #fff; cursor: pointer; 
      font-size: 12px; transition: background 0.2s; 
      margin-left: 10px; text-decoration: none;
    }
    .logout:hover { background: #666; }

    .container { display: grid; grid-template-columns: 260px 1fr 320px; min-height: calc(100vh - 65px); }

    /* Success Message */
    .success-message {
      background: #4caf50;
      color: white;
      padding: 15px;
      margin: 10px 20px;
      border-radius: 5px;
      text-align: center;
      font-weight: bold;
    }

    .error-message {
      background: #f44336;
      color: white;
      padding: 15px;
      margin: 10px 20px;
      border-radius: 5px;
      text-align: center;
      font-weight: bold;
    }

    /* Left Panel */
    .movies { background: #e8e8e8; padding: 20px; overflow-y: auto; border-right: 1px solid #d0d0d0; }
    .movies h2 { margin-bottom: 8px; font-size: 15px; color: #333; font-weight: bold; }
    .movies-subtitle { font-size: 11px; color: #666; margin-bottom: 15px; }
    .movie { 
      margin-bottom: 12px; padding: 12px; border-radius: 6px; 
      background: #fff; cursor: pointer; transition: all 0.2s; 
      border: 2px solid transparent;
    }
    .movie:hover { box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
    .movie.active { background: #d32f2f; color: #fff; border-color: #b71c1c; }
    
    /* UPDATED: Movie header with poster */
    .movie-header { 
      display: flex; 
      align-items: flex-start; 
      gap: 12px; 
      margin-bottom: 8px;
    }
    .movie-poster-small {
      width: 60px;
      height: 90px;
      border-radius: 4px;
      overflow: hidden;
      flex-shrink: 0;
      background: #2a2a2a;
    }
    .movie-poster-small img {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }
    .movie-header-info {
      flex: 1;
      display: flex;
      flex-direction: column;
      gap: 4px;
    }
    .movie.active .movie-poster-small {
      border: 2px solid #fff;
    }
    
    .movie-tag { 
      background: #f44336; 
      padding: 2px 8px; 
      border-radius: 3px; 
      font-size: 10px; 
      color: #fff; 
      font-weight: bold;
      align-self: flex-start;
    }
    .movie.active .movie-tag { background: #8b0000; }
    .movie-duration { 
      font-size: 11px; 
      color: #888; 
      align-self: flex-start;
    }
    .movie.active .movie-duration { color: #ffcdd2; }
    
    /* UPDATED: Movie title positioning */
    .movie-title { 
      font-weight: bold; 
      font-size: 14px; 
      margin-bottom: 0; 
      color: #333; 
      line-height: 1.2;
    }
    .movie.active .movie-title { color: #fff; }
    
    .movie-info { font-size: 11px; color: #666; margin-bottom: 8px; }
    .movie.active .movie-info { color: #ffcdd2; }
    .showtimes { display: flex; flex-wrap: wrap; gap: 6px; }
    .showtime { 
      background: #f5f5f5; padding: 5px 12px; border-radius: 4px; 
      font-size: 11px; cursor: pointer; transition: all 0.2s; 
      border: 1px solid #ddd; color: #333; font-weight: 500;
    }
    .showtime:hover { background: #e0e0e0; }
    .showtime.active { background: #2196F3; border-color: #1976D2; color: #fff; }
    .movie.active .showtime { background: #8b0000; color: #fff; border-color: #5d0000; }
    .movie.active .showtime:hover { background: #a00; }
    .movie.active .showtime.active { background: #2196F3; border-color: #1976D2; }

    /* Center Panel */
    .seats { background: #3a3a3a; padding: 20px; text-align: center; overflow-y: auto; }
    .cinema-header { margin-bottom: 20px; }
    .cinema-logo { 
      width: 60px; height: 60px; 
      background: radial-gradient(circle, #555, #2a2a2a);
      border-radius: 50%; margin: 0 auto 10px; 
      border: 3px solid #4a4a4a;
    }
    .cinema-name { font-size: 24px; font-weight: bold; color: #fff; letter-spacing: 2px; }
    .cinema-subtitle { font-size: 13px; color: #aaa; margin-bottom: 15px; }
    
    /* NEW: Selected movie poster display */
    .selected-movie-poster {
      display: none;
      align-items: center;
      gap: 15px;
      margin-bottom: 20px;
      padding: 15px;
      background: rgba(255,255,255,0.1);
      border-radius: 8px;
      text-align: left;
    }
    .selected-movie-poster img {
      width: 80px;
      height: 120px;
      border-radius: 6px;
      object-fit: cover;
      flex-shrink: 0;
    }
    .movie-poster-info {
      flex: 1;
    }
    .movie-poster-title {
      font-size: 18px;
      font-weight: bold;
      color: #fff;
      margin-bottom: 5px;
    }
    .movie-poster-time {
      font-size: 14px;
      color: #ccc;
    }
    
    .seats h2 { margin-bottom: 10px; font-size: 15px; color: #fff; font-weight: bold; }
    .instruction { font-size: 12px; color: #aaa; margin-bottom: 15px; font-style: italic; }
    .legend { display: flex; justify-content: center; gap: 20px; margin-bottom: 20px; font-size: 12px; color: #fff; }
    .legend span { display: flex; align-items: center; gap: 6px; }
    .legend-box { width: 16px; height: 16px; border-radius: 3px; }
    .available { background: #4caf50; }
    .selected-legend { background: #f44336; }
    .occupied { background: #757575; }

    .screen { 
      background: linear-gradient(to bottom, #555, #333); 
      padding: 10px; margin: 0 auto 25px; width: 70%; 
      border-radius: 50% 50% 0 0; font-size: 11px; 
      color: #aaa; border: 2px solid #555; font-weight: bold;
    }
    
    .seat-map { display: inline-block; }
    .row { display: flex; align-items: center; gap: 6px; margin-bottom: 8px; }
    .row-label { width: 60px; text-align: right; margin-right: 12px; font-weight: bold; color: #aaa; font-size: 12px; }
    .seat {
      width: 34px; height: 34px; display: flex; align-items: center; justify-content: center;
      font-size: 9px; font-weight: bold; border-radius: 6px; cursor: pointer; 
      user-select: none; transition: all 0.2s; border: 2px solid transparent;
    }
    .seat.available { background: #4caf50; color: #fff; }
    .seat.selected { background: #f44336; color: #fff; border-color: #d32f2f; }
    .seat.occupied { background: #757575; color: #424242; cursor: not-allowed; }
    .seat.available:hover { background: #2196F3; transform: scale(1.15); box-shadow: 0 0 10px rgba(33, 150, 243, 0.5); }

    /* Right Panel */
    .summary { background: #e8e8e8; padding: 20px; overflow-y: auto; border-left: 1px solid #d0d0d0; }
    .summary h2 { margin-bottom: 15px; font-size: 15px; color: #333; font-weight: bold; }
    .no-seats { color: #999; font-size: 12px; margin-bottom: 20px; font-style: italic; }
    .form-group { margin-bottom: 15px; }
    .form-group label { display: block; font-size: 12px; margin-bottom: 5px; font-weight: bold; color: #333; }
    .form-group input {
      width: 100%; padding: 10px; border-radius: 5px; border: 1px solid #ccc; 
      background: #fff; color: #333; font-size: 13px;
    }
    .form-group input::placeholder { color: #999; }
    .form-group input:focus { outline: none; border-color: #2196F3; }
    .ticket-details { margin: 20px 0; font-size: 13px; background: #fff; padding: 15px; border-radius: 5px; border: 1px solid #ddd; }
    .ticket-details div { display: flex; justify-content: space-between; margin-bottom: 8px; color: #333; }
    .ticket-details .total { 
      border-top: 2px solid #333; padding-top: 10px; 
      margin-top: 10px; font-weight: bold; font-size: 14px; 
    }
    .payment { margin: 20px 0; }
    .payment-title { font-size: 12px; font-weight: bold; margin-bottom: 10px; color: #333; }
    .payment-options { display: flex; gap: 10px; }
    .payment-option { 
      flex: 1; padding: 10px; background: #fff; border-radius: 5px; 
      cursor: pointer; text-align: center; font-size: 12px; 
      transition: all 0.2s; border: 2px solid #ddd; color: #333;
    }
    .payment-option:hover { border-color: #999; }
    .payment-option.active { background: #fff; border-color: #2196F3; color: #2196F3; font-weight: bold; }
    .buttons { display: flex; gap: 10px; margin-top: 20px; }
    .btn { 
      flex: 1; padding: 12px; border: none; border-radius: 5px; 
      font-weight: bold; cursor: pointer; font-size: 13px; 
      transition: all 0.2s; 
    }
    .btn-clear { background: #757575; color: #fff; }
    .btn-clear:hover { background: #616161; }
    .btn-confirm { background: #2196F3; color: #fff; }
    .btn-confirm:hover { background: #1976D2; transform: translateY(-1px); box-shadow: 0 2px 8px rgba(33, 150, 243, 0.3); }
  </style>
</head>
<body>
  <div class="topbar">
    <div class="logo-section">
      <div class="logo-img"></div>
      <div class="logo">U-WATCH</div>
    </div>
    <div class="user-info">
      <div style="text-align: right;">
        <div style="font-weight: bold; color: #fff;"><?php echo htmlspecialchars($_SESSION['full_name']); ?></div>
        <div>Teller • Counter #1</div>
      </div>
      <a href="logout.php" class="logout">Logout</a>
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

  <div class="container">
    <!-- Left Panel - Movies & Showtimes -->
    <div class="movies">
      <h2>Select Movie & Showtime</h2>
      <div class="movies-subtitle">Choose from available shows for <?php echo date('F j, Y'); ?></div>
      
      <?php if (empty($movies)): ?>
        <div style="text-align: center; color: #666; padding: 20px;">
          No shows available for today.<br>
          <small>Check movie management to add showtimes.</small>
        </div>
      <?php else: ?>
        <?php foreach ($movies as $movie): ?>
        <div class="movie" data-movie="<?php echo $movie['id']; ?>">
          <!-- UPDATED: Movie header with poster -->
          <div class="movie-header">
            <div class="movie-poster-small">
              <img src="<?php echo htmlspecialchars($movie['poster_url'] ?? 'https://via.placeholder.com/60x90/333333/ffffff?text=No+Poster'); ?>" 
                   alt="<?php echo htmlspecialchars($movie['title']); ?>"
                   onerror="this.src='https://via.placeholder.com/60x90/333333/ffffff?text=Poster+Error'">
            </div>
            <div class="movie-header-info">
              <span class="movie-tag"><?php echo htmlspecialchars($movie['genre']); ?></span>
              <span class="movie-duration"><?php echo $movie['duration_minutes']; ?> min</span>
              <div class="movie-title"><?php echo htmlspecialchars($movie['title']); ?></div>
            </div>
          </div>
          <div class="movie-info"><?php echo htmlspecialchars($movie['genre']); ?> • <?php echo $movie['duration_minutes']; ?> min</div>
          <div class="showtimes">
            <?php foreach ($movie['showtimes'] as $showtime): ?>
            <div class="showtime" 
                 data-time="<?php echo date('g:i A', strtotime($showtime['start_time'])); ?>" 
                 data-showtime-id="<?php echo $showtime['id']; ?>" 
                 data-price="<?php echo $showtime['price']; ?>"
                 data-hall="<?php echo htmlspecialchars($showtime['hall_name']); ?>"
                 data-hall-id="<?php echo $showtime['hall_id']; ?>">
              <?php echo date('g:i A', strtotime($showtime['start_time'])); ?><br>
              <small>₱<?php echo number_format($showtime['price'], 2); ?> • <?php echo $showtime['available_seats']; ?> seats</small>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <!-- Center Panel - Seat Selection -->
    <div class="seats">
      <div class="cinema-header">
        <div class="cinema-logo"></div>
        <div class="cinema-name">U-WATCH</div>
        <div class="cinema-subtitle" id="cinemaHall">Select a showtime</div>
      </div>
      
      <!-- NEW: Selected movie poster display -->
      <div class="selected-movie-poster" id="selectedMoviePoster">
        <img id="moviePosterImage" src="" alt="Movie Poster">
        <div class="movie-poster-info">
          <div class="movie-poster-title" id="moviePosterTitle"></div>
          <div class="movie-poster-time" id="moviePosterTime"></div>
        </div>
      </div>
      
      <h2>Seat Selection</h2>
      <div class="instruction" id="instruction">Select a movie and showtime first</div>
      
      <div class="legend">
        <span><div class="legend-box available"></div> Available</span>
        <span><div class="legend-box selected-legend"></div> Selected</span>
        <span><div class="legend-box occupied"></div> Occupied</span>
      </div>

      <div class="screen">SCREEN</div>
      
      <div class="seat-map" id="seatMap">
        <!-- Seat map will be generated by JavaScript -->
      </div>
    </div>

    <!-- Right Panel - Booking Summary -->
    <div class="summary">
      <h2>Booking Summary</h2>
      <div class="no-seats" id="noSeats">No seats selected</div>

      <form id="bookingForm" method="POST" action="tellerside.php">
        <input type="hidden" name="movie_id" id="movieId">
        <input type="hidden" name="showtime_id" id="showtimeId">
        <input type="hidden" name="seat_numbers" id="seatNumbers">
        <input type="hidden" name="num_tickets" id="numTickets">
        <input type="hidden" name="total_amount" id="totalAmount">
        <input type="hidden" name="payment_method" id="paymentMethod" value="cash">
        
        <div class="form-group">
          <label>Customer Name *</label>
          <input type="text" name="customer_name" id="customerName" placeholder="Enter customer name" required>
        </div>

        <div class="form-group">
          <label>Phone Number *</label>
          <input type="text" name="customer_phone" id="phoneNumber" placeholder="09XX XXX XXXX" required>
        </div>

        <div class="form-group">
          <label>Email (Optional)</label>
          <input type="email" name="customer_email" id="email" placeholder="customer@email.com">
        </div>

        <div class="ticket-details" id="ticketDetails" style="display: none;">
          <div><span>Tickets (0):</span><span id="ticketPrice">₱0.00</span></div>
          <div><span>Service Fee:</span><span id="serviceFee">₱25.00</span></div>
          <div class="total"><span>Total:</span><span id="totalPrice">₱25.00</span></div>
        </div>

        <div class="payment" id="paymentSection" style="display: none;">
          <div class="payment-title">Payment Method</div>
          <div class="payment-options">
            <div class="payment-option active" data-payment="cash">💵 Cash</div>
            <div class="payment-option" data-payment="card">💳 Card</div>
          </div>
        </div>

        <div class="buttons" id="bookingButtons" style="display: none;">
          <button type="button" class="btn btn-clear" onclick="clearBooking()">Clear</button>
          <button type="submit" name="book_tickets" class="btn btn-confirm">Book Tickets</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    const state = {
      selectedMovie: null,
      selectedTime: null,
      selectedShowtimeId: null,
      selectedHallId: null,
      selectedSeats: [],
      paymentMethod: 'cash',
      seatPrice: 0,
      occupiedSeatsByShowtime: <?php echo json_encode($occupied_seats_by_showtime); ?>,
      showtimeDetails: <?php echo json_encode($showtime_details); ?>
    };

    const serviceFee = 25;

    // Generate seat map based on hall and showtime
    function generateSeats(showtimeId, hallId = 1) {
      // All halls have 10 rows x 10 seats (100 seats each)
      const rows = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J'];
      const seatsPerRow = 10;
      
      const seatMap = document.getElementById('seatMap');
      seatMap.innerHTML = '';
      
      // Get occupied seats for this specific showtime
      const occupiedSeats = state.occupiedSeatsByShowtime[showtimeId] || [];
      
      rows.forEach(row => {
        const rowDiv = document.createElement('div');
        rowDiv.className = 'row';
        
        const label = document.createElement('div');
        label.className = 'row-label';
        label.textContent = `Row ${row}`;
        rowDiv.appendChild(label);
        
        for (let i = 1; i <= seatsPerRow; i++) {
          const seatId = `${row}${i}`;
          const seat = document.createElement('div');
          seat.className = 'seat';
          seat.textContent = seatId;
          seat.dataset.seatId = seatId;
          
          if (occupiedSeats.includes(seatId)) {
            seat.classList.add('occupied');
          } else {
            seat.classList.add('available');
            seat.addEventListener('click', () => toggleSeat(seatId));
          }
          
          rowDiv.appendChild(seat);
        }
        
        seatMap.appendChild(rowDiv);
      });
    }

    function toggleSeat(seatId) {
      if (!state.selectedMovie || !state.selectedTime) {
        alert('Please select a movie and showtime first');
        return;
      }

      const seat = document.querySelector(`[data-seat-id="${seatId}"]`);
      if (seat.classList.contains('occupied')) return;
      
      if (state.selectedSeats.includes(seatId)) {
        state.selectedSeats = state.selectedSeats.filter(s => s !== seatId);
        seat.classList.remove('selected');
        seat.classList.add('available');
      } else {
        // Check if we're not exceeding available seats
        const maxSeats = 10; // Maximum tickets per booking
        if (state.selectedSeats.length >= maxSeats) {
          alert(`Maximum ${maxSeats} tickets per booking`);
          return;
        }
        
        state.selectedSeats.push(seatId);
        seat.classList.remove('available');
        seat.classList.add('selected');
      }
      
      updateSummary();
    }

    function updateSummary() {
      const count = state.selectedSeats.length;
      const ticketTotal = count * state.seatPrice;
      const total = ticketTotal + serviceFee;
      
      document.getElementById('ticketPrice').textContent = `₱${ticketTotal.toFixed(2)}`;
      document.getElementById('totalPrice').textContent = `₱${total.toFixed(2)}`;
      
      // Update hidden form fields
      document.getElementById('seatNumbers').value = state.selectedSeats.join(', ');
      document.getElementById('numTickets').value = count;
      document.getElementById('totalAmount').value = total;
      
      const ticketText = document.querySelector('.ticket-details div:first-child span:first-child');
      if (ticketText) {
        ticketText.textContent = `Tickets (${count}):`;
      }
      
      const noSeats = document.getElementById('noSeats');
      const ticketDetails = document.getElementById('ticketDetails');
      const paymentSection = document.getElementById('paymentSection');
      const bookingButtons = document.getElementById('bookingButtons');
      
      if (count > 0) {
        noSeats.style.display = 'none';
        ticketDetails.style.display = 'block';
        paymentSection.style.display = 'block';
        bookingButtons.style.display = 'flex';
      } else {
        noSeats.style.display = 'block';
        ticketDetails.style.display = 'none';
        paymentSection.style.display = 'none';
        bookingButtons.style.display = 'none';
      }
    }

    // Movie selection
    document.querySelectorAll('.movie').forEach(movie => {
      movie.addEventListener('click', function(e) {
        if (e.target.classList.contains('showtime')) return;
        
        document.querySelectorAll('.movie').forEach(m => m.classList.remove('active'));
        this.classList.add('active');
        state.selectedMovie = this.dataset.movie;
        document.getElementById('movieId').value = state.selectedMovie;
        
        // Get movie data for poster display
        const movieTitle = this.querySelector('.movie-title').textContent;
        const moviePoster = this.querySelector('.movie-poster-small img').src;
        
        // Update selected movie poster display
        const posterContainer = document.getElementById('selectedMoviePoster');
        const posterImage = document.getElementById('moviePosterImage');
        const posterTitle = document.getElementById('moviePosterTitle');
        
        if (posterContainer && posterImage && posterTitle) {
          posterImage.src = moviePoster;
          posterTitle.textContent = movieTitle;
          posterContainer.style.display = 'flex';
        }
        
        // Clear showtime selection
        document.querySelectorAll('.showtime').forEach(s => s.classList.remove('active'));
        state.selectedTime = null;
        state.selectedShowtimeId = null;
        state.selectedHallId = null;
        
        document.getElementById('instruction').textContent = 'Select a showtime';
        document.getElementById('cinemaHall').textContent = 'Select a showtime';
        document.getElementById('moviePosterTime').textContent = '';
      });
    });

    // Showtime selection
    document.querySelectorAll('.showtime').forEach(showtime => {
      showtime.addEventListener('click', function(e) {
        e.stopPropagation();
        
        if (!state.selectedMovie) {
          alert('Please select a movie first');
          return;
        }
        
        document.querySelectorAll('.showtime').forEach(s => s.classList.remove('active'));
        this.classList.add('active');
        state.selectedTime = this.dataset.time;
        state.selectedShowtimeId = this.dataset.showtimeId;
        state.seatPrice = parseFloat(this.dataset.price);
        state.selectedHallId = this.dataset.hallId;
        
        // Update cinema hall and generate seats
        document.getElementById('cinemaHall').textContent = this.dataset.hall;
        document.getElementById('showtimeId').value = state.selectedShowtimeId;
        
        // Update poster time info
        const posterTime = document.getElementById('moviePosterTime');
        if (posterTime) {
          posterTime.textContent = this.dataset.time + ' • ' + this.dataset.hall;
        }
        
        document.getElementById('instruction').textContent = 'Click on available seats to select';
        
        // Generate seat map for this specific showtime and hall
        generateSeats(state.selectedShowtimeId, state.selectedHallId);
        
        // Clear previous seat selection
        state.selectedSeats = [];
        updateSummary();
      });
    });

    // Payment method
    document.querySelectorAll('.payment-option').forEach(option => {
      option.addEventListener('click', function() {
        document.querySelectorAll('.payment-option').forEach(o => o.classList.remove('active'));
        this.classList.add('active');
        state.paymentMethod = this.dataset.payment;
        document.getElementById('paymentMethod').value = state.paymentMethod;
      });
    });

    function clearBooking() {
      state.selectedSeats.forEach(seatId => {
        const seat = document.querySelector(`[data-seat-id="${seatId}"]`);
        if (seat) {
          seat.classList.remove('selected');
          seat.classList.add('available');
        }
      });
      
      state.selectedSeats = [];
      document.getElementById('customerName').value = '';
      document.getElementById('phoneNumber').value = '';
      document.getElementById('email').value = '';
      
      updateSummary();
    }

    // Form validation
    document.getElementById('bookingForm').addEventListener('submit', function(e) {
      if (state.selectedSeats.length === 0) {
        e.preventDefault();
        alert('Please select at least one seat');
        return;
      }
      
      const customerName = document.getElementById('customerName').value.trim();
      const phoneNumber = document.getElementById('phoneNumber').value.trim();
      
      if (!customerName || !phoneNumber) {
        e.preventDefault();
        alert('Please fill in all required fields');
        return;
      }
    });

    // Initialize with default seat map (will show when showtime is selected)
    // Don't generate seats until a showtime is selected
    updateSummary();
  </script>
</body>
</html>