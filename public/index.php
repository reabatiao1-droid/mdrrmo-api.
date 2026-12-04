<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/db_connection.php';
require_once __DIR__ . '/../src/incident_photos.php';

applyApiHeaders('GET, OPTIONS');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (isset($_GET['db']) && $_GET['db'] === 'check') {
    $hasUrl = (bool) (getenv('DATABASE_URL') ?: ($_ENV['DATABASE_URL'] ?? ($_SERVER['DATABASE_URL'] ?? '')));
    $envKeys = array_values(array_filter(
        array_unique(array_merge(array_keys($_SERVER), array_keys($_ENV), array_keys(getenv()))),
        static fn($k) => (bool) preg_match('/^(DATABASE|DB_|PG|POSTGRES)/i', (string) $k)
    ));
    try {
        $pdo = getDatabaseConnection();
        $hasIncidents = (bool) $pdo->query("SELECT to_regclass('public.emergency_incidents') IS NOT NULL")->fetchColumn();
        $hasPhotos = incidentPhotosTableExists($pdo);
        echo json_encode([
            'success' => true,
            'database_url_set' => $hasUrl,
            'db_env_keys' => $envKeys,
            'connected' => true,
            'has_emergency_incidents' => $hasIncidents,
            'has_incident_photos' => $hasPhotos,
        ]);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'database_url_set' => $hasUrl,
            'db_env_keys' => $envKeys,
            'connected' => false,
            'error' => preg_replace('#postgres(?:ql)?://\S+#i', '[redacted]', $e->getMessage()),
        ]);
    }
    exit;
}

echo json_encode([
    'success' => true,
    'message' => 'Malitbog MDRRMO API is running.',
]);
