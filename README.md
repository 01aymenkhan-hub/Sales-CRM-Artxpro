# Sales CRM — Enterprise Revenue & Sales Performance Platform

A production-grade, secure **Modular Monolith** Sales CRM and Sales Performance Management Platform built with **PHP 8.2+**, **Laravel 12**, **MySQL**, **Laravel Blade**, **Tailwind CSS v4** (Light & Dark mode), **Lucide Icons**, **ApexCharts**, **PhpSpreadsheet** (`.csv`, `.xls`, `.xlsx`), **Laravel Queues**, and **Laravel Scheduler**.

---

## Core Architecture & Modules

- **Role-Based Access Control (RBAC)**:
  - **Admin / Sales Head**: Full governance, user & schedule configuration, joint meeting attendance, deal closure approvals, DNC removal (with mandatory audit reason), targets, announcements, system settings, and audit logs.
  - **Meeting Booker / Sales Person**: Manual lead entry, multi-format spreadsheet import (`.csv`, `.xls`, `.xlsx`), contact logging, first meeting booking with live Closer availability, reschedule requests, personal targets, achievements, and leaderboard standing.
  - **Closer**: Joint consultation attendance with Sales Head, attendance & outcome recording, direct follow-up scheduling, visual Kanban & table pipeline, deal closure packages with pricing breakdowns & version history, personal performance analytics, targets, and achievements.
- **Compliance & Protection Engines**:
  - **Two-Month Booker Ownership Rule** (`LeadOwnershipService`) with active sales activity retention (follow-ups, meetings, demos, proposals, negotiations) and atomic row locking.
  - **Global DNC Registry** (`DncService`) overriding all imports & prospecting, with Admin-only removal requiring a mandatory audit reason.
  - **Global Already Clients Registry** (`AlreadyClientService`) populated strictly on Admin deal approval.
  - **Not Interested Cooldown** (`NotInterestedService`) enforcing a global 60-day restriction with automated scheduled release.
- **Multi-Format Spreadsheet Import (`SpreadsheetImportService`)**:
  - Supports `.csv`, `.xls` (Excel 97–2003), and `.xlsx` (multi-worksheet workbooks with sheet selector).
  - Read-data-only parsing with formula & macro injection sanitization (never executes formulas).
  - Normalized phone variant matching across E.164 and numeric Excel phone formats.
  - Downloadable formula-safe CSV error reports for duplicates, DNC, Already Clients, Not Interested, and invalid rows.
- **Performance & Gamification**:
  - **Real-Data ApexCharts**: Dynamic Light/Dark mode visualizations across dashboards, My Performance, and Reports.
  - **Target Management**: Weekly, Monthly, and Custom quotas for individuals, roles, or teams with immutable period history (`target_histories`).
  - **Automated Achievements**: Verified milestone badges awarded automatically via backend services (`AchievementService`) — zero self-awarding.
  - **Company-Wide Leaderboard**: Booker, Closer, and normalized Overall Team boards with Top-3 podium, period filters, movement arrows, and historical snapshots.
  - **My Performance & Team Hub**: Period-over-period growth comparisons, missed targets, announcements, recognition posts, and team highlights without exposing confidential client details.
- **External Integrations (Fail-Safe, Non-Blocking)**:
  - Individual **Google Calendar OAuth** per user (encrypted tokens; Closer & Sales Head as attendees, Booker receives informational entry only).
  - **Zoom Server-to-Server OAuth** automatic meeting provisioning.
  - **ClickUp OAuth 2.0 & Webhook Integration** (encrypted tokens, Workspace/Space/Folder/List selector, queued idempotent task automation across 8 sales events, user assignment mapping, and HMAC-SHA256 verified status sync with CRM governance protection).
  - **SMTP Email & In-App Notifications** with 24-hour and 30-minute meeting reminders.

---

## Local Setup & Installation

### Requirements
- PHP 8.2+ with extensions: `pdo_mysql`, `mbstring`, `openssl`, `zip`, `xml`, `gd`, `fileinfo`, `curl`
- Composer 2.x
- MySQL 8.0+
- Node.js LTS & npm

### Steps
```bash
# 1. Install PHP & Frontend Dependencies
composer install
npm install

# 2. Environment Configuration
cp .env.example .env
php artisan key:generate
# Configure DB_*, MAIL_*, GOOGLE_*, ZOOM_*, CLICKUP_* in .env

# 3. Run Database Migrations & Seeders (Non-Destructive)
php artisan migrate
php artisan db:seed

# 4. Build Production Assets
npm run build

# 5. Start Local Server
php artisan serve
```

### Default Seeded Demo Accounts
| Role | Email | Password |
|---|---|---|
| Admin / Sales Head | `admin@crm.test` | `Password123!` |
| Meeting Booker | `booker@crm.test` | `Password123!` |
| Closer | `closer@crm.test` | `Password123!` |

---

## Production Queues & Scheduler

Configure a process supervisor (e.g., Supervisor / systemd) for the queue worker and a cron entry for Laravel Scheduler:

```bash
# Queue worker
php artisan queue:work --tries=3 --timeout=90

# Cron (runs crm:process-schedules every 10 minutes)
* * * * * cd /path-to-crm && php artisan schedule:run >> /dev/null 2>&1
```

Manual execution of all scheduled CRM tasks (ownership expiry, Not Interested expiry, reminders, leaderboard snapshots, achievement evaluation):
```bash
php artisan crm:process-schedules
```

---

## Automated Verification Suite

Run the full automated unit & feature test suite:
```bash
php artisan test
```
