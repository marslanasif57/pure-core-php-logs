# Quick Reference Guide

## 🚀 One-Minute Setup

```php
<?php
// 1. Include the logger
include_once('TelescopeLogger.php');
include_once('DatabaseUS.inc.php');

// 2. Connect to database
$db = new Database();
$db->connect();

// 3. Initialize logger
$telescope = new TelescopeLogger(['database' => $db->getConnection()]);
$telescope->startRequest();

try {
    // 4. Your existing code - NO CHANGES NEEDED
    if (isset($_REQUEST['action'])) {
        switch ($_REQUEST['action']) {
            case 'getSchedule':
                echo json_encode(['status' => 'true', 'data' => []]);
                break;
        }
    }
} finally {
    // 5. End the request logging
    $db->close();
    $telescope->endRequest(http_response_code());
}
```

## 📊 Configuration Quick Reference

### Development
```php
new TelescopeLogger([
    'database' => $db->getConnection(),
    'sampleRate' => 1.0,      // Log 100%
    'enabled' => true,
])
```

### Production
```php
new TelescopeLogger([
    'database' => $db->getConnection(),
    'sampleRate' => 0.1,      // Log 10% only
    'enabled' => true,
    'excludeActions' => ['ping', 'health', 'status'],
])
```

## 🔑 Key Configuration Options

| Option | Type | Default | Description |
|--------|------|---------|-------------|
| `enabled` | bool | `true` | Enable/disable logging |
| `storage` | string | `'both'` | `'database'`, `'file'`, or `'both'` |
| `database` | mysqli/PDO | `null` | Database connection |
| `sampleRate` | float | `1.0` | Fraction of requests to log (0-1) |
| `excludeActions` | array | `[]` | Actions to skip logging |
| `sanitize` | bool | `true` | Redact sensitive fields |
| `maxLogAge` | int | `30` | Days to keep logs |

## 🎯 Common Use Cases

### Case 1: Log Everything in Development
```php
$telescope = new TelescopeLogger([
    'database' => $db->getConnection(),
    'sampleRate' => 1.0,
]);
```

### Case 2: Sample Logging in Production
```php
$telescope = new TelescopeLogger([
    'database' => $db->getConnection(),
    'sampleRate' => 0.05,  // Log 5%
    'excludeActions' => ['ping', 'heartbeat'],
]);
```

### Case 3: File-Only Logging (No Database)
```php
$telescope = new TelescopeLogger([
    'storage' => 'file',
    'logPath' => '/var/log/api_telescope.jsonl',
]);
```

### Case 4: Disable Logging Completely
```php
$telescope = new TelescopeLogger([
    'enabled' => false,  // No overhead at all
]);
```

## 📈 Dashboard URLs

| Page | URL | Purpose |
|------|-----|---------|
| Main Dashboard | `telescope.php` | View all requests, filter, search |
| Request Details | `view-log.php?uuid=<uuid>` | Full request/response details |

## 🔍 Dashboard Features

### Filters Available
- **Action** - Filter by API action name
- **Driver ID** - Filter by driver identifier
- **Status** - Filter by HTTP status code
- **Date Range** - Filter by date
- **Search** - Search in URLs, actions, IPs

### Statistics Shown
- Total Requests
- Success Rate (%)
- Average Response Time (ms)
- Slow Requests (>1s)

### Request Details
- Full headers
- GET/POST parameters
- Raw input
- Response body
- Execution time
- Memory usage

## ⚡ Performance Tips

### For High-Traffic APIs
```php
$telescope = new TelescopeLogger([
    'sampleRate' => 0.01,  // Log 1%
    'storage' => 'file',   // Faster than database
    'excludeActions' => ['ping', 'health', 'status'],
    'maxLogAge' => 3,      // Keep only 3 days
]);
```

### For Low-Traffic APIs
```php
$telescope = new TelescopeLogger([
    'sampleRate' => 1.0,   // Log everything
    'storage' => 'both',   // Database + file backup
    'maxLogAge' => 30,     // Keep 30 days
]);
```

## 🛡️ Security

### Automatically Redacted Fields
- `password`, `pwd`, `passwd`
- `token`, `api_key`, `apikey`, `secret`
- `authorization`, `auth`, `bearer`
- `credit_card`, `card_number`, `cvv`, `ssn`
- `email` (optional)
- `phone` (optional)

### Protected Dashboard Access
Add to `telescope.php`:
```php
// Simple password protection
if (($_GET['auth'] ?? '') !== 'your_secret_password') {
    die('Unauthorized');
}
```

Or use `.htaccess`:
```apache
<FilesMatch "telescope\.php">
    Allow from 192.168.1.0/24
    Deny from all
</FilesMatch>
```

## 🐛 Debugging Tips

### Enable Display of Request UUID
```php
$requestId = $telescope->getRequestId();
// Include in response for correlation
header('X-Request-ID: ' . $requestId);
```

### Manual Event Logging
```php
$telescope->log('Payment processed', [
    'amount' => 100,
    'currency' => 'USD',
    'status' => 'success'
]);
```

### Check If Logging is Active
```php
if ($telescope) {
    // Logging is enabled
}
```

## 🐛 Troubleshooting

### No logs appearing
1. Check database connection credentials
2. Verify `api_telescope_logs` table exists
3. Check `sampleRate` (might be logging less than 1%)
4. Verify `enabled => true`

### Database errors
```sql
-- Check table exists
SHOW TABLES LIKE 'api_telescope%';

-- Check permissions
GRANT ALL ON database.api_telescope_logs TO 'user'@'localhost';

-- Check logs directory (for file storage)
ls -la /path/to/logs/
```

### Performance issues
1. Reduce `sampleRate` to 0.1 or 0.05
2. Switch to `storage => 'file'`
3. Exclude common actions
4. Reduce `maxLogAge`

## 📦 File Locations

```
your-api/
├── TelescopeLogger.php      Main logger class
├── telescope.php             Dashboard
├── view-log.php              Request details
├── driver_schedule.php       Your API file (modified)
└── logs/                     Log directory
    └── api_telescope.jsonl   JSON log file
```

## 🔄 Integration Checklist

- [ ] Copy `TelescopeLogger.php` to project
- [ ] Copy `telescope.php` and `view-log.php` to project
- [ ] Run `schema.sql` to create database tables
- [ ] Update database credentials
- [ ] Add 3 lines to your API files (include, startRequest, endRequest)
- [ ] Test API call and verify logs appear
- [ ] Configure appropriate `sampleRate` for environment
- [ ] Set up log retention policy

## 💡 Pro Tips

1. **Use environment variables for config**
   ```php
   $sampleRate = getenv('TELESCOPE_SAMPLE_RATE') ?: 0.1;
   ```

2. **Log slow requests separately**
   ```php
   // Query takes >1 second
   // Automatically flagged in dashboard
   ```

3. **Use request UUID for debugging**
   ```php
   // Find all logs for specific request
   SELECT * FROM api_telescope_logs WHERE uuid = 'xxx';
   ```

4. **Monitor database size**
   ```sql
   SELECT 
       table_name,
       ROUND((data_length + index_length) / 1024 / 1024, 2) as size_mb
   FROM information_schema.tables
   WHERE table_schema = 'database_name';
   ```

5. **Regular backups of logs**
   ```bash
   mysqldump database api_telescope_logs > backup.sql
   ```

## 📞 Support Resources

- **README.md** - Full documentation
- **INSTALLATION.md** - Setup instructions
- **examples/** - Integration examples
- **schema.sql** - Database schema

---

**Last Updated:** 2026-05-21
**Version:** 1.0.0
