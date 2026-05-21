# Pure Core PHP Logs - Telescope-like API Debugging System

A **Telescope-inspired logging and debugging system** for pure PHP REST APIs. Automatically captures all API requests, responses, headers, execution times, and memory usage with minimal integration overhead.

## 🎯 Features

✅ **Automatic Request Capture**
- Unique request UUID
- Full request/response lifecycle
- All headers, parameters, and raw input
- Client IP, User-Agent, and custom identifiers

✅ **Response Tracking**
- HTTP status codes
- Response body (first 65KB)
- Response headers
- Execution time (milliseconds)
- Memory usage metrics

✅ **Smart Storage**
- Primary: MySQL database (structured queries)
- Fallback: JSON Lines file (always works)
- Automatic cleanup (configurable)

✅ **Security & Privacy**
- Automatic sanitization of sensitive fields
- Redacts passwords, tokens, API keys, auth headers
- Customizable sanitization rules

✅ **Beautiful Dashboard**
- Modern responsive UI (Bootstrap 5)
- Advanced filtering (date, action, status, driver ID)
- Search across all fields
- Pagination and statistics
- Side-by-side request/response viewer

✅ **Production Ready**
- Environment-aware configuration
- Adjustable sample rates (log 10-100%)
- Exclude specific actions
- Zero performance impact when disabled

## 📦 Installation

### 1. Download Files

Clone or download the repository:

```bash
git clone https://github.com/yourusername/pure-core-php-logs.git
```

### 2. Create Database Tables

Run the SQL schema to create required tables:

```bash
mysql -u root -p your_database < schema.sql
```

**Or manually:**

```sql
-- Copy contents from schema.sql and paste into MySQL client
```

### 3. Copy Files to Your Project

```
your-project/
├── api/
│   ├── driver_schedule.php        (your existing API file)
│   ├── TelescopeLogger.php        (copy here)
│   └── ...
├── telescope.php                  (copy here)
├── view-log.php                   (copy here)
└── logs/                          (create this directory)
    └── api_telescope.jsonl        (auto-created)
```

### 4. Update Configuration

Edit `TelescopeLogger.php` and update database credentials in `telescope.php` and `view-log.php`:

```php
define('DB_HOST', 'localhost');
define('DB_USER', 'your_user');
define('DB_PASS', 'your_password');
define('DB_NAME', 'your_database');
```

## 🚀 Quick Start Integration

### Minimal Integration (3 lines of code)

**Before:**

```php
<?php
include_once('DatabaseUS.inc.php');
$db = new Database();
$db->connect();

if (isset($_REQUEST['action'])) {
    // ... your code
    echo json_encode($data);
}
```

**After:**

```php
<?php
include_once('TelescopeLogger.php');
include_once('DatabaseUS.inc.php');

$db = new Database();
$db->connect();

$telescope = new TelescopeLogger(['database' => $db->getConnection()]);
$telescope->startRequest();  // ← Add this

try {
    if (isset($_REQUEST['action'])) {
        // ... your existing code (no changes needed)
        echo json_encode($data);
    }
} finally {
    $db->close();
    $telescope->endRequest(http_response_code());  // ← Add this
}
```

### Full Example

See `examples/example-basic-integration.php` for a complete working example.

## 📊 Dashboard Access

1. **Main Dashboard**: `http://yoursite.com/telescope.php`
   - View all logged requests
   - Filter by action, driver ID, date range, HTTP status
   - Search across URLs, actions, IPs
   - View statistics (total requests, success rate, avg response time)

2. **Request Details**: `http://yoursite.com/view-log.php?uuid=<request-uuid>`
   - Full request headers and parameters
   - Raw input (JSON, form data, etc.)
   - Complete response with syntax highlighting
   - Performance metrics
   - Client information

## ⚙️ Configuration

### TelescopeLogger Options

```php
$telescope = new TelescopeLogger([
    'enabled' => true,                    // Enable/disable logging
    'storage' => 'both',                  // 'database', 'file', or 'both'
    'database' => $db,                    // MySQLi or PDO connection
    'logPath' => __DIR__ . '/logs/api_telescope.jsonl',
    'sampleRate' => 1.0,                  // 0.1 = 10%, 1.0 = 100%
    'excludeActions' => ['ping', 'health'], // Skip logging these
    'sanitize' => true,                   // Redact sensitive data
    'maxLogAge' => 30,                    // Auto-delete logs older than 30 days
]);
```

### Environment-Based Configuration

For production:

```php
// Development: Log everything
$telescope = new TelescopeLogger(['sampleRate' => 1.0]);

// Production: Log 10% to reduce overhead
$telescope = new TelescopeLogger(['sampleRate' => 0.1, 'maxLogAge' => 7]);

// Staging: Log 50%
$telescope = new TelescopeLogger(['sampleRate' => 0.5, 'maxLogAge' => 14]);
```

## 🔒 Security

### Automatic Sanitization

These fields are automatically redacted:
- `password`, `pwd`, `passwd`
- `token`, `api_key`, `apikey`, `secret`, `api_secret`
- `authorization`, `auth`, `bearer`
- `credit_card`, `card_number`, `cvv`, `ssn`
- And more...

### Example Output

```json
{
  "username": "john_doe",
  "password": "***REDACTED***",
  "api_token": "***REDACTED***"
}
```

## 📈 Performance Considerations

| Scenario | Impact | Recommendation |
|----------|--------|----------------|
| **Development** | Minimal | `sampleRate: 1.0` (log everything) |
| **Staging** | Low | `sampleRate: 0.5` (log 50%) |
| **Production** | Negligible | `sampleRate: 0.05-0.1` (log 5-10%) |
| **High-Traffic API** | <5ms overhead | Use `sampleRate: 0.01` (log 1%) |

### Optimization Tips

1. **Use sample rates in production**
   ```php
   'sampleRate' => 0.1  // Only logs 10% of requests
   ```

2. **Exclude health checks and pings**
   ```php
   'excludeActions' => ['ping', 'health', 'status', 'heartbeat']
   ```

3. **Reduce log retention**
   ```php
   'maxLogAge' => 7  // Keep only 7 days of logs
   ```

4. **Use file storage only** (faster than database)
   ```php
   'storage' => 'file'  // Only JSON file, not database
   ```

## 🗂️ Database Schema

The system creates these tables:

- **api_telescope_logs** - Main request/response logs
- **api_telescope_errors** - Error tracking (optional)
- **api_telescope_slow_queries** - Performance issues (optional)

Run automatic cleanup:

```sql
CALL cleanup_old_telescope_logs();
```

Or let it run automatically via MySQL event (configured in schema.sql).

## 📝 API Reference

### TelescopeLogger::__construct(array $config)

Initialize the logger with configuration.

```php
$telescope = new TelescopeLogger(['enabled' => true]);
```

### TelescopeLogger::startRequest()

Capture the request. Call at the **beginning** of your script.

```php
$telescope->startRequest();
```

### TelescopeLogger::endRequest(int $httpStatus, ?string $responseBody)

Capture the response. Call at the **end** of your script (in `finally` block).

```php
$telescope->endRequest(http_response_code());
```

### TelescopeLogger::getRequestId()

Get the unique request UUID.

```php
$uuid = $telescope->getRequestId();
```

### TelescopeLogger::log(string $message, array $data)

Manually log a message.

```php
$telescope->log('Payment processed', ['amount' => 100, 'currency' => 'USD']);
```

## 🎓 Examples

### Example 1: Basic Integration

```php
<?php
include_once('TelescopeLogger.php');
include_once('DatabaseUS.inc.php');

$db = new Database();
$db->connect();

$telescope = new TelescopeLogger([
    'database' => $db->getConnection(),
    'enabled' => true,
]);

$telescope->startRequest();

try {
    if (isset($_REQUEST['action'])) {
        switch ($_REQUEST['action']) {
            case 'getUser':
                echo json_encode(['status' => 'true', 'data' => ['name' => 'John']]);
                break;
        }
    }
} finally {
    $db->close();
    $telescope->endRequest(http_response_code());
}
```

### Example 2: Production-Grade

See `examples/example-production-integration.php` for:
- Environment-based configuration
- Comprehensive error handling
- Request validation
- Security checks

## 🐛 Troubleshooting

### Problem: Logs not appearing in dashboard

**Solution:**
1. Check database credentials in `telescope.php`
2. Verify `api_telescope_logs` table exists: `SHOW TABLES LIKE 'api_telescope%';`
3. Check file permissions on `logs/` directory
4. Verify logging is enabled: `'enabled' => true`

### Problem: Dashboard shows "No logs"

**Solution:**
1. Make an API call to your endpoint
2. Check `telescope.php` configuration
3. Look at browser console for errors
4. Check server error logs: `/var/log/apache2/error.log`

### Problem: "Could not prepare statement" error

**Solution:**
1. Verify `api_telescope_logs` table exists
2. Check table columns match schema.sql
3. Verify database user has INSERT permission
4. Check MySQL error logs for more details

### Problem: Performance impact

**Solution:**
1. Reduce `sampleRate`: `'sampleRate' => 0.1`
2. Use `'storage' => 'file'` instead of database
3. Exclude common actions: `'excludeActions' => ['ping', 'health']`
4. Set shorter log retention: `'maxLogAge' => 7`

## 📋 File Structure

```
pure-core-php-logs/
├── README.md                           (this file)
├── TelescopeLogger.php                 (main class)
├── telescope.php                       (dashboard)
├── view-log.php                        (request details view)
├── schema.sql                          (database tables)
├── examples/
│   ├── example-basic-integration.php
│   └── example-production-integration.php
└── logs/                               (auto-created)
    └── api_telescope.jsonl
```

## 🚀 Deployment Checklist

- [ ] Run `schema.sql` to create database tables
- [ ] Copy files to production server
- [ ] Update database credentials in `telescope.php` and `view-log.php`
- [ ] Create `logs/` directory with proper permissions
- [ ] Set `'sampleRate'` to appropriate level (0.05-0.1 for production)
- [ ] Configure `'excludeActions'` for health checks
- [ ] Set `'maxLogAge'` to reasonable retention period
- [ ] Test API calls and verify logs appear in dashboard
- [ ] Set up MySQL event for automatic log cleanup

## 📄 License

Open source - use freely in your projects.

## 🤝 Contributing

Feel free to submit issues and enhancement requests!

---

**Questions?** Check the examples or look at the inline documentation in the code.
