#!/usr/local/cpanel/3rdparty/bin/php
<?php
/**
 * cPanel/WHM Cloudflare DNS Synchronization Hook
 *
 * This script is called by cPanel/WHM when DNS zone changes occur.
 * It synchronizes DNS records from cPanel to Cloudflare.
 *
 * Installation: /usr/local/cpanel/scripts/
 * Hook Category: Whostmgr::Dns::*
 *
 * @author Claude Code
 * @version 2.0.0
 * @license MIT
 */

// ==========================================
// CONFIGURATION
// ==========================================

// Cloudflare API Credentials
// Get your Global API Key from: https://dash.cloudflare.com/profile/api-tokens
$cloudflare_email = '';        // Your Cloudflare account email
$cloudflare_api_key = '';      // Your Global API Key

// Logging Configuration
$log_messages = true;                                           // Enable/disable logging
$log_to_file = true;                                           // Log to file or syslog
$log_filename = '/var/log/cpanel_cloudflare_dns_sync.log';    // Log file path

// TTL Configuration
$use_cpanel_ttl = false;  // Use cPanel TTL values (true) or Cloudflare defaults (false)

// Path to sync script
$sync_script_path = __DIR__ . '/cpanel_cf_dns_sync/dns_zone_post_cloudflare.php';

// ==========================================
// MAIN LOGIC
// ==========================================

// Check for command line arguments
if (isset($argv[1])) {
    switch ($argv[1]) {
        case 'verify':
            // Verify Cloudflare connection
            require(__DIR__ . '/cpanel_cf_dns_sync/verify_connection.php');
            exit(0);

        case 'test_config':
            // Test configuration files
            require(__DIR__ . '/cpanel_cf_dns_sync/verify_domain_config.php');
            exit(0);

        case 'sync':
            // Manual sync mode - requires domain parameter
            if (!isset($argv[2])) {
                echo "Usage: {$argv[0]} sync <domain>\n";
                exit(1);
            }
            $manual_domain = $argv[2];
            // Set up environment for manual sync
            $_SERVER['CPANEL_HOOK_DATA'] = json_encode([
                'domain' => $manual_domain,
                'manual_sync' => true
            ]);
            break;

        case 'help':
            echo <<<HELP
cPanel/WHM Cloudflare DNS Synchronization Plugin

Usage:
    {$argv[0]}                 Run as hook (called by cPanel)
    {$argv[0]} verify          Test Cloudflare API connection
    {$argv[0]} test_config     Validate configuration files
    {$argv[0]} sync <domain>   Manually sync a domain to Cloudflare
    {$argv[0]} help            Show this help message

Configuration:
    Edit the configuration variables at the top of this script:
    - \$cloudflare_email: Your Cloudflare account email
    - \$cloudflare_api_key: Your Cloudflare Global API Key

    Per-domain proxy settings:
    - cpanel_cf_dns_sync/domains/default.json (global defaults)
    - cpanel_cf_dns_sync/domains/<domain>.json (per-domain overrides)

Documentation:
    See README.md for complete installation and usage instructions.

HELP;
            exit(0);

        default:
            echo "Unknown command: {$argv[1]}\n";
            echo "Run '{$argv[0]} help' for usage information.\n";
            exit(1);
    }
}

// Check if Cloudflare credentials are configured
if (empty($cloudflare_email) || empty($cloudflare_api_key)) {
    error_log("cPanel Cloudflare DNS Sync: API credentials not configured");
    exit(0); // Silent exit if not configured
}

// Get hook data from cPanel
$hook_data_json = null;

// Try to get data from environment variable (cPanel hook system)
if (isset($_SERVER['CPANEL_HOOK_DATA'])) {
    $hook_data_json = $_SERVER['CPANEL_HOOK_DATA'];
}
// Try to read from STDIN (alternate cPanel hook method)
elseif (!posix_isatty(STDIN)) {
    $hook_data_json = stream_get_contents(STDIN);
}

// If no hook data, this might be called directly - check for manual sync mode
if (empty($hook_data_json)) {
    // Not called by cPanel hook system and no manual domain specified
    if (!isset($manual_domain)) {
        error_log("cPanel Cloudflare DNS Sync: No hook data received");
        exit(0);
    }
}

// Parse hook data
$hook_data = null;
if (!empty($hook_data_json)) {
    $hook_data = json_decode($hook_data_json, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        error_log("cPanel Cloudflare DNS Sync: Failed to parse hook data - " . json_last_error_msg());
        exit(1);
    }
}

// Extract domain from hook data
$domain = null;
$manual_sync = false;

if (isset($hook_data['domain'])) {
    $domain = $hook_data['domain'];
    $manual_sync = isset($hook_data['manual_sync']) && $hook_data['manual_sync'];
} elseif (isset($hook_data['data']['domain'])) {
    $domain = $hook_data['data']['domain'];
} elseif (isset($manual_domain)) {
    $domain = $manual_domain;
    $manual_sync = true;
}

// If no domain found, exit silently
if (empty($domain)) {
    error_log("cPanel Cloudflare DNS Sync: No domain specified in hook data");
    exit(0);
}

// Check if domain uses Cloudflare nameservers (unless manual sync)
if (!$manual_sync) {
    $nameservers = [];

    // Try to get nameservers from zone file or DNS query
    exec("dig +short NS " . escapeshellarg($domain), $nameservers, $return_code);

    $uses_cloudflare = false;
    foreach ($nameservers as $ns) {
        if (stripos($ns, 'cloudflare.com') !== false) {
            $uses_cloudflare = true;
            break;
        }
    }

    // Only proceed if domain uses Cloudflare nameservers
    if (!$uses_cloudflare) {
        // Log for debugging
        if ($log_messages) {
            $message = "Domain {$domain} does not use Cloudflare nameservers, skipping sync";
            if ($log_to_file) {
                error_log(date('[Y-m-d H:i:s] ') . $message . "\n", 3, $log_filename);
            } else {
                error_log($message);
            }
        }
        exit(0);
    }
}

// All checks passed - load the main synchronization script
if (file_exists($sync_script_path)) {
    // Make configuration available to sync script
    $GLOBALS['cloudflare_email'] = $cloudflare_email;
    $GLOBALS['cloudflare_api_key'] = $cloudflare_api_key;
    $GLOBALS['log_messages'] = $log_messages;
    $GLOBALS['log_to_file'] = $log_to_file;
    $GLOBALS['log_filename'] = $log_filename;
    $GLOBALS['use_cpanel_ttl'] = $use_cpanel_ttl;
    $GLOBALS['domain'] = $domain;
    $GLOBALS['hook_data'] = $hook_data;

    require($sync_script_path);
} else {
    error_log("cPanel Cloudflare DNS Sync: Sync script not found at {$sync_script_path}");
    exit(1);
}
