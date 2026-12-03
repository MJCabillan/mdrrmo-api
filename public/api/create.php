<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| MDRRMO Emergency Report Creation API
|--------------------------------------------------------------------------
| Accepts a multipart/form-data POST request, validates the report details,
| optionally stores an uploaded photo, and saves the incident in PostgreSQL.
*/

// -------------------------------------------------------------------------
// Response headers and CORS
// -------------------------------------------------------------------------

header('Content-Type: application/json; charset=utf-8');

$origin = 'https://mdrrmo-constituents-btl5.hatchable.site';

if (($_SERVER['HTTP_ORIGIN'] ?? '') === $origin) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
}

header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Max-Age: 86400');

// -------------------------------------------------------------------------
// JSON response helper
// -------------------------------------------------------------------------

function respond(int $statusCode, array $data): never
{
    http_response_code($statusCode);

    echo json_encode(
        $data,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );

    exit;
}

// -------------------------------------------------------------------------
// Request method handling
// -------------------------------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST, OPTIONS');

    respond(405, [
        'success' => false,
        'message' => 'Use POST to submit an emergency report.',
    ]);
}

// -------------------------------------------------------------------------
// Validate request and save incident
// -------------------------------------------------------------------------

try {
    require_once dirname(__DIR__, 2) . '/src/db_connection.php';

    // Read submitted form values.
    $type = trim((string) ($_POST['emergency_type'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $personsAffected = $_POST['persons_affected'] ?? null;
    $latitudeInput = $_POST['latitude'] ?? null;
    $longitudeInput = $_POST['longitude'] ?? null;
    $accuracyInput = $_POST['gps_accuracy'] ?? null;

    // Validate emergency type.
    $allowedTypes = [
        'Flood',
        'Fire',
        'Landslide',
        'Road Accident',
        'Medical Emergency',
        'Storm/Typhoon',
        'Earthquake',
        'Other',
    ];

    if (!in_array($type, $allowedTypes, true)) {
        respond(422, [
            'success' => false,
            'message' => 'Please select a valid emergency type.',
        ]);
    }

    // Validate description.
    if ($description === '' || strlen($description) > 5000) {
        respond(422, [
            'success' => false,
            'message' => 'Description is required and must not exceed 5000 characters.',
        ]);
    }

    // Validate number of persons affected.
    if (
        $personsAffected === null
        || filter_var($personsAffected, FILTER_VALIDATE_INT) === false
        || (int) $personsAffected < 0
        || (int) $personsAffected > 10000
    ) {
        respond(422, [
            'success' => false,
            'message' => 'Enter a valid number of persons affected.',
        ]);
    }

    // Validate GPS coordinates.
    if (!is_numeric($latitudeInput) || !is_numeric($longitudeInput)) {
        respond(422, [
            'success' => false,
            'message' => 'Valid GPS coordinates are required.',
        ]);
    }

    $latitude = (float) $latitudeInput;
    $longitude = (float) $longitudeInput;

    if (
        $latitude < -90
        || $latitude > 90
        || $longitude < -180
        || $longitude > 180
    ) {
        respond(422, [
            'success' => false,
            'message' => 'GPS coordinates are outside the valid range.',
        ]);
    }

    // Validate optional GPS accuracy.
    $gpsAccuracy = null;

    if ($accuracyInput !== null && $accuracyInput !== '') {
        if (!is_numeric($accuracyInput) || (float) $accuracyInput < 0) {
            respond(422, [
                'success' => false,
                'message' => 'GPS accuracy must be non-negative.',
            ]);
        }

        $gpsAccuracy = (float) $accuracyInput;
    }

    // ---------------------------------------------------------------------
    // Optional photo upload
    // ---------------------------------------------------------------------

    $photoBytes = null;
    $photoMime = null;
    $photoName = null;

    if (
        isset($_FILES['photo'])
        && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE
    ) {
        $photo = $_FILES['photo'];

        if ($photo['error'] !== UPLOAD_ERR_OK) {
            respond(422, [
                'success' => false,
                'message' => 'Photo upload failed.',
            ]);
        }

        if ((int) $photo['size'] > 5 * 1024 * 1024) {
            respond(422, [
                'success' => false,
                'message' => 'Photo must not exceed 5 MB.',
            ]);
        }

        $photoMime = (new finfo(FILEINFO_MIME_TYPE))->file($photo['tmp_name']);

        if (!in_array($photoMime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            respond(422, [
                'success' => false,
                'message' => 'Upload a JPG, PNG, or WebP image.',
            ]);
        }

        $photoBytes = file_get_contents($photo['tmp_name']);

        if ($photoBytes === false) {
            throw new RuntimeException('Unable to read uploaded photo.');
        }

        $photoName = basename((string) $photo['name']);
    }

    // ---------------------------------------------------------------------
    // Database connection and incident insertion
    // ---------------------------------------------------------------------

    $pdo = getDatabaseConnection();

    $sql = "
        INSERT INTO public.emergency_incidents (
            emergency_type,
            latitude,
            longitude,
            gps_accuracy,
            geom,
            description,
            persons_affected,
            status,
            reported_at,
            updated_at,
            photo_data,
            photo_mime,
            photo_name
        )
        VALUES (
            :t,
            :lat,
            :lon,
            :acc,
            ST_SetSRID(ST_MakePoint(:glon, :glat), 4326),
            :d,
            :p,
            'reported',
            CURRENT_TIMESTAMP,
            CURRENT_TIMESTAMP,
            :photo,
            :mime,
            :name
        )
        RETURNING incident_id, reported_at
    ";

    $statement = $pdo->prepare($sql);

    // Bind incident details.
    $statement->bindValue(':t', $type);
    $statement->bindValue(':lat', $latitude);
    $statement->bindValue(':lon', $longitude);
    $statement->bindValue(
        ':acc',
        $gpsAccuracy,
        $gpsAccuracy === null ? PDO::PARAM_NULL : PDO::PARAM_STR
    );

    // PostGIS point uses longitude first, then latitude.
    $statement->bindValue(':glon', $longitude);
    $statement->bindValue(':glat', $latitude);

    $statement->bindValue(':d', $description);
    $statement->bindValue(':p', (int) $personsAffected, PDO::PARAM_INT);

    // Bind optional photo information.
    $statement->bindValue(
        ':photo',
        $photoBytes,
        $photoBytes === null ? PDO::PARAM_NULL : PDO::PARAM_LOB
    );
    $statement->bindValue(
        ':mime',
        $photoMime,
        $photoMime === null ? PDO::PARAM_NULL : PDO::PARAM_STR
    );
    $statement->bindValue(
        ':name',
        $photoName,
        $photoName === null ? PDO::PARAM_NULL : PDO::PARAM_STR
    );

    $statement->execute();

    $row = $statement->fetch();

    if (!$row) {
        throw new RuntimeException('Insert did not return incident reference.');
    }

    // Return success only after the database insert succeeds.
    respond(201, [
        'success' => true,
        'message' => 'Emergency report submitted successfully.',
        'incident_id' => (int) $row['incident_id'],
        'reported_at' => $row['reported_at'],
    ]);
} catch (Throwable $exception) {
    error_log(
        'MDRRMO create API error: '
        . get_class($exception)
        . ': '
        . $exception->getMessage()
    );

    respond(500, [
        'success' => false,
        'message' => 'Unable to save the emergency report. Check Render server configuration and logs.',
    ]);
}
