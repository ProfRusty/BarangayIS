-- OPTIONAL sample data for testing the new Statistics and Cases screens.
-- Run after migration_06_demographics_cases.sql. Fictional data only.
USE bic_db;

-- Ethnicity / religion follow the household so families look realistic
UPDATE residents SET
  ethnicity = ELT(1 + MOD(household_id * 7, 10), 'Ilocano','Ilocano','Ilocano','Ilocano','Tagalog','Ifugao','Ifugao','Gaddang','Ibanag','Kankanaey'),
  religion  = ELT(1 + MOD(household_id * 5, 10), 'Roman Catholic','Roman Catholic','Roman Catholic','Roman Catholic','Roman Catholic','Roman Catholic','Iglesia ni Cristo','Born Again / Evangelical','Aglipayan','Seventh-day Adventist')
WHERE household_id IS NOT NULL AND is_active = 1;

UPDATE residents SET income_source = CASE
    WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) < 18 THEN 'No income'
    WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) >= 60 THEN ELT(1 + MOD(id, 3), 'Pension', 'Remittance (OFW / relatives)', 'Farming')
    ELSE ELT(1 + MOD(id, 7), 'Farming', 'Self-employed / business', 'Employment (private)', 'Employment (government)', 'Daily wage / labor', 'Remittance (OFW / relatives)', 'Farming')
  END WHERE is_active = 1;

UPDATE residents SET profession = CASE
    WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) >= 21 AND MOD(id, 11) = 0 THEN 'Teacher'
    WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) >= 21 AND MOD(id, 17) = 0 THEN 'Nurse'
    WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) >= 21 AND MOD(id, 19) = 0 THEN 'Engineer'
    WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) >= 21 AND MOD(id, 23) = 0 THEN 'Accountant'
    ELSE NULL END;

UPDATE residents SET has_business = 1 WHERE TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) >= 21 AND MOD(id, 8) = 0;

-- Resolution details for the 5 earlier sample cases
UPDATE blotter_records SET resolved_at = DATE_ADD(incident_date, INTERVAL 12 DAY), resolution = 'Settled through barangay mediation'
WHERE status IN ('settled','dismissed') AND resolved_at IS NULL;

-- More sample cases (respondents are resident IDs 1 to 64 from seed_sample_data.sql)
INSERT IGNORE INTO blotter_records (case_no, complainant_name, respondent_resident_id, respondent_name, incident_date, nature, details, status, resolved_at, resolution) VALUES
 ('BLT-2026-0006','Rosa Mendoza',  4, 'Resident 4',  '2026-01-14','Noise complaint',            'Loud karaoke past 10 PM.',            'settled',   '2026-01-20','Agreed to lower the volume after 9 PM'),
 ('BLT-2026-0007','Pedro Garcia',  9, 'Resident 9',  '2026-02-03','Property / boundary dispute','Fence placed beyond the lot line.',   'mediation', NULL, NULL),
 ('BLT-2026-0008','Lita Reyes',   15, 'Resident 15', '2026-02-18','Unpaid debt',                'Unpaid loan of 5,000 pesos.',         'settled',   '2026-03-05','Payment plan signed'),
 ('BLT-2026-0009','Noel Santos',  21, 'Resident 21', '2026-03-09','Animal / livestock damage', 'Carabao entered the rice field.',   'settled',   '2026-03-12','Owner paid for damages'),
 ('BLT-2026-0010','Maria Cruz',   27, 'Resident 27', '2026-03-30','Verbal abuse / slander',     'Public insults at the market.',       'dismissed', '2026-04-10','Complainant withdrew'),
 ('BLT-2026-0011','Jun Bautista', 33, 'Resident 33', '2026-04-22','Physical altercation',       'Fistfight after a drinking session.', 'escalated', NULL, NULL),
 ('BLT-2026-0012','Ana Ramos',    38, 'Resident 38', '2026-05-05','Noise complaint',            'Construction before 6 AM.',           'settled',   '2026-05-08','Work hours agreed'),
 ('BLT-2026-0013','Ben Flores',   41, 'Resident 41', '2026-05-27','Trespassing',                'Entered the yard without permission.','open', NULL, NULL),
 ('BLT-2026-0014','Carla Pascual',46, 'Resident 46', '2026-06-13','Property / boundary dispute','Disputed water canal.',               'settled',   '2026-07-01','Boundary re-surveyed'),
 ('BLT-2026-0015','Dan Domingo',  52, 'Resident 52', '2026-07-19','Theft',                      'Missing farm tools.',                 'mediation', NULL, NULL),
 ('BLT-2026-0016','Eva Manalo',   55, 'Resident 55', '2026-08-08','Noise complaint',            'Videoke during a wake.',              'settled',   '2026-08-10','Apology given'),
 ('BLT-2026-0017','Fred Salazar', 58, 'Resident 58', '2026-09-02','Unpaid debt',                'Unpaid rice purchase.',               'open', NULL, NULL),
 ('BLT-2026-0018','Gina Tolentino',60,'Resident 60', '2026-09-25','Damage to property',         'Broken gate.',                        'settled',   '2026-10-04','Repair cost shared'),
 ('BLT-2026-0019','Hal Soriano',  63, 'Resident 63', '2026-10-15','Public disturbance',         'Drunken disturbance at night.',       'open', NULL, NULL);

-- Show the real resident names on the sample cases
UPDATE blotter_records b JOIN residents r ON r.id = b.respondent_resident_id
SET b.respondent_name = CONCAT(r.first_name, ' ', r.last_name) WHERE b.respondent_name LIKE 'Resident %';
