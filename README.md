<div align="center">

<img src="public/assets/img/medikin-logo.svg" alt="MediKin Logo" width="84" height="84" />

# MediKin

**Your medications, organized. Your loved ones, cared for.**

An offline-first medication management and caregiving platform featuring a **PHP 8.2+ MVC Web Application**, **MySQL REST API**, **Privacy-Protected Admin Panel**, and a **Native Android Kotlin APK** with exact offline persistent alarms.

[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-8.0%2B-4479A1?style=flat-square&logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Android](https://img.shields.io/badge/Android-Kotlin%20Native-3DDC84?style=flat-square&logo=android&logoColor=white)](https://developer.android.com/)
[![Architecture](https://img.shields.io/badge/Architecture-MVC%20%2B%20REST%20API-087F75?style=flat-square)](#architecture)
[![Offline-First](https://img.shields.io/badge/Offline--First-IndexedDB%20%2B%20SQLite-075C73?style=flat-square)](#offline-first--synchronization)

</div>

---

## Overview

**MediKin** helps individuals manage their own daily medication routines and support family members or patients under their care. Both the responsive web application and the native Android application work offline without requiring a manual offline switch, then automatically synchronize with the shared PHP REST API once connectivity returns.

> **Disclaimer:** MediKin is a medication organization and caregiving tool. It does not diagnose medical conditions, prescribe medications, or recommend changing prescribed dosages.

---

## Key Features

### Medication & Caregiving Platform
- **Care Modes (`myself`, `someone`, `both`):** Users tracking only themselves get a streamlined personal workspace with caregiver/multi-patient clutter hidden at both the UI and route levels.
- **Multiple Patient Profiles:** Independent medication lists, schedules, calendars, history, and inventory per profile.
- **Guided 4-Step Medication Setup:** Medication details, flexible schedule builder (daily, multiple times, weekdays, interval hours, specific dates, or PRN/as-needed), reminder mode, and inventory preview.
- **Four Activity Statuses:** Explicit recording for `Taken`, `Given`, `Skipped`, and `Missed` (PRN medications are never auto-marked missed).
- **Per-Medication Reminder Modes:**
  - **Normal Reminder:** Standard notification chime when a dose is due.
  - **Persistent Alarm:** Continuous looping alarm audio with **Stop** and configurable **Snooze** controls (stopping an alarm never auto-marks a dose as taken).
- **Medication Inventory & Refill Monitoring:** Automatic stock deduction on `Taken` / `Given` (no deduction on `Skipped` / `Missed`) with low-stock alerts.
- **Calendar, History & Adherence Analytics:** Monthly/daily schedule views, filterable activity logs, and adherence reports.
- **Light & Dark Theme + Responsive Design:** Polished public landing page and web workspace supporting desktop, tablet, mobile Chrome (`☰` slide-over drawer), and ultra-compact `320px` screens.

### Native Android Application (Kotlin)
- Genuine native Android app (not a WebView or PWA wrapper) built with Kotlin, AndroidX, and local SQLite.
- **Exact Offline Alarms:** Uses `AlarmManager.setAlarmClock()`, `USE_EXACT_ALARM`, `PARTIAL_WAKE_LOCK`, `ForegroundService` (`USAGE_ALARM`), and `BOOT_COMPLETED` / timezone-change restoration anchored to Philippine Standard Time (`Asia/Manila`, UTC+8).
- **Digital Time Picker:** One-tap `HH:MM` steppers, `AM/PM` toggle, quick presets, and native clock picker with 12-hour formatting throughout.
- **Android 15 Edge-to-Edge Safe Areas:** Dedicated `InsetsHelper` ensures bottom actions and forms never overlap system navigation bars or display cutouts.

### Privacy-Protected Administrator Panel
- Dedicated `/admin` console strictly enforced server-side (`role = 'admin'`).
- **Privacy by Design:** Administrators manage accounts (view, activate/deactivate, change role, initiate recovery, and permanently delete non-self members), aggregate platform metrics, system settings, announcements, encrypted backups, and automatic `system_logs` — **never** private medication names, dosages, schedules, health notes, or password hashes.
- **Google OAuth 2.0 Sign-In:** Pure PHP cURL OpenID Connect integration (`/auth/google` & `/auth/google/callback`) with CSRF `state` verification and automatic starter profile creation.
- **Announcements & Maintenance Notices:** Published announcements and maintenance banners automatically appear to Web and Android users via `GET /api/v1/announcements/active`.

---

## Architecture

MediKin follows a strict **Model-View-Controller (MVC)** architecture backed by a shared **PHP REST API**:

```text
+-----------------------------------+     +-----------------------------------+
|      Responsive Web App           |     |     Native Android App (Kotlin)   |
|  HTML5 / CSS3 / Vanilla JS        |     |  SQLite + AlarmManager.setAlarmClock
|  IndexedDB + Service Worker       |     |  ForegroundService + BootReceiver |
+-----------------+-----------------+     +-----------------+-----------------+
                  |                                         |
                  |  PHP Session + CSRF                     |  Bearer Token
                  +-------------------+---------------------+
                                      |
                                      v
                 +-----------------------------------------+
                 |       PHP 8.2+ REST API (/api/v1)       |
                 |  Router -> Controllers -> 3 Patterns    |
                 |  -> Models (PDO Prepared Statements)    |
                 +--------------------+--------------------+
                                      |
                                      v
                 +-----------------------------------------+
                 |          MySQL Database (20 Tables)     |
                 +-----------------------------------------+
```

---

## Implemented Design Patterns

MediKin implements **three** core GoF design patterns directly in production code (documented with UML class diagrams in [docs/design-patterns.md](docs/design-patterns.md)):

| # | Pattern | Category | MediKin Application | Source Files |
|---|---|---|---|---|
| 1 | **Factory Method** | Creational | Instantiates the right platform notification object (`WebNotification` vs `AndroidNotification`) based on platform without coupling controllers to concrete classes. | `app/Patterns/FactoryMethod/NotificationFactory.php`, `NotificationInterface.php`, `WebNotification.php`, `AndroidNotification.php` |
| 2 | **Adapter** | Structural | Bridges incompatible Browser Notification API and Android Local Alarm API behind one unified `NotificationAdapterInterface::scheduleReminder()` contract. | `app/Patterns/Adapter/NotificationAdapterInterface.php`, `WebNotificationAdapter.php`, `AndroidNotificationAdapter.php` |
| 3 | **Observer** | Behavioral | Broadcasts `ActivityEvent` inside a database transaction whenever a dose is recorded, notifying 4 decoupled observers (`InventoryObserver`, `DashboardObserver`, `ActivityHistoryObserver`, `AuditObserver`). | `app/Patterns/Observer/MedicationActivitySubject.php`, `ActivityEvent.php`, `ActivityObserverInterface.php`, `*Observer.php` |

---

## Offline-First & Synchronization

| Capability | Web Application | Android Application |
|---|---|---|
| Local Persistence | IndexedDB (`medikin_offline_db`) + Service Worker (`sw.js`) | Account-scoped SQLite (`MediKinDatabaseHelper.kt`) |
| Offline Queue | UUID `operation_id` in `sync_queue` | UUID `operation_id` in `sync_queue` |
| Automatic Sync | Reconnect, tab focus, and app boot (`api.js`) | App launch, resume, and instant post-save push (`ApiClient.kt`) |
| Two-Way & Idempotent | `POST /api/v1/sync` deduplicates via `synchronization_logs` | Pushes local ops and pulls Web-created records via `pullServerData()` |

---

## Project Structure

```text
MediKin/
├── app/
│   ├── Controllers/         # 13 MVC + REST API controllers (incl. AdminController & GoogleAuthController)
│   ├── Core/                # Database (PDO), Router, Session, Cookie, SystemLogger, Validator
│   ├── Models/              # 11 core models + Admin/SystemLog/Announcement/Backup models
│   ├── Patterns/
│   │   ├── FactoryMethod/   # Creational: NotificationFactory & platform notifications
│   │   ├── Adapter/         # Structural: Web & Android notification adapters
│   │   └── Observer/        # Behavioral: MedicationActivitySubject & 4 observers
│   ├── Views/               # Landing, Auth, Dashboard, App modules, and Admin views
│   └── bootstrap.php        # PSR-4 autoloader + Asia/Manila timezone bootstrap
├── config/
│   ├── .env.example         # Environment configuration template
│   └── config.php           # Application, DB, and security configuration
├── database/
│   ├── schema.sql           # Core 16-table MySQL schema
│   ├── seed.sql             # Optional sample data
│   └── migrations/          # Admin panel, audit logs, alarms & username migrations
├── public/
│   ├── api/index.php        # REST API front controller (/api/v1/*)
│   ├── assets/              # CSS (medikin.css, landing.css), JS (db, api, notifications, app, admin)
│   ├── index.php            # Web MVC front controller
│   ├── manifest.json        # Web app manifest
│   └── sw.js                # Service Worker for offline shell caching
├── android/                 # Native Kotlin Android Gradle project
├── Dockerfile & .dockerignore # Railway PHP 8.2 + Apache container deployment
├── guide.html               # Standalone Railway + Google OAuth + Rubric deployment guide
├── docs/
│   ├── design-patterns.md   # Detailed GoF pattern documentation & UML diagrams
│   ├── MediKin-Postman-Collection.json  # Ready-to-import Postman collection (Railway)
│   ├── MediKin-Postman-Environment.json # Ready-to-import Postman environment (Railway)
│   └── RUBRIC-COMPLIANCE.md # Academic feature & security compliance matrix
├── scripts/
│   └── create-admin.php     # CLI script to securely provision an administrator account
└── storage/backups/         # Protected server-side backup storage (non-public)
```

---

## REST API Overview

| Group | Endpoints | Auth |
|---|---|---|
| **Health & Notices** | `GET /api/v1/health`, `GET /api/v1/announcements/active` | Public |
| **Auth & OAuth** | `POST /api/v1/auth/register`, `POST /api/v1/auth/login`, `POST /api/v1/auth/logout`, `GET /api/v1/auth/me`, `GET /auth/google`, `GET /auth/google/callback` | Public / Session or Bearer |
| **Core Care** | `/api/v1/patients`, `/api/v1/medications`, `/api/v1/schedules`, `/api/v1/activities`, `/api/v1/calendar`, `/api/v1/history`, `/api/v1/caregivers`, `/api/v1/inventory`, `/api/v1/dashboard`, `/api/v1/reports` | Session or Bearer |
| **Settings & Sync** | `GET/PUT /api/v1/settings`, `POST /api/v1/notifications/test`, `GET /api/v1/backup`, `POST /api/v1/restore`, `POST /api/v1/sync` | Session or Bearer |
| **Admin Panel** | `/api/v1/admin/dashboard`, `/users`, `DELETE /users/{id}`, `/logs`, `/logs/export`, `/system-status`, `/settings`, `/announcements`, `/backups` | Strictly `role = 'admin'` |

---

## Getting Started (Local Development)

### Prerequisites
- PHP **8.2+** with `pdo_mysql`, `json`, `mbstring`, `openssl`
- MySQL **8.0+** (or MariaDB 10.4+)
- JDK **17+** & Android SDK **35** (for building the Android APK)

### 1. Configure Environment
```bash
cp config/.env.example config/.env
```
Update `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, and `APP_URL` in `config/.env`.

### 2. Import Database & Migrations
```bash
mysql -u root -p -e "CREATE DATABASE IF NOT EXISTS medikin_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p medikin_db < database/schema.sql
mysql -u root -p medikin_db < database/migrations/002_admin_panel.sql
mysql -u root -p medikin_db < database/migrations/003_alarms_and_username.sql
```

### 3. Provision an Administrator Account (Optional)
```bash
php scripts/create-admin.php
```

### 4. Run the Web App Locally
```bash
php -S 127.0.0.1:8000 -t public public/index.php
```
Open `http://127.0.0.1:8000` in your browser.

---

## Building the Native Android APK

### Debug APK (Testing & Demo)
```bash
cd android
./gradlew assembleDebug
```
Output APK: `android/app/build/outputs/apk/debug/app-debug.apk`

### Signed Release APK
1. Generate a signing keystore:
   ```bash
   keytool -genkeypair -v -keystore medikin-release.jks -keyalg RSA -keysize 2048 -validity 10000 -alias medikin
   ```
2. Configure `signingConfigs.release` in `android/app/build.gradle.kts` (using environment variables or `local.properties` — never commit keystore credentials).
3. Build the release APK:
   ```bash
   ./gradlew assembleRelease
   ```

---

## Security & Privacy Highlights

- **Password Security:** `password_hash()` (Bcrypt/Argon2) and `password_verify()` — plaintext passwords are never stored or logged.
- **SQL Injection Defense:** 100% PDO prepared statements with `PDO::ATTR_EMULATE_PREPARES => false`.
- **Web Session & CSRF Protection:** HttpOnly, SameSite cookies, session ID regeneration on login, CSRF token verification on state-changing requests, and `Cache-Control: no-store` on private pages.
- **Mobile API Auth:** Hashed Bearer tokens in `api_tokens` with offline-safe deferred revocation on sign-out.
- **Dual-Layer Rate Limiting & Audit Trail:** Layer 1 IP-based rate limiting (Registration: 5/15m, Login: 20/15m with trusted-proxy IP validation) + Layer 2 privacy-conscious HMAC account-based progressive cooldowns (5→1m, 10→5m, 15→15m, 20→30m max; never permanent lockout, anti-enumeration constant-time verification) + centralized `SystemLogger`.
- **Railway Cloud Deployment:** Auto-deploys from GitHub via `Dockerfile` (PHP 8.2 + Apache) connected to Railway MySQL (`medikinapp_db`), with Service Worker `medikin-shell-v2` network-first CSS/JS cache-busting and offline delete sync protection.

---

## Documentation

- [Design Patterns & UML Class Diagrams](docs/design-patterns.md)
- [Academic Rubric Compliance Matrix](docs/RUBRIC-COMPLIANCE.md)

---

<div align="center">
  Built with care for dependable daily medication routines.
</div>
