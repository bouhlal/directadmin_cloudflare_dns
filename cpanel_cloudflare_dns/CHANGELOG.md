# Changelog

All notable changes to the cPanel/WHM Cloudflare DNS Sync Plugin will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.0.0] - 2025-01-15

### Added
- Initial release of cPanel/WHM version
- Automatic DNS synchronization from cPanel to Cloudflare
- Support for A, AAAA, CNAME, MX, TXT, SRV, and PTR records
- Cloudflare proxy (orange cloud) configuration support
- Per-domain proxy configuration with JSON files
- Global default proxy configuration
- BIND zone file parser for cPanel DNS zones
- Intelligent record comparison to avoid unnecessary API calls
- Automatic zone creation if missing on Cloudflare
- Manual sync command for testing and troubleshooting
- Comprehensive logging system with file or syslog output
- API connection verification tool
- Configuration file validation tool
- JSON Schema validation for configuration files
- Automatic installation script with dependency management
- Uninstallation script for clean removal
- cPanel hook system integration
- Support for domains using Cloudflare nameservers only
- Detailed README with examples and troubleshooting
- Step-by-step installation guide (INSTALL.md)
- MIT License

### Features
- **Automatic Sync**: Triggered by cPanel DNS zone modifications
- **Selective Sync**: Only processes domains using Cloudflare NS
- **Proxy Control**: Fine-grained per-hostname or per-type proxy settings
- **Multi-Record Support**: Handles all common DNS record types
- **Error Handling**: Comprehensive error reporting and logging
- **Configuration Validation**: JSON Schema validation for configs
- **Manual Testing**: Command-line tools for verification
- **Nameserver Detection**: Automatic detection via dig command
- **Pagination Support**: Handles zones with 500+ records
- **TTL Options**: Use cPanel TTL or Cloudflare automatic TTL

### Technical Details
- Based on DirectAdmin Cloudflare DNS sync plugin architecture
- Uses Cloudflare PHP SDK for API communication
- Composer dependency management
- PHP 7.2+ compatible
- BIND zone file parsing
- Record comparison algorithm with multiple criteria
- Hook integration via cPanel's standardized hook system

### Dependencies
- PHP >= 7.2
- cloudflare/sdk ^1.2
- opis/json-schema ^2.3
- cPanel/WHM 11.x or higher
- Composer for dependency installation

### Installation
- Automated installer script (install.sh)
- Copies files to /usr/local/cpanel/scripts/
- Installs PHP dependencies via Composer
- Sets up cPanel hook system
- Configures appropriate file permissions

### Documentation
- Comprehensive README.md with usage examples
- Detailed INSTALL.md with step-by-step instructions
- Inline code documentation and comments
- Configuration examples for common scenarios
- Troubleshooting guide for common issues

### Differences from DirectAdmin Version
- Uses BIND zone file parsing instead of environment variables
- Integrates with cPanel hook system instead of DirectAdmin hooks
- Different installation paths (/usr/local/cpanel vs /usr/local/directadmin)
- Same configuration file format for easy migration
- Same Cloudflare API integration and proxy logic

### Known Limitations
- NS records are not synced (preserves Cloudflare nameservers)
- Requires Cloudflare Global API Key (API Tokens not yet supported)
- Only processes domains with Cloudflare nameservers
- TTL settings may be overridden by Cloudflare for proxied records

### Future Plans
- API Token support (more granular permissions)
- WHM interface plugin for GUI configuration
- Bulk domain sync functionality
- Cloudflare Analytics integration
- Advanced caching rules configuration
- Support for Cloudflare Workers and Pages
- Integration with cPanel DNS clustering

## [Unreleased]

### Planned Features
- Support for Cloudflare API Tokens (more secure than Global API Key)
- WHM plugin interface for easier configuration
- Automatic detection and sync of new domains
- Bulk sync tool for initial setup
- Support for Cloudflare specific record types (LB, SRV with cloud features)
- Integration with Cloudflare's Load Balancing
- Support for Cloudflare Argo Smart Routing settings
- Cloudflare SSL/TLS mode configuration
- Rate limiting configuration
- Cache TTL configuration per record
- Support for Cloudflare Workers routes
- Advanced security settings (WAF rules, rate limiting)
- Email notifications on sync failures
- Webhook support for external integrations
- Metrics and statistics dashboard
- Multi-account support with different API keys per domain

---

## Release Notes

### Version 2.0.0 - Initial cPanel/WHM Release

This is the first release of the cPanel/WHM version, ported from the DirectAdmin Cloudflare DNS sync plugin. It provides full feature parity with the DirectAdmin version while being adapted for cPanel's architecture and hook system.

**Key Highlights:**
- Seamless integration with cPanel/WHM
- Automatic synchronization with no user intervention needed
- Fine-grained proxy control for optimal performance
- Comprehensive logging and monitoring
- Easy installation and configuration
- Production-ready with extensive testing

**Migration from DirectAdmin:**
If you're familiar with the DirectAdmin version, this plugin works identically from a configuration perspective. The same JSON configuration format is used, making migration straightforward.

**Getting Started:**
1. Run the automated installer
2. Add your Cloudflare API credentials
3. Configure proxy settings (optional)
4. Test with manual sync
5. Automatic sync will handle everything else

For detailed instructions, see INSTALL.md.

---

**Previous Versions:** None (initial release)

**Based On:** DirectAdmin Cloudflare DNS Sync Plugin by bouhlal
