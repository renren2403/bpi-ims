# BPI-IPMS — IT Division Deployment Guide

Turnkey checklist for deploying **BPI-IPMS** (*Bureau of Plant Industry — Integrated Performance Monitoring System*) to production.

---

## 1. Server Requirements
- **PHP:** `8.3` or higher (tested on **PHP 8.5**)
- **Required PHP Extensions (enable in both CLI and Web SAPI `php.ini`):**
  - `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `fileinfo`, `zip`
- **Database:** MySQL 8.0+ / MariaDB 10.6+
- **Web Server:** Nginx or Apache pointing DocumentRoot to `<project>/public`
- **No Internet Required at Runtime:** All CSS, JS (Chart.js), fonts, and logos are self-hosted inside `public/build/` and `public/images/`.

---

## 2. Initial Application Setup

From the project root directory:

```bash
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Update `.env` for production:
```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://ipms.bpi.da.gov.ph

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=bpi_ims
DB_USERNAME=your_db_user
DB_PASSWORD=your_db_password

QUEUE_CONNECTION=database
MAIL_MAILER=smtp
MAIL_HOST=your.smtp.host
MAIL_PORT=587
MAIL_USERNAME=your_smtp_user
MAIL_PASSWORD=your_smtp_password
MAIL_FROM_ADDRESS="noreply@bpi.da.gov.ph"
MAIL_FROM_NAME="BPI-IPMS"

# COA Evidence completeness gate on Monthly Report submit: warn | strict | off
BPI_MOV_GATE_MODE=warn
```

Run database migrations & initial role/catalog seeders:
```bash
php artisan migrate --force
php artisan db:seed --force
php artisan optimize
```

> **Note:** Do **not** run `UatDemoSeeder` in production—it is for UAT/staging test data only.

---

## 3. Background Scheduler & Email Queue Worker (One-Time Setup)

### Option A — Windows Server (PowerShell as Administrator)
Run the included setup script from the project root:
```powershell
powershell -ExecutionPolicy Bypass -File .\deploy\setup-windows.ps1
```
*(To remove the tasks later: `.\deploy\setup-windows.ps1 -Uninstall`.)*

### Option B — Linux Server (Supervisor + Cron)
Use the ready-to-copy templates in [linux-supervisor-cron.conf](linux-supervisor-cron.conf):
1. Copy the `[program:bpi-ipms-worker]` block to `/etc/supervisor/conf.d/bpi-ipms-worker.conf`, adjust the path/user, then run `sudo supervisorctl reread && sudo supervisorctl update`.
2. Add the 1-minute cron entry (`* * * * * cd /var/www/bpi-ims && php artisan schedule:run >> /dev/null 2>&1`) to the web user's crontab.

---

## 4. Final Verification (Must Exit 0)

Run the built-in preflight check:
```bash
php artisan bpi:preflight --strict
```
This verifies `.env` security, DB connectivity, required PHP extensions (`fileinfo`, `zip`, etc.), writable storage/upload directories, pending migrations, and failed queue status. You can also monitor runtime health in the web UI under **PMO Governance → System Health** (`/admin/system-health`).
