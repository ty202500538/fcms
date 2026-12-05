<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

$db = database();
$department = row('SELECT department_id FROM departments WHERE department_code = ?', ['CCS']);
if (!$department) {
    executeSql('INSERT INTO departments (department_name, department_code, description) VALUES (?, ?, ?)', [
        'College of Computing Studies', 'CCS', 'Computing and Information Technology',
    ]);
    $departmentId = (int)$db->lastInsertId();
} else {
    $departmentId = (int)$department['department_id'];
}

$term = row('SELECT term_id FROM academic_terms WHERE school_year = ? AND semester = ?', ['2026-2027', '1st']);
if ($term) {
    executeSql("UPDATE academic_terms SET status = 'ACTIVE' WHERE term_id = ?", [(int)$term['term_id']]);
} else {
    executeSql(
        "INSERT INTO academic_terms (term_name, school_year, semester, start_date, end_date, status)
         VALUES (?, ?, ?, ?, ?, 'ACTIVE')",
        ['1st Semester 2026-2027', '2026-2027', '1st', '2026-08-01', '2027-05-31']
    );
}

$accounts = [
    ['admin@univ.edu', 'System', 'Admin', 'ADMIN', null, null],
    ['faculty@univ.edu', 'Dr. Ana', 'Reyes', 'FACULTY', $departmentId, 'CS Bldg 204'],
    ['student@univ.edu', 'Juan', 'Dela Cruz', 'STUDENT', $departmentId, null],
];
$passwordHash = password_hash('Passw0rd!', PASSWORD_BCRYPT, ['cost' => 10]);
foreach ($accounts as $account) {
    [$email, $firstName, $lastName, $role, $accountDepartmentId, $office] = $account;
    $existing = row('SELECT user_id FROM users WHERE email = ?', [$email]);
    if (!$existing) {
        executeSql(
            'INSERT INTO users (university_id, first_name, last_name, email, password, role, department_id, office, specialization)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                randomIdentifier('FCMS'), $firstName, $lastName, $email, $passwordHash,
                $role, $accountDepartmentId, $office, $role === 'FACULTY' ? 'Databases' : null,
            ]
        );
        $existing = ['user_id' => (int)$db->lastInsertId()];
    }

    if ($role === 'FACULTY') {
        $availability = row('SELECT COUNT(*) AS count FROM availabilities WHERE faculty_id = ?', [(int)$existing['user_id']]);
        if ((int)$availability['count'] === 0) {
            foreach ([1, 3, 5] as $day) {
                executeSql(
                    'INSERT INTO availabilities (faculty_id, day_of_week, start_time, end_time, slot_duration, is_available)
                     VALUES (?, ?, ?, ?, 30, 1)',
                    [(int)$existing['user_id'], $day, '09:00:00', '12:00:00']
                );
            }
        }
    }
}

echo "Seeded demo accounts\n";
