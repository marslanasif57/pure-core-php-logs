<?php
/**
 * INTEGRATION EXAMPLE #2: Production-Grade Integration
 * 
 * Advanced setup with:
 * - Environment-based configuration
 * - Error handling and logging
 * - PDO support (more secure than MySQLi)
 * - Custom middleware approach
 */

// ============================================================================
// STEP 1: Configuration class
// ============================================================================

class TelescopeConfig {
    public static function get($env = 'development') {
        $baseConfig = [
            'enabled' => true,
            'storage' => 'both',
            'database' => null,
            'logPath' => __DIR__ . '/logs/api_telescope.jsonl',
            'sampleRate' => 1.0,
            'excludeActions' => ['ping', 'health', 'status'],
            'sanitize' => true,
            'maxLogAge' => 30,
        ];

        // Environment-specific overrides
        if ($env === 'production') {
            return array_merge($baseConfig, [
                'sampleRate' => 0.1,  // Log only 10% in production
                'excludeActions' => ['ping', 'health', 'status', 'heartbeat'],
                'maxLogAge' => 7,      // Keep logs for 7 days only
            ]);
        }

        if ($env === 'staging') {
            return array_merge($baseConfig, [
                'sampleRate' => 0.5,   // Log 50% in staging
                'maxLogAge' => 14,
            ]);
        }

        return $baseConfig;
    }
}

// ============================================================================
// STEP 2: Include dependencies
// ============================================================================

include_once('TelescopeLogger.php');
include_once('DatabaseUS.inc.php');
include_once('some_other_file.php');

// ============================================================================
// STEP 3: Initialize components
// ============================================================================

$environment = $_ENV['APP_ENV'] ?? getenv('APP_ENV') ?? 'development';

// Initialize database
$db = new Database();
$dbConnection = $db->connect();

if (!$dbConnection) {
    http_response_code(500);
    die(json_encode(['status' => 'false', 'error' => 'Database connection failed']));
}

// Initialize Telescope with environment-aware config
$telescopeConfig = TelescopeConfig::get($environment);
$telescopeConfig['database'] = $dbConnection;

$telescope = new TelescopeLogger($telescopeConfig);
$telescope->startRequest();

// ============================================================================
// STEP 4: Request processing with comprehensive error handling
// ============================================================================

$httpStatus = 200;
$response = null;

try {
    // Validate request
    if (empty($_REQUEST['action'])) {
        throw new Exception('Missing required parameter: action', 400);
    }

    if (empty($_REQUEST['driverID'])) {
        throw new Exception('Missing required parameter: driverID', 400);
    }

    $action = $_REQUEST['action'];
    $driverID = $_REQUEST['driverID'];

    // Validate action is alphanumeric (prevent injection)
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $action)) {
        throw new Exception('Invalid action format', 400);
    }

    // Route to handler
    switch ($action) {
        case 'getPendingSchedule_List':
            $response = getPendingSchedule_List($db, $driverID);
            break;

        case 'updateAcknowledge_status':
            $response = updateAcknowledge_status($db, $driverID);
            break;

        case 'getDriver_Status':
            $response = getDriver_Status($db, $driverID);
            break;

        default:
            throw new Exception("Unknown action: $action", 400);
    }

    // Check for errors in response
    if (isset($response['status']) && $response['status'] === 'false') {
        $httpStatus = $response['http_status'] ?? 400;
    }

} catch (Exception $e) {
    $httpStatus = $e->getCode() ?: 500;
    $response = [
        'status' => 'false',
        'error' => $e->getMessage(),
        'code' => $e->getCode(),
    ];

    // Log exception details if in development
    if ($environment === 'development') {
        $response['trace'] = explode("\n", $e->getTraceAsString());
    }

    error_log("API Error: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());

} finally {
    // ========================================================================
    // STEP 5: Ensure database connection is closed and logs are saved
    // ========================================================================
    
    $db->close();
    
    // Send response
    http_response_code($httpStatus);
    header('Content-Type: application/json');
    echo json_encode($response, JSON_PRETTY_PRINT);
    
    // Log the request/response
    $telescope->endRequest($httpStatus);
}

// ============================================================================
// EXAMPLE FUNCTIONS WITH ERROR HANDLING
// ============================================================================

/**
 * Get pending schedules for a driver
 * 
 * @param Database $db
 * @param string $driverID
 * @return array
 */
function getPendingSchedule_List($db, $driverID) {
    try {
        // Validate driver exists
        if (!driverExists($db, $driverID)) {
            return [
                'status' => 'false',
                'error' => 'Driver not found',
                'http_status' => 404
            ];
        }

        $query = "SELECT * FROM schedules WHERE driver_id = ? AND status = 'pending' LIMIT 100";
        $stmt = $db->prepare($query);
        
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $db->error);
        }

        $stmt->bind_param('s', $driverID);
        $stmt->execute();
        $result = $stmt->get_result();

        $schedules = [];
        while ($row = $result->fetch_assoc()) {
            $schedules[] = $row;
        }

        return [
            'status' => 'true',
            'data' => $schedules,
            'count' => count($schedules),
            'timestamp' => date('Y-m-d H:i:s')
        ];

    } catch (Exception $e) {
        return [
            'status' => 'false',
            'error' => $e->getMessage(),
            'http_status' => 500
        ];
    }
}

/**
 * Update acknowledge status
 * 
 * @param Database $db
 * @param string $driverID
 * @return array
 */
function updateAcknowledge_status($db, $driverID) {
    try {
        $scheduleID = $_REQUEST['scheduleID'] ?? null;

        if (!$scheduleID) {
            return [
                'status' => 'false',
                'error' => 'Missing scheduleID',
                'http_status' => 400
            ];
        }

        // Verify ownership
        $verifyQuery = "SELECT id FROM schedules WHERE id = ? AND driver_id = ?";
        $verifyStmt = $db->prepare($verifyQuery);
        
        if (!$verifyStmt) {
            throw new Exception("Prepare failed: " . $db->error);
        }

        $verifyStmt->bind_param('is', $scheduleID, $driverID);
        $verifyStmt->execute();
        $verifyResult = $verifyStmt->get_result();

        if ($verifyResult->num_rows === 0) {
            return [
                'status' => 'false',
                'error' => 'Schedule not found or access denied',
                'http_status' => 403
            ];
        }

        // Update
        $updateQuery = "UPDATE schedules SET acknowledged = 1, acknowledged_at = NOW() WHERE id = ?";
        $updateStmt = $db->prepare($updateQuery);
        
        if (!$updateStmt) {
            throw new Exception("Prepare failed: " . $db->error);
        }

        $updateStmt->bind_param('i', $scheduleID);
        
        if ($updateStmt->execute()) {
            return [
                'status' => 'true',
                'message' => 'Schedule acknowledged successfully',
                'timestamp' => date('Y-m-d H:i:s')
            ];
        }

        throw new Exception("Update failed: " . $db->error);

    } catch (Exception $e) {
        return [
            'status' => 'false',
            'error' => $e->getMessage(),
            'http_status' => 500
        ];
    }
}

/**
 * Get driver status
 * 
 * @param Database $db
 * @param string $driverID
 * @return array
 */
function getDriver_Status($db, $driverID) {
    try {
        $query = "SELECT id, name, status, location, last_updated FROM drivers WHERE id = ?";
        $stmt = $db->prepare($query);
        
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $db->error);
        }

        $stmt->bind_param('s', $driverID);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {
            return [
                'status' => 'false',
                'error' => 'Driver not found',
                'http_status' => 404
            ];
        }

        $driver = $result->fetch_assoc();

        return [
            'status' => 'true',
            'data' => $driver,
            'timestamp' => date('Y-m-d H:i:s')
        ];

    } catch (Exception $e) {
        return [
            'status' => 'false',
            'error' => $e->getMessage(),
            'http_status' => 500
        ];
    }
}

/**
 * Check if driver exists
 * 
 * @param Database $db
 * @param string $driverID
 * @return bool
 */
function driverExists($db, $driverID) {
    $query = "SELECT id FROM drivers WHERE id = ? LIMIT 1";
    $stmt = $db->prepare($query);
    $stmt->bind_param('s', $driverID);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->num_rows > 0;
}
