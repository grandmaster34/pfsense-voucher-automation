# Captive Portal Voucher Automation for pfSense

Automation script for generating captive portal voucher rolls on pfSense and distributing voucher codes by email.

> Not affiliated with or endorsed by Netgate or the pfSense project. Use only on systems you own or are authorized to administer.

## Features

- Creates a new voucher roll for a configured captive portal voucher zone
- Generates voucher codes using the pfSense voucher utility
- Stores generated vouchers and job history in SQLite
- Sends one voucher code per recipient by SMTP
- Uses a lock file to avoid running two jobs at the same time
- Includes retry logic for email sending
- Keeps basic run logs

## Repository layout

```text
src/voucher_automation.php     Main automation script
config.example.inc             Safe example config
recipients.example.txt         Safe example recipient list
SECURITY.md                    Security policy and reporting guide
LICENSE                        Open-source license
docs/                          Screenshots and setup notes
```

## Installation

1. Copy the project folder to your pfSense system, for example:

```sh
mkdir -p /root/voucher-automation
```

2. Copy the script and example config:

```sh
cp src/voucher_automation.php /root/voucher-automation/
cp config.example.inc /root/voucher-automation/config.inc
cp recipients.example.txt /root/voucher-automation/recipients.txt
```

3. Edit `config.inc`:

```sh
ee /root/voucher-automation/config.inc
```

4. Add recipient email addresses to `recipients.txt`, one per line.

5. Make the script executable:

```sh
chmod +x /root/voucher-automation/voucher_automation.php
```

6. Run it manually:

```sh
php /root/voucher-automation/voucher_automation.php
```

## Important security notes

Do **not** commit these files to GitHub:

```text
config.inc
recipients.txt
vouchers.db
voucher.log
*.private
*.key
```

The public repository should only include `config.example.inc` and `recipients.example.txt`.

## Free vs Pro idea

The public/free version can include this CLI automation script and setup guide.

A paid Pro version can include:

- Web dashboard
- QR code voucher delivery
- Bulk scheduling
- Email/SMS/WhatsApp integrations
- Usage reports
- Admin roles and audit logs
- Docker or installer package
- Custom branding
- Priority support
