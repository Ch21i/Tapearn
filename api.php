<?php
/**
 * SpinEarn API Endpoint
 * Handles all backend logic for the SpinEarn application.
 */

// --- Error Reporting (Development vs Production) ---
// Set error reporting for development (show all errors)
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
// For production, disable display_errors and log errors instead
error_reporting(E_ALL);
ini_set('display_errors', 0); // Don't show errors to users
ini_set('log_errors', 1);
// Ensure 'error_log' path is set correctly in php.ini or specify here:
// ini_set('error_log', '/path/to/your/php_error.log');

// --- Headers ---
// Set headers for JSON response and CORS (Cross-Origin Resource Sharing)
header('Content-Type: application/json; charset=utf-8');
// IMPORTANT: Restrict Allow-Origin in production for security
header('Access-Control-Allow-Origin: *'); // Or specify your frontend domain: e.g., 'http://localhost:8000'
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization'); // Add Authorization if using token-based auth later
header('Access-Control-Allow-Credentials: true'); // Allow cookies if needed for session

// --- Handle OPTIONS preflight request for CORS ---
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    // Acknowledge allowed headers and methods
    exit(0);
}

// --- Database Configuration ---
// !!! IMPORTANT: REPLACE WITH YOUR ACTUAL DATABASE CREDENTIALS !!!
$dbHost = 'localhost';    // Or your database host (e.g., IP address)
$dbUser = 'root';         // Your database username
$dbPass = '';             // Your database password
$dbName = 'spinearn_db';  // Your database name
$dbCharset = 'utf8mb4';

// --- Establish Database Connection (PDO) ---
$dsn = "mysql:host=$dbHost;dbname=$dbName;charset=$dbCharset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,      // Throw exceptions on error
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,         // Fetch associative arrays
    PDO::ATTR_EMULATE_PREPARES   => false,                     // Use native prepared statements
];

try {
    $pdo = new PDO($dsn, $dbUser, $dbPass, $options);
} catch (PDOException $e) {
    // Log the detailed error server-side
    error_log("FATAL: Database Connection Error - " . $e->getMessage());
    // Send a generic error response to the client
    http_response_code(500); // Internal Server Error
    echo json_encode(['success' => false, 'message' => 'Unable to connect to the service. Please try again later.']);
    exit;
}

// --- Session Management ---
// Use secure session settings (configure ideally in php.ini for production)
session_set_cookie_params([
    'lifetime' => 3600 * 24 * 7, // 1 week expiration
    'path'     => '/',
    // 'domain'   => '.yourdomain.com', // IMPORTANT: Set your domain in production if needed
    'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', // Send only over HTTPS
    'httponly' => true,             // Prevent JavaScript access to the session cookie
    'samesite' => 'Lax'             // CSRF protection ('Strict' or 'Lax')
]);
session_start();

// ==================================================
// --- Helper Functions ---
// ==================================================

/**
 * Sends a JSON response and terminates the script.
 * @param array $data Data to be encoded as JSON.
 */
function respond(array $data): void {
    // Ensure success key exists if not provided, default to true if no message key
    if (!isset($data['success'])) {
        $data['success'] = !isset($data['message']);
    }
    echo json_encode($data);
    exit;
}

/**
 * Sends a JSON error response, sets HTTP status code, logs the error, and terminates.
 * @param string $message User-facing error message.
 * @param int $statusCode HTTP status code (e.g., 400, 401, 403, 404, 409, 500).
 * @param ?string $logMessage Optional detailed message for server logs. Defaults to $message.
 */
function respondError(string $message, int $statusCode = 400, ?string $logMessage = null): void {
    http_response_code($statusCode);
    // Log the more detailed error message if provided, otherwise the user message
    error_log("API Error ($statusCode): " . ($logMessage ?? $message));
    // Respond with the user-facing message
    respond(['success' => false, 'message' => $message]);
}

/**
 * Logs user activity to the database.
 * @param PDO $pdo Database connection object.
 * @param int $userId The ID of the user performing the action.
 * @param string $type The type of activity (e.g., 'login', 'spin_win').
 * @param string $description A description of the activity.
 * @param ?int $pointsChange Optional change in points (positive or negative).
 * @param mixed $details Optional additional details (will be JSON encoded if not string/null).
 */
function logActivity(PDO $pdo, int $userId, string $type, string $description, ?int $pointsChange = null, $details = null): void {
    // Basic validation
    if ($userId <= 0 || empty($type) || empty($description)) {
        error_log("Attempted to log activity with invalid parameters: UserID=$userId, Type=$type");
        return;
    }
    try {
        // Ensure details is string or null, encode otherwise
        $detailsJson = ($details !== null && !is_string($details)) ? json_encode($details) : $details;
        if ($detailsJson === false) {
            error_log("JSON encoding failed for activity details: UserID=$userId, Type=$type");
            $detailsJson = json_encode(['error' => 'Failed to encode details']);
        }

        $sql = "INSERT INTO activity_log (user_id, activity_type, description, points_change, details)
                VALUES (:user_id, :type, :desc, :points, :details)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':user_id' => $userId,
            ':type'    => $type,
            ':desc'    => $description,
            ':points'  => $pointsChange,
            ':details' => $detailsJson
        ]);
    } catch (PDOException $e) {
        // Log the error but don't stop the main script execution for failed logging
        error_log("Activity Log DB Error for User $userId, Type $type: " . $e->getMessage());
    }
}

/**
 * Fetches user data and handles daily reset logic.
 * @param PDO $pdo Database connection object.
 * @param int $userId The ID of the user.
 * @param bool $checkReset Whether to check and perform the daily resource reset.
 * @return ?array User data as an associative array, or null if not found or error.
 */
function getUserData(PDO $pdo, int $userId, bool $checkReset = true): ?array {
    if ($userId <= 0) return null;

    try {
        // Initial fetch
        $stmt = $pdo->prepare("SELECT * FROM users WHERE user_id = :id");
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch();

        if (!$user) return null; // User not found

        // --- Daily Reset Logic ---
        if ($checkReset && isset($user['last_reset_time'])) {
            $lastReset = new DateTime($user['last_reset_time']);
            // Use server's timezone for calculation (ensure PHP timezone is set correctly)
            $now = new DateTime('now');
            $startOfToday = new DateTime('today midnight');

            // Check if the last reset was before the start of today
            if ($lastReset < $startOfToday) {
                // Define daily defaults
                $defaultSpins = 5;
                $defaultScratches = 3;
                $defaultTokens = 10; // Decide if tokens should reset daily

                $pdo->beginTransaction(); // Use transaction for reset safety
                try {
                    $updateSql = "UPDATE users SET
                                    spins_left = :spins,
                                    scratch_cards_left = :scratches,
                                    slot_tokens = :tokens, /* Only include if resetting tokens */
                                    last_reset_time = CURRENT_TIMESTAMP
                                  WHERE user_id = :id";
                    $updateStmt = $pdo->prepare($updateSql);
                    $updateStmt->execute([
                        ':spins'     => $defaultSpins,
                        ':scratches' => $defaultScratches,
                        ':tokens'    => $defaultTokens, /* Bind if resetting */
                        ':id'        => $userId
                    ]);

                    logActivity($pdo, $userId, 'daily_reset', "Daily limits reset (Spins: $defaultSpins, Scratches: $defaultScratches, Tokens: $defaultTokens)");
                    $pdo->commit();

                    // Re-fetch user data *after* successful reset
                    $stmt->execute([':id' => $userId]);
                    $user = $stmt->fetch();
                    if (!$user) return null; // Should not happen, but check

                } catch (PDOException $resetEx) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    error_log("Daily Reset Transaction Error for user $userId: " . $resetEx->getMessage());
                    // Don't return null, just proceed with the non-reset user data, but log the error
                }
            }
        }

        // Prepare user data for frontend (remove sensitive info, format dates)
        unset($user['password_hash']); // Never send password hash

        // Format dates to ISO 8601 (preferred for JavaScript Date objects)
        try {
             $user['memberSince'] = isset($user['created_at']) ? (new DateTime($user['created_at']))->format(DateTime::ATOM) : null;
             $user['lastLogin'] = isset($user['last_login_at']) ? (new DateTime($user['last_login_at']))->format(DateTime::ATOM) : null;
             // last_reset_time and last_daily_bonus_claim might be useful for frontend logic, format if needed
             $user['last_reset_time'] = isset($user['last_reset_time']) ? (new DateTime($user['last_reset_time']))->format(DateTime::ATOM) : null;
             // last_daily_bonus_claim is DATE type, send as is or format
        } catch (Exception $dateFormatEx) {
             error_log("Date formatting error for user $userId: " . $dateFormatEx->getMessage());
             // Set formatted dates to null or keep original if formatting fails
             $user['memberSince'] = $user['memberSince'] ?? null;
             $user['lastLogin'] = $user['lastLogin'] ?? null;
             $user['last_reset_time'] = $user['last_reset_time'] ?? null;
        }


        // Optionally fetch recent activity here, or use a separate API call for better performance
        // If included here, it increases payload size for every getUserData call.
        // Keeping it separate (`get_activity` action) is generally better.
        $user['activityLog'] = []; // Initialize empty, fetched by 'get_activity'

        return $user;

    } catch (PDOException $e) {
        error_log("Get User Data DB Error for user $userId: " . $e->getMessage());
        return null; // Indicate error fetching data
    }
}

// ==================================================
// --- Request Handling ---
// ==================================================

// Read the raw input stream
$rawInput = file_get_contents('php://input');
// Attempt to decode JSON first
$jsonData = json_decode($rawInput, true);

// Determine the source of the data (prefer JSON if content type indicates it)
$contentType = isset($_SERVER['CONTENT_TYPE']) ? trim($_SERVER['CONTENT_TYPE']) : '';
if (stripos($contentType, 'application/json') !== false && is_array($jsonData)) {
    $data = $jsonData;
} else {
    // Fallback to POST if not JSON (useful for simple forms or non-JS clients)
    $data = $_POST;
}

// Get the 'action' from the determined $data array
// Allow fallback to $_GET for simple URL testing if needed (e.g., api.php?action=status)
$action = isset($data['action']) ? trim($data['action']) : (isset($_GET['action']) ? trim($_GET['action']) : null);

// ==================================================
// --- Authentication Check ---
// ==================================================

$userId = $_SESSION['user_id'] ?? null; // Get user ID from session if logged in

// Define actions that REQUIRE authentication
$protectedActions = [
    'logout', 'get_user_data', 'spin', 'play_slots', 'scratch',
    'claim_bonus', 'get_activity', 'request_withdrawal'
    // Add any other future protected actions here
];

// Check authentication *after* determining the action
// If the requested action is in the protected list AND no user ID is found in the session
if (in_array($action, $protectedActions) && !$userId) {
    respondError('Authentication required. Please log in.', 401); // Unauthorized
}

// ==================================================
// --- Action Routing ---
// ==================================================

switch ($action) {
    // --- Public Actions ---
    case 'register':
        handleRegister($pdo, $data);
        break;

    case 'login':
        handleLogin($pdo, $data);
        break;

    // --- Protected Actions (Authentication checked above) ---
    case 'logout':
        handleLogout($pdo, $userId);
        break;

    case 'get_user_data':
        handleGetUserData($pdo, $userId);
        break;

    case 'spin':
        handleSpin($pdo, $userId);
        break;

    case 'play_slots':
        handlePlaySlots($pdo, $userId);
        break;

    case 'scratch':
        handleScratch($pdo, $userId);
        break;

    case 'claim_bonus':
        handleClaimBonus($pdo, $userId);
        break;

    case 'get_activity':
        handleGetActivity($pdo, $userId, $data);
        break;

    case 'request_withdrawal':
        handleRequestWithdrawal($pdo, $userId, $data);
        break;

    // --- Default Case for Invalid Actions ---
    default:
        if ($action) {
            error_log("Invalid action specified: " . $action);
        } else {
            error_log("No action specified in API request.");
        }
        respondError('Invalid action specified.', 400); // Bad Request
        break;
}

// ==================================================
// --- Action Handler Functions ---
// ==================================================

// --- Public Handlers ---
function handleRegister(PDO $pdo, array $data): void {
    $username = isset($data['username']) ? trim($data['username']) : null;
    $password = $data['password'] ?? null;

    // --- Validation ---
    if (empty($username) || empty($password)) {
        respondError('Username and password are required.');
    }
    if (!preg_match('/^[a-zA-Z0-9_]{4,50}$/', $username)) { // Added max length
        respondError('Username must be 4-50 characters (letters, numbers, underscores only).');
    }
    if (strlen($password) < 6) { // Consider stronger requirements
        respondError('Password must be at least 6 characters.');
    }

    // --- Check if username exists ---
    try {
        $stmtCheck = $pdo->prepare("SELECT user_id FROM users WHERE username = :username");
        $stmtCheck->execute([':username' => $username]);
        if ($stmtCheck->fetch()) {
            respondError('Username already taken.', 409); // Conflict
        }
    } catch (PDOException $e) {
        respondError('Failed to check username availability.', 500, "Register Check Username Error: " . $e->getMessage());
    }

    // --- Hash password ---
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    if ($passwordHash === false) {
        respondError('Registration failed due to a server error (hashing).', 500, "Password hashing failed for registration.");
    }

    // --- Insert user (referral code generated by DB trigger) ---
    try {
        $sql = "INSERT INTO users (username, password_hash, points, spins_left, slot_tokens, scratch_cards_left)
                VALUES (:username, :hash, 100, 5, 10, 3)"; // Start with defaults
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':username' => $username, ':hash' => $passwordHash]);
        $newUserId = $pdo->lastInsertId();

        if ($newUserId) {
             logActivity($pdo, (int)$newUserId, 'register', 'Account created successfully.');
             respond(['success' => true, 'message' => 'Registration successful! Please log in.']);
        } else {
             respondError('Registration failed to save user data.', 500, "Registration insert returned no ID.");
        }
    } catch (PDOException $e) {
        // Check for specific duplicate entry error code
        if ($e->errorInfo[1] == 1062) {
            respondError('Username already taken.', 409); // Conflict
        } else {
            respondError('Registration failed due to a database error.', 500, "Register Insert Error: " . $e->getMessage());
        }
    }
}

function handleLogin(PDO $pdo, array $data): void {
    $username = isset($data['username']) ? trim($data['username']) : null;
    $password = $data['password'] ?? null;

    if (empty($username) || empty($password)) {
        respondError('Username and password are required.');
    }

    try {
        // --- Find user ---
        $stmt = $pdo->prepare("SELECT user_id, username, password_hash FROM users WHERE username = :username");
        $stmt->execute([':username' => $username]);
        $user = $stmt->fetch();

        // --- Verify password ---
        if ($user && password_verify($password, $user['password_hash'])) {
            // Password matches - Regenerate session ID for security
            session_regenerate_id(true);

            // Store essential info in session
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['username'] = $user['username']; // Optional: store username if needed frequently

            // --- Update last login time ---
            try {
                 $updateStmt = $pdo->prepare("UPDATE users SET last_login_at = CURRENT_TIMESTAMP WHERE user_id = :id");
                 $updateStmt->execute([':id' => $user['user_id']]);
            } catch (PDOException $e) {
                 error_log("Failed to update last login time for user {$user['user_id']}: " . $e->getMessage());
                 // Non-fatal error, proceed with login
            }

            logActivity($pdo, $user['user_id'], 'login', 'Logged in successfully.');

            // --- Get full user data (refreshed, includes daily reset check) ---
            $userData = getUserData($pdo, $user['user_id'], true); // Check reset on login
            if ($userData) {
                respond(['success' => true, 'user' => $userData]);
            } else {
                // This case is unlikely if login succeeded, but indicates a potential issue
                respondError('Login successful, but failed to retrieve user details.', 500, "Login succeeded for user {$user['user_id']} but getUserData returned null.");
            }

        } else {
            // Invalid username or password
            respondError('Invalid username or password.', 401); // Unauthorized
        }
    } catch (PDOException $e) {
         respondError('Login failed due to a server error.', 500, "Login DB Error: " . $e->getMessage());
    }
}


// --- Protected Handlers ---
function handleLogout(PDO $pdo, int $userId): void {
    // Log activity before destroying session
    logActivity($pdo, $userId, 'logout', 'Logged out.');

    // Unset all session variables
    $_SESSION = array();

    // If using cookies, expire the session cookie
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }

    // Destroy the session
    session_destroy();

    respond(['success' => true, 'message' => 'Logged out successfully.']);
}

function handleGetUserData(PDO $pdo, int $userId): void {
    // Fetch potentially refreshed data (e.g., if limits reset since last fetch)
    $userData = getUserData($pdo, $userId, true); // Check reset
    if ($userData) {
        respond(['success' => true, 'user' => $userData]);
    } else {
        // User might have been deleted? Or DB error. Log them out client-side.
        respondError('Failed to retrieve user data. Please log in again.', 401, "get_user_data failed for user $userId.");
    }
}

function handleSpin(PDO $pdo, int $userId): void {
    // Get current state, check reset status
    $user = getUserData($pdo, $userId, true);
    if (!$user) {
        respondError('Failed to get user data.', 500, "Spin: Could not get user data for $userId.");
    }
    if ($user['spins_left'] <= 0) {
        respondError('No spins left today!', 400);
    }

    // --- Spin Logic (Server-side determines prize) ---
    $spinWheelSegments = [ // Keep prize structure on server
        ['value' => 10], ['value' => 50], ['value' => 0], ['value' => 100],
        ['value' => 25], ['value' => 5], ['value' => 200], ['value' => 0],
        ['value' => 15], ['value' => 75]
    ];
    $randomIndex = array_rand($spinWheelSegments);
    $prize = (int) $spinWheelSegments[$randomIndex]['value']; // Ensure integer

    try {
        $pdo->beginTransaction();

        // Update user stats (check spins_left > 0 within query for atomicity)
        $sql = "UPDATE users SET points = points + :prize, spins_left = spins_left - 1
                WHERE user_id = :id AND spins_left > 0";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':prize' => $prize, ':id' => $userId]);
        $rowsAffected = $stmt->rowCount();

        if ($rowsAffected === 0) {
            $pdo->rollBack();
            // Could be a race condition or user refreshed with 0 spins
            respondError('Could not perform spin (maybe no spins left?). Please refresh.', 409); // Conflict
        }

        // Log activity
        $logDesc = $prize > 0 ? "Won $prize points from the spin wheel." : "Received no prize from the spin wheel.";
        logActivity($pdo, $userId, $prize > 0 ? 'spin_win' : 'spin_lose', $logDesc, $prize);

        $pdo->commit();

        // Get fresh user data AFTER successful transaction
        $updatedUserData = getUserData($pdo, $userId, false);
        if (!$updatedUserData) {
             respondError('Spin succeeded but failed to update display data.', 500, "Spin success for $userId but failed refetch.");
        }
        respond(['success' => true, 'prize' => $prize, 'user' => $updatedUserData]);

    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        respondError('Spin failed due to a server error. Please try again.', 500, "Spin PDOException for $userId: " . $e->getMessage() . " | Trace: " . $e->getTraceAsString());
    }
}

function handlePlaySlots(PDO $pdo, int $userId): void {
    // Get current state, check reset status
    $user = getUserData($pdo, $userId, true);
    if (!$user) {
        respondError('Failed to get user data.', 500, "Slot Play: Could not get user data for $userId.");
    }

    $tokenCost = 1;
    if (!isset($user['slot_tokens']) || $user['slot_tokens'] < $tokenCost) {
        respondError("Not enough slot tokens! Cost: $tokenCost", 400);
    }

    // --- Slot Logic (Server determines result) ---
    $slotSymbols = ['🍒', '🍋', '🍊', '🍉', '⭐', '🔔', '７'];
    $reels = [
        $slotSymbols[array_rand($slotSymbols)],
        $slotSymbols[array_rand($slotSymbols)],
        $slotSymbols[array_rand($slotSymbols)]
    ];

    $prize = 0;
    $win = false;
    // Define win conditions and prizes
    if ($reels[0] === $reels[1] && $reels[1] === $reels[2]) { // Triple match
        $win = true;
        switch ($reels[0]) {
            case '７': $prize = 500; break; case '⭐': $prize = 200; break;
            case '🔔': $prize = 100; break; case '🍉': $prize = 50; break;
            case '🍊': $prize = 25; break; case '🍋': $prize = 15; break;
            case '🍒': $prize = 10; break; default: $prize = 5;
        }
    } elseif ( ($reels[0] == '🍒' && $reels[1] == '🍒') || ($reels[1] == '🍒' && $reels[2] == '🍒') || ($reels[0] == '🍒' && $reels[2] == '🍒') ) { // Any two cherries
         $win = true; $prize = 5;
    } elseif ($reels[0] == '🍒') { // Single cherry in first reel
        $win = true; $prize = 2;
    }
    // Add more complex win lines if needed

    try {
        $pdo->beginTransaction();

        // Update user stats (check tokens >= cost within query)
        $sql = "UPDATE users SET points = points + :prize, slot_tokens = slot_tokens - :cost
                WHERE user_id = :id AND slot_tokens >= :cost_check";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':prize'      => $prize,
            ':cost'       => $tokenCost,
            ':id'         => $userId,
            ':cost_check' => $tokenCost
        ]);
        $rowsAffected = $stmt->rowCount();

        if ($rowsAffected === 0) {
            $pdo->rollBack();
            respondError('Could not play slots (maybe not enough tokens?). Please refresh.', 409);
        }

        // Log activity
        $logDesc = $win ? "Won $prize points from slots ({$reels[0]}{$reels[1]}{$reels[2]})." : "No win from slots ({$reels[0]}{$reels[1]}{$reels[2]}).";
        $pointsChange = $prize; // Log only points won
        $details = ['reels' => $reels];
        logActivity($pdo, $userId, $win ? 'slots_win' : 'slots_lose', $logDesc, $pointsChange, $details);

        $pdo->commit();

        // Get fresh user data AFTER successful transaction
        $updatedUserData = getUserData($pdo, $userId, false);
        if (!$updatedUserData) {
             respondError('Slot play succeeded but failed to update display data.', 500, "Slot play success for $userId but failed refetch.");
        }
        respond([
            'success' => true,
            'win'     => $win,
            'prize'   => $prize,
            'reels'   => $reels,
            'user'    => $updatedUserData
        ]);

    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        respondError('Slot play failed due to a server error. Please try again.', 500, "Slot Play PDOException for $userId: " . $e->getMessage() . " | Trace: " . $e->getTraceAsString());
    }
}

function handleScratch(PDO $pdo, int $userId): void {
    // Get current state, check reset status
    $user = getUserData($pdo, $userId, true);
    if (!$user) {
        respondError('Failed to get user data.', 500, "Scratch: Could not get user data for $userId.");
    }
    if ($user['scratch_cards_left'] <= 0) {
        respondError('No scratch cards left today!', 400);
    }

    // --- Scratch Logic (Server determines prize) ---
    $possiblePrizes = [0, 5, 10, 25, 50, 100]; // Weights can be added here if needed
    $prize = (int) $possiblePrizes[array_rand($possiblePrizes)];

    try {
        $pdo->beginTransaction();

        // Update user stats (check cards_left > 0 within query)
        $sql = "UPDATE users SET points = points + :prize, scratch_cards_left = scratch_cards_left - 1
                WHERE user_id = :id AND scratch_cards_left > 0";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':prize' => $prize, ':id' => $userId]);
        $rowsAffected = $stmt->rowCount();

        if ($rowsAffected === 0) {
            $pdo->rollBack();
            respondError('Could not scratch card (maybe no cards left?). Please refresh.', 409);
        }

        // Log activity
        $logDesc = $prize > 0 ? "Won $prize points from a scratch card." : "Received no prize from a scratch card.";
        logActivity($pdo, $userId, $prize > 0 ? 'scratch_win' : 'scratch_lose', $logDesc, $prize);

        $pdo->commit();

        // Get fresh user data AFTER successful transaction
        $updatedUserData = getUserData($pdo, $userId, false);
         if (!$updatedUserData) {
             respondError('Scratch succeeded but failed to update display data.', 500, "Scratch success for $userId but failed refetch.");
        }
        respond(['success' => true, 'prize' => $prize, 'user' => $updatedUserData]);

    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        respondError('Scratch failed due to a server error. Please try again.', 500, "Scratch PDOException for $userId: " . $e->getMessage() . " | Trace: " . $e->getTraceAsString());
    }
}

function handleClaimBonus(PDO $pdo, int $userId): void {
    // Get current state, DON'T check reset here (claim logic handles date check)
    $user = getUserData($pdo, $userId, false);
    if (!$user) {
        respondError('Failed to get user data.', 500, "ClaimBonus: Could not get user data for $userId.");
    }

    $today = date('Y-m-d'); // Get current date in YYYY-MM-DD format
    // Check if bonus was already claimed today
    if (isset($user['last_daily_bonus_claim']) && $user['last_daily_bonus_claim'] === $today) {
        respondError('Daily bonus already claimed today.', 409); // Conflict
    }

    $bonusAmount = 50; // Define the daily bonus amount

    try {
        $pdo->beginTransaction();

        // Update user points and claim date (ensure not already claimed today within query)
        $sql = "UPDATE users SET points = points + :bonus, last_daily_bonus_claim = :today
                WHERE user_id = :id AND (last_daily_bonus_claim != :today_check OR last_daily_bonus_claim IS NULL)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':bonus' => $bonusAmount,
            ':today' => $today,
            ':id' => $userId,
            ':today_check' => $today // Use parameter for check
        ]);
        $rowsAffected = $stmt->rowCount();

        if ($rowsAffected === 0) {
             $pdo->rollBack();
             respondError('Could not claim bonus (already claimed or user mismatch?). Please refresh.', 409);
        }

        // Log activity
        logActivity($pdo, $userId, 'daily_bonus', "Claimed $bonusAmount points daily bonus.", $bonusAmount);

        $pdo->commit();

        // Get fresh user data AFTER successful transaction
        $updatedUserData = getUserData($pdo, $userId, false);
        if (!$updatedUserData) {
             respondError('Bonus claim succeeded but failed to update display data.', 500, "Bonus claim success for $userId but failed refetch.");
        }
        respond(['success' => true, 'bonusAmount' => $bonusAmount, 'user' => $updatedUserData]);

    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        respondError('Failed to claim bonus due to a server error. Please try again.', 500, "Claim Bonus PDOException for $userId: " . $e->getMessage() . " | Trace: " . $e->getTraceAsString());
    }
}

function handleGetActivity(PDO $pdo, int $userId, array $data): void {
    // Sanitize pagination parameters
    $limit = isset($data['limit']) ? max(1, min(100, (int)$data['limit'])) : 50; // Limit fetch size
    $offset = isset($data['offset']) ? max(0, (int)$data['offset']) : 0;

    try {
        // Get paginated activity
        $stmt = $pdo->prepare("SELECT activity_type, description, points_change, details, timestamp
                               FROM activity_log
                               WHERE user_id = :id
                               ORDER BY timestamp DESC
                               LIMIT :limit OFFSET :offset");
        $stmt->bindParam(':id', $userId, PDO::PARAM_INT);
        $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindParam(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $activities = $stmt->fetchAll();

        // Format timestamps before sending
        foreach ($activities as &$logEntry) {
             try {
                 $logEntry['timestamp'] = isset($logEntry['timestamp']) ? (new DateTime($logEntry['timestamp']))->format(DateTime::ATOM) : null; // ISO 8601
                 // Attempt to decode JSON details if they exist
                 if (isset($logEntry['details']) && is_string($logEntry['details'])) {
                     $decodedDetails = json_decode($logEntry['details'], true);
                     // Only replace if JSON decoding was successful
                     if (json_last_error() === JSON_ERROR_NONE) {
                         $logEntry['details'] = $decodedDetails;
                     } // else keep original string if not valid JSON
                 }
             } catch (Exception $dateEx) {
                  error_log("Date formatting error in activity log for user $userId: " . $dateEx->getMessage());
                  $logEntry['timestamp'] = $logEntry['timestamp'] ?? null; // Keep original on error
             }
        }
        unset($logEntry); // Unset reference

        // Get total count for pagination (can be expensive on large tables)
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM activity_log WHERE user_id = :id");
        $countStmt->execute([':id' => $userId]);
        $totalCount = (int) $countStmt->fetchColumn();

        respond(['success' => true, 'activities' => $activities, 'total' => $totalCount]);

    } catch (PDOException $e) {
        respondError('Failed to retrieve activity history.', 500, "Get Activity PDOException for $userId: " . $e->getMessage() . " | Trace: " . $e->getTraceAsString());
    }
}

function handleRequestWithdrawal(PDO $pdo, int $userId, array $data): void {
    // Get current user data (don't need reset check here)
    $user = getUserData($pdo, $userId, false);
    if (!$user) {
        respondError('Failed to get user data.', 500, "Withdrawal: Could not get user data for $userId.");
    }

    // Get parameters from $data and validate
    $amount = isset($data['amount']) ? filter_var($data['amount'], FILTER_VALIDATE_INT) : null;
    $method = isset($data['method']) ? trim($data['method']) : null;
    $details = isset($data['details']) ? trim($data['details']) : null; // Raw details

    // --- Validation ---
    $minWithdrawal = 100; // Define minimum withdrawal
    $allowedMethods = ['paypal', 'bank', 'voucher']; // Define allowed methods

    if ($amount === null || $amount === false || $amount < $minWithdrawal) {
        respondError("Minimum withdrawal amount is $minWithdrawal points.");
    }
    if (!isset($user['points']) || $amount > $user['points']) {
        respondError('Insufficient points balance.');
    }
    if (empty($method) || !in_array($method, $allowedMethods)) {
        respondError('Invalid withdrawal method selected.');
    }
    if (empty($details) || strlen($details) > 500) { // Basic check
        respondError('Withdrawal details are required and cannot be too long.');
    }
    // Specific validation based on method
    if ($method === 'paypal') {
        if (!filter_var($details, FILTER_VALIDATE_EMAIL)) {
             respondError('Please provide a valid PayPal email address.');
        }
        // Sanitize email further if needed
        $details = filter_var($details, FILTER_SANITIZE_EMAIL);
    } else {
        // Basic sanitization for other methods (strip tags, etc.)
        // WARNING: Real bank details need MUCH more robust sanitization, validation, and secure storage (encryption).
        $details = filter_var($details, FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES);
    }

    // --- SIMULATION NOTE ---
    // Real app: Create 'pending' request, admin approves, then deduct points.
    // Demo: Deduct points immediately for simplicity.

    try {
        $pdo->beginTransaction();

        // 1. Deduct points (Check balance again within transaction)
        $updateSql = "UPDATE users SET points = points - :amount
                      WHERE user_id = :id AND points >= :amount_check";
        $updateStmt = $pdo->prepare($updateSql);
        $updateStmt->execute([
            ':amount' => $amount,
            ':id' => $userId,
            ':amount_check' => $amount // Check balance again
        ]);
        $rowsAffected = $updateStmt->rowCount();

        if ($rowsAffected === 0) {
             $pdo->rollBack();
             respondError('Could not process withdrawal (Insufficient balance or user mismatch?). Please refresh.', 409);
        }

        // 2. Insert withdrawal request with 'pending' status
        // IMPORTANT: Encrypt $details before storing in production!
        $insertSql = "INSERT INTO withdrawals (user_id, amount_points, method, details, status)
                      VALUES (:user_id, :amount, :method, :details, 'pending')";
        $insertStmt = $pdo->prepare($insertSql);
        $insertStmt->execute([
            ':user_id' => $userId,
            ':amount'  => $amount,
            ':method'  => $method,
            ':details' => $details // Store the sanitized (but unencrypted in this demo) details
        ]);
        $withdrawalId = $pdo->lastInsertId();

        // 3. Log activity
        $logDesc = "Requested withdrawal of $amount points via $method.";
        logActivity($pdo, $userId, 'redeem_request', $logDesc, -$amount, ['withdrawal_id' => $withdrawalId]);

        $pdo->commit();

        // Get fresh user data AFTER successful transaction
        $updatedUserData = getUserData($pdo, $userId, false);
        if (!$updatedUserData) {
             respondError('Withdrawal request submitted, but failed to update display data.', 500, "Withdrawal success for $userId but failed refetch.");
        }
        respond([
            'success' => true,
            'message' => "Withdrawal request for $amount points submitted successfully! (Status: Pending - Simulation: Points Deducted)",
            'user'    => $updatedUserData
        ]);

    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        respondError('Failed to submit withdrawal request due to a server error.', 500, "Withdrawal PDOException for $userId: " . $e->getMessage() . " | Trace: " . $e->getTraceAsString());
    }
}

?>