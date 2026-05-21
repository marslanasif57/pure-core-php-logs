<?php
/**
 * INTEGRATION EXAMPLE #1: Basic Integration
 * 
 * This shows how to integrate TelescopeLogger into your existing driver_schedule.php style file
 * with minimal changes.
 */

// ============================================================================
// STEP 1: Include TelescopeLogger at the very top
// ============================================================================
include_once('TelescopeLogger.php');
include_once('DatabaseUS.inc.php');
include_once('some_other_file.php');

// ============================================================================
// STEP 2: Initialize TelescopeLogger with your database connection
// ============================================================================
// If using MySQLi connection (recommended)
$db = new Database();    
$db->connect();

// Create Telescope logger instance
$telescope = new TelescopeLogger([
    'enabled' => true,                      // Set to false to disable logging
    'storage' => 'both',                    // 'database', 'file', or 'both'
    'database' => $db->getConnection(),     // Pass your mysqli connection
    'logPath' => __DIR__ . '/logs/api_telescope.jsonl',
    'sampleRate' => 1.0,                    // 1.0 = log 100%, 0.1 = log 10%
    'excludeActions' => ['ping', 'health'], // Skip logging these actions
    'sanitize' => true,                     // Sanitize passwords, tokens, etc.
    'maxLogAge' => 30,                      // Delete logs older than 30 days
]);

// Start capturing the request
$telescope->startRequest();

// ============================================================================
// STEP 3: Your existing API logic stays exactly the same
// ============================================================================
try {
    if (isset($_REQUEST['action']) && isset($_REQUEST['driverID'])) { 
        $action = $_REQUEST['action'];
        $data = null;
        
        switch ($action) {
            case 'getPendingSchedule_List':
                $data = getPendingSchedule_List($db);        
                break;
            case 'updateAcknowledge_status':
                $data = updateAcknowledge_status($db);
                break;
            // ... many more cases
            default:
                $data = ['status' => 'false', 'error' => 'Unknown action'];
                http_response_code(400);
                break;
        }
        
        // Set HTTP status code based on response (optional)
        if (isset($data['status']) && $data['status'] === 'false') {
            http_response_code(400);
        }
        
        echo json_encode($data);
    } else {
        http_response_code(400);
        echo json_encode(['status' => 'false', 'error' => 'parameters missing']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'false', 'error' => $e->getMessage()]);
} finally {
    // ========================================================================
    // STEP 4: End request capture (MUST be in finally block)
    // ========================================================================
    $db->close();
    
    // Capture HTTP status code
    $httpStatus = http_response_code();
    $telescope->endRequest($httpStatus);
}

// ============================================================================
// EXAMPLE FUNCTIONS (existing code from your app)
// ============================================================================

function getPendingSchedule_List($db) {
    $query = "SELECT * FROM schedules WHERE status = 'pending' LIMIT 100";
    $result = $db->query($query);
    
    $schedules = [];
    while ($row = $result->fetch_assoc()) {
        $schedules[] = $row;
    }
    
    return [
        'status' => 'true',
        'data' => $schedules,
        'count' => count($schedules)
    ];
}

function updateAcknowledge_status($db) {
    $scheduleId = $_REQUEST['scheduleID'] ?? null;
    
    if (!$scheduleId) {
        return ['status' => 'false', 'error' => 'scheduleID is required'];
    }
    
    $query = "UPDATE schedules SET acknowledged = 1, acknowledged_at = NOW() WHERE id = ?";
    $stmt = $db->prepare($query);
    $stmt->bind_param('i', $scheduleId);
    
    if ($stmt->execute()) {
        return ['status' => 'true', 'message' => 'Schedule acknowledged'];
    }
    
    return ['status' => 'false', 'error' => 'Failed to update schedule'];
}
