<?php
/**
 * Cloudflare API Connection Verification
 *
 * This script verifies that the Cloudflare API credentials are valid
 * and the connection is working properly.
 *
 * @author Claude Code
 * @version 2.0.0
 * @license MIT
 */

// Load configuration from parent script
$cloudflare_email = $GLOBALS['cloudflare_email'] ?? '';
$cloudflare_api_key = $GLOBALS['cloudflare_api_key'] ?? '';

// Check if credentials are set
if (empty($cloudflare_email) || empty($cloudflare_api_key)) {
    echo "ERROR: Cloudflare API credentials not configured!\n\n";
    echo "Please edit the configuration section in dns_zone_post.php and add:\n";
    echo "  - \$cloudflare_email: Your Cloudflare account email\n";
    echo "  - \$cloudflare_api_key: Your Cloudflare Global API Key\n\n";
    echo "You can get your Global API Key from:\n";
    echo "  https://dash.cloudflare.com/profile/api-tokens\n";
    exit(1);
}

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

echo "Testing Cloudflare API Connection...\n\n";
echo "Email: {$cloudflare_email}\n";
echo "API Key: " . substr($cloudflare_api_key, 0, 8) . "..." . substr($cloudflare_api_key, -4) . "\n\n";

try {
    // Initialize Cloudflare API
    $key = new \Cloudflare\API\Auth\APIKey($cloudflare_email, $cloudflare_api_key);
    $adapter = new \Cloudflare\API\Adapter\Guzzle($key);
    $user = new \Cloudflare\API\Endpoints\User($adapter);

    // Try to get user ID
    $userId = $user->getUserID();

    echo "✓ SUCCESS: Connection verified!\n\n";
    echo "User ID: {$userId}\n";
    echo "Email: {$user->getUserDetails()->email}\n\n";

    // Get list of zones
    $zones = new \Cloudflare\API\Endpoints\Zones($adapter);
    $zoneList = $zones->listZones();

    echo "Available Zones: " . count($zoneList->result) . "\n";

    if (count($zoneList->result) > 0) {
        echo "\nZones in your Cloudflare account:\n";
        foreach ($zoneList->result as $zone) {
            echo "  - {$zone->name} (ID: {$zone->id})\n";
        }
    }

    echo "\nCloudflare API connection is working correctly!\n";
    exit(0);

} catch (\Exception $e) {
    echo "✗ ERROR: Connection failed!\n\n";
    echo "Error message: " . $e->getMessage() . "\n\n";

    if (strpos($e->getMessage(), 'Invalid') !== false || strpos($e->getMessage(), 'Authentication') !== false) {
        echo "This looks like an authentication error. Please verify:\n";
        echo "  1. Your email address is correct\n";
        echo "  2. Your API key is correct (use Global API Key, not API Token)\n";
        echo "  3. Your API key hasn't been revoked\n\n";
        echo "Get your Global API Key from:\n";
        echo "  https://dash.cloudflare.com/profile/api-tokens\n";
    }

    exit(1);
}
