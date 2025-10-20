#!/bin/bash
#
# cPanel/WHM Cloudflare DNS Sync - Installation Script
#
# This script installs the Cloudflare DNS synchronization plugin for cPanel/WHM.
# It copies the necessary files and sets up the hook system.
#
# Usage: bash install.sh
#
# Author: Claude Code
# Version: 2.0.0
# License: MIT
#

set -e  # Exit on error

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Installation paths
CPANEL_SCRIPTS_DIR="/usr/local/cpanel/scripts"
INSTALL_DIR="${CPANEL_SCRIPTS_DIR}/cloudflare_dns_sync"
HOOK_SCRIPT="${CPANEL_SCRIPTS_DIR}/dns_zone_post.php"

# Source directory (current directory)
SOURCE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

echo -e "${BLUE}========================================${NC}"
echo -e "${BLUE}cPanel Cloudflare DNS Sync - Installer${NC}"
echo -e "${BLUE}========================================${NC}"
echo ""

# Check if running as root
if [ "$EUID" -ne 0 ]; then
    echo -e "${RED}ERROR: This script must be run as root${NC}"
    echo "Please run: sudo bash install.sh"
    exit 1
fi

# Check if cPanel is installed
if [ ! -d "/usr/local/cpanel" ]; then
    echo -e "${RED}ERROR: cPanel/WHM does not appear to be installed${NC}"
    echo "This plugin requires cPanel/WHM to be installed."
    exit 1
fi

echo -e "${GREEN}✓${NC} cPanel/WHM detected"

# Check for PHP
PHP_BIN="/usr/local/cpanel/3rdparty/bin/php"
if [ ! -x "$PHP_BIN" ]; then
    echo -e "${RED}ERROR: PHP binary not found at ${PHP_BIN}${NC}"
    exit 1
fi

PHP_VERSION=$($PHP_BIN -r 'echo PHP_VERSION;')
echo -e "${GREEN}✓${NC} PHP detected (version ${PHP_VERSION})"

# Check for Composer
COMPOSER_BIN="/usr/local/cpanel/3rdparty/bin/composer"
if [ ! -x "$COMPOSER_BIN" ]; then
    echo -e "${YELLOW}WARNING: Composer not found at ${COMPOSER_BIN}${NC}"
    echo "Attempting to use system composer..."
    COMPOSER_BIN=$(which composer 2>/dev/null || echo "")

    if [ -z "$COMPOSER_BIN" ]; then
        echo -e "${RED}ERROR: Composer is required but not found${NC}"
        echo "Please install Composer first: https://getcomposer.org/download/"
        exit 1
    fi
fi

echo -e "${GREEN}✓${NC} Composer detected"

# Create installation directory
echo ""
echo "Creating installation directory..."
mkdir -p "$INSTALL_DIR"
echo -e "${GREEN}✓${NC} Created ${INSTALL_DIR}"

# Copy plugin files
echo ""
echo "Copying plugin files..."

# Copy main sync directory
cp -r "${SOURCE_DIR}/cpanel_cf_dns_sync" "${CPANEL_SCRIPTS_DIR}/"
echo -e "${GREEN}✓${NC} Copied cpanel_cf_dns_sync directory"

# Copy main hook script
cp "${SOURCE_DIR}/dns_zone_post.php" "${HOOK_SCRIPT}"
chmod +x "${HOOK_SCRIPT}"
echo -e "${GREEN}✓${NC} Copied dns_zone_post.php hook script"

# Install Composer dependencies
echo ""
echo "Installing PHP dependencies..."
cd "${CPANEL_SCRIPTS_DIR}/cpanel_cf_dns_sync"

if $COMPOSER_BIN install --no-dev --optimize-autoloader 2>&1 | grep -v "^Loading"; then
    echo -e "${GREEN}✓${NC} Composer dependencies installed"
else
    echo -e "${RED}ERROR: Failed to install Composer dependencies${NC}"
    exit 1
fi

# Set proper permissions
echo ""
echo "Setting permissions..."
chown -R root:root "${CPANEL_SCRIPTS_DIR}/cpanel_cf_dns_sync"
chmod -R 755 "${CPANEL_SCRIPTS_DIR}/cpanel_cf_dns_sync"
chmod 600 "${CPANEL_SCRIPTS_DIR}/cpanel_cf_dns_sync/domains/"*.json 2>/dev/null || true
echo -e "${GREEN}✓${NC} Permissions set"

# Install as cPanel hook
echo ""
echo "Installing cPanel hook..."

# Create hook configuration for cPanel
HOOK_DIR="/var/cpanel/hooks/whostmgr/Dns"
mkdir -p "$HOOK_DIR"

# Create hook descriptor
cat > "${HOOK_DIR}/cloudflare_sync.php" <<'EOF'
#!/usr/local/cpanel/3rdparty/bin/php
<?php
/**
 * cPanel Hook: DNS Zone Change
 * Triggers Cloudflare DNS synchronization
 */

$domain = $ARGV[1] ?? '';

if (!empty($domain)) {
    $hook_data = json_encode([
        'domain' => $domain,
        'timestamp' => time()
    ]);

    putenv("CPANEL_HOOK_DATA={$hook_data}");

    passthru('/usr/local/cpanel/scripts/dns_zone_post.php 2>&1', $return_code);
    exit($return_code);
}
EOF

chmod +x "${HOOK_DIR}/cloudflare_sync.php"
echo -e "${GREEN}✓${NC} cPanel hook installed"

# Installation complete
echo ""
echo -e "${BLUE}========================================${NC}"
echo -e "${GREEN}Installation Complete!${NC}"
echo -e "${BLUE}========================================${NC}"
echo ""
echo "Next steps:"
echo ""
echo "1. Configure your Cloudflare API credentials:"
echo "   Edit: ${HOOK_SCRIPT}"
echo "   Set your Cloudflare email and Global API Key"
echo ""
echo "2. Test the connection:"
echo "   ${HOOK_SCRIPT} verify"
echo ""
echo "3. (Optional) Configure per-domain proxy settings:"
echo "   ${CPANEL_SCRIPTS_DIR}/cpanel_cf_dns_sync/domains/default.json"
echo ""
echo "4. Test configuration files:"
echo "   ${HOOK_SCRIPT} test_config"
echo ""
echo "5. Manual sync a domain (optional):"
echo "   ${HOOK_SCRIPT} sync yourdomain.com"
echo ""
echo -e "${YELLOW}Important:${NC} Make sure to add your Cloudflare credentials before using!"
echo ""
echo "For more information, see the README.md file."
echo ""
