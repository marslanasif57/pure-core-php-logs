<?php
/**
 * Telescope Dashboard - Main API Logs Viewer
 * 
 * A Telescope-like dashboard to view and filter API logs with DataTables
 * 
 * @usage Access via: telescope.php or telescope.php?view=requests
 */

// Configuration - Update these with your database credentials
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'your_database_name');

// Initialize database connection
$db = null;
$error = null;

try {
    $db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    if ($db->connect_error) {
        throw new Exception("Connection failed: " . $db->connect_error);
    }
    $db->set_charset("utf8mb4");
} catch (Exception $e) {
    $error = $e->getMessage();
}

// Get filter parameters
$action = $_GET['action'] ?? '';
$driver_id = $_GET['driver_id'] ?? '';
$http_status = $_GET['http_status'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$search = $_GET['search'] ?? '';
$page = (int)($_GET['page'] ?? 1);
$perPage = (int)($_GET['per_page'] ?? 50);

// Calculate offset
$offset = ($page - 1) * $perPage;

// Build WHERE clause
$whereConditions = [];
$params = [];

if ($action) {
    $whereConditions[] = "action = ?";
    $params[] = $action;
}

if ($driver_id) {
    $whereConditions[] = "driver_id = ?";
    $params[] = $driver_id;
}

if ($http_status) {
    $whereConditions[] = "http_status = ?";
    $params[] = (int)$http_status;
}

if ($date_from) {
    $whereConditions[] = "DATE(timestamp) >= ?";
    $params[] = $date_from;
}

if ($date_to) {
    $whereConditions[] = "DATE(timestamp) <= ?";
    $params[] = $date_to;
}

if ($search) {
    $whereConditions[] = "(url LIKE ? OR action LIKE ? OR driver_id LIKE ? OR ip_address LIKE ?)";
    $search = '%' . $search . '%';
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
}

$whereClause = !empty($whereConditions) ? "WHERE " . implode(" AND ", $whereConditions) : "";

// Get total count
$countSql = "SELECT COUNT(*) as total FROM api_telescope_logs $whereClause";
$countStmt = $db->prepare($countSql);
if (!empty($params)) {
    $types = str_repeat('s', count($params));
    $countStmt->bind_param($types, ...$params);
}
$countStmt->execute();
$countResult = $countStmt->get_result();
$totalRows = $countResult->fetch_assoc()['total'];
$totalPages = ceil($totalRows / $perPage);

// Get logs data
$sql = "SELECT 
    id, uuid, timestamp, method, url, action, driver_id,
    http_status, execution_time_ms, memory_usage_bytes,
    ip_address, user_agent, created_at
    FROM api_telescope_logs 
    $whereClause
    ORDER BY created_at DESC
    LIMIT ? OFFSET ?";

$params[] = $perPage;
$params[] = $offset;

$stmt = $db->prepare($sql);
if (!empty($params)) {
    $types = str_repeat('s', count($params) - 2) . 'ii';
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$logs = $result->fetch_all(MYSQLI_ASSOC);

// Get unique actions for filter dropdown
$actionsStmt = $db->prepare("SELECT DISTINCT action FROM api_telescope_logs WHERE action IS NOT NULL ORDER BY action");
$actionsStmt->execute();
$actionsResult = $actionsStmt->get_result();
$actions = $actionsResult->fetch_all(MYSQLI_ASSOC);

// Get unique driver IDs for filter dropdown
$driversStmt = $db->prepare("SELECT DISTINCT driver_id FROM api_telescope_logs WHERE driver_id IS NOT NULL ORDER BY driver_id");
$driversStmt->execute();
$driversResult = $driversStmt->get_result();
$drivers = $driversResult->fetch_all(MYSQLI_ASSOC);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>API Telescope - Dashboard</title>
    
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- DataTables -->
    <link href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    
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
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .navbar {
            background: rgba(0, 0, 0, 0.1);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        .navbar-brand {
            font-weight: 700;
            font-size: 1.5rem;
            color: #fff !important;
        }

        .container-main {
            margin-top: 30px;
            margin-bottom: 30px;
        }

        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
            background: white;
        }

        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 12px 12px 0 0;
            padding: 20px;
            font-weight: 600;
        }

        .badge-status {
            padding: 6px 12px;
            border-radius: 6px;
            font-weight: 500;
            font-size: 0.85rem;
        }

        .badge-status-200 { background: var(--success); color: white; }
        .badge-status-201 { background: var(--success); color: white; }
        .badge-status-400 { background: var(--warning); color: white; }
        .badge-status-401 { background: var(--warning); color: white; }
        .badge-status-403 { background: var(--warning); color: white; }
        .badge-status-404 { background: var(--warning); color: white; }
        .badge-status-500 { background: var(--danger); color: white; }

        .method-badge {
            padding: 4px 10px;
            border-radius: 4px;
            font-weight: 600;
            font-size: 0.75rem;
        }

        .method-get { background: #e3f2fd; color: #1976d2; }
        .method-post { background: #f3e5f5; color: #7b1fa2; }
        .method-put { background: #fce4ec; color: #c2185b; }
        .method-delete { background: #ffebee; color: #d32f2f; }
        .method-patch { background: #f1f8e9; color: #689f38; }

        .stats-card {
            background: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            text-align: center;
            margin-bottom: 20px;
        }

        .stats-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary);
            margin: 10px 0;
        }

        .stats-label {
            color: #666;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .filter-section {
            background: white;
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }

        .btn-filter {
            background: var(--primary);
            color: white;
            border: none;
            padding: 10px 24px;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .btn-filter:hover {
            background: #5568d3;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 8px 16px rgba(102, 126, 234, 0.4);
        }

        .btn-clear {
            background: #e0e7ff;
            color: var(--primary);
            border: none;
            padding: 10px 24px;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .btn-clear:hover {
            background: #d1d5f9;
            color: var(--primary);
        }

        .table thead th {
            border-top: none;
            border-bottom: 2px solid #e0e0e0;
            font-weight: 600;
            color: #333;
            padding: 15px;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .table tbody td {
            padding: 12px 15px;
            vertical-align: middle;
            border-color: #f0f0f0;
        }

        .table tbody tr:hover {
            background: #f9f9f9;
        }

        .url-cell {
            max-width: 300px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .action-link {
            color: var(--primary);
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .action-link:hover {
            color: #5568d3;
            text-decoration: underline;
        }

        .execution-time {
            font-weight: 600;
            color: var(--primary);
        }

        .execution-time-slow {
            color: var(--danger);
            font-weight: 700;
        }

        .pagination {
            margin-top: 20px;
        }

        .pagination .page-link {
            color: var(--primary);
            border: 1px solid #e0e0e0;
        }

        .pagination .page-link:hover {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }

        .pagination .page-item.active .page-link {
            background: var(--primary);
            border-color: var(--primary);
        }

        .alert-error {
            background: #ffebee;
            color: #d32f2f;
            border: none;
            border-radius: 8px;
        }

        .no-data {
            text-align: center;
            padding: 60px 20px;
            color: #999;
        }

        .no-data i {
            font-size: 3rem;
            margin-bottom: 15px;
            opacity: 0.5;
        }

        .dataTables_info {
            color: #666;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-dark">
        <div class="container-fluid">
            <span class="navbar-brand">
                <i class="fas fa-telescope"></i> API Telescope
            </span>
            <div class="navbar-text text-white">
                <small>Real-time API Debugging & Monitoring</small>
            </div>
        </div>
    </nav>

    <div class="container-fluid container-main">
        <!-- Error Display -->
        <?php if ($error): ?>
            <div class="alert alert-error alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle"></i> <strong>Error:</strong> <?php echo htmlspecialchars($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-label">Total Requests</div>
                    <div class="stats-value"><?php echo number_format($totalRows); ?></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-label">Success Rate</div>
                    <div class="stats-value">
                        <?php
                        $successStmt = $db->prepare("SELECT COUNT(*) as count FROM api_telescope_logs WHERE http_status < 400");
                        $successStmt->execute();
                        $successCount = $successStmt->get_result()->fetch_assoc()['count'];
                        $successRate = $totalRows > 0 ? round(($successCount / $totalRows) * 100, 1) : 0;
                        echo $successRate . '%';
                        ?>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-label">Avg Response Time</div>
                    <div class="stats-value">
                        <?php
                        $avgStmt = $db->prepare("SELECT AVG(execution_time_ms) as avg FROM api_telescope_logs");
                        $avgStmt->execute();
                        $avgTime = $avgStmt->get_result()->fetch_assoc()['avg'];
                        echo round($avgTime, 2) . 'ms';
                        ?>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-label">Slow Requests (>1s)</div>
                    <div class="stats-value" style="color: var(--danger);">
                        <?php
                        $slowStmt = $db->prepare("SELECT COUNT(*) as count FROM api_telescope_logs WHERE execution_time_ms > 1000");
                        $slowStmt->execute();
                        $slowCount = $slowStmt->get_result()->fetch_assoc()['count'];
                        echo number_format($slowCount);
                        ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <form method="GET" action="telescope.php" class="row g-3">
                <div class="col-md-2">
                    <label class="form-label">Action</label>
                    <select name="action" class="form-select">
                        <option value="">All Actions</option>
                        <?php foreach ($actions as $act): ?>
                            <option value="<?php echo htmlspecialchars($act['action']); ?>" 
                                <?php echo $action === $act['action'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($act['action']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label">Driver ID</label>
                    <select name="driver_id" class="form-select">
                        <option value="">All Drivers</option>
                        <?php foreach ($drivers as $drv): ?>
                            <option value="<?php echo htmlspecialchars($drv['driver_id']); ?>"
                                <?php echo $driver_id === $drv['driver_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($drv['driver_id']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label">Status</label>
                    <select name="http_status" class="form-select">
                        <option value="">All Status</option>
                        <option value="200" <?php echo $http_status === '200' ? 'selected' : ''; ?>>200 OK</option>
                        <option value="400" <?php echo $http_status === '400' ? 'selected' : ''; ?>>400 Bad Request</option>
                        <option value="401" <?php echo $http_status === '401' ? 'selected' : ''; ?>>401 Unauthorized</option>
                        <option value="404" <?php echo $http_status === '404' ? 'selected' : ''; ?>>404 Not Found</option>
                        <option value="500" <?php echo $http_status === '500' ? 'selected' : ''; ?>>500 Server Error</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label">From Date</label>
                    <input type="date" name="date_from" class="form-control" value="<?php echo htmlspecialchars($date_from); ?>">
                </div>

                <div class="col-md-2">
                    <label class="form-label">To Date</label>
                    <input type="date" name="date_to" class="form-control" value="<?php echo htmlspecialchars($date_to); ?>">
                </div>

                <div class="col-md-2">
                    <label class="form-label">Search</label>
                    <input type="text" name="search" class="form-control" placeholder="URL, Action, IP..." value="<?php echo htmlspecialchars($search); ?>">
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-filter">
                        <i class="fas fa-search"></i> Filter
                    </button>
                    <a href="telescope.php" class="btn btn-clear">
                        <i class="fas fa-redo"></i> Clear
                    </a>
                </div>
            </form>
        </div>

        <!-- Logs Table -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-list"></i> API Requests <?php echo $totalRows > 0 ? "(" . number_format($totalRows) . ")" : ""; ?>
            </div>
            <div class="card-body p-0">
                <?php if (empty($logs)): ?>
                    <div class="no-data">
                        <i class="fas fa-inbox"></i>
                        <p>No requests found</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Time</th>
                                    <th>Method</th>
                                    <th>Action</th>
                                    <th>URL</th>
                                    <th>Status</th>
                                    <th>Driver ID</th>
                                    <th>IP</th>
                                    <th>Time (ms)</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($logs as $log): ?>
                                    <tr>
                                        <td>
                                            <small><?php echo date('M d, H:i:s', strtotime($log['timestamp'])); ?></small>
                                        </td>
                                        <td>
                                            <span class="method-badge method-<?php echo strtolower($log['method']); ?>">
                                                <?php echo htmlspecialchars($log['method']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <small><strong><?php echo htmlspecialchars($log['action'] ?? 'N/A'); ?></strong></small>
                                        </td>
                                        <td>
                                            <small class="url-cell" title="<?php echo htmlspecialchars($log['url']); ?>">
                                                <?php echo htmlspecialchars(substr($log['url'], 0, 50)); ?>...
                                            </small>
                                        </td>
                                        <td>
                                            <span class="badge-status badge-status-<?php echo $log['http_status']; ?>">
                                                <?php echo $log['http_status']; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <small><?php echo htmlspecialchars($log['driver_id'] ?? 'N/A'); ?></small>
                                        </td>
                                        <td>
                                            <small><?php echo htmlspecialchars($log['ip_address']); ?></small>
                                        </td>
                                        <td>
                                            <span class="<?php echo $log['execution_time_ms'] > 1000 ? 'execution-time-slow' : 'execution-time'; ?>">
                                                <?php echo number_format($log['execution_time_ms'], 2); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="view-log.php?uuid=<?php echo urlencode($log['uuid']); ?>" class="action-link">
                                                <i class="fas fa-eye"></i> View
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <?php if ($totalPages > 1): ?>
                        <nav class="d-flex justify-content-between align-items-center p-3" style="border-top: 1px solid #e0e0e0;">
                            <small class="text-muted">
                                Showing <?php echo (($page - 1) * $perPage) + 1; ?> to 
                                <?php echo min($page * $perPage, $totalRows); ?> of 
                                <?php echo number_format($totalRows); ?> results
                            </small>
                            <ul class="pagination mb-0">
                                <?php if ($page > 1): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=1<?php echo $this->buildQueryString(); ?>">First</a>
                                    </li>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?><?php echo $this->buildQueryString(); ?>">Previous</a>
                                    </li>
                                <?php endif; ?>

                                <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                    <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $i; ?><?php echo $this->buildQueryString(); ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>

                                <?php if ($page < $totalPages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?><?php echo $this->buildQueryString(); ?>">Next</a>
                                    </li>
                                    <li class="page-item">
                                        <a class="page-link" href="?page=<?php echo $totalPages; ?><?php echo $this->buildQueryString(); ?>">Last</a>
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Bootstrap 5 JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- DataTables JS -->
    <script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>

    <script>
        // Helper function to build query string
        <?php
        function buildQueryString() {
            $params = [];
            if ($GLOBALS['action']) $params[] = 'action=' . urlencode($GLOBALS['action']);
            if ($GLOBALS['driver_id']) $params[] = 'driver_id=' . urlencode($GLOBALS['driver_id']);
            if ($GLOBALS['http_status']) $params[] = 'http_status=' . urlencode($GLOBALS['http_status']);
            if ($GLOBALS['date_from']) $params[] = 'date_from=' . urlencode($GLOBALS['date_from']);
            if ($GLOBALS['date_to']) $params[] = 'date_to=' . urlencode($GLOBALS['date_to']);
            if ($GLOBALS['search']) $params[] = 'search=' . urlencode($GLOBALS['search']);
            return $params ? '&' . implode('&', $params) : '';
        }
        ?>
    </script>
</body>
</html>
