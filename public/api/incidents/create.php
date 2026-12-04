<?php
declare(strict_types=1);

/**
 * Malitbog, Southern Leyte MDRRMO Emergency Reporting API
 * POST /api/incidents/create.php
 */

$allowedOrigins = [
    'https://mdrrmo-constituents-5fxv.hatchable.site',
    'https://malitbog-mdrrmo.hatchable.site',
];
$envOrigin = getenv('ALLOWED_ORIGIN') ?: '';
if ($envOrigin !== '') {
    $allowedOrigins[] = $envOrigin;
}
$requestOrigin = $_SERVER['HTTP_ORIGIN'] ?? '';
$corsOrigin = in_array($requestOrigin, $allowedOrigins, true)
    ? $requestOrigin
    : ($envOrigin !== '' ? $envOrigin : 'https://mdrrmo-constituents-5fxv.hatchable.site');

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: ' . $corsOrigin);
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Max-Age: 86400');

function respond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode(
        $data,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST, OPTIONS');
    respond(405, [
        'success' => false,
        'message' => 'Use POST to submit an emergency report.',
    ]);
}

try {
    require_once __DIR__ . '/../../../src/db_connection.php';
    require_once __DIR__ . '/../../../src/incident_photos.php';

    if (!function_exists('getDatabaseConnection')) {
        throw new RuntimeException('Database connection helper was not loaded.');
    }

    $emergencyType = trim((string) ($_POST['emergency_type'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $personsRaw = $_POST['persons_affected'] ?? null;
    $latitudeRaw = $_POST['latitude'] ?? null;
    $longitudeRaw = $_POST['longitude'] ?? null;
    $accuracyRaw = $_POST['gps_accuracy'] ?? ($_POST['accuracy'] ?? null);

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

    if (!in_array($emergencyType, $allowedTypes, true)) {
        respond(422, ['success' => false, 'message' => 'Please select a valid emergency type.']);
    }

    if ($description === '') {
        respond(422, ['success' => false, 'message' => 'Please describe the emergency.']);
    }

    if (strlen($description) > 5000) {
        respond(422, ['success' => false, 'message' => 'The description must not exceed 5000 characters.']);
    }

    if ($personsRaw === null || filter_var($personsRaw, FILTER_VALIDATE_INT) === false || (int) $personsRaw < 0) {
        respond(422, ['success' => false, 'message' => 'Enter a valid number of persons affected.']);
    }

    if (!is_numeric($latitudeRaw) || !is_numeric($longitudeRaw)) {
        respond(422, ['success' => false, 'message' => 'Valid GPS latitude and longitude are required.']);
    }

    $latitude = (float) $latitudeRaw;
    $longitude = (float) $longitudeRaw;
    $personsAffected = (int) $personsRaw;

    if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
        respond(422, ['success' => false, 'message' => 'GPS coordinates are outside the valid range.']);
    }

    $accuracy = null;
    if ($accuracyRaw !== null && $accuracyRaw !== '') {
        if (!is_numeric($accuracyRaw) || (float) $accuracyRaw < 0) {
            respond(422, ['success' => false, 'message' => 'GPS accuracy must be a non-negative number.']);
        }
        $accuracy = (float) $accuracyRaw;
    }

    $photoBytes = null;
    $photoMime = null;
    $photoName = null;
    $photoSize = 0;

    if (isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
            respond(422, ['success' => false, 'message' => 'The photo upload failed. Please try again.']);
        }

        if ((int) $_FILES['photo']['size'] > 5 * 1024 * 1024) {
            respond(422, ['success' => false, 'message' => 'The photo must not exceed 5 MB.']);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($_FILES['photo']['tmp_name']);
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

        if (!in_array($mime, $allowedMimes, true)) {
            respond(422, ['success' => false, 'message' => 'Upload a JPEG, PNG, WEBP, or GIF image.']);
        }

        $rawBytes = file_get_contents($_FILES['photo']['tmp_name']);
        if ($rawBytes === false) {
            respond(500, ['success' => false, 'message' => 'Unable to read uploaded photo file.']);
        }

        $photoBytes = $rawBytes;
        $photoMime = $mime;
        $origName = basename((string) ($_FILES['photo']['name'] ?? 'photo'));
        $photoName = substr(preg_replace('/[^A-Za-z0-9._-]/', '_', $origName) ?: 'photo', 0, 200);
        $photoSize = strlen($rawBytes);
    }

    $pdo = getDatabaseConnection();
    ensureEmergencyIncidentsTable($pdo);

    if (emergencyIncidentsHasGeomColumn($pdo)) {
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
                updated_at
            ) VALUES (
                :emergency_type,
                :latitude,
                :longitude,
                :gps_accuracy,
                ST_SetSRID(ST_MakePoint(:geom_longitude, :geom_latitude), 4326),
                :description,
                :persons_affected,
                'reported',
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            )
            RETURNING incident_id, reported_at
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':emergency_type' => $emergencyType,
            ':latitude' => $latitude,
            ':longitude' => $longitude,
            ':gps_accuracy' => $accuracy,
            ':geom_longitude' => $longitude,
            ':geom_latitude' => $latitude,
            ':description' => $description,
            ':persons_affected' => $personsAffected,
        ]);
    } else {
        $sql = "
            INSERT INTO public.emergency_incidents (
                emergency_type,
                latitude,
                longitude,
                gps_accuracy,
                description,
                persons_affected,
                status,
                reported_at,
                updated_at
            ) VALUES (
                :emergency_type,
                :latitude,
                :longitude,
                :gps_accuracy,
                :description,
                :persons_affected,
                'reported',
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            )
            RETURNING incident_id, reported_at
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':emergency_type' => $emergencyType,
            ':latitude' => $latitude,
            ':longitude' => $longitude,
            ':gps_accuracy' => $accuracy,
            ':description' => $description,
            ':persons_affected' => $personsAffected,
        ]);
    }

    $incident = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$incident) {
        throw new RuntimeException('The database did not return the newly created incident.');
    }

    $incidentId = (int) $incident['incident_id'];
    $hasPhoto = false;
    $photoPath = null;
    $photoUrl = null;

    if ($photoBytes !== null) {
        ensureIncidentPhotosTable($pdo);
        $photoSql = "
            INSERT INTO public.incident_photos (
                incident_id,
                mime_type,
                file_name,
                size_bytes,
                image_data,
                uploaded_at
            ) VALUES (
                :incident_id,
                :mime_type,
                :file_name,
                :size_bytes,
                :image_data,
                CURRENT_TIMESTAMP
            )
            ON CONFLICT (incident_id) DO UPDATE SET
                mime_type = EXCLUDED.mime_type,
                file_name = EXCLUDED.file_name,
                size_bytes = EXCLUDED.size_bytes,
                image_data = EXCLUDED.image_data,
                uploaded_at = CURRENT_TIMESTAMP
        ";
        $lobStream = fopen('php://memory', 'r+');
        if ($lobStream === false) {
            throw new RuntimeException('Unable to open memory stream for incident photo.');
        }
        fwrite($lobStream, $photoBytes);
        rewind($lobStream);

        $pStmt = $pdo->prepare($photoSql);
        $pStmt->bindValue(':incident_id', $incidentId, PDO::PARAM_INT);
        $pStmt->bindValue(':mime_type', (string) $photoMime, PDO::PARAM_STR);
        $pStmt->bindValue(':file_name', (string) $photoName, PDO::PARAM_STR);
        $pStmt->bindValue(':size_bytes', $photoSize, PDO::PARAM_INT);
        $pStmt->bindValue(':image_data', $lobStream, PDO::PARAM_LOB);
        $pStmt->execute();
        fclose($lobStream);

        $hasPhoto = true;
        $photoPath = '/api/incidents/photo.php?id=' . $incidentId;
        $photoUrl = buildPublicBaseUrl() . $photoPath;
    }

    respond(201, [
        'success' => true,
        'message' => 'Emergency report submitted successfully.',
        'incident_id' => $incidentId,
        'reported_at' => $incident['reported_at'],
        'has_photo' => $hasPhoto,
        'photo_path' => $photoPath,
        'photo_url' => $photoUrl,
    ]);
} catch (Throwable $e) {
    error_log('MDRRMO create incident API error: ' . get_class($e) . ': ' . $e->getMessage());
    respond(500, [
        'success' => false,
        'message' => 'Unable to save the emergency report. Check the Render server logs.',
    ]);
}
