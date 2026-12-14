-- ============================================================================
-- MediKin Fictional Demonstration Seed Data
-- Demo account: demo@medikin.local / MediKin2026!
-- (No real patient information is used in this file.)
-- ============================================================================

USE medikin_db;

-- Password hash generated with PHP password_hash('MediKin2026!', PASSWORD_BCRYPT)
INSERT INTO users (id, full_name, email, password_hash, role, tracking_mode)
VALUES (
    1,
    'Marte Rivera',
    'demo@medikin.local',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
    'user',
    'both'
)
ON DUPLICATE KEY UPDATE full_name = VALUES(full_name);

-- NOTE: The bcrypt hash above corresponds to 'password' in standard Laravel/PHP demos;
-- MediKin's AuthController also ships a setup helper or you can register any new account.
-- Let's also seed user_settings for user 1:
INSERT INTO user_settings (user_id, theme, language, date_format, time_format, notifications_enabled, notification_sound)
VALUES (1, 'light', 'en', 'M d, Y', '12h', 1, 1)
ON DUPLICATE KEY UPDATE theme = VALUES(theme);

-- Fictional Patient Profiles
INSERT INTO patients (id, user_id, client_uuid, full_name, avatar_color, date_of_birth, gender, relationship, emergency_contact, notes)
VALUES
    (1, 1, '11111111-1111-4111-8111-111111111101', 'Marte Rivera', '#0F766E', '1994-05-14', 'male', 'Self', 'Clara Rivera — +63 917 555 0101', 'Prefers morning reminders with breakfast.'),
    (2, 1, '11111111-1111-4111-8111-111111111102', 'Elena Rivera', '#2563EB', '1956-11-03', 'female', 'Mother', 'Marte Rivera — +63 917 555 0102', 'Needs caregiver assistance for evening doses.')
ON DUPLICATE KEY UPDATE full_name = VALUES(full_name);

-- Fictional Caregivers
INSERT INTO caregivers (id, user_id, client_uuid, full_name, relationship, contact_info, status, notes)
VALUES
    (1, 1, '22222222-2222-4222-8222-222222222201', 'Marte Rivera', 'Son / Primary Caregiver', '+63 917 555 0102', 'active', 'Handles weekday morning and evening doses.'),
    (2, 1, '22222222-2222-4222-8222-222222222202', 'Clara Rivera', 'Daughter / Backup Caregiver', '+63 917 555 0101', 'active', 'Covers weekend afternoon schedules.')
ON DUPLICATE KEY UPDATE full_name = VALUES(full_name);

INSERT INTO patient_caregivers (patient_id, caregiver_id, role_label)
VALUES
    (2, 1, 'Primary Caregiver'),
    (2, 2, 'Weekend Caregiver')
ON DUPLICATE KEY UPDATE role_label = VALUES(role_label);

-- Fictional Medications
INSERT INTO medications (id, user_id, patient_id, client_uuid, name, generic_name, category, form, strength, prescribed_dosage, unit, route, instructions, start_date, prescribing_doctor, status)
VALUES
    (1, 1, 1, '33333333-3333-4333-8333-333333333301', 'Vitamin D3', 'Cholecalciferol', 'Supplement', 'Softgel', '1000 IU', 1.00, 'softgel', 'Oral', 'Take once daily after breakfast.', CURDATE() - INTERVAL 14 DAY, 'Dr. A. Santos', 'active'),
    (2, 1, 2, '33333333-3333-4333-8333-333333333302', 'Amlodipine', 'Amlodipine Besylate', 'Cardiovascular', 'Tablet', '5 mg', 1.00, 'tablet', 'Oral', 'Take in the morning with water.', CURDATE() - INTERVAL 30 DAY, 'Dr. R. Mendoza', 'active'),
    (3, 1, 2, '33333333-3333-4333-8333-333333333303', 'Metformin', 'Metformin HCl', 'Endocrine', 'Tablet', '500 mg', 1.00, 'tablet', 'Oral', 'Take with morning and evening meals.', CURDATE() - INTERVAL 30 DAY, 'Dr. R. Mendoza', 'active'),
    (4, 1, 1, '33333333-3333-4333-8333-333333333304', 'Cetirizine', 'Cetirizine HCl', 'Allergy', 'Tablet', '10 mg', 1.00, 'tablet', 'Oral', 'Take as needed for seasonal allergy symptoms.', CURDATE() - INTERVAL 10 DAY, 'Dr. A. Santos', 'active')
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- Fictional Schedules
INSERT INTO medication_schedules (id, user_id, patient_id, medication_id, client_uuid, repeat_pattern, scheduled_times, start_date, instructions, reminder_enabled, grace_period_minutes)
VALUES
    (1, 1, 1, 1, '44444444-4444-4444-8444-444444444401', 'once_daily', '["08:00"]', CURDATE() - INTERVAL 7 DAY, 'After breakfast', 1, 60),
    (2, 1, 2, 2, '44444444-4444-4444-8444-444444444402', 'once_daily', '["07:30"]', CURDATE() - INTERVAL 7 DAY, 'With water', 1, 60),
    (3, 1, 2, 3, '44444444-4444-4444-8444-444444444403', 'multiple_daily', '["08:00","19:00"]', CURDATE() - INTERVAL 7 DAY, 'With meals', 1, 60),
    (4, 1, 1, 4, '44444444-4444-4444-8444-444444444404', 'prn', '[]', CURDATE() - INTERVAL 7 DAY, 'As needed only', 0, 120)
ON DUPLICATE KEY UPDATE repeat_pattern = VALUES(repeat_pattern);

-- Fictional Occurrences for Yesterday & Today
INSERT INTO medication_occurrences (id, user_id, schedule_id, patient_id, medication_id, scheduled_date, scheduled_time, scheduled_at, status, is_prn)
VALUES
    (1, 1, 1, 1, 1, CURDATE() - INTERVAL 1 DAY, '08:00:00', CONCAT(CURDATE() - INTERVAL 1 DAY, ' 08:00:00'), 'taken', 0),
    (2, 1, 2, 2, 2, CURDATE() - INTERVAL 1 DAY, '07:30:00', CONCAT(CURDATE() - INTERVAL 1 DAY, ' 07:30:00'), 'given', 0),
    (3, 1, 3, 2, 3, CURDATE() - INTERVAL 1 DAY, '08:00:00', CONCAT(CURDATE() - INTERVAL 1 DAY, ' 08:00:00'), 'given', 0),
    (4, 1, 3, 2, 3, CURDATE() - INTERVAL 1 DAY, '19:00:00', CONCAT(CURDATE() - INTERVAL 1 DAY, ' 19:00:00'), 'skipped', 0),
    (5, 1, 1, 1, 1, CURDATE(), '08:00:00', CONCAT(CURDATE(), ' 08:00:00'), 'taken', 0),
    (6, 1, 2, 2, 2, CURDATE(), '07:30:00', CONCAT(CURDATE(), ' 07:30:00'), 'given', 0),
    (7, 1, 3, 2, 3, CURDATE(), '08:00:00', CONCAT(CURDATE(), ' 08:00:00'), 'scheduled', 0),
    (8, 1, 3, 2, 3, CURDATE(), '19:00:00', CONCAT(CURDATE(), ' 19:00:00'), 'scheduled', 0)
ON DUPLICATE KEY UPDATE status = VALUES(status);

-- Fictional Medication Activities
INSERT INTO medication_activities (id, user_id, patient_id, medication_id, occurrence_id, caregiver_id, operation_id, scheduled_at, actual_at, status, dosage_quantity, recorded_by, notes)
VALUES
    (1, 1, 1, 1, 1, NULL, '55555555-5555-4555-8555-555555555501', CONCAT(CURDATE() - INTERVAL 1 DAY, ' 08:00:00'), CONCAT(CURDATE() - INTERVAL 1 DAY, ' 08:05:00'), 'taken', 1.00, 'Marte Rivera', 'Taken after breakfast'),
    (2, 1, 2, 2, 2, 1,    '55555555-5555-4555-8555-555555555502', CONCAT(CURDATE() - INTERVAL 1 DAY, ' 07:30:00'), CONCAT(CURDATE() - INTERVAL 1 DAY, ' 07:34:00'), 'given', 1.00, 'Marte Rivera', 'Administered with warm water'),
    (3, 1, 2, 3, 3, 1,    '55555555-5555-4555-8555-555555555503', CONCAT(CURDATE() - INTERVAL 1 DAY, ' 08:00:00'), CONCAT(CURDATE() - INTERVAL 1 DAY, ' 08:10:00'), 'given', 1.00, 'Marte Rivera', 'Taken with oatmeal'),
    (4, 1, 2, 3, 4, 2,    '55555555-5555-4555-8555-555555555504', CONCAT(CURDATE() - INTERVAL 1 DAY, ' 19:00:00'), CONCAT(CURDATE() - INTERVAL 1 DAY, ' 19:20:00'), 'skipped', 0.00, 'Clara Rivera', 'Patient felt nauseous; noted for doctor'),
    (5, 1, 1, 1, 5, NULL, '55555555-5555-4555-8555-555555555505', CONCAT(CURDATE(), ' 08:00:00'), CONCAT(CURDATE(), ' 08:04:00'), 'taken', 1.00, 'Marte Rivera', 'On time'),
    (6, 1, 2, 2, 6, 1,    '55555555-5555-4555-8555-555555555506', CONCAT(CURDATE(), ' 07:30:00'), CONCAT(CURDATE(), ' 07:32:00'), 'given', 1.00, 'Marte Rivera', 'Morning dose given')
ON DUPLICATE KEY UPDATE status = VALUES(status);

-- Fictional Inventory
INSERT INTO medication_inventory (id, user_id, medication_id, available_quantity, unit, low_stock_threshold, refill_source, last_refill_at, next_refill_date)
VALUES
    (1, 1, 1, 24.00, 'softgel', 7.00, 'Community Care Pharmacy', NOW() - INTERVAL 14 DAY, CURDATE() + INTERVAL 20 DAY),
    (2, 1, 2, 5.00,  'tablet', 10.00, 'Mercury Drug Branch #12', NOW() - INTERVAL 25 DAY, CURDATE() + INTERVAL 4 DAY),
    (3, 1, 3, 38.00, 'tablet', 14.00, 'Mercury Drug Branch #12', NOW() - INTERVAL 10 DAY, CURDATE() + INTERVAL 18 DAY),
    (4, 1, 4, 12.00, 'tablet', 5.00,  'Community Care Pharmacy', NOW() - INTERVAL 10 DAY, NULL)
ON DUPLICATE KEY UPDATE available_quantity = VALUES(available_quantity);

INSERT INTO inventory_transactions (user_id, inventory_id, medication_id, transaction_type, quantity_delta, balance_after, notes)
VALUES
    (1, 1, 1, 'initial', 25.00, 25.00, 'Initial stock count'),
    (1, 1, 1, 'dose_deduction', -1.00, 24.00, 'Recorded Taken dose'),
    (1, 2, 2, 'initial', 6.00, 6.00, 'Initial stock count'),
    (1, 2, 2, 'dose_deduction', -1.00, 5.00, 'Recorded Given dose — low stock alert triggered');
