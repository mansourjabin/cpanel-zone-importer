# cPanel Zone Importer

**Note**: Modern cPanel versions removed the "Import Zone File" feature from the UI. This tool brings that capability back by using the cPanel API to import your DNS records automatically.

Import BIND zone files (from Cloudflare, DirectAdmin, cPanel, or any DNS provider) into cPanel via API.

## Quick Start

### Web Interface

1. Upload the whole `cpanel-zone-importer` folder to your server (e.g. into `public_html/`)  
2. In your browser open: `https://your-site.com/cpanel-zone-importer/public/`  
3. Enter cPanel credentials and upload your zone file  
4. Click "Import into cPanel"

### Command Line

```bash
export CPANEL_HOST="https://your-cpanel-hostname:2083"
export CPANEL_USERNAME="your_username"
export CPANEL_API_TOKEN="your_token"

php bin/import-zone /path/to/zone.zone
```

## Requirements

- PHP 7.4+
- curl extension
- json extension

## Supported Record Types

- A / AAAA
- CNAME
- MX
- TXT
- SRV

## Security

⚠️ **Important**: Protect the web interface with HTTP auth or IP restrictions. Never commit real credentials.

## Supported File Formats

- **BIND zone files** (`.zone`, `.txt`) - Standard DNS zone format
- **CSV files** - Coming soon (currently only BIND format is supported)

## Compatibility

This tool works with any DNS provider that can **export a standard BIND-style zone file**, for example:

- Cloudflare (Export zone file)
- DirectAdmin
- cPanel / WHM
- Route53
- Namecheap
- Most DNS panels that offer "BIND zone" export

## Why This Tool Exists

cPanel used to have a built-in "Import Zone File" button in the DNS management interface. This feature has been removed in recent versions, making it difficult to migrate DNS records from other providers.

This tool solves that problem by:
- Parsing standard BIND zone files
- Using cPanel's API to add records automatically
- Providing both web interface and CLI options
- Supporting the most common DNS record types

## Feature Requests

If you need additional features or support for other DNS record types, please open an issue or submit a pull request. Contributions are welcome!

## License

MIT
