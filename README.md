# MediKin — Offline-First Medication Management & Caregiving Platform

**Tagline:** *Your medications, organized. Your loved ones, cared for.*

> **Additional Documentation:**
> - [Design Patterns Documentation (Factory Method, Adapter, Observer)](docs/design-patterns.md)
> - [Grading Rubric Compliance Map](docs/RUBRIC-COMPLIANCE.md)

---

## 1. Project Background & Rationale
Managing daily medications for oneself or for elderly family members is error-prone when relying on paper notes, memory, or fragmented alarms. Caregivers frequently lack a unified log of who administered a dose, when it was given, whether a dose was intentionally skipped or missed, and when refills are running low.

**MediKin** is an offline-first medication management and caregiving platform consisting of:
1. A **responsive PHP MVC + Vanilla JavaScript web application** (desktop sidebar + mobile bottom-nav matching the mobile design identity).
2. A **genuine native Android application (Kotlin + SQLite + AlarmManager/NotificationChannel)** compiled into an installable APK.
3. A **shared PHP 8.2+ REST API + MySQL database** supporting online synchronization and secure authentication.

## 2. Statement of the Problem
- Individuals forget complex daily or multi-time medication schedules.
- Family caregivers struggle to coordinate medications across multiple patients (e.g., self + elderly parent).
- Caregivers have no centralized, auditable record of administered (`Given`) vs. self-taken (`Taken`), `Skipped`, and `Missed` doses.
- Refills are often overlooked until supplies run out.
- Internet connectivity is not always available when doses are taken or administered.

## 3. Project Objectives
1. Provide multi-patient profile management with isolated medications, schedules, history, and inventory.
2. Support four explicit activity statuses (`Taken`, `Given`, `Skipped`, `Missed`) with audit-tracked corrections.
3. Operate offline-first on both Web (IndexedDB + Service Worker) and Native Android (SQLite + local notifications), syncing safely with idempotency keys when online.
4. Implement clean MVC architecture and **three syllabus design patterns**: Factory Method, Adapter, and Observer.
5. Enforce API security (PDO prepared statements, password hashing, resource ownership validation, CSRF, XSS protection, rate limiting, revocable API tokens).

## 4. Scope and Limitations
- **Scope:** Medication organization, scheduling, local reminders, caregiver tracking, inventory monitoring, adherence estimates, CSV/printable reports, and JSON backup/restore.
- **Medical Disclaimer:** MediKin is strictly an organization and caregiving tool. It **does not** diagnose medical conditions, prescribe medications, recommend dosage changes, or advise doubling missed doses.
- **Browser Notification Limitation:** Web notifications require user permission and cannot be guaranteed when the browser process is completely closed; native Android local notifications should be used for background alarms.
- **Offline Sync Limitation:** Two offline devices cannot share live updates until each device reconnects to the PHP REST API and synchronizes its queue.

## 5. System Architecture & MVC Structure
```text
MediKin/
├── README.md         # Main project & GitHub documentation
├── app/
│   ├── Core/         # Database (PDO), Session, Cookie, Router, Response, Validator, RateLimiter, Helpers
│   ├── Patterns/     # FactoryMethod/, Adapter/, Observer/
│   ├── Models/       # User, Patient, Medication, MedicationSchedule, MedicationOccurrence,
│   │                 # MedicationActivity, Caregiver, Inventory, InventoryTransaction, Notification, UserSettings
│   ├── Controllers/  # Auth, Patient, Medication, Schedule, Activity, Calendar, History, Caregiver, Inventory, Report, Settings
│   └── Views/        # layouts/, partials/, auth/, dashboard/, patients/, medications/, schedules/, calendar/, history/, caregivers/, inventory/, reports/, settings/
├── config/           # config.php, .env.example
├── database/         # schema.sql (14 core tables + api_tokens + rate_limits), seed.sql
├── public/           # Web root: index.php, api/index.php, .htaccess, sw.js, manifest.json, assets/
├── android/          # Native Android Kotlin/Gradle project (SQLite, AlarmManager, ApiClient)
└── docs/             # design-patterns.md, RUBRIC-COMPLIANCE.md
```

## 6. Database ER Diagram & Data Dictionary
```mermaid
erDiagram
    users ||--o{ patients : owns
    users ||--o{ api_tokens : issues
    users ||--|| user_settings : configures
    users ||--o{ caregivers : manages
    patients ||--o{ medications : has
    patients ||--o{ patient_caregivers : assigned_to
    caregivers ||--o{ patient_caregivers : cares_for
    medications ||--o{ medication_schedules : scheduled_by
    medications ||--o| medication_inventory : tracked_in
    medication_schedules ||--o{ medication_occurrences : generates
    medication_occurrences ||--o| medication_activities : logged_as
    medication_activities ||--o{ medication_activity_corrections : audited_by
    medication_inventory ||--o{ inventory_transactions : records
    users ||--o{ notifications : receives
    users ||--o{ synchronization_logs : audits
```

All 14 required tables are defined in `database/schema.sql`:
1. `users` — Account credentials (`password_hash`) and tracking mode.
2. `patients` — Multiple patient profiles per user (`is_archived` soft archive).
3. `medications` — Drug details, prescribed dosage/unit, route, status.
4. `medication_schedules` — Repeat patterns (`once_daily`, `multiple_daily`, `weekdays`, `custom_times`, `interval_hours`, `specific_dates`, `prn`), JSON times, grace period.
5. `medication_occurrences` — Individual generated dose slots with `UNIQUE (schedule_id, scheduled_at)` preventing duplicates.
6. `medication_activities` — Recorded `taken`, `given`, `skipped`, `missed` entries with `operation_id` idempotency key.
7. `medication_activity_corrections` — Immutable correction audit trail.
8. `caregivers` — Caregiver directory.
9. `patient_caregivers` — Many-to-many patient–caregiver assignment.
10. `medication_inventory` — Available quantity, unit, low-stock threshold, refill metadata.
11. `inventory_transactions` — Every initial count, refill, dose deduction, and correction adjustment.
12. `notifications` — Platform-adapted (`web` / `android`) scheduled and sent notifications.
13. `user_settings` — User preferences and refreshed `dashboard_cache`.
14. `synchronization_logs` — Offline sync idempotency log and `AuditObserver` trail.

## 7. REST API Reference (`/api/v1`)
| Method | Endpoint | Auth | Purpose |
|--------|----------|------|---------|
| POST | `/api/v1/auth/register` | Public | Register account (Session for web, Bearer token for Android) |
| POST | `/api/v1/auth/login` | Public | Sign in (regenerates PHP session ID or issues revocable token) |
| POST | `/api/v1/auth/logout` | Public | Destroy PHP session and/or revoke Bearer token |
| GET | `/api/v1/auth/me` | Required | Current authenticated user & CSRF token |
| GET/POST | `/api/v1/patients` | Required | List / create patient profiles |
| GET/PUT/DELETE | `/api/v1/patients/{id}` | Required | View / update / archive or delete patient |
| GET/POST | `/api/v1/medications` | Required | Search/filter / create medications |
| GET/PUT/DELETE | `/api/v1/medications/{id}` | Required | View / update / delete medication |
| GET/POST/PUT/DELETE | `/api/v1/schedules[/{id}]` | Required | Manage schedules & generate occurrences + reminders |
| GET/POST/PUT | `/api/v1/activities[/{id}]` | Required | List / record / correct medication activities (triggers Observer) |
| GET | `/api/v1/calendar` | Required | Day, week, or month occurrences + dot state summary |
| GET | `/api/v1/history` | Required | Filterable, searchable medication history |
| GET | `/api/v1/dashboard` | Required | Real-time KPI summary, today's doses, alerts, recent activity |
| GET/POST/PUT/DELETE | `/api/v1/caregivers[/{id}]` | Required | Manage caregivers and patient assignments |
| GET/POST/PUT | `/api/v1/inventory[/{id}]` | Required | Monitor stock, refill, and view transactions |
| GET | `/api/v1/reports` | Required | Daily/weekly/monthly adherence stats (`?format=csv` for CSV export) |
| GET/PUT | `/api/v1/settings` | Required | Update settings and PHP preference cookies |
| POST | `/api/v1/notifications/test` | Required | Dispatch test reminder via Factory Method + Adapter |
| GET/POST | `/api/v1/backup` / `/api/v1/restore` | Required | Export / restore portable JSON backup |
| POST | `/api/v1/sync` | Required | Idempotent batch sync for offline IndexedDB / SQLite queues |

## 8. Installation & Setup Guide
### Local XAMPP (PHP 8.2+ & MySQL)
1. Copy the `MediKin` folder into `C:\xampp\htdocs\MediKin`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open `http://localhost/phpmyadmin`, create or import `database/schema.sql`, then optionally import `database/seed.sql`.
4. Copy `config/.env.example` to `config/.env` and verify `DB_HOST=127.0.0.1`, `DB_NAME=medikin_db`, `DB_USER=root`, `DB_PASS=`.
5. Open `http://localhost/MediKin/public` in your browser, register a new account (or sign in), and begin using MediKin.

### Native Android APK
- Debug APK path: `android/app/build/outputs/apk/debug/app-debug.apk`.
- Enable **Install unknown apps** for your file manager on Android, transfer `app-debug.apk` to the phone, and tap to install.
- To build a signed release APK, generate a keystore with `keytool`, create `android/keystore.properties` (excluded by `.gitignore`), and run `gradle assembleRelease`.
#   M e d i k i n  
 #   M e d i k i n  
 