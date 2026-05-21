<?php
/**
 * INTEGRATION EXAMPLE #3: MySQLi vs PDO Comparison
 * 
 * Shows how to use TelescopeLogger with different database drivers
 */

// ============================================================================
// OPTION 1: MySQLi Integration (Procedural)
// ============================================================================

echo "=== MySQLi Integration (Procedural) ===";

include_once('TelescopeLogger.php');

// Connect using MySQLi
$db = new mysqli('localhost', 'user', 'password', 'database');
if ($db->connect_error) {
    die('MySQLi Connection failed: ' . $db->connect_error);
}
$db->set_charset("utf8mb4");

// Initialize Telescope
$telescope = new TelescopeLogger([
    'database' => $db,  // Pass MySQLi connection directly
    'enabled' => true,
    'storage' => 'both',
]);

$telescope->startRequest();

try {
    // Your API logic here
    $query = "SELECT * FROM users LIMIT 10";
    $result = $db->query($query);
    $users = $result->fetch_all(MYSQLI_ASSOC);
    
    echo json_encode(['status' => 'true', 'data' => $users]);
} finally {
    $db->close();
    $telescope->endRequest(http_response_code());
}

// ============================================================================
// OPTION 2: MySQLi Integration (OOP)
// ============================================================================

echo "=== MySQLi Integration (OOP) ===";

include_once('TelescopeLogger.php');

// Connect using MySQLi OOP
$db = new mysqli('localhost', 'user', 'password', 'database');
if ($db->connect_error) {
    die('MySQLi Connection failed: ' . $db->connect_error);
}
$db->set_charset("utf8mb4");

// Initialize Telescope with MySQLi OOP object
$telescope = new TelescopeLogger([
    'database' => $db,
    'enabled' => true,
]);

$telescope->startRequest();

try {
    // Your API logic with prepared statements
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $id = 1;
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    
    echo json_encode(['status' => 'true', 'data' => $user]);
} finally {
    $db->close();
    $telescope->endRequest(http_response_code());
}

// ============================================================================
// OPTION 3: PDO Integration
// ============================================================================

echo "=== PDO Integration ===";

include_once('TelescopeLogger.php');

// Connect using PDO
try {
    $db = new PDO(
        'mysql:host=localhost;dbname=database;charset=utf8mb4',
        'user',
        'password',
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    die('PDO Connection failed: ' . $e->getMessage());
}

// Initialize Telescope with PDO connection
$telescope = new TelescopeLogger([
    'database' => $db,
    'enabled' => true,
    'storage' => 'both',
]);

$telescope->startRequest();

try {
    // Your API logic with PDO
    $stmt = $db->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([1]);
    $user = $stmt->fetch();
    
    echo json_encode(['status' => 'true', 'data' => $user]);
} finally {
    $db = null; // PDO closes automatically
    $telescope->endRequest(http_response_code());
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['status' => 'false', 'error' => $e->getMessage()]);
    $telescope->endRequest(500);
}

// ============================================================================
// OPTION 4: With Connection Pool / Custom Database Class
// ============================================================================

echo "=== Custom Database Class Integration ===";

include_once('TelescopeLogger.php');

// Your existing database class
class Database {
    private $connection;
    
    public function connect() {
        $this->connection = new mysqli('localhost', 'user', 'password', 'database');
        if ($this->connection->connect_error) {
            throw new Exception('Connection failed: ' . $this->connection->connect_error);
        }
        $this->connection->set_charset("utf8mb4");
        return $this->connection;
    }
    
    // Get the raw connection for Telescope
    public function getConnection() {
        return $this->connection;
    }
    
    public function query($sql) {
        return $this->connection->query($sql);
    }
    
    public function close() {
        if ($this->connection) {
            $this->connection->close();
        }
    }
}

// Usage
$db = new Database();
$db->connect();

// Initialize Telescope with your custom class
$telescope = new TelescopeLogger([
    'database' => $db->getConnection(),
    'enabled' => true,
]);

$telescope->startRequest();

try {
    // Your API logic
    $result = $db->query("SELECT * FROM users LIMIT 10");
    $users = $result->fetch_all(MYSQLI_ASSOC);
    
    echo json_encode(['status' => 'true', 'data' => $users]);
} finally {
    $db->close();
    $telescope->endRequest(http_response_code());
}

// ============================================================================
// ERROR HANDLING PATTERNS
// ============================================================================

echo "=== Error Handling Patterns ===";

// Pattern 1: Try-Catch with Telescope
try {
    if (empty($_REQUEST['id'])) {
        throw new Exception('ID is required', 400);
    }
    
    // Database operations
    $data = fetchUser($_REQUEST['id']);
    
    http_response_code(200);
    echo json_encode(['status' => 'true', 'data' => $data]);
    
} catch (Exception $e) {
    http_response_code($e->getCode() ?: 500);
    echo json_encode([
        'status' => 'false',
        'error' => $e->getMessage(),
        'code' => $e->getCode()
    ]);
} finally {
    // ALWAYS close connection and end logging
    if (isset($db)) {
        $db->close();
    }
    if (isset($telescope)) {
        $telescope->endRequest(http_response_code());
    }
}
