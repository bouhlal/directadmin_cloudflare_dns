<?php
/**
 * cPanel Cloudflare DNS Synchronization - Main Logic
 *
 * This script handles the actual synchronization of DNS records from cPanel to Cloudflare.
 * It is called by dns_zone_post.php after all validation checks have passed.
 *
 * @author Claude Code
 * @version 2.0.0
 * @license MIT
 */

// Load configuration from parent script
$cloudflare_email = $GLOBALS['cloudflare_email'] ?? '';
$cloudflare_api_key = $GLOBALS['cloudflare_api_key'] ?? '';
$log_messages = $GLOBALS['log_messages'] ?? false;
$log_to_file = $GLOBALS['log_to_file'] ?? true;
$log_filename = $GLOBALS['log_filename'] ?? '/var/log/cpanel_cloudflare_dns_sync.log';
$use_cpanel_ttl = $GLOBALS['use_cpanel_ttl'] ?? false;
$domain = $GLOBALS['domain'] ?? '';

// Error tracking
$hasErrors = false;
$errorList = [];

// Load Composer autoloader
$autoload_paths = [
    __DIR__ . '/vendor/autoload.php',
    __DIR__ . '/../vendor/autoload.php',
];

$autoloader_loaded = false;
foreach ($autoload_paths as $autoload_path) {
    if (file_exists($autoload_path)) {
        require_once $autoload_path;
        $autoloader_loaded = true;
        break;
    }
}

if (!$autoloader_loaded) {
    logMessage("Composer autoloader not found. Please run 'composer install' in the plugin directory.", true);
    exit(1);
}

/**
 * Log a message to file or syslog
 */
function logMessage($message, $error = false) {
    global $log_messages, $log_to_file, $log_filename, $hasErrors, $errorList, $domain;

    if ($error) {
        $hasErrors = true;
        $errorList[] = $message;
    }

    if ($log_messages) {
        $log_entry = date('[Y-m-d H:i:s] ') . "[{$domain}] " . $message;

        if ($log_to_file) {
            error_log($log_entry . "\n", 3, $log_filename);
        } else {
            error_log($log_entry);
        }
    }
}

/**
 * Load domain-specific or default configuration
 */
function loadDomainConfig($domain) {
    $config_dir = __DIR__ . '/domains';
    $domain_config_file = $config_dir . '/' . $domain . '.json';
    $default_config_file = $config_dir . '/default.json';

    $config = null;

    // Try domain-specific config first
    if (file_exists($domain_config_file)) {
        $config = json_decode(file_get_contents($domain_config_file), true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            logMessage("Failed to parse domain config file: " . json_last_error_msg(), true);
            return null;
        }
        logMessage("Loaded domain-specific config from {$domain_config_file}");
    }
    // Fall back to default config
    elseif (file_exists($default_config_file)) {
        $config = json_decode(file_get_contents($default_config_file), true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            logMessage("Failed to parse default config file: " . json_last_error_msg(), true);
            return null;
        }
        logMessage("Loaded default config from {$default_config_file}");
    }
    // No config file found
    else {
        logMessage("No configuration file found, using built-in defaults");
        $config = [
            'proxy_default' => false,
            'proxy_record' => [
                'A' => [],
                'CNAME' => [],
                'AAAA' => []
            ]
        ];
    }

    return $config;
}

/**
 * Check if a specific record should be proxied through Cloudflare
 */
function is_proxied($record_type, $record_name, $domain_settings) {
    // Remove domain suffix from record name for comparison
    global $domain;
    $short_name = str_replace('.' . $domain, '', $record_name);
    $short_name = rtrim($short_name, '.');

    // Special case: localhost is never proxied
    if ($short_name == 'localhost' || $record_name == 'localhost') {
        return false;
    }

    // Check if record type has specific settings
    if (isset($domain_settings['proxy_record'][$record_type])) {
        $type_config = $domain_settings['proxy_record'][$record_type];

        // If it's an array, check for specific record
        if (is_array($type_config)) {
            if (isset($type_config[$short_name])) {
                return $type_config[$short_name] === true;
            }
        }
        // If it's a boolean, apply to all records of this type
        elseif (is_bool($type_config)) {
            return $type_config === true;
        }
    }

    // Fall back to default proxy setting
    return isset($domain_settings['proxy_default']) && $domain_settings['proxy_default'] === true;
}

/**
 * Qualify a record name with the domain if needed
 */
function qualifyRecordName($name, $domain) {
    $name = trim($name);

    // Already qualified or is root
    if ($name === $domain || $name === '@' || $name === '') {
        return $domain;
    }

    // Already has domain suffix
    if (substr($name, -strlen('.' . $domain)) === '.' . $domain) {
        return rtrim($name, '.');
    }

    // Needs qualification
    return rtrim($name . '.' . $domain, '.');
}

/**
 * Compare two values for DNS record matching
 */
function compare_records($value1, $value2) {
    // Handle null/empty values
    if (empty($value1) && empty($value2)) {
        return true;
    }

    // Convert to strings and compare case-insensitively
    return strcasecmp(trim((string)$value1), trim((string)$value2)) === 0;
}

/**
 * Get DNS zone records from cPanel
 */
function getCpanelZoneRecords($domain) {
    logMessage("Reading DNS zone from cPanel for domain: {$domain}");

    // Use cPanel's dumpzone API
    $zone_file = "/var/named/{$domain}.db";

    // Alternative: Use WHM API
    // exec("whmapi1 dumpzone domain={$domain} --output=json", $output, $return_code);

    if (!file_exists($zone_file)) {
        logMessage("Zone file not found: {$zone_file}", true);
        return null;
    }

    $zone_content = file_get_contents($zone_file);
    if ($zone_content === false) {
        logMessage("Failed to read zone file: {$zone_file}", true);
        return null;
    }

    return parseZoneFile($zone_content, $domain);
}

/**
 * Parse a BIND zone file into structured records
 */
function parseZoneFile($zone_content, $domain) {
    $records = [
        'A' => [],
        'AAAA' => [],
        'CNAME' => [],
        'MX' => [],
        'TXT' => [],
        'SRV' => [],
        'PTR' => [],
        'NS' => []
    ];

    $lines = explode("\n", $zone_content);
    $default_ttl = 14400; // Default TTL

    foreach ($lines as $line) {
        // Remove comments
        $line = preg_replace('/;.*$/', '', $line);
        $line = trim($line);

        // Skip empty lines
        if (empty($line)) {
            continue;
        }

        // Check for $TTL directive
        if (preg_match('/^\$TTL\s+(\d+)/', $line, $matches)) {
            $default_ttl = intval($matches[1]);
            continue;
        }

        // Skip $ORIGIN and other directives
        if (strpos($line, '$') === 0) {
            continue;
        }

        // Parse record line
        // Format: name [ttl] [class] type data
        $parts = preg_split('/\s+/', $line, 5);

        if (count($parts) < 4) {
            continue;
        }

        $name = $parts[0];
        $ttl = $default_ttl;
        $class = 'IN';
        $type = '';
        $data = '';

        // Determine which parts are which
        $offset = 1;

        // Check if second part is TTL (numeric)
        if (is_numeric($parts[$offset])) {
            $ttl = intval($parts[$offset]);
            $offset++;
        }

        // Check if next part is class
        if (isset($parts[$offset]) && in_array(strtoupper($parts[$offset]), ['IN', 'CS', 'CH', 'HS'])) {
            $class = strtoupper($parts[$offset]);
            $offset++;
        }

        // Type and data
        if (isset($parts[$offset])) {
            $type = strtoupper($parts[$offset]);
            $offset++;
        }

        if (isset($parts[$offset])) {
            $data = $parts[$offset];
        }

        // Normalize name
        if ($name === '@') {
            $name = $domain;
        } elseif (!preg_match('/\.$/', $name)) {
            // Not fully qualified, add domain
            if (strpos($name, '.') === false || strpos($name, $domain) === false) {
                $name = $name . '.' . $domain;
            }
        }
        $name = rtrim($name, '.');

        // Store record by type
        if (isset($records[$type])) {
            $record = [
                'name' => $name,
                'ttl' => $ttl,
                'data' => $data
            ];

            // Parse MX priority
            if ($type === 'MX') {
                // Data format: "priority hostname"
                $mx_parts = preg_split('/\s+/', $data, 2);
                if (count($mx_parts) === 2) {
                    $record['priority'] = intval($mx_parts[0]);
                    $record['data'] = rtrim($mx_parts[1], '.');
                }
            }

            // Parse SRV record
            if ($type === 'SRV') {
                // Data format: "priority weight port target"
                $srv_parts = preg_split('/\s+/', $data, 4);
                if (count($srv_parts) === 4) {
                    $record['priority'] = intval($srv_parts[0]);
                    $record['weight'] = intval($srv_parts[1]);
                    $record['port'] = intval($srv_parts[2]);
                    $record['data'] = rtrim($srv_parts[3], '.');
                }
            }

            // Clean TXT records
            if ($type === 'TXT') {
                $record['data'] = trim($data, '"');
            }

            $records[$type][] = $record;
        }
    }

    logMessage("Parsed zone file: " . json_encode(array_map('count', $records)));
    return $records;
}

/**
 * Main synchronization logic
 */
try {
    logMessage("=== Starting Cloudflare DNS Sync ===");

    // Load domain configuration
    $domain_settings = loadDomainConfig($domain);
    if ($domain_settings === null) {
        logMessage("Failed to load domain configuration", true);
        exit(1);
    }

    // Initialize Cloudflare API
    logMessage("Initializing Cloudflare API connection");

    $key = new \Cloudflare\API\Auth\APIKey($cloudflare_email, $cloudflare_api_key);
    $adapter = new \Cloudflare\API\Adapter\Guzzle($key);

    // Get zone ID
    $zones = new \Cloudflare\API\Endpoints\Zones($adapter);

    try {
        $zoneID = $zones->getZoneID($domain);
        logMessage("Found Cloudflare zone ID: {$zoneID}");
    } catch (\Exception $e) {
        // Zone doesn't exist, try to create it
        logMessage("Zone not found on Cloudflare, attempting to create it");

        try {
            $result = $zones->addZone($domain);
            $zoneID = $zones->getZoneID($domain);
            logMessage("Created Cloudflare zone with ID: {$zoneID}");
        } catch (\Exception $e) {
            logMessage("Failed to create zone: " . $e->getMessage(), true);
            exit(1);
        }
    }

    // Get DNS records from cPanel
    $cpanel_records = getCpanelZoneRecords($domain);
    if ($cpanel_records === null) {
        logMessage("Failed to read cPanel DNS records", true);
        exit(1);
    }

    // Get existing Cloudflare records
    logMessage("Fetching existing Cloudflare DNS records");
    $dns = new \Cloudflare\API\Endpoints\DNS($adapter);

    $existingRecords = [];
    $page = 1;
    $per_page = 500;

    do {
        $result = $dns->listRecords($zoneID, '', '', '', $page, $per_page);
        $existingRecords = array_merge($existingRecords, $result->result);
        $page++;
    } while (count($result->result) === $per_page);

    logMessage("Found " . count($existingRecords) . " existing Cloudflare records");

    // Convert cPanel records to Cloudflare format
    $desired_records = [];

    foreach (['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV', 'PTR'] as $record_type) {
        if (!isset($cpanel_records[$record_type])) {
            continue;
        }

        foreach ($cpanel_records[$record_type] as $record) {
            $cf_record = (object)[
                'type' => $record_type,
                'name' => qualifyRecordName($record['name'], $domain),
                'content' => $record['data'],
                'ttl' => $use_cpanel_ttl ? $record['ttl'] : 1,
                'proxied' => false
            ];

            // Set proxy status for A, AAAA, CNAME
            if (in_array($record_type, ['A', 'AAAA', 'CNAME'])) {
                $cf_record->proxied = is_proxied($record_type, $cf_record->name, $domain_settings);
            }

            // Add priority for MX records
            if ($record_type === 'MX' && isset($record['priority'])) {
                $cf_record->priority = $record['priority'];
            }

            // Add SRV record data
            if ($record_type === 'SRV') {
                $cf_record->data = (object)[
                    'priority' => $record['priority'] ?? 0,
                    'weight' => $record['weight'] ?? 0,
                    'port' => $record['port'] ?? 0,
                    'target' => $record['data']
                ];
            }

            $desired_records[] = $cf_record;
        }
    }

    logMessage("Converted " . count($desired_records) . " cPanel records to Cloudflare format");

    // Compare and categorize records
    $recordsToAdd = [];
    $recordsThatExist = [];
    $keysToDelete = [];

    // Find records to add
    foreach ($desired_records as $desired) {
        $found = false;

        foreach ($existingRecords as $existing) {
            // Compare records
            $matches = compare_records($existing->type, $desired->type) &&
                      compare_records($existing->name, $desired->name) &&
                      compare_records($existing->content, $desired->content);

            // Check proxy status
            if ($matches && isset($existing->proxied) && isset($desired->proxied)) {
                $matches = $matches && ($existing->proxied == $desired->proxied);
            }

            // Check MX priority
            if ($matches && $desired->type === 'MX') {
                $matches = $matches && compare_records($existing->priority, $desired->priority);
            }

            // Check SRV data
            if ($matches && $desired->type === 'SRV' && isset($existing->data) && isset($desired->data)) {
                $matches = $matches &&
                          compare_records($existing->data->priority, $desired->data->priority) &&
                          compare_records($existing->data->weight, $desired->data->weight) &&
                          compare_records($existing->data->port, $desired->data->port) &&
                          compare_records($existing->data->target, $desired->data->target);
            }

            if ($matches) {
                $found = true;
                $recordsThatExist[] = $existing->id;
                break;
            }
        }

        if (!$found) {
            $recordsToAdd[] = $desired;
        }
    }

    // Find records to delete
    foreach ($existingRecords as $existing) {
        // Skip NS records (don't delete Cloudflare nameservers)
        if ($existing->type === 'NS') {
            continue;
        }

        // Skip if already marked as existing
        if (in_array($existing->id, $recordsThatExist)) {
            continue;
        }

        $should_delete = true;

        foreach ($desired_records as $desired) {
            $matches = compare_records($existing->type, $desired->type) &&
                      compare_records($existing->name, $desired->name) &&
                      compare_records($existing->content, $desired->content);

            if ($matches) {
                $should_delete = false;
                break;
            }
        }

        if ($should_delete) {
            $keysToDelete[] = $existing->id;
        }
    }

    logMessage("Records to add: " . count($recordsToAdd));
    logMessage("Records to delete: " . count($keysToDelete));
    logMessage("Records unchanged: " . count($recordsThatExist));

    // Delete obsolete records
    foreach ($keysToDelete as $recordId) {
        try {
            $dns->deleteRecord($zoneID, $recordId);
            logMessage("Deleted record ID: {$recordId}");
        } catch (\Exception $e) {
            logMessage("Failed to delete record {$recordId}: " . $e->getMessage(), true);
        }
    }

    // Add new records
    foreach ($recordsToAdd as $record) {
        try {
            $details = [];

            // Add priority for MX
            if ($record->type === 'MX' && isset($record->priority)) {
                $details['priority'] = $record->priority;
            }

            // Add proxy status
            if (isset($record->proxied)) {
                $details['proxied'] = $record->proxied;
            }

            // Add SRV data
            if ($record->type === 'SRV' && isset($record->data)) {
                $details['data'] = $record->data;
            }

            $dns->addRecord($zoneID, $record->type, $record->name, $record->content, $record->ttl, false, '', $details);

            logMessage("Added {$record->type} record: {$record->name} -> {$record->content}" .
                      ($record->proxied ?? false ? " (proxied)" : ""));
        } catch (\Exception $e) {
            logMessage("Failed to add record {$record->type} {$record->name}: " . $e->getMessage(), true);
        }
    }

    logMessage("=== Cloudflare DNS Sync Complete ===");

    // If there were errors, display them and exit with error code
    if ($hasErrors) {
        echo "Cloudflare DNS Sync completed with errors:\n\n";
        echo implode("\n\n", $errorList);
        exit(1);
    }

    exit(0);

} catch (\Exception $e) {
    logMessage("Fatal error: " . $e->getMessage(), true);
    logMessage("Stack trace: " . $e->getTraceAsString());

    echo "Cloudflare DNS Sync failed: " . $e->getMessage() . "\n";
    exit(1);
}
