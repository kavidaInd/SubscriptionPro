<?php
/**
 * Enhanced Utilities Class for Ultraguard Pro Security Plugin
 *
 * Provides comprehensive utility functions for file operations, security checks,
 * system information, and general utilities with performance optimizations.
 * Features caching, lazy loading, and enhanced security for production use.
 *
 * @package      SubscriptionPro\core
 * @author       Ultraguard Pro Team
 * @copyright    2024 Ultraguard Pro
 * @license      GPL-2.0-or-later
 * @version      2.1.0
 * @link         https://subscriptionpro.com
 */

namespace SubscriptionPro\core;

use SubscriptionPro\core\Logger;
use Exception;

/**
 * Enhanced Utils Class (Optimized)
 *
 * Utility functions for Ultraguard Pro with improved security and performance.
 * Focused on file operations, security checks, and general utilities.
 * Includes caching mechanisms, lazy loading, and comprehensive error handling.
 *
 * @package    SubscriptionPro\core
 * @author     Ultraguard Pro Team
 * @version    2.1.0
 * @since      1.0.0
 * @see        Logger
 *
 * @example
 * // Get client IP with Cloudflare support
 * $ip = Utils::get_client_ip();
 *
 * // Generate secure random string
 * $token = Utils::generate_random_string(32);
 *
 * // Check system resources
 * $resources = Utils::get_system_resources();
 */
class Utils {
    
    /**
     * Cache duration for various operations (1 hour)
     *
     * @var int
     * @access public
     */
    const CACHE_DURATION = HOUR_IN_SECONDS;
    
    /**
     * Maximum iterations for cleanup operations to prevent infinite loops
     *
     * @var int
     * @access public
     */
    const MAX_CLEANUP_ITERATIONS = 100;
    
    /**
     * Static caches for performance optimization
     *
     * Stores frequently accessed data to reduce repeated calculations.
     *
     * @var array<string, mixed>
     * @access private
     * @static
     */
    private static $caches = [
        'client_ip' => null,
        'cloudflare_request' => null,
        'server_info' => null,
        'disabled_functions' => null,
        'upload_dir_info' => null,
        'file_permissions' => null,
        'wp_version_info' => null,
        'update_info' => null,
        'system_resources' => null,
        'sensitive_patterns' => null
    ];
    
    /**
     * Cache timestamps for expiration control
     *
     * @var array<string, int>
     * @access private
     * @static
     */
    private static $cache_timestamps = [];
    
    /**
     * Default configuration for various operations
     *
     * @var array<string, array<string, mixed>>
     * @access private
     * @static
     */
    private static $default_configs = [
        'ip_validation' => [
            'trust_cloudflare' => true,
            'validate_private' => true,
            'fallback_ip' => '0.0.0.0'
        ],
        'file_scan' => [
            'file_types' => ['php', 'js', 'html', 'htm'],
            'recursive' => true,
            'max_files' => 10000
        ],
        'security_headers' => [
            'timeout' => 10,
            'redirection' => 2,
            'cache_duration' => HOUR_IN_SECONDS
        ],
        'malware_patterns' => [
            '/base64_decode\(/i' => 'Base64 decoding function',
            '/eval\(/i' => 'Eval function usage',
            '/exec\(/i' => 'Exec function usage',
            '/system\(/i' => 'System function usage',
            '/shell_exec\(/i' => 'Shell execution function',
            '/passthru\(/i' => 'Pass-through execution',
            '/proc_open\(/i' => 'Process opening',
            '/popen\(/i' => 'Pipe opening',
            '/curl_exec\(/i' => 'cURL execution',
            '/file_get_contents\(/i' => 'Remote file inclusion',
            '/fopen\([\'"]http/i' => 'Remote file opening',
            '/<\?php\s+@?$[a-z_][a-z0-9_]*\s*=\s*@?$_[GETPOSTREQUEST]/i' => 'Direct superglobal assignment',
            '/gzinflate\(/i' => 'GZIP inflation (common in obfuscated code)',
            '/str_rot13\(/i' => 'ROT13 encoding (common in obfuscation)'
        ]
    ];
    
    /**
     * Precomputed patterns for performance optimization
     *
     * @var array<string, string|array<string>>
     * @access private
     * @static
     */
    private static $patterns = [
        'ipv4_cidr' => '/^(\d{1,3}\.){3}\d{1,3}\/\d{1,2}$/',
        'ipv6_cidr' => '/^[a-f0-9:]+(\/\d{1,3})?$/i',
        'dangerous_ext' => '/\.(php[3457]?|phtml|phar|inc|pl|py|cgi|asp|aspx|jsp|jar|exe|com|bat|cmd|sh|bin|dll|so|htaccess)$/i',
        'bot_patterns' => ['bot', 'crawler', 'spider', 'scraper', 'curl', 'wget', 'python', 'java', 'libwww', 'urllib', 'requests', 'httpunit', 'nutch', 'go-http-client', 'okhttp', 'apache-httpclient', 'facebook', 'twitter', 'linkedin', 'whatsapp', 'telegram']
    ];
    
    /**
     * Cloudflare IP ranges (cached for performance)
     *
     * @var array<string>|null
     * @access private
     * @static
     */
    private static $cloudflare_ranges = null;
    
    /**
     * Get client IP address with enhanced security and spoofing protection
     *
     * Supports Cloudflare headers validation and private IP filtering.
     * Caches result for performance.
     *
     * @param  array<string, mixed> $config Configuration options
     * @return string                      Client IP address or fallback IP
     * @access public
     * @static
     *
     * @example
     * $ip = Utils::get_client_ip([
     *     'trust_cloudflare' => true,
     *     'validate_private' => false
     * ]);
     */
    public static function get_client_ip($config = []) {
        // Return cached IP if available
        if (self::$caches['client_ip'] !== null) {
            return self::$caches['client_ip'];
        }
        
        // Fast config parsing
        $config = empty($config) ? self::$default_configs['ip_validation'] : 
                 array_merge(self::$default_configs['ip_validation'], $config);
        
        $trusted_headers = ['REMOTE_ADDR']; // Always trust REMOTE_ADDR

        // Only trust Cloudflare if we can verify it's actually Cloudflare
        if ($config['trust_cloudflare'] && self::is_cloudflare_request()) {
            array_unshift($trusted_headers, 'HTTP_CF_CONNECTING_IP');
        }

        foreach ($trusted_headers as $header) {
            if (!empty($_SERVER[$header])) {
                $ip_candidates = explode(',', $_SERVER[$header]);
                $ip = self::normalize_ip(trim($ip_candidates[0]));

                if (self::validate_ip($ip)) {
                    if ($header === 'REMOTE_ADDR' || !$config['validate_private'] || !self::is_private_ip($ip)) {
                        self::$caches['client_ip'] = $ip;
                        return $ip;
                    }
                }
            }
        }

        $fallback = self::is_cli() ? '127.0.0.1' : $config['fallback_ip'];
        self::$caches['client_ip'] = self::normalize_ip($fallback);
        return self::$caches['client_ip'];
    }

    /**
     * Normalize loopback/local aliases so the plugin treats localhost as one IP.
     *
     * @param  string $ip
     * @return string
     */
    public static function normalize_ip($ip) {
        $ip = trim((string) $ip);

        if ($ip === '::1' || $ip === '0:0:0:0:0:0:0:1' || strtolower($ip) === 'localhost') {
            return '127.0.0.1';
        }

        return $ip;
    }
    
    /**
     * Verify if request is actually from Cloudflare
     *
     * Validates REMOTE_ADDR against Cloudflare's IP ranges.
     * Caches result for performance.
     *
     * @return bool True if request is from Cloudflare
     * @access private
     * @static
     */
    private static function is_cloudflare_request() {
        if (self::$caches['cloudflare_request'] !== null) {
            return self::$caches['cloudflare_request'];
        }
        
        $remote_addr = $_SERVER['REMOTE_ADDR'] ?? '';
        
        // Lazy load Cloudflare ranges
        if (self::$cloudflare_ranges === null) {
            self::$cloudflare_ranges = [
                '173.245.48.0/20',
                '103.21.244.0/22',
                '103.22.200.0/22',
                '103.31.4.0/22',
                '141.101.64.0/18',
                '108.162.192.0/18',
                '190.93.240.0/20',
                '188.114.96.0/20',
                '197.234.240.0/22',
                '198.41.128.0/17',
                '162.158.0.0/15',
                '104.16.0.0/13',
                '104.24.0.0/14',
                '172.64.0.0/13',
                '131.0.72.0/22'
            ];
        }
        
        foreach (self::$cloudflare_ranges as $cf_ip) {
            if (self::ip_in_range($remote_addr, $cf_ip)) {
                self::$caches['cloudflare_request'] = true;
                return true;
            }
        }
        
        self::$caches['cloudflare_request'] = false;
        return false;
    }
    
    /**
     * Check if IP is in CIDR range with IPv6 support
     *
     * @param  string $ip   IP address to check
     * @param  string $cidr CIDR notation (e.g., 192.168.1.0/24)
     * @return bool         True if IP is in range
     * @access public
     * @static
     *
     * @example
     * $in_range = Utils::ip_in_range('192.168.1.5', '192.168.1.0/24');
     */
    public static function ip_in_range($ip, $cidr) {
        if (strpos($cidr, '/') === false) {
            return $ip === $cidr;
        }
        
        list($subnet, $mask) = explode('/', $cidr);
        
        // Handle IPv4
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $ip_long = ip2long($ip);
            $subnet_long = ip2long($subnet);
            
            if ($ip_long === false || $subnet_long === false) {
                return false;
            }
            
            $mask_long = -1 << (32 - (int)$mask);
            return ($ip_long & $mask_long) === ($subnet_long & $mask_long);
        }
        
        // Handle IPv6
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $ip_binary = inet_pton($ip);
            $subnet_binary = inet_pton($subnet);
            
            if ($ip_binary === false || $subnet_binary === false) {
                return false;
            }
            
            $mask_binary = self::ipv6_mask_to_binary((int)$mask);
            
            // Compare byte by byte
            for ($i = 0; $i < 16; $i++) {
                if ((ord($ip_binary[$i]) & ord($mask_binary[$i])) !== 
                    (ord($subnet_binary[$i]) & ord($mask_binary[$i]))) {
                    return false;
                }
            }
            
            return true;
        }
        
        return false;
    }
    
    /**
     * Convert IPv6 mask to binary string
     *
     * @param  int    $mask Prefix length (0-128)
     * @return string       Binary mask string (16 bytes)
     * @access private
     * @static
     */
    private static function ipv6_mask_to_binary($mask) {
        $mask = max(0, min(128, $mask));
        $binary = '';
        
        for ($i = 0; $i < 16; $i++) {
            $byte_mask = 0;
            if ($mask > 0) {
                if ($mask >= 8) {
                    $byte_mask = 0xFF;
                } else {
                    $byte_mask = (0xFF << (8 - $mask)) & 0xFF;
                }
                $mask -= 8;
            }
            $binary .= chr($byte_mask);
        }
        
        return $binary;
    }
    
    /**
     * Validate IP address with IPv6 support
     *
     * @param  string $ip IP address to validate
     * @return bool       True if valid IP
     * @access public
     * @static
     *
     * @example
     * $valid = Utils::validate_ip('192.168.1.1');
     */
    public static function validate_ip($ip) {
        return filter_var($ip, FILTER_VALIDATE_IP) !== false;
    }
    
    /**
     * Check if IP is private
     *
     * @param  string $ip IP address to check
     * @return bool       True if private IP
     * @access public
     * @static
     *
     * @example
     * $is_private = Utils::is_private_ip('192.168.1.1');
     */
    public static function is_private_ip($ip) {
        if (!self::validate_ip($ip)) {
            return true;
        }
        
        // Check for IPv4 private ranges
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }
        
        // Check for IPv6 private ranges
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }
        
        return false;
    }
    
    /**
     * Get user agent with sanitization
     *
     * Caches result for performance.
     *
     * @return string Sanitized user agent
     * @access public
     * @static
     *
     * @example
     * $ua = Utils::get_user_agent();
     */
    public static function get_user_agent() {
        static $cached_ua = null;
        
        if ($cached_ua === null) {
            $cached_ua = isset($_SERVER['HTTP_USER_AGENT']) ? 
                        sanitize_text_field($_SERVER['HTTP_USER_AGENT']) : 
                        'Unknown';
        }
        
        return $cached_ua;
    }
    
    /**
     * Get request URI with sanitization
     *
     * Caches result for performance.
     *
     * @return string Sanitized request URI
     * @access public
     * @static
     *
     * @example
     * $uri = Utils::get_request_uri();
     */
    public static function get_request_uri() {
        static $cached_uri = null;
        
        if ($cached_uri === null) {
            $cached_uri = isset($_SERVER['REQUEST_URI']) ? 
                         esc_url_raw($_SERVER['REQUEST_URI']) : 
                         '/';
        }
        
        return $cached_uri;
    }
    
    /**
     * Get request method with sanitization
     *
     * Caches result for performance.
     *
     * @return string Sanitized request method
     * @access public
     * @static
     *
     * @example
     * $method = Utils::get_request_method();
     */
    public static function get_request_method() {
        static $cached_method = null;
        
        if ($cached_method === null) {
            $cached_method = isset($_SERVER['REQUEST_METHOD']) ? 
                            sanitize_text_field($_SERVER['REQUEST_METHOD']) : 
                            'GET';
        }
        
        return $cached_method;
    }
    
    /**
     * Get server info with sensitive data filtering
     *
     * Includes capability checks for sensitive information.
     * Caches result for performance.
     *
     * @param  array<string, mixed> $config Configuration options
     * @return array<string, mixed>        Server information
     * @access public
     * @static
     *
     * @example
     * $server_info = Utils::get_server_info([
     *     'include_sensitive' => true,
     *     'capability_check' => true
     * ]);
     */
    public static function get_server_info($config = []) {
        // Check cache first
        $cache_key = 'server_info_' . serialize($config);
        if (isset(self::$caches[$cache_key])) {
            return self::$caches[$cache_key];
        }
        
        // Security: Capability check for sensitive information
        if (!empty($config['capability_check']) && !current_user_can('manage_options')) {
            $result = ['error' => 'Insufficient permissions'];
            self::$caches[$cache_key] = $result;
            return $result;
        }
        
        $server_info = [
            'php_version' => PHP_VERSION,
            'wp_version' => get_bloginfo('version'),
            'server_software' => isset($_SERVER['SERVER_SOFTWARE']) ? sanitize_text_field($_SERVER['SERVER_SOFTWARE']) : 'Unknown',
            'server_os' => PHP_OS,
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time'),
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size'),
            'allow_url_fopen' => ini_get('allow_url_fopen') ? 'Yes' : 'No'
        ];
        
        // Include sensitive info only if explicitly allowed
        if (!empty($config['include_sensitive']) && current_user_can('manage_options')) {
            $server_info['server_addr'] = $_SERVER['SERVER_ADDR'] ?? 'Unknown';
            $server_info['server_name'] = $_SERVER['SERVER_NAME'] ?? 'Unknown';
            $server_info['document_root'] = $_SERVER['DOCUMENT_ROOT'] ?? 'Unknown';
        }
        
        self::$caches[$cache_key] = $server_info;
        return $server_info;
    }
    
    /**
     * Format bytes to human readable format
     *
     * @param  int $size      Size in bytes
     * @param  int $precision Number of decimal places
     * @return string         Formatted size
     * @access public
     * @static
     *
     * @example
     * $formatted = Utils::format_bytes(1048576); // Returns '1 MB'
     */
    public static function format_bytes($size, $precision = 2) {
        if ($size <= 0) {
            return '0 B';
        }
        
        static $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $base = log($size) / log(1024);
        $pow = pow(1024, $base - floor($base));
        
        return round($pow, $precision) . ' ' . $units[floor($base)];
    }
    
    /**
     * Format time duration in human readable format
     *
     * @param  int $seconds Duration in seconds
     * @return string       Formatted duration
     * @access public
     * @static
     *
     * @example
     * $formatted = Utils::format_duration(3661); // Returns '1 hour, 1 minute'
     */
    public static function format_duration($seconds) {
        $seconds = (int)$seconds;
        
        if ($seconds < 60) {
            return sprintf(_n('%d second', '%d seconds', $seconds, 'subscriptionpro'), $seconds);
        } elseif ($seconds < 3600) {
            $minutes = floor($seconds / 60);
            return sprintf(_n('%d minute', '%d minutes', $minutes, 'subscriptionpro'), $minutes);
        } elseif ($seconds < 86400) {
            $hours = floor($seconds / 3600);
            return sprintf(_n('%d hour', '%d hours', $hours, 'subscriptionpro'), $hours);
        } else {
            $days = floor($seconds / 86400);
            return sprintf(_n('%d day', '%d days', $days, 'subscriptionpro'), $days);
        }
    }
    
    /**
     * Generate cryptographically secure random string
     *
     * Falls back to wp_rand() if random_int() is unavailable.
     *
     * @param  int  $length        Length of random string (default: 32)
     * @param  bool $special_chars Whether to include special characters
     * @return string              Random string
     * @access public
     * @static
     *
     * @example
     * $token = Utils::generate_random_string(64, true);
     */
    public static function generate_random_string($length = 32, $special_chars = false) {
        $length = max(1, $length);
        
        static $characters_nospecial = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        static $characters_withspecial = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ!@#$%^&*()_+-=[]{}|;:,.<>?';
        
        $characters = $special_chars ? $characters_withspecial : $characters_nospecial;
        $max = strlen($characters) - 1;
        $random_string = '';
        
        try {
            for ($i = 0; $i < $length; $i++) {
                $random_string .= $characters[random_int(0, $max)];
            }
        } catch (Exception $e) {
            // Fallback to wp_rand
            for ($i = 0; $i < $length; $i++) {
                $random_string .= $characters[wp_rand(0, $max)];
            }
        }
        
        return $random_string;
    }
    
    /**
     * Hash password securely using WordPress functions
     *
     * Wrapper for wp_hash_password() with additional validation.
     *
     * @param  string      $password Password to hash
     * @param  string|null $salt     Optional salt (WordPress handles internally)
     * @return array|false           Hash information or false on failure
     * @access public
     * @static
     *
     * @example
     * $hash_info = Utils::hash_password('secure_password123');
     */
    public static function hash_password($password, $salt = null) {
        if (!is_string($password) || empty($password)) {
            return false;
        }
        
        return [
            'hash' => wp_hash_password($password),
            'salt' => '' // WordPress handles salting internally
        ];
    }
    
    /**
     * Verify password using WordPress functions
     *
     * Wrapper for wp_check_password() with additional validation.
     *
     * @param  string      $password Plain text password
     * @param  string      $hash     Password hash
     * @param  string|null $salt     Optional salt (WordPress handles internally)
     * @return bool                  True if password matches hash
     * @access public
     * @static
     *
     * @example
     * $is_valid = Utils::verify_password('password123', '$P$Bhashedpassword');
     */
    public static function verify_password($password, $hash, $salt = null) {
        if (!is_string($password) || !is_string($hash)) {
            return false;
        }
        
        return wp_check_password($password, $hash);
    }
    
    /**
     * Sanitize filename with enhanced security
     *
     * Wrapper for sanitize_file_name() with fallback.
     *
     * @param  string $filename Filename to sanitize
     * @return string           Sanitized filename
     * @access public
     * @static
     *
     * @example
     * $safe_name = Utils::sanitize_filename('../../../etc/passwd');
     */
    public static function sanitize_filename($filename) {
        if (!is_string($filename) || empty($filename)) {
            return 'file_' . time();
        }
        
        $sanitized = sanitize_file_name($filename);
        
        return !empty($sanitized) ? $sanitized : 'file_' . time();
    }
    
    /**
     * Delete directory recursively with security validation
     *
     * Prevents deletion of protected directories and uses
     * WordPress filesystem API when available.
     *
     * @param  string               $dir    Directory to delete
     * @param  array<string, mixed> $config Configuration options
     * @return bool                         True if successful
     * @access public
     * @static
     *
     * @example
     * $success = Utils::delete_directory('/tmp/old_logs', [
     *     'allow_wp_filesystem' => true,
     *     'max_iterations' => 50
     * ]);
     */
    public static function delete_directory($dir, $config = []) {
        // Security: Validate path to prevent directory traversal
        if (!is_string($dir) || empty($dir)) {
            return false;
        }
        
        $real_dir = realpath($dir);
        if ($real_dir === false) {
            return false;
        }
        
        // Prevent deletion of important directories
        $protected_dirs = [
            ABSPATH,
            WP_CONTENT_DIR,
            WP_PLUGIN_DIR,
            get_theme_root()
        ];
        
        foreach ($protected_dirs as $protected_dir) {
            $real_protected = realpath($protected_dir);
            if ($real_protected && strpos($real_dir, $real_protected) === 0) {
                // Only allow deletion within uploads directory for safety
                $upload_dir = wp_upload_dir();
                $real_upload = realpath($upload_dir['basedir']);
                if (!$real_upload || strpos($real_dir, $real_upload) !== 0) {
                    return false;
                }
            }
        }
        
        if (!is_dir($real_dir)) {
            return false;
        }
        
        // Use WordPress filesystem API when available
        if (empty($config['allow_wp_filesystem']) || $config['allow_wp_filesystem']) {
            global $wp_filesystem;
            if ($wp_filesystem) {
                return $wp_filesystem->delete($real_dir, true);
            }
        }
        
        // Fallback to direct file operations
        $files = @scandir($real_dir);
        if ($files === false) {
            return false;
        }
        
        $files = array_diff($files, ['.', '..']);
        $success = true;
        $max_iterations = $config['max_iterations'] ?? self::MAX_CLEANUP_ITERATIONS;
        $iteration = 0;
        
        foreach ($files as $file) {
            // Prevent infinite loops
            if (++$iteration > $max_iterations) {
                self::log_security_event('delete_directory_timeout', 'Directory deletion exceeded maximum iterations', [
                    'directory' => $real_dir,
                    'iterations' => $iteration
                ], 'warning');
                break;
            }
            
            $path = $real_dir . DIRECTORY_SEPARATOR . $file;
            
            if (is_dir($path)) {
                $success = self::delete_directory($path, $config) && $success;
            } else {
                $success = @unlink($path) && $success;
            }
        }
        
        return $success && @rmdir($real_dir);
    }
    
    /**
     * Check if function is available (not disabled)
     *
     * @param  string $function_name Function name to check
     * @return bool                  True if function is available
     * @access public
     * @static
     *
     * @example
     * $available = Utils::is_function_available('exec');
     */
    public static function is_function_available($function_name) {
        if (!is_string($function_name)) {
            return false;
        }
        
        if (self::$caches['disabled_functions'] === null) {
            $disabled = ini_get('disable_functions');
            self::$caches['disabled_functions'] = $disabled ? 
                array_map('trim', explode(',', $disabled)) : 
                [];
        }
        
        return function_exists($function_name) && 
               !in_array($function_name, self::$caches['disabled_functions']);
    }
    
    /**
     * Check if running in CLI mode
     *
     * @return bool True if running in CLI mode
     * @access public
     * @static
     *
     * @example
     * if (Utils::is_cli()) {
     *     echo "Running from command line\n";
     * }
     */
    public static function is_cli() {
        static $is_cli = null;
        
        if ($is_cli === null) {
            $is_cli = php_sapi_name() === 'cli' || (defined('WP_CLI') && WP_CLI);
        }
        
        return $is_cli;
    }
    
    /**
     * Get WordPress upload directory info
     *
     * Caches result for performance.
     *
     * @return array<string, mixed> Upload directory information
     * @access public
     * @static
     *
     * @example
     * $upload_info = Utils::get_upload_dir_info();
     */
    public static function get_upload_dir_info() {
        if (self::$caches['upload_dir_info'] !== null) {
            return self::$caches['upload_dir_info'];
        }
        
        $upload_dir = wp_upload_dir();
        
        self::$caches['upload_dir_info'] = [
            'path' => $upload_dir['path'] ?? '',
            'url' => $upload_dir['url'] ?? '',
            'basedir' => $upload_dir['basedir'] ?? '',
            'baseurl' => $upload_dir['baseurl'] ?? '',
            'subdir' => $upload_dir['subdir'] ?? '',
            'writable' => wp_is_writable($upload_dir['basedir'] ?? '')
        ];
        
        return self::$caches['upload_dir_info'];
    }
    public static function get_data_storage_directory($sub_directory){
        $sub_directory = $sub_directory ?? '';
        $upload_dir = wp_upload_dir();
        $subscriptionpro_dir = trailingslashit($upload_dir['basedir']) . 'subscriptionpro'.'/'.$sub_directory;
        return $subscriptionpro_dir;
    }
    /**
     * Check WordPress file permissions with security filtering
     *
     * Includes capability checks for sensitive information.
     *
     * @param  array<string, mixed> $config Configuration options
     * @return array<string, mixed>        File permission checks
     * @access public
     * @static
     *
     * @example
     * $perms = Utils::check_file_permissions(['capability_check' => true]);
     */
    public static function check_file_permissions($config = []) {
        // Security: Capability check
        if (!empty($config['capability_check']) && !current_user_can('manage_options')) {
            return ['error' => 'Insufficient permissions'];
        }
        
        $cache_key = 'file_permissions_' . serialize($config);
        if (isset(self::$caches[$cache_key])) {
            return self::$caches[$cache_key];
        }
        
        $checks = [];
        
        // WordPress root
        $checks['wp_root'] = [
            'path' => ABSPATH,
            'writable' => wp_is_writable(ABSPATH),
            'recommended' => '755'
        ];
        
        // wp-config.php
        if (empty($config['check_critical_files']) || $config['check_critical_files']) {
            $wp_config = ABSPATH . 'wp-config.php';
            if (file_exists($wp_config)) {
                $checks['wp_config'] = [
                    'path' => $wp_config,
                    'permissions' => substr(sprintf('%o', fileperms($wp_config)), -3),
                    'writable' => wp_is_writable($wp_config),
                    'recommended' => '600'
                ];
            }
            
            // .htaccess
            $htaccess = ABSPATH . '.htaccess';
            if (file_exists($htaccess)) {
                $checks['htaccess'] = [
                    'path' => $htaccess,
                    'permissions' => substr(sprintf('%o', fileperms($htaccess)), -3),
                    'writable' => wp_is_writable($htaccess),
                    'recommended' => '644'
                ];
            }
        }
        
        // wp-content
        $checks['wp_content'] = [
            'path' => WP_CONTENT_DIR,
            'permissions' => substr(sprintf('%o', fileperms(WP_CONTENT_DIR)), -3),
            'writable' => wp_is_writable(WP_CONTENT_DIR),
            'recommended' => '755'
        ];
        
        // uploads
        $upload_dir = self::get_upload_dir_info();
        $checks['uploads'] = [
            'path' => $upload_dir['basedir'],
            'permissions' => file_exists($upload_dir['basedir']) ? 
                           substr(sprintf('%o', fileperms($upload_dir['basedir'])), -3) : 
                           'N/A',
            'writable' => $upload_dir['writable'],
            'recommended' => '755'
        ];
        
        self::$caches[$cache_key] = $checks;
        return $checks;
    }
    
    /**
     * Check if site is using HTTPS
     *
     * @return bool True if using HTTPS
     * @access public
     * @static
     *
     * @example
     * if (Utils::is_https()) {
     *     echo "Site is using HTTPS";
     * }
     */
    public static function is_https() {
        static $is_https = null;
        
        if ($is_https === null) {
            $is_https = is_ssl();
        }
        
        return $is_https;
    }
    
    /**
     * Get WordPress version info
     *
     * Includes update checks with capability validation.
     *
     * @param  array<string, mixed> $config Configuration options
     * @return array<string, mixed>        WordPress version information
     * @access public
     * @static
     *
     * @example
     * $wp_info = Utils::get_wp_version_info([
     *     'check_updates' => true,
     *     'capability_check' => true
     * ]);
     */
    public static function get_wp_version_info($config = []) {
        $cache_key = 'wp_version_info_' . serialize($config);
        if (isset(self::$caches[$cache_key])) {
            return self::$caches[$cache_key];
        }
        
        global $wp_version;
        
        // Security: Capability check for update information
        if (!empty($config['capability_check']) && !current_user_can('update_core')) {
            $info = [
                'current' => $wp_version ?? 'Unknown',
                'latest' => $wp_version ?? 'Unknown', // Don't reveal latest version
                'outdated' => false,
                'version_hidden' => self::is_wp_version_hidden()
            ];
            self::$caches[$cache_key] = $info;
            return $info;
        }
        
        // Get latest WordPress version from API if enabled
        $latest_version = empty($config['check_updates']) || $config['check_updates'] ? 
                         self::get_latest_wp_version() : 
                         ($wp_version ?? 'Unknown');
        
        $info = [
            'current' => $wp_version ?? 'Unknown',
            'latest' => $latest_version,
            'outdated' => version_compare($wp_version ?? '0.0.0', $latest_version, '<'),
            'version_hidden' => self::is_wp_version_hidden()
        ];
        
        self::$caches[$cache_key] = $info;
        return $info;
    }
    
    /**
     * Get latest WordPress version with improved error handling
     *
     * @return string Latest WordPress version
     * @access private
     * @static
     */
    private static function get_latest_wp_version() {
        // Security: Capability check
        if (!current_user_can('update_core')) {
            return get_bloginfo('version') ?? 'Unknown';
        }
        
        $version = CacheManager::get_instance()->get('subscriptionpro_latest_wp_version', 'short');
        
        if ($version === false) {
            $response = wp_remote_get('https://api.wordpress.org/core/version-check/1.7/', [
                'timeout' => 10,
                'user-agent' => 'WordPress/' . (get_bloginfo('version') ?? 'Unknown') . '; ' . home_url()
            ]);
            
            if (is_wp_error($response)) {
                // Log the error only in debug mode to prevent log flooding
                if (self::is_debug_mode()) {
                    error_log('Ultraguard Pro: Failed to fetch WordPress version: ' . $response->get_error_message());
                }
                $version = get_bloginfo('version') ?? 'Unknown';
            } else {
                $body = wp_remote_retrieve_body($response);
                $data = json_decode($body, true);
                
                if (isset($data['offers'][0]['version'])) {
                    $version = $data['offers'][0]['version'];
                    CacheManager::get_instance()->set('subscriptionpro_latest_wp_version', $version, 'short');
                } else {
                    $version = get_bloginfo('version') ?? 'Unknown';
                }
            }
        }
        
        return $version;
    }
    
    /**
     * Check if WordPress version is hidden
     *
     * @return bool True if version is hidden
     * @access private
     * @static
     */
    private static function is_wp_version_hidden() {
        static $is_hidden = null;
        
        if ($is_hidden === null) {
            // Check if generator tag is removed
            $has_generator = has_action('wp_head', 'wp_generator');
            
            // Check if version is removed from scripts/styles
            $has_version_removal = has_filter('script_loader_src', 'wp_remove_version_from_scripts') || 
                                  has_filter('style_loader_src', 'wp_remove_version_from_styles');
            
            $is_hidden = !$has_generator || $has_version_removal;
        }
        
        return $is_hidden;
    }
    
    /**
     * Get plugin/theme update info with capability checks
     *
     * @param  array<string, mixed> $config Configuration options
     * @return array<string, mixed>        Update information
     * @access public
     * @static
     *
     * @example
     * $updates = Utils::get_update_info([
     *     'check_plugins' => true,
     *     'check_themes' => true
     * ]);
     */
    public static function get_update_info($config = []) {
        $cache_key = 'update_info_' . serialize($config);
        if (isset(self::$caches[$cache_key])) {
            return self::$caches[$cache_key];
        }
        
        $info = [
            'plugins' => ['total' => 0, 'updates' => []],
            'themes' => ['total' => 0, 'updates' => []],
            'wordpress' => ['update_available' => false]
        ];
        
        // Check plugin updates
        if (empty($config['check_plugins']) || $config['check_plugins']) {
            if (current_user_can('update_plugins')) {
                $plugin_updates = get_site_transient('update_plugins');
                $info['plugins'] = [
                    'total' => $plugin_updates ? count($plugin_updates->response ?? []) : 0,
                    'updates' => $plugin_updates->response ?? []
                ];
            }
        }
        
        // Check theme updates
        if (empty($config['check_themes']) || $config['check_themes']) {
            if (current_user_can('update_themes')) {
                $theme_updates = get_site_transient('update_themes');
                $info['themes'] = [
                    'total' => $theme_updates ? count($theme_updates->response ?? []) : 0,
                    'updates' => $theme_updates->response ?? []
                ];
            }
        }
        
        // Check WordPress updates
        if (empty($config['check_wordpress']) || $config['check_wordpress']) {
            if (current_user_can('update_core')) {
                $info['wordpress']['update_available'] = function_exists('get_core_updates') ? 
                    !empty(get_core_updates()) : 
                    false;
            }
        }
        
        self::$caches[$cache_key] = $info;
        return $info;
    }
    
    /**
     * Check if user enumeration is possible without making live requests
     *
     * @param  array<string, mixed> $config Configuration options
     * @return array<string, mixed>        User enumeration check results
     * @access public
     * @static
     *
     * @example
     * $enum_check = Utils::check_user_enumeration([
     *     'check_authors' => true,
     *     'check_permalinks' => true
     * ]);
     */
    public static function check_user_enumeration($config = []) {
        $check_authors = empty($config['check_authors']) || $config['check_authors'];
        $check_permalinks = empty($config['check_permalinks']) || $config['check_permalinks'];
        
        $vulnerable = false;
        $reason = 'No published authors or permalinks disabled';
        
        // Check if there are any published authors
        if ($check_authors) {
            $authors = get_users([
                'who' => 'authors',
                'has_published_posts' => true,
                'number' => 1
            ]);
            
            // If there are authors and author archives are enabled, it might be enumerable
            $vulnerable = !empty($authors);
        }
        
        // Check if permalinks are enabled (affects enumeration ease)
        if ($check_permalinks && $vulnerable) {
            $vulnerable = $vulnerable && get_option('permalink_structure');
            $reason = $vulnerable ? 
                'Author archives are accessible with pretty permalinks' : 
                'Author archives accessible but with obscure URLs';
        }
        
        return [
            'vulnerable' => $vulnerable,
            'reason' => $reason
        ];
    }
    
    /**
     * Check if XML-RPC is enabled using WordPress detection
     *
     * @return array<string, mixed> XML-RPC status
     * @access public
     * @static
     *
     * @example
     * $xmlrpc_status = Utils::check_xmlrpc_status();
     */
    public static function check_xmlrpc_status() {
        static $xmlrpc_status = null;
        
        if ($xmlrpc_status === null) {
            $xmlrpc_status = [
                'enabled' => defined('XMLRPC_REQUEST') || has_action('xmlrpc_enabled'),
                'response_code' => null
            ];
        }
        
        return $xmlrpc_status;
    }
    
    /**
     * Validate email address using WordPress function
     *
     * @param  string $email Email address to validate
     * @return bool          True if valid email
     * @access public
     * @static
     *
     * @example
     * $valid = Utils::validate_email('test@example.com');
     */
    public static function validate_email($email) {
        return is_email($email) !== false;
    }
    
    /**
     * Validate URL with enhanced security
     *
     * @param  string $url URL to validate
     * @return bool        True if valid URL
     * @access public
     * @static
     *
     * @example
     * $valid = Utils::validate_url('https://example.com');
     */
    public static function validate_url($url) {
        if (!is_string($url) || empty($url)) {
            return false;
        }
        
        return filter_var($url, FILTER_VALIDATE_URL) !== false;
    }
    
    /**
     * Get country from IP with improved implementation
     *
     * Supports Cloudflare headers and WordPress geo-location.
     *
     * @param  string               $ip     IP address
     * @param  array<string, mixed> $config Configuration options
     * @return string                       Country code or 'XX' for unknown/private
     * @access public
     * @static
     *
     * @example
     * $country = Utils::get_country_from_ip('8.8.8.8', [
     *     'trust_cloudflare' => true,
     *     'use_wp_geo' => true
     * ]);
     */
    public static function get_country_from_ip($ip, $config = []) {
        // Security: Validate IP first
        if (!self::validate_ip($ip) || self::is_private_ip($ip)) {
            return 'XX'; // Unknown/Private
        }

        // 1. Cloudflare header (fastest, zero cost)
        $trust_cloudflare = empty($config['trust_cloudflare']) || $config['trust_cloudflare'];
        if ($trust_cloudflare && isset($_SERVER['HTTP_CF_IPCOUNTRY']) && self::is_cloudflare_request()) {
            $country = strtoupper(sanitize_text_field($_SERVER['HTTP_CF_IPCOUNTRY']));
            if (strlen($country) === 2 && ctype_alpha($country)) {
                return $country;
            }
        }

        // 2. WordPress built-in geo (WP 5.9+)
        $use_wp_geo = empty($config['use_wp_geo']) || $config['use_wp_geo'];
        if ($use_wp_geo && function_exists('wp_get_ip_geolocation')) {
            $geo = wp_get_ip_geolocation($ip);
            if (!empty($geo['country_code']) && is_string($geo['country_code'])) {
                return strtoupper(substr(sanitize_text_field($geo['country_code']), 0, 2));
            }
        }

        // 3. Transient cache
        $transient_key = 'subscriptionpro_geo_' . md5($ip);
        $cached = CacheManager::get_instance()->get_db($transient_key);
        if ($cached !== false) {
            return (string) $cached;
        }

        // 4. Bundled geolocation_data.json (exact IP match for known threat IPs)
        $bundled = self::lookup_bundled_geo($ip);
        if ($bundled !== null) {
            CacheManager::get_instance()->set($transient_key, $bundled, 'asset');
            return $bundled;
        }

        // 5. ip-api.com (free, 1000 req/month without key, no personal data sent)
        $skip_external = !empty($config['skip_external']) || (defined('ULTRAGUARD_SKIP_EXTERNAL_GEO') && ULTRAGUARD_SKIP_EXTERNAL_GEO);
        if (!$skip_external) {
            $country = self::fetch_geo_from_ipapi($ip);
            if ($country !== null) {
                CacheManager::get_instance()->set($transient_key, $country, 'asset');
                return $country;
            }
        }

        // Cache unknown result for 1 hour to avoid repeated failures
        CacheManager::get_instance()->set($transient_key, 'XX', 'asset');
        return 'XX';
    }

    /**
     * Lookup IP in bundled geolocation_data.json.
     * Returns 2-letter country code or null if not found.
     */
    private static function lookup_bundled_geo($ip) {
        static $bundled_data = null;

        if ($bundled_data === null) {
            $json_file = defined('SUBSCRIPTIONPRO_DIR')
                ? SUBSCRIPTIONPRO_DIR . 'assets/json/geolocation_data.json'
                : plugin_dir_path(dirname(dirname(__FILE__))) . 'assets/json/geolocation_data.json';

            if (file_exists($json_file)) {
                $raw = file_get_contents($json_file);
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    // Index by ip_address for O(1) lookup
                    $bundled_data = [];
                    foreach ($decoded as $entry) {
                        if (!empty($entry['ip_address'])) {
                            $bundled_data[$entry['ip_address']] = strtoupper($entry['country_code'] ?? 'XX');
                        }
                    }
                } else {
                    $bundled_data = [];
                }
            } else {
                $bundled_data = [];
            }
        }

        return $bundled_data[$ip] ?? null;
    }

    /**
     * Fetch country code from ip-api.com (free tier, no API key needed).
     * Returns 2-letter code or null on failure.
     */
    private static function fetch_geo_from_ipapi($ip) {
        // Only query public, non-reserved IPs
        $response = wp_remote_get(
            'http://ip-api.com/json/' . rawurlencode($ip) . '?fields=status,countryCode',
            [
                'timeout'   => 3,
                'sslverify' => false,
                'headers'   => ['Accept' => 'application/json'],
            ]
        );

        if (is_wp_error($response)) {
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            return null;
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if (!is_array($data) || ($data['status'] ?? '') !== 'success') {
            return null;
        }

        $country = strtoupper(sanitize_text_field($data['countryCode'] ?? ''));
        return (strlen($country) === 2 && ctype_alpha($country)) ? $country : null;
    }
    
    /**
     * Check if request is from bot/crawler
     *
     * @param  string|null $user_agent User agent string (null to use current)
     * @return bool                    True if bot request
     * @access public
     * @static
     *
     * @example
     * $is_bot = Utils::is_bot_request();
     * // Or with custom user agent
     * $is_bot = Utils::is_bot_request('Googlebot/2.1');
     */
    public static function is_bot_request($user_agent = null) {
        $user_agent = $user_agent ?? self::get_user_agent();
        
        if (!is_string($user_agent)) {
            return false;
        }
        
        $user_agent_lower = strtolower($user_agent);
        
        foreach (self::$patterns['bot_patterns'] as $pattern) {
            if (strpos($user_agent_lower, $pattern) !== false) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Get memory usage info with percentage calculation
     *
     * @return array<string, mixed> Memory information
     * @access public
     * @static
     *
     * @example
     * $memory = Utils::get_memory_info();
     * echo "Current: {$memory['current_formatted']}";
     * echo "Usage: {$memory['usage_percentage']}%";
     */
    public static function get_memory_info() {
        $current = memory_get_usage(true);
        $peak = memory_get_peak_usage(true);
        $limit = ini_get('memory_limit') ?? '128M';
        
        // Calculate percentage usage
        $limit_bytes = self::convert_to_bytes($limit);
        
        // Handle unlimited memory
        if ($limit_bytes === -1) {
            $usage_percentage = 0;
            $limit_formatted = 'Unlimited';
        } else {
            $usage_percentage = $limit_bytes > 0 ? round(($current / $limit_bytes) * 100, 2) : 0;
            $limit_formatted = $limit;
        }
        
        return [
            'current' => $current,
            'peak' => $peak,
            'limit' => $limit_formatted,
            'limit_bytes' => $limit_bytes,
            'usage_percentage' => $usage_percentage,
            'current_formatted' => self::format_bytes($current),
            'peak_formatted' => self::format_bytes($peak)
        ];
    }
    
    /**
     * Convert memory limit string to bytes with enhanced parsing
     *
     * @param  string $memory_limit Memory limit string
     * @return int                  Memory limit in bytes (-1 for unlimited)
     * @access private
     * @static
     */
    private static function convert_to_bytes($memory_limit) {
        if ($memory_limit === '-1') {
            return -1; // Unlimited
        }
        
        $value = (int) preg_replace('/[^0-9]/', '', $memory_limit);
        $unit = strtoupper(preg_replace('/[^a-zA-Z]/', '', $memory_limit));
        
        switch ($unit) {
            case 'G':
                return $value * 1024 * 1024 * 1024;
            case 'M':
                return $value * 1024 * 1024;
            case 'K':
                return $value * 1024;
            default:
                return $value;
        }
    }
    
    /**
     * Check if running in debug mode
     *
     * @return bool True if debug mode enabled
     * @access public
     * @static
     *
     * @example
     * if (Utils::is_debug_mode()) {
     *     error_log('Debug information');
     * }
     */
    public static function is_debug_mode() {
        static $debug_mode = null;
        
        if ($debug_mode === null) {
            $debug_mode = defined('WP_DEBUG') && WP_DEBUG;
        }
        
        return $debug_mode;
    }
    
    /**
     * Get timezone info
     *
     * @return array<string, mixed> Timezone information
     * @access public
     * @static
     *
     * @example
     * $tz = Utils::get_timezone_info();
     * echo "Current time: {$tz['current_time']}";
     */
    public static function get_timezone_info() {
        static $timezone_info = null;
        
        if ($timezone_info === null) {
            $timezone_string = get_option('timezone_string') ?? '';
            $gmt_offset = get_option('gmt_offset') ?? 0;
            
            $timezone_info = [
                'timezone_string' => $timezone_string,
                'gmt_offset' => $gmt_offset,
                'current_time' => current_time('mysql'),
                'utc_time' => gmdate('Y-m-d H:i:s')
            ];
        }
        
        return $timezone_info;
    }
    
    /**
     * Create secure hash
     *
     * @param  mixed  $data Data to hash
     * @param  string $algo Hash algorithm (default: sha256)
     * @return string       Hash value
     * @access public
     * @static
     *
     * @example
     * $hash = Utils::create_hash('sensitive_data', 'sha512');
     */
    public static function create_hash($data, $algo = 'sha256') {
        if (is_array($data) || is_object($data)) {
            $data = serialize($data);
        }
        
        if (!is_string($data)) {
            $data = strval($data);
        }
        
        // Validate algorithm
        static $allowed_algos = null;
        if ($allowed_algos === null) {
            $allowed_algos = hash_algos();
        }
        
        if (!in_array($algo, $allowed_algos)) {
            $algo = 'sha256';
        }
        
        return hash($algo, $data);
    }
    
    /**
     * Generate nonce (WordPress default 24-hour expiration)
     *
     * @param  string $action Nonce action
     * @return string         Nonce token
     * @access public
     * @static
     *
     * @example
     * $nonce = Utils::generate_nonce('delete_post_123');
     */
    public static function generate_nonce($action) {
        return wp_create_nonce($action ?? 'default_action');
    }
    
    /**
     * Verify nonce (using WordPress core functions)
     *
     * @param  string $nonce  Nonce to verify
     * @param  string $action Nonce action
     * @return bool           True if nonce is valid
     * @access public
     * @static
     *
     * @example
     * $valid = Utils::verify_nonce($_POST['_wpnonce'], 'delete_post_123');
     */
    public static function verify_nonce($nonce, $action) {
        return wp_verify_nonce($nonce ?? '', $action ?? 'default_action');
    }
    
    /**
     * Safe redirect using WordPress functions
     *
     * @param  string $location Redirect location
     * @param  int    $status   HTTP status code (default: 302)
     * @return void
     * @access public
     * @static
     *
     * @example
     * Utils::safe_redirect('https://example.com', 301);
     */
    public static function safe_redirect($location, $status = 302) {
        $location = wp_sanitize_redirect($location ?? home_url());
        $location = wp_validate_redirect($location, home_url());
        
        wp_redirect($location, (int)$status);
        exit;
    }
    
    /**
     * Get current URL with sanitization
     *
     * @return string Current URL
     * @access public
     * @static
     *
     * @example
     * $current_url = Utils::get_current_url();
     */
    public static function get_current_url() {
        static $current_url = null;
        
        if ($current_url === null) {
            $protocol = self::is_https() ? 'https://' : 'http://';
            $host = $_SERVER['HTTP_HOST'] ?? '';
            $uri = $_SERVER['REQUEST_URI'] ?? '';
            
            $current_url = esc_url_raw($protocol . $host . $uri);
        }
        
        return $current_url;
    }
    
    /**
     * Log security event using Logger class
     *
     * @param  string               $event_type Event type
     * @param  string               $message    Log message
     * @param  array<string, mixed> $data       Additional data
     * @param  string               $level      Log level (debug, info, warning, error)
     * @return bool                             True if logged successfully
     * @access public
     * @static
     *
     * @example
     * Utils::log_security_event(
     *     'failed_login',
     *     'Failed login attempt',
     *     ['username' => 'admin', 'ip' => '192.168.1.1'],
     *     'warning'
     * );
     */
    public static function log_security_event($event_type, $message, $data = [], $level = 'info') {
        // Security: Validate input
        if (!is_string($event_type) || !is_string($message)) {
            return false;
        }
        
        // Sanitize data before logging
        $sanitized_data = self::sanitize_log_data($data ?? []);
        
        $result = false;

        try {
            $logger = Logger::get_instance();
            
            // Map level to Logger method
            switch ($level) {
                case 'error':
                    $result = $logger->error($message, array_merge($sanitized_data, ['event_type' => $event_type]));
                    break;
                case 'warning':
                    $result = $logger->warning($message, array_merge($sanitized_data, ['event_type' => $event_type]));
                    break;
                case 'debug':
                    $result = $logger->debug($message, array_merge($sanitized_data, ['event_type' => $event_type]));
                    break;
                case 'info':
                default:
                    $result = $logger->info($message, array_merge($sanitized_data, ['event_type' => $event_type]));
                    break;
            }
        } catch (Exception $e) {
            // Fallback to error_log if Logger fails
            if (self::is_debug_mode()) {
                error_log("Ultraguard Pro Security Event [$event_type]: $message - " . json_encode($sanitized_data));
            }
            return false;
        }

        do_action('subscriptionpro_utils/security_event', sanitize_key((string) $event_type), sanitize_text_field((string) $message), $sanitized_data, sanitize_key((string) $level));

        return $result;
    }
    
    /**
     * Sanitize data for logging to prevent sensitive information exposure
     *
     * @param  array<string, mixed> $data Data to sanitize
     * @return array<string, mixed>       Sanitized data
     * @access private
     * @static
     */
    private static function sanitize_log_data($data) {
        if (!is_array($data) || empty($data)) {
            return [];
        }
        
        if (self::$caches['sensitive_patterns'] === null) {
            self::$caches['sensitive_patterns'] = apply_filters('subscriptionpro_sensitive_log_keys', [
                'password', 'pass', 'pwd', 'secret', 'key', 'token', 'auth', 'nonce'
            ]);
        }
        
        $sanitized = [];
        
        foreach ($data as $key => $value) {
            $key_lower = strtolower($key);
            
            // Check if key contains sensitive information
            $is_sensitive = false;
            foreach (self::$caches['sensitive_patterns'] as $sensitive_key) {
                if (strpos($key_lower, $sensitive_key) !== false) {
                    $is_sensitive = true;
                    break;
                }
            }
            
            if ($is_sensitive) {
                $sanitized[$key] = '***REDACTED***';
            } elseif (is_string($value)) {
                $sanitized[$key] = sanitize_text_field($value);
            } elseif (is_array($value)) {
                $sanitized[$key] = self::sanitize_log_data($value);
            } else {
                $sanitized[$key] = $value;
            }
        }
        
        return $sanitized;
    }
    
    /**
     * Validate file path to prevent directory traversal attacks
     *
     * @param  string      $file_path       The file path to validate
     * @param  string|null $base_directory Optional base directory to restrict within
     * @return string|bool                  Validated absolute path or false if invalid
     * @access public
     * @static
     *
     * @example
     * $valid_path = Utils::validate_file_path(
     *     '../wp-config.php',
     *     WP_CONTENT_DIR
     * );
     */
    public static function validate_file_path($file_path, $base_directory = null) {
        if (!is_string($file_path) || empty(trim($file_path))) {
            return false;
        }
        
        // Sanitize the file path
        $file_path = sanitize_text_field($file_path);
        
        // Convert to absolute path
        $absolute_path = realpath($file_path);
        if ($absolute_path === false) {
            // If realpath fails, try to construct absolute path
            if (strpos($file_path, '/') === 0 || preg_match('/^[a-zA-Z]:\\\\/', $file_path)) {
                $absolute_path = $file_path;
            } else {
                $absolute_path = ABSPATH . $file_path;
            }
            
            $absolute_path = realpath($absolute_path);
            if ($absolute_path === false) {
                return false;
            }
        }
        
        // Security: Prevent directory traversal
        if (strpos($absolute_path, '..') !== false) {
            return false;
        }
        
        // Security: Restrict to base directory if specified
        if ($base_directory !== null) {
            $base_directory = realpath($base_directory);
            if ($base_directory === false) {
                return false;
            }
            
            if (strpos($absolute_path, $base_directory) !== 0) {
                return false;
            }
        }
        
        // Security: Restrict to WordPress installation directory
        $wp_content_dir = realpath(WP_CONTENT_DIR);
        $wp_plugin_dir = realpath(WP_PLUGIN_DIR);
        $wp_theme_dir = realpath(get_theme_root());
        $wp_uploads_dir = realpath(wp_upload_dir()['basedir']);
        
        $allowed_dirs = [
            $wp_content_dir,
            $wp_plugin_dir,
            $wp_theme_dir,
            $wp_uploads_dir,
            realpath(ABSPATH)
        ];
        
        foreach ($allowed_dirs as $allowed_dir) {
            if ($allowed_dir && strpos($absolute_path, $allowed_dir) === 0) {
                return $absolute_path;
            }
        }
        
        return false;
    }

    /**
     * Get file hash for integrity checking
     *
     * @param  string $file_path Path to file
     * @param  string $algorithm Hash algorithm (default: sha256)
     * @return string|false      File hash or false on error
     * @access public
     * @static
     *
     * @example
     * $hash = Utils::get_file_hash('/path/to/file.php', 'sha256');
     */
    public static function get_file_hash($file_path, $algorithm = 'sha256') {
        $valid_path = self::validate_file_path($file_path);
        if (!$valid_path || !file_exists($valid_path)) {
            return false;
        }
        
        // Validate algorithm
        static $allowed_algorithms = null;
        if ($allowed_algorithms === null) {
            $allowed_algorithms = hash_algos();
        }
        
        if (!in_array($algorithm, $allowed_algorithms)) {
            $algorithm = 'sha256';
        }
        
        return hash_file($algorithm, $valid_path);
    }

    /**
     * Check if file extension is safe for upload
     *
     * @param  string $filename File name to check
     * @return bool             True if safe, false if dangerous
     * @access public
     * @static
     *
     * @example
     * $safe = Utils::is_safe_file_extension('malicious.php.gif');
     */
    public static function is_safe_file_extension($filename) {
        if (!is_string($filename) || empty($filename)) {
            return false;
        }
        
        return !preg_match(self::$patterns['dangerous_ext'], $filename);
    }

    /**
     * Get disk usage percentage
     *
     * Requires administrator permissions.
     *
     * @return float Disk usage percentage
     * @access public
     * @static
     *
     * @example
     * $usage = Utils::get_disk_usage_percentage();
     * if ($usage > 90) {
     *     echo "Disk space is running low!";
     * }
     */
    public static function get_disk_usage_percentage() {
        // Security: Capability check
        if (!current_user_can('manage_options')) {
            return 0.0;
        }
        
        try {
            // Get disk free space and total space
            $free_space = disk_free_space(ABSPATH);
            $total_space = disk_total_space(ABSPATH);
            
            if ($free_space === false || $total_space === false) {
                return 0.0;
            }
            
            $used_space = $total_space - $free_space;
            $usage_percentage = ($used_space / $total_space) * 100;
            
            return round($usage_percentage, 2);
            
        } catch (Exception $e) {
            // Log error and return safe default
            self::log_security_event('disk_usage_error', 'Failed to calculate disk usage', [
                'error' => $e->getMessage()
            ], 'error');
            return 0.0;
        }
    }

    /**
     * Check if current user is admin
     *
     * @return bool True if user has admin capabilities
     * @access public
     * @static
     *
     * @example
     * if (Utils::is_current_user_admin()) {
     *     echo "Welcome administrator!";
     * }
     */
    public static function is_current_user_admin() {
        static $is_admin = null;
        
        if ($is_admin === null) {
            $is_admin = current_user_can('manage_options');
        }
        
        return $is_admin;
    }

    /**
     * Get file permissions in octal format
     *
     * @param  string $file_path Path to file
     * @return string|false      File permissions in octal or false on error
     * @access public
     * @static
     *
     * @example
     * $perms = Utils::get_file_permissions('/path/to/file.php');
     * // Returns '0644' or similar
     */
    public static function get_file_permissions($file_path) {
        $valid_path = self::validate_file_path($file_path);
        if (!$valid_path || !file_exists($valid_path)) {
            return false;
        }
        
        $perms = fileperms($valid_path);
        if ($perms === false) {
            return false;
        }
        
        return substr(sprintf('%o', $perms), -4);
    }

    /**
     * Check if file is writable with security validation
     *
     * Prevents writing to critical system files.
     *
     * @param  string $file_path Path to file
     * @return bool              True if writable and secure
     * @access public
     * @static
     *
     * @example
     * $writable = Utils::is_file_writable_secure('/path/to/file.php');
     */
    public static function is_file_writable_secure($file_path) {
        $valid_path = self::validate_file_path($file_path);
        if (!$valid_path) {
            return false;
        }
        
        // Check if file exists and is writable
        if (!file_exists($valid_path)) {
            return false;
        }
        
        // Security: Don't allow writing to critical system files
        $critical_files = [
            ABSPATH . 'wp-config.php',
            ABSPATH . '.htaccess',
            ABSPATH . 'web.config'
        ];
        
        if (in_array($valid_path, $critical_files)) {
            return false;
        }
        
        return is_writable($valid_path);
    }

    /**
     * Safely delete a file with validation
     *
     * Requires admin permissions and prevents deletion of critical files.
     * Logs deletion events for security auditing.
     *
     * @param  string $file_path Path to file to delete
     * @return bool              True if deleted successfully
     * @access public
     * @static
     *
     * @example
     * $deleted = Utils::safe_file_delete('/tmp/old_log.txt');
     */
    public static function safe_file_delete($file_path) {
        // Security: Capability check
        if (!self::is_current_user_admin()) {
            return false;
        }
        
        $valid_path = self::validate_file_path($file_path);
        if (!$valid_path || !file_exists($valid_path)) {
            return false;
        }
        
        // Security: Prevent deletion of critical files
        $critical_files = [
            ABSPATH . 'wp-config.php',
            ABSPATH . '.htaccess',
            ABSPATH . 'web.config',
            ABSPATH . 'index.php',
            ABSPATH . 'wp-load.php'
        ];
        
        if (in_array($valid_path, $critical_files)) {
            self::log_security_event('file_deletion_blocked', 'Attempt to delete critical file blocked', [
                'file_path' => $valid_path
            ], 'warning');
            return false;
        }
        
        // Security: Only allow deletion within WordPress directories
        $allowed_dirs = [
            WP_CONTENT_DIR,
            WP_PLUGIN_DIR,
            get_theme_root(),
            wp_upload_dir()['basedir']
        ];
        
        $allowed = false;
        foreach ($allowed_dirs as $allowed_dir) {
            $real_allowed = realpath($allowed_dir);
            if ($real_allowed && strpos($valid_path, $real_allowed) === 0) {
                $allowed = true;
                break;
            }
        }
        
        if (!$allowed) {
            self::log_security_event('file_deletion_blocked', 'Attempt to delete file outside allowed directories', [
                'file_path' => $valid_path
            ], 'warning');
            return false;
        }
        
        // Delete the file
        $result = unlink($valid_path);
        
        if ($result) {
            self::log_security_event('file_deleted', 'File deleted successfully', [
                'file_path' => $valid_path
            ], 'info');
            do_action('subscriptionpro_after_file_deletion', $valid_path, true);
        } else {
            self::log_security_event('file_deletion_failed', 'Failed to delete file', [
                'file_path' => $valid_path
            ], 'error');
            do_action('subscriptionpro_after_file_deletion', $valid_path, false);
        }
        
        return $result;
    }
    
    /**
     * Get server load average with cross-platform support
     *
     * Supports Linux (/proc/loadavg), Windows (WMI), and fallback methods.
     *
     * @since 2.1.0
     * @return array<string, mixed>|false Server load averages or false if unavailable
     * @access public
     * @static
     *
     * @example
     * $load = Utils::get_server_load();
     * if ($load['available']) {
     *     echo "Load: {$load['1min']} ({$load['5min']}, {$load['15min']})";
     * }
     */
    public static function get_server_load() {
        // Security: Capability check
        if (!self::is_current_user_admin()) {
            return false;
        }
        
        // Try to get load average using sys_getloadavg() - available on Unix-like systems
        if (function_exists('sys_getloadavg')) {
            $load = sys_getloadavg();
            if ($load !== false && is_array($load)) {
                return [
                    '1min' => round($load[0], 2),
                    '5min' => round($load[1], 2),
                    '15min' => round($load[2], 2),
                    'available' => true
                ];
            }
        }
        
        // Fallback for Windows servers - try using COM extension
        if (class_exists('COM') && substr(PHP_OS, 0, 3) === 'WIN') {
            try {
                $wmi = new \COM('WinMgmts:\\\\localhost\\root\\CIMV2');
                $cpus = $wmi->ExecQuery('SELECT LoadPercentage FROM Win32_Processor');
                
                $total_load = 0;
                $cpu_count = 0;
                
                foreach ($cpus as $cpu) {
                    $total_load += $cpu->LoadPercentage ?? 0;
                    $cpu_count++;
                }
                
                if ($cpu_count > 0) {
                    $avg_load = $total_load / $cpu_count;
                    return [
                        '1min' => round($avg_load / 100, 2),
                        '5min' => round($avg_load / 100, 2),
                        '15min' => round($avg_load / 100, 2),
                        'available' => true,
                        'method' => 'windows_wmi'
                    ];
                }
            } catch (Exception $e) {
                // Log error only in debug mode
                if (self::is_debug_mode()) {
                    error_log('Ultraguard Pro: WMI load check failed: ' . $e->getMessage());
                }
            }
        }
        
        // Final fallback - check /proc/loadavg on Linux
        if (is_readable('/proc/loadavg')) {
            $loadavg = file_get_contents('/proc/loadavg');
            if ($loadavg !== false) {
                $loads = explode(' ', $loadavg);
                if (count($loads) >= 3) {
                    return [
                        '1min' => round(floatval($loads[0]), 2),
                        '5min' => round(floatval($loads[1]), 2),
                        '15min' => round(floatval($loads[2]), 2),
                        'available' => true,
                        'method' => 'proc_loadavg'
                    ];
                }
            }
        }
        
        return [
            '1min' => 0,
            '5min' => 0,
            '15min' => 0,
            'available' => false,
            'message' => 'Load average information not available on this system'
        ];
    }

    /**
     * Get CPU usage percentage with process time calculation
     *
     * Supports multiple methods: /proc/stat (Linux), WMI (Windows), getrusage().
     *
     * @since 2.1.0
     * @param  int $sample_delay Microseconds to wait between samples
     * @return array<string, mixed>|false CPU usage data or false on error
     * @access public
     * @static
     *
     * @example
     * $cpu = Utils::get_cpu_usage(200000);
     * echo "CPU Usage: {$cpu['usage_percentage']}%";
     */
    public static function get_cpu_usage($sample_delay = 100000) {
        // Security: Capability check
        if (!self::is_current_user_admin()) {
            return false;
        }
        
        // Validate input
        $sample_delay = max(50000, min(1000000, $sample_delay));
        
        // Method 1: Use /proc/stat on Linux systems
        if (is_readable('/proc/stat')) {
            return self::get_cpu_usage_proc_stat($sample_delay);
        }
        
        // Method 2: Try COM extension on Windows
        if (class_exists('COM') && substr(PHP_OS, 0, 3) === 'WIN') {
            return self::get_cpu_usage_windows();
        }
        
        // Method 3: Fallback using getrusage()
        return self::get_cpu_usage_rusage($sample_delay);
    }
    
    /**
     * Get CPU usage using /proc/stat (Linux/Unix)
     *
     * @since 2.1.0
     * @param  int $sample_delay Microseconds delay between samples
     * @return array<string, mixed> CPU usage data
     * @access private
     * @static
     */
    private static function get_cpu_usage_proc_stat($sample_delay) {
        $stat1 = file('/proc/stat');
        if ($stat1 === false) {
            return [
                'usage_percentage' => 0,
                'method' => 'proc_stat',
                'error' => 'Cannot read /proc/stat'
            ];
        }
        
        $cores = [];
        foreach ($stat1 as $line) {
            if (preg_match('/^cpu(\d+)\s+/', $line, $matches)) {
                $cores[$matches[1]] = $line;
            } elseif (preg_match('/^cpu\s+/', $line)) {
                $cores['total'] = $line;
            }
        }
        
        usleep($sample_delay);
        
        $stat2 = file('/proc/stat');
        if ($stat2 === false) {
            return [
                'usage_percentage' => 0,
                'method' => 'proc_stat',
                'error' => 'Cannot read /proc/stat for second sample'
            ];
        }
        
        $usage_data = [];
        
        foreach ($cores as $core_id => $line1) {
            foreach ($stat2 as $line2) {
                $pattern = $core_id === 'total' ? '/^cpu\s+/' : "/^cpu{$core_id}\\s+/";
                if (preg_match($pattern, $line2)) {
                    $parts1 = preg_split('/\s+/', trim($line1));
                    $parts2 = preg_split('/\s+/', trim($line2));
                    
                    $total1 = array_sum(array_slice($parts1, 1));
                    $total2 = array_sum(array_slice($parts2, 1));
                    
                    $idle1 = $parts1[4] ?? 0;
                    $idle2 = $parts2[4] ?? 0;
                    
                    $total_diff = $total2 - $total1;
                    $idle_diff = $idle2 - $idle1;
                    
                    $usage = $total_diff > 0 ? (($total_diff - $idle_diff) / $total_diff) * 100 : 0;
                    
                    $usage_data[$core_id === 'total' ? 'total' : "core_{$core_id}"] = [
                        'usage_percentage' => round($usage, 2),
                        'idle_percentage' => round(($idle_diff / $total_diff) * 100, 2)
                    ];
                    break;
                }
            }
        }
        
        return [
            'usage_percentage' => $usage_data['total']['usage_percentage'] ?? 0,
            'cores' => $usage_data,
            'method' => 'proc_stat',
            'sample_delay_ms' => $sample_delay / 1000
        ];
    }
    
    /**
     * Get CPU usage using Windows WMI
     *
     * @since 2.1.0
     * @return array<string, mixed> CPU usage data
     * @access private
     * @static
     */
    private static function get_cpu_usage_windows() {
        try {
            $wmi = new \COM('WinMgmts:\\\\localhost\\root\\CIMV2');
            $cpus = $wmi->ExecQuery('SELECT Name, LoadPercentage FROM Win32_Processor');
            
            $cpu_data = [];
            $total_usage = 0;
            $cpu_count = 0;
            
            foreach ($cpus as $cpu) {
                $cpu_data[] = [
                    'name' => $cpu->Name ?? 'Unknown',
                    'usage_percentage' => $cpu->LoadPercentage ?? 0
                ];
                $total_usage += $cpu->LoadPercentage ?? 0;
                $cpu_count++;
            }
            
            $avg_usage = $cpu_count > 0 ? $total_usage / $cpu_count : 0;
            
            return [
                'usage_percentage' => round($avg_usage, 2),
                'cores' => $cpu_data,
                'method' => 'windows_wmi',
                'cpu_count' => $cpu_count
            ];
            
        } catch (Exception $e) {
            return [
                'usage_percentage' => 0,
                'method' => 'windows_wmi',
                'error' => 'WMI query failed: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * Get CPU usage using getrusage() as fallback
     *
     * @since 2.1.0
     * @param  int $sample_delay Microseconds delay between samples
     * @return array<string, mixed> CPU usage data
     * @access private
     * @static
     */
    private static function get_cpu_usage_rusage($sample_delay) {
        if (!function_exists('getrusage')) {
            return [
                'usage_percentage' => 0,
                'method' => 'rusage',
                'error' => 'getrusage function not available'
            ];
        }
        
        $ru1 = getrusage();
        $time1 = microtime(true);
        
        // Do some CPU work to measure usage
        $start = microtime(true);
        while ((microtime(true) - $start) < ($sample_delay / 1000000)) {
            // Busy wait to consume CPU cycles
            $x = 0;
            for ($i = 0; $i < 1000; $i++) {
                $x += sqrt($i);
            }
        }
        
        $ru2 = getrusage();
        $time2 = microtime(true);
        
        $time_diff = $time2 - $time1;
        $user_time = ($ru2['ru_utime.tv_sec'] - $ru1['ru_utime.tv_sec']) + 
                    ($ru2['ru_utime.tv_usec'] - $ru1['ru_utime.tv_usec']) / 1000000;
        $system_time = ($ru2['ru_stime.tv_sec'] - $ru1['ru_stime.tv_sec']) + 
                      ($ru2['ru_stime.tv_usec'] - $ru1['ru_stime.tv_usec']) / 1000000;
        
        $cpu_time = $user_time + $system_time;
        $usage_percentage = $time_diff > 0 ? ($cpu_time / $time_diff) * 100 : 0;
        
        return [
            'usage_percentage' => round($usage_percentage, 2),
            'user_time' => round($user_time, 4),
            'system_time' => round($system_time, 4),
            'total_time' => round($time_diff, 4),
            'method' => 'rusage',
            'sample_delay_ms' => $sample_delay / 1000
        ];
    }

    /**
     * Get system uptime with cross-platform support
     *
     * Supports Linux (/proc/uptime), Windows (systeminfo), macOS/BSD (sysctl).
     *
     * @since 2.1.0
     * @return array<string, mixed>|false Uptime information or false on error
     * @access public
     * @static
     *
     * @example
     * $uptime = Utils::get_system_uptime();
     * if ($uptime['available']) {
     *     echo "Uptime: {$uptime['uptime_formatted']}";
     * }
     */
    public static function get_system_uptime() {
        // Security: Capability check
        if (!self::is_current_user_admin()) {
            return false;
        }
        
        $uptime_seconds = false;
        $method = 'unknown';
        
        // Method 1: /proc/uptime on Linux
        if (is_readable('/proc/uptime')) {
            $uptime_data = file_get_contents('/proc/uptime');
            if ($uptime_data !== false) {
                $parts = explode(' ', $uptime_data);
                $uptime_seconds = floatval($parts[0]);
                $method = 'proc_uptime';
            }
        }
        
        // Method 2: systeminfo command on Windows
        if ($uptime_seconds === false && substr(PHP_OS, 0, 3) === 'WIN') {
            $output = [];
            $return_var = 0;
            exec('systeminfo 2>nul', $output, $return_var);
            
            if ($return_var === 0) {
                foreach ($output as $line) {
                    if (stripos($line, 'System Boot Time:') !== false) {
                        $boot_time_str = trim(substr($line, strpos($line, ':') + 1));
                        $boot_time = strtotime($boot_time_str);
                        if ($boot_time !== false) {
                            $uptime_seconds = time() - $boot_time;
                            $method = 'windows_systeminfo';
                        }
                        break;
                    }
                }
            }
        }
        
        // Method 3: net stats server on Windows (fallback)
        if ($uptime_seconds === false && substr(PHP_OS, 0, 3) === 'WIN') {
            $output = [];
            exec('net stats server 2>nul', $output);
            
            foreach ($output as $line) {
                if (stripos($line, 'Statistics since') !== false) {
                    $boot_time_str = trim(substr($line, strpos($line, 'since') + 5));
                    $boot_time = strtotime($boot_time_str);
                    if ($boot_time !== false) {
                        $uptime_seconds = time() - $boot_time;
                        $method = 'windows_net_stats';
                    }
                    break;
                }
            }
        }
        
        // Method 4: sysctl on macOS/BSD
        if ($uptime_seconds === false && in_array(PHP_OS, ['Darwin', 'FreeBSD', 'OpenBSD'])) {
            $output = [];
            exec('sysctl -n kern.boottime 2>/dev/null', $output);
            
            if (!empty($output[0]) && preg_match('/sec = (\d+)/', $output[0], $matches)) {
                $boot_time = intval($matches[1]);
                $uptime_seconds = time() - $boot_time;
                $method = 'bsd_sysctl';
            }
        }
        
        if ($uptime_seconds === false) {
            return [
                'uptime_seconds' => 0,
                'uptime_formatted' => 'Unknown',
                'boot_time' => null,
                'method' => 'unknown',
                'available' => false
            ];
        }
        
        // Format uptime for display
        $uptime_formatted = self::format_uptime_human($uptime_seconds);
        $boot_time = date('Y-m-d H:i:s', time() - $uptime_seconds);
        
        return [
            'uptime_seconds' => round($uptime_seconds),
            'uptime_formatted' => $uptime_formatted,
            'boot_time' => $boot_time,
            'method' => $method,
            'available' => true
        ];
    }
    
    /**
     * Format uptime in human readable format
     *
     * @since 2.1.0
     * @param  int $seconds Uptime in seconds
     * @return string       Formatted uptime string
     * @access private
     * @static
     */
    private static function format_uptime_human($seconds) {
        $days = floor($seconds / 86400);
        $hours = floor(($seconds % 86400) / 3600);
        $minutes = floor(($seconds % 3600) / 60);
        $seconds = $seconds % 60;
        
        $parts = [];
        
        if ($days > 0) {
            $parts[] = sprintf(_n('%d day', '%d days', $days, 'subscriptionpro'), $days);
        }
        
        if ($hours > 0) {
            $parts[] = sprintf(_n('%d hour', '%d hours', $hours, 'subscriptionpro'), $hours);
        }
        
        if ($minutes > 0) {
            $parts[] = sprintf(_n('%d minute', '%d minutes', $minutes, 'subscriptionpro'), $minutes);
        }
        
        if ($seconds > 0 && empty($parts)) {
            $parts[] = sprintf(_n('%d second', '%d seconds', $seconds, 'subscriptionpro'), $seconds);
        }
        
        return implode(', ', $parts);
    }
    
    /**
     * Get comprehensive system resource information with caching
     *
     * Combines memory, CPU, load, uptime, and disk usage information.
     * Caches results for 30 seconds for performance.
     *
     * @since 2.1.0
     * @param  array<string, mixed> $config Configuration options
     * @return array<string, mixed>        System resource data
     * @access public
     * @static
     *
     * @example
     * $resources = Utils::get_system_resources([
     *     'include_memory' => true,
     *     'include_cpu' => true,
     *     'capability_check' => true
     * ]);
     */
    public static function get_system_resources($config = []) {
        $cache_key = 'system_resources_' . serialize($config);
        
        // Check cache with timestamp (cache for 30 seconds)
        if (isset(self::$caches[$cache_key])) {
            $cache_time = self::$cache_timestamps[$cache_key] ?? 0;
            if (time() - $cache_time < 30) {
                return self::$caches[$cache_key];
            }
        }
        
        // Security: Capability check
        if (!empty($config['capability_check']) && !self::is_current_user_admin()) {
            $result = ['error' => 'Insufficient permissions'];
            self::$caches[$cache_key] = $result;
            self::$cache_timestamps[$cache_key] = time();
            return $result;
        }
        
        $resources = [
            'memory' => empty($config['include_memory']) || $config['include_memory'] ? 
                       self::get_memory_info() : 
                       ['skipped' => true],
            'cpu' => empty($config['include_cpu']) || $config['include_cpu'] ? 
                    self::get_cpu_usage() : 
                    ['skipped' => true],
            'load' => empty($config['include_load']) || $config['include_load'] ? 
                     self::get_server_load() : 
                     ['skipped' => true],
            'uptime' => empty($config['include_uptime']) || $config['include_uptime'] ? 
                       self::get_system_uptime() : 
                       ['skipped' => true],
            'disk_usage' => empty($config['include_disk']) || $config['include_disk'] ? 
                           self::get_disk_usage_percentage() : 
                           ['skipped' => true],
            'timestamp' => current_time('mysql')
        ];
        
        self::$caches[$cache_key] = $resources;
        self::$cache_timestamps[$cache_key] = time();
        
        return $resources;
    }
    
    /**
     * Get default configuration for various operations
     *
     * @since 2.1.0
     * @param  string $config_type Type of configuration to retrieve
     * @return array<string, mixed> Configuration array
     * @access public
     * @static
     *
     * @example
     * $ip_config = Utils::get_default_config('ip_validation');
     * $scan_config = Utils::get_default_config('file_scan');
     */
    public static function get_default_config($config_type = '') {
        if (empty($config_type)) {
            return self::$default_configs;
        }
        
        return self::$default_configs[$config_type] ?? [];
    }
    
    /**
     * Set default configuration for various operations
     *
     * Merges new configuration with existing defaults.
     * Clears relevant caches when configuration changes.
     *
     * @since 2.1.0
     * @param  string               $config_type Type of configuration to set
     * @param  array<string, mixed> $config      Configuration array to merge
     * @return bool                              Success status
     * @access public
     * @static
     *
     * @example
     * Utils::set_default_config('ip_validation', [
     *     'trust_cloudflare' => false,
     *     'fallback_ip' => '127.0.0.1'
     * ]);
     */
    public static function set_default_config($config_type, $config) {
        if (empty($config_type) || !is_array($config)) {
            return false;
        }
        
        if (!isset(self::$default_configs[$config_type])) {
            self::$default_configs[$config_type] = [];
        }
        
        self::$default_configs[$config_type] = wp_parse_args($config, self::$default_configs[$config_type]);
        
        // Clear relevant caches when configuration changes
        self::clear_caches();
        
        return true;
    }
    
    /**
     * Clear static caches (useful for testing or configuration changes)
     *
     * @since 2.1.0
     * @param  string|null $cache_key Specific cache key to clear
     * @return void
     * @access public
     * @static
     *
     * @example
     * // Clear all caches
     * Utils::clear_caches();
     * // Clear specific cache
     * Utils::clear_caches('client_ip');
     */
    public static function clear_caches($cache_key = null) {
        if ($cache_key === null) {
            // Clear all caches
            self::$caches = array_fill_keys(array_keys(self::$caches), null);
            self::$cache_timestamps = [];
        } elseif (isset(self::$caches[$cache_key])) {
            // Clear specific cache
            self::$caches[$cache_key] = null;
            unset(self::$cache_timestamps[$cache_key]);
        }
    }
    
    /**
     * Optimized array merging with null checks
     *
     * @since 2.1.0
     * @param  array<string, mixed> $array1 First array
     * @param  array<string, mixed> $array2 Second array
     * @return array<string, mixed>         Merged array
     * @access public
     * @static
     *
     * @example
     * $merged = Utils::safe_array_merge(['a' => 1], ['b' => 2]);
     */
    public static function safe_array_merge($array1, $array2) {
        if (empty($array1)) {
            return $array2 ?? [];
        }
        
        if (empty($array2)) {
            return $array1 ?? [];
        }
        
        return array_merge($array1, $array2);
    }
    
    /**
     * Check if string contains any of the patterns
     *
     * @since 2.1.0
     * @param  string               $string    String to check
     * @param  array<string, mixed> $patterns  Patterns to search for
     * @return bool                            True if any pattern matches
     * @access public
     * @static
     *
     * @example
     * $contains = Utils::string_contains_patterns(
     *     'User-Agent: Googlebot',
     *     ['googlebot', 'bingbot', 'yahoo']
     * );
     */
    public static function string_contains_patterns($string, $patterns) {
        if (!is_string($string) || empty($string)) {
            return false;
        }
        
        $string_lower = strtolower($string);
        
        foreach ($patterns as $pattern) {
            if (strpos($string_lower, $pattern) !== false) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Safe JSON encoding with error handling
     *
     * @since 2.1.0
     * @param  mixed $data Data to encode
     * @return string      JSON string or empty string on error
     * @access public
     * @static
     *
     * @example
     * $json = Utils::safe_json_encode(['key' => 'value']);
     */
    public static function safe_json_encode($data) {
        if (!is_array($data) && !is_object($data)) {
            return '';
        }
        
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        
        return $json !== false ? $json : '';
    }
    
    /**
     * Safe file reading with validation
     *
     * @since 2.1.0
     * @param  string $file_path Path to file
     * @param  int    $max_size  Maximum file size to read (in bytes, default: 10MB)
     * @return string|false      File contents or false on error
     * @access public
     * @static
     *
     * @example
     * $content = Utils::safe_file_read('/path/to/file.txt', 5242880);
     */
    public static function safe_file_read($file_path, $max_size = 10485760) {
        $valid_path = self::validate_file_path($file_path);
        if (!$valid_path || !file_exists($valid_path)) {
            return false;
        }
        
        // Check file size
        $file_size = filesize($valid_path);
        if ($file_size === false || $file_size > $max_size) {
            return false;
        }
        
        // Read file
        $content = file_get_contents($valid_path);
        
        return $content !== false ? $content : false;
    }
    
    /**
     * Get WordPress database information
     *
     * @since 2.1.0
     * @return array<string, mixed> Database information
     * @access public
     * @static
     *
     * @example
     * $db_info = Utils::get_database_info();
     * echo "Database version: {$db_info['version']}";
     */
    public static function get_database_info() {
        global $wpdb;
        
        static $db_info = null;
        
        if ($db_info !== null) {
            return $db_info;
        }
        
        // Security: Capability check
        if (!self::is_current_user_admin()) {
            $db_info = ['error' => 'Insufficient permissions'];
            return $db_info;
        }
        
        $db_info = [
            'version' => $wpdb->db_version(),
            'charset' => $wpdb->charset,
            'collate' => $wpdb->collate,
            'prefix' => $wpdb->prefix,
            'tables' => count($wpdb->tables()),
            'max_allowed_packet' => self::get_database_variable('max_allowed_packet'),
            'query_cache_size' => self::get_database_variable('query_cache_size'),
            'innodb_buffer_pool_size' => self::get_database_variable('innodb_buffer_pool_size')
        ];
        
        return $db_info;
    }
    
    /**
     * Get database variable value
     *
     * @since 2.1.0
     * @param  string $variable_name Variable name
     * @return string                Variable value
     * @access public
     * @static
     *
     * @example
     * $max_packet = Utils::get_database_variable('max_allowed_packet');
     */
    public static function get_database_variable($variable_name) {
        global $wpdb;
        
        // Security: Validate variable name
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $variable_name)) {
            return '';
        }
        
        $result = $wpdb->get_var(
            $wpdb->prepare("SHOW VARIABLES LIKE %s", $variable_name)
        );
        
        return $result ?: '';
    }
    
    /**
     * Check if file is a valid image
     *
     * @since 2.1.0
     * @param  string $file_path Path to file
     * @return bool              True if valid image
     * @access public
     * @static
     *
     * @example
     * $is_image = Utils::is_valid_image('/path/to/image.jpg');
     */
    public static function is_valid_image($file_path) {
        $valid_path = self::validate_file_path($file_path);
        if (!$valid_path || !file_exists($valid_path)) {
            return false;
        }
        
        // Check file extension first (fast check)
        $extension = strtolower(pathinfo($valid_path, PATHINFO_EXTENSION));
        $valid_extensions = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'svg'];
        
        if (!in_array($extension, $valid_extensions)) {
            return false;
        }
        
        // Use getimagesize for more thorough validation
        $image_info = @getimagesize($valid_path);
        
        return $image_info !== false;
    }
    
    /**
     * Get file MIME type
     *
     * @since 2.1.0
     * @param  string $file_path Path to file
     * @return string|false      MIME type or false on error
     * @access public
     * @static
     *
     * @example
     * $mime = Utils::get_file_mime_type('/path/to/file.png');
     */
    public static function get_file_mime_type($file_path) {
        $valid_path = self::validate_file_path($file_path);
        if (!$valid_path || !file_exists($valid_path)) {
            return false;
        }
        
        // Use finfo if available
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime_type = finfo_file($finfo, $valid_path);
            finfo_close($finfo);
            
            if ($mime_type !== false) {
                return $mime_type;
            }
        }
        
        // Fallback to mime_content_type
        if (function_exists('mime_content_type')) {
            $mime_type = mime_content_type($valid_path);
            if ($mime_type !== false) {
                return $mime_type;
            }
        }
        
        // Final fallback: check extension
        $extension = strtolower(pathinfo($valid_path, PATHINFO_EXTENSION));
        $mime_map = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'bmp' => 'image/bmp',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'pdf' => 'application/pdf',
            'txt' => 'text/plain',
            'html' => 'text/html',
            'htm' => 'text/html',
            'css' => 'text/css',
            'js' => 'application/javascript',
            'json' => 'application/json',
            'xml' => 'application/xml'
        ];
        
        return $mime_map[$extension] ?? 'application/octet-stream';
    }
    
    /**
     * Compress data using gzip if available
     *
     * @since 2.1.0
     * @param  string $data  Data to compress
     * @param  int    $level Compression level (1-9)
     * @return string|false  Compressed data or false on error
     * @access public
     * @static
     *
     * @example
     * $compressed = Utils::gzip_compress($large_data, 9);
     */
    public static function gzip_compress($data, $level = 6) {
        if (!function_exists('gzencode')) {
            return false;
        }
        
        if (!is_string($data) || empty($data)) {
            return false;
        }
        
        $level = max(1, min(9, $level));
        $compressed = gzencode($data, $level);
        
        return $compressed !== false ? $compressed : false;
    }
    
    /**
     * Decompress gzip data
     *
     * @since 2.1.0
     * @param  string $data Compressed data
     * @return string|false Decompressed data or false on error
     * @access public
     * @static
     *
     * @example
     * $decompressed = Utils::gzip_decompress($compressed_data);
     */
    public static function gzip_decompress($data) {
        if (!function_exists('gzdecode')) {
            return false;
        }
        
        if (!is_string($data) || empty($data)) {
            return false;
        }
        
        $decompressed = gzdecode($data);
        
        return $decompressed !== false ? $decompressed : false;
    }
    
    /**
     * Get PHP configuration information
     *
     * @since 2.1.0
     * @return array<string, mixed> PHP configuration
     * @access public
     * @static
     *
     * @example
     * $php_config = Utils::get_php_config();
     */
    public static function get_php_config() {
        static $php_config = null;
        
        if ($php_config !== null) {
            return $php_config;
        }
        
        // Security: Capability check
        if (!self::is_current_user_admin()) {
            $php_config = ['error' => 'Insufficient permissions'];
            return $php_config;
        }
        
        $php_config = [
            'version' => PHP_VERSION,
            'sapi' => php_sapi_name(),
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time'),
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size'),
            'max_input_time' => ini_get('max_input_time'),
            'max_input_vars' => ini_get('max_input_vars'),
            'allow_url_fopen' => ini_get('allow_url_fopen'),
            'allow_url_include' => ini_get('allow_url_include'),
            'display_errors' => ini_get('display_errors'),
            'error_reporting' => error_reporting(),
            'timezone' => date_default_timezone_get(),
            'extensions' => get_loaded_extensions()
        ];
        
        return $php_config;
    }
    
    /**
     * Check if extension is loaded
     *
     * @since 2.1.0
     * @param  string $extension_name Extension name
     * @return bool                   True if extension is loaded
     * @access public
     * @static
     *
     * @example
     * $has_curl = Utils::is_extension_loaded('curl');
     */
    public static function is_extension_loaded($extension_name) {
        static $extensions = null;
        
        if ($extensions === null) {
            $extensions = array_flip(get_loaded_extensions());
        }
        
        return isset($extensions[$extension_name]);
    }
    
    /**
     * Get system architecture information
     *
     * @since 2.1.0
     * @return array<string, mixed> Architecture information
     * @access public
     * @static
     *
     * @example
     * $arch = Utils::get_architecture_info();
     * echo "OS: {$arch['os']}, Bits: {$arch['bits']}";
     */
    public static function get_architecture_info() {
        static $arch_info = null;
        
        if ($arch_info !== null) {
            return $arch_info;
        }
        
        $arch_info = [
            'os' => PHP_OS,
            'os_family' => PHP_OS_FAMILY,
            'int_size' => PHP_INT_SIZE,
            'max_int' => PHP_INT_MAX,
            'endianness' => self::get_endianness(),
            'bits' => (PHP_INT_SIZE * 8)
        ];
        
        return $arch_info;
    }
    
    /**
     * Get system endianness
     *
     * @since 2.1.0
     * @return string Endianness (little or big)
     * @access private
     * @static
     */
    private static function get_endianness() {
        static $endianness = null;
        
        if ($endianness === null) {
            // Simple test for endianness
            $test = pack('L', 0x12345678);
            $endianness = ($test[0] == 0x78) ? 'little' : 'big';
        }
        
        return $endianness;
    }
    
    /**
     * Get WordPress constants information
     *
     * @since 2.1.0
     * @return array<string, mixed> WordPress constants
     * @access public
     * @static
     *
     * @example
     * $constants = Utils::get_wp_constants();
     */
    public static function get_wp_constants() {
        static $wp_constants = null;
        
        if ($wp_constants !== null) {
            return $wp_constants;
        }
        
        // Security: Capability check
        if (!self::is_current_user_admin()) {
            $wp_constants = ['error' => 'Insufficient permissions'];
            return $wp_constants;
        }
        
        $wp_constants = [
            'ABSPATH' => ABSPATH,
            'WP_CONTENT_DIR' => WP_CONTENT_DIR,
            'WP_PLUGIN_DIR' => WP_PLUGIN_DIR,
            'WPMU_PLUGIN_DIR' => defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : '',
            'WP_DEBUG' => defined('WP_DEBUG') ? WP_DEBUG : false,
            'WP_DEBUG_LOG' => defined('WP_DEBUG_LOG') ? WP_DEBUG_LOG : false,
            'WP_DEBUG_DISPLAY' => defined('WP_DEBUG_DISPLAY') ? WP_DEBUG_DISPLAY : false,
            'SCRIPT_DEBUG' => defined('SCRIPT_DEBUG') ? SCRIPT_DEBUG : false,
            'WP_CACHE' => defined('WP_CACHE') ? WP_CACHE : false,
            'WP_MEMORY_LIMIT' => defined('WP_MEMORY_LIMIT') ? WP_MEMORY_LIMIT : '',
            'WP_MAX_MEMORY_LIMIT' => defined('WP_MAX_MEMORY_LIMIT') ? WP_MAX_MEMORY_LIMIT : '',
            'WP_AUTO_UPDATE_CORE' => defined('WP_AUTO_UPDATE_CORE') ? WP_AUTO_UPDATE_CORE : '',
            'DISABLE_WP_CRON' => defined('DISABLE_WP_CRON') ? DISABLE_WP_CRON : false,
            'WP_CRON_LOCK_TIMEOUT' => defined('WP_CRON_LOCK_TIMEOUT') ? WP_CRON_LOCK_TIMEOUT : 60
        ];
        
        return $wp_constants;
    }
    
    /**
     * Get WordPress directory sizes
     *
     * @since 2.1.0
     * @return array<string, mixed> Directory sizes
     * @access public
     * @static
     *
     * @example
     * $sizes = Utils::get_wp_directory_sizes();
     * foreach ($sizes as $name => $size) {
     *     echo "{$name}: {$size['size_formatted']}\n";
     * }
     */
    public static function get_wp_directory_sizes() {
        // Security: Capability check
        if (!self::is_current_user_admin()) {
            return ['error' => 'Insufficient permissions'];
        }
        
        $directories = [
            'uploads' => wp_upload_dir()['basedir'],
            'plugins' => WP_PLUGIN_DIR,
            'themes' => get_theme_root(),
            'wp_content' => WP_CONTENT_DIR
        ];
        
        $sizes = [];
        
        foreach ($directories as $name => $dir) {
            if (is_dir($dir)) {
                $size = self::calculate_directory_size($dir);
                $sizes[$name] = [
                    'path' => $dir,
                    'size_bytes' => $size,
                    'size_formatted' => self::format_bytes($size)
                ];
            }
        }
        
        return $sizes;
    }
    
    /**
     * Calculate directory size recursively
     *
     * @since 2.1.0
     * @param  string $directory Directory path
     * @param  int    $max_depth Maximum recursion depth
     * @return int               Total size in bytes
     * @access private
     * @static
     */
    private static function calculate_directory_size($directory, $max_depth = 10) {
        static $size_cache = [];
        
        $cache_key = md5($directory . '|' . $max_depth);
        if (isset($size_cache[$cache_key])) {
            return $size_cache[$cache_key];
        }
        
        if (!is_dir($directory) || $max_depth <= 0) {
            $size_cache[$cache_key] = 0;
            return 0;
        }
        
        $size = 0;
        $files = @scandir($directory);
        
        if ($files === false) {
            $size_cache[$cache_key] = 0;
            return 0;
        }
        
        $files = array_diff($files, ['.', '..']);
        
        foreach ($files as $file) {
            $path = $directory . DIRECTORY_SEPARATOR . $file;
            
            if (is_dir($path)) {
                $size += self::calculate_directory_size($path, $max_depth - 1);
            } elseif (is_file($path)) {
                $file_size = @filesize($path);
                if ($file_size !== false) {
                    $size += $file_size;
                }
            }
        }
        
        $size_cache[$cache_key] = $size;
        return $size;
    }
    
    /**
     * Get WordPress cron jobs information
     *
     * @since 2.1.0
     * @return array<string, mixed> Cron jobs information
     * @access public
     * @static
     *
     * @example
     * $cron_info = Utils::get_cron_info();
     * echo "Total cron jobs: {$cron_info['total']}";
     */
    public static function get_cron_info() {
        // Security: Capability check
        if (!self::is_current_user_admin()) {
            return ['error' => 'Insufficient permissions'];
        }
        
        $crons = _get_cron_array();
        
        if (!is_array($crons)) {
            return ['jobs' => [], 'total' => 0];
        }
        
        $jobs = [];
        $total = 0;
        
        foreach ($crons as $timestamp => $cron) {
            foreach ($cron as $hook => $events) {
                foreach ($events as $key => $event) {
                    $jobs[] = [
                        'hook' => $hook,
                        'timestamp' => $timestamp,
                        'schedule' => $event['schedule'] ?? '',
                        'next_run' => date('Y-m-d H:i:s', $timestamp),
                        'interval' => $event['interval'] ?? 0
                    ];
                    $total++;
                }
            }
        }
        
        return [
            'jobs' => $jobs,
            'total' => $total,
            'disabled' => defined('DISABLE_WP_CRON') && DISABLE_WP_CRON
        ];
    }
    
    /**
     * Check if WordPress is in maintenance mode
     *
     * @since 2.1.0
     * @return bool True if in maintenance mode
     * @access public
     * @static
     *
     * @example
     * if (Utils::is_maintenance_mode()) {
     *     echo "Site is under maintenance";
     * }
     */
    public static function is_maintenance_mode() {
        static $maintenance_mode = null;
        
        if ($maintenance_mode === null) {
            $maintenance_mode = file_exists(ABSPATH . '.maintenance') || 
                               (defined('WP_INSTALLING') && WP_INSTALLING);
        }
        
        return $maintenance_mode;
    }
    
    /**
     * Get WordPress REST API status
     *
     * @since 2.1.0
     * @return array<string, mixed> REST API status
     * @access public
     * @static
     *
     * @example
     * $rest_status = Utils::get_rest_api_status();
     * if ($rest_status['enabled']) {
     *     echo "REST API is enabled";
     * }
     */
    public static function get_rest_api_status() {
        static $rest_status = null;
        
        if ($rest_status !== null) {
            return $rest_status;
        }
        
        $rest_status = [
            'enabled' => !has_filter('rest_authentication_errors', '__return_true'),
            'namespaces' => rest_get_server()->get_namespaces(),
            'routes' => array_keys(rest_get_server()->get_routes())
        ];
        
        return $rest_status;
    }
    
    /**
    * Format timestamp to human-readable display
    * 
    * @param int|string $timestamp Unix timestamp or date string
    * @param string $format Format type: 'full', 'date', 'time', 'relative', 'datetime'
    * @param bool $utc Whether timestamp is in UTC
    * @return string Formatted time
    */
   public static function format_time_display($timestamp, $format = 'full', $utc = false) {
       // Convert to timestamp if it's a date string
       if (!is_numeric($timestamp)) {
           $timestamp = strtotime($timestamp);
       }

       if ($timestamp <= 0) {
           return __('Never', 'subscriptionpro');
       }

       // Get WordPress timezone
       $timezone = $utc ? 'UTC' : wp_timezone();

       switch ($format) {
           case 'full':
               // Full date and time: January 25, 2024 2:30:45 PM
               return wp_date('F j, Y g:i:s A', $timestamp, $timezone);

           case 'datetime':
               // Standard datetime: 2024-01-25 14:30:45
               return wp_date('Y-m-d H:i:s', $timestamp, $timezone);

           case 'date':
               // Date only: January 25, 2024
               return wp_date('F j, Y', $timestamp, $timezone);

           case 'time':
               // Time only: 2:30 PM
               return wp_date('g:i A', $timestamp, $timezone);

           case 'relative':
               // Relative time: 2 hours ago
               $current_time = current_time('timestamp', $utc ? 1 : 0);
               return human_time_diff($timestamp, $current_time) . ' ' . __('ago', 'subscriptionpro');

           case 'compact':
               // Compact: Jan 25, 2:30 PM
               return wp_date('M j, g:i A', $timestamp, $timezone);

           case 'iso':
               // ISO 8601: 2024-01-25T14:30:45+00:00
               return wp_date('c', $timestamp, $timezone);

           default:
               return wp_date('F j, Y g:i A', $timestamp, $timezone);
       }
   }

   /**
    * Format duration in seconds to human-readable format
    * 
    * @param int $seconds Duration in seconds
    * @return string Formatted duration
    */
   public static function format_duration_display($seconds) {
       if ($seconds <= 0) {
           return __('0 seconds', 'subscriptionpro');
       }

       $hours = floor($seconds / 3600);
       $minutes = floor(($seconds % 3600) / 60);
       $seconds = $seconds % 60;

       $parts = [];

       if ($hours > 0) {
           $parts[] = sprintf(_n('%d hour', '%d hours', $hours, 'subscriptionpro'), $hours);
       }

       if ($minutes > 0) {
           $parts[] = sprintf(_n('%d minute', '%d minutes', $minutes, 'subscriptionpro'), $minutes);
       }

       if ($seconds > 0 || empty($parts)) {
           $parts[] = sprintf(_n('%d second', '%d seconds', $seconds, 'subscriptionpro'), $seconds);
       }

       return implode(', ', $parts);
   }
}
