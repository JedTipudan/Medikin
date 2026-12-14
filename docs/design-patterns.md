# MediKin Design Patterns Documentation

MediKin implements **exactly three** design patterns from the course syllabus—one Creational, one Structural, and one Behavioral—each solving a real architectural problem in the working PHP backend.

---

## 1. Factory Method (Creational Design Pattern)

- **Category:** Creational Design Pattern
- **Definition:** Defines an interface for creating objects, but lets a factory method decide which concrete class to instantiate without coupling calling code to concrete implementations.
- **Real-World Problem:** MediKin delivers medication reminders across two distinct platforms: **Web** (browser/Service Worker notifications) and **Android** (native AlarmManager/NotificationChannel reminders). If controllers directly instantiated `new WebNotification()` or `new AndroidNotification()` everywhere with `if/else` blocks, adding or changing a notification channel would require modifying every controller.
- **Why MediKin Needs It:** `ScheduleController`, `SettingsController`, and `InventoryObserver` all need to schedule or send reminders for whichever platform (`web` or `android`) initiated the request without knowing concrete notification classes.

### Classes Involved & Actual Source Locations
| Role | Class / Interface | Source File |
|------|-------------------|-------------|
| Product Interface | `App\Patterns\FactoryMethod\NotificationInterface` | `app/Patterns/FactoryMethod/NotificationInterface.php` |
| Concrete Product #1 | `App\Patterns\FactoryMethod\WebNotification` | `app/Patterns/FactoryMethod/WebNotification.php` |
| Concrete Product #2 | `App\Patterns\FactoryMethod\AndroidNotification` | `app/Patterns/FactoryMethod/AndroidNotification.php` |
| Creator / Factory | `App\Patterns\FactoryMethod\NotificationFactory` | `app/Patterns/FactoryMethod/NotificationFactory.php` |
| Callers (Real Usage) | `ScheduleController::store()`, `SettingsController::testNotification()`, `InventoryObserver::update()` | `app/Controllers/ScheduleController.php`, `app/Controllers/SettingsController.php`, `app/Patterns/Observer/InventoryObserver.php` |

### UML Class Diagram
```mermaid
classDiagram
    class NotificationInterface {
        <<interface>>
        +sendNotification(array reminder) array
        +scheduleNotification(array reminder) array
        +cancelNotification(int notificationId, int userId) bool
    }
    class WebNotification {
        -NotificationAdapterInterface adapter
        +sendNotification(array reminder) array
        +scheduleNotification(array reminder) array
        +cancelNotification(int notificationId, int userId) bool
    }
    class AndroidNotification {
        -NotificationAdapterInterface adapter
        +sendNotification(array reminder) array
        +scheduleNotification(array reminder) array
        +cancelNotification(int notificationId, int userId) bool
    }
    class NotificationFactory {
        +createNotification(string platform)$ NotificationInterface
    }
    NotificationInterface <|.. WebNotification
    NotificationInterface <|.. AndroidNotification
    NotificationFactory ..> NotificationInterface : creates
```

### Execution Workflow & Code Example
```php
// app/Controllers/ScheduleController.php
$notifier = NotificationFactory::createNotification($platform); // 'web' or 'android'
$scheduledReminder = $notifier->scheduleNotification([
    'user_id'       => $userId,
    'patient_id'    => (int)$med['patient_id'],
    'medication_id' => (int)$med['id'],
    'patient_name'  => $med['patient_name'],
    'medication'    => $med,
    'scheduled_for' => $scheduledFor,
]);
```

### Advantages & Maintainability
- Eliminates platform-creation `if/else` duplication across controllers and observers.
- Decouples high-level reminder scheduling from concrete notification persistence classes.
- Adding a future platform (e.g., iOS or SMS) only requires one new `NotificationInterface` implementation and one branch in `NotificationFactory::createNotification()`.

---

## 2. Adapter (Structural Design Pattern)

- **Category:** Structural Design Pattern
- **Definition:** Converts the interface of a class (adaptee) into another interface that clients expect, enabling incompatible interfaces to work together seamlessly.
- **Real-World Problem:** Browser Web Notifications (`WebBrowserNotificationApi::buildServiceWorkerPush(...)` requiring `tag`, `heading`, `iconPath`, `requireInteraction`) and Native Android Local Notifications (`AndroidLocalNotificationApi::createExactAlarmIntent(...)` requiring `channelId`, `requestCode`, `triggerAtMillis`, `priority`) have completely incompatible method signatures and payload schemas.
- **Why MediKin Needs It:** MediKin's notification layer should simply call `scheduleReminder($medication, $scheduledTime, $context)` without knowing browser tags or Android AlarmManager channel IDs.
- **Separation from Factory Method:** **Factory Method** decides *which* platform notification object to create (`WebNotification` vs `AndroidNotification`), whereas **Adapter** translates MediKin's uniform reminder request into each platform's incompatible API contract.

### Classes Involved & Actual Source Locations
| Role | Class / Interface | Source File |
|------|-------------------|-------------|
| Target Interface | `App\Patterns\Adapter\NotificationAdapterInterface` | `app/Patterns/Adapter/NotificationAdapterInterface.php` |
| Adaptee #1 (Browser API) | `App\Patterns\Adapter\WebBrowserNotificationApi` | `app/Patterns/Adapter/WebBrowserNotificationApi.php` |
| Adaptee #2 (Android API) | `App\Patterns\Adapter\AndroidLocalNotificationApi` | `app/Patterns/Adapter/AndroidLocalNotificationApi.php` |
| Concrete Adapter #1 | `App\Patterns\Adapter\WebNotificationAdapter` | `app/Patterns/Adapter/WebNotificationAdapter.php` |
| Concrete Adapter #2 | `App\Patterns\Adapter\AndroidNotificationAdapter` | `app/Patterns/Adapter/AndroidNotificationAdapter.php` |
| Android Native Mirror | `com.medikin.app.notifications.AndroidNotificationAdapter` | `android/app/src/main/java/com/medikin/app/notifications/AndroidNotificationAdapter.kt` |

### UML Class Diagram
```mermaid
classDiagram
    class NotificationAdapterInterface {
        <<interface>>
        +scheduleReminder(array medication, string scheduledTime, array context) array
        +sendImmediateReminder(array medication, array context) array
        +cancelReminder(int notificationId) array
    }
    class WebNotificationAdapter {
        -WebBrowserNotificationApi browserApi
        +scheduleReminder(...) array
        +sendImmediateReminder(...) array
        +cancelReminder(int id) array
    }
    class AndroidNotificationAdapter {
        -AndroidLocalNotificationApi androidApi
        +scheduleReminder(...) array
        +sendImmediateReminder(...) array
        +cancelReminder(int id) array
    }
    class WebBrowserNotificationApi {
        +buildServiceWorkerPush(...) array
        +revokeBrowserTag(string tag) array
    }
    class AndroidLocalNotificationApi {
        +createExactAlarmIntent(...) array
        +cancelPendingAlarm(int requestCode) array
    }
    NotificationAdapterInterface <|.. WebNotificationAdapter
    NotificationAdapterInterface <|.. AndroidNotificationAdapter
    WebNotificationAdapter --> WebBrowserNotificationApi : adapts
    AndroidNotificationAdapter --> AndroidLocalNotificationApi : adapts
```

### Advantages & Maintainability
- Isolates platform-specific quirks (browser notification limitations, Android channels and PendingIntents) inside dedicated adapter classes.
- Makes platform upgrades safe without touching MediKin's core scheduling logic.

---

## 3. Observer (Behavioral Design Pattern)

- **Category:** Behavioral Design Pattern
- **Definition:** Defines a one-to-many dependency between objects so that when one object (the Subject) changes state, all its dependents (Observers) are notified and updated automatically.
- **Real-World Problem:** Recording a medication activity (`TAKEN`, `GIVEN`, `SKIPPED`, or `MISSED`) must trigger several independent side effects:
  1. Deduct stock from `medication_inventory` (ONLY for `TAKEN` and `GIVEN`, never for `SKIPPED` or `MISSED`) and fire low-stock alerts if needed.
  2. Update `medication_occurrences.status` and refresh `user_settings.dashboard_cache`.
  3. Record an audit correction row in `medication_activity_corrections` when a previously saved activity is modified.
  4. Write an immutable audit entry in `synchronization_logs`.
- **Why MediKin Needs It:** Putting all four side effects directly inside `ActivityController` would create a tightly coupled monolithic controller. With Observer, `ActivityController` runs inside `Database::transaction()`, saves the activity, and dispatches a single `ActivityEvent` to `MedicationActivitySubject`.

### Classes Involved & Actual Source Locations
| Role | Class / Interface | Source File |
|------|-------------------|-------------|
| Event Payload | `App\Patterns\Observer\ActivityEvent` | `app/Patterns/Observer/ActivityEvent.php` |
| Observer Interface | `App\Patterns\Observer\ActivityObserverInterface` | `app/Patterns/Observer/ActivityObserverInterface.php` |
| Subject | `App\Patterns\Observer\MedicationActivitySubject` | `app/Patterns/Observer/MedicationActivitySubject.php` |
| Concrete Observer #1 | `App\Patterns\Observer\InventoryObserver` | `app/Patterns/Observer/InventoryObserver.php` |
| Concrete Observer #2 | `App\Patterns\Observer\DashboardObserver` | `app/Patterns/Observer/DashboardObserver.php` |
| Concrete Observer #3 | `App\Patterns\Observer\ActivityHistoryObserver` | `app/Patterns/Observer/ActivityHistoryObserver.php` |
| Concrete Observer #4 | `App\Patterns\Observer\AuditObserver` | `app/Patterns/Observer/AuditObserver.php` |
| Dispatcher | `ActivityController::store()`, `ActivityController::update()` | `app/Controllers/ActivityController.php` |

### UML Class Diagram
```mermaid
classDiagram
    class MedicationActivitySubject {
        -ActivityObserverInterface[] observers
        +attach(ActivityObserverInterface observer) void
        +detach(ActivityObserverInterface observer) void
        +notify(ActivityEvent event) void
    }
    class ActivityObserverInterface {
        <<interface>>
        +update(ActivityEvent event) void
    }
    class InventoryObserver {
        +update(ActivityEvent event) void
    }
    class DashboardObserver {
        +update(ActivityEvent event) void
    }
    class ActivityHistoryObserver {
        +update(ActivityEvent event) void
    }
    class AuditObserver {
        +update(ActivityEvent event) void
    }
    MedicationActivitySubject o--> ActivityObserverInterface
    ActivityObserverInterface <|.. InventoryObserver
    ActivityObserverInterface <|.. DashboardObserver
    ActivityObserverInterface <|.. ActivityHistoryObserver
    ActivityObserverInterface <|.. AuditObserver
```

### Execution Workflow
1. Client sends `POST /api/v1/activities` (or `PUT /api/v1/activities/{id}`).
2. `ActivityController` validates input, checks patient/medication ownership, and checks `operation_id` idempotency.
3. Inside `Database::transaction()`, the activity row is persisted.
4. `MedicationActivitySubject::createDefault()->notify(new ActivityEvent(...))` fires.
5. `InventoryObserver`, `DashboardObserver`, `ActivityHistoryObserver`, and `AuditObserver` execute atomically inside the same database transaction—if any observer fails, the entire transaction rolls back.
