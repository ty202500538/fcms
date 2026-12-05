<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

date_default_timezone_set(config('APP_TIMEZONE', 'Asia/Manila') ?? 'Asia/Manila');
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowedOrigins = array_values(array_filter(array_map('trim', explode(',', (string)config('CLIENT_URL', '')))));
$isLoopbackOrigin = static function (string $value): bool {
    $parts = parse_url($value);
    if (!is_array($parts)) {
        return false;
    }
    $loopbackHosts = ['localhost', '127.0.0.1', '[::1]'];
    $forbiddenParts = ['user', 'pass', 'path', 'query', 'fragment'];
    return ($parts['scheme'] ?? '') === 'http'
        && in_array(strtolower($parts['host'] ?? ''), $loopbackHosts, true)
        && !array_intersect($forbiddenParts, array_keys($parts));
};
$hasLoopbackOrigin = false;
foreach ($allowedOrigins as $allowedOrigin) {
    if ($isLoopbackOrigin($allowedOrigin)) {
        $hasLoopbackOrigin = true;
        break;
    }
}
$originAllowed = !$origin
    || !$allowedOrigins
    || in_array($origin, $allowedOrigins, true)
    || ($hasLoopbackOrigin && $isLoopbackOrigin($origin));
if (!$originAllowed) {
    jsonResponse(['error' => 'Origin not allowed'], 403);
}
$responseOrigin = $origin ?: ($allowedOrigins[0] ?? '*');
header('Access-Control-Allow-Origin: ' . $responseOrigin);
header('Vary: Origin');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$path = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/') ?: '/';
$input = in_array($method, ['POST', 'PATCH', 'PUT'], true) ? readJsonBody() : [];
$secret = config('JWT_SECRET', 'fcms-local-development-only-secret') ?? 'fcms-local-development-only-secret';

function issueToken(int $userId, string $secret): string
{
    $issuedAt = time();
    $header = rtrim(strtr(base64_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    $payload = rtrim(strtr(base64_encode(json_encode([
        'id' => $userId,
        'iat' => $issuedAt,
        'exp' => $issuedAt + 7200,
    ], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    $signature = rtrim(strtr(base64_encode(hash_hmac('sha256', "$header.$payload", $secret, true)), '+/', '-_'), '=');
    return "$header.$payload.$signature";
}

function createAccount(string $firstName, string $lastName, string $email, string $password, string $role, ?int $departmentId = null): array
{
    executeSql(
        'INSERT INTO users (university_id, first_name, last_name, email, password, role, department_id)
         VALUES (?, ?, ?, ?, ?, ?, ?)',
        [randomIdentifier('FCMS'), $firstName, $lastName, $email, password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]), $role, $departmentId]
    );
    return userPublic(row('SELECT * FROM users WHERE user_id = ?', [(int)database()->lastInsertId()]));
}

function getAppointment(int $id, bool $withRelations = false): ?array
{
    $item = row(appointmentSelect() . ' WHERE a.appointment_id = ?', [$id]);
    return $item ? appointmentPublic($item, $withRelations) : null;
}

function validateNewPassword(mixed $password): bool
{
    return is_string($password) && mb_strlen($password, 'UTF-8') >= 8 && strlen($password) <= 72;
}

try {
    if ($method === 'GET' && $path === '/api/health') {
        database()->query('SELECT 1');
        jsonResponse(['ok' => true]);
    }

    if ($method === 'POST' && $path === '/api/auth/register') {
        $parts = nameParts(value($input, 'name'));
        $name = trim((string)value($input, 'name', ''));
        $email = strtolower(trim((string)value($input, 'email', '')));
        $password = value($input, 'password', '');
        if (!$parts || mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 100) {
            jsonResponse(['error' => 'Enter your full name (2–100 characters)'], 400);
        }
        if (!validEmail($email)) {
            jsonResponse(['error' => 'Enter a valid university email'], 400);
        }
        if (!validateNewPassword($password)) {
            jsonResponse(['error' => 'Password must be 8 characters or more and no longer than 72 bytes'], 400);
        }
        if (row('SELECT user_id FROM users WHERE email = ?', [$email])) {
            jsonResponse(['error' => 'An account with that email already exists'], 409);
        }
        $user = createAccount($parts[0], $parts[1], $email, $password, 'STUDENT');
        jsonResponse(['token' => issueToken($user['id'], $secret), 'user' => $user], 201);
    }

    if ($method === 'POST' && $path === '/api/auth/login') {
        $email = strtolower((string)value($input, 'email', ''));
        $user = row('SELECT * FROM users WHERE email = ?', [$email]);
        if (!$user || !password_verify((string)value($input, 'password', ''), $user['password'])) {
            jsonResponse(['error' => 'Incorrect email or password'], 401);
        }
        if (!(bool)$user['is_active']) {
            jsonResponse(['error' => 'This account is deactivated'], 403);
        }
        $public = userPublic($user);
        jsonResponse(['token' => issueToken($public['id'], $secret), 'user' => $public]);
    }

    if ($method === 'POST' && $path === '/api/auth/forgot') {
        $email = strtolower(trim((string)value($input, 'email', '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonResponse(['error' => 'Enter a valid email address'], 400);
        }
        if (!config('GMAIL_USER') || !config('GMAIL_APP_PASSWORD')) {
            jsonResponse(['error' => 'Gmail is not configured. Set GMAIL_USER and GMAIL_APP_PASSWORD on the API.'], 503);
        }
        $user = row('SELECT user_id, email FROM users WHERE email = ?', [$email]);
        if ($user) {
            $previous = row('SELECT created_at FROM password_resets WHERE user_id = ? ORDER BY created_at DESC LIMIT 1', [(int)$user['user_id']]);
            if ($previous && strtotime($previous['created_at']) > time() - 60) {
                jsonResponse(['error' => 'Please wait one minute before requesting another code.'], 429);
            }
            executeSql('DELETE FROM password_resets WHERE user_id = ?', [(int)$user['user_id']]);
            $code = (string)random_int(100000, 999999);
            $token = hash_hmac('sha256', $user['user_id'] . ':' . $code, $secret);
            executeSql(
                'INSERT INTO password_resets (user_id, otp_hash, expires_at) VALUES (?, ?, ?)',
                [(int)$user['user_id'], $token, date('Y-m-d H:i:s', time() + 600)]
            );
            $resetId = (int)database()->lastInsertId();
            try {
                sendMail(
                    $user['email'],
                    'Your WMSU FCMS verification code',
                    "Your password reset code is $code. It expires in 10 minutes. If you did not request this code, you can ignore this email."
                );
            } catch (Throwable $error) {
                error_log('Verification email delivery failed: ' . $error->getMessage());
                executeSql('DELETE FROM password_resets WHERE reset_id = ?', [$resetId]);
                jsonResponse(['error' => 'We could not send the verification code. Check the Gmail app-password settings and try again.'], 502);
            }
        }
        jsonResponse(['ok' => true]);
    }

    if ($method === 'POST' && $path === '/api/auth/reset') {
        $email = strtolower(trim((string)value($input, 'email', '')));
        $code = (string)value($input, 'code', '');
        $password = value($input, 'password', '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^\d{6}$/', $code)) {
            jsonResponse(['error' => 'Enter the email address and six-digit verification code'], 400);
        }
        if (!validateNewPassword($password)) {
            jsonResponse(['error' => 'Password must be 8 characters or more and no longer than 72 bytes'], 400);
        }
        $user = row('SELECT user_id FROM users WHERE email = ?', [$email]);
        $reset = $user ? row('SELECT * FROM password_resets WHERE user_id = ? ORDER BY created_at DESC LIMIT 1', [(int)$user['user_id']]) : null;
        if (!$reset) {
            jsonResponse(['error' => 'Invalid or expired verification code'], 400);
        }
        if (strtotime($reset['expires_at']) <= time()) {
            executeSql('DELETE FROM password_resets WHERE reset_id = ?', [(int)$reset['reset_id']]);
            jsonResponse(['error' => 'Invalid or expired verification code'], 400);
        }
        $expected = hash_hmac('sha256', $user['user_id'] . ':' . $code, $secret);
        if (!hash_equals($reset['otp_hash'], $expected)) {
            $attempts = (int)$reset['attempts'] + 1;
            if ($attempts >= 5) {
                executeSql('DELETE FROM password_resets WHERE reset_id = ?', [(int)$reset['reset_id']]);
            } else {
                executeSql('UPDATE password_resets SET attempts = ? WHERE reset_id = ?', [$attempts, (int)$reset['reset_id']]);
            }
            jsonResponse(['error' => $attempts >= 5 ? 'Too many incorrect codes. Request a new one.' : 'The verification code is incorrect.'], 400);
        }
        executeSql('UPDATE users SET password = ? WHERE user_id = ?', [
            password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]),
            (int)$user['user_id'],
        ]);
        executeSql('DELETE FROM password_resets WHERE user_id = ?', [(int)$user['user_id']]);
        jsonResponse(['ok' => true]);
    }

    if ($method === 'GET' && $path === '/api/me') {
        jsonResponse(authorizationUser());
    }

    if ($method === 'PATCH' && $path === '/api/me') {
        $user = authorizationUser();
        $parts = array_key_exists('name', $input) ? nameParts($input['name']) : null;
        if (array_key_exists('name', $input) && !$parts) {
            jsonResponse(['error' => 'Enter a valid name within the supported length'], 400);
        }
        $columns = [
            'avatarUrl' => 'profile_image',
            'bio' => 'bio',
            'specialization' => 'specialization',
            'office' => 'office',
            'departmentId' => 'department_id',
        ];
        $sets = [];
        $params = [];
        if ($parts) {
            $sets[] = 'first_name = ?';
            $sets[] = 'last_name = ?';
            array_push($params, $parts[0], $parts[1]);
        }
        foreach ($columns as $key => $column) {
            if (array_key_exists($key, $input)) {
                $sets[] = "$column = ?";
                $params[] = $key === 'departmentId' && $input[$key] !== null ? requiredId($input[$key]) : $input[$key];
            }
        }
        if ($sets) {
            $params[] = $user['id'];
            executeSql('UPDATE users SET ' . implode(', ', $sets) . ' WHERE user_id = ?', $params);
        }
        jsonResponse(userPublic(row('SELECT * FROM users WHERE user_id = ?', [$user['id']])));
    }

    if ($method === 'POST' && $path === '/api/me/password') {
        $user = authorizationUser();
        $current = value($input, 'current', '');
        $next = value($input, 'next', '');
        if (!is_string($next) || mb_strlen($next, 'UTF-8') < 8) {
            jsonResponse(['error' => 'New password needs at least 8 characters'], 400);
        }
        $stored = row('SELECT password FROM users WHERE user_id = ?', [$user['id']]);
        if (!$stored || !password_verify((string)$current, $stored['password'])) {
            jsonResponse(['error' => 'Current password is incorrect'], 400);
        }
        executeSql('UPDATE users SET password = ? WHERE user_id = ?', [password_hash($next, PASSWORD_BCRYPT, ['cost' => 10]), $user['id']]);
        jsonResponse(['ok' => true]);
    }

    if ($method === 'GET' && $path === '/api/departments') {
        authorizationUser();
        $items = rows('SELECT d.*, COUNT(u.user_id) AS user_count FROM departments d LEFT JOIN users u ON u.department_id = d.department_id GROUP BY d.department_id ORDER BY d.department_name ASC');
        jsonResponse(array_map(static function (array $item): array {
            $public = departmentPublic($item);
            $public['_count'] = ['users' => (int)$item['user_count']];
            return $public;
        }, $items));
    }

    if ($method === 'POST' && $path === '/api/departments') {
        authorizationUser(['ADMIN']);
        $name = trim((string)value($input, 'name', ''));
        if ($name === '' || mb_strlen($name, 'UTF-8') > 150) {
            jsonResponse(['error' => 'Department name must be 1–150 characters'], 400);
        }
        executeSql('INSERT INTO departments (department_name, department_code) VALUES (?, ?)', [$name, randomIdentifier('DEP', 8)]);
        jsonResponse(departmentPublic(row('SELECT * FROM departments WHERE department_id = ?', [(int)database()->lastInsertId()])));
    }

    if (($method === 'PATCH' || $method === 'DELETE') && preg_match('#^/api/departments/(\d+)$#', $path, $match)) {
        authorizationUser(['ADMIN']);
        $id = (int)$match[1];
        if ($method === 'PATCH') {
            $name = trim((string)value($input, 'name', ''));
            if ($name === '' || mb_strlen($name, 'UTF-8') > 150) {
                jsonResponse(['error' => 'Department name must be 1–150 characters'], 400);
            }
            executeSql('UPDATE departments SET department_name = ? WHERE department_id = ?', [$name, $id]);
            $department = row('SELECT * FROM departments WHERE department_id = ?', [$id]);
            if (!$department) {
                jsonResponse(['error' => 'Department not found'], 404);
            }
            jsonResponse(departmentPublic($department));
        }
        executeSql('DELETE FROM departments WHERE department_id = ?', [$id]);
        jsonResponse(['ok' => true]);
    }

    if ($method === 'GET' && $path === '/api/faculty') {
        authorizationUser();
        $conditions = ["u.role = 'FACULTY'", 'u.is_active = 1'];
        $params = [];
        $departmentId = value($_GET, 'departmentId');
        if ($departmentId !== null && $departmentId !== '') {
            $id = requiredId($departmentId);
            if ($id) {
                $conditions[] = 'u.department_id = ?';
                $params[] = $id;
            }
        }
        $search = trim((string)value($_GET, 'search', ''));
        foreach (preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            $conditions[] = '(u.first_name LIKE ? OR u.last_name LIKE ?)';
            $params[] = '%' . $part . '%';
            $params[] = '%' . $part . '%';
        }
        $items = rows(
            'SELECT u.* FROM users u WHERE ' . implode(' AND ', $conditions) . ' ORDER BY u.first_name, u.last_name',
            $params
        );
        $result = [];
        foreach ($items as $item) {
            $public = userPublic($item);
            $department = $item['department_id'] === null ? null : row('SELECT * FROM departments WHERE department_id = ?', [(int)$item['department_id']]);
            $public['department'] = $department ? departmentPublic($department) : null;
            $public['availability'] = array_map(
                'availabilityPublic',
                rows('SELECT * FROM availabilities WHERE faculty_id = ? ORDER BY day_of_week, start_time', [(int)$item['user_id']])
            );
            $result[] = $public;
        }
        jsonResponse($result);
    }

    if ($method === 'GET' && preg_match('#^/api/faculty/(\d+)/slots$#', $path, $match)) {
        authorizationUser();
        $facultyId = (int)$match[1];
        $date = value($_GET, 'date');
        if ($facultyId < 1 || !validDate($date)) {
            jsonResponse(['error' => 'Choose a valid faculty member and date'], 400);
        }
        $faculty = row("SELECT user_id FROM users WHERE user_id = ? AND role = 'FACULTY' AND is_active = 1", [$facultyId]);
        if (!$faculty) {
            jsonResponse(['error' => 'Faculty member not found'], 404);
        }
        $dateObject = new DateTimeImmutable($date . ' 00:00:00');
        $today = new DateTimeImmutable('today');
        if ($dateObject < $today) {
            jsonResponse(['error' => 'Choose today or a future date'], 400);
        }
        if (row('SELECT block_id FROM blocked_dates WHERE faculty_id = ? AND blocked_date = ?', [$facultyId, $date])) {
            jsonResponse([]);
        }
        $day = (int)$dateObject->format('N');
        $availability = rows('SELECT * FROM availabilities WHERE faculty_id = ? AND day_of_week = ? AND is_available = 1', [$facultyId, $day]);
        $taken = rows(
            "SELECT start_at, end_at FROM appointments
             WHERE faculty_id = ? AND status IN ('PENDING','APPROVED','RESCHEDULE_REQUESTED')
             AND start_at < ? AND end_at > ?",
            [$facultyId, $dateObject->modify('+1 day')->format('Y-m-d H:i:s'), $dateObject->format('Y-m-d H:i:s')]
        );
        $now = new DateTimeImmutable();
        $slots = [];
        foreach ($availability as $item) {
            $start = timeMinutes($item['start_time']);
            $end = timeMinutes($item['end_time']);
            $length = (int)$item['slot_duration'];
            if ($start === null || $end === null || !in_array($length, [15, 20, 30, 45, 60], true) || $end <= $start || ($end - $start) % $length !== 0) {
                continue;
            }
            for ($minute = $start; $minute + $length <= $end; $minute++) {
                $startAt = $dateObject->setTime(intdiv($minute, 60), $minute % 60);
                $endAt = $startAt->modify("+$length minutes");
                if ($startAt <= $now) {
                    continue;
                }
                $overlap = false;
                foreach ($taken as $appointment) {
                    if ($appointment['start_at'] < $endAt->format('Y-m-d H:i:s') && $appointment['end_at'] > $startAt->format('Y-m-d H:i:s')) {
                        $overlap = true;
                        break;
                    }
                }
                if (!$overlap) {
                    $slots[$startAt->format('H:i')] = $length;
                }
            }
        }
        ksort($slots);
        $result = [];
        foreach ($slots as $time => $minutes) {
            $result[] = ['time' => $time, 'minutes' => $minutes];
        }
        jsonResponse($result);
    }

    if ($method === 'GET' && $path === '/api/availability') {
        $user = authorizationUser(['FACULTY']);
        $slots = rows('SELECT * FROM availabilities WHERE faculty_id = ? ORDER BY day_of_week, start_time', [$user['id']]);
        $blocked = rows('SELECT * FROM blocked_dates WHERE faculty_id = ?', [$user['id']]);
        jsonResponse([
            'slots' => array_map('availabilityPublic', $slots),
            'blocked' => array_map('blockedPublic', $blocked),
        ]);
    }

    if ($method === 'POST' && $path === '/api/availability') {
        $user = authorizationUser(['FACULTY']);
        $day = filter_var(value($input, 'dayOfWeek'), FILTER_VALIDATE_INT);
        $startText = (string)value($input, 'startTime', '');
        $endText = (string)value($input, 'endTime', '');
        $start = timeMinutes($startText);
        $end = timeMinutes($endText);
        $length = filter_var(value($input, 'slotMinutes'), FILTER_VALIDATE_INT);
        if ($day === false || $day < 0 || $day > 6 || $start === null || $end === null || $end <= $start) {
            jsonResponse(['error' => 'Choose a valid day and a start and end time, with the end after the start'], 400);
        }
        if (!in_array($length, [15, 20, 30, 45, 60], true) || ($end - $start) % $length !== 0) {
            jsonResponse(['error' => 'Choose a supported slot length that fits evenly in the availability window'], 400);
        }
        $storedDay = $day === 0 ? 7 : $day;
        $existing = rows('SELECT start_time, end_time FROM availabilities WHERE faculty_id = ? AND day_of_week = ?', [$user['id'], $storedDay]);
        foreach ($existing as $item) {
            $otherStart = timeMinutes($item['start_time']);
            $otherEnd = timeMinutes($item['end_time']);
            if ($otherStart !== null && $otherEnd !== null && $start < $otherEnd && $end > $otherStart) {
                jsonResponse(['error' => 'This availability overlaps an existing schedule for that day'], 409);
            }
        }
        executeSql(
            'INSERT INTO availabilities (faculty_id, day_of_week, start_time, end_time, slot_duration, is_available)
             VALUES (?, ?, ?, ?, ?, 1)',
            [$user['id'], $storedDay, $startText, $endText, $length]
        );
        $created = row('SELECT * FROM availabilities WHERE availability_id = ?', [(int)database()->lastInsertId()]);
        jsonResponse(availabilityPublic($created));
    }

    if ($method === 'DELETE' && preg_match('#^/api/availability/(\d+)$#', $path, $match)) {
        $user = authorizationUser(['FACULTY']);
        executeSql('DELETE FROM availabilities WHERE availability_id = ? AND faculty_id = ?', [(int)$match[1], $user['id']]);
        jsonResponse(['ok' => true]);
    }

    if ($method === 'POST' && $path === '/api/blocked') {
        $user = authorizationUser(['FACULTY']);
        $date = value($input, 'date');
        if (!validDate($date)) {
            jsonResponse(['error' => 'Choose a valid date to block'], 400);
        }
        $reason = trim((string)value($input, 'reason', ''));
        executeSql('INSERT INTO blocked_dates (faculty_id, blocked_date, reason) VALUES (?, ?, ?)', [$user['id'], $date, $reason === '' ? null : $reason]);
        $created = row('SELECT * FROM blocked_dates WHERE block_id = ?', [(int)database()->lastInsertId()]);
        jsonResponse(blockedPublic($created));
    }

    if ($method === 'DELETE' && preg_match('#^/api/blocked/(\d+)$#', $path, $match)) {
        $user = authorizationUser(['FACULTY']);
        executeSql('DELETE FROM blocked_dates WHERE block_id = ? AND faculty_id = ?', [(int)$match[1], $user['id']]);
        jsonResponse(['ok' => true]);
    }

    if ($method === 'POST' && $path === '/api/appointments') {
        $user = authorizationUser(['STUDENT']);
        $facultyId = requiredId(value($input, 'facultyId'));
        $date = value($input, 'date');
        $time = (string)value($input, 'time', '');
        $startMinute = timeMinutes($time);
        $subject = trim((string)value($input, 'subject', ''));
        $description = trim((string)value($input, 'description', ''));
        $type = value($input, 'type');
        $location = trim((string)value($input, 'location', ''));
        if (!$facultyId || !validDate($date) || $startMinute === null || $subject === '' || !in_array($type, ['ONLINE', 'FACE_TO_FACE'], true)) {
            jsonResponse(['error' => 'Faculty, valid date and time, subject, and meeting format are required'], 400);
        }
        if (mb_strlen($subject, 'UTF-8') > 120 || mb_strlen($description, 'UTF-8') > 1500 || mb_strlen($location, 'UTF-8') > 120) {
            jsonResponse(['error' => 'Subject, details, or location is too long'], 400);
        }
        $faculty = row("SELECT user_id, office FROM users WHERE user_id = ? AND role = 'FACULTY' AND is_active = 1", [$facultyId]);
        if (!$faculty) {
            jsonResponse(['error' => 'Faculty member not found'], 404);
        }
        if (row('SELECT block_id FROM blocked_dates WHERE faculty_id = ? AND blocked_date = ?', [$facultyId, $date])) {
            jsonResponse(['error' => 'The faculty member is unavailable on that date'], 400);
        }
        $dateValue = new DateTimeImmutable($date . ' 00:00:00');
        $startsAt = $dateValue->setTime(intdiv($startMinute, 60), $startMinute % 60);
        if ($dateValue < new DateTimeImmutable('today') || $startsAt <= new DateTimeImmutable()) {
            jsonResponse(['error' => 'Choose a future consultation time'], 400);
        }
        $day = (int)$dateValue->format('N');
        $availability = rows('SELECT * FROM availabilities WHERE faculty_id = ? AND day_of_week = ? AND is_available = 1', [$facultyId, $day]);
        $slot = null;
        foreach ($availability as $item) {
            $start = timeMinutes($item['start_time']);
            $end = timeMinutes($item['end_time']);
            $length = (int)$item['slot_duration'];
            if (
                $start !== null && $end !== null && in_array($length, [15, 20, 30, 45, 60], true) &&
                $end > $start && ($end - $start) % $length === 0 &&
                $startMinute >= $start && $startMinute + $length <= $end
            ) {
                $slot = $length;
                break;
            }
        }
        if ($slot === null) {
            jsonResponse(['error' => 'Choose an available start time from the faculty member’s schedule'], 400);
        }
        $endsAt = $startsAt->modify("+$slot minutes");
        if (row(
            "SELECT appointment_id FROM appointments
             WHERE faculty_id = ? AND status IN ('PENDING','APPROVED','RESCHEDULE_REQUESTED')
             AND start_at < ? AND end_at > ? LIMIT 1",
            [$facultyId, $endsAt->format('Y-m-d H:i:s'), $startsAt->format('Y-m-d H:i:s')]
        )) {
            jsonResponse(['error' => 'That slot was just taken. Pick another.'], 409);
        }
        $meetingLocation = $type === 'FACE_TO_FACE' ? ($location ?: (string)$faculty['office']) : null;
        if ($type === 'FACE_TO_FACE' && $meetingLocation === '') {
            jsonResponse(['error' => 'Enter a location for the face-to-face consultation'], 400);
        }
        $term = row("SELECT term_id FROM academic_terms WHERE status = 'ACTIVE' ORDER BY start_date DESC LIMIT 1");
        $pending = row("SELECT COUNT(*) AS count FROM appointments WHERE student_id = ? AND status = 'PENDING'", [$user['id']]);
        if ((int)$pending['count'] >= 3) {
            jsonResponse(['error' => 'You have too many pending requests'], 400);
        }
        executeSql(
            'INSERT INTO appointments
             (student_id, faculty_id, term_id, start_at, end_at, subject, description, consultation_type, location)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $user['id'], $facultyId, $term ? (int)$term['term_id'] : null,
                $startsAt->format('Y-m-d H:i:s'), $endsAt->format('Y-m-d H:i:s'),
                $subject, $description, $type, $meetingLocation,
            ]
        );
        $appointmentId = (int)database()->lastInsertId();
        notifyUser($facultyId, 'New consultation request', $user['name'] . ' requested ' . $startsAt->format('Y-m-d H:i:s') . ' – ' . $subject);
        auditLog($user['id'], 'APPT_CREATE', $appointmentId, "#$appointmentId");
        jsonResponse(getAppointment($appointmentId), 201);
    }

    if ($method === 'GET' && $path === '/api/appointments') {
        $user = authorizationUser();
        $conditions = [];
        $params = [];
        if ($user['role'] === 'STUDENT') {
            $conditions[] = 'a.student_id = ?';
            $params[] = $user['id'];
        } elseif ($user['role'] === 'FACULTY') {
            $conditions[] = 'a.faculty_id = ?';
            $params[] = $user['id'];
        } else {
            foreach (['facultyId' => 'a.faculty_id', 'studentId' => 'a.student_id', 'departmentId' => 'fu.department_id'] as $key => $column) {
                if (isset($_GET[$key]) && ($id = requiredId($_GET[$key]))) {
                    $conditions[] = "$column = ?";
                    $params[] = $id;
                }
            }
        }
        if (!empty($_GET['status'])) {
            $conditions[] = 'a.status = ?';
            $params[] = (string)$_GET['status'];
        }
        if (!empty($_GET['search'])) {
            $conditions[] = 'a.subject LIKE ?';
            $params[] = '%' . (string)$_GET['search'] . '%';
        }
        $sql = appointmentSelect() . ($conditions ? ' WHERE ' . implode(' AND ', $conditions) : '') . ' ORDER BY a.start_at DESC LIMIT 500';
        $items = rows($sql, $params);
        jsonResponse(array_map(static fn(array $item): array => appointmentPublic($item, true), $items));
    }

    if ($method === 'PATCH' && preg_match('#^/api/appointments/(\d+)/status$#', $path, $match)) {
        $user = authorizationUser();
        $appointmentId = (int)$match[1];
        $appointment = row('SELECT * FROM appointments WHERE appointment_id = ?', [$appointmentId]);
        if (!$appointment) {
            jsonResponse(['error' => 'Not found'], 404);
        }
        if (($user['role'] === 'STUDENT' && (int)$appointment['student_id'] !== $user['id']) ||
            ($user['role'] === 'FACULTY' && (int)$appointment['faculty_id'] !== $user['id'])) {
            jsonResponse(['error' => 'Not allowed'], 403);
        }
        $transitions = [
            'FACULTY' => [
                'APPROVED' => ['PENDING', 'RESCHEDULE_REQUESTED'],
                'REJECTED' => ['PENDING'],
                'RESCHEDULE_REQUESTED' => ['PENDING', 'APPROVED'],
                'CANCELLED' => ['PENDING', 'APPROVED'],
                'COMPLETED' => ['APPROVED'],
                'NO_SHOW' => ['APPROVED'],
            ],
            'STUDENT' => [
                'CANCELLED' => ['PENDING'],
                'RESCHEDULE_REQUESTED' => ['PENDING', 'APPROVED'],
            ],
            'ADMIN' => ['CANCELLED' => ['PENDING', 'APPROVED', 'RESCHEDULE_REQUESTED']],
        ];
        $status = (string)value($input, 'status', '');
        if (!in_array($appointment['status'], $transitions[$user['role']][$status] ?? [], true)) {
            jsonResponse(['error' => "Cannot change {$appointment['status']} to $status"], 400);
        }
        $meetUrl = value($input, 'meetUrl');
        if ($status === 'APPROVED' && $appointment['consultation_type'] === 'ONLINE' &&
            !preg_match('#^https://meet\.google\.com/#', (string)($meetUrl ?: $appointment['meeting_url']))) {
            jsonResponse(['error' => 'Add a Google Meet link (https://meet.google.com/...)'], 400);
        }
        $message = value($input, 'message', $appointment['faculty_response']);
        executeSql(
            'UPDATE appointments SET status = ?, faculty_response = ?, meeting_url = ? WHERE appointment_id = ?',
            [$status, $message, $meetUrl ?: $appointment['meeting_url'], $appointmentId]
        );
        $updated = row('SELECT * FROM appointments WHERE appointment_id = ?', [$appointmentId]);
        $notifyTo = $user['role'] === 'STUDENT' ? (int)$appointment['faculty_id'] : (int)$appointment['student_id'];
        $when = (new DateTimeImmutable($appointment['start_at']))->format('Y-m-d H:i:s');
        $body = '"' . $appointment['subject'] . '" on ' . $when . (value($input, 'message') ? ' – ' . value($input, 'message') : '');
        if ($status === 'APPROVED' && $updated['meeting_url']) {
            $body .= ' – Meet: ' . $updated['meeting_url'];
        }
        notifyUser($notifyTo, 'Consultation ' . strtolower(str_replace('_', ' ', $status)), $body);
        auditLog($user['id'], 'APPT_' . $status, $appointmentId, "#$appointmentId");
        jsonResponse(appointmentPublic($updated));
    }

    if ($method === 'POST' && preg_match('#^/api/appointments/(\d+)/note$#', $path, $match)) {
        $user = authorizationUser(['FACULTY']);
        $appointmentId = (int)$match[1];
        if (!row('SELECT appointment_id FROM appointments WHERE appointment_id = ? AND faculty_id = ?', [$appointmentId, $user['id']])) {
            jsonResponse(['error' => 'Not found'], 404);
        }
        $note = row('SELECT * FROM consultation_notes WHERE appointment_id = ?', [$appointmentId]);
        $values = [
            (string)value($input, 'summary', ''),
            value($input, 'recommendations'),
            value($input, 'followUp'),
        ];
        if ($note) {
            executeSql(
                'UPDATE consultation_notes SET summary = ?, recommendations = ?, follow_up_actions = ? WHERE appointment_id = ?',
                [...$values, $appointmentId]
            );
        } else {
            executeSql(
                'INSERT INTO consultation_notes (appointment_id, faculty_id, summary, recommendations, follow_up_actions)
                 VALUES (?, ?, ?, ?, ?)',
                [$appointmentId, $user['id'], ...$values]
            );
        }
        $note = row('SELECT * FROM consultation_notes WHERE appointment_id = ?', [$appointmentId]);
        jsonResponse([
            'id' => (int)$note['note_id'],
            'appointmentId' => (int)$note['appointment_id'],
            'facultyId' => (int)$note['faculty_id'],
            'summary' => $note['summary'],
            'recommendations' => $note['recommendations'],
            'followUp' => $note['follow_up_actions'],
            'createdAt' => $note['created_at'],
            'updatedAt' => $note['updated_at'],
        ]);
    }

    if ($method === 'POST' && preg_match('#^/api/appointments/(\d+)/feedback$#', $path, $match)) {
        $user = authorizationUser(['STUDENT']);
        $appointmentId = (int)$match[1];
        $appointment = row(
            "SELECT appointment_id FROM appointments WHERE appointment_id = ? AND student_id = ? AND status = 'COMPLETED'",
            [$appointmentId, $user['id']]
        );
        $rating = filter_var(value($input, 'rating'), FILTER_VALIDATE_INT);
        if (!$appointment || $rating === false || $rating < 1 || $rating > 5) {
            jsonResponse(['error' => 'Rate 1–5 on a completed consultation'], 400);
        }
        $feedback = row('SELECT * FROM feedback WHERE appointment_id = ?', [$appointmentId]);
        $comment = value($input, 'comment');
        if ($feedback) {
            executeSql('UPDATE feedback SET rating = ?, comment = ? WHERE appointment_id = ?', [$rating, $comment, $appointmentId]);
        } else {
            executeSql(
                'INSERT INTO feedback (appointment_id, student_id, rating, comment) VALUES (?, ?, ?, ?)',
                [$appointmentId, $user['id'], $rating, $comment]
            );
        }
        $feedback = row('SELECT * FROM feedback WHERE appointment_id = ?', [$appointmentId]);
        jsonResponse([
            'id' => (int)$feedback['feedback_id'],
            'appointmentId' => (int)$feedback['appointment_id'],
            'studentId' => (int)$feedback['student_id'],
            'rating' => (int)$feedback['rating'],
            'comment' => $feedback['comment'],
            'createdAt' => $feedback['created_at'],
        ]);
    }

    if ($method === 'GET' && $path === '/api/notifications') {
        $user = authorizationUser();
        $items = rows('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100', [$user['id']]);
        jsonResponse(array_map(static fn(array $item): array => [
            'id' => (int)$item['notification_id'],
            'userId' => (int)$item['user_id'],
            'appointmentId' => $item['appointment_id'] === null ? null : (int)$item['appointment_id'],
            'title' => $item['title'],
            'body' => $item['message'],
            'type' => $item['type'],
            'read' => (bool)$item['is_read'],
            'createdAt' => $item['created_at'],
        ], $items));
    }

    if ($method === 'POST' && $path === '/api/notifications/read') {
        $user = authorizationUser();
        executeSql('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0', [$user['id']]);
        jsonResponse(['ok' => true]);
    }

    if ($method === 'GET' && $path === '/api/stats') {
        $user = authorizationUser();
        $conditions = [];
        $params = [];
        if ($user['role'] === 'STUDENT') {
            $conditions[] = 'student_id = ?';
            $params[] = $user['id'];
        } elseif ($user['role'] === 'FACULTY') {
            $conditions[] = 'faculty_id = ?';
            $params[] = $user['id'];
        }
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $groups = rows('SELECT status, COUNT(*) AS count FROM appointments' . $where . ' GROUP BY status', $params);
        $byStatus = [];
        $total = 0;
        foreach ($groups as $group) {
            $byStatus[$group['status']] = (int)$group['count'];
            $total += (int)$group['count'];
        }
        $unread = row('SELECT COUNT(*) AS count FROM notifications WHERE user_id = ? AND is_read = 0', [$user['id']]);
        $upcomingParams = $params;
        $upcomingParams[] = (new DateTimeImmutable())->format('Y-m-d H:i:s');
        $upcoming = row(
            'SELECT COUNT(*) AS count FROM appointments' . ($conditions ? ' WHERE ' . implode(' AND ', $conditions) . ' AND' : ' WHERE') .
            " status = 'APPROVED' AND start_at >= ?",
            $upcomingParams
        );
        $result = [
            'byStatus' => (object)$byStatus,
            'total' => $total,
            'upcoming' => (int)$upcoming['count'],
            'unread' => (int)$unread['count'],
        ];
        if ($user['role'] === 'ADMIN') {
            $result['students'] = (int)row("SELECT COUNT(*) AS count FROM users WHERE role = 'STUDENT'")['count'];
            $result['faculty'] = (int)row("SELECT COUNT(*) AS count FROM users WHERE role = 'FACULTY'")['count'];
            $result['departments'] = (int)row('SELECT COUNT(*) AS count FROM departments')['count'];
            $top = rows(
                "SELECT a.faculty_id, COUNT(*) AS count, u.first_name, u.last_name
                 FROM appointments a JOIN users u ON u.user_id = a.faculty_id
                 GROUP BY a.faculty_id, u.first_name, u.last_name
                 ORDER BY count DESC LIMIT 5"
            );
            $result['topFaculty'] = array_map(static fn(array $item): array => [
                'name' => trim($item['first_name'] . ' ' . $item['last_name']),
                'count' => (int)$item['count'],
            ], $top);
        }
        jsonResponse($result);
    }

    if ($method === 'GET' && $path === '/api/users') {
        authorizationUser(['ADMIN']);
        $conditions = [];
        $params = [];
        if (!empty($_GET['role'])) {
            $conditions[] = 'u.role = ?';
            $params[] = (string)$_GET['role'];
        }
        $search = trim((string)value($_GET, 'search', ''));
        if ($search !== '') {
            $parts = preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $nameConditions = [];
            $nameParams = [];
            foreach ($parts as $part) {
                $nameConditions[] = '(u.first_name LIKE ? OR u.last_name LIKE ?)';
                $nameParams[] = '%' . $part . '%';
                $nameParams[] = '%' . $part . '%';
            }
            $conditions[] = '(u.email LIKE ? OR (' . implode(' AND ', $nameConditions) . '))';
            $params[] = '%' . $search . '%';
            array_push($params, ...$nameParams);
        }
        $sql = 'SELECT u.*, d.department_name, d.department_code, d.description AS department_description,
                d.created_at AS department_created_at, d.department_id AS related_department_id
                FROM users u LEFT JOIN departments d ON d.department_id = u.department_id' .
            ($conditions ? ' WHERE ' . implode(' AND ', $conditions) : '') .
            ' ORDER BY u.created_at DESC LIMIT 300';
        $items = rows($sql, $params);
        $result = [];
        foreach ($items as $item) {
            $public = userPublic($item);
            $public['department'] = $item['related_department_id'] === null ? null : [
                'id' => (int)$item['related_department_id'],
                'name' => $item['department_name'],
                'code' => $item['department_code'],
                'description' => $item['department_description'],
                'createdAt' => $item['department_created_at'],
            ];
            $result[] = $public;
        }
        jsonResponse($result);
    }

    if ($method === 'POST' && $path === '/api/users') {
        $admin = authorizationUser(['ADMIN']);
        $parts = nameParts(value($input, 'name'));
        $email = strtolower(trim((string)value($input, 'email', '')));
        $role = value($input, 'role');
        $password = value($input, 'password', 'ChangeMe123!');
        if (!$parts || !validEmail($email) || !in_array($role, ['STUDENT', 'FACULTY', 'ADMIN'], true)) {
            jsonResponse(['error' => 'Enter a valid name, email and role'], 400);
        }
        if (!validateNewPassword($password)) {
            jsonResponse(['error' => 'Password must be 8 characters or more and no longer than 72 bytes'], 400);
        }
        if (row('SELECT user_id FROM users WHERE email = ?', [$email])) {
            jsonResponse(['error' => 'An account with that email or university ID already exists'], 409);
        }
        $departmentId = value($input, 'departmentId');
        $departmentId = $departmentId ? requiredId($departmentId) : null;
        $user = createAccount($parts[0], $parts[1], $email, $password, $role, $departmentId);
        auditLog($admin['id'], 'USER_CREATE', $user['id'], $user['email']);
        jsonResponse($user);
    }

    if ($method === 'PATCH' && preg_match('#^/api/users/(\d+)$#', $path, $match)) {
        $admin = authorizationUser(['ADMIN']);
        $userId = (int)$match[1];
        $parts = array_key_exists('name', $input) ? nameParts($input['name']) : null;
        if (array_key_exists('name', $input) && !$parts) {
            jsonResponse(['error' => 'Enter a valid name within the supported length'], 400);
        }
        if ($userId === $admin['id'] && value($input, 'active') === false) {
            jsonResponse(['error' => 'You cannot deactivate yourself'], 400);
        }
        $sets = [];
        $params = [];
        if ($parts) {
            $sets[] = 'first_name = ?';
            $sets[] = 'last_name = ?';
            array_push($params, $parts[0], $parts[1]);
        }
        if (array_key_exists('role', $input)) {
            $sets[] = 'role = ?';
            $params[] = $input['role'];
        }
        if (array_key_exists('active', $input)) {
            $sets[] = 'is_active = ?';
            $params[] = (bool)$input['active'] ? 1 : 0;
        }
        if (array_key_exists('departmentId', $input)) {
            $sets[] = 'department_id = ?';
            $params[] = $input['departmentId'] ? requiredId($input['departmentId']) : null;
        }
        if ($sets) {
            $params[] = $userId;
            executeSql('UPDATE users SET ' . implode(', ', $sets) . ' WHERE user_id = ?', $params);
        }
        $item = row('SELECT * FROM users WHERE user_id = ?', [$userId]);
        if (!$item) {
            jsonResponse(['error' => 'User not found'], 404);
        }
        jsonResponse(userPublic($item));
    }

    if ($method === 'POST' && preg_match('#^/api/users/(\d+)/reset$#', $path, $match)) {
        $admin = authorizationUser(['ADMIN']);
        $userId = (int)$match[1];
        $password = rtrim(strtr(base64_encode(random_bytes(6)), '+/', '-_'), '=');
        $updated = executeSql('UPDATE users SET password = ? WHERE user_id = ?', [password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]), $userId]);
        if ($updated->rowCount() === 0 && !row('SELECT user_id FROM users WHERE user_id = ?', [$userId])) {
            jsonResponse(['error' => 'User not found'], 404);
        }
        auditLog($admin['id'], 'PW_RESET', $userId, (string)$userId);
        jsonResponse(['password' => $password]);
    }

    if ($method === 'GET' && $path === '/api/reports/appointments.csv') {
        authorizationUser(['ADMIN']);
        $items = rows(appointmentSelect() . ' ORDER BY a.start_at DESC');
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, ['Date', 'Student', 'Faculty', 'Department', 'Type', 'Status', 'Subject']);
        foreach ($items as $item) {
            $appointment = appointmentPublic($item, true);
            fputcsv($stream, [
                (new DateTimeImmutable($appointment['startsAt']))->format(DATE_ATOM),
                $appointment['student']['name'],
                $appointment['faculty']['name'],
                $appointment['faculty']['department']['name'] ?? '',
                $appointment['type'],
                $appointment['status'],
                $appointment['subject'],
            ]);
        }
        rewind($stream);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="consultations.csv"');
        fpassthru($stream);
        fclose($stream);
        exit;
    }

    jsonResponse(['error' => 'Not found'], 404);
} catch (Throwable $error) {
    mysqlErrorResponse($error);
}
