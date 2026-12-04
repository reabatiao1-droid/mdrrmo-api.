<?php
declare(strict_types=1);

/**
 * MDRRMO Response Emergency System
 * Incident Photo Streaming API
 *
 * GET /api/incidents/photo.php?id=<incident_id>
 */

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET, OPTIONS');
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed. Use GET to fetch an incident photo.',
    ]);
    exit;
}

function sendPhotoJsonError(int $statusCode, string $message): never
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    http_response_code($statusCode);
    echo json_encode([
        'success' => false,
        'message' => $message,
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $rawId = $_GET['id'] ?? ($_GET['incident_id'] ?? null);
    if ($rawId === null || filter_var($rawId, FILTER_VALIDATE_INT) === false || (int) $rawId < 1) {
        sendPhotoJsonError(400, 'A valid numeric Incident ID is required.');
    }
    $incidentId = (int) $rawId;

    $databaseFile = dirname(__DIR__, 3) . '/src/db_connection.php';
    $photosHelperFile = dirname(__DIR__, 3) . '/src/incident_photos.php';
    if (!is_file($databaseFile) || !is_readable($databaseFile)) {
        throw new RuntimeException('Database connection helper not found.');
    }

    require_once $databaseFile;
    require_once $photosHelperFile;

    $pdo = getDatabaseConnection();
    if (!$pdo instanceof PDO) {
        throw new RuntimeException('Database helper did not return a valid PDO connection.');
    }

    ensureEmergencyIncidentsTable($pdo);

    if (!incidentPhotosTableExists($pdo)) {
        sendPhotoJsonError(404, 'No incident photo stored.');
    }

    $stmt = $pdo->prepare('
        SELECT mime_type, file_name, size_bytes, image_data
        FROM public.incident_photos
        WHERE incident_id = :incident_id
        LIMIT 1
    ');
    $stmt->execute([':incident_id' => $incidentId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row || $row['image_data'] === null) {
        sendPhotoJsonError(404, 'No incident photo found for this incident.');
    }

    $rawData = $row['image_data'];
    if (is_resource($rawData)) {
        $bytes = stream_get_contents($rawData);
    } else {
        $bytes = (string) $rawData;
        if (str_starts_with($bytes, '\\x')) {
            $decoded = hex2bin(substr($bytes, 2));
            if ($decoded !== false) {
                $bytes = $decoded;
            }
        }
    }

    if ($bytes === false || $bytes === '') {
        sendPhotoJsonError(404, 'Stored incident photo is empty.');
    }

    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    $mime = in_array((string) $row['mime_type'], $allowedMimes, true)
        ? (string) $row['mime_type']
        : 'image/jpeg';

    $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($row['file_name'] ?? ('incident-' . $incidentId . '.jpg')));
    if ($safeName === '' || $safeName === null) {
        $safeName = 'incident-' . $incidentId . '.jpg';
    }

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . strlen($bytes));
    header('Content-Disposition: inline; filename="' . $safeName . '"');
    header('Cache-Control: public, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    http_response_code(200);
    echo $bytes;
    exit;
} catch (Throwable $e) {
    error_log('MDRRMO incident photo API error: ' . $e->getMessage());
    sendPhotoJsonError(500, 'Unable to load incident photo. Check the Render server logs.');
}
