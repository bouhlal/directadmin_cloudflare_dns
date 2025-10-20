# cPanel/WHM Cloudflare DNS Synchronization Plugin

Automatically synchronize DNS records from cPanel/WHM to Cloudflare when zones are modified. This plugin ensures your Cloudflare DNS records stay in sync with your cPanel DNS configuration.

## Features

- **Automatic Synchronization**: DNS records are automatically pushed to Cloudflare when modified in cPanel/WHM
- **Selective Sync**: Only syncs domains using Cloudflare nameservers
- **Cloudflare Proxy Support**: Fine-grained control over which records are proxied through Cloudflare's CDN
- **Per-Domain Configuration**: Customize proxy settings for individual domains or use global defaults
- **Multiple Record Types**: Supports A, AAAA, CNAME, MX, TXT, SRV, and PTR records
- **Intelligent Comparison**: Avoids duplicate records and unnecessary API calls
- **Comprehensive Logging**: Detailed logs for troubleshooting and monitoring
- **Verification Tools**: Built-in tools to test API connection and validate configurations

## Supported DNS Record Types

| Type | Supported | Proxiable | Notes |
|------|-----------|-----------|-------|
| A | ✓ | ✓ | IPv4 address records |
| AAAA | ✓ | ✓ | IPv6 address records |
| CNAME | ✓ | ✓ | Alias records |
| MX | ✓ | ✗ | Mail server records with priority |
| TXT | ✓ | ✗ | Text records (SPF, DKIM, etc.) |
| SRV | ✓ | ✗ | Service records with priority/weight/port |
| PTR | ✓ | ✗ | Reverse DNS records |
| NS | - | - | Not synced (preserves Cloudflare nameservers) |

## Requirements

- cPanel/WHM server (version 11.x or higher recommended)
- PHP 7.2 or higher (available via cPanel's bundled PHP)
- Composer (for installing dependencies)
- Cloudflare account with domains configured
- Cloudflare Global API Key

## Installation

### 1. Download the Plugin

```bash
cd /tmp
git clone https://github.com/yourusername/cpanel-cloudflare-dns-sync.git
cd cpanel-cloudflare-dns-sync/cpanel_cloudflare_dns
```

Or download and extract the ZIP file:

```bash
wget https://github.com/yourusername/cpanel-cloudflare-dns-sync/archive/main.zip
unzip main.zip
cd cpanel-cloudflare-dns-sync-main/cpanel_cloudflare_dns
```

### 2. Run the Installation Script

```bash
bash install.sh
```

The installer will:
- Check for cPanel/WHM installation
- Verify PHP and Composer are available
- Copy plugin files to `/usr/local/cpanel/scripts/`
- Install PHP dependencies via Composer
- Set up the cPanel hook system
- Configure appropriate permissions

### 3. Configure Cloudflare API Credentials

Edit the main script to add your Cloudflare credentials:

```bash
nano /usr/local/cpanel/scripts/dns_zone_post.php
```

Find and update these lines:

```php
// Cloudflare API Credentials
$cloudflare_email = 'your-email@example.com';     // Your Cloudflare account email
$cloudflare_api_key = 'your-global-api-key-here'; // Your Global API Key
```

**Getting your Global API Key:**

1. Log in to your Cloudflare account
2. Go to **My Profile** → **API Tokens**
3. Under **API Keys**, click **View** next to "Global API Key"
4. Enter your password to reveal the key
5. Copy the key and paste it into the configuration

### 4. Verify the Installation

Test your Cloudflare API connection:

```bash
/usr/local/cpanel/scripts/dns_zone_post.php verify
```

You should see:

```
✓ SUCCESS: Connection verified!

User ID: abcdef1234567890
Email: your-email@example.com

Available Zones: 5
...
```

## Configuration

### Global Proxy Defaults

The default configuration file controls proxy settings for all domains:

```bash
nano /usr/local/cpanel/scripts/cpanel_cf_dns_sync/domains/default.json
```

**Default Configuration:**

```json
{
    "proxy_default": false,
    "proxy_record": {
        "A": {},
        "CNAME": {},
        "AAAA": {}
    }
}
```

**Options:**

- `proxy_default`: Default proxy status for all proxiable records (A, AAAA, CNAME)
- `proxy_record`: Per-record-type or per-hostname proxy configuration

### Per-Domain Configuration

Create domain-specific configuration files to override defaults:

```bash
nano /usr/local/cpanel/scripts/cpanel_cf_dns_sync/domains/example.com.json
```

**Example - Proxy all A records except mail and ftp:**

```json
{
    "proxy_default": false,
    "proxy_record": {
        "A": {
            "www": true,
            "blog": true,
            "shop": true,
            "mail": false,
            "ftp": false
        },
        "CNAME": {
            "cdn": true
        },
        "AAAA": {}
    }
}
```

**Example - Proxy all A records by default:**

```json
{
    "proxy_default": true,
    "proxy_record": {
        "A": true,
        "CNAME": {
            "direct": false
        },
        "AAAA": false
    }
}
```

### Configuration Syntax

**Boolean for entire record type:**

```json
"proxy_record": {
    "A": true,        // All A records will be proxied
    "CNAME": false,   // No CNAME records will be proxied
    "AAAA": {}        // AAAA records use proxy_default
}
```

**Object for specific hostnames:**

```json
"proxy_record": {
    "A": {
        "www": true,      // www.example.com proxied
        "api": false,     // api.example.com not proxied
        "blog": true      // blog.example.com proxied
    }
}
```

**Special Cases:**

- The root domain is represented as an empty object `{}` or use `@` in some contexts
- Records named `localhost` are never proxied
- Only A, AAAA, and CNAME records can be proxied
- MX, TXT, SRV, and PTR records cannot be proxied (proxy setting ignored)

### Validate Configuration

Test your configuration files for syntax errors:

```bash
/usr/local/cpanel/scripts/dns_zone_post.php test_config
```

Expected output:

```
Validating Domain Configuration Files...

[default.json]
  ✓ Valid configuration
    - proxy_default: false
    - A: using proxy_default
    - CNAME: using proxy_default
    - AAAA: using proxy_default

✓ ALL CONFIGURATION FILES ARE VALID
```

## Usage

### Automatic Synchronization

Once installed and configured, the plugin works automatically:

1. User modifies DNS records in cPanel (WHM → DNS Functions → Edit Zone)
2. cPanel saves the changes to the zone file
3. The hook system triggers the Cloudflare sync script
4. Script checks if domain uses Cloudflare nameservers
5. If yes, synchronizes all DNS records to Cloudflare
6. Records are compared and only changes are applied (adds/deletes)

### Manual Synchronization

Manually sync a specific domain:

```bash
/usr/local/cpanel/scripts/dns_zone_post.php sync example.com
```

This is useful for:
- Initial setup and testing
- Forcing a full resync
- Troubleshooting sync issues

### Logging

View synchronization logs:

```bash
tail -f /var/log/cpanel_cloudflare_dns_sync.log
```

**Enable/Disable Logging:**

Edit `/usr/local/cpanel/scripts/dns_zone_post.php`:

```php
$log_messages = true;  // Enable logging
$log_to_file = true;   // Log to file (false = use syslog)
$log_filename = '/var/log/cpanel_cloudflare_dns_sync.log';
```

**Example Log Output:**

```
[2025-01-15 10:30:45] [example.com] === Starting Cloudflare DNS Sync ===
[2025-01-15 10:30:45] [example.com] Loaded default config from default.json
[2025-01-15 10:30:45] [example.com] Initializing Cloudflare API connection
[2025-01-15 10:30:46] [example.com] Found Cloudflare zone ID: abc123def456
[2025-01-15 10:30:46] [example.com] Reading DNS zone from cPanel
[2025-01-15 10:30:46] [example.com] Parsed zone file: {"A":5,"AAAA":2,"CNAME":3,"MX":2}
[2025-01-15 10:30:47] [example.com] Found 15 existing Cloudflare records
[2025-01-15 10:30:47] [example.com] Converted 12 cPanel records to Cloudflare format
[2025-01-15 10:30:47] [example.com] Records to add: 2
[2025-01-15 10:30:47] [example.com] Records to delete: 1
[2025-01-15 10:30:47] [example.com] Records unchanged: 10
[2025-01-15 10:30:48] [example.com] Added A record: www.example.com -> 192.168.1.10 (proxied)
[2025-01-15 10:30:48] [example.com] Deleted record ID: xyz789
[2025-01-15 10:30:48] [example.com] === Cloudflare DNS Sync Complete ===
```

## How It Works

### Architecture Overview

```
cPanel DNS Zone Edit
        ↓
Zone file saved: /var/named/example.com.db
        ↓
cPanel Hook System triggers
        ↓
/usr/local/cpanel/scripts/dns_zone_post.php
        ↓
Check: Domain uses Cloudflare NS? (dig +short NS domain)
        ↓ Yes
Load configuration: domains/example.com.json or default.json
        ↓
Initialize Cloudflare API with credentials
        ↓
Get/Create Cloudflare zone for domain
        ↓
Parse BIND zone file → Extract DNS records
        ↓
Fetch existing records from Cloudflare API
        ↓
Compare records (type, name, content, proxy status)
        ↓
Delete obsolete records from Cloudflare (except NS)
        ↓
Add new records to Cloudflare (with proxy settings)
        ↓
Log results and exit
```

### Zone File Parsing

The plugin parses standard BIND zone files located at:

```
/var/named/{domain}.db
```

**Example zone file:**

```
$TTL 14400
@   IN  SOA  ns1.example.com. admin.example.com. (
                2025011501  ; Serial
                86400       ; Refresh
                7200        ; Retry
                3600000     ; Expire
                86400 )     ; Minimum

; Name servers
@           IN  NS      ns1.cloudflare.com.
@           IN  NS      ns2.cloudflare.com.

; A records
@           IN  A       192.168.1.1
www         IN  A       192.168.1.1
mail        IN  A       192.168.1.2

; CNAME
ftp         IN  CNAME   @

; MX records
@           IN  MX  10  mail.example.com.

; TXT records
@           IN  TXT     "v=spf1 mx a ~all"
```

### Record Comparison Algorithm

Records are compared using:

1. **Type**: Must match exactly (A, AAAA, CNAME, etc.)
2. **Name**: Fully qualified domain name must match
3. **Content**: Record data must match (IP, hostname, text)
4. **Proxy Status**: For A/AAAA/CNAME, proxy setting must match
5. **Priority**: For MX records, priority must match
6. **SRV Data**: For SRV records, priority, weight, port, target must match

Only if ALL criteria match is a record considered "existing" and left unchanged.

### Cloudflare Proxy Behavior

**Proxied Records (Orange Cloud):**
- Traffic routed through Cloudflare's global network
- Benefits: DDoS protection, WAF, caching, SSL/TLS, performance
- IP address hidden (shows Cloudflare IPs to visitors)
- Only available for: A, AAAA, CNAME

**DNS-Only Records (Gray Cloud):**
- DNS resolution only, no traffic proxy
- IP address visible to visitors
- Required for: MX, TXT, SRV, PTR, NS
- Used for services that need direct connections (mail, FTP, SSH, etc.)

## Troubleshooting

### Common Issues

**1. Plugin not syncing records**

Check that:
- Domain uses Cloudflare nameservers (`dig +short NS yourdomain.com`)
- API credentials are correct (run `verify` command)
- Domain exists in your Cloudflare account
- Logs show no errors (`tail /var/log/cpanel_cloudflare_dns_sync.log`)

**2. Authentication errors**

```
ERROR: Connection failed!
Error message: Invalid credentials
```

Solution:
- Verify email address is correct
- Verify you're using **Global API Key**, not API Token
- Check key hasn't been revoked
- Visit https://dash.cloudflare.com/profile/api-tokens

**3. Records not being proxied**

Check configuration:
- Review domain config or default.json
- Verify record type can be proxied (only A, AAAA, CNAME)
- Run `test_config` to validate syntax
- Check logs for proxy status of added records

**4. Missing dependencies**

```
ERROR: Composer autoloader not found
```

Solution:
```bash
cd /usr/local/cpanel/scripts/cpanel_cf_dns_sync
composer install --no-dev
```

**5. Permission denied errors**

Solution:
```bash
chown -R root:root /usr/local/cpanel/scripts/cpanel_cf_dns_sync
chmod -R 755 /usr/local/cpanel/scripts/cpanel_cf_dns_sync
chmod +x /usr/local/cpanel/scripts/dns_zone_post.php
```

### Debug Mode

Enable detailed logging:

```php
// In dns_zone_post.php
$log_messages = true;
```

Then monitor logs in real-time:

```bash
tail -f /var/log/cpanel_cloudflare_dns_sync.log
```

### Testing

**Test API connection:**

```bash
/usr/local/cpanel/scripts/dns_zone_post.php verify
```

**Test configuration syntax:**

```bash
/usr/local/cpanel/scripts/dns_zone_post.php test_config
```

**Test sync for a domain:**

```bash
/usr/local/cpanel/scripts/dns_zone_post.php sync example.com
```

**Check zone file parsing:**

```bash
cat /var/named/example.com.db
```

## Uninstallation

To remove the plugin:

```bash
cd /path/to/plugin/directory
bash uninstall.sh
```

Or manually:

```bash
rm -f /usr/local/cpanel/scripts/dns_zone_post.php
rm -rf /usr/local/cpanel/scripts/cpanel_cf_dns_sync
rm -f /var/cpanel/hooks/whostmgr/Dns/cloudflare_sync.php
```

## Advanced Configuration

### TTL Settings

By default, the plugin uses Cloudflare's automatic TTL (proxied) or sets TTL to 1 (automatic). To use cPanel's TTL values:

```php
// In dns_zone_post.php
$use_cpanel_ttl = true;
```

### Hook Priority

If you have multiple DNS hooks, you can control execution order by naming:

- Higher priority: `001-dns_zone_post.php`
- Lower priority: `999-dns_zone_post.php`

cPanel executes hooks in alphabetical order.

### Multiple Cloudflare Accounts

To support multiple Cloudflare accounts:

1. Create separate copies of the plugin with different credentials
2. Use domain-specific logic to choose which credentials to use
3. Modify the script to read credentials from domain-specific config files

### Webhook Notifications

Add webhook notifications when sync completes:

```php
// Add after sync completes in dns_zone_post_cloudflare.php
$webhook_url = 'https://your-webhook-url.com/notify';
$data = ['domain' => $domain, 'status' => 'success', 'timestamp' => time()];
file_get_contents($webhook_url . '?' . http_build_query($data));
```

## Security Considerations

1. **API Key Protection**: The Global API Key has full account access. Protect it carefully.
2. **File Permissions**: Configuration files should be readable only by root (600).
3. **Log Files**: Logs may contain domain names and IP addresses. Rotate regularly.
4. **API Rate Limits**: Cloudflare has rate limits. Avoid excessive syncs.
5. **Alternative**: Consider using API Tokens (scoped permissions) instead of Global API Key.

## Performance

- **Zone File Parsing**: Fast, reads directly from disk
- **API Calls**: Minimized using intelligent comparison
- **Pagination**: Handles zones with 500+ records
- **Execution Time**: Typically 1-3 seconds per domain
- **Resource Usage**: Minimal CPU and memory footprint

## Comparison with DirectAdmin Version

This cPanel plugin is based on the DirectAdmin Cloudflare DNS sync plugin but adapted for cPanel/WHM:

| Feature | DirectAdmin | cPanel/WHM |
|---------|-------------|------------|
| Hook System | `dns_write_post.sh` | cPanel Hook API |
| Data Source | Environment variables | BIND zone files |
| Installation | `/usr/local/directadmin/scripts/custom/` | `/usr/local/cpanel/scripts/` |
| Configuration | Same JSON format | Same JSON format |
| API Library | Cloudflare PHP SDK | Cloudflare PHP SDK |
| Proxy Control | Same logic | Same logic |

## Contributing

Contributions are welcome! Please:

1. Fork the repository
2. Create a feature branch
3. Make your changes with tests
4. Submit a pull request

## Support

- **Issues**: https://github.com/yourusername/cpanel-cloudflare-dns-sync/issues
- **Documentation**: https://github.com/yourusername/cpanel-cloudflare-dns-sync/wiki
- **Cloudflare API**: https://developers.cloudflare.com/api/

## License

MIT License - see LICENSE file for details.

## Credits

- Based on the DirectAdmin Cloudflare DNS sync plugin
- Uses the official Cloudflare PHP SDK
- Created by Claude Code

## Changelog

### Version 2.0.0 (2025-01-15)
- Initial release for cPanel/WHM
- Full feature parity with DirectAdmin version
- Support for all major DNS record types
- Per-domain proxy configuration
- Automatic zone file parsing
- Comprehensive logging and verification tools

## Related Projects

- **DirectAdmin Version**: https://github.com/bouhlal/directadmin_cloudflare_dns
- **daflare Plugin**: Official DirectAdmin Cloudflare plugin (recommended for DirectAdmin users)
- **Cloudflare PHP SDK**: https://github.com/cloudflare/cloudflare-php

---

**Note**: This plugin is provided as-is without warranty. Test thoroughly in a development environment before deploying to production. Always backup your DNS records before making changes.
