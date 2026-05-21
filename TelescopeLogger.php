<?php
/**
 * TelescopeLogger - Telescope-like Debugging & Logging System
 * 
 * A pure PHP logging system for core PHP REST APIs inspired by Laravel Telescope.
 * Captures requests, responses, execution time, and more with minimal integration overhead.
 * 
 * @author Your Name
 * @version 1.0.0
 */

class TelescopeLogger
{
    private $config = [];
    private $requestId;
    private $requestStartTime;
    private $requestData = [];
    private $db = null;
    private $logFilePath;
    private $sensitiveFields = [
        'password', 'pwd', 'passwd',
        'token', 'api_key', 'apikey', 'secret', 'api_secret',
        'authorization', 'auth', 'bearer',
        'credit_card', 'card_number', 'cvv', 'ssn',
        'email', 'phone'
    ];

    /**
     * Initialize TelescopeLogger with configuration
     * 
     * @param array $config Configuration array
     * - enabled: (bool) Enable/disable logging
     * - storage: (string) 'database', 'file', or 'both'
     * - database: (object) PDO or mysqli connection
     * - logPath: (string) Path for JSON lines file fallback
     * - sampleRate: (float) 0.0-1.0, fraction of requests to log (for production)
     * - excludeActions: (array) Actions to skip logging
     * - sanitize: (bool) Sanitize sensitive fields
     */
    public function __construct(array $config = [])
    {
        // Default configuration
        $defaultConfig = [
            'enabled' => true,
            'storage' => 'both',
            'database' => null,
            'logPath' => __DIR__ . '/logs/api_telescope.jsonl',
            'sampleRate' => 1.0, // Log 100% in development, reduce in production
            'excludeActions' => [],
            'sanitize' => true,
            'maxLogAge' => 30, // days
        ];

        $this->config = array_merge($defaultConfig, $config);
        $this->db = $this->config['database'];
        $this->logFilePath = $this->config['logPath'];

        // Create logs directory if it doesn't exist
        $this->ensureLogsDirectory();

        // Initialize request tracking
        $this->requestId = $this->generateUuid();
        $this->requestStartTime = microtime(true);
    }

    /**
     * Start capturing the API request
     * Call this at the very beginning of your script
     */
    public function startRequest(): void
    {
        if (!$this->config['enabled']) {
            return;
        }

        // Check sample rate
        if (rand(1, 100) / 100 > $this->config['sampleRate']) {
            return;
        }

        // Start output buffering to capture response
        ob_start();

        // Capture all request data
        $this->requestData = [
            'uuid' => $this->requestId,
            'timestamp' => date('Y-m-d H:i:s'),
            'method' => $_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN',
            'url' => $this->getFullUrl(),
            'action' => $_REQUEST['action'] ?? null,
            'driver_id' => $_REQUEST['driverID'] ?? null,
            'get_params' => $_GET,
            'post_params' => $_POST,
            'request_params' => $_REQUEST,
            'raw_input' => $this->getRawInput(),
            'headers' => $this->getAllHeaders(),
            'ip_address' => $this->getClientIp(),
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown',
            'query_string' => $_SERVER['QUERY_STRING'] ?? '',
        ];

        // Sanitize if enabled
        if ($this->config['sanitize']) {
            $this->requestData = $this->sanitizeData($this->requestData);
        }
    }

    /**
     * End request capture and log everything
     * Call this at the very end of your script (in finally block or before exit)
     * 
     * @param int $httpStatus HTTP status code
     * @param string|null $responseBody Response body (if already captured)
     */
    public function endRequest(int $httpStatus = 200, ?string $responseBody = null): void
    {
        if (!$this->config['enabled']) {
            return;
        }

        // Check sample rate again
        if (rand(1, 100) / 100 > $this->config['sampleRate']) {
            return;
        }

        // Skip excluded actions
        if ($this->isActionExcluded($this->requestData['action'] ?? null)) {
            ob_end_clean();
            return;
        }

        // Get output buffer contents as response
        $response = ob_get_clean();
        
        if ($responseBody !== null) {
            $response = $responseBody;
        }

        // Calculate execution time
        $executionTime = round((microtime(true) - $this->requestStartTime) * 1000, 2);

        // Compile full log entry
        $logEntry = [
            'uuid' => $this->requestData['uuid'],
            'timestamp' => $this->requestData['timestamp'],
            'method' => $this->requestData['method'],
            'url' => $this->requestData['url'],
            'action' => $this->requestData['action'],
            'driver_id' => $this->requestData['driver_id'],
            'get_params' => $this->requestData['get_params'],
            'post_params' => $this->requestData['post_params'],
            'request_params' => $this->requestData['request_params'],
            'raw_input' => $this->requestData['raw_input'],
            'headers' => $this->requestData['headers'],
            'ip_address' => $this->requestData['ip_address'],
            'user_agent' => $this->requestData['user_agent'],
            'query_string' => $this->requestData['query_string'],
            'http_status' => $httpStatus,
            'response_body' => $response,
            'response_headers' => headers_list(),
            'execution_time_ms' => $executionTime,
            'memory_usage_bytes' => memory_get_usage(true),
            'peak_memory_usage_bytes' => memory_get_peak_usage(true),
        ];

        // Store in database
        if (in_array($this->config['storage'], ['database', 'both'])) {
            $this->saveToDatabase($logEntry);
        }

        // Store in file
        if (in_array($this->config['storage'], ['file', 'both'])) {
            $this->saveToFile($logEntry);
        }

        // Output the response that was buffered
        echo $response;
    }

    /**
     * Save log entry to MySQL database
     */
    private function saveToDatabase(array $logEntry): void
    {
        if ($this->db === null) {
            return;
        }

        try {
            // Check database connection type (PDO or mysqli)
            if ($this->db instanceof \PDO) {
                $this->saveToDatabasePDO($logEntry);
            } elseif ($this->db instanceof \mysqli) {
                $this->saveToDatabaseMysqli($logEntry);
            }
        } catch (\Exception $e) {
            error_log("TelescopeLogger: Failed to save to database: " . $e->getMessage());
        }
    }

    /**
     * Save using PDO
     */
    private function saveToDatabasePDO(array $logEntry): void
    {
        $sql = "INSERT INTO api_telescope_logs (
            uuid, timestamp, method, url, action, driver_id,
            get_params, post_params, request_params, raw_input,
            headers, ip_address, user_agent, query_string,
            http_status, response_body, response_headers,
            execution_time_ms, memory_usage_bytes, peak_memory_usage_bytes
        ) VALUES (
            :uuid, :timestamp, :method, :url, :action, :driver_id,
            :get_params, :post_params, :request_params, :raw_input,
            :headers, :ip_address, :user_agent, :query_string,
            :http_status, :response_body, :response_headers,
            :execution_time_ms, :memory_usage_bytes, :peak_memory_usage_bytes
        )";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':uuid' => $logEntry['uuid'],
            ':timestamp' => $logEntry['timestamp'],
            ':method' => $logEntry['method'],
            ':url' => $logEntry['url'],
            ':action' => $logEntry['action'],
            ':driver_id' => $logEntry['driver_id'],
            ':get_params' => json_encode($logEntry['get_params']),
            ':post_params' => json_encode($logEntry['post_params']),
            ':request_params' => json_encode($logEntry['request_params']),
            ':raw_input' => $logEntry['raw_input'],
            ':headers' => json_encode($logEntry['headers']),
            ':ip_address' => $logEntry['ip_address'],
            ':user_agent' => substr($logEntry['user_agent'], 0, 500),
            ':query_string' => $logEntry['query_string'],
            ':http_status' => $logEntry['http_status'],
            ':response_body' => substr($logEntry['response_body'], 0, 65535),
            ':response_headers' => json_encode($logEntry['response_headers']),
            ':execution_time_ms' => $logEntry['execution_time_ms'],
            ':memory_usage_bytes' => $logEntry['memory_usage_bytes'],
            ':peak_memory_usage_bytes' => $logEntry['peak_memory_usage_bytes'],
        ]);
    }

    /**
     * Save using mysqli
     */
    private function saveToDatabaseMysqli(array $logEntry): void
    {
        $sql = "INSERT INTO api_telescope_logs (
            uuid, timestamp, method, url, action, driver_id,
            get_params, post_params, request_params, raw_input,
            headers, ip_address, user_agent, query_string,
            http_status, response_body, response_headers,
            execution_time_ms, memory_usage_bytes, peak_memory_usage_bytes
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $stmt = $this->db->prepare($sql);
        $stmt->bind_param(
            'sssssissssssssissssi',
            $logEntry['uuid'],
            $logEntry['timestamp'],
            $logEntry['method'],
            $logEntry['url'],
            $logEntry['action'],
            $logEntry['driver_id'],
            json_encode($logEntry['get_params']),
            json_encode($logEntry['post_params']),
            json_encode($logEntry['request_params']),
            $logEntry['raw_input'],
            json_encode($logEntry['headers']),
            $logEntry['ip_address'],
            substr($logEntry['user_agent'], 0, 500),
            $logEntry['query_string'],
            $logEntry['http_status'],
            substr($logEntry['response_body'], 0, 65535),
            json_encode($logEntry['response_headers']),
            $logEntry['execution_time_ms'],
            $logEntry['memory_usage_bytes'],
            $logEntry['peak_memory_usage_bytes']
        );
        $stmt->execute();
    }

    /**
     * Save log entry to JSON Lines file
     */
    private function saveToFile(array $logEntry): void
    {
        try {
            $line = json_encode($logEntry) . "\n";
            file_put_contents($this->logFilePath, $line, FILE_APPEND | LOCK_EX);
        } catch (\Exception $e) {
            error_log("TelescopeLogger: Failed to save to file: " . $e->getMessage());
        }
    }

    /**
     * Sanitize sensitive data from logs
     */
    private function sanitizeData(array $data): array
    {
        // Sanitize GET params
        if (!empty($data['get_params'])) {
            $data['get_params'] = $this->sanitizeArray($data['get_params']);
        }

        // Sanitize POST params
        if (!empty($data['post_params'])) {
            $data['post_params'] = $this->sanitizeArray($data['post_params']);
        }

        // Sanitize REQUEST params
        if (!empty($data['request_params'])) {
            $data['request_params'] = $this->sanitizeArray($data['request_params']);
        }

        // Sanitize headers
        if (!empty($data['headers'])) {
            $data['headers'] = $this->sanitizeArray($data['headers']);
        }

        // Sanitize raw input
        if (!empty($data['raw_input'])) {
            $decoded = json_decode($data['raw_input'], true);
            if (is_array($decoded)) {
                $decoded = $this->sanitizeArray($decoded);
                $data['raw_input'] = json_encode($decoded);
            }
        }

        return $data;
    }

    /**
     * Recursively sanitize array values
     */
    private function sanitizeArray(array $array): array
    {
        foreach ($array as $key => &$value) {
            if (is_array($value)) {
                $value = $this->sanitizeArray($value);
            } elseif (is_string($value) && $this->isSensitiveField($key)) {
                $value = '***REDACTED***';
            }
        }
        return $array;
    }

    /**
     * Check if a field name is sensitive
     */
    private function isSensitiveField(string $fieldName): bool
    {
        $fieldLower = strtolower($fieldName);
        foreach ($this->sensitiveFields as $sensitive) {
            if (stripos($fieldLower, $sensitive) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Get client IP address
     */
    private function getClientIp(): string
    {
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            return $_SERVER['HTTP_CLIENT_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            return trim($ips[0]);
        } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
            return $_SERVER['REMOTE_ADDR'];
        }
        return 'Unknown';
    }

    /**
     * Get full URL
     */
    private function getFullUrl(): string
    {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $path = $_SERVER['REQUEST_URI'] ?? '';
        return $protocol . '://' . $host . $path;
    }

    /**
     * Get all request headers
     */
    private function getAllHeaders(): array
    {
        $headers = [];
        
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
        } else {
            // Fallback for servers where getallheaders() is not available
            foreach ($_SERVER as $name => $value) {
                if (substr($name, 0, 5) === 'HTTP_') {
                    $header = str_replace(' ', '-', ucwords(str_replace('_', ' ', substr($name, 5))));
                    $headers[$header] = $value;
                }
            }
        }

        return $headers;
    }

    /**
     * Get raw request body
     */
    private function getRawInput(): string
    {
        $input = file_get_contents('php://input');
        return $input ?: '';
    }

    /**
     * Generate UUID v4
     */
    private function generateUuid(): string
    {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );
    }

    /**
     * Check if action should be excluded from logging
     */
    private function isActionExcluded(?string $action): bool
    {
        return $action && in_array($action, $this->config['excludeActions']);
    }

    /**
     * Ensure logs directory exists
     */
    private function ensureLogsDirectory(): void
    {
        $dir = dirname($this->logFilePath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }

    /**
     * Get request ID (useful for debugging)
     */
    public function getRequestId(): string
    {
        return $this->requestId;
    }

    /**
     * Manually log a message or data
     */
    public function log(string $message, array $data = []): void
    {
        if (!$this->config['enabled']) {
            return;
        }

        $logEntry = [
            'uuid' => $this->generateUuid(),
            'timestamp' => date('Y-m-d H:i:s'),
            'type' => 'manual',
            'message' => $message,
            'data' => $data,
        ];

        if (in_array($this->config['storage'], ['file', 'both'])) {
            $this->saveToFile($logEntry);
        }
    }
}
