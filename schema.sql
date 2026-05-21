-- ============================================================================
-- TelescopeLogger MySQL Schema
-- ============================================================================
-- Create the main API telescope logs table
-- This table stores all API request/response data for debugging and monitoring
-- ============================================================================

CREATE TABLE IF NOT EXISTS `api_telescope_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `uuid` VARCHAR(36) NOT NULL UNIQUE,
    `timestamp` DATETIME NOT NULL,
    `method` VARCHAR(10) NOT NULL COMMENT 'GET, POST, PUT, DELETE, PATCH, etc.',
    `url` TEXT NOT NULL,
    `action` VARCHAR(255) NULLABLE COMMENT 'API action name from $_REQUEST[action]',
    `driver_id` VARCHAR(255) NULLABLE COMMENT 'Driver ID or user identifier',
    
    -- Request Data
    `get_params` LONGTEXT COMMENT 'JSON encoded $_GET parameters',
    `post_params` LONGTEXT COMMENT 'JSON encoded $_POST parameters',
    `request_params` LONGTEXT COMMENT 'JSON encoded $_REQUEST parameters',
    `raw_input` LONGTEXT COMMENT 'Raw php://input content',
    `headers` LONGTEXT COMMENT 'JSON encoded request headers',
    `query_string` TEXT COMMENT 'Query string from URL',
    
    -- Client Info
    `ip_address` VARCHAR(45) COMMENT 'Client IP address (IPv4 or IPv6)',
    `user_agent` VARCHAR(500),
    
    -- Response Data
    `http_status` INT DEFAULT 200,
    `response_body` LONGTEXT COMMENT 'Response body (first 65KB)',
    `response_headers` LONGTEXT COMMENT 'JSON encoded response headers',
    
    -- Performance Metrics
    `execution_time_ms` DECIMAL(10, 2) COMMENT 'Script execution time in milliseconds',
    `memory_usage_bytes` BIGINT COMMENT 'Memory used during request',
    `peak_memory_usage_bytes` BIGINT COMMENT 'Peak memory used during request',
    
    -- Timestamps
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    -- Indexes for better query performance
    INDEX `idx_uuid` (`uuid`),
    INDEX `idx_timestamp` (`timestamp`),
    INDEX `idx_action` (`action`),
    INDEX `idx_driver_id` (`driver_id`),
    INDEX `idx_ip_address` (`ip_address`),
    INDEX `idx_http_status` (`http_status`),
    INDEX `idx_method` (`method`),
    INDEX `idx_created_at` (`created_at`),
    INDEX `idx_execution_time` (`execution_time_ms`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Telescope logs for API requests and responses';

-- ============================================================================
-- Optional: Create a separate table for errors (you can extend this)
-- ============================================================================

CREATE TABLE IF NOT EXISTS `api_telescope_errors` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `log_uuid` VARCHAR(36) NOT NULL,
    `error_type` VARCHAR(255),
    `error_message` TEXT,
    `error_code` INT,
    `stack_trace` LONGTEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (`log_uuid`) REFERENCES `api_telescope_logs` (`uuid`) ON DELETE CASCADE,
    INDEX `idx_log_uuid` (`log_uuid`),
    INDEX `idx_error_type` (`error_type`),
    INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Optional: Create a table for performance slow queries/requests
-- ============================================================================

CREATE TABLE IF NOT EXISTS `api_telescope_slow_queries` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `log_uuid` VARCHAR(36) NOT NULL,
    `execution_time_ms` DECIMAL(10, 2),
    `threshold_ms` DECIMAL(10, 2) COMMENT 'Execution time threshold exceeded',
    `query` TEXT COMMENT 'Database query that was slow',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (`log_uuid`) REFERENCES `api_telescope_logs` (`uuid`) ON DELETE CASCADE,
    INDEX `idx_log_uuid` (`log_uuid`),
    INDEX `idx_execution_time` (`execution_time_ms`),
    INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Cleanup procedure (optional): Automatically delete logs older than 30 days
-- ============================================================================

DELIMITER $$

CREATE PROCEDURE IF NOT EXISTS `cleanup_old_telescope_logs`()
BEGIN
    DELETE FROM `api_telescope_logs`
    WHERE `created_at` < DATE_SUB(NOW(), INTERVAL 30 DAY);
END$$

DELIMITER ;

-- ============================================================================
-- To run cleanup periodically, set up an event (runs daily at 2 AM):
-- ============================================================================

CREATE EVENT IF NOT EXISTS `telescope_cleanup_event`
ON SCHEDULE EVERY 1 DAY
STARTS CURRENT_TIMESTAMP + INTERVAL 1 DAY
DO
    CALL `cleanup_old_telescope_logs`();
