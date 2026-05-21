# Installation Guide - Pure Core PHP Logs

## Prerequisites

- PHP 8.0 or higher
- MySQL 5.7+ or MariaDB 10.2+
- Web server (Apache, Nginx, etc.)
- Basic PHP knowledge

## Step-by-Step Installation

### Step 1: Download the Files

```bash
git clone https://github.com/yourusername/pure-core-php-logs.git
cd pure-core-php-logs
```

Or download the ZIP file and extract it.

### Step 2: Create Database Tables

**Using MySQL command line:**

```bash
mysql -u root -p your_database < schema.sql
```

Enter your MySQL password when prompted.

**Using phpMyAdmin or MySQL Workbench:**

1. Open your MySQL admin tool
2. Select your database
3. Click "Import" or "Execute"
4. Copy and paste the contents of `schema.sql`
5. Click "Execute"

**Verify installation:**

```sql
SHOW TABLES LIKE 'api_telescope%';
```

You should see:
- `api_telescope_logs`
- `api_telescope_errors`
- `api_telescope_slow_queries`

### Step 3: Copy Files to Your Project

Copy the following files to your project:

```
your-api-project/
├── api/
│   ├── driver_schedule.php          (your existing file)
│   ├── TelescopeLogger.php          ← Copy here
│   └── ...
├── dashboard/
│   ├── telescope.php                ← Copy here
│   └── view-log.php                 ← Copy here
├── logs/                            ← Create this directory
└── config.php                       (optional, see step 4)
```

### Step 4: Update Database Credentials

Edit `telescope.php` (around line 13):

```php
define('DB_HOST', 'localhost');
define('DB_USER', 'your_mysql_user');
define('DB_PASS', 'your_mysql_password');
define('DB_NAME', 'your_database_name');
```

Edit `view-log.php` (around line 10):

```php
define('DB_HOST', 'localhost');
define('DB_USER', 'your_mysql_user');
define('DB_PASS', 'your_mysql_password');
define('DB_NAME', 'your_database_name');
```

### Step 5: Create Logs Directory

```bash
mkdir -p logs
chmod 755 logs
```

### Step 6: Integrate into Your API Files

Open your API file (e.g., `api/driver_schedule.php`):

**Add at the top (after `<?php`):**

```php
include_once('TelescopeLogger.php');
```

**Initialize the logger (after database connection):**

```php
$telescope = new TelescopeLogger([
    'database' => $db->getConnection(),
    'enabled' => true,
]);
$telescope->startRequest();
```

**Wrap your main logic in try/finally:**

```php
try {
    // Your existing API logic here
    if (isset($_REQUEST['action'])) {
        switch ($_REQUEST['action']) {
            case 'getPendingSchedule_List':
                $data = getPendingSchedule_List($db);
                break;
            // ... rest of your cases
        }
        echo json_encode($data);
    }
} finally {
    $db->close();
    $telescope->endRequest(http_response_code());
}
```

### Step 7: Test the Installation

1. **Make an API call:**

   ```bash
   curl "http://yoursite.com/api/driver_schedule.php?action=getPendingSchedule_List&driverID=123"
   ```

2. **Check the dashboard:**

   Visit `http://yoursite.com/dashboard/telescope.php`

3. **Should see:**
   - Your recent API call in the logs table
   - Statistics at the top
   - Filter options working

## Configuration for Different Environments

### Development

```php
$telescope = new TelescopeLogger([
    'database' => $db->getConnection(),
    'enabled' => true,
    'sampleRate' => 1.0,  // Log everything
    'sanitize' => true,
]);
```

### Staging

```php
$telescope = new TelescopeLogger([
    'database' => $db->getConnection(),
    'enabled' => true,
    'sampleRate' => 0.5,  // Log 50%
    'sanitize' => true,
    'maxLogAge' => 14,
]);
```

### Production

```php
$telescope = new TelescopeLogger([
    'database' => $db->getConnection(),
    'enabled' => true,
    'sampleRate' => 0.1,  // Log 10% only
    'sanitize' => true,
    'excludeActions' => ['ping', 'health', 'status', 'heartbeat'],
    'maxLogAge' => 7,
    'storage' => 'file',  // Optional: use file storage only
]);
```

## Security Setup

### Protect Dashboard Access

Add basic authentication to `telescope.php`:

```php
// At the very top, before any output
session_start();

// Check authentication
if (!isset($_SESSION['telescope_authenticated'])) {
    // Simple password check
    if ($_GET['auth'] ?? '' === 'your_secret_password') {
        $_SESSION['telescope_authenticated'] = true;
    } else {
        die('Unauthorized access');
    }
}
```

Then access: `http://yoursite.com/dashboard/telescope.php?auth=your_secret_password`

### Restrict Dashboard with .htaccess

Create `.htaccess` in your dashboard directory:

```apache
<FilesMatch "telescope\.php|view-log\.php">
    Order Allow,Deny
    Allow from 192.168.1.0/24  # Your IP
    Deny from all
</FilesMatch>
```

### Use Environment Variables

Create `.env` file:

```
DB_HOST=localhost
DB_USER=your_user
DB_PASS=your_password
DB_NAME=your_database
TELESCOPE_ENABLED=true
TELESCOPE_SAMPLE_RATE=0.1
```

Load in your files:

```php
$dotenv = parse_ini_file('.env');
define('DB_HOST', $dotenv['DB_HOST']);
define('DB_USER', $dotenv['DB_USER']);
define('DB_PASS', $dotenv['DB_PASS']);
define('DB_NAME', $dotenv['DB_NAME']);
```

## Troubleshooting

### "Connection failed: Access denied"

**Solution:**
1. Verify MySQL credentials are correct
2. Ensure user has permissions: `GRANT ALL ON your_database.* TO 'user'@'localhost';`
3. Check if MySQL is running: `mysql -u root -p`

### "Table 'your_database.api_telescope_logs' doesn't exist"

**Solution:**
1. Run `schema.sql` again
2. Verify correct database is selected: `USE your_database;`
3. Check tables: `SHOW TABLES;`

### Dashboard shows "No logs"

**Solution:**
1. Make a test API call
2. Check PHP error logs for warnings
3. Verify database connection credentials
4. Check `logs/` directory exists and is writable

### "Permission denied" for logs directory

**Solution:**

```bash
chmod 775 logs
chown www-data:www-data logs  # On Linux with Apache
```

### Dashboard CSS/styling not loading

**Solution:**
1. Check browser console for 404 errors
2. Verify CDN links are accessible
3. Check PHP `display_errors` is off in production

## Performance Monitoring

After installation, monitor performance:

1. **Check execution times:**
   - Visit dashboard
   - Look at "Avg Response Time" in statistics
   - Identify slow endpoints

2. **Monitor database size:**

   ```sql
   SELECT 
       table_name,
       ROUND((data_length + index_length) / 1024 / 1024, 2) as size_mb
   FROM information_schema.tables
   WHERE table_schema = 'your_database'
   AND table_name LIKE 'api_telescope%';
   ```

3. **Adjust sample rate if needed:**

   ```php
   // If database is growing too fast
   'sampleRate' => 0.05  // Log only 5%
   ```

## Next Steps

1. Review examples in `examples/` directory
2. Configure your environment settings
3. Test with multiple API endpoints
4. Set up backup of telescope logs
5. Monitor dashboard regularly

## Support

If you encounter issues:

1. Check the troubleshooting section above
2. Review error logs: `tail -f /var/log/apache2/error.log`
3. Test database connection directly
4. Verify file permissions are correct

---

For more details, see README.md
