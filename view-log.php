<?php
/**
 * Telescope Detailed Log View
 * 
 * View complete request/response details side by side
 * 
 * @usage Access via: view-log.php?uuid=<request-uuid>
 */

// Configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'your_database_name');

// Get UUID from query parameter
$uuid = $_GET['uuid'] ?? '';

if (empty($uuid)) {
    die('Invalid request UUID');
}

// Initialize database
$db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($db->connect_error) {
    die("Connection failed: " . $db->connect_error);
}
$db->set_charset("utf8mb4");

// Fetch log entry
$stmt = $db->prepare("SELECT * FROM api_telescope_logs WHERE uuid = ?");
$stmt->bind_param('s', $uuid);
$stmt->execute();
$result = $stmt->get_result();
$log = $result->fetch_assoc();

if (!$log) {
    die('Log entry not found');
}

// Parse JSON fields
$getParams = json_decode($log['get_params'], true) ?? [];
$postParams = json_decode($log['post_params'], true) ?? [];
$requestParams = json_decode($log['request_params'], true) ?? [];
$headers = json_decode($log['headers'], true) ?? [];
$responseHeaders = json_decode($log['response_headers'], true) ?? [];
$rawInput = $log['raw_input'];

// Try to pretty-print JSON responses
$responseBody = $log['response_body'];
$isJsonResponse = false;
$jsonResponse = null;

if (!empty($responseBody)) {
    $decoded = json_decode($responseBody, true);
    if (json_last_error() === JSON_ERROR_NONE) {
        $isJsonResponse = true;
        $jsonResponse = $decoded;
    }
}

// Helper function to format bytes
function formatBytes($bytes) {
    $units = ['B', 'KB', 'MB', 'GB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= (1 << (10 * $pow));
    return round($bytes, 2) . ' ' . $units[$pow];
}

// Helper function to get status color
function getStatusClass($status) {
    if ($status >= 200 && $status < 300) return 'success';
    if ($status >= 300 && $status < 400) return 'info';
    if ($status >= 400 && $status < 500) return 'warning';
    return 'danger';
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log Details - API Telescope</title>
    
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Highlight.js for code syntax highlighting -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/highlight.js/11.9.0/styles/atom-one-dark.min.css">
    
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    
    <style>
        :root {
            --primary: #667eea;
            --success: #48bb78;
            --warning: #ed8936;
            --danger: #f56565;
            --info: #4299e1;
        }

        body {
            background: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .navbar {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .navbar-brand {
            font-weight: 700;
            color: white !important;
        }

        .container-main {
            margin-top: 30px;
            margin-bottom: 30px;
        }

        .breadcrumb {
            background: white;
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        }

        .card {
            border: none;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            margin-bottom: 20px;
        }

        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 8px 8px 0 0;
            padding: 15px 20px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .card-body {
            padding: 20px;
        }

        .detail-row {
            display: flex;
            padding: 12px 0;
            border-bottom: 1px solid #e0e0e0;
            gap: 15px;
        }

        .detail-row:last-child {
            border-bottom: none;
        }

        .detail-label {
            font-weight: 600;
            color: #333;
            min-width: 150px;
            flex-shrink: 0;
        }

        .detail-value {
            color: #666;
            flex: 1;
            word-break: break-all;
        }

        .badge-status {
            padding: 8px 16px;
            border-radius: 6px;
            font-weight: 600;
            font-size: 1rem;
            display: inline-block;
        }

        .badge-status.success { background: #c6f6d5; color: #22543d; }
        .badge-status.warning { background: #feebc8; color: #7c2d12; }
        .badge-status.danger { background: #fed7d7; color: #742a2a; }
        .badge-status.info { background: #bee3f8; color: #2c5282; }

        .method-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 4px;
            font-weight: 600;
            font-size: 0.9rem;
        }

        .method-get { background: #e3f2fd; color: #1976d2; }
        .method-post { background: #f3e5f5; color: #7b1fa2; }
        .method-put { background: #fce4ec; color: #c2185b; }
        .method-delete { background: #ffebee; color: #d32f2f; }
        .method-patch { background: #f1f8e9; color: #689f38; }

        .table-params {
            margin-bottom: 0;
        }

        .table-params thead th {
            background: #f8f9fa;
            border-top: none;
            border-bottom: 2px solid #e0e0e0;
            font-weight: 600;
            padding: 12px;
        }

        .table-params tbody td {
            padding: 10px 12px;
            vertical-align: top;
            border-color: #e0e0e0;
        }

        .table-params tbody tr:hover {
            background: #f9f9f9;
        }

        .param-key {
            font-weight: 600;
            color: #667eea;
            font-family: 'Courier New', monospace;
        }

        .param-value {
            font-family: 'Courier New', monospace;
            color: #333;
            word-break: break-all;
        }

        .param-value.redacted {
            color: #e74c3c;
            font-style: italic;
        }

        .json-viewer {
            background: #1e1e1e;
            color: #d4d4d4;
            padding: 15px;
            border-radius: 6px;
            font-family: 'Courier New', monospace;
            font-size: 0.9rem;
            overflow-x: auto;
            line-height: 1.5;
        }

        .code-line {
            display: block;
            padding: 2px 0;
        }

        .code-key { color: #9cdcfe; }
        .code-string { color: #ce9178; }
        .code-number { color: #b5cea8; }
        .code-boolean { color: #569cd6; }
        .code-null { color: #569cd6; }

        .header-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }

        .header-item {
            padding: 12px;
            background: #f8f9fa;
            border-radius: 6px;
            border-left: 4px solid var(--primary);
        }

        .header-name {
            font-weight: 600;
            color: #333;
            font-size: 0.9rem;
            margin-bottom: 5px;
        }

        .header-value {
            color: #666;
            font-size: 0.85rem;
            word-break: break-all;
        }

        .metric-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }

        .metric-card {
            background: white;
            padding: 15px;
            border-radius: 8px;
            border: 1px solid #e0e0e0;
        }

        .metric-label {
            font-size: 0.85rem;
            color: #999;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 5px;
        }

        .metric-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary);
        }

        .tabs-custom {
            margin-bottom: 20px;
        }

        .nav-tabs .nav-link {
            color: #666;
            border: none;
            border-bottom: 3px solid transparent;
            font-weight: 500;
            padding: 15px 20px;
            transition: all 0.3s ease;
        }

        .nav-tabs .nav-link:hover {
            color: var(--primary);
            border-color: var(--primary);
        }

        .nav-tabs .nav-link.active {
            color: var(--primary);
            background: none;
            border-color: var(--primary);
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #999;
        }

        .empty-state i {
            font-size: 2.5rem;
            margin-bottom: 10px;
            opacity: 0.5;
        }

        .btn-back {
            background: var(--primary);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 6px;
            text-decoration: none;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
        }

        .btn-back:hover {
            background: #5568d3;
            color: white;
            text-decoration: none;
        }

        .copy-btn {
            position: absolute;
            right: 10px;
            top: 10px;
            background: rgba(255, 255, 255, 0.2);
            color: white;
            border: none;
            padding: 8px 12px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.9rem;
        }

        .copy-btn:hover {
            background: rgba(255, 255, 255, 0.3);
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-dark">
        <div class="container-fluid">
            <span class="navbar-brand">
                <i class="fas fa-telescope"></i> API Telescope - Request Details
            </span>
        </div>
    </nav>

    <div class="container-fluid container-main">
        <!-- Breadcrumb -->
        <div class="breadcrumb">
            <a href="telescope.php" class="btn btn-back">
                <i class="fas fa-arrow-left"></i> Back to Logs
            </a>
        </div>

        <!-- Request Summary -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-info-circle"></i> Request Summary
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <div class="detail-label">Request UUID</div>
                    <div class="detail-value">
                        <code><?php echo htmlspecialchars($log['uuid']); ?></code>
                    </div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Timestamp</div>
                    <div class="detail-value"><?php echo date('F d, Y H:i:s', strtotime($log['timestamp'])); ?></div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Method</div>
                    <div class="detail-value">
                        <span class="method-badge method-<?php echo strtolower($log['method']); ?>">
                            <?php echo htmlspecialchars($log['method']); ?>
                        </span>
                    </div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">URL</div>
                    <div class="detail-value">
                        <code><?php echo htmlspecialchars($log['url']); ?></code>
                    </div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Action</div>
                    <div class="detail-value"><?php echo htmlspecialchars($log['action'] ?? 'N/A'); ?></div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Driver ID</div>
                    <div class="detail-value"><?php echo htmlspecialchars($log['driver_id'] ?? 'N/A'); ?></div>
                </div>
            </div>
        </div>

        <!-- Response Status -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-check-circle"></i> Response Status
            </div>
            <div class="card-body">
                <div style="margin-bottom: 20px;">
                    <span class="badge-status <?php echo getStatusClass($log['http_status']); ?>">
                        <?php echo $log['http_status']; ?>
                    </span>
                </div>

                <div class="metric-grid">
                    <div class="metric-card">
                        <div class="metric-label">Execution Time</div>
                        <div class="metric-value" style="color: <?php echo $log['execution_time_ms'] > 1000 ? '#f56565' : '#667eea'; ?>">
                            <?php echo number_format($log['execution_time_ms'], 2); ?>ms
                        </div>
                    </div>
                    <div class="metric-card">
                        <div class="metric-label">Memory Used</div>
                        <div class="metric-value"><?php echo formatBytes($log['memory_usage_bytes']); ?></div>
                    </div>
                    <div class="metric-card">
                        <div class="metric-label">Peak Memory</div>
                        <div class="metric-value"><?php echo formatBytes($log['peak_memory_usage_bytes']); ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Client Information -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-user"></i> Client Information
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <div class="detail-label">IP Address</div>
                    <div class="detail-value"><?php echo htmlspecialchars($log['ip_address']); ?></div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">User Agent</div>
                    <div class="detail-value"><?php echo htmlspecialchars($log['user_agent']); ?></div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Query String</div>
                    <div class="detail-value">
                        <code><?php echo htmlspecialchars($log['query_string'] ?: 'None'); ?></code>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabs for Request/Response -->
        <ul class="nav nav-tabs tabs-custom">
            <li class="nav-item">
                <a class="nav-link active" href="#request-tab" data-bs-toggle="tab">
                    <i class="fas fa-arrow-down"></i> Request
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="#response-tab" data-bs-toggle="tab">
                    <i class="fas fa-arrow-up"></i> Response
                </a>
            </li>
        </ul>

        <div class="tab-content">
            <!-- Request Tab -->
            <div class="tab-pane fade show active" id="request-tab">
                <!-- Request Headers -->
                <div class="card">
                    <div class="card-header">
                        <i class="fas fa-heading"></i> Request Headers
                    </div>
                    <div class="card-body">
                        <?php if (empty($headers)): ?>
                            <div class="empty-state">
                                <i class="fas fa-inbox"></i>
                                <p>No headers</p>
                            </div>
                        <?php else: ?>
                            <div class="header-grid">
                                <?php foreach ($headers as $name => $value): ?>
                                    <div class="header-item">
                                        <div class="header-name"><?php echo htmlspecialchars($name); ?></div>
                                        <div class="header-value"><?php echo htmlspecialchars(substr($value, 0, 200)); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- GET Parameters -->
                <?php if (!empty($getParams)): ?>
                    <div class="card">
                        <div class="card-header">
                            <i class="fas fa-square"></i> GET Parameters ($_GET)
                        </div>
                        <div class="card-body p-0">
                            <table class="table table-params">
                                <thead>
                                    <tr>
                                        <th>Key</th>
                                        <th>Value</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($getParams as $key => $value): ?>
                                        <tr>
                                            <td><span class="param-key"><?php echo htmlspecialchars($key); ?></span></td>
                                            <td>
                                                <span class="param-value <?php echo $value === '***REDACTED***' ? 'redacted' : ''; ?>">
                                                    <?php echo htmlspecialchars(substr($value, 0, 500)); ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- POST Parameters -->
                <?php if (!empty($postParams)): ?>
                    <div class="card">
                        <div class="card-header">
                            <i class="fas fa-square"></i> POST Parameters ($_POST)
                        </div>
                        <div class="card-body p-0">
                            <table class="table table-params">
                                <thead>
                                    <tr>
                                        <th>Key</th>
                                        <th>Value</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($postParams as $key => $value): ?>
                                        <tr>
                                            <td><span class="param-key"><?php echo htmlspecialchars($key); ?></span></td>
                                            <td>
                                                <span class="param-value <?php echo $value === '***REDACTED***' ? 'redacted' : ''; ?>">
                                                    <?php echo htmlspecialchars(is_array($value) ? json_encode($value) : substr($value, 0, 500)); ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Raw Input -->
                <?php if (!empty($rawInput)): ?>
                    <div class="card">
                        <div class="card-header">
                            <i class="fas fa-code"></i> Raw Input (php://input)
                        </div>
                        <div class="card-body" style="position: relative;">
                            <button class="copy-btn" onclick="copyToClipboard(this)">Copy</button>
                            <pre class="json-viewer" id="raw-input"><?php echo htmlspecialchars($rawInput); ?></pre>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Response Tab -->
            <div class="tab-pane fade" id="response-tab">
                <!-- Response Headers -->
                <div class="card">
                    <div class="card-header">
                        <i class="fas fa-heading"></i> Response Headers
                    </div>
                    <div class="card-body">
                        <?php if (empty($responseHeaders)): ?>
                            <div class="empty-state">
                                <i class="fas fa-inbox"></i>
                                <p>No headers</p>
                            </div>
                        <?php else: ?>
                            <div class="header-grid">
                                <?php foreach ($responseHeaders as $header): ?>
                                    <div class="header-item">
                                        <div class="header-name"><?php echo htmlspecialchars(substr($header, 0, 100)); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Response Body -->
                <div class="card">
                    <div class="card-header">
                        <i class="fas fa-code"></i> Response Body
                    </div>
                    <div class="card-body" style="position: relative;">
                        <button class="copy-btn" onclick="copyToClipboard(this)">Copy</button>
                        <pre class="json-viewer" id="response-body"><?php 
                            if ($isJsonResponse) {
                                echo json_encode($jsonResponse, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
                            } else {
                                echo htmlspecialchars($responseBody);
                            }
                        ?></pre>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap 5 JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Highlight.js -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/highlight.js/11.9.0/highlight.min.js"></script>

    <script>
        function copyToClipboard(button) {
            const preElement = button.nextElementSibling;
            const text = preElement.textContent;
            
            navigator.clipboard.writeText(text).then(() => {
                const originalText = button.textContent;
                button.textContent = '✓ Copied!';
                setTimeout(() => {
                    button.textContent = originalText;
                }, 2000);
            }).catch(err => {
                console.error('Failed to copy:', err);
            });
        }

        // Highlight code
        document.querySelectorAll('.json-viewer').forEach(block => {
            hljs.highlightElement(block);
        });
    </script>
</body>
</html>
