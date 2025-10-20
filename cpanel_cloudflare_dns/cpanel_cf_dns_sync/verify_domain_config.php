<?php
/**
 * Domain Configuration Validation
 *
 * This script validates all domain configuration files against the JSON schema
 * to ensure they are properly formatted and contain valid settings.
 *
 * @author Claude Code
 * @version 2.0.0
 * @license MIT
 */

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
    echo "ERROR: Composer autoloader not found!\n\n";
    echo "Please run the following command to install dependencies:\n";
    echo "  cd " . __DIR__ . " && composer install\n";
    exit(1);
}

use Opis\JsonSchema\Validator;
use Opis\JsonSchema\Errors\ErrorFormatter;

echo "Validating Domain Configuration Files...\n\n";

// Load schema
$schema_file = __DIR__ . '/config_schema.json';
if (!file_exists($schema_file)) {
    echo "ERROR: Schema file not found: {$schema_file}\n";
    exit(1);
}

$schema_content = file_get_contents($schema_file);
$schema = json_decode($schema_content);

if (json_last_error() !== JSON_ERROR_NONE) {
    echo "ERROR: Failed to parse schema file: " . json_last_error_msg() . "\n";
    exit(1);
}

echo "Loaded schema from: {$schema_file}\n\n";

// Find all configuration files
$config_dir = __DIR__ . '/domains';
if (!is_dir($config_dir)) {
    echo "ERROR: Configuration directory not found: {$config_dir}\n";
    exit(1);
}

$config_files = glob($config_dir . '/*.json');

if (empty($config_files)) {
    echo "WARNING: No configuration files found in {$config_dir}\n";
    echo "Create a default.json file to set global proxy defaults.\n";
    exit(0);
}

echo "Found " . count($config_files) . " configuration file(s):\n";

// Validate each configuration file
$validator = new Validator();
$has_errors = false;

foreach ($config_files as $config_file) {
    $filename = basename($config_file);
    echo "\n[{$filename}]\n";

    // Load and parse JSON
    $config_content = file_get_contents($config_file);
    $config = json_decode($config_content);

    if (json_last_error() !== JSON_ERROR_NONE) {
        echo "  ✗ INVALID JSON: " . json_last_error_msg() . "\n";
        $has_errors = true;
        continue;
    }

    // Validate against schema
    $result = $validator->validate($config, $schema);

    if ($result->isValid()) {
        echo "  ✓ Valid configuration\n";

        // Show summary
        $config_array = json_decode($config_content, true);
        echo "    - proxy_default: " . ($config_array['proxy_default'] ? 'true' : 'false') . "\n";

        foreach (['A', 'AAAA', 'CNAME'] as $type) {
            if (isset($config_array['proxy_record'][$type])) {
                $setting = $config_array['proxy_record'][$type];

                if (is_bool($setting)) {
                    echo "    - {$type}: " . ($setting ? 'all proxied' : 'all not proxied') . "\n";
                } elseif (is_array($setting) && !empty($setting)) {
                    echo "    - {$type}: " . count($setting) . " specific record(s)\n";
                    foreach ($setting as $name => $proxied) {
                        echo "        • {$name}: " . ($proxied ? 'proxied' : 'not proxied') . "\n";
                    }
                } else {
                    echo "    - {$type}: using proxy_default\n";
                }
            }
        }
    } else {
        echo "  ✗ INVALID CONFIGURATION\n";
        $has_errors = true;

        // Format and display errors
        $formatter = new ErrorFormatter();
        $errors = $formatter->format($result->error());

        foreach ($errors as $error) {
            echo "    Error at: " . implode(' -> ', $error['data']['pointer']) . "\n";
            echo "    Message: " . $error['error'] . "\n";

            if (isset($error['keyword'])) {
                echo "    Type: " . $error['keyword'] . "\n";
            }

            echo "\n";
        }
    }
}

echo "\n" . str_repeat('=', 60) . "\n";

if ($has_errors) {
    echo "✗ VALIDATION FAILED: Some configuration files have errors\n";
    echo "\nPlease fix the errors and run this test again.\n";
    exit(1);
} else {
    echo "✓ ALL CONFIGURATION FILES ARE VALID\n";
    echo "\nYour domain configurations are correctly formatted.\n";
    exit(0);
}
