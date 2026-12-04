<?php
declare(strict_types=1);

/**
 * MDRRMO Response Emergency System
 * Incident View API
 *
 * Endpoint:
 * GET /api/incidents/view.php?id=<incident_id>
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function mdrrmoIncidentViewResponse(
    int $statusCode,
    array $payload
): void {
    http_response_code($statusCode);

    echo json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES |
        JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET, OPTIONS');
    mdrrmoIncidentViewResponse(405, [
        'success' => false,
        'message' => 'Method not allowed. Use GET to retrieve an incident.'
    ]);
}

try {
    $rawId = $_GET['id'] ?? ($_GET['incident_id'] ?? null);
    if (
        $rawId === null ||
        filter_var($rawId, FILTER_VALIDATE_INT) === false ||
        (int) $rawId < 1
    ) {
        mdrrmoIncidentViewResponse(400, [
            'success' => false,
            'message' => 'A valid numeric Incident ID is required.'
        ]);
    }

    $incidentId = (int) $rawId;

    $databaseFile = dirname(__DIR__, 3) . '/src/db_connection.php';
    if (!is_file($databaseFile) || !is_readable($databaseFile)) {
        throw new RuntimeException(
            'Database connection helper not found or unreadable: ' . $databaseFile
        );
    }

    require_once $databaseFile;
    require_once dirname(__DIR__, 3) . '/src/incident_photos.php';

    if (!function_exists('getDatabaseConnection')) {
        throw new RuntimeException(
            'getDatabaseConnection() is not defined in db_connection.php.'
        );
    }

    $pdo = getDatabaseConnection();
    if (!$pdo instanceof PDO) {
        throw new RuntimeException(
            'Database helper did not return a valid PDO connection.'
        );
    }

    ensureEmergencyIncidentsTable($pdo);

    $hasPhotoTable = incidentPhotosTableExists($pdo);
    $sql = $hasPhotoTable
        ? '
            SELECT
                i.incident_id,
                i.emergency_type,
                i.description,
                i.persons_affected,
                i.latitude,
                i.longitude,
                i.gps_accuracy,
                i.status,
                i.reported_at,
                i.updated_at,
                (p.incident_id IS NOT NULL) AS has_photo
            FROM public.emergency_incidents i
            LEFT JOIN public.incident_photos p
                ON p.incident_id = i.incident_id
            WHERE i.incident_id = :incident_id
            LIMIT 1
        '
        : '
            SELECT
                i.incident_id,
                i.emergency_type,
                i.description,
                i.persons_affected,
                i.latitude,
                i.longitude,
                i.gps_accuracy,
                i.status,
                i.reported_at,
                i.updated_at,
                FALSE AS has_photo
            FROM public.emergency_incidents i
            WHERE i.incident_id = :incident_id
            LIMIT 1
        ';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':incident_id' => $incidentId]);
    $incident = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$incident) {
        mdrrmoIncidentViewResponse(404, [
            'success' => false,
            'message' => 'Incident not found.'
        ]);
    }

    $id = (int) $incident['incident_id'];
    $incident['incident_id'] = $id;

    if (
        isset($incident['persons_affected']) &&
        is_numeric($incident['persons_affected'])
    ) {
        $incident['persons_affected'] = (int) $incident['persons_affected'];
    }

    foreach (['latitude', 'longitude', 'gps_accuracy'] as $field) {
        if (
            isset($incident[$field]) &&
            is_numeric($incident[$field])
        ) {
            $incident[$field] = (float) $incident[$field];
        }
    }

    $hasPhoto = filter_var($incident['has_photo'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $incident['has_photo'] = $hasPhoto;
    $incident['photo_path'] = $hasPhoto && $id > 0 ? ('/api/incidents/photo.php?id=' . $id) : null;
    $incident['photo_url'] = $hasPhoto && $id > 0 ? (buildPublicBaseUrl() . $incident['photo_path']) : null;

    mdrrmoIncidentViewResponse(200, [
        'success' => true,
        'message' => 'Emergency report retrieved successfully.',
        'data' => $incident
    ]);

} catch (Throwable $e) {
    error_log('MDRRMO incident view API error: ' . $e->getMessage());

    mdrrmoIncidentViewResponse(500, [
        'success' => false,
        'message' => 'Unable to retrieve the incident report. Check the Render server logs.'
    ]);
}
