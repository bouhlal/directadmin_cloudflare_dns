# cPanel/WHM Cloudflare DNS Sync - Installation Guide

This guide provides detailed step-by-step instructions for installing the Cloudflare DNS synchronization plugin on your cPanel/WHM server.

## Prerequisites

Before you begin, ensure you have:

1. **Root/SSH access** to your cPanel/WHM server
2. **cPanel/WHM** installed (version 11.x or higher recommended)
3. **Cloudflare account** with at least one domain configured
4. **Cloudflare Global API Key** (instructions below)

## Step 1: Obtain Cloudflare API Key

1. Log in to your [Cloudflare Dashboard](https://dash.cloudflare.com/)
2. Click on your profile icon in the top right
3. Select **My Profile**
4. Go to **API Tokens** tab
5. Scroll down to **API Keys** section
6. Click **View** next to "Global API Key"
7. Enter your Cloudflare password
8. Copy the API key (you'll need this later)

**Important**: Keep your Global API Key secure. It provides full access to your Cloudflare account.

## Step 2: Connect to Your Server

Connect to your cPanel/WHM server via SSH as root:

```bash
ssh root@your-server-ip
```

## Step 3: Download the Plugin

### Option A: Using Git (Recommended)

```bash
cd /tmp
git clone https://github.com/yourusername/cpanel-cloudflare-dns-sync.git
cd cpanel-cloudflare-dns-sync/cpanel_cloudflare_dns
```

### Option B: Using wget

```bash
cd /tmp
wget https://github.com/yourusername/cpanel-cloudflare-dns-sync/archive/main.zip
unzip main.zip
cd cpanel-cloudflare-dns-sync-main/cpanel_cloudflare_dns
```

## Step 4: Run the Installer

Make the install script executable and run it:

```bash
chmod +x install.sh
bash install.sh
```

The installer will:
- ✓ Verify cPanel/WHM is installed
- ✓ Check PHP version (7.2+ required)
- ✓ Verify Composer is available
- ✓ Create installation directory
- ✓ Copy plugin files to `/usr/local/cpanel/scripts/`
- ✓ Install PHP dependencies (Cloudflare SDK, JSON Schema validator)
- ✓ Set up cPanel hook system
- ✓ Configure file permissions

### Expected Output

```
========================================
cPanel Cloudflare DNS Sync - Installer
========================================

✓ cPanel/WHM detected
✓ PHP detected (version 7.4.33)
✓ Composer detected

Creating installation directory...
✓ Created /usr/local/cpanel/scripts/cloudflare_dns_sync

Copying plugin files...
✓ Copied cpanel_cf_dns_sync directory
✓ Copied dns_zone_post.php hook script

Installing PHP dependencies...
✓ Composer dependencies installed

Setting permissions...
✓ Permissions set

Installing cPanel hook...
✓ cPanel hook installed

========================================
Installation Complete!
========================================
```

## Step 5: Configure API Credentials

Edit the main hook script to add your Cloudflare credentials:

```bash
nano /usr/local/cpanel/scripts/dns_zone_post.php
```

Find these lines near the top of the file (around line 18-19):

```php
// Cloudflare API Credentials
$cloudflare_email = '';        // Your Cloudflare account email
$cloudflare_api_key = '';      // Your Global API Key
```

Update them with your credentials:

```php
// Cloudflare API Credentials
$cloudflare_email = 'you@example.com';           // Your Cloudflare account email
$cloudflare_api_key = 'abc123def456ghi789xyz';   // Your Global API Key
```

**Save the file:**
- In nano: Press `Ctrl+X`, then `Y`, then `Enter`
- In vi/vim: Press `Esc`, type `:wq`, press `Enter`

## Step 6: Verify Installation

Test the Cloudflare API connection:

```bash
/usr/local/cpanel/scripts/dns_zone_post.php verify
```

### Expected Output (Success)

```
Testing Cloudflare API Connection...

Email: you@example.com
API Key: abc123de...xyz

✓ SUCCESS: Connection verified!

User ID: a1b2c3d4e5f6g7h8
Email: you@example.com

Available Zones: 3

Zones in your Cloudflare account:
  - example.com (ID: zone123abc)
  - example.net (ID: zone456def)
  - example.org (ID: zone789ghi)

Cloudflare API connection is working correctly!
```

### Troubleshooting Failed Verification

If you see an authentication error:

```
✗ ERROR: Connection failed!

Error message: Invalid credentials
```

**Check:**
1. Email address is correct
2. You're using the **Global API Key**, not an API Token
3. API key hasn't been revoked
4. No extra spaces when copying credentials

## Step 7: Configure Proxy Settings (Optional)

### Default Configuration

The plugin uses a default configuration for all domains:

```bash
nano /usr/local/cpanel/scripts/cpanel_cf_dns_sync/domains/default.json
```

Default content:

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

This configuration means:
- By default, no records are proxied (gray cloud)
- You can customize per-record-type or per-hostname

### Example: Proxy All Web Records

Edit `default.json`:

```json
{
    "proxy_default": false,
    "proxy_record": {
        "A": {
            "www": true,
            "@": true
        },
        "CNAME": {
            "www": true
        },
        "AAAA": {}
    }
}
```

This will:
- Proxy `www.yourdomain.com` (orange cloud)
- Proxy root `@` / `yourdomain.com` (orange cloud)
- NOT proxy mail, ftp, or other subdomains (gray cloud)

### Per-Domain Configuration

Create domain-specific configs:

```bash
nano /usr/local/cpanel/scripts/cpanel_cf_dns_sync/domains/example.com.json
```

Example for `example.com`:

```json
{
    "proxy_default": true,
    "proxy_record": {
        "A": {
            "mail": false,
            "ftp": false,
            "ssh": false
        },
        "CNAME": {},
        "AAAA": false
    }
}
```

This will:
- Proxy all A records by default
- Except: mail, ftp, ssh (NOT proxied)
- No AAAA records proxied

## Step 8: Test Configuration

Validate your configuration files:

```bash
/usr/local/cpanel/scripts/dns_zone_post.php test_config
```

Expected output:

```
Validating Domain Configuration Files...

Loaded schema from: .../config_schema.json

Found 2 configuration file(s):

[default.json]
  ✓ Valid configuration
    - proxy_default: false
    - A: 2 specific record(s)
        • www: proxied
        • @: proxied
    - CNAME: 1 specific record(s)
        • www: proxied
    - AAAA: using proxy_default

[example.com.json]
  ✓ Valid configuration
    - proxy_default: true
    - A: 3 specific record(s)
        • mail: not proxied
        • ftp: not proxied
        • ssh: not proxied
    - CNAME: using proxy_default
    - AAAA: all not proxied

============================================================
✓ ALL CONFIGURATION FILES ARE VALID
```

## Step 9: Test Manual Sync

Before relying on automatic sync, test manually with one of your domains:

```bash
/usr/local/cpanel/scripts/dns_zone_post.php sync example.com
```

This will:
1. Read the DNS zone from cPanel
2. Connect to Cloudflare
3. Compare records
4. Sync any differences
5. Show results in logs

Check the log file:

```bash
tail -f /var/log/cpanel_cloudflare_dns_sync.log
```

Expected output:

```
[2025-01-15 10:45:30] [example.com] === Starting Cloudflare DNS Sync ===
[2025-01-15 10:45:30] [example.com] Loaded default config
[2025-01-15 10:45:31] [example.com] Found Cloudflare zone ID: abc123
[2025-01-15 10:45:31] [example.com] Reading DNS zone from cPanel
[2025-01-15 10:45:31] [example.com] Parsed zone file: {"A":5,"CNAME":2,"MX":1}
[2025-01-15 10:45:32] [example.com] Found 8 existing Cloudflare records
[2025-01-15 10:45:32] [example.com] Records to add: 0
[2025-01-15 10:45:32] [example.com] Records to delete: 0
[2025-01-15 10:45:32] [example.com] Records unchanged: 8
[2025-01-15 10:45:32] [example.com] === Cloudflare DNS Sync Complete ===
```

## Step 10: Test Automatic Sync

Now test that automatic synchronization works:

1. **Log in to WHM** (https://your-server:2087)
2. Go to **DNS Functions** → **Edit DNS Zone**
3. Select a domain that uses Cloudflare nameservers
4. Add a test A record:
   - Name: `test`
   - Address: `192.168.1.100`
5. Click **Save**

6. **Check the logs:**

```bash
tail -20 /var/log/cpanel_cloudflare_dns_sync.log
```

You should see the sync triggered automatically:

```
[2025-01-15 11:00:15] [example.com] === Starting Cloudflare DNS Sync ===
...
[2025-01-15 11:00:16] [example.com] Added A record: test.example.com -> 192.168.1.100
[2025-01-15 11:00:16] [example.com] === Cloudflare DNS Sync Complete ===
```

7. **Verify in Cloudflare Dashboard:**
   - Log in to Cloudflare
   - Go to your domain → DNS
   - Confirm the `test` A record appears

## Post-Installation

### Enable Logging (Recommended)

Edit the hook script:

```bash
nano /usr/local/cpanel/scripts/dns_zone_post.php
```

Ensure logging is enabled:

```php
$log_messages = true;                                           // Enable logging
$log_to_file = true;                                           // Log to file
$log_filename = '/var/log/cpanel_cloudflare_dns_sync.log';    // Log file path
```

### Set Up Log Rotation

Create a logrotate configuration:

```bash
nano /etc/logrotate.d/cpanel-cloudflare-dns-sync
```

Add this content:

```
/var/log/cpanel_cloudflare_dns_sync.log {
    weekly
    rotate 4
    compress
    delaycompress
    missingok
    notifempty
    create 0644 root root
}
```

### Monitor Logs

Set up a cron job to monitor for errors:

```bash
crontab -e
```

Add:

```cron
0 9 * * * grep -i error /var/log/cpanel_cloudflare_dns_sync.log | tail -20 | mail -s "Cloudflare DNS Sync Errors" admin@example.com
```

## Verification Checklist

- [ ] Installation completed without errors
- [ ] API credentials configured
- [ ] `verify` command shows successful connection
- [ ] Configuration files validated with `test_config`
- [ ] Manual sync works (`sync example.com`)
- [ ] Automatic sync works (tested by editing DNS in WHM)
- [ ] Records appear correctly in Cloudflare dashboard
- [ ] Proxy settings applied correctly (orange/gray cloud)
- [ ] Logs show successful syncs
- [ ] No errors in `/var/log/cpanel_cloudflare_dns_sync.log`

## Common Installation Issues

### Issue 1: Composer Not Found

**Error:**
```
ERROR: Composer is required but not found
```

**Solution:**

Install Composer:

```bash
cd /tmp
curl -sS https://getcomposer.org/installer | php
mv composer.phar /usr/local/bin/composer
chmod +x /usr/local/bin/composer
```

Then run the installer again.

### Issue 2: PHP Version Too Old

**Error:**
```
Your PHP version 5.6.x does not satisfy requirements
```

**Solution:**

cPanel should have PHP 7.x available. Update the shebang in `dns_zone_post.php`:

```bash
#!/usr/local/cpanel/3rdparty/bin/php74
```

Or install EA-PHP 7.4+:

```bash
/scripts/easyapache_version_set 4
yum install ea-php74 ea-php74-php-cli
```

### Issue 3: Permission Denied

**Error:**
```
Permission denied: /usr/local/cpanel/scripts/dns_zone_post.php
```

**Solution:**

Fix permissions:

```bash
chmod +x /usr/local/cpanel/scripts/dns_zone_post.php
chown -R root:root /usr/local/cpanel/scripts/cpanel_cf_dns_sync
```

### Issue 4: Hook Not Triggering

**Symptoms:** Manual sync works, but automatic sync doesn't trigger

**Solution:**

1. Verify hook is installed:
```bash
ls -la /var/cpanel/hooks/whostmgr/Dns/
```

2. Make hook executable:
```bash
chmod +x /var/cpanel/hooks/whostmgr/Dns/cloudflare_sync.php
```

3. Test hook manually:
```bash
/var/cpanel/hooks/whostmgr/Dns/cloudflare_sync.php example.com
```

## Next Steps

After successful installation:

1. **Configure all your domains**: Create per-domain configs for fine-grained control
2. **Set up monitoring**: Monitor logs for errors
3. **Test thoroughly**: Make DNS changes and verify they sync correctly
4. **Document your setup**: Keep notes on your proxy configuration choices
5. **Set up backups**: Backup your configuration files

## Getting Help

If you encounter issues:

1. **Check logs:** `/var/log/cpanel_cloudflare_dns_sync.log`
2. **Run diagnostics:**
   - `verify` - Test API connection
   - `test_config` - Validate configuration
   - `sync domain.com` - Test manual sync
3. **Review documentation:** See `README.md` for detailed information
4. **Open an issue:** https://github.com/yourusername/cpanel-cloudflare-dns-sync/issues

## Uninstallation

If you need to remove the plugin:

```bash
cd /tmp/cpanel-cloudflare-dns-sync/cpanel_cloudflare_dns
bash uninstall.sh
```

Or manually:

```bash
rm -f /usr/local/cpanel/scripts/dns_zone_post.php
rm -rf /usr/local/cpanel/scripts/cpanel_cf_dns_sync
rm -f /var/cpanel/hooks/whostmgr/Dns/cloudflare_sync.php
rm -f /var/log/cpanel_cloudflare_dns_sync.log
```

---

**Installation complete!** Your cPanel/WHM server will now automatically sync DNS changes to Cloudflare.
