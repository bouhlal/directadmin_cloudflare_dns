#!/bin/bash
#
# cPanel/WHM Cloudflare DNS Sync - Uninstallation Script
#
# This script removes the Cloudflare DNS synchronization plugin from cPanel/WHM.
#
# Usage: bash uninstall.sh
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
INSTALL_DIR="${CPANEL_SCRIPTS_DIR}/cpanel_cf_dns_sync"
HOOK_SCRIPT="${CPANEL_SCRIPTS_DIR}/dns_zone_post.php"
HOOK_DIR="/var/cpanel/hooks/whostmgr/Dns"

echo -e "${BLUE}===========================================${NC}"
echo -e "${BLUE}cPanel Cloudflare DNS Sync - Uninstaller${NC}"
echo -e "${BLUE}===========================================${NC}"
echo ""

# Check if running as root
if [ "$EUID" -ne 0 ]; then
    echo -e "${RED}ERROR: This script must be run as root${NC}"
    echo "Please run: sudo bash uninstall.sh"
    exit 1
fi

# Confirm uninstallation
echo -e "${YELLOW}WARNING: This will remove the Cloudflare DNS sync plugin${NC}"
echo "The following will be removed:"
echo "  - ${HOOK_SCRIPT}"
echo "  - ${INSTALL_DIR}"
echo "  - ${HOOK_DIR}/cloudflare_sync.php"
echo ""
read -p "Are you sure you want to continue? (yes/no): " -r
echo

if [[ ! $REPLY =~ ^[Yy][Ee][Ss]$ ]]; then
    echo "Uninstallation cancelled."
    exit 0
fi

# Remove files
echo "Removing plugin files..."

if [ -f "$HOOK_SCRIPT" ]; then
    rm -f "$HOOK_SCRIPT"
    echo -e "${GREEN}✓${NC} Removed ${HOOK_SCRIPT}"
fi

if [ -d "$INSTALL_DIR" ]; then
    rm -rf "$INSTALL_DIR"
    echo -e "${GREEN}✓${NC} Removed ${INSTALL_DIR}"
fi

if [ -f "${HOOK_DIR}/cloudflare_sync.php" ]; then
    rm -f "${HOOK_DIR}/cloudflare_sync.php"
    echo -e "${GREEN}✓${NC} Removed cPanel hook"
fi

echo ""
echo -e "${BLUE}===========================================${NC}"
echo -e "${GREEN}Uninstallation Complete!${NC}"
echo -e "${BLUE}===========================================${NC}"
echo ""
echo "The Cloudflare DNS sync plugin has been removed from your system."
echo ""
