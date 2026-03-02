<?php
// ============================================================
// submit_booking.php
//
// Receives a new booking from the booking form (booking.html)
// validates the data, and inserts it into the MySQL database.
//
// Called by: booking.html (JavaScript fetch)
// Method: POST
// Expects: JSON body with booking fields
// Response: JSON { success, message, booking_id }
// ============================================================

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json');

// Handle browser preflight request (OPTIONS)
// Browsers send this before a real POST to check permissions
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); // 405 = Method Not Allowed
    echo json_encode(['success' => false, 'message' => 'Only POST requests are allowed.']);
    exit;
}

// Include the database connection
include 'db.php';

// ---------------------------------------------------------------
// STEP 1: Read the JSON data sent from the booking form
// The browser sends: fetch('submit_booking.php', { body: JSON.stringify(data) })
// ---------------------------------------------------------------
$input = file_get_contents('php://input'); // raw request body
$data  = json_decode($input, true);        // decode JSON into PHP array

// Check if JSON was valid
if (!$data) {
    http_response_code(400); // 400 = Bad Request
    echo json_encode(['success' => false, 'message' => 'Invalid JSON data received.']);
    exit;
}

// ---------------------------------------------------------------
// STEP 2: Extract and sanitize each field
// We use trim() to remove extra spaces, and we'll use prepared
// statements below to prevent SQL Injection attacks.
// ---------------------------------------------------------------
$guest_name      = trim($data['guest_name']      ?? '');
$guest_phone     = trim($data['guest_phone']     ?? '');
$special_requests = trim($data['special_requests'] ?? '');
$property_id     = (int)($data['property_id']    ?? 0);
$property_name   = trim($data['property_name']   ?? '');
$check_in        = trim($data['check_in']        ?? '');
$check_out       = trim($data['check_out']       ?? '');
$nights          = (int)($data['nights']         ?? 0);
$price_per_night = (float)($data['price_per_night'] ?? 0);

// ---------------------------------------------------------------
// STEP 3: Server-side validation
// Even though the HTML form validates, we ALWAYS validate on
// the server too — someone could bypass the browser validation.
// ---------------------------------------------------------------
$errors = [];

if (empty($guest_name))               $errors[] = 'Guest name is required.';
if (empty($guest_phone))              $errors[] = 'Phone number is required.';
if ($property_id <= 0)                $errors[] = 'A valid property must be selected.';
if (empty($check_in))                 $errors[] = 'Check-in date is required.';
if (empty($check_out))                $errors[] = 'Check-out date is required.';
if ($nights < 1)                      $errors[] = 'Number of nights must be at least 1.';
if ($price_per_night <= 0)            $errors[] = 'Price per night must be greater than 0.';
if ($check_in >= $check_out)          $errors[] = 'Check-out must be after check-in.';

// If there are any errors, return them all at once
if (!empty($errors)) {
    http_response_code(422); // 422 = Unprocessable Entity
    echo json_encode(['success' => false, 'message' => implode(' ', $errors)]);
    exit;
}

// ---------------------------------------------------------------
// STEP 4: Calculate costs
// ---------------------------------------------------------------
$service_fee = round($nights * $price_per_night * 0.05, 2); // 5% service fee
$total_cost  = round(($nights * $price_per_night) + $service_fee, 2);

// ---------------------------------------------------------------
// STEP 5: Insert into MySQL using a PREPARED STATEMENT
//
// A prepared statement uses ? placeholders instead of putting
// variables directly into the SQL string.
// This PREVENTS SQL INJECTION — a common security attack.
//
// Example of UNSAFE (never do this):
//   $sql = "INSERT INTO bookings (guest_name) VALUES ('$guest_name')";
//   (a hacker could set $guest_name = "'); DROP TABLE bookings; --")
//
// SAFE prepared statement (what we use):
//   $sql = "INSERT INTO bookings (guest_name) VALUES (?)";
//   $stmt->bind_param('s', $guest_name);
// ---------------------------------------------------------------
$sql = "INSERT INTO bookings
          (guest_name, guest_phone, special_requests,
           property_id, property_name,
           check_in, check_out, nights,
           price_per_night, service_fee, total_cost, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')";

// Prepare the statement
$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database prepare error: ' . $conn->error]);
    exit;
}

// Bind parameters:
// 's' = string, 'i' = integer, 'd' = decimal/float
// Order must match the ? placeholders above
$stmt->bind_param(
    'sssissiiddd',
    $guest_name,
    $guest_phone,
    $special_requests,
    $property_id,
    $property_name,
    $check_in,
    $check_out,
    $nights,
    $price_per_night,
    $service_fee,
    $total_cost
);

// Execute the INSERT
if ($stmt->execute()) {
    // Get the new booking's auto-generated ID
    $new_booking_id = $conn->insert_id;

    // Return success response
    echo json_encode([
        'success'    => true,
        'message'    => 'Booking submitted successfully! Awaiting owner confirmation.',
        'booking_id' => $new_booking_id
    ]);
} else {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to save booking: ' . $stmt->error]);
}

// Clean up
$stmt->close();
$conn->close();
?>
