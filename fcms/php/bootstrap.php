<?php
declare(strict_types=1);

function config(string $key, ?string $default = null): ?string
{
    static $fileConfig;
    if ($fileConfig === null) {
        $envFile = dirname(__DIR__) . '/server/.env';
        $fileConfig = is_file($envFile) ? parse_ini_file($envFile, false, INI_SCANNER_RAW) : [];
        if ($fileConfig === false) {
            throw new RuntimeException('Unable to parse server/.env');
        }
    }

    $value = getenv($key);
    if ($value !== false && $value !== '') {
        return $value;
    }
    return isset($fileConfig[$key]) ? trim((string)$fileConfig[$key], "\"'") : $default;
}

function database(): PDO
{
    static $pdo;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $databaseUrl = config('DATABASE_URL');
    if (!$databaseUrl) {
        throw new RuntimeException('DATABASE_URL is not configured');
    }
    $url = parse_url($databaseUrl);
    if (
        $url === false ||
        ($url['scheme'] ?? '') !== 'mysql' ||
        empty($url['host']) ||
        empty($url['user']) ||
        !isset($url['pass']) ||
        empty($url['path'])
    ) {
        throw new RuntimeException('DATABASE_URL must be a MySQL connection URL');
    }

    $databaseName = rawurldecode(ltrim($url['path'], '/'));
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $url['host'],
        $url['port'] ?? 3306,
        $databaseName
    );
    $pdo = new PDO($dsn, rawurldecode($url['user']), rawurldecode($url['pass']), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    $pdo->exec('SET time_zone = ' . $pdo->quote((new DateTimeImmutable())->format('P')));
    return $pdo;
}

function jsonResponse(mixed $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

function readJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return [];
    }
    if (strlen($raw) > 1_048_576) {
        jsonResponse(['error' => 'Request body is too large'], 413);
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        jsonResponse(['error' => 'Invalid JSON body'], 400);
    }
    return $decoded;
}

function value(array $data, string $key, mixed $default = null): mixed
{
    return array_key_exists($key, $data) ? $data[$key] : $default;
}

function requiredId(mixed $value): ?int
{
    if (!is_scalar($value) || !preg_match('/^[1-9]\d*$/', (string)$value)) {
        return null;
    }
    $id = filter_var($value, FILTER_VALIDATE_INT);
    return $id === false ? null : $id;
}

function rows(string $sql, array $params = []): array
{
    $statement = database()->prepare($sql);
    $statement->execute($params);
    return $statement->fetchAll();
}

function row(string $sql, array $params = []): ?array
{
    $statement = database()->prepare($sql);
    $statement->execute($params);
    $result = $statement->fetch();
    return $result === false ? null : $result;
}

function executeSql(string $sql, array $params = []): PDOStatement
{
    $statement = database()->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function mysqlErrorResponse(Throwable $error): never
{
    error_log((string)$error);
    if ($error instanceof PDOException && (string)$error->getCode() === '23000') {
        jsonResponse(['error' => 'The requested change conflicts with existing data'], 409);
    }
    if ($error instanceof PDOException) {
        $driverCode = (int)(($error->errorInfo ?? [])[1] ?? $error->getCode());
        if ($driverCode === 1045) {
            jsonResponse(['error' => 'MySQL rejected the DATABASE_URL credentials or account host permissions. Check the username, password, and allowed host in phpMyAdmin.'], 503);
        }
        if ($driverCode === 1049) {
            jsonResponse(['error' => 'The database named in DATABASE_URL does not exist. Create it in phpMyAdmin or correct the database name.'], 503);
        }
        if (in_array($driverCode, [2002, 2003, 2005], true)) {
            jsonResponse(['error' => 'Cannot reach MySQL. Check that the MySQL service is running and DATABASE_URL has the correct host and port.'], 503);
        }
    }
    if ($error instanceof RuntimeException && strpos($error->getMessage(), 'DATABASE_URL') === 0) {
        jsonResponse(['error' => $error->getMessage()], 503);
    }
    jsonResponse(['error' => 'Something went wrong on the server'], 500);
}

function authorizationUser(array $roles = []): array
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer\s+([A-Za-z0-9._-]+)$/i', $header, $matches)) {
        jsonResponse(['error' => 'Session expired. Please sign in again.'], 401);
    }

    $parts = explode('.', $matches[1]);
    $secret = config('JWT_SECRET', 'fcms-local-development-only-secret');
    if (count($parts) !== 3 || !$secret) {
        jsonResponse(['error' => 'Session expired. Please sign in again.'], 401);
    }
    [$encodedHeader, $encodedPayload, $signature] = $parts;
    $tokenHeader = json_decode(base64_decode(strtr($encodedHeader, '-_', '+/')), true);
    if (($tokenHeader['alg'] ?? null) !== 'HS256') {
        jsonResponse(['error' => 'Session expired. Please sign in again.'], 401);
    }
    $expected = rtrim(strtr(base64_encode(hash_hmac('sha256', "$encodedHeader.$encodedPayload", $secret, true)), '+/', '-_'), '=');
    if (!hash_equals($expected, $signature)) {
        jsonResponse(['error' => 'Session expired. Please sign in again.'], 401);
    }
    $payload = json_decode(base64_decode(strtr($encodedPayload, '-_', '+/')), true);
    $id = requiredId($payload['id'] ?? null);
    if (!$id || !isset($payload['exp']) || (int)$payload['exp'] <= time()) {
        jsonResponse(['error' => 'Session expired. Please sign in again.'], 401);
    }

    $user = row('SELECT * FROM users WHERE user_id = ?', [$id]);
    if (!$user || !(bool)$user['is_active']) {
        jsonResponse(['error' => 'Account inactive'], 401);
    }
    if ($roles && !in_array($user['role'], $roles, true)) {
        jsonResponse(['error' => 'Not allowed'], 403);
    }
    return userPublic($user);
}

function userPublic(array $user): array
{
    $result = [
        'id' => (int)$user['user_id'],
        'universityId' => $user['university_id'],
        'firstName' => $user['first_name'],
        'lastName' => $user['last_name'],
        'email' => $user['email'],
        'role' => $user['role'],
        'phone' => $user['phone'],
        'avatarUrl' => $user['profile_image'],
        'specialization' => $user['specialization'],
        'bio' => $user['bio'],
        'office' => $user['office'],
        'departmentId' => $user['department_id'] === null ? null : (int)$user['department_id'],
        'programId' => $user['program_id'] === null ? null : (int)$user['program_id'],
        'active' => (bool)$user['is_active'],
        'createdAt' => $user['created_at'],
        'updatedAt' => $user['updated_at'],
        'name' => trim($user['first_name'] . ' ' . $user['last_name']),
    ];
    unset($result['password'], $result['passwordHash']);
    return $result;
}

function nameParts(mixed $value): ?array
{
    if (!is_string($value)) {
        return null;
    }
    $parts = preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (!$parts) {
        return null;
    }
    $first = array_shift($parts);
    $last = implode(' ', $parts);
    return mb_strlen($first, 'UTF-8') <= 100 && mb_strlen($last, 'UTF-8') <= 100 ? [$first, $last] : null;
}

function validEmail(mixed $email): bool
{
    return is_string($email) && strlen($email) <= 150 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function randomIdentifier(string $prefix, int $bytes = 8): string
{
    return $prefix . strtoupper(bin2hex(random_bytes($bytes)));
}

function departmentPublic(array $department): array
{
    return [
        'id' => (int)$department['department_id'],
        'name' => $department['department_name'],
        'code' => $department['department_code'],
        'description' => $department['description'],
        'createdAt' => $department['created_at'],
    ];
}

function availabilityPublic(array $item): array
{
    $storedDay = (int)$item['day_of_week'];
    return [
        'id' => (int)$item['availability_id'],
        'facultyId' => (int)$item['faculty_id'],
        'dayOfWeek' => $storedDay % 7,
        'startTime' => substr((string)$item['start_time'], 0, 5),
        'endTime' => substr((string)$item['end_time'], 0, 5),
        'slotMinutes' => (int)$item['slot_duration'],
        'isAvailable' => (bool)$item['is_available'],
        'createdAt' => $item['created_at'],
    ];
}

function blockedPublic(array $item): array
{
    return [
        'id' => (int)$item['block_id'],
        'facultyId' => (int)$item['faculty_id'],
        'date' => $item['blocked_date'],
        'reason' => $item['reason'],
        'createdAt' => $item['created_at'],
    ];
}

function appointmentPublic(array $item, bool $withRelations = false): array
{
    $result = [
        'id' => (int)$item['appointment_id'],
        'studentId' => (int)$item['student_id'],
        'facultyId' => (int)$item['faculty_id'],
        'termId' => $item['term_id'] === null ? null : (int)$item['term_id'],
        'startsAt' => $item['start_at'],
        'endsAt' => $item['end_at'],
        'subject' => $item['subject'],
        'description' => $item['description'],
        'type' => $item['consultation_type'],
        'location' => $item['location'],
        'status' => $item['status'],
        'meetUrl' => $item['meeting_url'],
        'facultyMessage' => $item['faculty_response'],
        'cancellationReason' => $item['cancellation_reason'],
        'createdAt' => $item['created_at'],
        'updatedAt' => $item['updated_at'],
    ];

    if ($withRelations) {
        $result['student'] = [
            'id' => (int)$item['student_user_id'],
            'firstName' => $item['student_first_name'],
            'lastName' => $item['student_last_name'],
            'name' => trim($item['student_first_name'] . ' ' . $item['student_last_name']),
            'email' => $item['student_email'],
        ];
        $result['faculty'] = [
            'id' => (int)$item['faculty_user_id'],
            'firstName' => $item['faculty_first_name'],
            'lastName' => $item['faculty_last_name'],
            'name' => trim($item['faculty_first_name'] . ' ' . $item['faculty_last_name']),
            'office' => $item['faculty_office'],
            'department' => $item['department_id'] === null ? null : [
                'id' => (int)$item['department_id'],
                'name' => $item['department_name'],
                'code' => $item['department_code'],
                'description' => $item['department_description'],
                'createdAt' => $item['department_created_at'],
            ],
        ];
        $result['note'] = $item['note_id'] === null ? null : [
            'id' => (int)$item['note_id'],
            'appointmentId' => (int)$item['note_appointment_id'],
            'facultyId' => (int)$item['note_faculty_id'],
            'summary' => $item['note_summary'],
            'recommendations' => $item['note_recommendations'],
            'followUp' => $item['note_follow_up_actions'],
            'createdAt' => $item['note_created_at'],
            'updatedAt' => $item['note_updated_at'],
        ];
        $result['feedback'] = $item['feedback_id'] === null ? null : [
            'id' => (int)$item['feedback_id'],
            'appointmentId' => (int)$item['feedback_appointment_id'],
            'studentId' => (int)$item['feedback_student_id'],
            'rating' => (int)$item['feedback_rating'],
            'comment' => $item['feedback_comment'],
            'createdAt' => $item['feedback_created_at'],
        ];
    }
    return $result;
}

function appointmentSelect(): string
{
    return "SELECT a.*,
        su.user_id AS student_user_id, su.first_name AS student_first_name,
        su.last_name AS student_last_name, su.email AS student_email,
        fu.user_id AS faculty_user_id, fu.first_name AS faculty_first_name,
        fu.last_name AS faculty_last_name, fu.office AS faculty_office,
        d.department_id AS department_id, d.department_name AS department_name,
        d.department_code AS department_code, d.description AS department_description,
        d.created_at AS department_created_at,
        n.note_id AS note_id, n.appointment_id AS note_appointment_id,
        n.faculty_id AS note_faculty_id, n.summary AS note_summary,
        n.recommendations AS note_recommendations, n.follow_up_actions AS note_follow_up_actions,
        n.created_at AS note_created_at, n.updated_at AS note_updated_at,
        fb.feedback_id AS feedback_id, fb.appointment_id AS feedback_appointment_id,
        fb.student_id AS feedback_student_id, fb.rating AS feedback_rating,
        fb.comment AS feedback_comment, fb.created_at AS feedback_created_at
        FROM appointments a
        JOIN users su ON su.user_id = a.student_id
        JOIN users fu ON fu.user_id = a.faculty_id
        LEFT JOIN departments d ON d.department_id = fu.department_id
        LEFT JOIN consultation_notes n ON n.appointment_id = a.appointment_id
        LEFT JOIN feedback fb ON fb.appointment_id = a.appointment_id";
}

function validDate(mixed $date): bool
{
    if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}

function timeMinutes(mixed $value): ?int
{
    if (!is_string($value) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', substr($value, 0, 5))) {
        return null;
    }
    [$hour, $minute] = array_map('intval', explode(':', substr($value, 0, 5)));
    return $hour * 60 + $minute;
}

function auditLog(?int $userId, string $action, mixed $entityId, string $details): void
{
    executeSql(
        'INSERT INTO audit_logs (user_id, action, entity, entity_id, details) VALUES (?, ?, ?, ?, ?)',
        [$userId, $action, 'FCMS', is_numeric($entityId) ? (int)$entityId : null, $details]
    );
}

function smtpResponse($socket, array $expected): string
{
    $response = '';
    do {
        $line = fgets($socket, 515);
        if ($line === false) {
            throw new RuntimeException('SMTP server closed the connection');
        }
        $response .= $line;
    } while (isset($line[3]) && $line[3] === '-');

    $code = (int)substr($response, 0, 3);
    if (!in_array($code, $expected, true)) {
        throw new RuntimeException('SMTP server rejected a mail operation');
    }
    return $response;
}

function smtpCommand($socket, string $command, array $expected): string
{
    if (fwrite($socket, $command . "\r\n") === false) {
        throw new RuntimeException('Unable to write to SMTP server');
    }
    return smtpResponse($socket, $expected);
}

function sendMail(string $to, string $subject, string $text): bool
{
    $user = config('GMAIL_USER');
    $password = preg_replace('/\s+/', '', config('GMAIL_APP_PASSWORD', '') ?? '');
    if (!$user || !$password) {
        return false;
    }

    $socket = stream_socket_client('tcp://smtp.gmail.com:587', $errorCode, $errorMessage, 10);
    if ($socket === false) {
        throw new RuntimeException("SMTP connection failed: $errorMessage ($errorCode)");
    }
    stream_set_timeout($socket, 10);
    try {
        smtpResponse($socket, [220]);
        smtpCommand($socket, 'EHLO fcms.local', [250]);
        smtpCommand($socket, 'STARTTLS', [220]);
        if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            throw new RuntimeException('Unable to establish encrypted SMTP connection');
        }
        smtpCommand($socket, 'EHLO fcms.local', [250]);
        smtpCommand($socket, 'AUTH LOGIN', [334]);
        smtpCommand($socket, base64_encode($user), [334]);
        smtpCommand($socket, base64_encode($password), [235]);
        smtpCommand($socket, "MAIL FROM:<$user>", [250]);
        smtpCommand($socket, "RCPT TO:<$to>", [250, 251]);
        smtpCommand($socket, 'DATA', [354]);

        $headers = [
            "From: WMSU FCMS <$user>",
            "To: <$to>",
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
        ];
        $body = preg_replace("/\r\n|\r|\n/", "\r\n", $text);
        $body = preg_replace('/^\./m', '..', $body);
        if (fwrite($socket, implode("\r\n", $headers) . "\r\n\r\n" . $body . "\r\n.\r\n") === false) {
            throw new RuntimeException('Unable to send email through SMTP');
        }
        smtpResponse($socket, [250]);
        smtpCommand($socket, 'QUIT', [221]);
        return true;
    } finally {
        fclose($socket);
    }
}

function notifyUser(int $userId, string $title, string $body): void
{
    executeSql('INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)', [$userId, $title, $body]);
    $recipient = row('SELECT email FROM users WHERE user_id = ?', [$userId]);
    if (!$recipient || !config('GMAIL_USER') || !config('GMAIL_APP_PASSWORD')) {
        error_log('Gmail is not configured; notification was saved in-app only.');
        return;
    }
    try {
        sendMail($recipient['email'], $title, $body);
    } catch (Throwable $error) {
        error_log('Notification email delivery failed: ' . $error->getMessage());
    }
}
