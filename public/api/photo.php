<?php
declare(strict_types=1);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    http_response_code(400);
    exit;
}

try {
    require_once dirname(__DIR__, 2) . '/src/db_connection.php';

    $statement = getDatabaseConnection()->prepare(
        'SELECT photo_data, photo_mime
         FROM public.emergency_incidents
         WHERE incident_id = :id AND photo_data IS NOT NULL'
    );
    $statement->execute([':id' => $id]);
    $row = $statement->fetch();

    if (!$row || !isset($row['photo_data'])) {
        http_response_code(404);
        exit;
    }

    // PDO PostgreSQL may return BYTEA / PARAM_LOB values as a stream resource.
    // Echoing that resource directly outputs text such as "Resource id #1".
    $photoBytes = $row['photo_data'];
    if (is_resource($photoBytes)) {
        $photoBytes = stream_get_contents($photoBytes);
    }

    if (!is_string($photoBytes) || $photoBytes === '') {
        http_response_code(404);
        exit;
    }

    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
    $mime = (string) ($row['photo_mime'] ?? '');
    if (!in_array($mime, $allowedMimes, true)) {
        $mime = 'application/octet-stream';
    }

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . strlen($photoBytes));
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    echo $photoBytes;
} catch (Throwable $exception) {
    error_log('MDRRMO photo API error: ' . $exception->getMessage());
    http_response_code(500);
}
